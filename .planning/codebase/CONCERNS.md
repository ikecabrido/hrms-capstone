# Codebase Concerns

**Analysis Date:** 2026-11-26

## Priority Summary

1. **Critical — Remove and rotate hard-coded web-backup credentials and prevent backup exposure.** `modules/learning/cron/backup-database.php`
2. **Critical — Enforce AI and cross-module authorization at every object boundary.** `modules/learning/pages/admin/ai-assistant/ajax/job.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/APIAuth.php`
3. **High — Add isolated AI prompt/audit retention and provenance controls.** `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/AIAudit.php`, `modules/learning/classes/AICourseContext.php`
4. **High — Add a real recoverable job worker and duplicate-cost protections.** `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/OpenRouterClient.php`
5. **High — Close cross-module API replay, payload-validation, and audit gaps.** `modules/learning/api/inbound/receive-appraisal-data.php`, `modules/learning/classes/integrationlog.php`
6. **High — Strengthen stale/evidence and generated-recommendation controls.** `modules/learning/classes/AICourseContext.php`, `modules/learning/cron/materialize-skill-snapshots.php`, `modules/learning/api/inbound/receive-appraisal-data.php`

## Security Considerations

**Hard-coded web backup secret and exposed backup storage**
- Risk: `modules/learning/cron/backup-database.php` contains a static browser-trigger secret and can create full SQL dumps when the URL is guessed or obtained. It stores dumps under `modules/learning/cron/backups/`, which may be directly readable over HTTP unless the web server is explicitly hardened. Dumps can contain employee, account, integration-key, and AI-key-encrypted data.
- Files: `modules/learning/cron/backup-database.php`, `modules/learning/cron/restore-database.php`
- Current mitigation: The CLI is preferred, and the restore script refuses browser execution; backup retention is limited to 30 files.
- Recommendations: Move the backup secret to a server-side secret source or remove web triggering, return no backup listing or database dump URL to the browser, place backups outside the document root, restrict directory permissions, rotate an exposed secret, and require MFA/admin plus audit for restore. Do not commit backup SQL files or credentials.

**Cross-module API keys are long-lived shared secrets**
- Risk: `modules/learning/classes/apiauth.php` accepts keys from headers, query parameters, or POST bodies. Query/body use exposes secrets in URLs, proxies, access logs, or application logs. Verification compares a provider-supplied key directly to `ld_api_key.api_key`; it does not appear to support rotation by key identifier, hashing, per-key rate limits, or scoped expiries.
- Files: `modules/learning/classes/apiauth.php`, `modules/learning/api/inbound/receive-appraisal-data.php`, `modules/learning/api/outbound/get-workforce-analytics.php`
- Current mitigation: Module name and active-status checks are centralized, and most endpoints use POST/GET method guards.
- Recommendations: Header-only bearer/API-key transport, store one-way hashes, add key issuance/rotation/revoke metadata, enforce expiry and request limits, and bind keys to module plus source network or signed request identity. Log only key IDs/fingerprints.

**Database credential failure details are exposed**
- Risk: `database/db.php` calls `die()` with the PDO exception text and a credentials-source label. Depending on MySQL configuration, this can expose DSN, username, host, or detailed authentication context to a browser.
- Files: `database/db.php`
- Current mitigation: Credentials can come from `db_config.php` outside the project or DB environment variables; local defaults only apply in development.
- Recommendations: Return a generic 500 response, log full details only on the server, and disable display of PHP errors in production. Add startup configuration validation rather than silently falling back to local database defaults.

**Session and browser security are only partially centralized**
- Risk: `auth/login.php`, `auth/guard.php`, `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`, and `modules/learning/classes/CSRF.php` establish session and CSRF behavior, but secure session flags, SameSite, cookie regeneration, idle timeout, and central security headers are not visible in one enforced bootstrap.
- Files: `auth/login.php`, `auth/guard.php`, `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`, `modules/learning/classes/CSRF.php`
- Current mitigation: CSRF validation is called for AI state-changing endpoints and AI responses set `nosniff`/`no-store`.
- Recommendations: Configure `session_set_cookie_params()` and `session_regenerate_id(true)` after login, add a server-wide CSP/HSTS/X-Frame-Options/Referrer-Policy policy, and enforce CSRF on all state-changing Learning POST endpoints, not only AI endpoints.

