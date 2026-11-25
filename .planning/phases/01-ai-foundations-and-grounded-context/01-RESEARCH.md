# Phase 1: AI Foundations and Grounded Context - Research

**Researched:** 2026-11-26
**Domain:** Authorization-safe PHP/PDO grounding, OpenRouter integration, evidence freshness, privacy, tracing, and executable tests
**Confidence:** HIGH

## Summary

Phase 1 should harden the existing course-AI subsystem rather than introduce an AI application framework or a second provider client. The repository is a brownfield, server-rendered PHP 8.2/PDO/MariaDB application with a plain PHP `OpenRouterClient`, resumable database jobs, an encrypted provider-key store, audit logging, CSRF helpers, and role resolution. The implementation should retain these abstractions and add explicit authorization, grounding, provenance, privacy, and test seams around them.

The highest-priority design change is to make every context and job operation object-scoped. `AICourseContext` currently assembles active trainee evidence, but `searchTrainees()` and `build()` accept arbitrary employee IDs and have no assignment-aware authorization; `AICourseJobStore::listJobs()` queries all jobs and `AICourseJobStore::get()`/snapshot methods fetch by ID alone. Course chat also accepts client-supplied course and history structures, so it needs server-owned course/job binding before it is treated as grounded. The current gaps are explicitly verified in the repository and codebase concerns.

The existing provider boundary is reusable. `OpenRouterClient::chat()` already supports catalog-selected models, encrypted key resolution, bounded retries/timeouts, JSON response formats, and returned usage/latency metadata. Phase 1 should centralize these calls behind the existing client, keep provider calls outside PDO transactions, add server-side reference/freshness validation, and attach a privacy-safe operational trace. No new AI SDK or framework is needed.

**Primary recommendation:** Introduce small repository-native services for `AIContextScope`, `AIEvidencePolicy`, and `AITrace`/`AIAudit` hardening; route trainee search/build and every job/chat/export operation through them; add a standalone PHP test runner under `tests/` using synthetic PDO fixtures and injected provider transport; and keep all critical validation deterministic in PHP.

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions

### Evidence Freshness
- **D-01:** Use a hybrid evidence policy: missing or outdated critical evidence blocks consequential AI actions, while non-critical or optional evidence may be used with explicit stale/limited-evidence warnings.
- **D-02:** Evidence source and date must be attached to the server-built AI context and made visible when that context informs a recommendation or learning-plan draft.

### Authorization Scope
- **D-03:** Instructor AI access is limited to assigned trainees and instructor-owned courses.
- **D-04:** Administrators retain administrative access within existing admin role boundaries, but AI job ownership and cross-admin mutation remain prohibited unless an explicit delegated policy is implemented.

### Prompt and Context Privacy
- **D-05:** Store a minimized server-side context snapshot only while needed for the AI workflow.
- **D-06:** Remove unnecessary names and nonessential trainee fields from provider prompts when stable identifiers are sufficient.
- **D-07:** Keep normal exports and logs free of prompt/context bodies; retain operational audit metadata instead.

### Test Foundation
- **D-08:** Phase 1 verification will use a balanced test setup: PHP unit-style seams, PDO/integration fixtures, and role/CSRF browser or HTTP smoke coverage.

### the agent's Discretion
- Choose the smallest maintainable test runner and fixture structure supported by the existing PHP/PDO repository.
- Choose whether stale thresholds are centralized or evidence-specific, provided critical evidence cannot bypass a user-visible block.
- Choose server-side implementations for context minimization, tracing, and audit metadata.

### Deferred Ideas
- Learner-facing skills-gap UI and recommendations — Phase 2.
- Instructor learning-plan drafting — Phase 2.
- Enhanced conversational chat scope — Phase 3.
- Production evaluation flywheel and expanded datasets — Phase 4.
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| GROUND-01 | Recommendations derive only from active courses, skills, employee evidence, and stored records | Implement active-record resolution and evidence allowlists in `AICourseContext`/a new scope/evidence policy |
| GROUND-02 | Recommendation evidence includes source and date | Add typed source/date/provenance fields to minimized context and expose them in UI/audit summaries |
| GROUND-03 | Unknown/inactive references are rejected | Validate IDs/names against active catalog tables and authorization-scoped records before/provider and before writer application |
| GROUND-04 | Stale/limited evidence is labeled and blocked from consequential actions | Implement action-specific critical-evidence gates; retain snapshot as optional warning only |
| SAFE-01 | AI job/context/export access is role/ownership/scope restricted | Centralize AI scope policy and filter every job/context/search/export row |
| SAFE-02 | Prompt/context minimized and absent normal exports/logs | Remove names from provider context, separate operational snapshots, and strip bodies from CSV/audit/traces |
| SAFE-03 | Provider key material never returned/logged plaintext | Continue `AIApiKeyStore`/`AISecretBox`; audit only key ID/fingerprint/last4 |
| SAFE-04 | State-changing AI endpoints require CSRF and role checks | Preserve `_bootstrap.php` plus `CSRF::requireValid()` and add endpoint/object tests |
</phase_requirements>

