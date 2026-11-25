# Learning and Development Mixed AI Assistant

## What This Is

The Learning and Development Mixed AI Assistant extends the existing HRMS Learning module with grounded, role-aware AI support for course recommendations, skills-gap explanations, learning-path planning, and course authoring assistance. It serves learners, instructors, and administrators through server-rendered PHP pages and existing AJAX workflows.

## Core Value

Every AI-assisted recommendation or course draft must be traceable to authoritative learner, skill, course, and progress data, and every consequential change must remain subject to role and human approval controls.

## Requirements

### Validated

- ✓ The Learning module already provides staged AI course generation.
- ✓ The Learning module already provides transactional draft-course application.
- ✓ The Learning module already provides encrypted OpenRouter key storage and model settings.
- ✓ The Learning module already provides AI audit and bounded usage analytics.
- ✓ The Learning module already provides learner, instructor, and administrator role-oriented pages.

### Active

- [ ] Generate grounded learning recommendations from employee role, selected skills, course history, and progress evidence.
- [ ] Explain skills gaps using dated evidence and named sources from the Learning database.
- [ ] Draft learning plans and course outlines for instructor or administrator review.
- [ ] Provide a conversational course-authoring assistant with server-owned course context.
- [ ] Prevent hallucinated employee, course, module, skill, and enrollment references.
- [ ] Require human approval before applying course drafts or changing learner assignments.
- [ ] Add authorization, privacy, audit, retention, cost, and evaluation controls.

### Out of Scope

- Autonomous employee enrollment or training-plan assignment — AI outputs must remain advisory.
- Automatic performance, promotion, compensation, or disciplinary decisions.
- Unreviewed publication of generated certificates or grades.
- Replacement of instructor, administrator, accreditation, or compliance judgment.

## Context

The repository is an existing brownfield PHP 8.2 / MariaDB HRMS. The Learning module uses plain PHP classes, PDO, server-rendered role pages, and co-located AJAX endpoints. There is no Composer/npm package manifest or automated test framework.

Existing AI foundations include `AICourseGenerator`, `AICourseWriter`, `AICourseContext`, `AICourseBlueprint`, `OpenRouterClient`, `AIAudit`, `AIAnalytics`, and the admin AI Assistant UI. The codebase maps are in `.planning/codebase/`.

## Constraints

- **Technology**: Preserve the existing PHP/PDO architecture and OpenRouter integration — no framework migration is required.
- **Authorization**: Every AI read and mutation must enforce session, role, object ownership, and scope.
- **Human Review**: Employee-facing recommendations and generated learning assets require authorized review before consequential changes.
- **Privacy**: Minimize trainee evidence sent to providers and retain no unnecessary prompt/context data.
- **Cost**: All AI calls must participate in budget controls, including chat and key/model tests.
- **Testing**: Add executable checks despite the absence of an existing test framework.

## Key Decisions

| Decision | Rationale | Outcome |
|----------|-----------|---------|
| Extend existing PHP AI classes | Reuses OpenRouter, job persistence, encryption, audit, and UI foundations | Pending |
| Keep AI recommendations advisory | Learning changes affect employees and require instructor/admin accountability | Pending |
| Add deterministic validation before AI judging | Prevents unsupported IDs and malformed course structures | Pending |
| Use tracing/observability from day one | Provider, grounding, and quality failures require trace-level diagnosis | Pending |

---
*Last updated: 2026-11-26 after brownfield codebase mapping*
