# Phase 1: AI Foundations and Grounded Context - Discussion Log

> **Audit trail only.** Do not use as input to planning, research, or execution agents.
> Decisions are captured in CONTEXT.md.

**Date:** 2026-11-26
**Phase:** 1 - AI Foundations and Grounded Context
**Areas discussed:** Evidence Freshness, Authorization Scope, Prompt and Context Privacy, Test Foundation

---

## Evidence Freshness

| Option | Description | Selected |
|--------|-------------|----------|
| Block | Block consequential AI actions until evidence is refreshed | |
| Label | Allow with clear stale/limited-evidence warnings | |
| Hybrid | Block missing critical evidence; allow with warnings for optional evidence | ✓ |

**User's choice:** Hybrid evidence policy
**Notes:** Critical evidence blocks consequential actions; optional evidence may be used with warnings.

---

## Authorization Scope

| Option | Description | Selected |
|--------|-------------|----------|
| Role-only | Role checks without assignment scope | |
| Assignment | Instructor access only to assigned trainees and owned courses | ✓ |
| Department | Department scope combined with assignments | |
| Admin-owned | Admin-owned AI jobs with role-based trainee search | |

**User's choice:** Instructor access limited to assigned trainees and owned courses
**Notes:** Scope should be object-aware rather than relying only on department or role names.

---

## Prompt and Context Privacy

| Option | Description | Selected |
|--------|-------------|----------|
| Minimized | Store a minimized server-side snapshot only while needed | ✓ |
| Encrypted full | Encrypt and retain full context for job recovery | |
| No persistence | Do not persist prompt or context | |
| Encrypted with purge | Persist encrypted evidence with retention purge | |

**User's choice:** Minimized server-side snapshot
**Notes:** Unnecessary names and fields should be excluded from provider prompts.

---

## Test Foundation

| Option | Description | Selected |
|--------|-------------|----------|
| Unit | PHP unit-style validation and normalization seams | |
| Integration | PDO and authorization integration fixtures | |
| Browser | Protected AI endpoint smoke checks | |
| Balanced | Unit, integration, and browser/HTTP smoke coverage | ✓ |

**User's choice:** Balanced test setup
**Notes:** Prioritize merge-critical authorization, grounding, structured output, and rollback behavior.

---

## the agent's Discretion

- Test runner and fixture implementation.
- Exact evidence freshness thresholds.
- Tracing and context-minimization implementation details.

## Deferred Ideas

- Learner-facing skills-gap UI and recommendations — Phase 2.
- Instructor learning-plan drafting — Phase 2.
- Enhanced conversational chat scope — Phase 3.
- Production evaluation flywheel — Phase 4.
