# Audit: Trainee→Trainer Feedback, Trainee Observation & Trainer AI Assistant

Date: 2026-12-15 · Scope: `modules/learning` (plus `ld_schema_2026-10-27_185738.sql` / live dump `ld_full_2026-12-15_115657.sql`)
Status: **Audit + proposal only — no code or schema changes made.**

---

## 1. Executive summary

Feedback in Learning today flows in **one direction only**

| Direction | Feature | Status |
|---|---|---|
| Trainer → Trainee (program) | Per-participant assessment: attendance, Knowledge / Skills / Participation 1–5, overall, pass/fail, feedback, recommendations | ✅ Built (`ld_program_assessment`, `ProgramAssessment`, `program-evaluations.php`) |
| Trainee → Course (e-learning) | 1–5 stars + comment per course (`ld_rating`); instructor profile averages it | ✅ Built for courses only |
| Trainee → Trainer / Program | Reaction survey (trainer effectiveness, content, materials, pace, overall) | ❌ **Missing** — no table, class, page, or prompt exists |
| Observation of trainee during training | Structured observation notes / competency checklist by trainer | ❌ **Missing** — the word “observation” does not exist in the codebase |
| Trainee reflection journal | Self-observation by trainee, visible to trainer | ❌ Missing (private `ld_note` is the closest, and it is learner-private) |
| AI for course **authoring** | Admin draft-course generator + trainer course-suggestion chat | ✅ Built (OpenRouter, human-approved, draft-only) |
| AI **trainer assistant** (works from a trainer’s own trainees/assessments/feedback) | Cohort brief, draft comments, feedback digest, follow-up suggestions | ❌ **Missing** — infra exists, trainer-facing context + endpoints do not |

**Recommended build order:** (0) small fixes → (1) trainee→trainer feedback MVP → (2) structured observation → (3) trainer AI assistant on top of 1+2 data. The AI must stay **advisory-only** per `.planning/phases/01-ai-foundations-and-grounded-context/01-AI-SPEC.md` (no auto-enrollment, grading, publishing, or employment decisions).

---

## 2. Current-state evidence

### 2.1 Trainer → trainee evaluation (exists, reuse its patterns)

- Page: `pages/instructor/training-subpage/program-evaluations.php` (listing + modal sheet; scores 1–5, attendance, `feedback`, `recommendations`), linked from `pages/instructor/training.php` (“Trainee Evaluations”) and `program.php` (“Evaluate Trainees”, assessed/total counter).
- Class: `classes/programassessment.php::save()` — validates scores `/^[1-5]$/`, attendance/result/status enums, participant must belong to program, upserts on `uniq_program_assessment(program_id, employee_id)`, overall = average, auto result at ≥3.0.
- Endpoint: `pages/instructor/training-subpage/ajax/save-program-assessment.php` — session + CSRF (`CSRF::requireValid()`) + role `admin|instructor` + `Program::canEvaluate()` + participant check.
- Authorization: `Program::canEvaluate()` (`classes/program.php:599`) = program `instructor_id` **or** assigned `ld_program_trainer` **or** admin. Reusable as-is for feedback dashboards and observations.
- **Trainees never see these assessments** — no learner page/class reads `ld_program_assessment`. Feedback is currently a one-way mirror.

### 2.2 Trainee → course rating (exists, courses only)

- `classes/rating.php` + `pages/learner/catalog-subpage/ajax/engagement/rate-course.php`: one 1–5 rating + comment per learner/course (`ld_rating`, unique learner+course).
- `pages/instructor/profile.php:30` shows a trainer’s average across **their courses** — the pattern to extend to programs (multi-trainer).
- No equivalent exists for `ld_program` runs or `ld_video_conference` sessions, and no per-trainer breakdown.

### 2.3 Dead/broken pieces found

