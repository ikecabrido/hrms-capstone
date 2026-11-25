---
phase: "01"
slug: "ai-foundations-and-grounded-context"
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-11-26"
---

# Phase 01 - Validation Strategy

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Standalone PHP assertion runner |
| **Config file** | None - Wave 0 installs `tests/run.php` |
| **Quick run command** | `php tests/run.php --group=phase1` |
| **Full suite command** | `php tests/run.php` |
| **Estimated runtime** | ~30 seconds |

## Sampling Rate

- **After every task commit:** Run the phase quick command.
- **After every plan wave:** Run the full suite and changed-PHP syntax checks.
- **Before `/gsd-verify-work`:** Full suite must be green.
- **Max feedback latency:** 30 seconds for unit checks; integration smoke may require a running XAMPP/MariaDB environment.

## Per-Task Verification Map

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|-----------------|-----------|-------------------|-------------|--------|
| 01-01-01 | 01 | 0 | GROUND-01..04 | T-01-01, T-01-02, T-01-SC1 | Runner and synthetic fixtures cover balanced evidence, authorization, privacy, and provider states | unit + PDO integration | `php tests/run.php --group=phase1` | ❌ W0 | ⬜ pending |
| 01-01-02 | 01 | 0 | GROUND-01..04, SAFE-01..04 | T-01-01, T-01-02 | Unit seams cover grounding, authorization, audit privacy, and provider fixture failures | unit | `php tests/run.php --filter=grounding_active_records` | ❌ W0 | ⬜ pending |
| 01-01-03 | 01 | 0 | GROUND-03, SAFE-01, SAFE-04 | T-01-01, T-01-02 | PDO/HTTP seams prove reference, CSRF, role, rollback, and repeat-apply boundaries | PDO + HTTP | `php tests/run.php --filter=course_writer_rollback_idempotency` | ❌ W0 | ⬜ pending |
| 01-02-01 | 02 | 1 | GROUND-01, GROUND-02, GROUND-04 | T-01-03, T-01-04, T-01-05 | Authorized active context, source/date provenance, PII minimization, and evidence freshness are enforced | unit + integration | `php tests/run.php --filter=evidence_freshness` | ❌ W0 | ⬜ pending |
| 01-02-02 | 02 | 1 | GROUND-03 | T-01-03 | Unknown/inactive references are rejected before job/provider use | unit + PDO integration | `php tests/run.php --filter=reference_validation` | ❌ W0 | ⬜ pending |
| 01-02-03 | 02 | 1 | GROUND-02, GROUND-04, SAFE-02 | T-01-04, T-01-05 | Minimized snapshots retain dated evidence and action-specific warnings/blocks | unit + integration | `php tests/run.php --filter=privacy_redaction` | ❌ W0 | ⬜ pending |
| 01-03-01 | 03 | 2 | SAFE-01, SAFE-04 | T-01-06, T-01-07 | Central scope and CSRF/method/role denials are enforced | HTTP smoke + PDO integration | `php tests/run.php --filter=authorization_scope` | ❌ W0 | ⬜ pending |
| 01-03-02 | 03 | 2 | SAFE-01, SAFE-04 | T-01-06, T-01-09 | Search/context/jobs/chat object access uses caller and server-owned scope | HTTP smoke + PDO integration | `php tests/run.php --filter=authorization_scope` | ❌ W0 | ⬜ pending |
| 01-03-03 | 03 | 2 | SAFE-02, SAFE-03 | T-01-08 | Prompt/context/key secrets never enter audit or export | unit + filesystem/export check | `php tests/run.php --filter=privacy_redaction` | ❌ W0 | ⬜ pending |

## Wave 0 Requirements

- [ ] `tests/run.php` - standalone assertion runner and filter dispatch
- [ ] `tests/fixtures/phase1.php` - synthetic employees, skills, courses, assignments, jobs, and states
- [ ] `tests/integration/pdo_fixture.php` - disposable PDO/MariaDB fixtures and reset helpers
- [ ] `tests/unit/AICourseContextTest.php` - active evidence, freshness, and PII minimization
- [ ] `tests/unit/AIAuthorizationTest.php` - admin/instructor/assignment scope matrix
- [ ] `tests/unit/AIAuditTest.php` - forbidden prompt/key/context fields
- [ ] `tests/unit/OpenRouterClientTest.php` - 200/400/429/5xx/timeout provider fixtures
- [ ] `tests/integration/AICourseWriterTest.php` - rollback and repeat-apply idempotency
- [ ] `tests/http/ai-scope-smoke.php` - same-origin role/CSRF/object boundary smoke

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Live provider key/model connectivity | REL-01/SAFE-03 | Requires a real approved provider key and external network | Save/test a cataloged model from the AI Assistant using synthetic context; verify key is masked and provider audit metadata contains fingerprint only |
| Instructor assignment mapping | SAFE-01 | Canonical assignment schema may vary by deployed data | Exercise an assigned trainee and unassigned trainee through the real UI; confirm 200/403 behavior |
| Evidence freshness threshold | GROUND-04 | Snapshot-specific policy needs domain review | Exercise live, recent snapshot, stale snapshot, and missing evidence rows; confirm expected block/warning outcomes |

## Validation Sign-Off

- [ ] All tasks have automated verification or Wave 0 dependencies
- [ ] Sampling continuity has no 3 consecutive tasks without automated verification
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency remains within the table
- [ ] `nyquist_compliant: true` set only after validation is implemented and passing
