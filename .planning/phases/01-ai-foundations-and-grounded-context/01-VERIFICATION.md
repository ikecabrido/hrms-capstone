---
phase: 01-ai-foundations-and-grounded-context
verified: 2026-11-25T22:24:50Z
status: human_needed
score: 11/14 must-haves verified
covered_files:
  - .planning/phases/01-ai-foundations-and-grounded-context/01-01-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-01-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-02-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-02-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-03-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-03-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-04-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-04-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-05-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-05-SUMMARY.md
  - modules/learning/classes/AIAnalytics.php
  - modules/learning/classes/AIAudit.php
  - modules/learning/classes/AIAuthorization.php
  - modules/learning/classes/AICourseContext.php
  - modules/learning/classes/AICourseGenerator.php
  - modules/learning/classes/AICourseJobStore.php
  - modules/learning/classes/AICourseWriter.php
  - modules/learning/classes/AIEvidencePolicy.php
  - modules/learning/classes/OpenRouterClient.php
  - modules/learning/js/course-ai-chat.js
  - modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php
  - modules/learning/pages/admin/ai-assistant/ajax/audit.php
  - modules/learning/pages/admin/ai-assistant/ajax/course-chat.php
  - modules/learning/pages/admin/ai-assistant/ajax/export-jobs.php
  - modules/learning/pages/admin/ai-assistant/ajax/job.php
  - modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php
  - modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php
  - tests/fixtures/phase1.php
  - tests/http/ai-scope-smoke.php
  - tests/http/ai-test-router.php
  - tests/integration/AICourseWriterTest.php
  - tests/integration/AITraceCorrelationTest.php
  - tests/integration/pdo_fixture.php
  - tests/run.php
  - tests/unit/AIAuditTest.php
  - tests/unit/AIAuthorizationTest.php
  - tests/unit/AICourseContextTest.php
  - tests/unit/OpenRouterClientTest.php
covered_digest: "v4:sha256:ef46da7c6e35cc1674b95b4ce007f70bb154cbeaa765ea5518cc486a4276cae7"
behavior_unverified: 2
overrides_applied: 0
re_verification:
  previous_status: gaps_found
  previous_score: 10/13
  gaps_closed: []
  gaps_remaining:
    - "Persisted job trace is selected by the apply endpoint, but no lifecycle test asserts trace equality through writer audit."
  regressions: []
decision_coverage:
  honored: 8
  total: 8
  not_honored: []
deferred:
  - truth: "Authenticated endpoint mutation-boundary cases and an isolated PDO fixture consumer are absent; the course fixture also labels its nominally active course 'published'."
    addressed_in: "Phase 4"
    evidence: "ROADMAP Phase 4 success criterion 4: 'Automated test coverage gates merge-critical authorization, grounding, and writer behavior.'"
behavior_unverified_items:
  - truth: "One workflow trace_id correlates persisted context, provider/job events, apply authorization, and writer audit."
    test: "Create a job with one trace_id, advance it, then apply it on a later request; compare the persisted context trace with provider, job/authorization, and writer audit traces."
    expected: "Every job-scoped event uses the exact trace_id persisted at job creation; the new apply request trace is not substituted."
    why_human: "The endpoint code reads the trace from the owned job context and passes it to the writer, but AITraceCorrelationTest only checks a provider result and source substrings; no test executes and compares the lifecycle."
  - truth: "Provider retry bounds hold for transient errors and transport timeout."
    test: "Run a named injected-transport test for timeout→200, 429→200, and repeated timeout with max_retries=1."
    expected: "The first two cases make exactly two attempts and report one retry; repeated timeout terminates after two attempts without network access."
    why_human: "An inline injected-transport probe passed in this verification, but the committed provider test sets max_retries=0 and does not protect the retry transition against regression."
