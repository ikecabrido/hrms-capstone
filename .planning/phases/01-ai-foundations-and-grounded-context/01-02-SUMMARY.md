---
phase: 01-ai-foundations-and-grounded-context
plan: 02
subsystem: ai
tags:
  - php
  - grounding
  - evidence
  - privacy
  - openrouter
requires:
  - 01-01
provides:
  - Action-specific evidence freshness policy
  - Provider-safe minimized trainee context
  - Dated evidence metadata
  - Invalid selected-skill reference rejection
affects:
  - learning recommendations
  - course generation
  - ai context assembly
actuals:
  tokens: 0
  tasks: 3
  commits: 1
tech-stack:
  added: []
  patterns:
    - Server-owned evidence provenance
    - Stable-ID-centered provider context
    - Critical evidence blocking
key-files:
  created:
    - modules/learning/classes/AIEvidencePolicy.php
  modified:
    - modules/learning/classes/AICourseContext.php
    - modules/learning/classes/AICourseGenerator.php
    - modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php
    - tests/unit/AICourseContextTest.php
key-decisions:
  - "Critical stale/missing evidence blocks consequential actions."
  - "Provider context excludes trainee names and profile fields."
  - "No external AI framework or provider SDK was added."
patterns-established:
  - "Evidence entry: key, source, as_of, freshness, coverage, critical"
  - "Provider context: employee_id plus stable IDs and warnings"
requirements-completed:
  - GROUND-01
  - GROUND-02
  - GROUND-03
  - GROUND-04
coverage:
  - id: D1
    description: "Provider-safe grounded trainee context"
    requirement: GROUND-01
    verification:
      - kind: unit
        ref: "php tests/run.php --filter=grounding_active_records"
        status: pass
  - id: D2
    description: "Critical evidence freshness and invalid reference blocking"
    requirement: GROUND-04
    verification:
      - kind: unit
        ref: "php tests/run.php --filter=evidence_freshness"
        status: pass
duration: 20min
completed: 2026-11-26
status: complete
---

# Phase 01: AI Foundations and Grounded Context Summary

**Added server-owned evidence provenance, provider-safe context minimization, and critical freshness blocking to the existing PHP/OpenRouter flow.**

## Performance

- **Duration:** 20 min
- **Started:** 2026-11-26T01:30:00+08:00
- **Completed:** 2026-11-26T01:50:00+08:00
- **Tasks:** 3
- **Files modified:** 5

## Accomplishments

- Added `AIEvidencePolicy` for active trainee, stale evidence, limited evidence, and action-specific blocking.
- Added `AICourseContext::minimizeContext()` to remove names and profile fields from provider context.
- Added source/date/freshness/coverage/critical metadata to evidence entries.
- Made unknown selected skill IDs fail with a 422 context result instead of being silently ignored.
- Switched course generation to use `provider_context` when present.

## Task Commits

1. **Task 1: Trace authorized trainee context** - `9361fbd`
2. **Task 2: Reject unknown and inactive references** - `9361fbd`
3. **Task 3: Minimize snapshots** - `9361fbd`

## Files Created/Modified

- `modules/learning/classes/AIEvidencePolicy.php` - Evidence policy and blocking behavior.
- `modules/learning/classes/AICourseContext.php` - Minimized context and evidence metadata.
- `modules/learning/classes/AICourseGenerator.php` - Uses provider-safe context.
- `modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php` - Evaluates evidence policy before 200 response.
- `tests/unit/AICourseContextTest.php` - Red-to-green grounding behavior.

## Decisions Made

- Kept all critical validation in PHP/PDO.
- No model or framework migration was introduced.

## Deviations from Plan

None.

## Issues Encountered

No blocking implementation issues.

## User Setup Required

None.

## Next Phase Readiness

Plan 03 can now add central object authorization and privacy-safe audit/export behavior.

---
*Phase: 01-ai-foundations-and-grounded-context*
*Completed: 2026-11-26*
