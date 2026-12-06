"""Automated verification for the Flagship PropTech Studio (demo/) and backend security engines."""
import hashlib
import hmac
import json
from pathlib import Path
import subprocess
import unittest


REPO = Path(__file__).resolve().parents[1]


class FlagshipStudioTests(unittest.TestCase):
    def test_backend_engine_files_and_contracts_exist(self):
        expected_classes = {
            'api/classes/ContractEnvelope.php': ['class ContractEnvelope', 'function issueContract', 'function verifyContract', 'function diffPayloads'],
            'api/classes/EscrowStateMachine.php': ['class EscrowStateMachine', 'function reserveProperty', 'function confirmEscrowAndSettle', 'function signGatewayPayment'],
            'api/classes/HedonicValuationEngine.php': ['class HedonicValuationEngine', 'function evaluate'],
            'api/classes/NaturalLanguageSearch.php': ['class NaturalLanguageSearch', 'function parseAndCompile', 'function parseIndianAmount'],
            'api/classes/SecurityAnomalyMonitor.php': ['class SecurityAnomalyMonitor', 'function evaluateTransaction'],
            'api/classes/FileUploadGuard.php': ['class FileUploadGuard', 'function validatePdfBuffer', 'function validateImageBuffer', 'function safeUnlink'],
            'api/classes/RateLimiter.php': ['class RateLimiter', 'function consume', 'function reset'],
            'api/classes/SecurityBootstrap.php': ['class SecurityBootstrap', 'function startSecureSession', 'function securityHeaders'],
        }
        for rel_path, signatures in expected_classes.items():
            full_path = REPO / rel_path
            self.assertTrue(full_path.is_file(), f'Missing {rel_path}')
            source = full_path.read_text(encoding='utf-8')
            for sig in signatures:
                self.assertIn(sig, source, f'Missing {sig} in {rel_path}')
            self.assertEqual(source.count('{'), source.count('}'), f'Unbalanced braces in {rel_path}')

    def test_demo_html_and_css_workspaces(self):
        html = (REPO / 'demo/index.html').read_text(encoding='utf-8')
        for section_id in ['listings-workspace', 'spatial-workspace', 'quant-workspace', 'security-workspace',
                           'arch-canvas', 'mc-canvas', 'nl-query', 'escrow-audit-log', 'tamper-diff-report']:
            self.assertIn(f'id="{section_id}"', html)
        self.assertEqual(html.count('<article '), 6)

    def test_demo_js_crypto_nl_quant_and_escrow_via_node(self):
        harness = r"""
const fs = require('fs');
const vm = require('vm');
const code = fs.readFileSync('demo/demo.js', 'utf8');

const elements = {};
function makeEl(id = '') {
  return {
    id,
    value: '13.5',
    textContent: '',
    innerHTML: '',
    className: '',
    hidden: false,
    style: {},
    dataset: {},
    width: 720,
    height: 440,
    classList: { toggle() {}, add() {}, remove() {} },
    addEventListener() {},
    querySelector() { return makeEl(); },
    getContext() {
      return {
        createLinearGradient: () => ({ addColorStop() {} }),
        fillRect() {}, clearRect() {}, beginPath() {}, moveTo() {}, lineTo() {},
        closePath() {}, stroke() {}, fill() {}, save() {}, restore() {},
        setLineDash() {}, fillText() {}, strokeRect() {}, arc() {}
      };
    }
  };
}
const sandbox = {
  TextEncoder,
  Uint8Array,
  Uint32Array,
  DataView,
  Math,
  Number,
  String,
  Object,
  Array,
  JSON,
  parseFloat,
  parseInt,
  console,
  window: { addEventListener() {} },
  document: {
    querySelector(sel) {
      if (!elements[sel]) elements[sel] = makeEl(sel);
      return elements[sel];
    },
    querySelectorAll(sel) {
      if (sel === '#listings article') {
        return [
          { dataset: { id: 'prop_willow_01', type: 'sale', location: '1', price: '7200000', amenities: '1,3,4' }, hidden: false, classList: { toggle() {} }, querySelector: () => makeEl(), addEventListener() {} },
          { dataset: { id: 'prop_parkside_02', type: 'rent', location: '2', price: '18000', amenities: '2,4,6' }, hidden: false, classList: { toggle() {} }, querySelector: () => makeEl(), addEventListener() {} },
          { dataset: { id: 'prop_terrace_03', type: 'sale', location: '3', price: '5400000', amenities: '1,3,5' }, hidden: false, classList: { toggle() {} }, querySelector: () => makeEl(), addEventListener() {} }
        ];
      }
      return [];
    }
  }
};
elements['#type'] = makeEl('#type'); elements['#type'].value = 'all';
elements['#district-filter'] = makeEl('#district-filter'); elements['#district-filter'].value = 'all';
elements['#verdict-filter'] = makeEl('#verdict-filter'); elements['#verdict-filter'].value = 'all';
elements['#nl-query'] = makeEl('#nl-query'); elements['#nl-query'].value = '';

vm.runInNewContext(code + '\n;globalThis.__exports = { sha256Hex, hmacSha256Hex, evaluateHedonic, PROPERTIES, compileNaturalLanguageQuery, verifyLiveContractStudio, getBaseline: () => signedContractBaseline };', sandbox);
const api = sandbox.__exports;

const out = {
  sha256_abc: api.sha256Hex('abc'),
  hmac_test: api.hmacSha256Hex('canonical_payload|merkle_root', 'test_contract_signing_key_2026_32b'),
  willow_val: api.evaluateHedonic(api.PROPERTIES.prop_willow_01, 18),
  nl_sale: api.compileNaturalLanguageQuery('sale under 80L in North Quarter with solar and terrace', 'all', 'all'),
  nl_sqli: api.compileNaturalLanguageQuery("sale \"x%' OR 1=1 --\"", 'all', 'all')
};

elements['#contract-price-input'].value = '6200000.00';
api.verifyLiveContractStudio();
out.tamper_status = elements['#modern-crypto-status'].textContent;
out.tamper_diff = elements['#tamper-diff-report'].innerHTML;

const base = api.getBaseline();
elements['#contract-price-input'].value = base.price_inr;
elements['#contract-clause-input'].value = base.clause + ' <!-- HIDDEN -->';
api.verifyLiveContractStudio();
out.html_bypass_legacy = elements['#legacy-crypto-status'].textContent;
out.html_bypass_modern = elements['#modern-crypto-status'].textContent;

console.log(JSON.stringify(out));
"""
        proc = subprocess.run(
            ['node', '-e', harness],
            cwd=REPO,
            capture_output=True,
            text=True,
            check=True,
        )
        data = json.loads(proc.stdout.strip())

        # 1. Verify NIST SHA-256('abc')
        self.assertEqual(
            data['sha256_abc'],
            'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
        )
        # 2. Verify HMAC-SHA256 against Python stdlib hmac
        expected_hmac = hmac.new(
            b'test_contract_signing_key_2026_32b',
            b'canonical_payload|merkle_root',
            hashlib.sha256,
        ).hexdigest()
        self.assertEqual(data['hmac_test'], expected_hmac)

        # 3. Verify Hedonic valuation identifies Willow House as UNDERVALUED_GEM
        self.assertEqual(data['willow_val']['verdict'], 'UNDERVALUED_GEM')
        self.assertGreater(data['willow_val']['fairPrice'], data['willow_val']['listedPrice'])
        self.assertGreater(data['willow_val']['netCapRate'], 0)

        # 4. Verify NL-to-SQL compiler & SQLi isolation
        self.assertEqual(data['nl_sale']['effectiveTypes'], ['1'])
        self.assertEqual(data['nl_sale']['maxBudget'], 8000000)
        self.assertEqual(data['nl_sale']['effectiveLocations'], ['1'])
        self.assertEqual(data['nl_sale']['requiredAmenities'], ['1', '3'])

        self.assertTrue(data['nl_sqli']['hasSqliAttempt'])
        self.assertNotIn("OR 1=1", data['nl_sqli']['sql'])
        self.assertIn("OR 1=1", data['nl_sqli']['params']['search'])

        # 5. Verify Contract Tamper Studio catches price mutation and HTML comment injection
        self.assertIn('TAMPER DETECTED', data['tamper_status'])
        self.assertIn('price_inr', data['tamper_diff'])
        self.assertIn('BYPASSED', data['html_bypass_legacy'])
        self.assertIn('TAMPER DETECTED', data['html_bypass_modern'])


if __name__ == '__main__':
    unittest.main()