## Project Constraints (from copilot-instructions.md)

No `./copilot-instructions.md` exists in the working tree. Repository conventions remain governed by the loaded codebase maps and CONTEXT.md.

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Session, role, CSRF, and object scope | API / PHP endpoint | Domain class | Identity and scope are server-owned and must be enforced before evidence/provider calls |
| Grounded evidence assembly | API / domain service | Database | `AICourseContext` and PDO queries are the repository boundary for live/snapshot evidence |
| Evidence freshness policy | API / domain service | UI | Critical blocking is policy; UI only explains and displays the server result |
| OpenRouter transport/key/budget | API / domain service | External provider | Existing PHP cURL client owns no-PII request construction, retries, usage, and key resolution |
| Job state and step reservation | Database / service | API endpoint | PDO transactions and `FOR UPDATE` own resumable state; provider calls remain outside transactions |
| Normal audit and operational tracing | API / domain service | Database/log sink | Store no prompt/context bodies; retain actor, model, outcome, cost, and key fingerprint |
| Test fixtures and HTTP smoke | Test runner / PHP CLI | MariaDB browser session | Unit seams are injected; integration verifies real PDO locks and HTTP role/CSRF behavior |

## Standard Stack

### Core

| Library / Runtime | Version | Purpose | Why Standard |
|-------------------|---------|---------|--------------|
| PHP | 8.2.12 installed | Application/runtime | Verified XAMPP CLI; repository is custom PHP/PDO |
| PDO pdo_mysql | available | Database access | Existing prepared statements and transactional job state |
| MariaDB | 10.4.32 installed | Persistence | Existing schema and `GET_LOCK`/`FOR UPDATE` patterns |
| cURL/PHP OpenSSL/mbstring/JSON | available | Provider and security primitives | Required by existing OpenRouter and AES-256-GCM implementation |
| Existing plain-PHP AI classes | repository-local | Provider, context, jobs, audit | Reuse is the smallest brownfield-safe integration |

**Verified evidence:** The STACK map states PHP 8.2.12, XAMPP/MariaDB, PDO, cURL, OpenSSL, mbstring, and JSON. The runtime probe returned PHP `8.2.12`, MariaDB `10.4.32`, and enabled modules `curl`, `json`, `mbstring`, `openssl`, `pdo_mysql`. [VERIFIED: runtime probe 2026-11-26]

### Supporting

| Component | Purpose | When to Use |
|-----------|---------|-------------|
| Standalone `php tests/run.php` | PHP assertion runner | Unit-style seams and synthetic/injected PDO/provider tests |
| Dedicated PDO test schema/fixture script | Integration fixtures | Authorization, transaction, foreign-key, rollback, and idempotency tests |
| Browser fetch/CSRF smoke script | HTTP behavior | Verify login, role, method, CSRF, and object-scope responses |

**Installation:** None required for Phase 1 core. Do not introduce Composer, npm, LangChain, LangGraph, LlamaIndex, or a provider SDK. [VERIFIED: `.planning/codebase/STACK.md`—no package manifest/framework; `.planning/phases/01-ai-foundations-and-grounded-context/01-AI-SPEC.md`—existing PHP/OpenRouter no external framework]

### Alternatives Considered

| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| Standalone PHP runner | PHPUnit | PHPUnit is not installed; adding it is reasonable later but would expand this phase and require package tooling |
| Repository-native `AITrace` | Arize/OTel SDK | OTel/Arize is future observability infrastructure; the base tracing contract should first be database/audit safe and zero-dependency |
| Provider SDK | Existing cURL `OpenRouterClient` | An SDK adds dependency/routing behavior and duplicates key/config logic |

**Package legitimacy audit:** Not applicable because no external package is required or recommended for the core implementation. External eval/tracing packages in the AI-SPEC should remain deferred until an explicit execution plan and package gate.

## Architecture Patterns

### System Architecture Diagram

