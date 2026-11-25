---
phase: 01-ai-foundations-and-grounded-context
verified: 2026-11-25T19:56:36Z
status: gaps_found
score: 9/12 must-haves verified
covered_files:
  - .planning/phases/01-ai-foundations-and-grounded-context/01-01-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-01-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-02-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-02-SUMMARY.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-03-PLAN.md
  - .planning/phases/01-ai-foundations-and-grounded-context/01-03-SUMMARY.md
  - modules/learning/classes/AIAnalytics.php
  - modules/learning/classes/AIAudit.php
  - modules/learning/classes/AIAuthorization.php
  - modules/learning/classes/AICourseContext.php
  - modules/learning/classes/AICourseGenerator.php
  - modules/learning/classes/AICourseJobStore.php
  - modules/learning/classes/AICourseWriter.php
  - modules/learning/classes/AIEvidencePolicy.php
  - modules/learning/classes/OpenRouterClient.php
  - modules/learning/js/admin/ai-assistant.js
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
  - tests/integration/AICourseWriterTest.php
  - tests/integration/pdo_fixture.php
  - tests/run.php
  - tests/unit/AIAuditTest.php
  - tests/unit/AIAuthorizationTest.php
  - tests/unit/AICourseContextTest.php
  - tests/unit/OpenRouterClientTest.php
covered_digest: "v4:sha256:844cf01c524c1d9ed5a1e9cce6c1de1ec3d1b19d22e91a93b9b22cf4db4f5f1e"
behavior_unverified: 1
overrides_applied: 0
re_verification:
  previous_status: gaps_found
  previous_score: 9/11
  gaps_closed: []
  gaps_remaining:
    - "One trace_id is not propagated through context, authorization, provider, chat, job, and writer events."
    - "D-08 HTTP/PDO boundary coverage does not exercise endpoint responses or prove full writer rollback state."
  regressions: []
decision_coverage:
  honored: 6
  total: 8
  not_honored:
    - id: D-03
      text: "Instructor AI access is limited to assigned trainees and instructor-owned courses."
    - id: D-07
      text: "Keep normal exports and logs free of prompt/context bodies; retain operational audit metadata instead."
gaps:
  - truth: "One workflow trace_id correlates context, authorization, provider, job, chat, and writer events."
    status: failed
    reason: "Bootstrap creates a request ID, AICourseContext independently creates and persists a different ID, and later advance/apply requests use fresh IDs. OpenRouterClient has no trace argument, and no test asserts correlation."
    artifacts:
      - path: "modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php"
        issue: "Creates a new trace for each request and passes it only to that request's audit/event calls."
      - path: "modules/learning/classes/AICourseContext.php"
        issue: "Creates a separate random trace_id in provider_context; the generator persists this context."
      - path: "modules/learning/classes/AICourseGenerator.php"
        issue: "The create request trace is used for initial audit, but advance reloads the distinct context trace."
      - path: "modules/learning/classes/OpenRouterClient.php"
        issue: "chat() accepts no trace ID, so provider activity cannot carry the workflow ID."
      - path: "modules/learning/classes/AICourseWriter.php"
        issue: "Writer audit accepts the current apply-request trace, not the job's persisted context trace."
    missing:
      - "Create one server-owned workflow trace and pass/persist it consistently through context, generator/job steps, provider, chat, and apply/writer audit events."
      - "Add a test asserting that all emitted event metadata for one workflow has the same trace_id."
  - truth: "The D-08 test setup behaviorally exercises endpoint HTTP authorization/CSRF boundaries and a wired PDO integration seam."
    status: failed
    reason: "The Phase 1 group passes, but ai-scope-smoke.php only tests CSRF::validate() and AIAuthorization::scopeDecision() directly; it sends no endpoint request. phase1PdoFixture() is defined but unused, so the suite has no real-PDO integration consumer."
    artifacts:
      - path: "tests/http/ai-scope-smoke.php"
        issue: "No protected endpoint is invoked and no HTTP status/body is asserted."
      - path: "tests/integration/pdo_fixture.php"
        issue: "phase1PdoFixture() has no consumer in the test suite."
    missing:
      - "Add deterministic endpoint-level request coverage for session, role, method, CSRF, and object-scope responses."
      - "Wire the PDO fixture to an isolated integration assertion or explicitly replace the plan's real-PDO coverage contract."
