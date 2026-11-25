# Phase 1: AI Foundations and Grounded Context - Context

**Gathered:** 2026-11-26
**Status:** Ready for planning

<domain>
## Phase Boundary

Phase 1 establishes authorization-safe, dated, evidence-grounded AI context and evaluation scaffolding for the Mixed L&D assistant. It also adds the reference validation and testing foundation required before skills-gap or course recommendation behavior is built.

</domain>

<decisions>
## Implementation Decisions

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

</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Project and Requirements
- `.planning/PROJECT.md` — Brownfield scope, core value, constraints, and active requirements.
- `.planning/REQUIREMENTS.md` — GROUND-01..04 and SAFE-01..04 acceptance requirements.
- `.planning/ROADMAP.md` — Phase 1 goal and success criteria.

### Codebase Architecture
- `.planning/codebase/ARCHITECTURE.md` — Existing request flow, role pages, AJAX endpoints, and AI generation architecture.
- `.planning/codebase/STRUCTURE.md` — Where new classes, AJAX endpoints, tests, and fixtures belong.
- `.planning/codebase/STACK.md` — PHP 8.2, PDO/MySQL, vanilla JavaScript, and lack of a framework/test manifest.
- `.planning/codebase/INTEGRATIONS.md` — OpenRouter, cross-module APIs, session/CSRF behavior, and provider configuration.

### Security and Quality
- `.planning/codebase/CONCERNS.md` — Cross-admin job access, trainee scope, prompt retention, stale evidence, and course-generation risks.
- `.planning/codebase/TESTING.md` — Existing test seams and practical verification matrix.
- `.planning/codebase/CONVENTIONS.md` — Repository naming, error handling, CSRF, PDO, and transaction conventions.

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `AICourseContext` — Existing learner, skill, course, and progress evidence assembly.
- `AICourseJobStore` — Existing job/context persistence and step/job retrieval.
- `AICourseGenerator` — Existing staged provider workflow and cost/settings integration.
- `AIAudit` and `AIAnalytics` — Existing audit and usage reporting foundations.
- `LearningRole` and AI endpoint bootstrap — Existing role-resolution entry points that need stronger object scope.
- `OpenRouterClient` — Existing injectable transport/key/sleep seams for deterministic provider tests.

### Established Patterns
- Plain PHP domain classes receive PDO or construct the existing database wrapper.
- AJAX handlers perform session/role/CSRF checks and return JSON.
- AI state-changing endpoints use `_bootstrap.php` and `CSRF::requireValid()`.
- Provider calls and database writes use bounded retries, transactions, and persisted jobs.

### Integration Points
- AI course job endpoints under `modules/learning/pages/admin/ai-assistant/ajax/`.
- Trainee context and search endpoints under the same AI Assistant AJAX area.
- Learning role resolution in `modules/learning/classes/LearningRole.php`.
- Provider transport in `modules/learning/classes/OpenRouterClient.php`.
- AI persistence and audits in `ld_ai_course_job`, `ld_ai_audit_log`, and related `ld_ai_*` tables.

</code_context>

<specifics>
## Specific Ideas

- Critical evidence should be defined from the actual downstream action, not as a generic all-or-nothing requirement.
- Instructor scope should be assignment-aware rather than department-name heuristics.
- Do not persist prompt/context bodies in normal audit or export paths.
- The first test harness should prove important security and grounding behavior, not maximize line coverage.

</specifics>

<deferred>
## Deferred Ideas

- Learner-facing skills-gap UI and recommendations — Phase 2.
- Instructor learning-plan drafting — Phase 2.
- Enhanced conversational chat scope — Phase 3.
- Production evaluation flywheel and expanded datasets — Phase 4.

</deferred>

---
*Phase: 1-AI Foundations and Grounded Context*
*Context gathered: 2026-11-26*