```text
Browser/session
  |
  | authenticated fetch + CSRF
  v
AI AJAX endpoint
  | POST/GET, role resolution
  v
AI authorization/scope policy
  | 401/403 on unauthenticated/wrong role/no object scope
  v
AICourseContext + evidence/freshness policy
  | active IDs, source, date, allowed fields
  v
Minimized server context
  | no names when identifiers suffice
  v
OpenRouterClient::chat
  | bounded cURL, model/key, retry/timeout
  v
JSON/domain validation
  | unknown/stale/invalid reference -> 422/block
  v
Resumable job/step state in PDO transaction
  | provider outside lock; FOR UPDATE reservation
  v
Audit/trace metadata only
  actor, role, scope, model, key fingerprint, outcome, cost, latency
```

### Pattern 1: Central Authorization and Scope Service

**What:** A new `AIAuthorization`/`AIScopePolicy` class should answer role-, assignment-, course-, learner-, and job-ownership questions from database state. It must be called before search/build/get/list/retry/cancel/apply/export/chat.

**When to use:** Every AI endpoint and every AI domain operation that receives or returns learner/course/job data.

**Repository basis:** [VERIFIED: `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php:29-65`] `_bootstrap.php` returns the shared PDO/employee/audit context and currently only checks `role === admin` or an instructor constant. [VERIFIED: `modules/learning/classes/LearningRole.php:3-15,25-43`] role resolution loads `ld_user_role.learning_role`, then falls back to role/department/heuristic values. [VERIFIED: `modules/learning/classes/AICourseJobStore.php:36-47,449-458`] `get()`/`snapshot()` and `listJobs()` use no caller-ID predicate.

**Example skeleton:**
```php
$scope = new AIAuthorization($pdo);
$decision = $scope->authorizeLearnerContext(
    $ctx['employeeId'],
    $ctx['role'],
    $learnerId
);
if (!$decision['allowed']) {
    aiEndpointError($decision['http_status'], $decision['message']);
}
```

**Implementation guidance:**
- For admins: preserve existing administrative role boundaries and require `created_by === employeeId` for mutation/list/read of job objects unless a separate delegated policy record explicitly grants access.
- For instructors: require an assigned trainee relationship and an instructor-owned course. Use `ld_learning_path.assigned_to/instructor_id`, `ld_course.instructor_id`/`ld_course_instructor`, and active enrollment/assignment records rather than department-name heuristics.
- Do not let a client supply `course_owner_id` or `learner_id` and then use it without server-side validation.
- Check `ld_enrollment.status`, `ld_course.status`, and instructor ownership each time the object is used.
- Return 401 for no session, 403 for wrong role/scope, 404 only for absent objects not owned by an authorized actor, and 422 for malformed IDs.

### Pattern 2: Evidence Provenance and Freshness

**What:** Extend `AICourseContext::build()` to return structured evidence entries with `key`, `source`, `as_of`, `freshness`, `coverage`, and a `critical` flag. The prompt-safe context should contain only active IDs/names and these provenance markers.

**When to use:** Any consequent gap or course recommendation. Snapshot evidence is optional fallback, not a substitute for live critical evidence.

**Repository basis:** [VERIFIED: `modules/learning/classes/AICourseContext.php:189-220,740-770`] live evidence is preferred, `ld_skill_snapshot` is fallback, and snapshot age greater than 30 days is currently only a warning. [VERIFIED: `modules/learning/classes/AICourseContext.php:300-368`] context already includes `source`, `limited_evidence`, warnings, and evidence counts. [VERIFIED: `modules/learning/classes/AICourseContext.php:828-896`] skill IDs are resolved against active skills and unknown/invalid exclusions are warning-only.

**Recommended policy:**
- Live active skills/course/module/enrollment evidence is critical for concrete gap and course conclusions.
- A snapshot older than 30 days is stale. Missing live evidence plus stale snapshot blocks a consequential recommendation.
- A fresh snapshot may support optional fallback only with a visible source/date warning.
- Optional evidence exclusions should remain labels/warnings rather than silently changing a critical policy gate.
- Unknown/inactive skill, course, employee, module, or enrollment IDs fail before provider construction; warning-only invalid selected IDs are insufficient.
- For preview/UI context, return a block result rather than an implicit `limited_evidence` context when a critical action requires live evidence.

**Code skeleton:**
```php
$gate = (new AIEvidencePolicy())->evaluate($context, [
    'action' => 'learning_recommendation',
    'critical' => ['active_employee', 'active_skills', 'live_or_fresh_snapshot'],
]);
if (!$gate['allowed']) {
    aiEndpointError(422, $gate['message'], ['evidence' => $gate['evidence']]);
}
```

### Pattern 3: Prompt Minimization

**What:** Store and send only stable IDs and normalized evidence. Remove trainee names and nonessential profile fields while retaining server-side IDs for authorization.

**Repository basis:** [VERIFIED: `modules/learning/classes/AICourseContext.php:300-327`] provider context still includes `trainee.name`, `department`, `position`, `hire_date`, and `employment_status` under the `trainee` key. [VERIFIED: `modules/learning/classes/AICourseContext.php:1-12`] class documentation claims no PII, but the implementation includes these fields.