behavior_unverified_items:
  - truth: "A mid-write failure leaves no partial course graph persisted."
    test: "Inject a lesson-insert failure after course/skill/module writes, then inspect transaction state for course, module, lesson, and job rows."
    expected: "The transaction leaves no partial graph persisted and the job remains unapplied; repeat apply returns the existing course ID without duplicates."
    why_human: "The fake PDO throws after earlier insert calls and confirms rollBack() was invoked, but rollBack() only increments a counter and the fake stores no graph state. The test therefore does not prove the rollback result."
---

# Phase 1: AI Foundations and Grounded Context Verification

**Phase Goal:** Establish authorization-safe, grounded context and evaluation scaffolding for all L&D AI features.  
**Verified:** 2026-11-25T19:56:36Z  
**Commit checked:** `ebdaf9556f0ac8daa6553d80968f392acd1b4e4e` (`HEAD`)  
**Status:** gaps_found  
**Re-verification:** Yes — after previous `gaps_found` report

## Verification Context

- `.planning/STATE.md` identifies Phase 1 as the current focus, so this verification is in scope. Its progress fields still say “Ready to discuss” and zero plans completed, while the repository contains three plans and summaries and the target commit. `.planning/state.json` has no phase entries. These planning-state inconsistencies were not changed.
- No `copilot-instructions.md`, `.github/skills/`, or `.agents/skills/` was present; the configured `gsd-verifier` skill query returned no project skills.
- The phase report was already untracked. The broader worktree had 660 status entries at inspection, including unrelated tracked deletions and modified planning-state files. Phase implementation paths were clean and were not modified by this verification.
- `gsd-tools` artifact/key-link queries returned zero structured entries because the plans express artifact and link declarations as strings. Each declaration was inspected manually; the structured query's empty result is not treated as a pass.

## Goal Achievement

### Observable Truths

| # | Truth | Status | Evidence |
|---|---|---|---|
| 1 | AI contexts contain only authorized, dated, active records. | ✓ VERIFIED | `trainee-context.php` performs learner scope authorization before `AICourseContext::build()`. The builder rejects inactive employees and filters enrollment courses, skills, and modules to active records (`AICourseContext.php`, including `loadEmployee`, `loadEnrollments`, and active-catalog queries). |
| 2 | Evidence source and date are visible in the context preview. | ✓ VERIFIED | Context returns evidence `source`, `as_of`, and `freshness`; `ai-assistant.js` renders all three in the evidence detail. Visual readability remains a human check below. |
| 3 | Prompt/context exports exclude sensitive prompt bodies. | ✓ VERIFIED | `AIAnalytics::exportRows()` selects operational columns only; `export-jobs.php` emits only those columns. `AIAudit::sanitizeMetadata()` recursively applies its operational allowlist. |
| 4 | Object-level authorization blocks cross-admin and cross-learner access. | ✓ VERIFIED | `AIAuthorization` and the job-store caller filters enforce ownership/assignment/course scope; endpoint source checks precede protected operations. Endpoint behavior coverage is separately a gap in truth 7. |
| 5 | Unknown or inactive skills, courses, employees, modules, and enrollments cannot enter the workflow. | ✓ VERIFIED | Employee selection requires active/non-archived status; context resolves requested skills against active IDs and rejects invalid selections; enrollment/course/module evidence is read through scoped active-record queries. |
| 6 | One workflow `trace_id` correlates context, authorization, provider, job, chat, and writer events. | ✗ FAILED | `AICourseContext::build()` generates a trace independently. `job.php` passes the bootstrap request trace to `createJob()`, while the persisted context retains its own trace and `advance()` reloads it. Later apply requests pass a fresh bootstrap trace. `OpenRouterClient::chat()` has no trace parameter, and no test contains a trace assertion. |
| 7 | D-08 test coverage behaviorally exercises endpoint HTTP boundaries and a wired PDO integration seam. | ✗ FAILED | The runner exits 0, but `ai-scope-smoke.php` invokes only `CSRF::validate()` and `AIAuthorization::scopeDecision()`; it does not call an endpoint or assert HTTP responses. `phase1PdoFixture()` is never called. |
| 8 | A writer failure rolls back the full course graph and repeated apply is idempotent. | ⚠️ PRESENT_BEHAVIOR_UNVERIFIED | The writer test injects a lesson-insert exception after prior insert calls, checks failure plus `rollbackCount`, and verifies a repeated apply returns course ID 501. However, the fake `rollBack()` only increments a counter and the fake stores no inserted graph; no assertion proves rows were removed. |
| 9 | Provider context is minimized and carries evidence provenance. | ✓ VERIFIED | `AICourseContext::minimizeContext()` creates a stable-ID-centered shape; evidence metadata includes source/date/freshness/coverage/critical disposition. The PII-minimization test passes. |
| 10 | Missing, stale, or limited critical evidence blocks consequential actions. | ✓ VERIFIED | A fresh isolated PHP probe with `freshness=current`, `coverage=limited`, and `critical=true` returned `allowed:false`. The policy also blocks stale/missing critical entries; the phase test group passes. The returned explanation says “stale or missing” for the limited-only case, which is inaccurate but does not bypass the block. |
| 11 | State-changing AI endpoints enforce session, role, method, object scope, and CSRF controls. | ✓ VERIFIED | Bootstrap enforces session/role; mutation handlers invoke POST-only and CSRF guards and perform object-scope decisions. This is source-level verification; the endpoint HTTP behavior gap is reported in truth 7. |
| 12 | Provider keys, ciphertext, nonce, prompt/context/response bodies, and names are absent from normal logs and exports. | ✓ VERIFIED | Audit metadata uses an allowlist; export query and CSV projection contain only operational fields and are filtered by `created_by`. |