1. **`ld_evaluation_feedback` is dead and its only reader is broken.** No code inserts into it. The sole reader, `pages/learner/result-subpage/ajax/get-evaluation-feedback.php`, selects `ef.rating` — a column that **does not exist** in the table (`id, evaluation_id, learner_id, instructor_id, comment, created_at`). That endpoint SQL-errors against the current schema. Decide: drop the table+reader, or repurpose it as instructor-comment-on-evaluation with a writer. (Course “evaluations” `ld_evaluation` are knowledge checks with passing scores — not satisfaction feedback.)
2. **Participant completion is never recorded.** `ld_program_participant.status` is only ever written as `enrolled/invited/withdrawn`; nothing sets `completed`/`completed_at` (grep: single UPDATE sets `withdrawn`). There is no reliable “training finished” event to trigger a feedback prompt. (`ProgramAssessment.status='completed'` is the closest signal today.)
3. **`ld_training_recommendation` has no trainer UI** — written only by the Performance inbound API (`api/inbound/receive-appraisal-data.php`), read only by a diagnostic page. A trainer cannot create/approve recommendations.
4. **`ld_ai_prompt_template` + `allow_trainer_access` are placeholders** — table/setting exist, no code uses them; prompts are code-only (`AICoursePrompts v1`), and the AI bootstrap remains admin-only except course-chat (see §4).

### 2.4 Adjacent plumbing that already works (reuse, don’t reinvent)

- Notifications: `ld_notification_inbox` + `User::createNotification()` (`classes/user.php:81`); cron patterns in `cron/send-video-conference-reminders.php`.
- Lesson discussion: `ld_comment` (threaded, learner-posted; `was_ever_reported` moderation flag) — useful model for comment moderation, not a feedback channel.
- Learner-private notes: `ld_note` (course/module/lesson/quiz) — private by design; do **not** silently expose these to trainers.
- Deterministic trainer analytics (no AI): `pages/instructor/analytics.php` (at-risk = inactive >14d or avg <60), `progress-dashboard.php`, `classes/analytics.php`; snapshots `ld_engagement_snapshot` / `ld_skill_snapshot` via `cron/materialize-*-snapshots.php`.
- Roles/CSRF/audit conventions: `LearningRole` (admin/instructor/learner), `CSRF::requireValid()`, `ld_audit_log`.

---

## 3. Proposal A — Trainee → trainer feedback (“Program feedback”, Kirkpatrick Level 1)

### 3.1 What to capture

One response per trainee per **program run** (`ld_program.id` is already a run: `parent_program_id` + `run_number`), submitted at completion. Optional per-session pulse later (keyed by `ld_video_conference.id`).

Fixed score dimensions (1–5, mirroring `ProgramAssessment` style so dashboards/AI are trivial):

| Dimension | Meaning |
|---|---|
| `trainer_effectiveness` | Clarity, facilitation, responsiveness of the trainer(s) |
| `content_quality` | Relevance/accuracy/depth |
| `materials_quality` | Handouts, slides, media, exercises |
| `pace_and_organization` | Schedule, pacing, logistics |
| `overall_satisfaction` | Overall + `would_recommend` (yes/no) |

Plus free-text: `what_worked`, `what_to_improve`, `additional_comments`. Plus an **answer table** for custom questions (so L&D can add questions without schema changes): question template per program, or a small default template.

Multi-trainer fairness: score the **program overall** by default. If per-trainer scores are wanted, generate one child row per assigned `ld_program_trainer` (+ program instructor) so a trainee rates each trainer separately — decide with HR before building (see §7).

### 3.2 Proposed schema (PROPOSAL — not applied)

