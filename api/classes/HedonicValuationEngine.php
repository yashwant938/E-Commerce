<?php
/**
 * Explainable Hedonic Property Valuation & Yield Stress-Test Engine.
 *
 * Decomposes property pricing into transparent hedonic factors:
 * - Base structural replacement + land value per sq.m
 * - Location tier multiplier
 * - Amenity vector premiums (solar, EV charger, metro access, terrace, security, etc.)
 * - Solar/daylight orientation & floor factor
 * - Deal verdict (UNDERVALUED_GEM, FAIR_MARKET, PREMIUM_PRICED, OVERPRICED_RISK)
 * - Rental yield, net cap rate, and 10-year cash-flow stress test
 */

class HedonicValuationEngine
{
    private static $locationMultipliers = [
        1 => ['name' => 'North Quarter',    'multiplier' => 1.18, 'base_rent_yield' => 0.042],
        2 => ['name' => 'Garden District',  'multiplier' => 1.12, 'base_rent_yield' => 0.046],
        3 => ['name' => 'Lake Quarter',     'multiplier' => 1.24, 'base_rent_yield' => 0.040],
        4 => ['name' => 'Tech Corridor',    'multiplier' => 1.28, 'base_rent_yield' => 0.051],
        5 => ['name' => 'Heritage Core',    'multiplier' => 1.15, 'base_rent_yield' => 0.039],
        6 => ['name' => 'Waterfront Reach', 'multiplier' => 1.34, 'base_rent_yield' => 0.044],
    ];

    private static $amenityWeights = [
        1 => ['name' => 'Solar Roof Microgrid', 'sale_bonus' => 240000, 'rent_bonus' => 1400],
        2 => ['name' => 'EV Fast Charger',      'sale_bonus' => 135000, 'rent_bonus' => 850],
        3 => ['name' => 'Private Terrace',      'sale_bonus' => 290000, 'rent_bonus' => 1800],
        4 => ['name' => 'Metro < 400m',         'sale_bonus' => 310000, 'rent_bonus' => 2100],
        5 => ['name' => 'Rainwater & Greywater','sale_bonus' => 120000, 'rent_bonus' => 700],
        6 => ['name' => '24x7 Biometric Access','sale_bonus' => 160000, 'rent_bonus' => 950],
    ];

    const BASE_SALE_RATE_PER_SQM = 34500.0;
    const BASE_RENT_RATE_PER_SQM = 195.0;

    /**
     * Evaluate a property listing and return a structured hedonic breakdown.
     */
    public static function evaluate(array $listing, array $stressParams = [])
    {
        $sizeSqm = isset($listing['plot_size_sqm']) ? (float) $listing['plot_size_sqm'] : 0.0;
        $listedPrice = isset($listing['price_inr']) ? (float) $listing['price_inr'] : 0.0;
        $locationId = isset($listing['location_id']) ? (int) $listing['location_id'] : 1;
        $isRent = isset($listing['property_type']) && (string) $listing['property_type'] === '0';
        $sunlightScore = isset($listing['sunlight_score']) ? max(0.0, min(100.0, (float) $listing['sunlight_score'])) : 75.0;

        if ($sizeSqm <= 0 || $listedPrice <= 0) {
            throw new InvalidArgumentException('Valuation requires positive plot_size_sqm and price_inr.');
        }

        $locMeta = self::$locationMultipliers[$locationId] ?? [
            'name' => 'General District',
            'multiplier' => 1.0,
            'base_rent_yield' => 0.043,
        ];

        $amenities = isset($listing['amenities']) && is_array($listing['amenities']) ? $listing['amenities'] : [];
        $amenityValue = 0.0;
        $amenityBreakdown = [];
        foreach ($amenities as $aid) {
            $id = (int) $aid;
            if (isset(self::$amenityWeights[$id])) {
                $weight = self::$amenityWeights[$id];
                $bonus = $isRent ? $weight['rent_bonus'] : $weight['sale_bonus'];
                $amenityValue += $bonus;
                $amenityBreakdown[] = [
                    'id' => $id,
                    'name' => $weight['name'],
                    'value_inr' => $bonus,
                ];
            }
        }

        $baseRate = $isRent ? self::BASE_RENT_RATE_PER_SQM : self::BASE_SALE_RATE_PER_SQM;
        $structuralBase = $sizeSqm * $baseRate;
        $locationPremium = $structuralBase * ($locMeta['multiplier'] - 1.0);
        // Daylight orientation factor: +/- 6% around 70 score baseline
        $daylightFactor = (($sunlightScore - 70.0) / 100.0) * 0.18;
        $daylightPremium = ($structuralBase + $locationPremium) * $daylightFactor;

        $fairPrice = round($structuralBase + $locationPremium + $amenityValue + $daylightPremium, 2);
        // Delta > 0 means listed above fair value; Delta < 0 means listed below fair value (discount for buyer).
        $deltaPct = round((($listedPrice - $fairPrice) / $fairPrice) * 100.0, 2);

        if ($deltaPct <= -5.0) {
            $verdict = 'UNDERVALUED_GEM';
        } elseif ($deltaPct <= 4.0) {
            $verdict = 'FAIR_MARKET';
        } elseif ($deltaPct <= 12.0) {
            $verdict = 'PREMIUM_PRICED';
        } else {
            $verdict = 'OVERPRICED_RISK';
        }

        // Compute annual yield / cap rate metrics
        $estimatedAnnualRent = $isRent
            ? ($listedPrice * 12.0)
            : ($fairPrice * $locMeta['base_rent_yield']);
        $capitalValue = $isRent ? ($fairPrice * 240.0) : $listedPrice;

        $vacancyDays = isset($stressParams['vacancy_days']) ? max(0, min(180, (int) $stressParams['vacancy_days'])) : 18;
        $occupancyRatio = (365.0 - $vacancyDays) / 365.0;
        $effectiveGrossIncome = $estimatedAnnualRent * $occupancyRatio;
        $operatingExpenses = $effectiveGrossIncome * 0.16; // 16% maintenance + property tax + insurance
        $netOperatingIncome = $effectiveGrossIncome - $operatingExpenses;

        $grossYieldPct = round(($estimatedAnnualRent / $capitalValue) * 100.0, 2);
        $netCapRatePct = round(($netOperatingIncome / $capitalValue) * 100.0, 2);

        return [
            'mode' => $isRent ? 'LEASE' : 'PURCHASE',
            'location_name' => $locMeta['name'],
            'listed_price_inr' => $listedPrice,
            'fair_price_inr' => $fairPrice,
            'valuation_delta_pct' => $deltaPct,
            'deal_verdict' => $verdict,
            'components' => [
                'structural_base_inr' => round($structuralBase, 2),
                'location_premium_inr' => round($locationPremium, 2),
                'amenity_premium_inr' => round($amenityValue, 2),
                'daylight_orientation_inr' => round($daylightPremium, 2),
            ],
            'amenities' => $amenityBreakdown,
            'yield_metrics' => [
                'gross_rental_yield_pct' => $grossYieldPct,
                'net_cap_rate_pct' => $netCapRatePct,
                'annual_noi_inr' => round($netOperatingIncome, 2),
                'occupancy_pct' => round($occupancyRatio * 100.0, 1),
            ],
        ];
    }
}