human_verification:
  - test: "Check evidence preview readability"
    expected: "The context preview clearly displays evidence source, date, freshness, and any stale/limited warning."
    why_human: "The values are wired to the admin UI, but visual readability requires a browser."
  - test: "Verify persisted workflow trace through apply"
    expected: "Persisted context, provider/job events, and the apply writer audit all share one trace_id."
    why_human: "No named test executes the staged job lifecycle and asserts this equality."
  - test: "Add/run a named provider retry test"
    expected: "Injected timeout and 429 retries stay bounded, including terminal timeout after the configured retry count."
    why_human: "The current checked-in provider test does not exercise a positive retry budget; the one-off probe is not durable regression coverage."
---

# Phase 1: AI Foundations and Grounded Context Verification

**Phase Goal:** Establish authorization-safe, grounded context and evaluation scaffolding for all L&D AI features.  
**Verified:** 2026-11-25T22:24:50Z  
**Status:** human_needed  
**Re-verification:** Yes — after commit `32750b2`

## Verification Context

- `.planning/STATE.md` identifies Phase 1 as the current focus. `HEAD` is exactly `32750b2`; the verification assessed the current worktree, including pending edits in `tests/http/ai-scope-smoke.php` and `tests/unit/OpenRouterClientTest.php`. Existing unrelated worktree edits/deletions were left untouched.
- Read all five phase plans and summaries, `01-AI-SPEC.md`, `01-CONTEXT.md`, the prior verification report, roadmap, requirements, project context, and state. No `copilot-instructions.md`, `.github/skills/`, or `.agents/skills/` exists; configured `gsd-verifier` project skills are empty.
- The prior report was `gaps_found`, 10/13. The writer fake is now stateful and its rollback/idempotency test passes. The persisted trace code path is corrected in `job.php`, but the lifecycle equality test remains absent. The broader authenticated HTTP/PDO test gap is deferred to Phase 4 because its roadmap criterion explicitly gates authorization, grounding, and writer test coverage.
- `ROADMAP.md` still says three plans and lists 01-01 through 01-03, while the phase directory and roadmap analysis contain five plans and summaries. This planning metadata drift does not change the five plans verified here.
- `C:\xampp\php\php.exe` is the available PHP runtime; plain `php` is not on PowerShell `PATH`.
- The fingerprint fields above were produced by `gsd-tools query verification.fingerprint`; the report itself is excluded by that command.

## Goal Achievement

### Observable Truths