```sql
CREATE TABLE ld_program_feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id INT UNSIGNED NOT NULL,
  employee_id INT NOT NULL,                      -- trainee (participant)
  trainer_effectiveness TINYINT UNSIGNED NULL,   -- 1-5
  content_quality TINYINT UNSIGNED NULL,
  materials_quality TINYINT UNSIGNED NULL,
  pace_and_organization TINYINT UNSIGNED NULL,
  overall_satisfaction TINYINT UNSIGNED NULL,
  would_recommend TINYINT(1) NULL,
  what_worked TEXT NULL,
  what_to_improve TEXT NULL,
  additional_comments TEXT NULL,
  status ENUM('draft','submitted') NOT NULL DEFAULT 'draft',
  submitted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_program_feedback (program_id, employee_id),
  CONSTRAINT fk_pfb_program FOREIGN KEY (program_id) REFERENCES ld_program(id) ON DELETE CASCADE,
  CONSTRAINT fk_pfb_employee FOREIGN KEY (employee_id) REFERENCES em_employees(employee_id) ON DELETE CASCADE
);

CREATE TABLE ld_program_feedback_trainer_score (   -- only if per-trainer rating approved
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  feedback_id INT UNSIGNED NOT NULL,
  trainer_id INT NOT NULL,
  score TINYINT UNSIGNED NOT NULL,                 -- 1-5
  comment TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_pfb_trainer (feedback_id, trainer_id),
  CONSTRAINT fk_pfbt_feedback FOREIGN KEY (feedback_id) REFERENCES ld_program_feedback(id) ON DELETE CASCADE,
  CONSTRAINT fk_pfbt_trainer FOREIGN KEY (trainer_id) REFERENCES em_employees(employee_id) ON DELETE CASCADE
);

CREATE TABLE ld_feedback_question (                -- extensibility for L&D-owned questions
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id INT UNSIGNED NULL,                    -- NULL = default template for all programs
  question_key VARCHAR(60) NOT NULL,
  category VARCHAR(40) NOT NULL,
  question_type ENUM('likert_1_5','yes_no','text','choice') NOT NULL DEFAULT 'likert_1_5',
  question_text VARCHAR(500) NOT NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  status ENUM('active','archived') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  KEY idx_fbq_program (program_id, status, sort_order)
);

CREATE TABLE ld_program_feedback_answer (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  feedback_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  rating_value TINYINT UNSIGNED NULL,
  text_value TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_pfba (feedback_id, question_id),
  CONSTRAINT fk_pfba_feedback FOREIGN KEY (feedback_id) REFERENCES ld_program_feedback(id) ON DELETE CASCADE,
  CONSTRAINT fk_pfba_question FOREIGN KEY (question_id) REFERENCES ld_feedback_question(id) ON DELETE CASCADE
);
```

### 3.3 Anonymity policy (decision required — drives the UI)

Trainees rating a colleague-trainer will shade answers if everything is identified. Recommended middle ground:

- Store `employee_id` (accountability, one-response enforcement, reminders).
- Trainer/admin dashboards show **aggregates only**, with minimum-group suppression (hide dimension averages/comments until n ≥ 5 responses for that program/trainer).
- Admin (L&D) can drill to raw responses. This is “confidential”, not anonymous — say so honestly in the form text.
- Fully-anonymous mode (drop the link, enforce one-per-participant via a submitted-token) is possible later if response honesty is a bigger concern than follow-up.

### 3.4 Build list (mirrors existing patterns exactly)

| Layer | New/changed file | Notes |
|---|---|---|
| Class | `classes/programfeedback.php` (new) | Clone `ProgramAssessment` shape: `getForParticipant()`, `save()` (validate 1–5/yes-no, participant-only, upsert), `summary(programId)` (response rate, per-dimension avgs, per-trainer avgs, min-n suppression), `listComments()` |
| Endpoint | `pages/learner/.../ajax/save-program-feedback.php` (new) | Session + CSRF; caller must be `ld_program_participant` of that program (status ≠ withdrawn); role learner |
| Learner UI | Section on participant program view — note `pages/learner/catalog-subpage/program.php` is a **public catalog** view today; add a participant-aware “My training” entry (or a `?program_id=&feedback=1` block gated by participant row) | Show form when eligible & not submitted; “Thanks — submitted” state after |
| Trainer UI | `pages/instructor/training-subpage/program-feedback.php` (new, sibling of `program-evaluations.php`) | Response rate, dimension averages, comments (post min-n), per-trainer table, CSV export |
| Trainer profile | Extend `pages/instructor/profile.php` average | Add program-feedback average alongside course-rating average |
| Prompting | On submit of final trainer assessment (`save-program-assessment.php` when `status=completed`) → `User::createNotification()` to trainee; plus `cron/send-program-feedback-reminders.php` (clone video-reminder cron) for outstanding responses | Fixes trigger without needing participant `completed` (see §2.3.2); also set `ld_program_participant.completed_at` there as Phase 0 |
| Schema delivery | One migration SQL in the style of `modules/learning/sql/*.sql`, applied via Admin → Export LD Database step 1 (or mysql CLI) | Backup first (existing full-export tool) |

---

## 4. Proposal B — Observation of trainees during training

Two different things are worth separating:

### 4.1 B1 — Trainer observes trainee (the main ask)

During sessions/practicum the assigned trainer records what they actually saw, against the program’s skills (`ld_program_skill → ld_skill`). Multiple observations per trainee over the run build a trend that **evidences** the final `ProgramAssessment` scores instead of replacing trainer judgement.

