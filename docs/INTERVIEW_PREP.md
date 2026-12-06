# Technical Interview Preparation Guide

This guide equips you to discuss the **Cyb3rC1ph3r Real-Estate Property Marketplace** with senior-level clarity, architectural rigor, and strict intellectual honesty regarding what the original academic team built vs. what was hardened and modernized.

---

## 1. Transparent Attribution: Original Work vs. Modernization

Always be completely transparent in interviews — senior interviewers value engineering judgment and honesty far more than pretending every line was written on day one:

| Category | Original IIIT Delhi Academic Project (`cb256cb`) | Modernization & Hardening (`feature/production-modernization`) |
|---|---|---|
| **Domain & Core Flows** | Real-estate rental & purchase marketplace built on PHP 8 / Slim 4 + MySQL PDO by a 4-member M.Tech team (`User Manual.pdf`): registration, login, bcrypt password hashing, Google reCAPTCHA v2, 15-min Email OTP (10-request cap), e-KYC workflow design, property CRUD + search filters, Razorpay test checkout, TCPDF contract generation, admin panel. | Preserved every working route and business flow while refactoring duplicated validation, fixing Slim 4 PSR-7 incompatibilities, modernizing views/CSS, adding sorting/pagination/caching, and shipping a containerized Docker Compose stack. |
| **Security Posture** | Intended strong security controls (CSRF library, OTP, reCAPTCHA, PDF signing), but suffered from 21 audit findings: hardcoded secrets, IDOR on property edit, non-atomic MyISAM payment race, `AES-128-ECB` + `==` contract checks, GET deletes, CSRF replay/GET bugs, KYC `if(true)` bypass, XSS sinks, weak `rand()`, disabled TLS verification, and `trim($x == "")` bugs. | Remediated all 21 findings: env-only secrets (`EnvConfig`), SQL + route IDOR ownership enforcement, patched `php-csrf.php`, `SecurityBootstrap` (headers + session fixation protection), `RateLimiter`, `FileUploadGuard` (magic bytes + 5 MB cap), `API` TLS/SSRF hardening, strict UTF-8 escaping, and automated regression suites. |
| **Novel Engineering** | Experimental PDF hash-and-encrypt integrity verification (`AES-128-ECB`). | Replaced with 5 high-signal domain engines: (1) `ContractEnvelope` (Canonical JSON + HMAC-SHA256 + Merkle chain + field tamper diff), (2) `EscrowStateMachine` (optimistic locking + idempotency), (3) `SecurityAnomalyMonitor` (0–100 fraud risk engine), (4) `NaturalLanguageSearch` (NL → AST → bound PDO), (5) `HedonicValuationEngine` + 4-workspace interactive studio. |
| **Database & Benchmarks** | Legacy `db.sql` (`MyISAM` on `payment`/`admin_users`, `latin1`, `DECIMAL(7,2)`, zero secondary indexes, 4-subquery N+1 admin listing). | `migrations/001_modernized_schema.sql` (`InnoDB`, `utf8mb4`, `DECIMAL(12,2)`, composite indexes, FKs, normalized `property_amenities`, `version` optimistic locks) + experimentally verified benchmarks (**4,606x** admin query speedup, **96x** UID lookup speedup, **0 oversells** under 250 concurrent buyers). |

---

## 2. 60-Second Project Pitch

> "I built and later modernized **Cyb3rC1ph3r**, a security-first real-estate rental and sales marketplace in PHP 8 / Slim 4 and MySQL. Unlike generic e-commerce carts where inventory is fungible, real-estate assets are high-value, exclusive, and legally binding — so double-spending a listing or tampering with a contract PDF has severe real-world consequences.
>
> After auditing the original academic codebase against OWASP Top 10, I eliminated 21 concrete vulnerabilities — including object-level IDOR on listing edits, hardcoded secrets, CSRF token replay, unvalidated file uploads, and an `AES-128-ECB` contract check that missed HTML comment injections. I redesigned checkout around an **InnoDB optimistic-locking escrow state machine with idempotency keys**, eliminating overselling completely in a 250-concurrent-buyer stress test where the legacy code produced 81 duplicate sales. I also replaced the legacy contract check with a **canonical JSON + HMAC-SHA256 + Merkle audit chain** (`ContractEnvelope`), added a **real-time fraud & valuation anomaly engine** (`SecurityAnomalyMonitor`), built an **injection-safe Natural-Language-to-PDO query compiler**, and fixed a 4-subquery N+1 admin bottleneck — dropping admin query latency from **15.0 seconds to 3.27 milliseconds** on a 25,000-property dataset."

