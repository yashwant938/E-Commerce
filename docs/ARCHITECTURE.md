# System Architecture & Scalability Design

This document presents the modernized architecture of the **Cyb3rC1ph3r Real-Estate Property Marketplace**, including all 7 core system diagrams, concurrency & transaction isolation guarantees, and a concrete engineering evaluation for **100**, **1,000**, and **10,000** concurrent users.

---

## 1. Architectural Philosophy (Modular Monolith — Zero Overengineering)

Instead of splitting a cohesive real-estate marketplace into premature microservices (which introduce distributed transactions, network hops, and eventual-consistency hazards around exclusive property ownership), the modernized design uses a **cleanly layered Modular Monolith**:

- **Edge & Security Layer:** Apache/Reverse Proxy + Slim 4 PSR-15 Middleware (`SecurityBootstrap` headers, `RateLimiter`, `CSRF`, `AuthorizationGate`, `ErrorHandler`).
- **Domain Engine Layer (Pure, Unit-Testable Modules):**
  - `NaturalLanguageSearch` + `PropertySearch` (AST parser → strictly bound PDO compiler)
  - `HedonicValuationEngine` (explainable fair-value & cap-rate decomposition)
  - `EscrowStateMachine` (optimistic-lock FSM + idempotency + HMAC webhook verification)
  - `ContractEnvelope` (canonical JSON + HMAC-SHA256 + append-only Merkle audit chain)
  - `SecurityAnomalyMonitor` (0–100 behavioral & valuation fraud engine)
  - `FileUploadGuard` (magic-byte + MIME + size + traversal guard)
- **Persistence & Caching Layer:** MySQL 8.4 (`InnoDB`, `utf8mb4`, composite B-tree indexes, optimistic `version` locks, normalized `property_amenities`) + `QueryCache` (namespace-versioned TTL cache backed by APCu/Redis) + `StructuredLogger` (redacted JSONL security audit stream).

---

## 2. Core System Diagrams

### 2.1 High-Level System Architecture

```mermaid
flowchart LR
    Client["Web Browser / SPA Studio"] -->|"HTTPS + Secure Cookies"| Edge["Reverse Proxy / Apache 2.4\n(TLS, Static Asset Deny on uploads/)"]
    Edge --> App["PHP 8.2 / Slim 4 Modular Monolith"]

    subgraph Pipeline["PSR-15 Security & Error Middleware"]
      Headers["SecurityBootstrap\n(CSP, HSTS, XFO, Session)"]
      RL["RateLimiter\n(Sliding Window)"]
      Auth["AuthorizationGate\n(Live DB User/KYC Check)"]
      Err["ErrorHandler +\nStructuredLogger (JSONL)"]
    end

    App --> Pipeline
    Pipeline --> Engines

    subgraph Engines["Domain & Novelty Engines"]
      NL["NaturalLanguageSearch\n+ PropertySearch"]
      Val["HedonicValuationEngine"]
      Fraud["SecurityAnomalyMonitor"]
      Escrow["EscrowStateMachine"]
      Crypto["ContractEnvelope\n(HMAC-SHA256 + Merkle)"]
      Upload["FileUploadGuard"]
    end

    Engines --> Cache[("Redis / APCu\nQueryCache & Rate Limits")]
    Engines --> DB[("MySQL 8.4 InnoDB\nACID + Composite Indexes")]
    Engines --> Storage[("Private Object/File Storage\nAadhaar & Ownership PDFs")]
    Engines --> Mail["SMTP / Mailpit Sandbox"]
    Engines --> Gateway["Payment Gateway Sandbox\n(HMAC Webhook)"]
```

### 2.2 Database Entity-Relationship Diagram (Modernized `001_modernized_schema.sql`)

