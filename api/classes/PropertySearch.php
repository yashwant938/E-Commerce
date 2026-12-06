<?php
/**
 * Build a strictly parameterized listing search query with optional allowlisted sorting
 * and bounded pagination; return false for malformed or injection-shaped filters.
 */
function buildPropertySearch(
    $types,
    $minBudget,
    $maxBudget,
    $available,
    $locations,
    $amenities,
    $search,
    $sort = 'newest',
    $page = null,
    $perPage = null
) {
    foreach ([$types, $locations, $amenities] as $values) {
        if (!is_array($values) || count($values) === 0 || count($values) > 100) {
            return false;
        }
        foreach ($values as $value) {
            if (!is_scalar($value) || !preg_match('/\A[0-9]+\z/', (string) $value) || strlen((string) $value) > 9) {
                return false;
            }
        }
    }
    foreach ($types as $type) {
        if (!in_array((string) $type, ['0', '1'], true)) {
            return false;
        }
    }
    foreach ([$minBudget, $maxBudget] as $budget) {
        if (!is_scalar($budget) || ((string) $budget !== '' && (!is_numeric($budget) || (float) $budget < 0))) {
            return false;
        }
    }
    if (!is_string($available) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $available) || !is_string($search)) {
        return false;
    }

    $sortMap = [
        'newest'     => 'p.property_id DESC',
        'price_asc'  => 'p.price ASC, p.property_id DESC',
        'price_desc' => 'p.price DESC, p.property_id DESC',
        'size_desc'  => 'p.property_size DESC, p.property_id DESC',
    ];
    $orderBy = isset($sortMap[$sort]) ? $sortMap[$sort] : $sortMap['newest'];

    $params = ['avi_date' => $available, 'search' => '%' . $search . '%'];
    $slots = function ($values, $prefix) use (&$params) {
        $names = [];
        foreach (array_values($values) as $i => $value) {
            $key = $prefix . $i;
            $names[] = ':' . $key;
            $params[$key] = (int) $value;
        }
        return implode(',', $names);
    };

    $locationSlots = $slots($locations, 'location');
    $typeSlots = $slots($types, 'type');

    $amenityClauses = [];
    foreach (array_values($amenities) as $i => $amenity) {
        $key = 'amenity' . $i;
        $amenityClauses[] = 'p.amenity LIKE :' . $key;
        $params[$key] = '%"' . (int) $amenity . '"%';
    }

    $sql = 'SELECT p.*, l.location_name AS `location`, p.location AS location_id '
        . 'FROM property p LEFT JOIN locations l ON l.location_id = p.location '
        . 'WHERE p.isActive = 1 AND p.location IN (' . $locationSlots . ') '
        . 'AND (' . implode(' OR ', $amenityClauses) . ') '
        . 'AND p.property_type IN (' . $typeSlots . ') '
        . 'AND p.available_from <= :avi_date '
        . 'AND p.address LIKE :search';

    if ((string) $minBudget !== '') {
        $sql .= ' AND p.price >= :min_budget';
        $params['min_budget'] = (float) $minBudget;
    }
    if ((string) $maxBudget !== '') {
        $sql .= ' AND p.price <= :max_budget';
        $params['max_budget'] = (float) $maxBudget;
    }

    $sql .= ' ORDER BY ' . $orderBy;

    if ($page !== null || $perPage !== null) {
        $safePage = max(1, (int) ($page ?? 1));
        $safePerPage = max(1, min(100, (int) ($perPage ?? 20)));
        $offset = ($safePage - 1) * $safePerPage;
        $sql .= ' LIMIT ' . $safePerPage . ' OFFSET ' . $offset;
    }

    return [$sql, $params];
}
