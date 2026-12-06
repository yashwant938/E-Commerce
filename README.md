# Property Marketplace

A PHP/Slim property marketplace prototype with MySQL persistence, account workflows, listing filters, disabled Razorpay payment routes and experimental PDF contracts.

## Why this project exists

Property transactions connect several backend concerns: account state, searchable listings, ownership, payment records and generated documents. This project brings those workflows into a server-rendered application with separate user and admin interfaces.

**Status:** prototype requiring security and setup remediation. The repository name is `E-Commerce`, but the application handles property listings. External identity verification is stubbed. Real payment routes are disabled. The presence of security-related code does not establish a secure deployment.

## Architecture

```mermaid
flowchart LR
    Browser[Browser / HTML forms] --> Routes[Slim routes and PHP views]
    Routes --> Accounts[User / admin data access]
    Routes --> Properties[Property / payment data access]
    Accounts --> DB[(MySQL / PDO)]
    Properties --> DB
    Routes --> Email[PHPMailer / email OTP]
    Routes -. disabled .-> Payment[Razorpay order and signature APIs]
    Routes --> PDF[TCPDF / PDF parser]
    Routes --> Files[Local document and image storage]
```

[index.php](index.php) configures routing and rendering. [User routes](routes/user.php) and [property routes](routes/property.php) coordinate workflows; [data-access classes](api/classes) use PDO. Most routes return rendered HTML or form redirects, with some JSON responses.

## Engineering Highlights

- Property listing creation, editing, filtering and ownership-related views.
- **Natural-language-to-SQL filter compiler** ([`api/classes/NaturalLanguageSearch.php`](api/classes/NaturalLanguageSearch.php)) that tokenizes human budget, district, type and amenity phrases and compiles them into parameterized PDO queries via [`api/classes/PropertySearch.php`](api/classes/PropertySearch.php).
- **Explainable hedonic valuation & yield engine** ([`api/classes/HedonicValuationEngine.php`](api/classes/HedonicValuationEngine.php)) decomposing fair value into structural area, district tier multiplier, amenity vectors and solar orientation, alongside net cap rate and NOI stress metrics.
- **Atomic escrow state machine & concurrency guard** ([`api/classes/EscrowStateMachine.php`](api/classes/EscrowStateMachine.php)) modeling `LISTED -> RESERVED -> ESCROW_FUNDED -> SETTLED` with optimistic version locking (`409 Conflict` on concurrent buyer races), order/amount/buyer binding, constant-time HMAC-SHA256 webhook verification and idempotency key deduplication.
- **Canonical cryptographic contract envelope & Merkle audit chain** ([`api/classes/ContractEnvelope.php`](api/classes/ContractEnvelope.php)) providing sorted-JSON canonical serialization, `HMAC-SHA256` authentication, append-only `SHA-256` Merkle root chaining and field-level tamper diff attribution (`diffPayloads`).
- **Interactive 4-workspace browser studio** ([`demo/index.html`](demo/index.html)) with an NL-to-SQL compiler & SQLi shield inspector, an interactive 3D axonometric multi-story floorplan & 24-hour solar raycaster, a 500-path Monte Carlo equity fan-chart simulator, and a live escrow race + contract tamper lab.
- Registration/login with password hashing, PHP sessions, email OTP and password-reset flows.
- Separate admin pages for user status and property administration protected by session-bound, action-and-record-specific POST tokens.
- Legacy Razorpay order and signature-verification code is retained for review, while live payment endpoints remain gated behind `503` middleware.

These are implemented code paths, not claims of independently validated security, live payment operation or production scale.

## Tech Stack

| Area | Technologies |
| --- | --- |
| Application | PHP, Slim 4, PHP-DI, PHP views |
| Persistence | MySQL, PDO |
| Browser | HTML/CSS, JavaScript, jQuery, Materialize |
| Integration | PHPMailer, Razorpay PHP SDK |
| Documents | TCPDF, Smalot PDF parser |

## How It Works

1. Account routes create users, compare password hashes, maintain session state and support email verification/reset workflows.
2. Listings store price, location, availability, property type, amenities and ownership information. Browser filters request matching properties from the backend.
3. Both payment routes return 503 before the payment handlers execute. The legacy code lacks atomic transactions, verified order/property binding, idempotency and reconciliation; it must not be enabled for real payments.
4. Eligible participants can request a generated PDF contract. A separate checker hashes extracted text and compares it with an encrypted embedded value. This is an experimental integrity mechanism, not a standard digital-signature implementation.
5. The document-upload/KYC screens collect data, but external verification calls are disabled and success is forced. Do not treat this as verified identity or upload real identity documents.

The schema includes users, sessions, email OTPs, admin accounts, properties, locations, amenities and payments. It mixes InnoDB and MyISAM tables and does not define foreign keys; relational integrity and payment consistency need further work.

## Setup

For a zero-network interactive preview, open [`demo/index.html`](demo/index.html) locally in a browser. It runs entirely client-side with synthetic data across four synchronized workspaces:

1. **01 · NL Search & Parameterized PDO Compiler:** filter six architectural listings or type natural-language queries (e.g. `"sale under 80L in North Quarter with solar and terrace"`) to inspect AST tokens, bound PDO parameters, and SQL injection payload isolation.
2. **02 · 3D Axonometric Floorplan & 24-Hour Solar Raycaster:** orbit a multi-story 3D architectural model, explode floor layers (`0%–100%`), scrub solar time (`05:30–20:30 IST`) to cast dynamic ground shadows, and toggle cross-ventilation and district risk overlays.
3. **03 · Hedonic Valuation Waterfall & 500-Path Monte Carlo Lab:** inspect fair-value decomposition and stress-test 10-year net equity trajectories (`P10 / P50 / P90`) across interest rate, down payment, vacancy, and volatility sliders.
4. **04 · Atomic Escrow FSM & Cryptographic Contract Tamper Studio:** simulate concurrent buyer race conditions (`HTTP 409 Conflict` under optimistic locking vs. legacy non-atomic double-spend), idempotent webhook retries, and live field/HTML-comment tampering against `HMAC-SHA256 + Merkle` contract envelopes.

For source review in an isolated checkout:

```bash
git clone https://github.com/yashwant938/E-Commerce.git
cd E-Commerce
composer install
```

Composer is required; no PHP version or dependency lockfile is pinned. The existing schema uses MySQL 8 collation syntax. Apache with URL rewriting is expected.

Before starting an HTTP server:

1. Replace credential literals in configuration/mail code with local environment configuration. Rotate any still-active exposed credentials. Do not reuse values from the repository.
2. Prepare a schema-only database and synthetic demo fixtures. **Do not import the bundled account/payment records as demo identities or publish the SQL dump.**
3. Keep all network integrations disabled. The protected-route authorization gate checks the current database account before dispatching; the narrow regression checks below do not establish that the rest of the application is secure.
4. Make the front controller's `/FCS` base path and `.htaccess`'s `/fcs` rewrite path consistent. Configure local PDO access and writable upload directories using synthetic files only.
5. Keep outbound email, payment and identity-service calls disabled for local review. A full application sandbox still needs explicit mail capture, payment test adapters and clearly marked identity stubs; the standalone preview does not exercise those integrations.

Do not expose this checkout publicly or submit real account, identity or payment data. There is no verified end-to-end setup or database/payment integration test suite yet.

## Checks

Run `php tests/security_test.php` with PHP CLI. It exercises deny-before-dispatch for invalid, inactive, unverified and missing users, database errors, parameterized listing-filter construction including injection-shaped input, `ContractEnvelope` canonical signing/Merkle chaining/tamper diffing, `EscrowStateMachine` optimistic locking/idempotency/webhook verification, `HedonicValuationEngine` pricing decomposition, and `NaturalLanguageSearch` AST compilation.

Run `python3 -m unittest discover -s tests -p 'test_flagship_studio.py' -v` with Python 3 and Node.js to verify the backend engine contracts, the 4-workspace HTML/CSS studio structure, and the browser studio's SHA-256/HMAC-SHA256 implementation, NL-to-SQL compiler, hedonic valuation math, and contract tamper detection.

Run `python3 -m unittest discover -s tests -p 'test_admin_actions.py' -v` with Python 3 and PHP CLI for the admin-action HTTP regressions. They start a loopback-only PHP server in a disposable fixture, exercise the real admin forms/auth guard/handlers, and replace only database/bootstrap dependencies with synthetic doubles. Set `ADMIN_TEST_PHP` if PHP is not on PATH. The suite checks rejected GET/HEAD/OPTIONS requests, anonymous sessions, malformed IDs, missing/invalid/cross-session/action/record tokens, and authorized form submissions. Admin status changes now require POST with a session-bound, action-and-record-specific token and redirect with 303.

## Example

A **target local test scenario after the setup gaps are addressed** is: synthetic seller creates a listing → synthetic buyer filters by location/budget → a payment test adapter returns a successful result → backend records the result → both parties inspect a generated contract.

The source contains the corresponding listing, payment and contract code paths. This walkthrough is not an instruction to make a real payment, and it has not been validated as a complete sandbox demo.

## Engineering Challenges

- **Authorization:** protected handlers now run only after the current account is checked; other routes, admin flows, sessions and object-level access still need an independent review.
- **Database safety:** the main listing search binds filter values and rejects malformed IDs. Its amenity matching is still substring-based, and the rest of the application needs a comprehensive query audit and MySQL integration tests.
- **Transaction consistency:** payment and property updates in the legacy code are separate, and the payment table uses MyISAM. Payment endpoints are disabled until order binding, transactions, retries and concurrency are implemented and tested.
- **Trust boundaries:** KYC is bypassed; upload handling, session settings, other state-changing GET routes and the generic API helper's disabled TLS verification need remediation. The two standalone admin status-change endpoints now reject GET and require protected POST forms.
- **Reproducibility:** committed configuration/data, ignored dependency locks and a template README have made the project harder to run and assess safely.

## Future Improvements

- Move secrets to environment configuration; replace stored records with schema migrations and synthetic fixtures.
- Audit all remaining queries and authorization paths; validate uploads and keep documents outside public web paths.
- Model payments as explicit state transitions with order/property binding, idempotency, transactional storage and failure-path tests.
- Replace placeholder identity checks and custom document integrity with suitable, reviewed mechanisms when the requirements are defined.
- Pin runtime/dependencies and add a full-app isolated sandbox, mail/payment test adapters, CI and setup verification before considering deployment or performance testing.