| # | Truth | Status | Evidence |
|---|---|---|---|
| 1 | AI contexts contain only authorized, dated, active records. | ✓ VERIFIED | The context endpoint authorizes before building. `AICourseContext::build()` rejects inactive/archived employees; its queries constrain skills, enrollments/courses, and modules to active records and attach source/date evidence. |
| 2 | Evidence source and date are visible in the context preview. | ✓ VERIFIED | Context returns evidence `source`/`as_of`; `modules/learning/js/admin/ai-assistant.js` renders those fields and evidence warnings. Visual clarity remains a human check. |
| 3 | Prompt/context exports exclude sensitive prompt bodies. | ✓ VERIFIED | `AIAnalytics::exportRows()` selects operational fields; `export-jobs.php` passes caller identity and emits a fixed CSV projection. |
| 4 | Object-level authorization blocks cross-admin and cross-learner access. | ✓ VERIFIED | `AIAuthorizationTest.php` passes self-ownership, cross-admin denial, assigned learner/course allowance, and unassigned learner denial. Endpoints load/check caller-scoped objects before operations. |
| 5 | Unknown or inactive skills, courses, employees, modules, and enrollment references are rejected deterministically. | ✓ VERIFIED | Generator/context code resolves selected skills against active IDs, verifies active employee/course-owner paths, and builds course/module evidence from active records. The test filter passes, but the current context test does not exercise the database builder; see Test Quality Audit. |
| 6 | One workflow `trace_id` correlates context, provider, job, authorization, and writer events. | ⚠️ PRESENT_BEHAVIOR_UNVERIFIED | `job.php` loads the owned job, validates the `trace_id` in its persisted context, and passes that value to authorization and `AICourseWriter::apply()`. `AICourseGenerator::advance()` reloads it from `context_json`. However, `AITraceCorrelationTest.php` only asserts provider-result metadata and source substrings; it does not execute or compare persisted lifecycle events. |
| 7 | D-08 endpoint/PDO coverage exercises authenticated mutation boundaries and consumes an isolated PDO fixture. | ↪ DEFERRED (not met in Phase 1) | The real endpoint is reached for unauthenticated GET and POST, but authenticated wrong-role/method/CSRF/object-scope cases are not sent over HTTP. `pdo_fixture.php` has no consumer. Phase 4 explicitly schedules automated authorization, grounding, and writer behavior gates. |
| 8 | A writer failure rolls back the course graph and repeated apply is idempotent. | ✓ VERIFIED | The stateful fake tracks course, skill link, module, lesson, quiz/evaluation collections and job state. Injected lesson failure restores empty graph collections and ready job status; repeat apply returns the same course ID without count growth. The success fixture does not populate quiz/evaluation branches. |
| 9 | Provider context is minimized and carries evidence provenance. | ✓ VERIFIED | `AICourseContext` builds a separate minimized provider shape, adds evidence source/date/freshness/coverage, and carries only stable identifiers and bounded evidence. The minimization/policy suite passes. |
| 10 | Missing, stale, or limited critical evidence blocks consequential actions; optional limited evidence remains usable with caveats. | ✓ VERIFIED | Unit assertions cover stale/missing critical evidence. A fresh policy probe also passed active/inactive, limited-critical block, and limited-optional allow cases. |
| 11 | State-changing AI endpoints enforce session, role, method, object scope, and CSRF controls. | ✓ VERIFIED | `_bootstrap.php` checks session/role; `job.php` invokes POST-only and CSRF guards before actions; scope checks precede job operations. Auth helper tests pass. The actual HTTP smoke is unauthenticated-only; extended boundary requests are deferred under truth 7. |
| 12 | Provider keys, ciphertext, nonce, prompt/context/response bodies, and raw exceptions are absent from normal audit metadata and exports. | ✓ VERIFIED | `AIAudit::sanitizeMetadata()` applies an allowlist; its test rejects sensitive body/name/exception fields while retaining operational values. Export query/projection is operational-only. |
| 13 | Provider success, client/server errors, and timeout results are deterministic through injected transport, without live credentials or provider traffic. | ✓ VERIFIED | `provider_secrets` passes with injected 200/400/429/500/timeout responses and a synthetic key; the test has no live transport path. |
| 14 | Provider retries, including transport timeout, obey the configured retry bound. | ⚠️ PRESENT_BEHAVIOR_UNVERIFIED | An inline injected-transport probe passed timeout→200, 429→200, and repeated-timeout cases at one retry (two attempts each). The committed `OpenRouterClientTest.php` configures `max_retries=0`, so no named repository test exercises the retry transition. |

**Score:** 11/14 must-haves verified (2 present, behavior-unverified; 1 deferred).

### Deferred Items

| # | Item | Addressed In | Evidence |
|---|---|---|---|
| 1 | Authenticated endpoint mutation-boundary cases, an isolated PDO fixture consumer, and an active-course fixture that matches the schema. | Phase 4 | Roadmap Phase 4 success criterion 4 explicitly gates automated authorization, grounding, and writer behavior coverage. Current Phase 1 HTTP smoke only proves unauthenticated GET/POST responses; the PDO fixture is orphaned and fixture course 501 uses `published`, not the schema’s active status. |

### Advisory (New Scope, Unevidenced)

None. This is a re-verification; no new-scope blocker was found without deterministic evidence.

### Required Artifacts

