# Cyb3rC1ph3r · Hardened Real-Estate Property Marketplace & PropTech Systems Studio

A security-hardened **PHP 8.2 / Slim 4 + MySQL 8.4 (InnoDB)** real-estate rental and purchase marketplace engineered around **OWASP Top 10 defenses**, **optimistic-lock atomic escrow**, **HMAC-SHA256 + Merkle cryptographic contract envelopes**, **automated fraud & valuation anomaly detection**, and a **natural-language-to-PDO query compiler**.

> **Project Origin & Honest Attribution:** Originally created as a 4-member M.Tech Foundations of Computer Security (FCS) academic project at IIIT Delhi (`User Manual.pdf`), then systematically audited, secured, benchmarked, containerized, and modernized on branch `feature/production-modernization`. Full attribution distinguishing original academic work from modernization work is documented in [`docs/INTERVIEW_PREP.md`](docs/INTERVIEW_PREP.md).

---

## Table of Contents

- [Problem Statement](#problem-statement)
- [Standard Functionality vs. Novel Engineering Contributions](#standard-functionality-vs-novel-engineering-contributions)
- [Interactive Studio & Visual Walkthrough](#interactive-studio--visual-walkthrough)
- [Technical Architecture](#technical-architecture)
- [Technology Stack](#technology-stack)
- [Security Mechanisms & Audit Results](#security-mechanisms--audit-results)
- [Performance & Concurrency Benchmarks](#performance--concurrency-benchmarks)
- [API Documentation](#api-documentation)
- [Database Design](#database-design)
- [Installation & Configuration](#installation--configuration)
- [Automated Test Suites](#automated-test-suites)
- [Known Limitations & Roadmap](#known-limitations--roadmap)
- [Documentation Index](#documentation-index)

---

## Problem Statement

Conventional e-commerce tutorials assume fungible SKU inventory (`stock = 500`) and plain HTML invoices. Real-estate rental and purchase marketplaces face fundamentally stricter security and consistency invariants:

1. **Exclusive Single-Unit Ownership:** Every property listing has quantity `1`. Non-atomic checkout logic allows concurrent buyers to pay for and overwrite ownership of the exact same home.
2. **Contract Tamper Resistance:** Lease and sale deeds must remain verifiably authentic after download—legacy `AES-128-ECB(sha256(strip_tags($html)))` checks silently missed HTML comment/attribute injections and lacked audit-chain integrity.
3. **High-Value Fraud & Access-Control Risks:** Missing object-level ownership checks (IDOR), replayed CSRF tokens, unvalidated Aadhaar/ownership PDF uploads, and bait pricing create severe legal and financial exposure.
4. **Search & Admin Scalability:** Unindexed `LIKE` JSON filters and correlated N+1 admin subqueries degrade latency from milliseconds to tens of seconds as inventory grows.

---

## Standard Functionality vs. Novel Engineering Contributions

| Standard Marketplace Features | Genuinely Innovative Engineering Contributions |
|---|---|
| User signup/login (`bcrypt`), Email OTP verification, password reset | **Canonical HMAC-SHA256 + Merkle Contract Envelope ([`ContractEnvelope.php`](api/classes/ContractEnvelope.php)):** Recursive canonical JSON signing, append-only SHA-256 Merkle audit chain, constant-time `hash_equals()`, and field-level tamper diff attribution (`diffPayloads`). |
| Property listing CRUD (Lease & Sale), multi-facet filtering, sorting, pagination | **Optimistic-Lock Atomic Escrow FSM ([`EscrowStateMachine.php`](api/classes/EscrowStateMachine.php)):** Models `LISTED → RESERVED → ESCROW_FUNDED → SETTLED` with version locks (`409 Conflict` on concurrent races), order-to-buyer-to-amount binding, and fingerprint-checked idempotency keys. |
| e-KYC onboarding, profile management, private document storage | **Automated Fraud & Anomaly Monitor ([`SecurityAnomalyMonitor.php`](api/classes/SecurityAnomalyMonitor.php)):** Real-time 0–100 risk engine scoring self-dealing, shared-IP collusion, checkout price tampering, OTP/signature brute force, lock squatting, and Hedonic bait-pricing deviations (`ALLOW` / `CHALLENGE_STEP_UP` / `BLOCK_AND_ALERT`). |
| Admin console for user status & listing moderation | **Deterministic Natural-Language-to-PDO Compiler ([`NaturalLanguageSearch.php`](api/classes/NaturalLanguageSearch.php)):** Parses Indian real-estate phrases (`"sale under 75L in North Quarter with solar"`) into typed AST tokens compiled strictly through bound PDO parameters (`100k+ ops/s`, zero LLM hallucination/SQLi risk). |
| Sandbox checkout & PDF deed download | **Explainable Hedonic Valuation Engine ([`HedonicValuationEngine.php`](api/classes/HedonicValuationEngine.php)):** Transparent price decomposition (area base, district multiplier, amenity vector, solar orientation) + rental yield / net cap rate + 4-workspace 3D & Monte Carlo interactive studio ([`demo/index.html`](demo/index.html)). |

---

## Interactive Studio & Visual Walkthrough

Open [`demo/index.html`](demo/index.html) locally in any browser (zero external network calls, 100% synthetic data) to test the synchronized **4-workspace PropTech Systems Studio**:

### Workspace 04 · Atomic Escrow Race, HMAC+Merkle Contract Tamper Lab & Live Fraud Monitor
![Escrow FSM, Cryptographic Contract Tamper Studio, and Automated Fraud Monitor](docs/assets/studio_security_workspace.png)

### Workspace 02 · Explodable 3D Axonometric Floorplan & 24-Hour Solar Raycaster
![3D Axonometric Floorplan and 24-Hour Solar Raycaster](docs/assets/studio_3d_spatial.png)

### Demonstration Video / Reproducible Recording Script
> **Recording Environment Note:** `ffmpeg` and Playwright browser binaries were not pre-installed on the build host, so a compiled `.mp4` is not bundled here. Instead, the repository includes live verified captures above **and** a one-command reproducible Playwright recording script ([`scripts/record_demo.py`](scripts/record_demo.py)) that launches the studio, exercises all 4 workspaces (NL-to-SQL + SQLi isolation, 3D solar model, Monte Carlo valuation, concurrent escrow race, HTML-comment contract tamper test, and fraud monitor), and outputs a 1440×900 `.webm`/`.mp4` video:
> ```bash
> pip install playwright && playwright install chromium
> python scripts/record_demo.py --out docs/assets/demo_walkthrough.webm
> ```

---

## Technical Architecture

```mermaid
flowchart LR
    Client["Browser / Client"] -->|"HTTPS + Strict Cookies"| Edge["Apache 2.4 / Reverse Proxy\n(Deny /files/upload & /storage)"]
    Edge --> App["PHP 8.2 · Slim 4 Modular Monolith"]

    subgraph Security["PSR-15 Security & Error Pipeline"]
      Headers["SecurityBootstrap\n(CSP, XFO, HSTS, Session)"]
      RL["RateLimiter\n(Sliding Window)"]
      CSRF["Hardened POST-Only\nSingle-Use CSRF"]
      Auth["AuthorizationGate\n(Live DB Re-Verification)"]
    end

    App --> Security --> Engines

    subgraph Engines["Pure Testable Domain Engines"]
      NL["NaturalLanguageSearch\n+ PropertySearch"]
      Val["HedonicValuationEngine"]
      Fraud["SecurityAnomalyMonitor"]
      Escrow["EscrowStateMachine"]
      Crypto["ContractEnvelope\n(HMAC-SHA256 + Merkle)"]
      Upload["FileUploadGuard"]
    end

    Engines --> Cache[("Redis / APCu\nNamespace QueryCache")]
    Engines --> DB[("MySQL 8.4 InnoDB\nComposite Indexes + FKs")]
    Engines --> Log["StructuredLogger\n(Secret-Redacted JSONL)"]
```

See [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) for **all 7 architecture diagrams** (High-Level System, Database ERD, Auth/Authz Sequence, Atomic Order Placement, Payment & Fraud Workflow, Defense-in-Depth Security Layers, Request Lifecycle) plus the **100 / 1,000 / 10,000 concurrent-user scaling analysis**.

---

## Technology Stack

| Layer | Technologies |
|---|---|
| **Backend Framework** | PHP 8.2, Slim 4 (PSR-7 / PSR-15), PHP-DI, Native PDO (`ATTR_EMULATE_PREPARES => false`) |
| **Database & Caching** | MySQL 8.4 (`InnoDB`, `utf8mb4_0900_ai_ci`), Redis 7 / APCu (`QueryCache` with $O(1)$ namespace busting) |
| **Security & Crypto** | `password_hash` (bcrypt), `HMAC-SHA256`, `SHA-256` Merkle Chain, `random_int`/`random_bytes`, `hash_equals`, `finfo` magic-byte upload inspection, Sliding-Window `RateLimiter` |
| **Documents & Mail** | `TCPDF`, `smalot/pdfparser`, `PHPMailer` + local `Mailpit` SMTP sandbox |
| **Frontend & Studio** | Bootstrap 5 + jQuery (server-rendered views) · Vanilla ES2022 + HTML5 Canvas 2D/3D (standalone zero-network studio) |
| **DevOps & CI** | Docker, Docker Compose, hardened `php.ini` / Apache vhost, GitHub Actions (PHP lint, PHP/Python/Node regressions, Composer audit) |

---

## Security Mechanisms & Audit Results

A full OWASP Top 10:2021 audit identified **21 concrete vulnerabilities** in the original academic codebase—all remediated and verified with regression tests. See [`docs/SECURITY_AUDIT.md`](docs/SECURITY_AUDIT.md) for line-level root causes, CWE mappings, and test coverage.

- **Factual Audit of Reported Security Recognition:** Exhaustive inspection of source code, Git history, `User Manual.pdf`, and `FCS.zip` found **no external award letter, grade rubric, or third-party certificate** stored in the repository. Original security intent (CSRF, OTP, reCAPTCHA, bcrypt, PDF hashing) is credited accurately without fabricating awards.
- **Key Remediations Implemented:**
  - **Zero Hardcoded Secrets:** Migrated all DB, SMTP, Razorpay, reCAPTCHA, and signing keys to environment variables ([`EnvConfig.php`](api/classes/EnvConfig.php), [`Config.class.php`](api/classes/Config.class.php), [`.env.example`](.env.example)); removed 27.8 MB `FCS.zip` duplicate archive.
  - **IDOR Eliminated (Route + SQL Defense-in-Depth):** Enforced `created_by === userId` (`403 Forbidden`) on `GET/POST /property/{uid}/edit`, `POST /property/{uid}/remove`, and SQL `WHERE ... AND created_by = :owner_id AND isSold = 0`; enforced `isSold === 1` + party membership on contract download.
  - **CSRF Hardened:** Patched `php-csrf.php` (rejected `$_GET`, persisted single-use consumption via `$this->_save()`, restricted `unserialize` `allowed_classes`); converted `/property/{uid}/remove`, `/resendOTP`, and `/logout` from `GET` to CSRF-validated `POST`; added CSRF + rate limiting to `khuljasimsim/login.php`.
  - **Sessions & Auth:** Added `HttpOnly`, `SameSite=Lax`, `Secure` (over HTTPS), `use_strict_mode=1`, `session_regenerate_id(true)` on privilege boundaries, cookie expiration + DB `auth_token` revocation on logout/password reset, CSPRNG 6-digit OTPs, and sliding-window rate limiting.
  - **XSS, Uploads & SSRF:** UTF-8 `ENT_QUOTES` output escaping across all views & HTML emails; DOM XSS fix in `pages/payment.php`; `FileUploadGuard` (5 MB max, `%PDF-`/JPEG/PNG/WebP magic-byte check, CSPRNG names, `realpath()` safe unlink, `files/upload/.htaccess` deny); TLS peer/host verification + metadata SSRF block in `API.class.php`.
  - **Cryptography & Checkout:** Replaced `AES-128-ECB` + `==` with `ContractEnvelope` (`HMAC-SHA256 + Merkle + hash_equals`) and atomic InnoDB checkout (`Property::settleOrderAtomic` + `EscrowStateMachine` + `SecurityAnomalyMonitor`).

---

## Performance & Concurrency Benchmarks

All metrics below were **experimentally measured** via [`benchmarks/run_benchmarks.py`](benchmarks/run_benchmarks.py) on Windows 11 (12 CPUs, Python 3.12, SQLite 3.49 WAL mirroring `db.sql` vs. `migrations/001_modernized_schema.sql`, Node.js v24.14.1) over **25,000 properties, 2,500 users, and 7,500 auth tokens**. Full methodology, query plans, and raw JSON outputs are in [`docs/BENCHMARKS.md`](docs/BENCHMARKS.md) and [`benchmarks/results.json`](benchmarks/results.json).

![Database Query Latency Comparison](docs/benchmarks/db_latency_comparison.svg)

| Workload | Legacy (`db.sql`) p50 | Optimized Schema p50 | Measured Improvement |
|---|---:|---:|---:|
| **Admin User Listing (N+1 vs. CTE)** | `15,041.78 ms` | **`3.27 ms`** | **4,606x faster** (99.98% reduction) |
| **Property Lookup by UID** | `4.32 ms` | **`0.045 ms`** | **96.0x faster** (`17,634 ops/s`) |
| **Filtered Property Search** | `8.41 ms` (94 rows) | **`3.05 ms`** (20 rows/page) | **2.75x faster** cold DB · **`0.0013 ms`** warm cache |
| **NL-to-SQL / Hedonic / HMAC+Merkle Engines (Node)** | — | `0.008` / `0.002` / `0.039 ms` | `100k` / `384k` / `19.4k ops/s` |

### Concurrency Oversell Stress Test (Single Hot Property)

![Concurrent Checkout Oversell Stress Test](docs/benchmarks/concurrency_oversell.svg)

| Concurrent Buyers | Legacy Non-Atomic Sales | Legacy Oversells | Optimistic-Lock Escrow Sales | Rejected (`HTTP 409`) | Oversells |
|---:|---:|---:|---:|---:|---:|
| **50 Buyers** | 46 | **45 corrupted** | **1** | 49 | **0** |
| **100 Buyers** | 77 | **76 corrupted** | **1** | 99 | **0** |
| **250 Buyers** | 82 | **81 corrupted** | **1** | 249 | **0** |

---

## API Documentation

| Method & Endpoint | Auth / Guard | Purpose |
|---|---|---|
| `GET /healthz` | Public | Container liveness probe (`{"status":"ok"}`) |
| `POST /user/signup` | Rate Limit + CSRF + CAPTCHA | Register user (`bcrypt`), enforce password policy, issue 6-digit CSPRNG OTP |
| `POST /user/signin` | Rate Limit + CSRF + CAPTCHA | Authenticate user, regenerate session ID, persist hashed `auth_token` |
| `POST /verifyEmail` · `POST /resendOTP` | Auth + Rate Limit + CSRF | Constant-time OTP verification & quota-capped resend |
| `POST /ekyc` · `POST /verifyEkyc` | Auth + CSRF | Fail-closed e-KYC verification & magic-byte-validated Aadhaar PDF storage |
| `POST /reset` · `POST /verifyOTP` · `POST /reset/{link}` | Rate Limit + CSRF | Non-enumerating password reset; revokes all active DB sessions on update |
| `POST /logout` | CSRF | Revokes DB `auth_token`, destroys session, expires cookie |
| `GET /propertyList` | Auth + `QueryCache` | Parameterized filter, allowlisted sort (`newest`, `price_asc`, `price_desc`, `size_desc`), pagination |
| `POST /property/add` · `POST /property/{uid}/edit` · `POST /property/{uid}/remove` | Auth + CSRF + Owner IDOR Check | Listing lifecycle mutations (route + SQL ownership guard, cache namespace bust) |
| `POST /property/{uid}/payment` · `POST /property/{uid}/buy` | Auth + CSRF + Sandbox Gate + Fraud Monitor | Order-bound checkout, risk scoring, HMAC signature verification, atomic InnoDB settlement |
| `GET /property/{uid}/contract` | Auth + `isSold == 1` + Party Check | Issues signed PDF with canonical `HMAC-SHA256 + Merkle` digests |
| `GET /property/search/nl?q=...` | Auth | Compiles natural-language real-estate search into bound PDO AST |
| `GET /property/{uid}/valuation` | Auth | Computes explainable Hedonic fair value, deal verdict & net cap rate |
| `POST /property/{uid}/contract/verify-envelope` | Auth | Verifies canonical JSON contract envelope & pinpoints tampered fields |
| `POST /property/security/evaluate-risk` | Auth | Evaluates real-time fraud & anomaly risk score (`0–100`) and enforcement action |

---

## Database Design

[`migrations/001_modernized_schema.sql`](migrations/001_modernized_schema.sql) modernizes the legacy `db.sql` dump:
- Converts `MyISAM` tables (`payment`, `admin_users`) to **`InnoDB`** (`utf8mb4_0900_ai_ci`) with explicit foreign keys.
- Fixes `auth_token.user_id` & `admin_auth.admin_id` `VARCHAR -> INT` type mismatches and widens `price`/`amount` from `DECIMAL(7,2)` to **`DECIMAL(12,2)`**.
- Adds `UNIQUE KEY uq_property_uid`, composite `idx_property_search`, `idx_auth_user_active_sid`, `idx_email_otp_lookup`, and normalized `property_amenities`.
- Introduces `escrow_state`, optimistic lock `version`, `idempotency_keys`, `contract_envelopes`, and `security_audit_log`.

---

## Installation & Configuration

### Option 1: Instant Zero-Setup Interactive Studio Preview
```bash
# Serve locally (or open demo/index.html directly in any browser)
python -m http.server 8765 --bind 127.0.0.1 --directory demo
# Visit http://127.0.0.1:8765/index.html
```

### Option 2: Full Containerized Stack (PHP 8.2 + MySQL 8.4 + Redis + Mailpit)
```bash
cp .env.example .env
# Generate strong random 32-byte signing keys and update .env:
#   openssl rand -hex 32
docker compose up --build -d

# App:     http://localhost:8080  (Health: http://localhost:8080/healthz)
# Mailpit: http://localhost:8025  (Captures OTP emails locally)
```

---

## Automated Test Suites

| Suite | Command | Verified Scope |
|---|---|---|
| **Static Security Invariants, Schema & Concurrency** | `python -m unittest discover -s tests -p "test_security_invariants.py" -v` | Zero hardcoded secrets/unsafe primitives across 62 PHP files, IDOR & CSRF POST invariants, schema constraints, Node fraud monitor, 50-thread SQLite oversell race (**6/6 passed locally**) |
| **Flagship Studio & Crypto/Quant Parity** | `python -m unittest discover -s tests -p "test_flagship_studio.py" -v` | Backend engine contracts, NIST SHA-256/HMAC-SHA256 parity, NL-to-SQL & SQLi isolation, Hedonic math, HTML-comment tamper detection (**3/3 passed locally**) |
| **PHP Unit & Security Regressions** *(CI / PHP CLI)* | `php tests/security_test.php` | 12 PHP test groups: `AuthorizationGate`, `PropertySearch`, `CSRF` replay/GET block, `RateLimiter`, `FileUploadGuard`, `Functions` allowlist, `API` SSRF guard, `SecurityBootstrap`, `QueryCache`, `ContractEnvelope`, `EscrowStateMachine`, `SecurityAnomalyMonitor`, `HedonicValuationEngine`, `NaturalLanguageSearch` |
| **Admin HTTP CSRF Regressions** *(CI / PHP CLI)* | `python3 -m unittest discover -s tests -p "test_admin_actions.py" -v` | Live loopback PHP server verifying 405 on GET/HEAD/OPTIONS, 403 on cross-session/record/action tokens, 400 on SQLi IDs, 303 on valid admin mutations |

---

## Known Limitations & Roadmap

### Current Limitations (Disclosed Transparently)
- **Local Host Runtime:** `php`, `mysql`, `docker`, and `ffmpeg` were unavailable on the Windows dev machine; PHP syntax & CLI suites run in GitHub Actions (`.github/workflows/security-tests.yml`) and Docker Compose, while local verification ran Python 3.12 + SQLite 3.49 + Node.js v24 + live headless browser verification.
- **Historical Git Secrets:** Earlier commits on `main` (`cb256cb`) still contain original student test credentials in Git history; those keys must be rotated upstream (see [`docs/SECURITY_AUDIT.md`](docs/SECURITY_AUDIT.md#3-incident-response-note-for-exposed-historical-credentials)).
- **Symmetric Contract Signing:** `ContractEnvelope` currently uses server-held `HMAC-SHA256` keys rather than asymmetric public-key signatures.

### Future Development Roadmap
1. **Asymmetric Ed25519 / KMS Contract Signing** with a public key endpoint for zero-trust third-party deed verification.
2. **Async Worker Queue (Redis Streams / RabbitMQ)** for OTP email delivery, TCPDF rendering, and abandoned-reservation TTL sweeping.
3. **Redis-Backed Distributed Sessions & Lua Sliding-Window Rate Limiting** for multi-instance horizontal auto-scaling.
4. **End-to-End Playwright CI Pipeline** executing full browser journeys against the live `docker-compose.yml` PHP + MySQL stack.

---

## Documentation Index

- [`docs/SECURITY_AUDIT.md`](docs/SECURITY_AUDIT.md) — Complete 21-finding OWASP Top 10 audit, CWE mapping, remediations, and recognition fact-check
- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — All 7 Mermaid diagrams & 100 / 1,000 / 10,000 concurrent-user scalability plan
- [`docs/BENCHMARKS.md`](docs/BENCHMARKS.md) — Experimentally verified before-vs-after benchmarks & SVG charts
- [`docs/INTERVIEW_PREP.md`](docs/INTERVIEW_PREP.md) — 60-second pitch, 5 hardest problems, 32 interview Q&As, 3 resume bullets, and attribution breakdown