---

## 3. Five Most Challenging Technical Problems & Resolutions

1. **Eliminating Concurrent Overselling Without Long-Held Database Locks**
   - *Challenge:* Property checkout spans external payment gateway interaction (seconds to minutes). Holding an InnoDB `SELECT ... FOR UPDATE` lock during checkout starves connection pools, while naive check-then-act caused 45–81 oversells under 50–250 concurrent buyers.
   - *Resolution:* Modeled checkout as an explicit 4-state FSM (`LISTED -> RESERVED -> ESCROW_FUNDED -> SETTLED`) using **optimistic concurrency control** (`version` column + `WHERE state = 'LISTED' AND version = ?`) for 15-minute TTL reservations, paired with idempotency keys (conflict-checked via request fingerprint) and a millisecond-scoped InnoDB `FOR UPDATE` transaction for final settlement.
2. **Replacing Fragile PDF Text Hashing (`AES-128-ECB`) With Tamper-Evident Cryptographic Contracts**
   - *Challenge:* Original verification ran `sha256(strip_tags($html))`, encrypted it with `AES-128-ECB` using a hardcoded key, and compared with loose `==`. Hidden HTML comments, attribute mutations, or whitespace drift either broke valid PDFs or bypassed verification entirely.
   - *Resolution:* Built `ContractEnvelope.php`: recursively sorts keys into deterministic canonical JSON, computes a domain-separated `SHA-256` leaf hash (`leaf:<json>`), chains it to the previous Merkle root (`node:<prev>:<leaf>`), signs `<json>|<merkle_root>` with `HMAC-SHA256`, verifies via constant-time `hash_equals()`, and produces exact field-level tamper diffs (`diffPayloads`).
3. **Fixing Subtle Security Bugs Inside a Third-Party CSRF Library (`php-csrf.php`)**
   - *Challenge:* Having a CSRF library gave a false sense of security. Auditing its internals exposed four bugs: it accepted `$_GET` tokens, forgot to call `$this->_save()` after splicing a used token (allowing unlimited replay!), called unrestricted `unserialize()`, and threw a `TypeError` on array `token[]` inputs.
   - *Resolution:* Hardened `php-csrf.php` directly (POST/header-only, immediate persistence on consumption, `allowed_classes => ['CSRF_Hash']`, CSPRNG `random_bytes()`, strict `is_string()` check) and added automated replay regression tests.
4. **Resolving a 15-Second Admin N+1 Bottleneck & Unindexed Search Scans**
   - *Challenge:* `User::fetchAllUserWithAuth()` ran 4 correlated scalar subqueries per user row (including a duplicate `user_ip` subquery) against unindexed `property` and `auth_token` tables (`15,041 ms p50` at 2,500 users / 25,000 properties). Meanwhile `PropertySearch` wrapped `available_from` in `DATE()` and scanned JSON amenities with `LIKE '%1%'` (which also false-matched amenity `10`!).
   - *Resolution:* Replaced with single-pass CTE aggregations + covering indexes (`3.27 ms p50`, **4,606x faster**), added `UNIQUE` index on `property_uid` (**96x faster**), normalized `property_amenities`, added allowlisted sorting/pagination, and built a namespace-versioned `QueryCache`.