```sql
-- PROPOSAL
CREATE TABLE ld_training_observation (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id INT UNSIGNED NOT NULL,
  employee_id INT NOT NULL,                       -- trainee observed
  trainer_id INT NOT NULL,                        -- observer
  session_id INT UNSIGNED NULL,                   -- ld_video_conference.id if session-bound
  observed_at DATETIME NOT NULL,
  activity VARCHAR(255) NULL,                     -- task/activity observed
  location VARCHAR(255) NULL,
  strengths TEXT NULL,
  gaps TEXT NULL,
  follow_up_action TEXT NULL,
  visibility ENUM('trainer_only','shared_with_trainee') NOT NULL DEFAULT 'trainer_only',
  status ENUM('draft','shared') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_obs_program_trainee (program_id, employee_id, observed_at),
  KEY idx_obs_trainer (trainer_id),
  CONSTRAINT fk_obs_program FOREIGN KEY (program_id) REFERENCES ld_program(id) ON DELETE CASCADE,
  CONSTRAINT fk_obs_employee FOREIGN KEY (employee_id) REFERENCES em_employees(employee_id) ON DELETE CASCADE,
  CONSTRAINT fk_obs_trainer FOREIGN KEY (trainer_id) REFERENCES em_employees(employee_id) ON DELETE CASCADE
);

CREATE TABLE ld_observation_competency (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  observation_id INT UNSIGNED NOT NULL,
  skill_id INT UNSIGNED NOT NULL,                 -- ld_skill (program skills pre-seeded)
  rating ENUM('not_yet','developing','competent','strong') NOT NULL,
  evidence TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_obs_comp (observation_id, skill_id),
  CONSTRAINT fk_obsc_obs FOREIGN KEY (observation_id) REFERENCES ld_training_observation(id) ON DELETE CASCADE,
  CONSTRAINT fk_obsc_skill FOREIGN KEY (skill_id) REFERENCES ld_skill(id) ON DELETE CASCADE
);
```

- **Authorization:** reuse `Program::canEvaluate()` unchanged (program instructor / assigned trainer / admin) for create/edit; observer is stamped from session, never from POST.
- **UI:** add an **Observations** tab inside the existing trainee sheet (`program-evaluations.php` modal → tabs: Assessment | Observations | Feedback), plus a trainee 360° timeline. Quick-add from mobile during face-to-face sessions matters most — keep the form to: trainee, activity, 1–5/competency ticks per program skill, strengths/gaps, follow-up.
- **Sharing:** `trainer_only` by default (working notes); flipping to `shared` notifies the trainee (`ld_notification_inbox`) and makes it visible in their program view. This policy choice needs HR sign-off (§7) — observations are performance data.
- **Feeds assessment:** competency ticks pre-fill/suggest (never overwrite) `knowledge_score/skills_score` in the assessment modal, with the observation count shown as evidence depth.
- Class/endpoint: `classes/trainingobservation.php` + `pages/instructor/training-subpage/ajax/save-training-observation.php`, cloned from the assessment pair.

### 4.2 B2 — Trainee self-observation / reflection (Phase 2, optional)

```sql
-- PROPOSAL (optional)
CREATE TABLE ld_trainee_reflection (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id INT UNSIGNED NOT NULL,
  employee_id INT NOT NULL,
  session_id INT UNSIGNED NULL,
  reflection_date DATE NOT NULL,
  learned TEXT NULL, blockers TEXT NULL, help_needed TEXT NULL,
  confidence_before TINYINT UNSIGNED NULL,        -- 1-5
  confidence_after TINYINT UNSIGNED NULL,          -- 1-5
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_refl_program_employee (program_id, employee_id, reflection_date)
);
```
Visible to the program’s trainers (read-only) and the trainee; weekly prompt via notification. Deliberately separate from private `ld_note` (which stays private).

---

## 5. Proposal C — AI assistant that helps the trainer train their colleagues

### 5.1 What already exists (reuse everything)

Admin-only course-draft generator on OpenRouter (`AICourseGenerator → AICourseBlueprint → AICourseWriter`, draft-only, human outline approval), trainer/admin **course-chat** (`pages/admin/ai-assistant/ajax/course-chat.php`, instructor allowed for own active course), encrypted key store (`AIApiKeyStore`/`AISecretBox`, AES-256-GCM), model catalog + cost modes (`AIModelCatalog`, `free_only` default), caps in `ld_ai_setting` (per-job/monthly cost, calls/job, tokens/step), audit (`AIAudit` → `ld_ai_audit_log`), evidence policy (`AIEvidencePolicy`), trainee evidence builder (`AICourseContext::build()` — skill gaps, completed/current courses, quiz + **program assessments**, warnings, minimized provider payload), and scoping (`AIAuthorization::authorizeLearner()` already allows instructors for assigned learners / own-course enrollments).