**Score:** 9/12 truths verified (1 present, behavior-unverified; 2 failed).

### Required Artifacts

| Artifact | Expected | Status | Details |
|---|---|---|---|
| `tests/run.php` | Phase 1 group/filter runner | ✓ VERIFIED | Dispatches the phase group to six unique PHP test scripts; full group exits 0. |
| `tests/fixtures/phase1.php` | Synthetic learning/evidence fixtures | ✓ VERIFIED | Present and consumed by the unit test seam. |
| `modules/learning/classes/AICourseContext.php` | Active, minimized evidence context | ✓ VERIFIED | Active employee/catalog/course predicates and invalid selected-skill rejection are implemented. |
| `modules/learning/classes/AIEvidencePolicy.php` | Critical evidence policy | ✓ VERIFIED | Current-but-limited critical probe returned `allowed:false`; stale/missing critical conditions are also present. |
| `modules/learning/classes/AIAuthorization.php` | Central role/object scope decisions | ✓ VERIFIED | Admin ownership and instructor assignment/course decisions are implemented. |
| `modules/learning/classes/AIAudit.php` | Privacy-safe metadata sanitizer | ✓ VERIFIED | Allowlist includes operational trace IDs and excludes forbidden body/secret fields. |
| `AIAnalytics.php` / `export-jobs.php` | Scoped operational CSV export | ✓ VERIFIED | SQL selects operational fields and appends `j.created_by = :created_by`; endpoint supplies session employee ID. |
| `AICourseWriter.php` | Transactional draft writer and idempotency | ✓ PRESENT; rollback result unverified | Uses a transaction, row lock, applied-status check, and rollback in the exception path. |
| `tests/integration/AICourseWriterTest.php` | Writer rollback/idempotency test | ⚠️ PARTIAL | Idempotency is asserted; injected failure confirms rollback invocation, not absence of partial persisted rows. |
| `tests/http/ai-scope-smoke.php` | HTTP session/role/CSRF/scope behavior | ✗ INSUFFICIENT | Tests helper methods only; no endpoint invocation/status assertion. |
| `tests/integration/pdo_fixture.php` | Disposable PDO integration seam | ⚠️ ORPHANED | Helper exists but no test calls it. |

### Key Link Verification

| From | To | Via | Status | Details |
|---|---|---|---|---|
| `trainee-context.php` | `AIAuthorization` → `AICourseContext::build()` | Scope check before assembly | ✓ WIRED | The endpoint authorizes the learner before building context. |
| `AICourseContext::build()` | provider-safe context | Minimize + evidence metadata | ✓ WIRED | Returns display context and distinct minimized provider context. Its trace ID is generated independently of bootstrap. |
| `job.php` | `AICourseGenerator::createJob()` | `$ctx['trace_id']` argument | ⚠️ PARTIAL | Request trace reaches generator, but differs from the trace embedded in the persisted context. |
| `AICourseGenerator` | `OpenRouterClient::chat()` | Provider call from staged generation | ⚠️ PARTIAL | Provider call is wired; client accepts no trace ID. |
| `course-chat.php` | active course query → OpenRouter → audit | Server-owned course ID and request audit trace | ⚠️ PARTIAL | Course lookup and audit are wired; provider call itself carries no workflow trace. |
| `job.php` | `AICourseWriter::apply()` | Fresh request trace argument | ⚠️ NOT CORRELATED | Writer audit gets the current apply request's bootstrap trace, not a persisted job/context trace. |
| `export-jobs.php` | `AIAnalytics::exportRows()` | Session owner argument | ✓ WIRED | Owner filter is passed and selected data flows to CSV projection. |
| `tests/run.php` | unit/HTTP/writer scripts | Group dispatch | ✓ WIRED | All six unique scripts execute under `--group=phase1`. |