## Authorization & Data Isolation

**AI jobs are not scoped to the creating employee**
- Risk: `AICourseGenerator::listJobs()` and `AICourseJobStore::listJobs()` query all recent jobs with no `created_by` predicate. `job.php` also accepts arbitrary job IDs for get, approve, advance, retry, cancel, and apply. Because `_bootstrap.php` allows every admin, a compromised or misused admin can read or alter another admin's context, course draft, and learner evidence.
- Files: `modules/learning/pages/admin/ai-assistant/ajax/job.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`
- Impact: Cross-admin data disclosure and unauthorized course application or cancellation.
- Fix approach: Add `created_by` ownership checks or explicit delegation policy, verify ownership before every job method, and filter list/export endpoints to authorized rows. Add trainer/course-owner/learner object-level authorization rather than only role checks.

**Trainee and course context is selectable by authorized role but lacks department/scope enforcement**
- Risk: `AICourseContext::searchTrainees()` and `build()` accept arbitrary active employee IDs and expose names, department, position, course status, quiz performance, and assessments. The bootstrap permits admins and optionally trainers, but no department, direct-report, assigned-trainee, or course ownership scope is checked.
- Files: `modules/learning/classes/AICourseContext.php`, `modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php`, `modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php`
- Impact: An instructor or admin UI misuse could access trainee evidence outside operational responsibility.
- Fix approach: Centralize scope policy and add owner/department/assignment predicates to search and build queries. Keep employee identifiers out of prompt-safe context, but retain server-side authorization.

**Trainer access is configurable but role resolution combines several weak heuristics**
- Risk: `LearningRole::resolveWithAssignment()` falls back to hard-coded employee IDs, role IDs, role names, and department names. The AI bootstrap then allows instructors via a constant plus setting. A renamed department or role, stale assignment, or hard-coded ID mismatch can grant or deny access incorrectly.
- Files: `modules/learning/classes/LearningRole.php`, `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`
- Impact: Authorization drift and inconsistent AI access versus the rest of Learning.
- Fix approach: Use `ld_user_role.learning_role` as the authoritative assignment and remove hard-coded IDs/department/name fallbacks for privileged access. Add negative tests for inactive users and unassigned instructors.

**Cross-module inbound processing trusts supplied employee and external-reference identifiers**
- Risk: Inbound endpoints use module API keys but do not appear to enforce a cryptographic shared-request signature, timestamp, replay window, or source identity beyond the static key. `receive-appraisal-data.php` treats approved status plus payload IDs as sufficient to invite courses and create recommendations.
- Files: `modules/learning/api/inbound/receive-appraisal-data.php`, `modules/learning/api/inbound/receive-job-test-result.php`, `modules/learning/api/inbound/receive-workforce-notification.php`, `modules/learning/classes/apiauth.php`
- Impact: Replay or sender compromise can create courses, enrollments, or recommendation records for arbitrary employee IDs.
- Fix approach: Add timestamp/nonces/signatures, transactionally validate employee existence and target tenancy, and extend idempotency checks to authenticated source and complete payload hash.

## Provider Key Handling

**Master-key availability is a single point of failure**
- Risk: `AISecretBox::configuredMasterKey()` reads a base64/hex/raw master key or file through `AIConfig::localConfig()`. Changing or losing `LD_AI_MASTER_KEY` or the master-key file makes every stored provider key undecryptable, and rotating the key has no re-encryption workflow.
- Files: `modules/learning/classes/AISecretBox.php`, `modules/learning/classes/AIConfig.php`, `modules/learning/classes/AIApiKeyStore.php`
- Impact: AI generation and key testing fail after server replacement or restore unless the exact master key is restored.
- Fix approach: Document and automate master-key backup outside SQL dumps, add key-rotation/re-encryption tooling, and alert when active ciphertext cannot decrypt. Never copy provider keys or master-key material into database backups, repository config, or support bundles.

