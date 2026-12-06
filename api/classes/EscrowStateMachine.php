<?php
/**
 * Atomic Escrow State Machine, Optimistic Concurrency Guard & Idempotency Registry.
 *
 * Models property checkout as explicit, verifiable state transitions:
 *   LISTED -> RESERVED -> ESCROW_FUNDED -> SETTLED
 *   (with failure/recovery transitions to EXPIRED and REFUNDED)
 *
 * Enforces:
 * - Optimistic concurrency control (`version` counter) so concurrent buyers cannot double-reserve or double-settle.
 * - Order-to-property-to-buyer-to-amount binding.
 * - Constant-time HMAC-SHA256 payment webhook signature verification.
 * - Idempotency key deduplication with conflict detection if a key is reused with different parameters.
 */

class EscrowStateMachine
{
    const STATE_LISTED = 'LISTED';
    const STATE_RESERVED = 'RESERVED';
    const STATE_ESCROW_FUNDED = 'ESCROW_FUNDED';
    const STATE_SETTLED = 'SETTLED';
    const STATE_REFUNDED = 'REFUNDED';

    private $properties = [];
    private $orders = [];
    private $idempotencyStore = [];
    private $auditLog = [];
    private $webhookSecret;

    public function __construct($webhookSecret)
    {
        if (!is_string($webhookSecret) || strlen($webhookSecret) < 16) {
            throw new InvalidArgumentException('Escrow webhook secret must be at least 16 bytes.');
        }
        $this->webhookSecret = $webhookSecret;
    }

    /**
     * Register a property listing in the state machine.
     */
    public function registerProperty($propertyUid, $sellerId, $priceInr, $propertyType = '1', $leaseMonths = 0)
    {
        $uid = trim((string) $propertyUid);
        $seller = (int) $sellerId;
        $pricePaise = (int) round(((float) $priceInr) * 100);
        if ($uid === '' || $seller <= 0 || $pricePaise <= 0) {
            throw new InvalidArgumentException('Invalid property registration parameters.');
        }

        $this->properties[$uid] = [
            'property_uid' => $uid,
            'seller_id' => $seller,
            'price_paise' => $pricePaise,
            'property_type' => (string) $propertyType,
            'lease_months' => (int) $leaseMonths,
            'state' => self::STATE_LISTED,
            'version' => 1,
            'reserved_by' => null,
            'reserved_until' => null,
            'active_order_id' => null,
            'buyer_id' => null,
            'settled_at' => null,
        ];
        $this->recordEvent($uid, 'LISTING_REGISTERED', $seller, ['version' => 1, 'price_paise' => $pricePaise]);
        return $this->properties[$uid];
    }

