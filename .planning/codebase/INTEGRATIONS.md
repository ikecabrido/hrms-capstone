# External Integrations

**Analysis Date:** 2026-11-26

## APIs & External Services

**AI Provider:**
- OpenRouter - Provides chat-completion models for course-assistant and AI course-authoring features.
  - SDK/Client: Custom PHP `cURL` client in `modules/learning/classes/OpenRouterClient.php`; no provider SDK dependency.
  - Base URL: `https://openrouter.ai/api/v1`, validated and pinned by `modules/learning/classes/AIConfig.php`.
  - API call: `POST /chat/completions` with bearer-key authorization.
  - Model catalog sync: implemented through `modules/learning/classes/AIModelCatalog.php` and `modules/learning/pages/admin/ai-assistant/ajax/sync-models.php`.
  - Auth: A selected `sk-or-*` key is encrypted in `ld_ai_api_key`; the plain key is decrypted only in server memory for provider calls.

**CDN/Browser Libraries:**
- cdnjs - Font Awesome CSS/JavaScript assets.
- Google Fonts - Inter/Sora font families.
- cdn.quilljs.com - Quill rich-text editor assets.
- cdnjs - html2canvas and jsPDF for page/export output.

**Video:**
- YouTube - Embedded lesson playback through `https://www.youtube.com/embed/<id>` in `modules/learning/pages/learner/study-subpage/lesson.php`.
- Configured meeting links - The application stores and presents video conference URLs; no dedicated meeting provider SDK is detected.

**Provider API Details:**
- OpenRouter requests carry `Authorization: Bearer <key>`, `Content-Type: application/json`, `Accept: application/json`, `HTTP-Referer`, and `X-Title: Learning AI Course Assistant`.
- TLS verification is enabled for cURL (`CURLOPT_SSL_VERIFYPEER` and host verification).
- The client supports bounded retries, provider status handling, JSON-schema fallback to `json_object`, output/token limits, and configured timeouts.
- Active model selection, cost mode, default model, fallback model, and prices come from `ld_ai_model`, `ld_ai_setting`, and `AIConfig`.
- Free/paid behavior is enforced by `free_only`, `paid_only`, or `mixed` cost mode.

## Cross-Module HRMS APIs

**Inbound APIs:**
- `modules/learning/api/inbound/receive-employee-profile.php` - Employee profile and learning history/profile data for Employee Management.
- `modules/learning/api/inbound/receive-appraisal-data.php` - Appraisal data for recommendations and learning planning.
- `modules/learning/api/inbound/receive-job-test-result.php` - Job test outcomes.
- `modules/learning/api/inbound/receive-recognition-eligibility.php` - Recognition eligibility events.
- `modules/learning/api/inbound/receive-workforce-notification.php` - Workforce notifications and recipient resolution.

**Outbound APIs:**
- `modules/learning/api/outbound/get-attendance-data.php` - Conference attendance data for Time & Attendance.
- `modules/learning/api/outbound/get-compliance-training-log.php` - Compliance training records.
- `modules/learning/api/outbound/get-learning-performance.php` - Learning performance metrics.
- `modules/learning/api/outbound/get-training-completion.php` - Training completion records.
- `modules/learning/api/outbound/get-workforce-analytics.php` - Workforce analytics.

**Cross-module auth:**
- `modules/learning/classes/apiauth.php` implements shared API-key auth for these endpoints.
- Keys are read from `ld_api_key` using module name and key; active status is required.
- `ApiAuth::extractKey()` accepts `X-API-Key`, bearer authorization, or legacy query/body `api_key`.
- Integration calls are recorded in `ld_integration_log`; inbound idempotency uses `ld_integration_event` through `modules/learning/classes/integrationlog.php`.

## Data Storage

**Databases:**
- MariaDB/MySQL 10.4 - Shared HRMS database.
  - Connection: `database/db.php`; optional `db_config.php`, then `DB_*` environment variables.
  - Client: PHP PDO with named prepared statements.
  - Primary local database default: `payr_bcp`; this is a development fallback in `database/db.php`.
- Legacy/demo database: `database/db2.php` connects to `demo` using `Database2`; it is separate from the primary `Database` path.

**File Storage:**
- Local filesystem uploads under `modules/learning/uploads/`.
- Profile photos are stored under `modules/learning/uploads/profile-photos/`.
- SQL database exports/backups are implemented in `modules/learning/pages/admin/` and `modules/learning/cron/`.

**Caching:**
- No Redis/Memcached integration detected.
- Short-lived PHP session storage and database-backed AI/model/job state are used instead.

## Authentication & Identity

**Auth Provider:**
- Custom session authentication - No external identity provider or OAuth integration detected.
  - Login implementation: `auth/login.php`.
  - Credentials: `user_account.password` and `password_verify()`; employee, role, and department are loaded from HR tables.
  - Session fields: `employee_id`, `role`, `role_name`, `department_id`, `department_name`, and `last_activity`.
  - Login throttling: 3 failed attempts per IP/employee key with a 60-second session lockout window.