| Artifact | Expected | Status | Details |
|---|---|---|---|
| `tests/run.php` | Phase 1 group/filter runner | ✓ VERIFIED | Group and requested named filters execute and return nonzero on failures. |
| `modules/learning/classes/AICourseContext.php` | Active, authorized, minimized evidence context | ✓ VERIFIED | Active employee/catalog/course/module query guards, source/date metadata, and provider-safe shape are present and wired to endpoints/generation. |
| `modules/learning/classes/AIEvidencePolicy.php` | Critical evidence policy | ✓ VERIFIED | Blocks inactive employee and stale/missing/limited critical evidence; allows optional limited evidence with warning. |
| `modules/learning/classes/AIAuthorization.php` | Role/object-scope decisions | ✓ VERIFIED | Substantive admin ownership and instructor assignment/course checks; helper tests pass and endpoint call sites are present. |
| `modules/learning/classes/AIAudit.php` and `export-jobs.php` | Privacy-safe audit and caller-scoped CSV | ✓ VERIFIED | Allowlist sanitizer and operational export projection are implemented and invoked. |
| `modules/learning/pages/admin/ai-assistant/ajax/job.php` | Persisted trace on apply | ✓ WIRED; behavior pending | Loads the owned job’s stored context trace before job-scoped audit and writer call. Lifecycle equality is not asserted by the named trace test. |
| `tests/integration/AITraceCorrelationTest.php` | Trace equality over chat/job lifecycle | ⚠️ PARTIAL | Calls the client and checks source substrings; no persisted job/apply lifecycle or event equality assertions. |
| `tests/integration/AICourseWriterTest.php` | Stateful rollback/idempotency assertions | ✓ VERIFIED for exercised graph | Snapshots/restores graph arrays and job state; compares repeat-apply graph counts and course ID. Quiz/evaluation collections are empty in the exercised blueprint. |
| `tests/http/ai-scope-smoke.php` and `ai-test-router.php` | Actual protected endpoint HTTP responses | ✓ VERIFIED for unauthenticated requests | Routes to real `job.php`; GET and POST both assert 401 and failure JSON. No authenticated mutation matrix. |
| `tests/integration/pdo_fixture.php` | Dedicated PDO fixture consumed by integration harness | ⚠️ ORPHANED / deferred | Guard exists, but no test calls it; it does not verify the application bootstrap resolves to that same test schema. |
| `tests/fixtures/phase1.php` and `tests/unit/AICourseContextTest.php` | Active/inactive reference fixtures and builder behavior | ⚠️ PARTIAL | Fixture course 501 is marked `published`; the context test checks policy/minimization, not `AICourseContext::build()` or active DB query results. |
| `tests/unit/OpenRouterClientTest.php` | Injected provider outcomes and retry bounds | ⚠️ PARTIAL | Covers status/timeout outcomes with `max_retries=0`; retry implementation passed a separate injected probe, but no durable positive-retry assertion exists. |

### Key Link Verification

| From | To | Via | Status | Details |
|---|---|---|---|---|
| `trainee-context.php` | `AIAuthorization` → `AICourseContext::build()` | Scope check before assembly | ✓ WIRED | Scope check precedes context build. |
| `AICourseContext::build()` | provider-safe context | Minimize and attach evidence provenance | ✓ WIRED | Distinct provider shape contains source/date/freshness/coverage and trace metadata. |
| `job.php` | `AICourseGenerator::createJob()` | Bootstrap trace | ✓ WIRED | Create action passes the bootstrap trace into job/context creation. |
| `AICourseGenerator::advance()` | `OpenRouterClient::chat()` | Persisted context trace | ✓ WIRED | `advance()` decodes `context_json` and carries its trace through provider options/job audit. |
| `job.php` | `AICourseWriter::apply()` | Persisted job trace after owned-job lookup | ✓ WIRED; behavior unverified | Current source passes the trace extracted from the owned job context; no lifecycle test asserts equality. |
| `tests/run.php` | `tests/http/ai-scope-smoke.php` | `csrf_role_smoke` filter | ✓ WIRED | Filter runs local HTTP smoke against actual protected endpoint. |
| `tests/http/ai-scope-smoke.php` | `tests/integration/pdo_fixture.php` | Synthetic DB setup | ✗ NOT WIRED (deferred) | No include or invocation; current endpoint smoke is unauthenticated only. |
| `AICourseWriterTest.php` | `AICourseWriter.php` | Stateful fake PDO | ✓ WIRED | Writer is invoked; rollback snapshots and repeat-apply counts are asserted. |
| `OpenRouterClientTest.php` | `OpenRouterClient.php` | Injected transport | ✓ WIRED | Actual client handles injected statuses and timeout; positive retries are only covered by a one-off probe. |