**Provider key ciphertext is committed in repository database dumps**
- Risk: `ld_database_2026-10-27_183230.sql` contains a real-looking active `ld_ai_api_key` row with ciphertext and nonce, so importing the dump will restore a key record that only works with a matching historical master key.
- Files: `ld_database_2026-10-27_183230.sql`, `ld_schema_2026-10-27_185738.sql`
- Current mitigation: The dump stores no plaintext provider key, and `AIApiKeyStore::listKeys()` excludes ciphertext by selecting metadata only.
- Recommendations: Rotate the provider key represented by the dump, remove production-like data from Git, and ensure database exports for migration exclude `ld_ai_api_key`, or at least have automated master-key mismatch handling.

**Key use and test audit metadata is incomplete**
- Risk: AI job and chat calls can return usage and HTTP status, but provider key usage does not consistently record key ID or fallback-model details. `AIAudit` is append-only only at application level; there is no tamper-evident retention or export control.
- Files: `modules/learning/classes/AIAudit.php`, `modules/learning/classes/AIApiKeyStore.php`, `modules/learning/classes/OpenRouterClient.php`
- Impact: Incident response cannot reliably attribute provider spend or key compromise to a user.
- Fix approach: Record key fingerprint/key ID, model, provider, request outcome, and cost estimate for every generation call; restrict audit export to admins and add retention/legal-hold policy.

## AI Prompt & Context Leakage

**Trainee evidence is persisted with prompts and can be exported or retained**
- Risk: `AICourseJobStore::create()` persists `brief_json` and `context_json` verbatim in `ld_ai_course_job`, including trainee name, department, position, course titles, assessments, and selected skill data. `AICourseJobStore::snapshot()` exposes this context to the AI UI, and job export does not appear to enforce a separate data-classification policy.
- Files: `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/pages/admin/ai-assistant/ajax/export-jobs.php`
- Impact: AI evidence may persist beyond operational need and may leak in backups or job exports.
- Fix approach: Store only a privacy-minimized context or encrypted prompt payload, avoid names from prompt context, add per-job retention purge, and strip prompt/context from CSV exports and logs.

**Chat history is client supplied and non-persistent, but is sent with course context**
- Risk: `course-chat.php` trusts the browser-supplied history and course object; it does not cryptographically bind history to a course job or server-owned context, and sends it to OpenRouter with a 12-message/session limit. Session-derived rate limiting is not distributed and resets if sessions rotate or deployment changes.
- Files: `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php`, `modules/learning/classes/OpenRouterClient.php`
- Impact: A caller can inflate cost or create misleading context within chat limits, and chat data may leave the region through the provider.
- Fix approach: Use server-owned course context for course chat, cap character and provider costs server-side, enforce distributed rate limits, and document third-party retention/privacy terms.

**Raw prompt and response bodies are not in normal audit metadata, while provider calls include personal evidence**
- Risk: The audit and analytics code deliberately omit prompt/context bodies, but the database job-step tables store request/response JSON. `AIAudit::log()` also captures IP and metadata only. There is no scheduled purge visible for AI jobs despite a configured 90-day setting.
- Files: `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/AIAudit.php`, `modules/learning/classes/AIConfig.php`
- Impact: Sensitive prompt context can survive indefinitely; audit attribution is present but not complete.
- Fix approach: Implement the configured retention policy, separate prompt retention from audit retention, and use provider redaction settings plus a DLP scan before outbound context creation.

## Course-Generation Correctness

**Generated content is assembled without a second domain-expert verification**
- Risk: `AICourseBlueprint::quality()` performs structural and skill/link checks, and `AICourseWriter` writes fallback/default values for missing or malformed fields, but no independent rubric verifies correctness, safety, accreditation, or answer uniqueness.
- Files: `modules/learning/classes/AICourseBlueprint.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseWriter.php`
- Impact: Plausible but technically wrong course lessons or quiz answers can be published as a learning course.
- Fix approach: Require explicit trainer approval of every generated outline and assessment, add human sign-off state, and run deterministic validation that at least one option is correct and all referenced skills exist.