**Session protection:**
- `auth/session.php` and `auth/guard.php` start sessions and enforce authentication, 30-minute inactivity, redirects, and API/JSON unauthorized responses.
- CSRF: `modules/learning/classes/CSRF.php` generates a session token and validates `X-CSRF-Token`, POST `csrf_token`, or query `csrf_token`.
- Learning role authorization: `modules/learning/classes/LearningRole.php` resolves `admin` or `instructor` status and is used by the AI endpoint bootstrap.

**AI endpoint authorization:**
- `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` requires a logged-in session and validates role/admin access.
- The course-chat endpoint allows instructors explicitly via `AI_ENDPOINT_ALLOW_INSTRUCTOR`.
- Administrative configuration endpoints require the admin role.
- State-changing AI endpoints call `CSRF::requireValid()`.

## AI Integration

**Assistant UI:**
- `modules/learning/pages/admin/ai-assistant.php` is the admin AI dashboard and setup/configuration shell.
- `modules/learning/js/course-ai-chat.js` sends course context and recent chat history to the course-chat AJAX endpoint.
- `modules/learning/js/admin/ai-assistant.js` manages admin controls for keys, models, settings, jobs, and audits.

**Chat flow:**
- The browser POSTs JSON to `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php` with same-origin credentials.
- The endpoint validates JSON size, question length, course/module context, history limits, CSRF, role, and schema readiness.
- Chat is non-persistent: only the last eight browser-side history entries are sent; session state stores only a 12-request/10-minute rate limit.
- `OpenRouterClient::chat()` selects an allowed model and active encrypted key, sends the chat payload over cURL, and returns only normalized content/usage/provider status.

**AI configuration:**
- `modules/learning/classes/AIConfig.php` defines provider defaults and required tables.
- `modules/learning/classes/AIAdminSettings.php` validates mutable settings.
- `modules/learning/classes/AIApiKeyStore.php` manages key lifecycle.
- `modules/learning/classes/AISecretBox.php` uses AES-256-GCM plus a master key.
- `modules/learning/classes/AIModelCatalog.php` synchronizes model catalog data.
- `modules/learning/classes/AICourseGenerator.php`, `AIAuthoring.php`, `AICourseWriter.php`, and `AICourseJobStore.php` implement generation/job workflows.
- AI actions are auditable through `ld_ai_audit_log` and `modules/learning/classes/AIAudit.php`.

**Secrets:**
- AI master key: environment `LD_AI_MASTER_KEY`, `LD_AI_MASTER_KEY_FILE`, or external `LD_AI_CONFIG_FILE` array.
- OpenRouter provider keys are not stored plaintext; they are encrypted in `ld_ai_api_key.key_ciphertext` and have separate nonce/fingerprint/last4 columns.
- Database credentials are resolved from `db_config.php`, `DB_*` environment variables, or local defaults rather than framework secret stores.

## Monitoring & Observability

**Error Tracking:**
- No Sentry, Application Insights, Datadog, or other external error-tracking service detected.

**Logs:**
- PHP error logs are used for integration and application failures.
- `ld_integration_log` records cross-module API calls.
- `ld_ai_audit_log` records AI administration, key, model, job, and chat activity.
- Cron scripts maintain local log files under `modules/learning/cron/`.
- SQL audit and snapshot workflows are available in `modules/learning/audit-system.php` and database export pages.

## CI/CD & Deployment

**Hosting:**
- XAMPP/Apache local deployment.
- No cloud hosting provider or deployment manifest detected.

**CI Pipeline:**
- No CI workflow/configuration detected under the repository root.

**Deployment configuration:**
- SQL schema snapshots and update SQL files provide database deployment.
- Cron PHP scripts provide scheduled backup, notification, and snapshot operations.
- Provider secrets should be supplied as server environment values or an external PHP config file.

## Environment Configuration

**Required database variables:**
- `DB_HOST`
- `DB_PORT` (optional fallback is `3306`)
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

**AI environment variables:**
- `LD_AI_MASTER_KEY` or `LD_AI_MASTER_KEY_FILE`
- Optional `LD_AI_CONFIG_FILE`
- Optional generic `LD_AI_*` overrides such cataloged by `AIConfig::value()`, including provider, base URL, model, cost mode, timeout/retry, and budget settings.

**Secrets location:**
- Database credentials: project or parent `db_config.php`, or server `DB_*` variables.
- AI master key: environment or external key/config file, never the database.
- OpenRouter key: encrypted database row with server-only decryption.
- No `.env` usage is detected.

## Webhooks & Callbacks

**Incoming:**
- Cross-module HTTP POST/GET endpoints under `modules/learning/api/inbound/`.
- These endpoints use API-key authentication and integration logging rather than signed webhook secrets.

**Outgoing:**
- OpenRouter HTTP chat-completion API calls.
- No registered outgoing webhook delivery system detected.

---

*Integration audit: 2026-11-26*