### Data-Flow Trace (Level 4)

| Artifact | Data Variable | Source | Produces Real Data | Status |
|---|---|---|---|---|
| `AICourseContext::build()` | Employee, skills, enrollments, course/module evidence | Prepared PDO queries with active/status and learner predicates | Yes, database query path | ✓ FLOWING (no DB-backed fixture execution) |
| `trainee-context.php` → provider context | Minimized evidence and `trace_id` | Server-built context plus evidence source/date metadata | Yes, context builder | ✓ FLOWING |
| `course-chat.php` | Course prompt context | Server-side active course lookup | Yes, active DB row | ✓ FLOWING |
| `AIAnalytics::exportRows()` | CSV rows | Bounded job query with caller ownership predicate | Yes, scoped DB rows | ✓ FLOWING |
| `AIAudit::log()` | Audit metadata | Allowlist sanitizer then persisted audit insert | Yes, sanitized operational metadata | ✓ FLOWING |
| `AICourseGenerator` → provider | Provider options | Persisted job context trace | Yes | ✓ FLOWING |
| `job.php` → writer audit | `trace_id` | Owned job’s persisted context, with validated-format fallback | Yes, correct source in current code | ⚠️ Lifecycle equality unverified |
| `AICourseWriter::apply()` | Course graph | Ready job blueprint → transactional inserts | Yes in production path; stateful fake covers exercised graph | ✓ FLOWING (quiz/evaluation branches not populated by fixture) |
| `tests/http/ai-scope-smoke.php` | Endpoint status/JSON | Local HTTP request to real `job.php` via router | Yes, 401 responses for GET and POST | ✓ FLOWING |
| HTTP/PDO integration boundary | Authenticated synthetic job/database state | `pdo_fixture.php` | No test consumer found | ✗ DISCONNECTED (deferred) |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|---|---|---|---|
| Complete Phase 1 group | `C:\xampp\php\php.exe tests/run.php --group=phase1` | Exit 0; seven unique test scripts passed. | ✓ PASS |
| Persisted trace filter | `C:\xampp\php\php.exe tests/run.php --filter=trace_correlation` | Exit 0; test checks provider trace result and source substrings, not persisted lifecycle equality. | ⚠️ PASS; assertion scope limited |
| HTTP filter | `C:\xampp\php\php.exe tests/run.php --filter=csrf_role_smoke` | Exit 0; real `job.php` returned 401/failure JSON for both unauthenticated GET and POST. | ✓ PASS (unauthenticated cases only) |
| Provider outcome filter | `C:\xampp\php\php.exe tests/run.php --filter=provider_secrets` | Exit 0; injected 200/400/429/500/timeout results, no external traffic. Test configures zero retries. | ✓ PASS |
| Writer filter | `C:\xampp\php\php.exe tests/run.php --filter=course_writer_rollback_idempotency` | Exit 0; rollback restores tracked graph/job state; repeat apply preserves ID/counts. | ✓ PASS |
| Evidence policy edge cases | Inline PHP call to `AIEvidencePolicy::evaluate()` | Active/current complete allowed; inactive, stale critical, missing critical, and limited critical blocked; limited optional allowed. | ✓ PASS |
| Provider retry on timeout and 429 | Inline PHP using injected transport only | Timeout→200 and 429→200 each used 2 attempts/1 retry; repeated timeout stopped after 2 attempts/1 retry. The checked-in test still lacks positive-retry assertions. | ✓ PASS (one-off probe); ⚠️ regression test absent |
| PHP runtime | `C:\xampp\php\php.exe -v` | PHP 8.2.12 CLI. Plain `php` is not on PATH. | ✓ PASS |

