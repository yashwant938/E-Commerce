<?php
/**
 * Canonical Cryptographic Contract Envelope & Merkle Audit Chain.
 *
 * Replaces fragile HTML strip_tags() + AES-128-ECB checks with:
 * 1. Deterministic canonical JSON serialization (recursive key sorting + strict typing).
 * 2. Constant-time HMAC-SHA256 envelope authentication (`hash_hmac` + `hash_equals`).
 * 3. Append-only Merkle audit chain linking each contract to the previous Merkle root.
 * 4. Field-level tamper diff analysis to pinpoint mutated contract attributes.
 */

class ContractEnvelope
{
    const SCHEMA_VERSION = '2.0.0';
    const GENESIS_ROOT = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Normalize and recursively sort an associative payload for canonical hashing.
     */
    public static function canonicalize(array $payload)
    {
        ksort($payload);
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = self::canonicalize($value);
            }
        }
        return $payload;
    }

    /**
     * Encode canonical payload into deterministic JSON without unescaped slashes/whitespace drift.
     */
    public static function canonicalJson(array $payload)
    {
        $sorted = self::canonicalize($payload);
        return json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Build and sign a canonical property contract envelope.
     */
    public static function issueContract(array $rawTerms, $secretKey, $prevMerkleRoot = self::GENESIS_ROOT)
    {
        if (!is_string($secretKey) || strlen($secretKey) < 16) {
            throw new InvalidArgumentException('Signing secret must be at least 16 bytes.');
        }
        if (!is_string($prevMerkleRoot) || !preg_match('/\A[0-9a-f]{64}\z/', $prevMerkleRoot)) {
            throw new InvalidArgumentException('Previous Merkle root must be a 64-char hex SHA-256 digest.');
        }

        $propertyUid = isset($rawTerms['property_uid']) ? trim((string) $rawTerms['property_uid']) : '';
        $sellerId = isset($rawTerms['seller_id']) ? (int) $rawTerms['seller_id'] : 0;
        $buyerId = isset($rawTerms['buyer_id']) ? (int) $rawTerms['buyer_id'] : 0;
        $priceInr = isset($rawTerms['price_inr']) ? round((float) $rawTerms['price_inr'], 2) : 0.0;
        $plotSizeSqm = isset($rawTerms['plot_size_sqm']) ? (int) $rawTerms['plot_size_sqm'] : 0;
        $type = isset($rawTerms['property_type']) && (string) $rawTerms['property_type'] === '0' ? 'LEASE' : 'PURCHASE';
        $leaseMonths = $type === 'LEASE' ? (int) ($rawTerms['lease_months'] ?? 0) : 0;

        if ($propertyUid === '' || $sellerId <= 0 || $buyerId <= 0 || $sellerId === $buyerId) {
            throw new InvalidArgumentException('Contract requires distinct valid seller and buyer IDs and property UID.');
        }
        if ($priceInr <= 0 || $plotSizeSqm <= 0) {
            throw new InvalidArgumentException('Contract requires positive price and plot size.');
        }
        if ($type === 'LEASE' && ($leaseMonths < 1 || $leaseMonths > 60)) {
            throw new InvalidArgumentException('Lease contract requires lease_months between 1 and 60.');
        }

        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'property_uid' => $propertyUid,
            'transaction_type' => $type,
            'seller_id' => $sellerId,
            'seller_name' => trim((string) ($rawTerms['seller_name'] ?? '')),
            'buyer_id' => $buyerId,
            'buyer_name' => trim((string) ($rawTerms['buyer_name'] ?? '')),
            'location' => trim((string) ($rawTerms['location'] ?? '')),
            'address' => trim((string) ($rawTerms['address'] ?? '')),
            'plot_size_sqm' => $plotSizeSqm,
            'price_inr' => number_format($priceInr, 2, '.', ''),
            'lease_months' => $leaseMonths,
            'issued_at' => trim((string) ($rawTerms['issued_at'] ?? gmdate('Y-m-d\TH:i:s\Z'))),
            'escrow_order_id' => trim((string) ($rawTerms['escrow_order_id'] ?? '')),
        ];

        $canonicalJson = self::canonicalJson($payload);
        $leafHash = hash('sha256', 'leaf:' . $canonicalJson);
        $merkleRoot = hash('sha256', 'node:' . $prevMerkleRoot . ':' . $leafHash);
        $signature = hash_hmac('sha256', $canonicalJson . '|' . $merkleRoot, $secretKey);

        return [
            'payload' => self::canonicalize($payload),
            'canonical_json' => $canonicalJson,
            'leaf_hash' => $leafHash,
            'prev_merkle_root' => $prevMerkleRoot,
            'merkle_root' => $merkleRoot,
            'algorithm' => 'HMAC-SHA256+MERKLE-SHA256',
            'signature' => $signature,
        ];
    }

    /**
     * Verify a signed contract envelope and return detailed verification telemetry.
     */
    public static function verifyContract(array $envelope, $secretKey, ?array $referencePayload = null)
    {
        if (!isset($envelope['payload']) || !is_array($envelope['payload'])) {
            return ['valid' => false, 'reason' => 'Missing contract payload array.', 'tampered_fields' => []];
        }
        $prevRoot = (string) ($envelope['prev_merkle_root'] ?? '');
        $claimedRoot = (string) ($envelope['merkle_root'] ?? '');
        $claimedLeaf = (string) ($envelope['leaf_hash'] ?? '');
        $claimedSig = (string) ($envelope['signature'] ?? '');

        if (!preg_match('/\A[0-9a-f]{64}\z/', $prevRoot) ||
            !preg_match('/\A[0-9a-f]{64}\z/', $claimedRoot) ||
            !preg_match('/\A[0-9a-f]{64}\z/', $claimedSig)) {
            return ['valid' => false, 'reason' => 'Malformed cryptographic digest or signature.', 'tampered_fields' => []];
        }

        $canonicalJson = self::canonicalJson($envelope['payload']);
        $computedLeaf = hash('sha256', 'leaf:' . $canonicalJson);
        $computedRoot = hash('sha256', 'node:' . $prevRoot . ':' . $computedLeaf);
        $expectedSig = hash_hmac('sha256', $canonicalJson . '|' . $computedRoot, $secretKey);

        $leafMatches = ($claimedLeaf === '' || hash_equals($claimedLeaf, $computedLeaf));
        $rootMatches = hash_equals($claimedRoot, $computedRoot);
        $sigMatches = hash_equals($expectedSig, $claimedSig);

        $tamperedFields = [];
        if (is_array($referencePayload)) {
            $tamperedFields = self::diffPayloads($referencePayload, $envelope['payload']);
        }

        if (!$leafMatches || !$rootMatches || !$sigMatches) {
            return [
                'valid' => false,
                'reason' => !$sigMatches
                    ? 'HMAC-SHA256 envelope signature mismatch (payload or Merkle chain altered).'
                    : 'Merkle audit chain hash mismatch.',
                'computed_leaf_hash' => $computedLeaf,
                'computed_merkle_root' => $computedRoot,
                'tampered_fields' => $tamperedFields,
            ];
        }

        return [
            'valid' => true,
            'reason' => 'Authentic canonical envelope and intact Merkle chain.',
            'computed_leaf_hash' => $computedLeaf,
            'computed_merkle_root' => $computedRoot,
            'tampered_fields' => [],
        ];
    }

    /**
     * Pinpoint exact field mutations between an original signed payload and a presented payload.
     */
    public static function diffPayloads(array $original, array $presented)
    {
        $diffs = [];
        $keys = array_unique(array_merge(array_keys($original), array_keys($presented)));
        sort($keys);
        foreach ($keys as $key) {
            $origVal = array_key_exists($key, $original) ? $original[$key] : null;
            $presVal = array_key_exists($key, $presented) ? $presented[$key] : null;
            if ($origVal !== $presVal) {
                $diffs[] = [
                    'field' => (string) $key,
                    'expected' => $origVal,
                    'actual' => $presVal,
                ];
            }
        }
        return $diffs;
    }
}
