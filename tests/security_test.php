<?php
require_once __DIR__ . '/../api/classes/AuthorizationGate.php';
require_once __DIR__ . '/../api/classes/PropertySearch.php';
require_once __DIR__ . '/../api/classes/ContractEnvelope.php';
require_once __DIR__ . '/../api/classes/EscrowStateMachine.php';
require_once __DIR__ . '/../api/classes/HedonicValuationEngine.php';
require_once __DIR__ . '/../api/classes/NaturalLanguageSearch.php';
require_once __DIR__ . '/../api/classes/RateLimiter.php';
require_once __DIR__ . '/../api/classes/FileUploadGuard.php';
require_once __DIR__ . '/../api/classes/SecurityAnomalyMonitor.php';
require_once __DIR__ . '/../api/classes/SecurityBootstrap.php';
require_once __DIR__ . '/../api/classes/Functions.class.php';
require_once __DIR__ . '/../api/classes/API.class.php';
require_once __DIR__ . '/../api/classes/QueryCache.php';
require_once __DIR__ . '/../files/include/php-csrf.php';

set_exception_handler(function (Throwable $e) {
    $msg = sprintf('%s: %s (%s:%d)', get_class($e), $e->getMessage(), basename($e->getFile()), $e->getLine());
    fwrite(STDERR, "::error::{$msg}\n");
    exit(1);
});

function check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class CountingHandler {
    public $calls = 0;
    public function handle($request) {
        $this->calls++;
        return 'handled';
    }
}

// 1. AuthorizationGate deny-before-dispatch checks
$handler = new CountingHandler();
$redirect = function ($route) { return $route; };
$active = ['isActive' => 1, 'isEmailVerified' => 1, 'isKYC' => 1];
$load = function ($id) use ($active) { return $active; };

foreach ([[], ['isLoggedIn' => false, 'userId' => 1], ['isLoggedIn' => true, 'userId' => '1 OR 1=1']] as $session) {
    check(dispatchAuthorized(null, $handler, $session, $load, $redirect) === 'home', 'Invalid session was not denied');
}
check($handler->calls === 0, 'A denied session invoked its handler');

$session = ['isLoggedIn' => true, 'userId' => 1];
foreach ([false, ['isActive' => 0], ['isActive' => 1, 'isEmailVerified' => 0], ['isActive' => 1, 'isEmailVerified' => 1, 'isKYC' => 0]] as $user) {
    $loader = function ($id) use ($user) { return $user; };
    dispatchAuthorized(null, $handler, $session, $loader, $redirect);
}
check($handler->calls === 0, 'An invalid account invoked its handler');

$error = function ($id) { throw new RuntimeException('database unavailable'); };
check(dispatchAuthorized(null, $handler, $session, $error, $redirect) === 'home', 'Database error did not deny access');
check($handler->calls === 0, 'Database failure invoked handler');
check(dispatchAuthorized(null, $handler, $session, $load, $redirect) === 'handled', 'Valid account was rejected');
check($handler->calls === 1, 'Valid account should invoke the handler exactly once');

// 2. Parameterized PropertySearch + sorting & pagination checks
$attack = "x%' OR 1=1 --";
$query = buildPropertySearch(['0', '1'], '100', '500', '2026-01-01', ['2', '7'], ['1', '10'], $attack, 'price_asc', 2, 15);
check($query !== false, 'Valid filter was rejected');
check(strpos($query[0], $attack) === false && $query[1]['search'] === '%' . $attack . '%', 'Search term was not bound');
check(strpos($query[0], ':location0') !== false && $query[1]['location0'] === 2, 'Location was not bound');
check(strpos($query[0], 'ORDER BY p.price ASC') !== false, 'Allowlisted sort was not applied');
check(strpos($query[0], 'LIMIT 15 OFFSET 15') !== false, 'Pagination LIMIT/OFFSET was not applied');
check(buildPropertySearch(['0'], '', '', '2026-01-01', ['2) OR 1=1 --'], ['1'], '') === false, 'Injected location was accepted');
check(buildPropertySearch(['0'], '', '', '2026-01-01', ['2'], ['1 OR 1=1'], '') === false, 'Injected amenity was accepted');
check(buildPropertySearch(['0 OR 1=1'], '', '', '2026-01-01', ['2'], ['1'], '') === false, 'Injected type was accepted');

// 3. Hardened php-csrf: reject $_GET, persist single-use consumption, reject array injection
$_SESSION = [];
$_POST = [];
$_GET = [];
$csrf = new CSRF('test-csrf', 'token', 300, 64);
$tok = $csrf->string('editlisting-form', 300, 1);
$_GET['token'] = $tok;
check($csrf->validate('editlisting-form') === false, 'CSRF accepted token via $_GET');
unset($_GET['token']);

$_POST['token'] = [$tok];
check($csrf->validate('editlisting-form') === false, 'CSRF accepted array token');