5. **Preventing SQL Injection Inside Natural-Language Real-Estate Search**
   - *Challenge:* Users want expressive searches (`"sale under 75L in North Quarter with solar"`), yet naive string-interpolated search builders invite SQL injection.
   - *Resolution:* Separated parsing from SQL generation: `NaturalLanguageSearch` tokenizes Indian currency units (`k`, `L/lakh`, `cr/crore`), districts, amenities, and dates into a strict typed AST, then feeds every token through `buildPropertySearch()` which validates integer/date regex allowlists and binds 100% of values via native PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).

---

## 4. Standard E-Commerce vs. Genuine Engineering Novelty

| Standard E-Commerce Features | Genuinely Innovative Contributions in This Project |
|---|---|
| User registration, login, password reset, profile CRUD | **Canonical HMAC-SHA256 + Merkle Contract Envelope (`ContractEnvelope.php`):** Tamper-evident legal deeds with append-only audit chaining and field-level diff attribution. |
| Catalog listing, price/location filter, sorting, pagination | **Natural-Language-to-Bound-PDO Compiler (`NaturalLanguageSearch.php`):** Deterministic AST parser handling Indian real-estate units (`75L`, `1.2cr`) compiled through an injection-proof allowlist query builder. |
| Shopping cart & basic payment form | **Optimistic-Lock Escrow State Machine (`EscrowStateMachine.php`):** Exclusive single-unit real-estate settlement with version locks, TTL expiry, idempotency conflict detection, and constant-time webhook verification. |
| Static listing price display | **Explainable Hedonic Valuation Engine (`HedonicValuationEngine.php`):** Transparent price decomposition (structural base + district multiplier + amenity vector + solar orientation) with net cap rate & Monte Carlo stress testing. |
| Basic login throttling | **Domain-Aware Fraud & Anomaly Monitor (`SecurityAnomalyMonitor.php`):** Combines behavioral signals (OTP velocity, lock squatting, HMAC failures) with real-estate economics (self-dealing, checkout price tampering, extreme Hedonic bait-pricing deviation). |

---

## 5. Comparison: Cyb3rC1ph3r vs. Conventional E-Commerce Applications

| Dimension | Conventional E-Commerce (e.g., Retail Cart) | Cyb3rC1ph3r Property Marketplace |
|---|---|---|
| **Inventory Model** | Fungible SKUs (`quantity = 500`, decrement stock) | Non-fungible exclusive assets (`quantity = 1`, legal title transfer or time-bound lease) |
| **Concurrency Risk** | Overselling 1 extra t-shirt (refund/backorder) | Double-selling a ₹72L property (legal liability) → requires strict FSM + optimistic version locks |
| **Identity Assurance** | Email-only checkout | Multi-gate verification: Email OTP + e-KYC + private Aadhaar/ownership deed validation |
| **Post-Purchase Artifact** | Plain HTML/PDF invoice | Cryptographically signed, Merkle-chained canonical legal agreement verifiable against tampering |
| **Pricing Intelligence** | Fixed MSRP | Explainable Hedonic fair-value benchmarking + yield/cap-rate stress testing + bait-price fraud detection |

---

## 6. Three Evidence-Based Resume Bullet Points

1. **Audited and remediated 21 OWASP Top 10 vulnerabilities** in a PHP 8 / Slim 4 & MySQL real-estate marketplace—eliminating hardcoded secrets, object-level IDOR, CSRF token replay, `AES-128-ECB` contract signing, KYC bypasses, and XSS sinks—backed by an automated PHP/Python/Node CI security regression suite.
2. **Engineered an InnoDB optimistic-locking escrow state machine and canonical HMAC-SHA256 + Merkle contract engine**, eliminating double-spend overselling from **81 duplicate sales down to 0** under a 250-concurrent-buyer stress test while providing field-level tamper detection and idempotent webhook processing.
3. **Eliminated an admin N+1 correlated-subquery bottleneck and modernized the MySQL 8 schema** with composite indexes, normalized join tables, pagination, and namespace-versioned caching—cutting median admin query latency by **99.98% (`15.04 s` → `3.27 ms`)** and UID lookups by **96x (`4.32 ms` → `0.045 ms`)** on a 25,000-property benchmark.