**Writer silently coerces malformed AI output**
- Risk: `AICourseWriter::insertLesson()`, `insertQuiz()`, `insertEvaluation()`, and `insertQuestions()` normalize titles and bounds. They skip empty questions/options and unknown question types. This can reduce question count or create a quiz/evaluation with fewer questions than the blueprint promised without blocking apply.
- Files: `modules/learning/classes/AICourseWriter.php`, `modules/learning/classes/AICoursePrompts.php`
- Impact: Course count and prompt contracts can drift: `max_attempts`, passing score, durations, question counts, and answer keys may differ from the reviewed blueprint.
- Fix approach: Fail apply atomically if required question/option counts or exact answer-key invariants fail; do not silently downgrade; show a preview diff and final counts before write.

**Quality check is local and does not prove provider output freshness**
- Risk: The course can use snapshot, live, or limited evidence. `AICourseContext` warns that snapshot data older than 30 days is stale, but course creation can proceed anyway. Live skill evidence may also be incomplete due to missing course/module skill mappings.
- Files: `modules/learning/classes/AICourseContext.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseBlueprint.php`
- Impact: Generated recommendations may be based on outdated progress or limited evidence.
- Fix approach: Make stale/limited evidence an explicit opt-in approval, store evidence source/date in the job, and block applying a course when critical evidence is absent.

## Job Recovery & Concurrency

**Generation is HTTP-request driven, not a durable worker**
- Risk: `createJob()` calls `advance()` synchronously, and `advance()` marks a step `running`, releases the DB transaction, then waits for the provider. Browser disconnect, PHP timeout, or process restart leaves `running` state until stale detection on another advance; stale threshold is timeout-derived and may be 120–630 seconds.
- Files: `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/pages/admin/ai-assistant/ajax/job.php`
- Impact: Users see stuck jobs, duplicate advance requests can overlap, and generation only continues when the user acts.
- Fix approach: Move generation to a CLI/queue worker with leases and heartbeats, use provider job or step idempotency keys, and return immediately after job creation. Add a scheduler/recovery cron that marks stale jobs and resumes safely.

**Retry behavior resets only the latest failed step**
- Risk: `retry()` puts only the latest failed step back to pending and resets its usage fields. Earlier successful steps remain, while `advance()` continues the pending step. Provider retries are also separate from persisted job attempt counts.
- Files: `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/OpenRouterClient.php`
- Impact: Partial external/provider charges or ambiguous duplicate output are possible after provider retries or process interruption.
- Fix approach: Add a generation revision/idempotency key per step, retain prior attempts separately, and define whether retry reruns one step or restarts the full job revision.

**No scheduled stale-job or retention worker**
- Risk: Stale steps are recovered only in `advance()`/`cancel()` and no scheduled job exists for stale recovery or deleting jobs older than `job_retention_days`.
- Files: `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AIConfig.php`, `modules/learning/cron/`
- Impact: Running jobs remain stuck; sensitive contexts and provider responses persist indefinitely.
- Fix approach: Add a bounded cron worker for stale/recovery and a separate retention cron that deletes old terminal jobs and cascades their step records.

## Cost Caps & Provider Spend

**Estimated cost can differ from actual provider billing**
- Risk: `AICourseJobStore::costForUsage()` multiplies catalog prompt/completion prices by reported token usage. `preflight()` estimates prompt cost as characters/4 and completion as configured max tokens. Provider actual usage, cached tokens, model routing, model catalog updates, or provider billing can differ.
- Files: `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AIModelCatalog.php`
- Impact: Monthly/per-job caps may not prevent overspend, and analytics may undercount actual spend.
- Fix approach: Store actual usage from provider responses, reconcile OpenRouter billing data if available, and use hard pre-authorized budgets in addition to estimated caps. Freeze model pricing for active jobs.

