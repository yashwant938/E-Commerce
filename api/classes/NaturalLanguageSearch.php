<?php
/**
 * Natural-Language-to-SQL AST Parser & Hybrid Filter Compiler.
 *
 * Parses human real-estate search phrases such as:
 *   "sale under 75L in North Quarter with solar and terrace available by 2026-12-01"
 *   "rent studio near Garden District between 15k and 28k"
 * into validated filter tokens and compiles them through `buildPropertySearch()`
 * so every SQL parameter remains 100% bound and injection-safe.
 */

require_once __DIR__ . '/PropertySearch.php';

class NaturalLanguageSearch
{
    private static $locationLexicon = [
        'north quarter'    => 1,
        'north'            => 1,
        'garden district'  => 2,
        'garden'           => 2,
        'parkside'         => 2,
        'lake quarter'     => 3,
        'lake'             => 3,
        'lakeview'         => 3,
        'tech corridor'    => 4,
        'tech'             => 4,
        'solstice'         => 4,
        'heritage core'    => 5,
        'heritage'         => 5,
        'banyan'           => 5,
        'waterfront reach' => 6,
        'waterfront'       => 6,
        'veridian'         => 6,
    ];

    private static $amenityLexicon = [
        'solar'      => 1,
        'microgrid'  => 1,
        'ev'         => 2,
        'charger'    => 2,
        'parking'    => 2,
        'terrace'    => 3,
        'balcony'    => 3,
        'rooftop'    => 3,
        'metro'      => 4,
        'transit'    => 4,
        'rainwater'  => 5,
        'water'      => 5,
        'security'   => 6,
        'biometric'  => 6,
        'gated'      => 6,
    ];

    /**
     * Parse a natural-language query into structured AST tokens and compile via buildPropertySearch().
     */
    public static function parseAndCompile($rawQuery, $defaultAvailableDate = '2027-06-01')
    {
        if (!is_string($rawQuery)) {
            return false;
        }

        $normalized = strtolower(trim($rawQuery));
        $tokens = [];

        // 1. Detect transaction type (0 = Lease/Rent, 1 = Sale/Buy)
        $types = [];
        if (preg_match('/\b(rent|lease|monthly|rental|tenant)\b/', $normalized)) {
            $types[] = '0';
            $tokens[] = ['kind' => 'TYPE', 'label' => 'FOR RENT (0)', 'value' => '0'];
        }
        if (preg_match('/\b(sale|buy|purchase|own)\b/', $normalized)) {
            $types[] = '1';
            $tokens[] = ['kind' => 'TYPE', 'label' => 'FOR SALE (1)', 'value' => '1'];
        }
        if (empty($types)) {
            $types = ['0', '1'];
        }

        // 2. Detect budget expressions (supports e.g. "75L", "75 lakh", "1.2cr", "25k", "between X and Y", "under X", "above X")
        $minBudget = '';
        $maxBudget = '';

        if (preg_match('/\bbetween\s+(?:₹|rs\.?|inr)?\s*([0-9]+(?:\.[0-9]+)?\s*(?:cr|crore|l|lac|lakh|k|thousand)?)\s+(?:and|to|-)\s+(?:₹|rs\.?|inr)?\s*([0-9]+(?:\.[0-9]+)?\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/u', $normalized, $m)) {
            $parsedMin = self::parseIndianAmount($m[1]);
            $parsedMax = self::parseIndianAmount($m[2]);
            if ($parsedMin !== null && $parsedMax !== null) {
                $minBudget = (string) min($parsedMin, $parsedMax);
                $maxBudget = (string) max($parsedMin, $parsedMax);
                $tokens[] = ['kind' => 'MIN_BUDGET', 'label' => 'MIN ₹' . number_format((float) $minBudget), 'value' => $minBudget];
                $tokens[] = ['kind' => 'MAX_BUDGET', 'label' => 'MAX ₹' . number_format((float) $maxBudget), 'value' => $maxBudget];
            }
        } else {
            if (preg_match('/\b(?:under|below|max|upto|up to|less than|<=)\s*(?:₹|rs\.?|inr)?\s*([0-9]+(?:\.[0-9]+)?\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/u', $normalized, $m)) {
                $parsedMax = self::parseIndianAmount($m[1]);
                if ($parsedMax !== null) {
                    $maxBudget = (string) $parsedMax;
                    $tokens[] = ['kind' => 'MAX_BUDGET', 'label' => 'MAX ₹' . number_format((float) $maxBudget), 'value' => $maxBudget];
                }
            }
            if (preg_match('/\b(?:over|above|min|from|more than|>=)\s*(?:₹|rs\.?|inr)?\s*([0-9]+(?:\.[0-9]+)?\s*(?:cr|crore|l|lac|lakh|k|thousand)?)/u', $normalized, $m)) {
                $parsedMin = self::parseIndianAmount($m[1]);
                if ($parsedMin !== null) {
                    $minBudget = (string) $parsedMin;
                    $tokens[] = ['kind' => 'MIN_BUDGET', 'label' => 'MIN ₹' . number_format((float) $minBudget), 'value' => $minBudget];
                }
            }
        }

        // 3. Detect locations
        $locations = [];
        foreach (self::$locationLexicon as $phrase => $id) {
            if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/', $normalized)) {
                if (!in_array((string) $id, $locations, true)) {
                    $locations[] = (string) $id;
                    $tokens[] = ['kind' => 'LOCATION', 'label' => strtoupper($phrase) . " (#{$id})", 'value' => (string) $id];
                }
            }
        }
        if (empty($locations)) {
            $locations = ['1', '2', '3', '4', '5', '6'];
        }