---

## 7. 32 Technical Interview Questions & Detailed Answers

### A. Security & Cryptography (Q1–Q12)

1. **Why is `AES-128-ECB` unsuitable for signing contracts, and how does `ContractEnvelope` fix it?**  
   *Answer:* Encryption provides confidentiality, not authenticity/integrity — and ECB mode encrypts identical 16-byte blocks deterministically without an IV or MAC (vulnerable to block splicing/reordering). Moreover, the legacy code encrypted `sha256(strip_tags($html))` with a hardcoded 12-byte key and verified with loose `==`. `ContractEnvelope` uses canonical sorted JSON serialized into `HMAC-SHA256(canonical_json | merkle_root, env_secret)` with an append-only `SHA-256` Merkle chain and constant-time `hash_equals()`.
2. **Why does loose `==` comparison break hash or OTP checks in PHP?**  
   *Answer:* PHP's `==` performs type juggling (e.g., strings starting with `"0e"` followed by digits are treated as scientific-notation `0.0`, causing two completely different hashes to compare equal) and leaks timing side-channels. Using `hash_equals()` enforces strict string type checking and constant-time byte-by-byte comparison.
3. **Explain the IDOR vulnerability you found on property editing and how you fixed it with defense-in-depth.**  
   *Answer:* `GET` and `POST /property/{uid}/edit` fetched the property by UID without checking `created_by == $_SESSION['userId']`, and `Property::updateProperty()` updated solely by `property_uid`. We fixed it at two independent layers: the route controller explicitly verifies ownership (returning `403` + structured security log), AND the SQL `UPDATE` includes `AND created_by = :owner_id AND isSold = 0` so even a future controller bug cannot mutate another user's listing.
4. **What were the 4 vulnerabilities hidden inside `php-csrf.php`?**  
   *Answer:* (1) Accepted CSRF tokens from `$_GET`, leaking tokens in URLs/Referer headers; (2) spliced used tokens from `$this->hashes` in memory without calling `$this->_save()`, enabling unlimited token replay; (3) called bare `unserialize()` without `allowed_classes`, risking PHP object injection; (4) passed unsanitized input directly into `hash_equals()`, crashing on `token[]=array` payloads.
5. **Why did you convert `/property/{uid}/remove`, `/resendOTP`, and `/logout` from `GET` to `POST`?**  
   *Answer:* Per RFC 9110 and OWASP CSRF guidelines, `GET` must be safe and idempotent. State-changing `GET` routes can be triggered cross-site via `<img>`, `<iframe>`, or link prefetchers without JavaScript. Converting them to CSRF-validated `POST` forms (plus `SameSite=Lax` cookies) blocks cross-site triggering completely.
6. **How does `session_regenerate_id(true)` stop session fixation, and why wasn't `session_destroy()` enough on logout?**  
   *Answer:* In session fixation, an attacker pre-sets a victim's `PHPSESSID` before login. Calling `session_regenerate_id(true)` immediately upon authentication rotates the session ID and deletes the old session file, invalidating the attacker's ID. On logout, `session_destroy()` alone leaves the cookie in the browser and leaves `auth_token.isactive = 1` in MySQL — so we also expire the cookie (`time() - 42000`) and revoke `auth_token` rows in DB (including on password reset).
7. **Why is checking only `pathinfo($name, PATHINFO_EXTENSION)` unsafe for PDF/image uploads?**  
   *Answer:* Attackers can rename an HTML/XSS or PHP polyglot payload to `evil.pdf` or `shell.jpg`, upload giant files to exhaust disk, or abuse `../` in filenames. `FileUploadGuard` enforces a 5 MB size cap, inspects actual magic bytes (`%PDF-`, JPEG `FF D8 FF`, PNG `89 50 4E 47`, WebP `RIFF..WEBP`) + `finfo` MIME validation, generates CSPRNG filenames (`random_bytes(16)`), blocks direct HTTP access via `files/upload/.htaccess`, and guards deletion with `realpath()` containment.