### Data-Flow Trace (Level 4)

| Artifact | Data variable | Source | Produces real data | Status |
|---|---|---|---|---|
| `AICourseContext::build()` | learner, enrollments, skills, course evidence | Prepared PDO queries against Learning tables | Yes by query path; active predicates are explicit | ✓ FLOWING (source-level) |
| `course-chat.php` | course prompt context | `ld_course` lookup by server-provided ID with active status | Yes | ✓ FLOWING |
| `AIAnalytics::exportRows()` | CSV rows | Bounded job-table query with caller ownership predicate | Yes | ✓ FLOWING |
| `AIAudit::log()` | audit metadata | Allowlist sanitizer then PDO insert | Yes | ✓ FLOWING |
| `AICourseWriter::apply()` | draft course graph | Job blueprint → transactional PDO inserts | Yes in production path; test fake does not model graph state | ⚠️ ROLLBACK RESULT UNVERIFIED |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|---|---|---|---|
| Full Phase 1 test group | `php tests/run.php --group=phase1` | Exit 0; six unique scripts passed (grounding, authorization, audit, provider, HTTP helper seam, writer seam). | ✓ PASS |
| PHP syntax for implementation/test domains | `php -l` across `modules/learning/classes`, AI AJAX, and `tests` | 90 files checked; 0 syntax failures. | ✓ PASS |
| Current but limited critical evidence blocks | Inline PHP probe of `AIEvidencePolicy` | `allowed:false`; blocking list contains the critical evidence entry. | ✓ PASS |
| Active course and catalog filtering | Source inspection of `AICourseContext` / `course-chat.php` | Active employee/course/skill/module predicates present. No DB-backed context-builder test is wired. | ✓ PASS (source-level) |
| Scoped export projection | `AIAnalytics::exportRows()` and endpoint inspection | Session owner passed to `created_by` filter; only operational fields flow to CSV. | ✓ PASS (source-level) |
| Repeated writer apply | Included in Phase 1 group | Second apply returns existing course ID `501`. | ✓ PASS |
| Writer rollback after injected failure | Included in Phase 1 group | Lesson failure returns unsuccessful result and invokes `rollBack()`; fake records no rows, so no partial-graph assertion exists. | ⚠️ PRESENT_BEHAVIOR_UNVERIFIED |
| End-to-end trace correlation | Source inspection + search for trace assertions | Distinct IDs are created/reloaded across stages; `rg` found no trace assertion in `tests`. | ✗ FAIL |
| Endpoint HTTP boundary behavior | `tests/http/ai-scope-smoke.php` inspection | No HTTP request; only helper assertions. | ✗ FAIL |

### Probe Execution

No phase-declared probe or conventional `scripts/*/tests/probe-*.sh` file was found; not applicable.

### Requirements Coverage

| Requirement | Source Plan | Description | Status | Evidence |
|---|---|---|---|---|
| GROUND-01 | 01-02 | Active Learning records only | ✓ SATISFIED (source-level) | Active employee/course/skill/module predicates in context SQL. |
| GROUND-02 | 01-02 | Evidence source/date visible | ✓ SATISFIED | Source/date/freshness are returned and rendered; visual legibility needs human review. |
| GROUND-03 | 01-02 | Unknown/inactive references rejected | ✓ SATISFIED (source-level) | Active employee and skill resolution, invalid skill rejection, and active context queries. |
| GROUND-04 | 01-02 | Stale/limited critical evidence blocked | ✓ SATISFIED | Fresh limited-critical probe blocks; stale/missing critical entries block in policy. |
| SAFE-01 | 01-03 | Role/object-scoped AI access | ✓ SATISFIED (source-level) | Ownership/assignment checks and owner-filtered reads; endpoint HTTP behavior is not covered. |
| SAFE-02 | 01-03 | Minimized context; no prompt bodies in exports/logs | ✓ SATISFIED | Provider minimization, audit allowlist, and operational export projection. |
| SAFE-03 | 01-03 | No plaintext provider keys in output/logs | ✓ SATISFIED (source-level) | Secret material is not in audit allowlist or export selection. |
| SAFE-04 | 01-03 | Mutations require CSRF and server-side role/method checks | ✓ SATISFIED (source-level) | Guards are wired; HTTP responses are not behaviorally tested. |

### Test Quality Audit