### Probe Execution

No phase-declared probe or conventional `scripts/*/tests/probe-*.sh` probe was found; not applicable.

### Requirements Coverage

| Requirement | Source Plan | Description | Status | Evidence |
|---|---|---|---|---|
| GROUND-01 | 01-02 | Recommendations/context use active courses, skills, employee evidence, and stored Learning records. | ✓ SATISFIED | Context query predicates and authorization-before-build wiring. |
| GROUND-02 | 01-02 | Learner-facing context identifies source evidence and evidence date. | ✓ SATISFIED | Evidence entries carry source/as_of and admin UI renders them; visual check remains human. |
| GROUND-03 | 01-02 | Reject unknown/inactive course, skill, employee, module, and enrollment references. | ✓ SATISFIED (implementation) | Active reference checks are present; current unit test does not execute the builder/database boundary. |
| GROUND-04 | 01-02, 01-04 | Stale or limited critical evidence blocks consequential actions; trace baseline is executable. | ✓ SATISFIED with trace lifecycle evidence pending | Policy tests and direct edge probe pass; lifecycle equality is behavior-unverified. |
| SAFE-01 | 01-03 | Restrict AI access by authenticated role and object ownership/scope. | ✓ SATISFIED | Authorization helper matrix and endpoint scope wiring; authenticated HTTP matrix deferred. |
| SAFE-02 | 01-03 | Minimize prompt/context bodies and exclude them from exports and normal logs. | ✓ SATISFIED | Provider minimization, audit allowlist, and fixed export projection. |
| SAFE-03 | 01-01, 01-03 | Never return/log provider keys or API key material in plaintext. | ✓ SATISFIED | Injected synthetic key, no external provider path, and allowlisted metadata. |
| SAFE-04 | 01-03 | Require CSRF validation and server-side role checks for state-changing endpoints. | ✓ SATISFIED (implementation) | Guards are wired before mutations; helper checks pass; HTTP test proves unauthenticated rejection, while authenticated endpoint cases are deferred. |

No Phase 1-mapped requirement is orphaned from the plans. The phase does not claim Phase 2–4 requirements.

### Test Quality Audit

| Test File | Linked Req / Truth | Active | Skipped | Circular | Assertion Level | Verdict |
|---|---|---:|---:|---:|---|---|
| `tests/unit/AIAuthorizationTest.php` | SAFE-01 | Yes | 0 | No | Value/behavior | Covers ownership and assignment decisions; endpoint matrix remains deferred. |
| `tests/unit/AICourseContextTest.php` | GROUND-01/03/04 | Yes | 0 | No | Policy/value | Exercises evidence policy and minimization, not `build()` or active-course/reference SQL. Filter name overstates its coverage. |
| `tests/http/ai-scope-smoke.php` | SAFE-04 / D-08 | Yes | 0 | No | HTTP status/JSON | Real endpoint GET/POST unauthenticated assertions pass; authenticated role/method/CSRF/scope response cases are absent. |
| `tests/integration/AICourseWriterTest.php` | Writer rollback/idempotency | Yes | 0 | No | Multi-step behavior | Stateful fake proves tracked graph rollback and idempotent reapply; sample does not populate quiz/evaluation rows. |
| `tests/integration/AITraceCorrelationTest.php` | Trace lifecycle | Yes | 0 | No | Provider value + source presence | Insufficient for persisted-context/apply event equality; this transition remains behavior-unverified. |
| `tests/unit/OpenRouterClientTest.php` | Provider failures/retries | Yes | 0 | No | Status/value | Covers success/errors/timeout with max_retries=0; does not assert positive retry counts or terminal timeout bound. |
| `tests/unit/AIAuditTest.php` | SAFE-02/03 | Yes | 0 | No | Value | Checks sensitive body/name/exception fields and operational allowlist; input does not actually include API key/ciphertext/nonce fields despite a local list of their names. |