8. **Why is trusting `HTTP_X_FORWARDED_FOR` unconditionally dangerous?**  
   *Answer:* Any client can send a forged `X-Forwarded-For: 1.2.3.4` header on every request, trivially bypassing IP-based rate limiters and poisoning forensic `auth_token` / `admin_auth` logs. `Functions::get_client_ip()` trusts `REMOTE_ADDR` exclusively unless `REMOTE_ADDR` is explicitly listed in `TRUSTED_PROXIES`.
9. **What was the `trim($data["password"]=="")` bug in the original routes?**  
   *Answer:* A subtle PHP operator-precedence typo: `$data["password"]==""` evaluated first to boolean `false`, and `trim(false)` returned `""` (falsy in PHP!). As a result, the empty-field validation branch silently evaluated incorrectly across signup, login, e-KYC, add property, and edit property.
10. **How did `API.class.php` expose the server to MITM and SSRF, and what changed?**  
    *Answer:* It disabled TLS certificate/hostname checks (`CURLOPT_SSL_VERIFYPEER => 0`, `CURLOPT_SSL_VERIFYHOST => 0`), set `CURLOPT_TIMEOUT => 0` (infinite worker hang), enabled `CURLOPT_FOLLOWLOCATION => true` (SSRF redirect bypass), and built JSON by string concatenation. We re-enabled strict TLS verification, enforced 5s/10s timeouts, disabled redirects, blocked cloud metadata IPs (`169.254.169.254`), and switched to `json_encode()`.
11. **How does `AuthorizationGate` prevent stale-session privilege escalation?**  
    *Answer:* Rather than trusting `$_SESSION['isActive']`, `$_SESSION['isEmailVerified']`, or `$_SESSION['isKYC']`, `dispatchAuthorized()` queries the live `users` row from MySQL on every protected request, synchronizes flags, and fails closed (`redirect('home')`) on missing records, disabled accounts, or DB exceptions.
12. **How do you prevent SQL injection in dynamic `ORDER BY` or `IN (...)` clauses?**  
    *Answer:* SQL identifiers and keywords (`ORDER BY` columns, table names) cannot be bound as PDO value parameters. We enforce strict static allowlists (`$sortMap` in `PropertySearch.php`, `ALLOWED_TABLES_COLUMNS` in `Functions.class.php`), validate every `IN (...)` element against `/\A[0-9]+\z/`, generate dynamic named placeholders (`:location0, :location1`), and disable emulated prepares (`PDO::ATTR_EMULATE_PREPARES => false`).

### B. Databases, Concurrency & Transactions (Q13–Q20)

13. **Why did `payment` using `MyISAM` break checkout consistency?**  
    *Answer:* MyISAM does not support ACID transactions (`BEGIN`/`COMMIT`/`ROLLBACK`), row-level locking, or foreign keys — it uses coarse table-level locks and cannot roll back a partial payment/property update on crash or conflict. Converting every table to `InnoDB` unlocks MVCC, row-level locking, foreign keys, and atomic multi-statement transactions.
14. **Explain how your optimistic lock works in `EscrowStateMachine` and SQL.**  
    *Answer:* Each listing carries a monotonically increasing `version` integer. When Buyer A and Buyer B both read `version = 1` and submit reservations simultaneously, the conditional update `UPDATE property SET escrow_state='RESERVED', version=version+1 WHERE property_uid=? AND escrow_state='LISTED' AND version=1` matches `1` row for the first transaction (bumping `version` to `2`) and `0` rows for the second transaction, which immediately returns `HTTP 409 Conflict`.
15. **What is an idempotency key, and why do you also store a `request_fingerprint`?**  
    *Answer:* Networks drop responses; payment webhooks and browser clients retry. Storing the cached response keyed by `Idempotency-Key` guarantees a retry returns the original `200 OK` without double-charging. Storing `request_fingerprint` catches client bugs or attacks where the same key is reused with different parameters (e.g., a different buyer ID or amount), rejecting it with `409 Conflict`.