        // 4. Detect amenities
        $amenities = [];
        foreach (self::$amenityLexicon as $word => $id) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/', $normalized)) {
                if (!in_array((string) $id, $amenities, true)) {
                    $amenities[] = (string) $id;
                    $tokens[] = ['kind' => 'AMENITY', 'label' => strtoupper($word) . " (#{$id})", 'value' => (string) $id];
                }
            }
        }
        if (empty($amenities)) {
            $amenities = ['1', '2', '3', '4', '5', '6'];
        }

        // 5. Detect explicit ISO date (YYYY-MM-DD)
        $availableDate = $defaultAvailableDate;
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $normalized, $m)) {
            $availableDate = $m[1];
            $tokens[] = ['kind' => 'DATE', 'label' => 'BY ' . $availableDate, 'value' => $availableDate];
        }

        // 6. Extract remaining address/keyword filter if quoted, e.g. "Willow"
        $addressSearch = '';
        if (preg_match('/"([^"]{1,64})"/', $rawQuery, $m)) {
            $addressSearch = trim($m[1]);
            $tokens[] = ['kind' => 'KEYWORD', 'label' => 'MATCH "' . $addressSearch . '"', 'value' => $addressSearch];
        }

        $compiled = buildPropertySearch($types, $minBudget, $maxBudget, $availableDate, $locations, $amenities, $addressSearch);
        if ($compiled === false) {
            return false;
        }

        return [
            'ast' => [
                'types' => $types,
                'min_budget' => $minBudget,
                'max_budget' => $maxBudget,
                'available_date' => $availableDate,
                'locations' => $locations,
                'amenities' => $amenities,
                'address_search' => $addressSearch,
                'tokens' => $tokens,
            ],
            'sql' => $compiled[0],
            'params' => $compiled[1],
        ];
    }

    public static function parseIndianAmount($expr)
    {
        if (!preg_match('/\A([0-9]+(?:\.[0-9]+)?)\s*(cr|crore|l|lac|lakh|k|thousand)?\z/i', trim((string) $expr), $m)) {
            return null;
        }
        $num = (float) $m[1];
        $unit = isset($m[2]) ? strtolower($m[2]) : '';
        switch ($unit) {
            case 'cr':
            case 'crore':
                return (int) round($num * 10000000);
            case 'l':
            case 'lac':
            case 'lakh':
                return (int) round($num * 100000);
            case 'k':
            case 'thousand':
                return (int) round($num * 1000);
            default:
                return (int) round($num);
        }
    }
}
