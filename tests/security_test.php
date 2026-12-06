<?php
require_once __DIR__ . '/../api/classes/AuthorizationGate.php';
require_once __DIR__ . '/../api/classes/PropertySearch.php';
require_once __DIR__ . '/../api/classes/ContractEnvelope.php';
require_once __DIR__ . '/../api/classes/EscrowStateMachine.php';
require_once __DIR__ . '/../api/classes/HedonicValuationEngine.php';
require_once __DIR__ . '/../api/classes/NaturalLanguageSearch.php';

function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
class CountingHandler {
    public $calls = 0;
    public function handle($request) { $this->calls++; return 'handled'; }
}
$handler = new CountingHandler();
$redirect = function ($route) { return $route; };
$active = ['isActive' => 1, 'isEmailVerified' => 1, 'isKYC' => 1];
$load = function ($id) use ($active) { return $active; };

foreach ([[], ['isLoggedIn' => false, 'userId' => 1], ['isLoggedIn' => true, 'userId' => '1 OR 1=1']] as $session) {
    check(dispatchAuthorized(null, $handler, $session, $load, $redirect) === 'home', 'Invalid session was not denied');
}
check($handler->calls === 0, 'A denied session invoked its handler');
$session = ['isLoggedIn' => true, 'userId' => 1];
foreach ([false, ['isActive' => 0], ['isActive' => 1, 'isEmailVerified' => 0],
          ['isActive' => 1, 'isEmailVerified' => 1, 'isKYC' => 0]] as $user) {
    $loader = function ($id) use ($user) { return $user; };
    dispatchAuthorized(null, $handler, $session, $loader, $redirect);
}
check($handler->calls === 0, 'An invalid account invoked its handler');
$error = function ($id) { throw new RuntimeException('database unavailable'); };
check(dispatchAuthorized(null, $handler, $session, $error, $redirect) === 'home', 'Database error did not deny access');
check($handler->calls === 0, 'Database failure invoked handler');
check(dispatchAuthorized(null, $handler, $session, $load, $redirect) === 'handled', 'Valid account was rejected');
check($handler->calls === 1, 'Valid account should invoke the handler exactly once');

$attack = "x%' OR 1=1 --";
$query = buildPropertySearch(['0', '1'], '100', '500', '2026-01-01', ['2', '7'], ['1', '10'], $attack);
check($query !== false, 'Valid filter was rejected');
check(strpos($query[0], $attack) === false && $query[1]['search'] === '%' . $attack . '%', 'Search term was not bound');
check(strpos($query[0], ':location0') !== false && $query[1]['location0'] === 2, 'Location was not bound');
check(buildPropertySearch(['0'], '', '', '2026-01-01', ['2) OR 1=1 --'], ['1'], '') === false, 'Injected location was accepted');
check(buildPropertySearch(['0'], '', '', '2026-01-01', ['2'], ['1 OR 1=1'], '') === false, 'Injected amenity was accepted');
check(buildPropertySearch(['0 OR 1=1'], '', '', '2026-01-01', ['2'], ['1'], '') === false, 'Injected type was accepted');

// --- ContractEnvelope & Merkle Audit Chain Checks ---
$contractSecret = 'test_contract_signing_key_2026_32b';
$contract1 = ContractEnvelope::issueContract([
    'property_uid' => 'prop_willow_01',
    'property_type' => '1',
    'seller_id' => 10,
    'seller_name' => 'Aarav Mehta',
    'buyer_id' => 24,
    'buyer_name' => 'Diya Rao',
    'location' => 'North Quarter',
    'address' => '14 Willow Courtyard',
    'plot_size_sqm' => 210,
    'price_inr' => 7200000,
    'issued_at' => '2026-11-16T08:00:00Z',
    'escrow_order_id' => 'order_willow_01',
], $contractSecret);

$verified1 = ContractEnvelope::verifyContract($contract1, $contractSecret, $contract1['payload']);
check($verified1['valid'] === true, 'Authentic contract envelope failed verification');
check(empty($verified1['tampered_fields']), 'Authentic contract reported tampered fields');

// Chain a second contract onto contract1's Merkle root
$contract2 = ContractEnvelope::issueContract([
    'property_uid' => 'prop_parkside_02',
    'property_type' => '0',
    'lease_months' => 12,
    'seller_id' => 11,
    'seller_name' => 'Kabir Sen',
    'buyer_id' => 29,
    'buyer_name' => 'Neha Verma',
    'location' => 'Garden District',
    'address' => '8 Parkside Glass Studio',
    'plot_size_sqm' => 68,
    'price_inr' => 18000,
    'issued_at' => '2026-11-16T09:00:00Z',
    'escrow_order_id' => 'order_parkside_02',
], $contractSecret, $contract1['merkle_root']);