**Provider prompt shape:**
```text
learner_ref: <authorized stable employee_id>
source/evidence date:
  live enrollments as_of=<date>
  active skills as_of=<database timestamp/date>
  snapshot as_of=<snapshot_date only if fresh/allowed>
selected skill ids:
  [{id, name}]
warnings:
  [user-visible stale/limited labels]
```

Omit name, email, employee code, department, position, hire date, salary, and birth/performance fields unless a specific downstream policy proves they are necessary. Stable IDs are sufficient for future recommendations and catalog resolution.

### Pattern 4: Job Ownership and Step Integrity

**What:** Every job method must verify `created_by`, `course_owner_id`, and learner scope before read/mutation; list/export must add the same predicate. Job steps remain resumable and row-locked, but stale/running jobs need a bounded recovery policy.

**Repository basis:** [VERIFIED: `modules/learning/classes/AICourseGenerator.php:66-198,216-218`] `createJob()` writes `created_by/owner/learner`, but `listJobs()` delegates to the unscoped store. [VERIFIED: `modules/learning/classes/AICourseGenerator.php:226-310`] `advance()` locks/fetches only by job ID and handles stale running steps. [VERIFIED: `modules/learning/classes/AICourseJobStore.php:151-175,448-458`] job creation and list queries persist/display job fields without caller predicates.

**Implementation guidance:**
- Add `getForCaller($jobId, callerId, role, scope, $forUpdate)` and `listJobsForCaller(...)`.
- Wrap every `approve`, `advance`, `retry`, `cancel`, `get`, `apply`, and export row in the same authorization decision.
- Keep provider calls outside transactions.
- On stale running state, mark failed and require explicit retry; do not silently restart work or provider calls.
- Keep the existing one-step/unique-step state machine, but add a per-step revision/idempotency key if retry semantics remain revision-specific.
- Retain successful earlier steps; retry only the latest failed step explicitly as the Phase 1 contract.

### Pattern 5: Privacy-Safe Audit and Tracing

**What:** Audit operational metadata, not raw bodies. Add a repository-local trace record or append stable event metadata to `ld_ai_audit_log` only if a trace ID and a bounded retention policy exist.

**Repository basis:** [VERIFIED: `modules/learning/classes/AIAudit.php:12-43`] `AIAudit::log()` writes actor, action, entity, display-safe metadata, IP, and timestamp and has no raw-body parameter by contract. [VERIFIED: `modules/learning/classes/AICourseJobStore.php:151-175,189-206`] job and step tables can persist `brief_json`, `context_json`, `request_json`, and `response_json`. [VERIFIED: `ld_schema_2026-10-27_185738.sql:47-107`] these fields are persisted in `ld_ai_course_job` and `ld_ai_course_job_step`.

**Allowed trace fields:**
- trace/request ID
- actor ID and role
- scope decision/category
- evidence freshness/source state
- prompt version
- model slug
- provider HTTP status
- key ID/fingerprint/last4
- attempt/retry count
- latency and usage
- estimated/actual cost
- validation category
- job/step state
- retention disposition

**Forbidden fields:**
- plain provider key or master key
- ciphertext/nonce
- prompt, response, context, or brief bodies
- names/PII where they are not operationally necessary
- raw transport or database exception text

For the first phase, use database-backed audit rows plus optional server log lines containing only the trace/event fields above. Do not add an OTLP exporter that requires external PHP packages until the no-framework baseline is complete. OpenTelemetry remains a future deployment option, not a Phase 1 package requirement.

### Pattern 6: No-Framework OpenRouter Integration

**What:** Continue using `OpenRouterClient::chat()` and cURL. The client is already injectable and can be tested by replacing transport/key/sleep closures.

**Repository basis:** [VERIFIED: `modules/learning/classes/OpenRouterClient.php:1-34`] transport, key provider, sleeper, and settings are injected constructor seams. [VERIFIED: `modules/learning/classes/OpenRouterClient.php:57-180`] chat resolves an allowed model/key and applies bounded token, temperature, retry, timeout, and response-format settings.

**Prescriptive provider rules:**
- Every call requires an enabled catalog model and cost mode allowed by `ld_ai_model`.
- Every call declares `temperature` and `max_tokens`.
- Production retries remain bounded to the configured maximum; JSON Schema fallback is independent of transient HTTP retry policy.
- Provider calls occur outside MySQL transactions.
- 200 is never evidence of valid domain output; decode and run PHP schema/reference/freshness validation.
- Record actual usage and returned model metadata; do not silently replace model routing with fallback and lose attribution.
- Raw provider response remains outside normal audit and export paths.