16. **Why did `User::fetchAllUserWithAuth()` take 15 seconds on 2,500 users, and how did the CTE fix it?**  
    *Answer:* It executed 4 correlated subqueries per outer row (including a duplicate `user_ip` subquery), scanning 25,000 properties and 7,500 auth tokens 2,500 times each ($O(U \cdot (P + T))$). Materializing `latest_auth` and `contract_counts` once in CTEs over covering indexes (`idx_auth_user_active_id`, `idx_property_buyer`) reduced complexity to $O(U + P + T)$ — cutting p50 from `15,041 ms` to `3.27 ms` (**4,606x faster**).
17. **Why did wrapping `DATE(p.available_from) <= :avi_date` hurt search performance?**  
    *Answer:* Applying a function (`DATE()`) to an indexed column makes the predicate **non-sargable** — the MySQL optimizer cannot traverse the B-tree index on `available_from` and falls back to scanning rows. Comparing `p.available_from <= :avi_date` directly preserves index range scans.
18. **Why was `p.amenity LIKE '%1%'` both slow and logically buggy?**  
    *Answer:* Leading-wildcard `LIKE '%...'` forces a full scan (cannot use a B-tree index), AND searching for amenity ID `1` matched `"10"`, `"11"`, etc.! Normalizing into a `property_amenities(property_id, amenity_id)` join table with a composite index `(amenity_id, property_id)` makes amenity filtering both exact and index-covered.
19. **Why did `db.sql` cap property prices at ₹99,999.99, and how did you fix it?**  
    *Answer:* `price` and `amount` were defined as `DECIMAL(7,2)` (5 integer digits + 2 decimal digits = max `99,999.99`), which forced the original team to add a ₹70,000 cap in `User Manual.pdf`. Expanding to `DECIMAL(12,2)` supports real-estate sales up to ₹999.99 Crore without floating-point rounding drift.
20. **Why use `DECIMAL(12,2)` or integer paise instead of `FLOAT`/`DOUBLE` for money?**  
    *Answer:* Binary IEEE-754 floating-point numbers cannot represent base-10 fractions like `0.10` exactly, causing penny/paise drift in ledger reconciliation and signature mismatches. `DECIMAL(12,2)` in SQL and integer paise (`amount_paise`) in `EscrowStateMachine` guarantee exact base-10 arithmetic.

### C. System Design, Scaling & Caching (Q21–Q28)

21. **How does your `QueryCache` invalidate paginated search results in $O(1)$ time without `KEYS *`?**  
    *Answer:* Every search cache key embeds a namespace version (`prop_list:v{N}:<filters>`). When any property is created, edited, removed, or settled, `bumpNamespace('properties')` increments `N` to `N+1`. Subsequent reads immediately miss on `v{N+1}` and populate fresh results while old `v{N}` keys expire harmlessly via TTL.
22. **What breaks first when scaling this app from 100 to 1,000 concurrent users?**  
    *Answer:* Local file-backed PHP sessions and `flock()` rate-limiter files do not synchronize across multiple app servers behind a load balancer, and synchronous SMTP/TCPDF generation ties up PHP-FPM workers. Moving sessions/rate-limits/cache to Redis and offloading emails/PDFs to async workers resolves both cleanly.
23. **How would you handle a flash-sale scenario with 10,000 users clicking "Buy" on one listing simultaneously?**  
    *Answer:* Put a Redis atomic reservation gate (`SET lock:prop:{uid} {buyer} NX PX 900000`) in front of MySQL so 9,999 excess clicks receive an instant sub-millisecond `409 Conflict` without queuing on InnoDB row locks, while the single winner proceeds to the ACID MySQL `settleOrderAtomic()` transaction as the source of truth.
24. **Why did you choose a Modular Monolith over Microservices for this project?**  
    *Answer:* Listing ownership, escrow ledger state, and contract issuance require tight ACID consistency. A modular monolith gives clean domain boundaries (pure testable engine classes) with single-DB transactions, zero network serialization overhead, and straightforward Docker deployment—while keeping extraction seams clean if traffic ever warrants splitting search or media services later.