**Disabled requirement tests:** 0. **Circular test patterns:** 0.  
**Insufficient assertions:** context builder/reference query behavior, persisted trace lifecycle, authenticated endpoint matrix/PDO fixture, and committed positive-retry behavior. No disabled tests or circular expected-value generation were found.

### Decision Coverage

The configured decision-coverage gate reports **8/8 trackable CONTEXT.md decisions honored**, with no unhonored decisions. The gate is non-blocking.

### Anti-Patterns Found

| File | Line | Pattern | Severity | Impact |
|---|---:|---|---|---|
| `tests/fixtures/phase1.php` | 18 | Nominally active course uses status `published`; database schema uses `draft/active/archived`. | ⚠️ Warning / deferred | Fixture cannot prove active-course filtering and is not consumed by a DB-backed context test. |
| `tests/integration/AITraceCorrelationTest.php` | 38-62 | Provider result plus source-substring checks stand in for lifecycle equality assertions. | ⚠️ Warning / behavior-unverified | Cannot catch a mismatch between persisted job trace and apply writer audit. |
| `tests/http/ai-scope-smoke.php` | 31-96 | Real endpoint requests are unauthenticated GET/POST; scope/CSRF checks otherwise call helpers. | ⚠️ Warning / deferred | Does not prove authenticated mutation-boundary HTTP responses. |
| `tests/unit/OpenRouterClientTest.php` | 31-65 | All requests use `max_retries=0`. | ⚠️ Warning / behavior-unverified | Positive retry and timeout retry bounds lack durable test assertions. |
| `modules/learning/classes/AIEvidencePolicy.php` | 28 | A limited-only critical evidence denial says evidence is “stale or missing.” | ⚠️ Warning | Decision correctly blocks, but the reason text is inaccurate for fresh, limited evidence. |

No unreferenced `TBD`, `FIXME`, or `XXX` debt markers were found in the covered implementation/test files. Empty-array/null return paths inspected are guards or empty query results, not visible stubs.

### Human Verification Required

1. **Check evidence preview readability**

   **Test:** Open the trainee-context preview in the AI Assistant.  
   **Expected:** Evidence source/date, freshness, and stale/limited warnings are readable and unambiguous.  
   **Why human:** Visual clarity cannot be proven from source alone.

2. **Verify persisted apply trace**

   **Test:** Create, advance, and apply one job, then inspect persisted context and operational event traces.  
   **Expected:** Provider, job/authorization, and writer events all use the original persisted workflow trace.  
   **Why human:** The existing integration test does not execute this lifecycle or compare event IDs.

3. **Make retry behavior durable**

   **Test:** Add/run a named injected-transport test for timeout→success, 429→success, and repeated timeout.  
   **Expected:** Configured retry cap is honored, with exactly two attempts for one allowed retry and no live provider call.  
   **Why human:** Current checked-in provider test sets retries to zero; only a one-off verification probe covers the retry path.

### Gaps Summary

No immediate blocker remains after filtering the explicit test-coverage deferral to Phase 4. The Phase 1 group and the four requested filters pass, active-record and evidence-policy logic is present, the writer fake now verifies rollback/idempotency for its exercised graph, unauthenticated endpoint GET/POST return 401 JSON, and injected provider retries including timeout behaved within bounds in a one-off probe.

The phase is **not ready for an unconditional pass**: the persisted apply-trace lifecycle and positive provider retry behavior lack durable named behavioral tests, so human verification is required. The authenticated endpoint/PDO matrix and its invalid/unconsumed fixture are deferred to Phase 4 per the roadmap test-gate criterion.

---

_Verified: 2026-11-25T22:24:50Z_  
_Verifier: the agent (gsd-verifier)_
