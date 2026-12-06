"""
Static Security Invariants, Schema Integrity, Fraud Monitor, and Real SQLite Concurrency Tests.

Runs locally using only Python 3 stdlib + Node.js (zero external dependencies) and also executes in CI.
"""
import json
from pathlib import Path
import re
import sqlite3
import subprocess
import tempfile
import threading
import unittest


REPO = Path(__file__).resolve().parents[1]


class SecurityInvariantsAndConcurrencyTests(unittest.TestCase):
    def _php_files(self):
        return [
            p for p in REPO.rglob('*.php')
            if '.git' not in p.parts and 'vendor' not in p.parts
        ]

    def test_zero_hardcoded_secrets_or_insecure_primitives_in_php(self):
        forbidden = [
            ('hardcoded_gmail_password', r'frhw\s+ifpg|fcs\.cyb3rc1ph3r@gmail\.com'),
            ('hardcoded_razorpay_key', r'rzp_test_|61e3e1c9d061'),
            ('hardcoded_db_password', r'dbKaP@ssLelo|cybercipher'),
            ('hardcoded_server_key_const', r'Config::SERVER_PRIVATE_KEY|Cyb3rC1ph3r@'),
            ('runtime_aes_ecb_call', r'openssl_(encrypt|decrypt)\s*\([^;]*AES-128-ECB'),
            ('tls_verification_disabled', r'CURLOPT_SSL_VERIFYPEER\s*=>\s*(0|false)'),
            ('trim_precedence_bug', r'trim\s*\(\s*\$[^)]*=='),
            ('unrestricted_unserialize', r'unserialize\s*\(\s*\$[^,)]+\)'),
            ('csrf_get_acceptance', r'\$_GET\s*\[\s*\$this->inputName\s*\]'),
        ]
        php_files = self._php_files()
        self.assertGreaterEqual(len(php_files), 40)
        for path in php_files:
            content = path.read_text(encoding='utf-8', errors='ignore')
            self.assertEqual(
                content.count('{'),
                content.count('}'),
                f'Unbalanced braces in {path.relative_to(REPO)}',
            )
            # Guard against PHP case-insensitive method redeclaration inside single-class files
            if len(re.findall(r'^\s*class\s+[A-Za-z_]', content, re.M)) == 1:
                seen_methods = {}
                for fn in re.findall(r'\bfunction\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(', content):
                    low = fn.lower()
                    self.assertNotIn(
                        low,
                        seen_methods,
                        f'Duplicate case-insensitive method {fn} in {path.relative_to(REPO)}',
                    )
                    seen_methods[low] = fn
            for name, pattern in forbidden:
                self.assertIsNone(
                    re.search(pattern, content),
                    f'Security invariant violated ({name}) in {path.relative_to(REPO)}',
                )

    def test_idor_ownership_and_csrf_post_routes_enforced(self):
        prop_routes = (REPO / 'routes/property.php').read_text(encoding='utf-8')
        prop_model = (REPO / 'api/classes/Property.class.php').read_text(encoding='utf-8')
        user_routes = (REPO / 'routes/user.php').read_text(encoding='utf-8')

        # Edit GET & POST and Remove POST must enforce created_by === userId
        self.assertIn('idor_property_edit_form_blocked', prop_routes)
        self.assertIn('idor_property_edit_post_blocked', prop_routes)
        self.assertIn('idor_property_remove_blocked', prop_routes)
        self.assertNotIn("$app->get('/property/{uid}/remove'", prop_routes)
        self.assertIn("$app->post('/property/{uid}/remove'", prop_routes)

        # Contract download must require isSold === 1 and party membership
        self.assertIn("(int) $propertyDetail['isSold'] !== 1", prop_routes)
        self.assertIn('unauthorized_contract_download', prop_routes)

        # Defense-in-depth ownership check at SQL layer
        self.assertIn('AND created_by = :owner_id AND isSold = 0', prop_model)

        # Logout & resendOTP converted from GET to CSRF-protected POST
        self.assertNotIn("$app->get('/logout'", user_routes)
        self.assertIn("$app->post('/logout'", user_routes)
        self.assertNotIn("$app->get('/resendOTP'", user_routes)
        self.assertIn("$app->post('/resendOTP'", user_routes)

        # No KYC if(true) bypass remaining
        self.assertNotIn('if(true)', user_routes.replace(' ', ''))

    def test_modernized_sql_schema_constraints(self):
        ddl = (REPO / 'migrations/001_modernized_schema.sql').read_text(encoding='utf-8')
        self.assertNotIn('ENGINE=MyISAM', ddl)
        self.assertNotIn('CHARSET=latin1', ddl)
        self.assertNotIn('$2y$10$', ddl, 'Committed password hashes must not exist in schema DDL')
        for required in [
            'DECIMAL(12,2)',
            'uq_property_uid',
            'idx_property_search',
            'property_amenities',
            'idempotency_keys',
            'contract_envelopes',
            'security_audit_log',
            'escrow_state',
            '`version` INT UNSIGNED NOT NULL DEFAULT 1',
            'FOREIGN KEY',
        ]:
            self.assertIn(required, ddl)

    def test_fcs_zip_removed_and_env_example_clean(self):
        self.assertFalse((REPO / 'FCS.zip').exists(), 'Legacy 27MB FCS.zip archive should not remain in workspace')
        env_example = (REPO / '.env.example').read_text(encoding='utf-8')
        for var in ['DB_PASS=', 'CONTRACT_SIGNING_KEY=', 'ESCROW_WEBHOOK_SECRET=', 'PAYMENT_SANDBOX_MODE=']:
            self.assertIn(var, env_example)

    def test_optimistic_lock_prevents_oversell_under_50_concurrent_buyers(self):
        with tempfile.TemporaryDirectory(prefix='ecom-concurrency-test-') as tmp:
            db_path = Path(tmp) / 'escrow.db'
            conn = sqlite3.connect(str(db_path))
            conn.execute('PRAGMA journal_mode=WAL')
            conn.execute('CREATE TABLE property (property_uid TEXT PRIMARY KEY, state TEXT, isSold INTEGER, buyer_id INTEGER, version INTEGER)')
            conn.execute('CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT, property_uid TEXT, buyer_id INTEGER, idempotency_key TEXT UNIQUE)')
            conn.execute("INSERT INTO property VALUES ('prop_race_01', 'LISTED', 0, NULL, 1)")
            conn.commit()
            conn.close()

            n_buyers = 50
            barrier = threading.Barrier(n_buyers)
            winners = []
            conflicts = []
            lock = threading.Lock()

            def attempt_buy(buyer_id):
                c = sqlite3.connect(str(db_path), timeout=30.0, isolation_level=None)
                barrier.wait()
                try:
                    c.execute('BEGIN IMMEDIATE')
                    cur = c.execute(
                        "UPDATE property SET state='SETTLED', isSold=1, buyer_id=?, version=version+1 "
                        "WHERE property_uid='prop_race_01' AND state='LISTED' AND version=1",
                        (buyer_id,),
                    )
                    if cur.rowcount == 1:
                        c.execute(
                            "INSERT INTO payment(property_uid, buyer_id, idempotency_key) VALUES ('prop_race_01', ?, ?)",
                            (buyer_id, f'idem_{buyer_id}'),
                        )
                        c.execute('COMMIT')
                        with lock:
                            winners.append(buyer_id)
                    else:
                        c.execute('ROLLBACK')
                        with lock:
                            conflicts.append(buyer_id)
                except sqlite3.Error:
                    try:
                        c.execute('ROLLBACK')
                    except sqlite3.Error:
                        pass
                    with lock:
                        conflicts.append(buyer_id)
                finally:
                    c.close()

            threads = [threading.Thread(target=attempt_buy, args=(i,)) for i in range(1, n_buyers + 1)]
            for t in threads:
                t.start()
            for t in threads:
                t.join()

            verify = sqlite3.connect(str(db_path))
            pay_count = verify.execute('SELECT COUNT(*) FROM payment').fetchone()[0]
            prop_row = verify.execute("SELECT state, isSold, version FROM property WHERE property_uid='prop_race_01'").fetchone()
            verify.close()

            self.assertEqual(len(winners), 1, 'Exactly one buyer must settle')
            self.assertEqual(len(conflicts), n_buyers - 1, 'All other 49 concurrent buyers must get conflict')
            self.assertEqual(pay_count, 1, 'Exactly one payment record must exist')
            self.assertEqual(prop_row, ('SETTLED', 1, 2))

    def test_fraud_anomaly_monitor_js_engine_via_node(self):
        harness = r"""
const fs = require('fs');
const vm = require('vm');
const code = fs.readFileSync('demo/demo.js', 'utf8');
const makeEl = () => ({
  value: '13.5', textContent: '', innerHTML: '', className: '', hidden: false,
  style: {}, dataset: {}, width: 720, height: 440,
  classList: { toggle() {}, add() {}, remove() {} },
  addEventListener() {}, querySelector() { return makeEl(); },
  getContext() {
    return { createLinearGradient: () => ({ addColorStop() {} }), fillRect() {}, clearRect() {},
      beginPath() {}, moveTo() {}, lineTo() {}, closePath() {}, stroke() {}, fill() {},
      save() {}, restore() {}, setLineDash() {}, fillText() {}, strokeRect() {}, arc() {} };
  }
});
const els = {};
const sandbox = {
  TextEncoder, Uint8Array, Uint32Array, DataView, Math, Number, String, Object, Array, JSON,
  parseFloat, parseInt, console,
  window: { addEventListener() {} },
  document: {
    querySelector(s) { if (!els[s]) els[s] = makeEl(); return els[s]; },
    querySelectorAll() { return []; }
  }
};
els['#type'] = makeEl(); els['#type'].value = 'all';
els['#district-filter'] = makeEl(); els['#district-filter'].value = 'all';
els['#verdict-filter'] = makeEl(); els['#verdict-filter'].value = 'all';
els['#nl-query'] = makeEl(); els['#nl-query'].value = '';
vm.runInNewContext(code + '\n;globalThis.__fn = evaluateTransactionRisk;', sandbox);
const fn = sandbox.__fn;
console.log(JSON.stringify({
  clean: fn({ buyer_id: 24, seller_id: 10, buyer_ip: '203.0.113.1', seller_ip: '198.51.100.2', quoted_price_inr: 7200000, current_price_inr: 7200000, is_kyc_verified: true }),
  selfDeal: fn({ buyer_id: 10, seller_id: 10, buyer_ip: '203.0.113.1', seller_ip: '203.0.113.1', is_kyc_verified: true }),
  priceTamper: fn({ buyer_id: 24, seller_id: 10, quoted_price_inr: 100000, current_price_inr: 7200000, is_kyc_verified: true }),
  otpBait: fn({ buyer_id: 77, seller_id: 10, failed_otp_15m: 6, hedonic_delta_pct: -55, is_kyc_verified: false })
}));
"""
        proc = subprocess.run(['node', '-e', harness], cwd=REPO, capture_output=True, text=True, check=True)
        res = json.loads(proc.stdout.strip())
        self.assertEqual(res['clean']['action'], 'ALLOW')
        self.assertEqual(res['clean']['risk_score'], 0)
        self.assertEqual(res['selfDeal']['action'], 'BLOCK_AND_ALERT')
        self.assertEqual(res['priceTamper']['action'], 'BLOCK_AND_ALERT')
        self.assertEqual(res['otpBait']['action'], 'BLOCK_AND_ALERT')
        self.assertGreaterEqual(len(res['otpBait']['signals']), 3)


if __name__ == '__main__':
    unittest.main()