$_POST['token'] = $tok;
check($csrf->validate('editlisting-form') === true, 'Valid POST CSRF token failed');
// Reload fresh instance from $_SESSION to verify single-use consumption was persisted!
$csrfReloaded = new CSRF('test-csrf', 'token', 300, 64);
check($csrfReloaded->validate('editlisting-form') === false, 'Replayed CSRF token was accepted across instances');

// 4. RateLimiter sliding-window & reset checks
$limiter = new RateLimiter(null, true);
for ($i = 0; $i < 3; $i++) {
    $res = $limiter->consume('login', '198.51.100.7', 3, 60, 1000 + $i);
    check($res['allowed'] === true, 'Rate limiter rejected request within quota');
}
$blocked = $limiter->consume('login', '198.51.100.7', 3, 60, 1010);
check($blocked['allowed'] === false && $blocked['retry_after'] > 0, 'Rate limiter failed to throttle excess attempts');
$afterWindow = $limiter->consume('login', '198.51.100.7', 3, 60, 1070);
check($afterWindow['allowed'] === true, 'Rate limiter did not recover after sliding window expired');

// 5. FileUploadGuard magic-byte, size, and path-traversal checks
check(FileUploadGuard::validatePdfBuffer("%PDF-1.7\n1 0 obj\n")['ok'] === true, 'Valid PDF magic header rejected');
check(FileUploadGuard::validatePdfBuffer("<html><script>alert(1)</script></html>")['ok'] === false, 'HTML disguised as PDF was accepted');
check(FileUploadGuard::validatePdfBuffer("%PDF-1.7" . str_repeat('A', 6 * 1024 * 1024))['ok'] === false, 'Oversized PDF (>5MB) was accepted');
check(FileUploadGuard::validateImageBuffer("\x89PNG\r\n\x1A\n" . str_repeat("\x00", 16))['ok'] === true, 'Valid PNG header rejected');
check(FileUploadGuard::validateImageBuffer("<?php system(\$_GET['c']); ?>")['ok'] === false, 'PHP polyglot disguised as image was accepted');
check(FileUploadGuard::safeUnlink(__DIR__, '../index.php') === false, 'safeUnlink allowed path traversal');

// 6. Functions SQL identifier allowlist & SSRF guard checks
$caughtInvalidIdent = false;
try {
    Functions::assertAllowedTableColumn('users; DROP TABLE users;--', 'email');
} catch (InvalidArgumentException $e) {
    $caughtInvalidIdent = true;
}
check($caughtInvalidIdent === true, 'Functions::assertAllowedTableColumn allowed arbitrary SQL identifier');
check(API::isSafeUrl('http://169.254.169.254/latest/meta-data/') === false, 'SSRF guard allowed cloud metadata endpoint');
check(API::isSafeUrl('https://kyc.example.com/v1/verify') === true, 'SSRF guard rejected valid HTTPS endpoint');

// 7. SecurityBootstrap password strength, escaping, and security headers
check(SecurityBootstrap::validatePasswordStrength('weak')['ok'] === false, 'Weak password was accepted');
check(SecurityBootstrap::validatePasswordStrength('StrongPass2026')['ok'] === true, 'Strong password was rejected');
check(SecurityBootstrap::escape('<script>"x"</script>') === '&lt;script&gt;&quot;x&quot;&lt;/script&gt;', 'XSS escape helper failed');
$headers = SecurityBootstrap::securityHeaders(true);
check(isset($headers['Content-Security-Policy']) && $headers['X-Frame-Options'] === 'DENY' && isset($headers['Strict-Transport-Security']), 'Required OWASP security headers missing');

// 8. QueryCache TTL & namespace invalidation
$cache = new QueryCache(null, true);
$calls = 0;
$v1 = $cache->remember('k1', 60, function () use (&$calls) { $calls++; return ['rows' => 5]; });
$v2 = $cache->remember('k1', 60, function () use (&$calls) { $calls++; return ['rows' => 99]; });
check($calls === 1 && $v1['rows'] === 5 && $v2['rows'] === 5, 'QueryCache did not serve cached value');
$ns1 = $cache->getNamespaceVersion('properties');
$ns2 = $cache->bumpNamespace('properties');
check($ns2 === $ns1 + 1, 'QueryCache namespace bump failed');

// 9. ContractEnvelope & Merkle Audit Chain checks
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
check($verified1['valid'] === true && empty($verified1['tampered_fields']), 'Authentic contract envelope failed verification');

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
check($contract2['prev_merkle_root'] === $contract1['merkle_root'], 'Merkle chain link broken');
check(ContractEnvelope::verifyContract($contract2, $contractSecret, $contract2['payload'])['valid'] === true, 'Chained contract failed verification');