## Reusable Patterns

| Existing asset | Reuse in Phase 1 | Required change |
|----------------|-----------------|-----------------|
| `_bootstrap.php` | Session, role, schema, PDO, audit setup | Add scope-policy helper and consistently require GET/POST/CSRF method guards |
| `AICourseContext` | Live/snapshot evidence assembly | Remove PII from prompt-safe context; add source/date/freshness/critical metadata and authorization input |
| `AICourseGenerator` | Staged job state and provider calls | Add caller ownership checks to every job method and evidence preflight |
| `AICourseJobStore` | Short transactions and row locks | Add caller-scoped get/list/step operations and retention purge |
| `AICourseWriter` | Draft-only transactional application | Add ownership/learner/course/active-scope checks before ready apply |
| `OpenRouterClient` | cURL, key, retries, usage | Keep as sole provider transport; add trace fields and key fingerprint metadata |
| `AIAudit` | Append-only operational audit | Add metadata allowlist and forbidden-field tests |
| `CSRF` | State-changing token validation | Preserve on all mutations; block tokens in query strings for token hygiene |

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| Provider transport | New HTTP/OpenRouter wrapper | Existing `OpenRouterClient` | It already owns cURL, key, retry, timeout, and usage |
| Provider key encryption | Custom crypto or plaintext keys | `AISecretBox` + `AIApiKeyStore` | AES-GCM key lifecycle and key fingerprint are already established |
| JSON/role validation | Ad hoc regex and UI-only checks | PDO-active lookups + `AICourseBlueprint`/new evidence policy | UI checks do not protect AJAX/direct calls |
| Transactional course writer | Custom per-row partial writes | `AICourseWriter` inside one transaction | Existing writer handles rollback and repeated apply idempotency |
| CSRF token generation | URL/header-only custom auth | `CSRF::generate/validate/requireValid` | Session-bound `random_bytes` and `hash_equals` are already used |
| Test HTTP provider | Live provider calls | Injected `OpenRouterClient` transport/key/sleeper | Deterministic 200/400/429/5xx fixtures prevent real cost |

**Key insight:** The repository already contains the major security and stateful primitives; the main Phase 1 work is to close bypasses and add explicit contracts, not replace the architecture.

## Common Pitfalls

### Pitfall 1: Role Check Without Object Scope

**What goes wrong:** A caller is an admin or instructor, therefore arbitrary trainee/job/course IDs are accepted.
**Why it happens:** `_bootstrap.php` checks role but `AICourseContext`, job store, and writer do not receive a complete scope policy.
**How to avoid:** Centralize role plus assignment/ownership in one policy and call it for search, build, job, chat, apply, and export.
**Warning signs:** A job ID or learner ID works across two users or a list contains cross-admin rows.

### Pitfall 2: Warning-Only Stale Evidence

**What goes wrong:** A snapshot `>30 days` or limited evidence is used to justify a course or gap action.
**Why it happens:** `AICourseContext` records stale as a warning and `source !== live` only in `limited_evidence`.
**How to avoid:** Return a typed critical gate and block the action server-side; warn only for optional evidence.
**Warning signs:** Provider call occurs after `limited_evidence=true` or stale snapshot.

### Pitfall 3: Unknown IDs Ignored by Context

**What goes wrong:** Unknown selected skill IDs are reported only in warnings or are silently ignored.
**Why it happens:** `resolveSelectedSkills()` adds invalid IDs to warnings rather than failing the build.
**How to avoid:** Separate preview warning for non-gap active skills and hard rejection for unknown/inactive IDs.
**Warning signs:** Provider context contains catalog names/IDs not in active skill catalog.

### Pitfall 4: Chat Course Context Comes from the Browser

**What goes wrong:** A caller supplies an arbitrary course object or cross-owner history.
**Why it happens:** `course-chat.php` validates browser JSON lengths but not server-owned course ownership or identity.
**How to avoid:** For Phase 1 add course/job ID resolution and scope binding; reject client-supplied course records until server ownership is proven.
**Warning signs:** Instructor chat calls name a course ID absent from authorized `ld_course`/assignment records.

### Pitfall 5: Prompt Bodies Persist as Operational Data

**What goes wrong:** Names, context, and provider request/response data survive in job step tables, exports, backups, or logs.
**Why it happens:** `brief_json`, `context_json`, `request_json`, and `response_json` are written with no prompt-retention purge.
**How to avoid:** Minimize context, encrypt if snapshot must survive, set a retention purge, and forbid bodies in normal audit/export/logs.
**Warning signs:** Dump or CSV contains names, context JSON, or provider response text.

