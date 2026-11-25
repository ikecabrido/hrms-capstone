# Requirements: Learning and Development Mixed AI Assistant

**Defined:** 2026-11-26
**Core Value:** Every AI-assisted recommendation or course draft must be traceable to authoritative data and remain subject to role and human approval controls.

## v1 Requirements

### Grounding

- [ ] **GROUND-01**: Recommendations are derived only from active courses, skills, employee evidence, and stored Learning records.
- [ ] **GROUND-02**: Every learner-facing recommendation identifies its source evidence and evidence date.
- [ ] **GROUND-03**: Unknown or inactive course, skill, employee, module, and enrollment references are rejected.
- [ ] **GROUND-04**: Stale or limited evidence is labeled and excluded from consequential recommendations by default.

### Skills and Recommendations

- [ ] **SKILL-01**: Learners can request a skills-gap summary for their current role or selected career goal.
- [ ] **SKILL-02**: The system provides only relevant course/program recommendations based on the gap analysis.
- [ ] **SKILL-03**: Instructors can draft learning plans for an assigned learner.
- [ ] **SKILL-04**: Administrators can review recommendation evidence, model output, cost, and final human disposition.

### Course Authoring

- [ ] **AUTHOR-01**: Admin/instructor course chat uses server-owned course context rather than trusting client-supplied course records.
- [ ] **AUTHOR-02**: Generated course blueprints pass structural and domain validation before review.
- [ ] **AUTHOR-03**: Applying a ready blueprint creates only a draft course and related draft assessments.
- [ ] **AUTHOR-04**: Repeated application does not duplicate an already-applied draft course.

### Authorization and Privacy

- [ ] **SAFE-01**: AI job, recommendation, context, and export access is restricted by authenticated role and object ownership/scope.
- [ ] **SAFE-02**: Prompt and context bodies are minimized and excluded from exports and normal application logs.
- [ ] **SAFE-03**: Provider keys and API key material are never returned or logged in plaintext.
- [ ] **SAFE-04**: All state-changing AI endpoints require CSRF validation and server-side role checks.

### Reliability and Observability

- [ ] **REL-01**: Generation and chat calls have bounded retries, timeouts, cost limits, and provider failure handling.
- [ ] **REL-02**: Provider calls and job transitions write actionable audit metadata with model, outcome, cost, and key fingerprint.
- [ ] **REL-03**: The system exposes AI quality, grounding, provider, latency, and cost metrics.
- [ ] **REL-04**: Automated tests cover authorization, grounding, structured output, application rollback, and provider failure cases.

## v2 Requirements

- **AUTO-01**: Controlled learning-plan assignment with workflow approvals.
- **AUTO-02**: Learner-facing conversational assistant beyond course authoring.
- **AUTO-03**: Continuous production evaluation flywheel and dataset expansion.
- **AUTO-04**: Cross-module career-path forecasting using workforce and performance data.

## Out of Scope

| Feature | Reason |
|---------|--------|
| Autonomous enrollment or assignment | Requires explicit instructor/admin approval |
| Promotion or compensation recommendations | Outside L&D decision authority |
| Automated grading or certificate issuance | Human and accreditation controls are required |
| Second application framework migration | Existing PHP/OpenRouter foundation can be extended safely |

## Traceability

| Requirement | Phase | Status |
|-------------|-------|--------|
| GROUND-01..04 | Phase 1 | Pending |
| SKILL-01..04 | Phase 2 | Pending |
| AUTHOR-01..04 | Phase 3 | Pending |
| SAFE-01..04 | Phase 1 and 4 | Pending |
| REL-01..04 | Phase 4 | Pending |

**Coverage:**
- v1 requirements: 16 total
- Mapped to phases: 16
- Unmapped: 0

---
*Requirements defined: 2026-11-26*
*Last updated: 2026-11-26 after brownfield codebase mapping*