**Chat cost and cross-job spend lack a shared ledger**
- Risk: Course chat has a per-session limit but is not counted toward monthly/per-job caps or a daily per-admin chat limit. Job caps do not cover chat calls.
- Files: `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php`, `modules/learning/classes/OpenRouterClient.php`, `modules/learning/classes/AICourseGenerator.php`
- Impact: A chat loop or repeated connection/model tests can bypass the generation budget controls.
- Fix approach: Put chat, key tests, model tests, and course jobs behind one cost and quota ledger keyed to admin/user/provider key.

**Config limits are configurable by admin without provider-side alerts**
- Risk: `AIAdminSettings` permits budgets up to broad maxima and chat/model/key test operations do not all share a circuit breaker. There is no notification when 80/90/100 percent of monthly budget is reached.
- Files: `modules/learning/classes/AIAdminSettings.php`, `modules/learning/classes/AIConfig.php`, `modules/learning/classes/AIAnalytics.php`
- Impact: Cost exposure continues between threshold checks and no early warning reaches operators.
- Fix approach: Add alert thresholds, read-only kill switch, provider quota/balance polling, and immutable audit of budget setting changes.

## Stale Data & Generated Recommendations

**Inbound recommendations lack external-source freshness metadata**
- Risk: Appraisal and recruitment endpoints process approved/recent payload status but do not appear to retain a source assessment timestamp, source status sequence, or supersession logic. A late old payload could overwrite newer recommendation state.
- Files: `modules/learning/api/inbound/receive-appraisal-data.php`, `modules/learning/api/inbound/receive-job-test-result.php`
- Impact: Auto-enrollment or recommendation trails can be stale or conflict with a later decision.
- Fix approach: Validate source timestamps and status sequencing, add supersession rules, and process recommendation changes transactionally.

**Skill snapshots have a 30-day warning but no freshness blocking**
- Risk: `AICourseContext` marks snapshots older than 30 days but still returns them as evidence, and the snapshot cron can become stale if it stops running.
- Files: `modules/learning/classes/AICourseContext.php`, `modules/learning/cron/materialize-skill-snapshots.php`
- Impact: Course recommendations can rely on old job, engagement, or skill state.
- Fix approach: Store snapshot age/source in the prompt context and require admin acknowledgement or live evidence refresh for stale snapshots.

**Engagement and skill snapshot materialization has no operational health check**
- Risk: `ld_skill_snapshot` and `ld_engagement_snapshot` are dependencies for AI context and workforce analytics, but no alert exists for cron failure or missing days.
- Files: `modules/learning/cron/materialize-skill-snapshots.php`, `modules/learning/cron/materialize-engagement-snapshots.php`, `modules/learning/api/outbound/get-workforce-analytics.php`
- Impact: Calls can silently use rolling windows or fallback context that is incomplete.
- Fix approach: Add cron heartbeat/last-success tables, monitor missing snapshot dates, and expose freshness in API payloads and AI UI warnings.

**Auto-enrollment recommendations are source-to-course heuristic decisions**
- Risk: Appraisal recommendations map by development-area text to courses and invite or mark courses as recommended. Recruitment test results auto-enroll after a passed test when a learning path ID is supplied. These decisions lack a human approval gate and a model/rule version.
- Files: `modules/learning/api/inbound/receive-appraisal-data.php`, `modules/learning/api/inbound/receive-job-test-result.php`, `modules/learning/classes/coursemap.php`, `modules/learning/classes/enrollment.php`
- Impact: Mapping drift can enroll people in incorrect courses and create high-impact training records.
- Fix approach: Version mapping/rule sets, retain source/reason, require approved mapping entries, and support policy rollback plus dry-run preview.

## Audit Gaps

**Integration audit logging does not wrap processing atomically**
- Risk: Inbound endpoints mark duplicate, create enrollment/recommendation rows, and log success or failure across separate operations. `IntegrationLog::markProcessed()` and `logCall()` do not appear to be in the same transaction as recommendation/enrollment writes.
- Files: `modules/learning/classes/integrationlog.php`, `modules/learning/api/inbound/receive-appraisal-data.php`
- Impact: Partial success can be replayed or reported as success/failure inconsistently.
- Fix approach: Use one database transaction for duplicate claim, target writes, and integration audit; persist request hash/status and retry outcome.

