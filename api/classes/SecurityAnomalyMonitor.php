<?php
require_once __DIR__ . '/HedonicValuationEngine.php';

/**
 * Automated Fraud, Price-Manipulation & Suspicious Transaction Anomaly Monitor.
 *
 * Computes an explainable risk score (0-100) and enforcement verdict:
 *   - ALLOW (0-34)
 *   - CHALLENGE_STEP_UP (35-69): require fresh OTP + e-KYC step-up
 *   - BLOCK_AND_ALERT (70-100): block transaction and emit security alert
 *
 * Evaluates domain-specific signals that generic WAFs miss:
 *   1. Self-dealing / shared-network collusion (buyer == seller or identical IP/fingerprint).
 *   2. Extreme pricing divergence vs. Hedonic fair value (bait pricing / money-laundering inflation).
 *   3. Velocity anomalies (rapid reservations, failed OTPs, failed webhook signatures).
 *   4. Payment-time price tampering (listed price mutated mid-checkout).
 *   5. Account maturity & KYC verification gaps.
 */
class SecurityAnomalyMonitor
{
    const ACTION_ALLOW = 'ALLOW';
    const ACTION_CHALLENGE = 'CHALLENGE_STEP_UP';
    const ACTION_BLOCK = 'BLOCK_AND_ALERT';

    /**
     * Evaluate transaction and behavioral risk signals.
     */
    public static function evaluateTransaction(array $context)
    {
        $score = 0;
        $signals = [];

        $buyerId = (int) ($context['buyer_id'] ?? 0);
        $sellerId = (int) ($context['seller_id'] ?? 0);
        $buyerIp = trim((string) ($context['buyer_ip'] ?? ''));
        $sellerIp = trim((string) ($context['seller_ip'] ?? ''));
        $failedOtp15m = (int) ($context['failed_otp_15m'] ?? 0);
        $failedSigCount = (int) ($context['failed_signature_attempts'] ?? 0);
        $reservations10m = (int) ($context['reservations_last_10m'] ?? 0);
        $accountAgeHours = (float) ($context['account_age_hours'] ?? 720.0);
        $isKycVerified = !empty($context['is_kyc_verified']);
        $quotedPrice = isset($context['quoted_price_inr']) ? (float) $context['quoted_price_inr'] : null;
        $currentPrice = isset($context['current_price_inr']) ? (float) $context['current_price_inr'] : null;

        // 1. Self-dealing check
        if ($buyerId > 0 && $buyerId === $sellerId) {
            $score += 80;
            $signals[] = [
                'code' => 'SELF_DEALING_ATTEMPT',
                'weight' => 80,
                'detail' => 'Buyer and seller account IDs are identical.',
            ];
        }

        // 2. Shared IP / collusion heuristic
        if ($buyerIp !== '' && $sellerIp !== '' && $buyerIp === $sellerIp && $buyerIp !== '127.0.0.1') {
            $score += 38;
            $signals[] = [
                'code' => 'SHARED_NETWORK_COLLUSION',
                'weight' => 38,
                'detail' => 'Buyer and seller initiated transaction from the same external IP.',
            ];
        }

        // 3. Payment-time price tampering
        if ($quotedPrice !== null && $currentPrice !== null && abs($quotedPrice - $currentPrice) > 0.01) {
            $score += 75;
            $signals[] = [
                'code' => 'CHECKOUT_PRICE_MISMATCH',
                'weight' => 75,
                'detail' => sprintf('Submitted amount (%.2f) diverges from canonical listing price (%.2f).', $quotedPrice, $currentPrice),
            ];
        }

        // 4. Cryptographic signature tampering history
        if ($failedSigCount >= 1) {
            $weight = min(75, 45 + ($failedSigCount - 1) * 15);
            $score += $weight;
            $signals[] = [
                'code' => 'SIGNATURE_TAMPER_ATTEMPT',
                'weight' => $weight,
                'detail' => "Detected {$failedSigCount} invalid HMAC/contract signature attempt(s).",
            ];
        }

        // 5. OTP brute-force velocity
        if ($failedOtp15m >= 5) {
            $score += 50;
            $signals[] = [
                'code' => 'OTP_BRUTE_FORCE_VELOCITY',
                'weight' => 50,
                'detail' => "{$failedOtp15m} failed OTP verifications within 15 minutes.",
            ];
        } elseif ($failedOtp15m >= 3) {
            $score += 22;
            $signals[] = [
                'code' => 'ELEVATED_OTP_FAILURES',
                'weight' => 22,
                'detail' => "{$failedOtp15m} failed OTP attempts in 15 minutes.",
            ];
        }

        // 6. Escrow lock-squatting velocity
        if ($reservations10m >= 4) {
            $score += 42;
            $signals[] = [
                'code' => 'ESCROW_LOCK_SQUATTING',
                'weight' => 42,
                'detail' => "{$reservations10m} concurrent property reservations in 10 minutes.",
            ];
        }

        // 7. Hedonic valuation anomaly detection (bait-and-switch or suspicious inflation)
        $valuationDeltaPct = null;
        if (isset($context['listing']) && is_array($context['listing'])) {
            $listing = $context['listing'];
            if (!empty($listing['plot_size_sqm']) && !empty($listing['price_inr'])) {
                $val = HedonicValuationEngine::evaluate($listing);
                $valuationDeltaPct = $val['valuation_delta_pct'];
                if ($valuationDeltaPct <= -45.0) {
                    $score += 36;
                    $signals[] = [
                        'code' => 'EXTREME_UNDERPRICING_BAIT',
                        'weight' => 36,
                        'detail' => "Listed {$valuationDeltaPct}% below Hedonic fair value (possible bait listing or tax under-reporting).",
                    ];
                } elseif ($valuationDeltaPct >= 80.0) {
                    $score += 32;
                    $signals[] = [
                        'code' => 'EXTREME_OVERPRICING_ANOMALY',
                        'weight' => 32,
                        'detail' => "Listed +{$valuationDeltaPct}% above Hedonic fair value (possible wash-trade inflation).",
                    ];
                }
            }
        }

        // 8. Missing KYC / brand-new account high-value purchase
        if (!$isKycVerified) {
            $score += 45;
            $signals[] = [
                'code' => 'UNVERIFIED_KYC_CHECKOUT',
                'weight' => 45,
                'detail' => 'Account attempted high-value settlement without verified e-KYC.',
            ];
        } elseif ($accountAgeHours < 2.0 && ($currentPrice ?? 0) >= 1000000) {
            $score += 25;
            $signals[] = [
                'code' => 'NEW_ACCOUNT_HIGH_VALUE',
                'weight' => 25,
                'detail' => 'Account younger than 2 hours attempting >= 10L transaction.',
            ];
        }

        $clampedScore = min(100, $score);
        if ($clampedScore >= 70) {
            $action = self::ACTION_BLOCK;
        } elseif ($clampedScore >= 35) {
            $action = self::ACTION_CHALLENGE;
        } else {
            $action = self::ACTION_ALLOW;
        }

        return [
            'risk_score' => $clampedScore,
            'action' => $action,
            'valuation_delta_pct' => $valuationDeltaPct,
            'signals' => $signals,
            'evaluated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }
}