```mermaid
erDiagram
    USERS ||--o{ AUTH_TOKEN : "holds sessions"
    USERS ||--o{ EMAIL_OTP : "verifies OTP / reset"
    USERS ||--o{ PROPERTY : "lists (created_by)"
    USERS ||--o{ PROPERTY : "buys/leases (buyer_id)"
    USERS ||--o{ PAYMENT : "sends / receives"
    USERS ||--o{ SECURITY_AUDIT_LOG : "actor"
    LOCATIONS ||--o{ PROPERTY : "categorizes"
    PROPERTY ||--o{ PROPERTY_AMENITIES : "has"
    AMENITY ||--o{ PROPERTY_AMENITIES : "tagged on"
    PROPERTY ||--o{ PAYMENT : "escrow orders"
    PROPERTY ||--o{ CONTRACT_ENVELOPES : "signed deeds"
    ADMIN_USERS ||--o{ ADMIN_AUTH : "admin sessions"

    USERS {
        int user_id PK
        varchar full_name
        varchar email UK
        varchar password
        tinyint isActive
        tinyint isEmailVerified
        tinyint isKYC
        varchar addhar_file
    }

    PROPERTY {
        bigint property_id PK
        varchar property_uid UK
        int location FK
        int property_size
        decimal price "DECIMAL(12,2)"
        tinyint property_type "0=Lease, 1=Sale"
        int created_by FK
        int buyer_id FK
        tinyint isActive
        tinyint isSold
        enum escrow_state "LISTED..SETTLED"
        int version "Optimistic Lock"
        date available_from
    }

    PROPERTY_AMENITIES {
        bigint property_id PK,FK
        int amenity_id PK,FK
    }

    PAYMENT {
        bigint payment_id PK
        bigint property_id FK
        int sender_id FK
        int receiver_id FK
        decimal amount "DECIMAL(12,2)"
        varchar razorpay_order_id UK
        varchar idempotency_key UK
        enum status
    }

    CONTRACT_ENVELOPES {
        bigint envelope_id PK
        bigint property_id FK
        json canonical_json
        char leaf_hash
        char prev_merkle_root
        char merkle_root UK
        char hmac_signature
    }

    IDEMPOTENCY_KEYS {
        varchar idempotency_key PK
        char request_fingerprint
        smallint response_code
        json response_body
        timestamp expires_at
    }

    SECURITY_AUDIT_LOG {
        bigint log_id PK
        varchar event_type
        enum severity
        int actor_user_id FK
        varchar actor_ip
        tinyint risk_score
        varchar action_taken
    }
```

### 2.3 Authentication & Authorization Workflow

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Slim as Slim 4 / SecurityBootstrap
    participant RL as RateLimiter
    participant DB as MySQL 8.4 (InnoDB)
    participant Mail as SMTP / Mailpit

    User->>Slim: POST /user/signin (email, password, CSRF token, CAPTCHA)
    Slim->>RL: consume("user_signin", clientIp, 8/300s)
    alt Quota Exceeded
        RL-->>Slim: allowed=false (retry_after)
        Slim-->>User: 302 Redirect + Rate Limit Error + Audit Log
    else Allowed
        Slim->>Slim: CSRF::validate("login-form") [POST-only, single-use persisted]
        Slim->>DB: SELECT user BY email
        Slim->>Slim: password_verify(input, bcrypt_hash)
        Slim->>Slim: session_regenerate_id(true) [Anti-Fixation]
        Slim->>DB: INSERT auth_token (CSPRNG session_uid, SHA-256 token hash)
        Slim-->>User: Set-Cookie (HttpOnly, SameSite=Lax, Secure) + 302 /
    end

    Note over User,DB: Every Protected Request Passes AuthorizationGate
    User->>Slim: GET /property/{uid}/edit
    Slim->>DB: Live SELECT user(isActive, isEmailVerified, isKYC)
    alt Inactive / Unverified / No KYC / DB Error
        Slim-->>User: Deny-Before-Dispatch -> 302 Redirect
    else Authorized Account
        Slim->>DB: SELECT property WHERE property_uid = :uid
        alt created_by != session.userId
            Slim-->>User: 403 Forbidden + idor_property_edit_form_blocked log
        else Owner Verified
            Slim-->>User: 200 OK (CSRF-Protected Edit Form)
        end
    end