**AI audit metadata omits prompt/context provenance and applied course diff**
- Risk: `AIAudit` can log job creation and status, but it does not appear to log the evidence snapshot hash, excluded evidence, selected trainee, provider response hash, or final course diff.
- Files: `modules/learning/classes/AIAudit.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseWriter.php`
- Impact: Reviews cannot establish why a course was generated or what human edits occurred before apply.
- Fix approach: Record evidence-source hash, context date, selected skill IDs, prompt version, model, provider response hash, and applied course diff in append-only audit records.

**Database export/import has privileged destructive operations with limited observability**
- Risk: `apply-ld-schema.php` and `import-ld-data.php` allow schema/data replacement, while backup and restore scripts operate on the full database. Audit logging is not visible for all these actions.
- Files: `modules/learning/pages/admin/ajax/apply-ld-schema.php`, `modules/learning/pages/admin/ajax/import-ld-data.php`, `modules/learning/cron/restore-database.php`, `modules/learning/cron/backup-database.php`
- Impact: Accidental or malicious restore/import can erase AI jobs, integration audit, and employee learning history.
- Fix approach: Require reauthentication/MFA and explicit confirmation, restrict to CLI or two-person approval, add pre/post checksum and snapshot, and audit actor, file hash, row count, and result.

## Operational / Deployment Concerns

**XAMPP/Windows-only assumptions reduce portability**
- Risk: The backup script embeds `C:/xampp/mysql/bin/mysqldump.exe`, and restore expects a Windows/XAMPP layout. Database and backup operations do not use configurable binaries or service abstractions.
- Files: `modules/learning/cron/backup-database.php`, `modules/learning/cron/restore-database.php`, `modules/learning/classes/LearningDatabaseTools.php`
- Impact: Deployment or hosting migration breaks backups and imports.
- Fix approach: Use `MYSQLDUMP_PATH` and DB config outside the webroot, validate binary availability, and test backup/restore in CI-like environment.

**No comprehensive test suite is apparent for provider, authorization, and recovery paths**
- Risk: The codebase contains AI class implementations but no focused test config or test files were found for `_bootstrap.php`, `AICourseGenerator`, `AICourseJobStore`, provider retry, cross-module idempotency, or backup security.
- Files: `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/OpenRouterClient.php`, `modules/learning/pages/admin/ai-assistant/ajax/job.php`
- Impact: Regressions in authorization, cost caps, stale recovery, or course writes can reach production without detection.
- Fix approach: Add PHP unit/integration coverage with injected PDO/provider transports, plus UAT smoke tests for one admin and one trainer, job interruption/retry, and backup/restore.

**Retention setting exists but no implementation is visible**
- Risk: `job_retention_days` is accepted and shown in the AI settings UI, but repository search found no purge of `ld_ai_course_job` or `ld_ai_course_job_step`.
- Files: `modules/learning/classes/AIConfig.php`, `modules/learning/classes/AIAdminSettings.php`, `modules/learning/pages/admin/ai-assistant.php`, `modules/learning/classes/AICourseJobStore.php`
- Impact: The setting is misleading, and sensitive context grows indefinitely.
- Fix approach: Implement scheduled retention deletion and document whether applied courses keep evidence; add count and last-purge metrics to AI analytics.

**Repository contains production-like SQL dumps and local backup artifacts**
- Risk: Root SQL dumps and potential `cron/backups/`, `cron/*.log`, or restore logs are implementation/deployment state that can contain personal or integration data. The hardcoded key and full SQL dumps require Git history and access review.
- Files: `ld_database_2026-10-27_183230.sql`, `ld_schema_2026-10-27_185738.sql`, `modules/learning/cron/backup-database.php`, `modules/learning/cron/restore-database.php`
- Impact: Source control, support archives, and developer machines become copies of sensitive HR data.
- Fix approach: Rotate any provider/cross-module keys represented in repository state, purge production dumps from versioned history where appropriate, add `.gitignore` for backups/logs, and store only schema with synthetic data in the repo.

---

*Concerns audit: 2026-11-26*