### Pitfall 6: Provider 200 Treated as Grounded Output

**What goes wrong:** Malformed or unsupported provider output reaches review/application.
**Why it happens:** HTTP success is not a domain validation result.
**How to avoid:** Decode with `JSON_THROW_ON_ERROR`, enforce strict types/IDs, validate active records, and run blueprint quality before writer apply.
**Warning signs:** Writer inserts fallback values or counts fewer questions than declared.

### Pitfall 7: Cross-Admin Mutation

**What goes wrong:** Any admin can get, advance, retry, cancel, or apply another admin's job.
**Why it happens:** Job methods use only job ID and the bootstrap allows every admin.
**How to avoid:** Default ownership to `created_by`; implement explicit delegated policy before allowing cross-admin access.
**Warning signs:** A second admin can mutate a job without a delegation row.

## Code Examples

### Example 1: Caller-Scoped Job Fetch

```php
// Repository pattern: prepared SQL, short transaction, explicit caller predicate.
public function getForCaller(int $jobId, int $employeeId, string $role, bool $forUpdate = false): ?array
{
    $sql = 'SELECT * FROM ld_ai_course_job
             WHERE id = :id';
    if ($role !== 'admin') {
        $sql .= ' AND created_by = :employee_id';
    } else {
        // Cross-admin access remains prohibited unless an explicit delegation
        // policy is implemented and loaded before this method.
        $sql .= ' AND created_by = :employee_id';
    }
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
        ':id' => $jobId,
        ':employee_id' => $employeeId,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}
```

### Example 2: Evidence Gate

```php
if (($context['limited_evidence'] ?? false) === true
    || ($context['skills']['source'] ?? '') !== 'live') {
    aiEndpointError(422, 'Critical evidence is missing or stale. Refresh the source records before continuing.', [
        'evidence' => $contextResult['evidence'] ?? [],
        'warnings' => $context['warnings'] ?? [],
    ]);
}
```

This gate is intentionally a server-side failure, not a UI warning. Optional stale evidence may remain allowed with a visible warning under D-01.

### Example 3: Provider Fixture

```php
$client = new OpenRouterClient(
    $pdo,
    null,
    static fn(string $url, array $headers, string $body, int $timeout): array => [
        'status' => 429,
        'body' => json_encode(['error' => ['message' => 'test fixture']]),
        'error' => '',
    ],
    static fn(): ?string => 'test-key',
    static fn(float $seconds): void => null,
    ['max_retries' => 2]
);
```

No real key or network call is used. Production key resolution remains in `AIApiKeyStore`.

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| Framework-style AI orchestration | Existing plain PHP/PDO staged jobs | Brownfield baseline | No runtime migration; add scope/evidence policy around existing classes |
| Role-only endpoint authorization | Role + assignment + ownership + object checks | Phase 1 | Cross-learner/cross-admin access becomes explicit and testable |
| Snapshot/stale warning | Evidence source/date + action-specific block | Phase 1 | Consequential actions cannot proceed on stale critical evidence |
| Prompt/context persistence without policy | Minimized context, operational audit metadata, retention purge | Phase 1 | Limits PII/provider-body retention |
| Provider call inside UI/session logic | Server-only `OpenRouterClient` plus resumable steps | Existing/current | Preserve key privacy and transaction safety |