```

### 2.4 Atomic Order Placement & Optimistic-Lock Escrow Workflow

```mermaid
sequenceDiagram
    autonumber
    actor BuyerA as Buyer #24 (T+0ms)
    actor BuyerB as Buyer #99 (T+1ms)
    participant FSM as EscrowStateMachine / Property
    participant DB as MySQL 8.4 InnoDB

    BuyerA->>FSM: reserveProperty(uid, buyer=24, expectedVersion=1, idemKeyA)
    BuyerB->>FSM: reserveProperty(uid, buyer=99, expectedVersion=1, idemKeyB)

    FSM->>DB: BEGIN TRANSACTION
    FSM->>DB: UPDATE property SET escrow_state='RESERVED', version=version+1, reserved_by=24 WHERE property_uid=:uid AND escrow_state='LISTED' AND version=1
    DB-->>FSM: rowCount = 1 (Winner: Buyer #24, version now 2)
    FSM->>DB: INSERT payment (order_id bound to property_id, buyer_id, amount)
    FSM->>DB: COMMIT
    FSM-->>BuyerA: 200 OK (order_id, version=2, TTL=15m)

    FSM->>DB: BEGIN TRANSACTION
    FSM->>DB: UPDATE property ... WHERE property_uid=:uid AND escrow_state='LISTED' AND version=1
    DB-->>FSM: rowCount = 0 (Stale version! Actual version = 2)
    FSM->>DB: ROLLBACK
    FSM-->>BuyerB: 409 Conflict (Optimistic Lock Mismatch — Zero Oversell)
```

### 2.5 Payment Processing, Fraud Scoring & Contract Minting Workflow

```mermaid
flowchart TD
    Start["POST /property/{uid}/buy\n(CSRF + Auth + PaymentSandboxGate)"] --> KYC["API::verifyKycCredentials()\n(Fail-Closed, json_encode)"]
    KYC -->|"Invalid"| DenyKYC["302 Redirect + Error"]
    KYC -->|"Verified"| Bind["DB Lookup: fetchPaymentByOrder(order_id)\nVerify sender_id & property_id Match"]
    Bind -->|"Mismatch"| BlockBind["Log payment_order_binding_mismatch\nAbort Checkout"]
    Bind -->|"Matched"| Fraud["SecurityAnomalyMonitor::evaluateTransaction()\n(Self-Dealing, Price Tamper, Velocity, Hedonic Delta)"]
    Fraud -->|"Risk >= 70 (BLOCK_AND_ALERT)"| BlockFraud["Log fraud_monitor_blocked_settlement\nAbort Checkout"]
    Fraud -->|"ALLOW / Verified"| Sig["Constant-Time HMAC-SHA256\nGateway Signature Verification"]
    Sig -->|"Invalid"| FailSig["Mark Payment FAILED\nLog payment_signature_rejected"]
    Sig -->|"Valid"| Tx["Property::settleOrderAtomic()\nSELECT payment FOR UPDATE +\nUPDATE property WHERE isSold=0 +\nUPDATE payment status='SUCCESS'"]
    Tx -->|"rowCount == 0"| Conflict["ROLLBACK (409 Conflict)"]
    Tx -->|"COMMIT"| CacheBust["QueryCache::bumpNamespace('properties')"]
    CacheBust --> Mint["ContractEnvelope::issueContract()\n(Canonical JSON + SHA-256 Merkle + HMAC-SHA256)"]
    Mint --> Done["Ownership Settled & Signed PDF Ready"]
```

### 2.6 Defense-in-Depth Security Architecture

```mermaid
flowchart TB
    L1["Layer 1: Transport & Edge\nApache ServerTokens Prod · Deny /files/upload & /storage · CSP · HSTS · XFO:DENY · nosniff"]
    L2["Layer 2: Abuse & Request Integrity\nSliding-Window RateLimiter · Single-Use Persisted POST-only CSRF · reCAPTCHA v2"]
    L3["Layer 3: Identity & Access Control\nStrict HttpOnly/SameSite Sessions · session_regenerate_id · Live DB AuthorizationGate · Route+SQL IDOR Checks"]
    L4["Layer 4: Input, Upload & Query Safety\nStrict Allowlists (Tables, Sorts, Types) · Bound Native PDO Prepares · Magic-Byte + 5MB FileUploadGuard · UTF-8 Output Escaping"]
    L5["Layer 5: Transaction & Document Integrity\nInnoDB ACID + Optimistic Version Locks · Idempotency Keys · SecurityAnomalyMonitor · HMAC-SHA256 + Merkle ContractEnvelope"]
    L6["Layer 6: Observability & Secret Hygiene\nEnv-Only Config (Zero Committed Secrets) · Secret-Redacting StructuredLogger (JSONL) · Sanitized ErrorHandler"]

    L1 --> L2 --> L3 --> L4 --> L5 --> L6
```

### 2.7 HTTP Request Lifecycle (Slim 4 Pipeline)

```mermaid
flowchart LR
    Req["Incoming HTTP Request"] --> Session["SecurityBootstrap\nstartSecureSession()"]
    Session --> Body["BodyParsingMiddleware"]
    Body --> Routing["RoutingMiddleware"]
    Routing --> SecHdr["Global SecurityHeaders\nMiddleware"]
    SecHdr --> RouteMW["Route Middleware\n(AuthorizationGate /\nPaymentModeGate)"]
    RouteMW --> Controller["Route Handler\n(RateLimit -> CSRF ->\nValidate -> Domain Engine)"]
    Controller -->|"Success"| Resp["PSR-7 Response\n+ OWASP Headers"]
    Controller -->|"Exception"| ErrMW["ErrorHandler\n(StructuredLogger +\nSanitized 4xx/5xx)"]
    ErrMW --> Resp
```

---

## 3. Scalability Evaluation: 100 vs. 1,000 vs. 10,000 Concurrent Users

| Dimension | 100 Concurrent Users | 1,000 Concurrent Users | 10,000 Concurrent Users |
|---|---|---|---|
| **Estimated Traffic Mix** | ~30–60 req/s (85% reads/search, 10% auth/profile, 5% mutations/checkout) | ~300–600 req/s (hot search pages + bursty checkout on popular listings) | ~3,000–6,000 req/s (sustained multi-region browse + flash-sale property races) |
| **App Tier Topology** | Single PHP 8.2-Apache / PHP-FPM container (2 vCPU, 1 GB RAM, OPcache enabled). | 2–4 stateless PHP-FPM + Nginx containers behind L7 Load Balancer (Nginx / ALB); PHP sessions moved from local disk to Redis. | Auto-scaled stateless PHP-FPM fleet (15–30 pods) behind CDN (Cloudflare/CloudFront) + L7 LB; static assets & property images served from S3 + CDN. |
| **Database Layer** | Single MySQL 8.4 InnoDB instance with our composite indexes (`idx_property_search`, `uq_property_uid`, `idx_auth_user_active_sid`). | Primary MySQL 8.4 (writes/escrow/auth) + 1 Read Replica (search/listings) + ProxySQL connection multiplexing. | Primary InnoDB (tuned buffer pool, NVMe) + 3–4 Read Replicas; partitioned `security_audit_log` by month; read-heavy full-text/geo search offloaded to OpenSearch/Meilisearch synced asynchronously. |
| **Caching & Rate Limiting** | Local APCu / single Redis container for `QueryCache` (45s TTL + namespace invalidation) and `RateLimiter`. | Dedicated Redis Cluster (sessions, `QueryCache`, atomic Lua sliding-window `RateLimiter`, idempotency fast-path). | Multi-AZ Redis Cluster + Edge CDN caching for public listings; stampede protection (singleflight/probabilistic early expiration). |
| **Async Offloading** | Synchronous SMTP via Mailpit/SES acceptable; PDF contract generated on demand (<100ms). | Offload OTP emails, TCPDF contract rendering, image thumbnailing, and audit log ingestion to a **Redis/RabbitMQ background queue** (keeping HTTP p99 < 150ms). | Dedicated worker pool consuming durable queues with dead-letter queues (DLQ), retry backoff, and separate PDF/media rendering workers. |
| **Concurrency & Overselling** | Optimistic `version` lock (`UPDATE ... WHERE version = ?`) handles contention cleanly in <5ms. | Optimistic lock + short-TTL reservation holds prevent double-spend; Redis distributed lock (`SET NX PX`) optionally short-circuits hot listing storms before hitting MySQL. | Per-property queue or Redis atomic semaphore fronting InnoDB `FOR UPDATE` settlement so 10,000 simultaneous clicks on one hot listing return instant `409 Conflict` without exhausting DB row-lock wait queues. |
| **Primary Bottleneck to Watch** | Eliminated by our fixes: legacy N+1 admin query (**15.0s** at 2.5k users) and MyISAM table locks would have collapsed even at 100 users! | Local file-backed sessions / `flock()` rate-limiter files do not share across multiple app containers -> must switch `session.save_handler = redis` and Redis rate-limit store. | MySQL write IOPS on `auth_token` & `security_audit_log` + connection fan-out -> requires short-lived JWT/Redis session validation, batched async audit logging, and ProxySQL. |

### Key Trade-Offs Justified
- **Optimistic Locking (`version`) vs. Pessimistic Locking (`SELECT ... FOR UPDATE`) for Reservations:** Reservations span user think-time (15 minutes during payment gateway interaction). Holding an InnoDB row lock across an HTTP round-trip would deadlock MySQL connections under load. Therefore, **optimistic locking** guards the `LISTED -> RESERVED` transition cleanly, while a brief millisecond-scoped `FOR UPDATE` inside `settleOrderAtomic()` serializes final ledger commits.
- **Namespace-Versioned Cache Invalidation (`properties_v{N}`):** Instead of slow `KEYS *` / `SCAN` prefix wipes in Redis/APCu whenever a property is added or sold, bumping a single integer key (`properties` v1 → v2) achieves $O(1)$ cache invalidation with zero stale-read windows.
- **Why Not Microservices?** Auth, property ownership, payment ledger, and contract minting share tight ACID invariants (`property.isSold = 1` + `payment.status = 'SUCCESS'` in a single InnoDB transaction). Splitting them into separate services would require Saga compensations and distributed 2PC complexity for zero scaling benefit below 10k concurrent users.
