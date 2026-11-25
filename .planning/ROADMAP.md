# Roadmap: Learning and Development Mixed AI Assistant

## Overview

This roadmap extends the existing Learning AI foundation without moving to a framework or provider migration until the current PHP/OpenRouter architecture is proven insufficient.

## Phases

### Phase 1: AI Foundations and Grounded Context
**Goal:** Establish authorization-safe, grounded context and evaluation scaffolding for all L&D AI features.
**Requirements:** GROUND-01, GROUND-02, GROUND-03, GROUND-04, SAFE-01, SAFE-02, SAFE-03, SAFE-04
**Success Criteria:**
1. AI contexts contain only authorized, dated, active records.
2. Prompt/context exports exclude sensitive prompt bodies.
3. Object-level authorization blocks cross-admin and cross-learner access.
4. Deterministic reference validation rejects unknown skills, courses, and employees.
5. Initial test harness and tracing baseline are executable.
**Plans:** 3 plans

Plans:
- [ ] 01-01-PLAN.md — Build balanced Phase 1 test runner, fixtures, PDO, and HTTP smoke setup
- [ ] 01-02-PLAN.md — Implement traced active-evidence and deterministic reference grounding
- [ ] 01-03-PLAN.md — Enforce AI object scope, CSRF, privacy-safe audit, and export controls

### Phase 2: Skills-Gap and Learning Recommendations
**Goal:** Deliver explainable, grounded recommendations and learning-plan drafts.
**Requirements:** SKILL-01, SKILL-02, SKILL-03, SKILL-04
**Success Criteria:**
1. A learner receives role/goal-aligned recommendations with evidence dates.
2. An instructor can draft a learning plan for an assigned learner.
3. Unknown or stale evidence is visibly labeled or blocked.
4. Human review can approve, revise, or reject each recommendation.

### Phase 3: Course Authoring Quality
**Goal:** Strengthen AI course drafts and conversational authoring quality.
**Requirements:** AUTHOR-01, AUTHOR-02, AUTHOR-03, AUTHOR-04
**Success Criteria:**
1. Course chat uses server-owned context and bounded history.
2. Generated blueprints pass deterministic structural and domain checks.
3. Applied output creates only draft courses.
4. Reapplying a completed job does not duplicate the draft.

### Phase 4: Evaluation, Reliability, and Operations
**Goal:** Make the Mixed L&D assistant measurable and safe for ongoing use.
**Requirements:** REL-01, REL-02, REL-03, REL-04
**Success Criteria:**
1. Provider, chat, and job calls share bounded budgets and retries.
2. Audit metadata includes model, outcome, cost, and key fingerprint.
3. Reference dataset and evaluation checks cover critical success and failure cases.
4. Automated test coverage gates merge-critical authorization, grounding, and writer behavior.

## Phase Status

| Phase | Name | Status |
|-------|------|--------|
| 1 | AI Foundations and Grounded Context | Not started |
| 2 | Skills-Gap and Learning Recommendations | Not started |
| 3 | Course Authoring Quality | Not started |
| 4 | Evaluation, Reliability, and Operations | Not started |