**Deprecated/outdated:** Do not use hard-coded Learning-role IDs/names/department fallbacks as authoritative authorization. `LearningRole::resolveWithAssignment()` contains `[VERIFIED: `modules/learning/classes/LearningRole.php:25-43`] role ID `1`, role-name containing `system admin`, employee IDs `35/1007/1018`, role ID `7`, role-name containing `learning`, and department-name containing `instructor` as fallbacks. These are not a sufficient Phase 1 scope boundary.

## Runtime State Inventory

Not applicable. This is not a rename/refactor/migration phase.

## Common Pitfalls

Additional implementation risks are covered above. No runtime rename inventory is required.

## Validation Architecture

### Test Framework

| Property | Value |
|----------|-------|
| Framework | Standalone PHP assertion runner |
| Config file | `tests/phpunit.xml` only if PHPUnit is later approved; initially `tests/run.php` |
| Quick run command | `php tests/run.php --group=phase1` |
| Full suite command | `php tests/run.php` |

No Composer or npm test package is required for the initial suite. The first runner should be executable under XAMPP PHP 8.2.12 and print PASS/FAIL plus an exit code.

### Phase Requirements → Test Map

| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| GROUND-01 | Only active employee/skill/course/enrollment evidence enters context | unit + PDO integration | `php tests/run.php --filter=grounding_active_records` | ❌ Wave 0 |
| GROUND-02 | Source/date attached and stale/limited warning visible | unit | `php tests/run.php --filter=evidence_provenance` | ❌ Wave 0 |
| GROUND-03 | Unknown/inactive IDs rejected | unit + PDO integration | `php tests/run.php --filter=reference_validation` | ❌ Wave 0 |
| GROUND-04 | Stale-critical evidence blocks provider call/application | unit + integration | `php tests/run.php --filter=evidence_freshness` | ❌ Wave 0 |
| SAFE-01 | Cross-admin/cross-learner/cross-course access denied | HTTP smoke + PDO integration | `php tests/run.php --filter=authorization_scope` | ❌ Wave 0 |
| SAFE-02 | Prompt/response/context absent logs, exports, and normal audit | unit + filesystem/export check | `php tests/run.php --filter=privacy_redaction` | ❌ Wave 0 |
| SAFE-03 | Provider key never returned/logged | unit + secret regex | `php tests/run.php --filter=provider_secrets` | ❌ Wave 0 |
| SAFE-04 | State-changing endpoints reject missing CSRF/wrong role | HTTP smoke | `php tests/run.php --filter=csrf_role_smoke` | ❌ Wave 0 |

### Sampling Rate

- **Per task commit:** quick Phase 1 filter or full standalone runner if the task is security/grounding.
- **Per wave merge:** full `tests/run.php` plus PHP syntax check.
- **Phase gate:** Full suite, PHP syntax scan, and role/CSRF smoke must be green before `/gsd-verify-work`.

### Wave 0 Gaps

- [ ] `tests/run.php` — assertion runner and filter dispatch.
- [ ] `tests/fixtures/phase1.php` — synthetic employees, skills, courses, assignments, jobs, and active/inactive states.
- [ ] `tests/integration/pdo_fixture.php` — disposable MariaDB test schema and transaction/reset helpers.
- [ ] `tests/unit/AICourseContextTest.php` — freshness, PII minimization, and active reference cases.
- [ ] `tests/unit/AIAuthorizationTest.php` — admin/instructor/learner/assignment scope matrix.
- [ ] `tests/unit/AIAuditTest.php` — forbidden prompt/key/context fields.
- [ ] `tests/unit/OpenRouterClientTest.php` — transport 200/400/429/5xx/timeout fixture cases.
- [ ] `tests/integration/AICourseWriterTest.php` — rollback and repeat-apply idempotency.
- [ ] `tests/http/ai-scope-smoke.php` — same-origin role/CSRF/object boundary HTTP checks.

## Security Domain

### Applicable ASVS Categories

| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | yes | Require existing PHP session and active employee; reject unauthenticated 401 |
| V3 Session Management | yes | Session timeout, secure flags/SameSite review, CSRF, and session role re-resolution |
| V4 Access Control | yes | Role plus assignment/ownership/job/course/learner object policy |
| V5 Input Validation | yes | Prepared PDO, strict PHP types/JSON, active-ID lookup, response schema/domain validation |
| V6 Cryptography | yes | Existing AES-256-GCM key storage and provider-key secrets; never add plaintext/hand-rolled crypto |

### Known Threat Patterns

| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Cross-learner trainee-context access | Information Disclosure | Server-side assignment policy and active PDO predicates |
| Cross-admin job get/mutate/export | Elevation of Privilege | Ownership and explicit delegation policy on every job/export operation |
| Prompt/context body leakage | Information Disclosure | PII allowlist, body-free audit/export, retention purge |
| Provider key exposure | Information Disclosure | `AIApiKeyStore`/`AISecretBox`; audit fingerprint/last4 only |
| CSRF-mutated AI job/course state | Tampering | `CSRF::requireValid()` plus POST-only checks |
| Unknown/inactive/stale references | Tampering/Spoofing | Active catalog lookups and action-specific critical evidence gate |
| Stuck/overlapping job advance | Denial of Service | `FOR UPDATE`, stale lease state, explicit retry, cost limits |
| Provider repeat/cost bypass | Financial/Denial | Shared quota ledger and bounded retries/caps |

**Sensitive source observed:** [VERIFIED: `ld_database_2026-10-27_183230.sql:31`] repository snapshot contains an active-looking `ld_ai_api_key` row with ciphertext, nonce, fingerprint, and last4; rotate and exclude provider-key rows from future dumps. Do not quote the ciphertext/nonce in implementation or tests.

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| XAMPP PHP CLI | Test runner/syntax check | ✓ | 8.2.12 | Apache PHP is the alternate runtime |
| MariaDB | PDO integration fixtures | ✓ | 10.4.32 | Synthetic `PDO` unit fixtures |
| cURL PHP extension | OpenRouter test and live calls | ✓ | enabled | Transport-injected unit tests |
| pdo_mysql | Database integration | ✓ | enabled | Synthetic transport/array fixtures |
| mbstring/OpenSSL/JSON | Context and key handling | ✓ | enabled | No fallback for required production security |
| OpenRouter API key | Live smoke only | Unknown | — | Injected fixtures for automated tests |
| Composer/npm | Core implementation | ✗/not used | — | No package required |
| Arize/Phoenix/OTel packages | Future external tracing | ✗/not used | — | Database/AIAudit trace baseline |

**Missing dependencies with no fallback:** A live OpenRouter key/model is not required for automated Phase 1 tests, but live key/model smoke remains a separate environment checkpoint.

**Missing dependencies with fallback:** External observability packages are fallback/deferred; use the audit and database trace contract first.

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | The current no-Promptfoo/no-OTel baseline should remain package-free in Phase 1 | Standard Stack/Tracing | Extra package setup could expand scope or require Composer/npm |
| A2 | Instructor assignment can be determined from `ld_learning_path`, `ld_course`, `ld_course_instructor`, and enrollment records | Authorization Scope | A deployment may use additional assignment tables/policies and need explicit schema mapping |
| A3 | A 30-day snapshot threshold is suitable for every evidence source | Evidence Freshness | Domain-specific evidence (appraisals/role snapshots) may need shorter or longer action-specific thresholds |

## Open Questions (Resolved for Phase 1)

1. **Cross-admin delegated access — RESOLVED**
   - D-04 owner-only behavior is authoritative. Implement no cross-admin mutation or read delegation in Phase 1. A future explicit delegation policy is deferred outside this phase.

2. **Authoritative instructor trainee assignment — RESOLVED**
   - Use an active assignment match across `ld_learning_path.instructor_id/assigned_to` or `ld_course.instructor_id`/`ld_course_instructor`, with the trainee active and the course/enrollment active. One source is not treated as sufficient without the matching relationship.

3. **30-day snapshot threshold — RESOLVED**
   - Preserve 30 days as the skill-snapshot default, but centralize thresholds by action type in `AIEvidencePolicy`. Critical evidence for any consequential action is blocked when missing or stale beyond its action-specific threshold.

4. **Trace contract location — RESOLVED**
   - Use existing `ld_ai_audit_log` operational metadata plus a bounded `trace_id` field if the schema can add it safely. Do not add a separate trace table or external observability package in Phase 1.

## Sources

### Primary (HIGH confidence)

- Repository source: `modules/learning/classes/AICourseContext.php` — live/snapshot evidence, PII fields, active skill resolution
- Repository source: `modules/learning/classes/AICourseJobStore.php` — job/step persistence, unscoped get/list methods
- Repository source: `modules/learning/classes/AICourseGenerator.php` — staged generation, ownership fields, advance/retry/cancel state
- Repository source: `modules/learning/classes/AICourseWriter.php` — draft-only apply, transactions, idempotency
- Repository source: `modules/learning/classes/OpenRouterClient.php` — cURL, key resolution, model, retries, response format
- Repository source: `modules/learning/classes/AIAudit.php` — audit metadata and append-only behavior
- Repository source: `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` — role/bootstrap/CSRF dependencies
- Repository schema: `ld_schema_2026-10-27_185738.sql` — AI tables and JSON fields
- Official OpenRouter docs: https://openrouter.ai/docs/api/api-reference/chat/create-a-chat-completion
- Official PHP PDO docs: https://www.php.net/manual/en/book.pdo.php
- Official OpenTelemetry PHP docs: https://opentelemetry.io/docs/languages/php/

### Secondary (MEDIUM confidence)

- Codebase maps: `STACK.md`, `ARCHITECTURE.md`, `STRUCTURE.md`, `INTEGRATIONS.md`, `CONCERNS.md`, `TESTING.md`, `CONVENTIONS.md`
- Phase contract: `01-CONTEXT.md`, `01-AI-SPEC.md`
- OpenRouter model fallback docs: https://openrouter.ai/docs/guides/routing/model-fallbacks

### Tertiary (LOW confidence)

- No unresolved external ecosystem claims are used as authoritative requirements.

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH - repository and runtime verified
- Authorization and context: HIGH - source files and codebase concerns verified
- Evidence policy: HIGH - source implementation and locked context decisions verified
- Tracing/test setup: HIGH - repository gap and runtime verified; external package not needed
- Pitfalls: HIGH - source-level root causes cross-checked

**Research date:** 2026-11-26
**Valid until:** 30 days for stable PHP/PDO patterns; recheck OpenRouter and OpenTelemetry documentation before adding external dependencies