**The missing layer is trainer-facing**: endpoints + context scoped to *the trainer’s programs/trainees*, and UI where trainers already work. `allow_trainer_access` is the reserved setting for this — currently inert.

### 5.2 Governance (non-negotiable, from your AI spec)

Advisory only · human approves before anything consequential · **no** auto-enrollment, auto-grading, publishing, discipline/promotion/compensation inputs · evidence must be active/dated/traceable · provider receives minimized context only (no emails/phones/IDs/salaries) · every call audited + cost-capped. The AI may *draft*; the trainer *decides and saves* through existing screens.

Audit note: `AIEvidencePolicy` is currently called with hardcoded `employee_status='Active'`/`skill_snapshot_age_days=0` at both sites, effectively bypassing its snapshot-age block (`AICourseContext` enforces active-trainee itself). Fix when wiring trainer context — don’t copy the bypass.

### 5.3 Trainer assistant features (MVP order)

| # | Feature | Input evidence (existing) | Output + human gate |
|---|---|---|---|
| 1 | **Cohort brief** (“prepare for today’s session”) | Program participants, latest `ld_program_assessment`, NEW feedback aggregates, NEW observations, `ld_engagement_snapshot` risk, skill gaps | Short brief: who needs follow-up, common gaps, suggested 2–3 session adjustments. Read-only; nothing saved |
| 2 | **Draft evaluation comment** | Trainer’s observation notes (§4) + scores they entered | Editable draft text in the assessment modal; trainer edits and saves via existing `save-program-assessment.php`. AI never writes the assessment |
| 3 | **Feedback digest** | §3 feedback (aggregates, min-n ≥5; comments de-identified) | Themed summary + improvement suggestions for the trainer; shown only to assigned trainers/admin |
| 4 | **Follow-up suggestions** | Skill gaps (`ld_skill_snapshot`/live), `ld_recommendation_course_map`, course catalog | Proposed `ld_training_recommendation` drafts (course, reason, priority). Trainer approves → existing invite flow. **Never auto-enroll** (spec) |
| 5 | **Session prep** | Program skills/courses + session topic | Discussion questions, practice activity, remedial mini-checklist. Saved only if trainer clicks “save as session note” |

Explicit non-goals for v1: learner-facing chat/tutor, auto-grading from observations, sending AI text directly to trainees, any HR/employment use.

### 5.4 Implementation sketch

- **Authorization:** extend `AIAuthorization::authorizeLearner()` with program scope (program `instructor_id` or `ld_program_trainer` row) beside the existing path/course scopes. New endpoints set `AI_ENDPOINT_ALLOW_INSTRUCTOR` (the mechanism `course-chat.php` already uses) **and** the `allow_trainer_access` setting (default off; admin turns on). Learners remain denied.
- **Context:** new `classes/TrainerAIAssistantContext.php` (sibling of `AICourseContext`) building minimized, dated evidence per program/trainee from §5.3 sources; reuse `AIEvidencePolicy::evaluate()` properly (real snapshot age/status). Cap payload (trainees per call, comments truncated/sampled).
- **Endpoints:** `pages/admin/ai-assistant/ajax/trainer-brief.php`, `trainer-draft.php` (or one endpoint with an `action` switch, mirroring `job.php`): POST + CSRF, session rate-limit (clone course-chat’s 12/10min), token cap from `ld_ai_setting`, model via existing resolver/cost-mode, audited (`trainer_assistant.brief` / `.draft`), no persistence of chat (like course-chat) — persistence happens only when the trainer saves through existing assessment/observation screens.
- **UI:** an “AI assistant” panel inside the trainer’s existing workspace — trainee sheet tabs in `program-evaluations.php` (“Summarize trainee”, “Draft comment from observations”) and a program-level brief button on `program.php`, modeled on the course-chat widget (`elearning-subpage/course.php:361`). Admin keeps the full AI Assistant page for keys/models/settings.
- **Prompts:** add `trainer_brief` / `trainer_draft` builders to `AICoursePrompts`-style versioned code (or finally use `ld_ai_prompt_template`); system prompt must state: advisory draft, cite only supplied evidence, never invent scores/people, treat notes/comments as untrusted data.
- **Cost:** counts against existing monthly/per-job caps concepts — add a per-trainer daily cap setting (new `ld_ai_setting` key, e.g. `trainer_assistant_calls_per_day`) and enforce server-side; `free_only` mode means most usage is $0.