$tampered = $contract1;
$tampered['payload']['price_inr'] = '7199999.00';
$tamperedCheck = ContractEnvelope::verifyContract($tampered, $contractSecret, $contract1['payload']);
check($tamperedCheck['valid'] === false && count($tamperedCheck['tampered_fields']) === 1 && $tamperedCheck['tampered_fields'][0]['field'] === 'price_inr', 'Tamper diff failed to pinpoint price_inr');

// 10. EscrowStateMachine, Concurrency & Idempotency checks
$escrow = new EscrowStateMachine('escrow_test_webhook_secret_key_2026');
$escrow->registerProperty('prop_willow_01', 10, 7200000, '1', 0);

$resA = $escrow->reserveProperty('prop_willow_01', 24, 1, 'idem_res_buyer24', 1760000000);
check($resA['ok'] === true && $resA['state'] === 'RESERVED' && $resA['version'] === 2, 'Primary reservation failed');

$resARetry = $escrow->reserveProperty('prop_willow_01', 24, 1, 'idem_res_buyer24', 1760000005);
check($resARetry['ok'] === true && $resARetry['idempotent_replay'] === true && $resARetry['order_id'] === $resA['order_id'], 'Idempotent reservation retry failed');

$resB = $escrow->reserveProperty('prop_willow_01', 99, 1, 'idem_res_buyer99', 1760000002);
check($resB['ok'] === false && $resB['code'] === 409, 'Concurrent buyer race was not rejected with 409');

$reuseConflict = $escrow->reserveProperty('prop_willow_01', 99, 1, 'idem_res_buyer24', 1760000003);
check($reuseConflict['ok'] === false && $reuseConflict['code'] === 409, 'Idempotency key reuse with different payload was not rejected');

$badSettle = $escrow->confirmEscrowAndSettle($resA['order_id'], 'pay_001', str_repeat('a', 64), 24, $resA['amount_paise'], 'idem_settle_bad', 1760000050);
check($badSettle['ok'] === false && $badSettle['code'] === 403, 'Forged payment signature was accepted');

$validSig = $escrow->signGatewayPayment($resA['order_id'], 'pay_001', $resA['amount_paise'], 'prop_willow_01', 24);
$settled = $escrow->confirmEscrowAndSettle($resA['order_id'], 'pay_001', $validSig, 24, $resA['amount_paise'], 'idem_settle_ok', 1760000060);
check($settled['ok'] === true && $settled['state'] === 'SETTLED' && $settled['buyer_id'] === 24, 'Valid escrow settlement failed');

// 11. SecurityAnomalyMonitor fraud & manipulation checks
$cleanRisk = SecurityAnomalyMonitor::evaluateTransaction([
    'buyer_id' => 24, 'seller_id' => 10, 'buyer_ip' => '203.0.113.10', 'seller_ip' => '198.51.100.20',
    'quoted_price_inr' => 7200000, 'current_price_inr' => 7200000, 'is_kyc_verified' => true,
]);
check($cleanRisk['action'] === SecurityAnomalyMonitor::ACTION_ALLOW && $cleanRisk['risk_score'] === 0, 'Clean transaction was flagged');

$selfDealRisk = SecurityAnomalyMonitor::evaluateTransaction([
    'buyer_id' => 10, 'seller_id' => 10, 'buyer_ip' => '203.0.113.10', 'seller_ip' => '203.0.113.10',
    'is_kyc_verified' => true,
]);
check($selfDealRisk['action'] === SecurityAnomalyMonitor::ACTION_BLOCK && $selfDealRisk['risk_score'] >= 70, 'Self-dealing collusion was not blocked');

$tamperPriceRisk = SecurityAnomalyMonitor::evaluateTransaction([
    'buyer_id' => 24, 'seller_id' => 10, 'quoted_price_inr' => 100000, 'current_price_inr' => 7200000,
    'is_kyc_verified' => true,
]);
check($tamperPriceRisk['action'] === SecurityAnomalyMonitor::ACTION_BLOCK, 'Checkout price tampering was not blocked');

// 12. HedonicValuationEngine & NaturalLanguageSearch checks
$val = HedonicValuationEngine::evaluate([
    'plot_size_sqm' => 210, 'price_inr' => 7200000, 'location_id' => 1,
    'property_type' => '1', 'sunlight_score' => 88, 'amenities' => [1, 3, 4],
]);
check($val['fair_price_inr'] > $val['listed_price_inr'] && $val['deal_verdict'] === 'UNDERVALUED_GEM', 'Hedonic valuation failed');
check($val['yield_metrics']['net_cap_rate_pct'] > 0, 'Net cap rate should be positive');

$nl = NaturalLanguageSearch::parseAndCompile('sale under 75L in North Quarter with solar and terrace by 2026-12-01');
check($nl !== false && $nl['ast']['types'] === ['1'] && $nl['ast']['max_budget'] === '7500000', 'NL search compilation failed');

echo "All 12 PHP security, authorization, CSRF, upload, rate-limit, escrow, fraud, crypto, hedonic, and NL-search regression suites passed.\n";