check($contract2['prev_merkle_root'] === $contract1['merkle_root'], 'Merkle chain link did not preserve previous root');
$verified2 = ContractEnvelope::verifyContract($contract2, $contractSecret, $contract2['payload']);
check($verified2['valid'] === true, 'Chained contract envelope failed verification');

// Tamper with price by 1 rupee and verify detection
$tampered = $contract1;
$tampered['payload']['price_inr'] = '7199999.00';
$tamperedCheck = ContractEnvelope::verifyContract($tampered, $contractSecret, $contract1['payload']);
check($tamperedCheck['valid'] === false, 'Tampered contract price was accepted');
check(count($tamperedCheck['tampered_fields']) === 1 && $tamperedCheck['tampered_fields'][0]['field'] === 'price_inr', 'Tamper diff did not pinpoint price_inr');

// --- EscrowStateMachine, Concurrency & Idempotency Checks ---
$escrow = new EscrowStateMachine('escrow_test_webhook_secret_key_2026');
$escrow->registerProperty('prop_willow_01', 10, 7200000, '1', 0);

// Buyer 24 reserves at version 1
$resA = $escrow->reserveProperty('prop_willow_01', 24, 1, 'idem_res_buyer24', 1760000000);
check($resA['ok'] === true && $resA['state'] === 'RESERVED' && $resA['version'] === 2, 'Primary reservation failed');

// Idempotent retry by Buyer 24 returns exact cached response without bumping version
$resARetry = $escrow->reserveProperty('prop_willow_01', 24, 1, 'idem_res_buyer24', 1760000005);
check($resARetry['ok'] === true && $resARetry['idempotent_replay'] === true && $resARetry['order_id'] === $resA['order_id'], 'Idempotent reservation retry failed');

// Concurrent race condition: Buyer 99 attempts to reserve with stale version 1
$resB = $escrow->reserveProperty('prop_willow_01', 99, 1, 'idem_res_buyer99', 1760000002);
check($resB['ok'] === false && $resB['code'] === 409, 'Concurrent buyer race condition with stale version was not rejected');

// Key reuse with different buyer parameter is rejected with 409
$reuseConflict = $escrow->reserveProperty('prop_willow_01', 99, 1, 'idem_res_buyer24', 1760000003);
check($reuseConflict['ok'] === false && $reuseConflict['code'] === 409, 'Idempotency key reuse with altered payload was not rejected');

// Forged webhook signature is rejected
$badSettle = $escrow->confirmEscrowAndSettle($resA['order_id'], 'pay_001', str_repeat('a', 64), 24, $resA['amount_paise'], 'idem_settle_bad', 1760000050);
check($badSettle['ok'] === false && $badSettle['code'] === 403, 'Forged payment signature was accepted');

// Valid signature settles atomically
$validSig = $escrow->signGatewayPayment($resA['order_id'], 'pay_001', $resA['amount_paise'], 'prop_willow_01', 24);
$settled = $escrow->confirmEscrowAndSettle($resA['order_id'], 'pay_001', $validSig, 24, $resA['amount_paise'], 'idem_settle_ok', 1760000060);
check($settled['ok'] === true && $settled['state'] === 'SETTLED' && $settled['buyer_id'] === 24, 'Valid escrow settlement failed');

// --- HedonicValuationEngine Checks ---
$val = HedonicValuationEngine::evaluate([
    'plot_size_sqm' => 210,
    'price_inr' => 7200000,
    'location_id' => 1,
    'property_type' => '1',
    'sunlight_score' => 88,
    'amenities' => [1, 3, 4],
]);
check($val['fair_price_inr'] > $val['listed_price_inr'] && $val['deal_verdict'] === 'UNDERVALUED_GEM', 'Hedonic valuation did not identify undervalued listing');
check($val['yield_metrics']['net_cap_rate_pct'] > 0, 'Net cap rate should be positive');

// --- NaturalLanguageSearch Checks ---
$nl = NaturalLanguageSearch::parseAndCompile('sale under 75L in North Quarter with solar and terrace by 2026-12-01');
check($nl !== false, 'Natural language query failed to compile');
check($nl['ast']['types'] === ['1'] && $nl['ast']['max_budget'] === '7500000', 'NL parser did not extract sale type and 75L budget');
check(in_array('1', $nl['ast']['locations'], true) && in_array('1', $nl['ast']['amenities'], true), 'NL parser did not extract location and solar amenity');

echo "Authorization, listing-filter, cryptographic contract, atomic escrow, hedonic valuation, and NL-search checks passed.\n";