25. **How does your `StructuredLogger` avoid turning logs into a new security vulnerability?**  
    *Answer:* It recursively scrubs sensitive keys (`password`, `token`, `secret`, `signature`, `kyc_password`, `authorization`) replacing them with `[REDACTED]` before serializing structured JSONL records with timestamp, level, IP, and event code.
26. **What happened with the 0.6% error rate in your 1,000-request loopback benchmark, and why did you report it?**  
    *Answer:* Python's stdlib `ThreadingHTTPServer` opens a fresh thread per connection without HTTP keep-alive pooling, causing 6 ephemeral TCP socket resets under a 1,000-request burst on Windows loopback. Reporting real imperfections transparently demonstrates engineering rigor and motivates proper Nginx/Apache keep-alive + PHP-FPM worker tuning in production.
27. **How does your Docker Compose setup isolate secrets and enable safe local testing?**  
    *Answer:* `.env` is gitignored while `.env.example` documents required keys; `Dockerfile` disables `expose_php`, `display_errors`, and directory listing while denying HTTP access to `/files/upload` and `/storage`; `mailpit` catches all OTP emails locally at `:8025` so real Gmail credentials are never needed.
28. **How would you zero-downtime migrate the legacy `db.sql` database to `001_modernized_schema.sql` in production?**  
    *Answer:* Use expand-and-contract online DDL (`ALGORITHM=INPLACE, LOCK=NONE` where supported in MySQL 8): (1) backfill `property_amenities` and widen `DECIMAL(12,2)` via dual-write or `gh-ost`/`pt-online-schema-change`, (2) convert `payment` from MyISAM to InnoDB during a brief write pause or replica promotion, (3) build secondary indexes online, (4) deploy application code reading new columns/indexes.

### D. Novelty Engines & Engineering Trade-Offs (Q29–Q32)

29. **Why build a deterministic rule/AST NL-to-SQL parser (`NaturalLanguageSearch`) instead of sending user queries to an LLM?**  
    *Answer:* Sending raw user prompts to an LLM to emit SQL adds 500–2,000 ms latency, API cost, hallucinated schema columns, and prompt-injection SQLi risk. Our deterministic AST parser runs in **0.008 ms (`100,276 ops/s`)**, supports domain-specific Indian real-estate units (`75L`, `1.2cr`, `25k`), works offline with zero external API keys, and guarantees 100% bound PDO parameters.
30. **How does `HedonicValuationEngine` complement `SecurityAnomalyMonitor`?**  
    *Answer:* Instead of being a disconnected "AI feature," the Hedonic model computes an explainable fair market price from area, district tier, amenities, and solar orientation. `SecurityAnomalyMonitor` consumes the resulting `% deviation` as a fraud signal — automatically flagging extreme underpricing (bait listings / under-reported tax deals at `<= -45%`) and extreme overpricing (wash-trade / money-laundering inflation at `>= +80%`).
31. **Explain the Merkle chain in `ContractEnvelope`: why chain contracts together?**  
    *Answer:* An individual HMAC-SHA256 proves a single contract wasn't modified without the server key, but it doesn't prove an insider didn't silently delete or backdate an older contract in the database. Linking each contract's `leaf_hash` to `prev_merkle_root` (`sha256('node:' . $prevRoot . ':' . $leaf)`) creates a tamper-evident append-only audit log where modifying or removing any historical contract invalidates every subsequent Merkle root.
32. **If you had 2 more weeks on this project, what would you prioritize next?**  
    *Answer:* (1) Move `EscrowStateMachine` reservation expiry into a scheduled background sweeper (cron/worker) that releases abandoned locks after 15 minutes and emits refund webhooks; (2) replace server-side HMAC contract keys with asymmetric Ed25519 / KMS-backed signing + public key verification endpoint so third parties can verify contracts without trusting the server's symmetric secret; (3) add end-to-end Playwright CI tests against the full Docker Compose PHP+MySQL stack.