### 5.5 Deterministic-before-AI warning

At-risk learners, skill gaps, response rates, and score trends are already computable in SQL (analytics pages/snapshots). Build those numbers deterministically and let the LLM only **summarize/explain/draft** on top. Never let the model invent the underlying facts — this is both cheaper and matches your evidence policy.

---

## 6. Phased roadmap

| Phase | Work | Why first |
|---|---|---|
| **0 — Fix foundations** | Set `ld_program_participant.completed/completed_at` when assessment completes; decide `ld_evaluation_feedback` (drop table+broken reader, or add writer+`rating` column); fix `AIEvidencePolicy` call sites to pass real age/status | Cheap; unblocks prompts and trust in evidence |
| **1 — Feedback MVP** | §3 schema + `ProgramFeedback` class + learner form + trainer dashboard + completion notification/reminder cron + profile aggregate | Highest value, smallest risk; creates the data AI needs |
| **2 — Observation** | §4.1 schema + class/endpoint + tabs in trainee sheet + shared-with-trainee flow | Evidences assessments; feeds AI drafting |
| **3 — Trainer AI MVP** | §5.4 authorization/context/endpoints/UI; features 1–2 (brief + draft comment) | Needs 1+2 data to be useful; advisory-only |
| **4 — AI follow-through** | Features 3–5 (feedback digest, recommendation drafts with approval, session prep); optional trainee reflection (§4.2) | Only after 1–3 are trusted in daily use |

Testing precedent: mirror `ProgramAssessment` validation tests and the AI scope smoke tests (`tests/http/ai-scope-smoke.php` pattern) — authorization/scope tests are mandatory for every new endpoint (trainer A cannot read trainer B’s cohort; learner denied; min-n suppression enforced).

---

## 7. Decisions needed before building

1. **Feedback anonymity:** confidential-with-min-n (recommended) vs fully anonymous vs identified-and-visible-to-trainer?
2. **Per-trainer scoring:** overall program score only, or one score per assigned trainer (§3.1 child table)?
3. **Trainee visibility:** may trainees see their trainer assessments / shared observations? (Today: no.) Recommended: shared observations yes; assessment scores after program close, with trainer note — needs HR policy.
4. **Feedback trigger:** on final assessment completion (recommended), program `ends_at`, or per-session pulse as well?
5. **Observation sharing default:** `trainer_only` (recommended) vs always shared?
6. **AI rollout:** keep `free_only` cost mode? Per-trainer daily cap? Which feature first — brief (read-only, safest) or draft-comment (inside assessment flow)?
7. **`ld_evaluation_feedback`:** drop it, or repurpose as instructor comments on course evaluations (with writer + reader fix)?

---

## 8. Key file index

| Area | Files |
|---|---|
| Trainer→trainee | `classes/programassessment.php`, `pages/instructor/training-subpage/program-evaluations.php`, `.../ajax/save-program-assessment.php`, `Program::canEvaluate/getParticipants` in `classes/program.php` |
| Trainee→course | `classes/rating.php`, `pages/learner/catalog-subpage/ajax/engagement/rate-course.php`, `pages/instructor/profile.php` |
| Broken feedback | `pages/learner/result-subpage/ajax/get-evaluation-feedback.php` (reader only; selects non-existent `rating`) |
| AI core | `classes/AI*.php`, `classes/OpenRouterClient.php`, `pages/admin/ai-assistant.php`, `pages/admin/ai-assistant/ajax/*` (`_bootstrap.php` gate), course-chat widget in `pages/instructor/elearning-subpage/course.php` |
| AI governance | `.planning/phases/01-ai-foundations-and-grounded-context/01-AI-SPEC.md`, `classes/AIEvidencePolicy.php`, `classes/AIAuthorization.php`, `classes/AIAudit.php` |
| Analytics/snapshots | `pages/instructor/analytics.php`, `progress-dashboard.php`, `cron/materialize-*-snapshots.php` |
| Notifications | `classes/user.php::createNotification()`, `cron/send-video-conference-reminders.php` |