    /**
     * Step 1: Reserve a property with optimistic concurrency check (`expectedVersion`) and idempotency key.
     */
    public function reserveProperty($propertyUid, $buyerId, $expectedVersion, $idempotencyKey, $nowTimestamp = 1760000000, $ttlSeconds = 900)
    {
        $fingerprint = "reserve:{$propertyUid}:{$buyerId}:{$expectedVersion}";
        $cached = $this->checkIdempotency($idempotencyKey, $fingerprint);
        if ($cached !== null) {
            return $cached;
        }

        if (!isset($this->properties[$propertyUid])) {
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 404, 'error' => 'Property not found',
            ]);
        }

        $prop = &$this->properties[$propertyUid];
        $buyer = (int) $buyerId;

        if ($buyer <= 0 || $buyer === $prop['seller_id']) {
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 403, 'error' => 'Seller cannot reserve own property',
            ]);
        }

        // Expire stale reservation if lock TTL has elapsed before funding.
        if ($prop['state'] === self::STATE_RESERVED && $prop['reserved_until'] !== null && $nowTimestamp > $prop['reserved_until']) {
            $prop['state'] = self::STATE_LISTED;
            $prop['reserved_by'] = null;
            $prop['reserved_until'] = null;
            $prop['active_order_id'] = null;
            $prop['version']++;
            $this->recordEvent($propertyUid, 'RESERVATION_EXPIRED', 0, ['version' => $prop['version']]);
        }

        if ($prop['version'] !== (int) $expectedVersion) {
            $this->recordEvent($propertyUid, 'RACE_CONFLICT_REJECTED', $buyer, [
                'expected_version' => (int) $expectedVersion,
                'actual_version' => $prop['version'],
                'current_state' => $prop['state'],
            ]);
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false,
                'code' => 409,
                'error' => 'Optimistic lock conflict: property state changed concurrently',
                'actual_version' => $prop['version'],
                'state' => $prop['state'],
            ]);
        }

        if ($prop['state'] !== self::STATE_LISTED) {
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false,
                'code' => 409,
                'error' => 'Property is not available for reservation (current state: ' . $prop['state'] . ')',
                'state' => $prop['state'],
            ]);
        }

        $orderId = 'order_' . substr(hash('sha256', $propertyUid . ':' . $buyer . ':' . $prop['version'] . ':' . $idempotencyKey), 0, 16);
        $prop['state'] = self::STATE_RESERVED;
        $prop['version']++;
        $prop['reserved_by'] = $buyer;
        $prop['reserved_until'] = $nowTimestamp + (int) $ttlSeconds;
        $prop['active_order_id'] = $orderId;

        $this->orders[$orderId] = [
            'order_id' => $orderId,
            'property_uid' => $propertyUid,
            'buyer_id' => $buyer,
            'seller_id' => $prop['seller_id'],
            'amount_paise' => $prop['price_paise'],
            'status' => 'INITIATED',
            'payment_id' => null,
            'created_at' => $nowTimestamp,
        ];

        $this->recordEvent($propertyUid, 'RESERVED', $buyer, [
            'order_id' => $orderId,
            'version' => $prop['version'],
            'reserved_until' => $prop['reserved_until'],
        ]);

        return $this->storeIdempotent($idempotencyKey, $fingerprint, [
            'ok' => true,
            'code' => 200,
            'order_id' => $orderId,
            'property_uid' => $propertyUid,
            'buyer_id' => $buyer,
            'amount_paise' => $prop['price_paise'],
            'version' => $prop['version'],
            'state' => $prop['state'],
        ]);
    }

    /**
     * Generate a valid HMAC-SHA256 gateway signature for testing/sandbox verification.
     */
    public function signGatewayPayment($orderId, $paymentId, $amountPaise, $propertyUid, $buyerId)
    {
        $canonical = "{$orderId}|{$paymentId}|{$amountPaise}|{$propertyUid}|{$buyerId}";
        return hash_hmac('sha256', $canonical, $this->webhookSecret);
    }

    /**
     * Step 2 & 3: Verify bound payment signature, fund escrow, and atomically settle ownership.
     */
    public function confirmEscrowAndSettle($orderId, $paymentId, $signature, $buyerId, $amountPaise, $idempotencyKey, $nowTimestamp = 1760000100)
    {
        $fingerprint = "settle:{$orderId}:{$paymentId}:{$buyerId}:{$amountPaise}";
        $cached = $this->checkIdempotency($idempotencyKey, $fingerprint);
        if ($cached !== null) {
            return $cached;
        }

        if (!isset($this->orders[$orderId])) {
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 404, 'error' => 'Escrow order not found',
            ]);
        }

        $order = &$this->orders[$orderId];
        $propertyUid = $order['property_uid'];
        $prop = &$this->properties[$propertyUid];

        if ($order['buyer_id'] !== (int) $buyerId || $order['amount_paise'] !== (int) $amountPaise) {
            $this->recordEvent($propertyUid, 'ORDER_BINDING_MISMATCH', (int) $buyerId, [
                'order_id' => $orderId,
                'expected_buyer' => $order['buyer_id'],
                'actual_buyer' => (int) $buyerId,
                'expected_amount' => $order['amount_paise'],
                'actual_amount' => (int) $amountPaise,
            ]);
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 400, 'error' => 'Order buyer or amount binding mismatch',
            ]);
        }

        if ($prop['state'] !== self::STATE_RESERVED || $prop['active_order_id'] !== $orderId || $prop['reserved_by'] !== (int) $buyerId) {
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 409, 'error' => 'Property reservation is no longer active for this order',
            ]);
        }

        if ($prop['reserved_until'] !== null && $nowTimestamp > $prop['reserved_until']) {
            $prop['state'] = self::STATE_LISTED;
            $prop['version']++;
            $order['status'] = 'EXPIRED';
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 409, 'error' => 'Reservation window expired before settlement',
            ]);
        }

        $expectedSig = $this->signGatewayPayment($orderId, $paymentId, (int) $amountPaise, $propertyUid, (int) $buyerId);
        if (!is_string($signature) || !hash_equals($expectedSig, $signature)) {
            $order['status'] = 'FAILED_SIGNATURE';
            $this->recordEvent($propertyUid, 'WEBHOOK_SIGNATURE_REJECTED', (int) $buyerId, ['order_id' => $orderId]);
            return $this->storeIdempotent($idempotencyKey, $fingerprint, [
                'ok' => false, 'code' => 403, 'error' => 'Invalid payment signature',
            ]);
        }

        // Transition: RESERVED -> ESCROW_FUNDED -> SETTLED atomically.
        $prop['state'] = self::STATE_ESCROW_FUNDED;
        $prop['version']++;
        $this->recordEvent($propertyUid, 'ESCROW_FUNDED', (int) $buyerId, [
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'version' => $prop['version'],
        ]);

        $prop['state'] = self::STATE_SETTLED;
        $prop['version']++;
        $prop['buyer_id'] = (int) $buyerId;
        $prop['settled_at'] = gmdate('Y-m-d\TH:i:s\Z', $nowTimestamp);
        $order['status'] = 'SETTLED';
        $order['payment_id'] = (string) $paymentId;

        $this->recordEvent($propertyUid, 'SETTLED', (int) $buyerId, [
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'version' => $prop['version'],
        ]);

        return $this->storeIdempotent($idempotencyKey, $fingerprint, [
            'ok' => true,
            'code' => 200,
            'property_uid' => $propertyUid,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'buyer_id' => (int) $buyerId,
            'state' => $prop['state'],
            'version' => $prop['version'],
            'settled_at' => $prop['settled_at'],
        ]);
    }

    public function getProperty($propertyUid)
    {
        return $this->properties[$propertyUid] ?? null;
    }

    public function getAuditLog()
    {
        return $this->auditLog;
    }

    private function checkIdempotency($key, $fingerprint)
    {
        $key = trim((string) $key);
        if ($key === '') {
            throw new InvalidArgumentException('Idempotency key is required.');
        }
        if (!isset($this->idempotencyStore[$key])) {
            return null;
        }
        $entry = $this->idempotencyStore[$key];
        if ($entry['fingerprint'] !== $fingerprint) {
            return [
                'ok' => false,
                'code' => 409,
                'error' => 'Idempotency key reused with different request parameters',
                'idempotent_replay' => false,
            ];
        }
        $replay = $entry['response'];
        $replay['idempotent_replay'] = true;
        return $replay;
    }

    private function storeIdempotent($key, $fingerprint, array $response)
    {
        $response['idempotent_replay'] = false;
        $this->idempotencyStore[trim((string) $key)] = [
            'fingerprint' => $fingerprint,
            'response' => $response,
        ];
        return $response;
    }

    private function recordEvent($propertyUid, $event, $actorId, array $meta = [])
    {
        $this->auditLog[] = [
            'seq' => count($this->auditLog) + 1,
            'property_uid' => $propertyUid,
            'event' => $event,
            'actor_id' => $actorId,
            'meta' => $meta,
        ];
    }
}