| Test File | Linked requirement | Active | Skipped | Circular | Assertion level | Verdict |
|---|---|---:|---:|---:|---|---|
| `tests/unit/AICourseContextTest.php` | GROUND-01..04 | Yes | 0 | No | Value assertions for evidence policy/minimization; does not execute DB-backed `build()` selection | PARTIAL |
| `tests/unit/AIAuthorizationTest.php` | SAFE-01 | Yes | 0 | No | Scope-decision values; no endpoint/DB-backed assignment request | PARTIAL |
| `tests/unit/AIAuditTest.php` | SAFE-02/03 | Yes | 0 | No | Sanitizer allowlist values | PASS for sanitizer seam |
| `tests/unit/OpenRouterClientTest.php` | SAFE-03/provider failures | Yes | 0 | No | Injected status and transport-error result assertions | PASS |
| `tests/integration/AICourseWriterTest.php` | Writer integrity | Yes | 0 | No | Idempotency value assertion; rollback call only, no state assertion | INSUFFICIENT for full rollback |
| `tests/http/ai-scope-smoke.php` | SAFE-01/04 | Yes | 0 | No | Direct helper values, not endpoint HTTP behavior | INSUFFICIENT |
| `tests/integration/pdo_fixture.php` | D-08 | Helper | — | No | No assertions; helper unused | ORPHANED |

**Disabled requirement tests:** 0  
**Circular test patterns:** 0  
**Insufficient assertions:** HTTP endpoint behavior, DB-backed active-row selection, and full writer rollback state remain unproven.

### Decision Coverage (warning)

2 decision(s) not found in shipped artifacts:

- **D-03** (Authorization Scope): Instructor AI access is limited to assigned trainees and instructor-owned courses.
- **D-07** (Prompt and Context Privacy): Keep normal exports and logs free of prompt/context bodies; retain operational audit metadata instead.

This is a soft warning - verification status is unchanged.

### Advisory (New Scope, Unevidenced)

None.

### Anti-Patterns Found

| File | Line | Pattern | Severity | Impact |
|---|---:|---|---|---|
| `modules/learning/classes/AIEvidencePolicy.php` | 28 | Current-but-limited critical evidence is described as “stale or missing.” | ⚠️ Warning | The policy blocks correctly, but the reason shown to the caller is inaccurate for limited-only evidence. |
| — | — | No unreferenced `TBD`, `FIXME`, or `XXX` debt markers found in the covered implementation/test files. | — | — |

### Human Verification Required

#### 1. Writer rollback state

**Test:** After closing the automated gaps, inject a failure at lesson insertion using a rollback-aware fake or disposable PDO integration fixture and inspect the resulting graph/job state.  
**Expected:** No course/module/lesson partial graph remains, the job is not marked applied, and a repeated apply returns the existing course ID without duplicates.  
**Why human:** Current fake checks only that `rollBack()` was called; it does not model or inspect persisted rows.

#### 2. Evidence preview legibility

**Test:** Open the trainee-context preview in the AI Assistant.  
**Expected:** Evidence source, `as_of` date, freshness, and limited/stale warnings are readable and unambiguous.  
**Why human:** DOM wiring is verified, but visual layout and readability require a browser.

### Gaps Summary

Two blocking gaps remain:

1. **Trace continuity is incomplete.** Bootstrap, context, generator/job, chat, and writer can emit different trace IDs. The latest commit adds a request trace parameter to job creation and audit logging, but does not replace the independently generated/persisted context ID, propagate a trace into `OpenRouterClient`, or preserve one ID through later apply requests. There is no test asserting the end-to-end ID.
2. **D-08 integration evidence is incomplete.** The HTTP “smoke” test calls helper methods and never invokes an endpoint; the optional PDO fixture is unused. The writer test now injects a lesson failure after earlier insert calls and confirms `rollBack()` was invoked, and it verifies repeat-apply idempotency. It does not assert that the transaction leaves no partial course graph.

These are carried-forward gaps and have no clear, specific later-phase success criterion that closes them. Phase 4's broad test-coverage goal does not defer the current Phase 1 endpoint/rollback and trace requirements.

No probes or blocking debt markers were found. No override is applicable.

### Recommended Closure

- Unify trace creation at the workflow boundary, store that ID in the job context, and pass it through provider, chat, and writer audit events; add one equality assertion over the event chain.
- Replace helper-only HTTP smoke with endpoint-level tests and wire an isolated PDO fixture, or explicitly revise the Phase 1 coverage contract.
- Make the writer fake transaction-aware (or use isolated PDO integration) and assert persisted graph/job state after an injected mid-write exception.

---

_Verified: 2026-11-25T19:56:36Z_  
_Verifier: the agent (gsd-verifier)_
