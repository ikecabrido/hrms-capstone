# Coding Conventions

**Analysis Date:** 2026-11-26

## Naming Patterns

**Files:**
- PHP entry pages use kebab-case or plain descriptive names; nested AJAX handlers are generally kebab-case, for example `modules/learning/pages/learner/catalog-subpage/ajax/progress/mark-lesson-complete.php`.
- Domain classes use PascalCase, for example `AICourseGenerator`, `AICourseWriter`, `OpenRouterClient`, `AIAudit`, and `AIAnalytics` in `modules/learning/classes/`.
- Legacy learning-domain classes use lowercase names with no separator, for example `modules/learning/classes/progress.php`, `course.php`, and `enrollment.php`.
- JavaScript files use kebab-case, for example `modules/learning/js/admin/ai-assistant.js`.

**Functions and methods:**
- PHP functions and methods predominantly use lowerCamelCase, for example `getToken()`, `requireValid()`, `createJob()`, `testConnection()`, and `markComplete()` in `modules/learning/classes/CSRF.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/OpenRouterClient.php`, and `modules/learning/classes/progress.php`.
- A few procedural top-level helpers use lowerCamelCase; guard and bootstrap files expose only the variables/functions needed by their endpoints.

**Variables:**
- Local PHP variables use lowerCamelCase for modern and Learning AI code (`$courseId`, `$employeeId`, `$contextResult`) and snake_case appears in SQL column names and some legacy/session keys (`$learning_role`, `$_SESSION['employee_id']`).
- Constants use `UPPER_SNAKE_CASE` or PHP class constants, for example `MAX_ATTEMPTS` in `auth/login.php` and `AICourseJobStore::NOW` in `modules/learning/classes/AICourseJobStore.php`.

**Types:**
- One main class per file is the common pattern for named domain services.
- Modern Learning AI code uses typed properties, typed parameters, return type declarations, PHPDoc array shapes, and `Throwable` catches.
- Legacy classes mix dynamic arrays and typed PDO methods; do not assume strict typing when modifying older files.

## Code Style

**Formatting:**
- No repository formatter or `.editorconfig` is configured.
- PHP files commonly use four-space indentation, aligned assignments, and a mix of one-line and expanded SQL strings.
- Modern AI code uses descriptive block comments and section comments, for example `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseWriter.php`, and `modules/learning/classes/OpenRouterClient.php`.
- HTML/PHP templates use short echo tags for escaped output, for example `modules/learning/pages/admin/ai-assistant.php`.

**Linting:**
- No ESLint, PHP_CodeSniffer, PHP-CS-Fixer, or PHPStan configuration is detected.
- Verification is primarily syntax checking plus manual browser/API smoke checks.

## Import Organization

**Order:**
1. Session setup and HTTP headers.
2. `require_once` or `include` database/config dependencies.
3. Request-method and authorization checks.
4. Input validation.
5. Database or service operations.
6. JSON/redirect response and `exit`.

**Pattern:**
- Relative entry files often use `dirname(__FILE__, N)` or `dirname(__DIR__, N)` to reach shared classes and `database/db.php`; preserve the exact depth because files are nested deeply.
- The AI subsystem centralizes dependencies in `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`, which sets JSON headers, starts the session, loads role/database/CSRF/audit/key/model classes, validates the schema, and returns `{pdo, employeeId, audit}`.
- Modern classes use `require_once` for tightly coupled collaborators rather than namespace autoloading.

**Path Aliases:**
- No Composer/PHP namespace autoloader or configured aliases are detected.
- Web paths and include paths are file-layout-relative; the root guard and login use absolute `/auth/...` and `/index.php` routes.

## Error Handling

**Patterns:**
- AJAX endpoints return JSON with `success` and `message`/`error`, set an HTTP status, and exit.
- `aiEndpointJson()` and `aiEndpointError()` in `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` centralize Learning AI JSON responses and use `never` return types.
- Catch blocks use `Throwable` for modern AI and integration code; legacy endpoints commonly catch `Exception` or `Throwable`.
- Public service methods return structured result arrays containing `success`, `message`, optional `http_status`, and sometimes domain data instead of throwing.
- Provider and database errors are translated to user-safe messages. Internal details should be logged or audited without leaking keys or raw response bodies.
- The database constructor currently calls `die()` on connection failure in `database/db.php`, while endpoint code generally converts service failures into JSON status responses.

**Security and secret handling:**
- Learning AI API keys are encrypted through `AISecretBox` and `AIApiKeyStore`; `AIApiKeyStore::activePlaintext()` is the server-only decryption boundary. Public key listings return fingerprints and last-four values, never plaintext.
- `AIAudit` explicitly excludes provider secrets, ciphertext, nonces, and raw request bodies from metadata in `modules/learning/classes/AIAudit.php`.
- `database/db.php` supports `db_config.php` and `DB_*` environment variables and falls back to local defaults; credential files and AI secret files are gitignored by `.gitignore`.
- Do not log passwords, API keys, key ciphertext, nonces, or provider prompt/context bodies.

## CSRF and Session

**Session start:**
- Entry points call `session_start()` directly or only when `session_status() === PHP_SESSION_NONE`.
- Login success uses `session_regenerate_id(true)` in `modules/learning/login.php`; the global login in `auth/login.php` should follow the same hardening pattern for new code.
- Session timeout in `auth/session.php` is 30 minutes and refreshed by `last_activity`.
- Learning session entrypoints verify session registration with `UserSession` in `modules/learning/index.php`; signed-out sessions are destroyed best-effort.

**Session values:**
- Core identity keys include `employee_id`, `role`/`role_id`, `role_name`, `department_id`, `department_name`, `employee_name`, and `last_activity`.
- Role checks exist in `auth/guard.php`, `auth/session.php`, `LearningRole`, and the Learning AI `_bootstrap.php`.
- Sensitive authorization must use database-backed role resolution or existing role/session checks; UI visibility alone is not authorization.

**CSRF:**
- `modules/learning/classes/CSRF.php` generates a 32-byte token with `random_bytes()`, stores it in the session, validates with `hash_equals()`, and accepts the token from `HTTP_X_CSRF_TOKEN`, POST `csrf_token`, or GET `csrf_token`.
- `CSRF::requireValid()` is the preferred guard for POST-only Learning AI and other state-changing AJAX endpoints.
- `modules/learning/index.php` exposes `window.CSRF_TOKEN` and `meta[name="csrf-token"]`; AJAX code such as `modules/learning/js/admin/ai-assistant.js` appends `csrf_token` to `FormData`.
- Hidden form fields are rendered with `CSRF::field()` for HTML mutations; POST endpoints should call `requireValid()` or `validate()` before writes.
- CSRF coverage is uneven outside the Learning AI subsystem. Before modifying legacy AJAX, search the handler for an existing CSRF check and add one unless the handler is intentionally read-only.

**Security headers and method checks:**
- Modern Learning AI endpoints set `application/json`, `no-store`, `nosniff`, and `X-Content-Type-Options`.
- State-changing endpoints must begin with POST-only checks. Read endpoints must reject non-GET methods.
- AI endpoint JSON should use the `aiEndpointJson()/aiEndpointError()` helpers to keep status codes and payload shape consistent.

## Transaction Patterns

**Short transactions:**
- PDO `beginTransaction()`, `commit()`, `rollBack()`, and `inTransaction()` are the standard patterns.
- Mutating endpoints wrap their full database unit of work and roll back on `Throwable`; examples include `modules/learning/pages/admin/ajax/save-kt-plan.php`, `modules/learning/pages/admin/ajax/import-ld-data.php`, and `modules/learning/classes/course.php`.
- Use named/row locks only where concurrency requires it: `FOR UPDATE` appears in `AICourseWriter` and learning-path responders, and `GET_LOCK()` guards AI job creation.
- Provider calls must occur outside transactions. `AICourseJobStore` and `AICourseGenerator` reserve a step in a short transaction, release it, call OpenRouter, then persist the result in another short transaction.
- `AICourseWriter::apply()` locks the job row, validates the ready blueprint, creates the course graph, and commits once; repeated apply returns the existing course ID.
- `AIApiKeyStore` and `AIAdminSettings` commit audit/key or settings changes in the same transaction as the configuration update.

## Logging

**Framework:** Native PHP `error_log()` plus database-backed `AIAudit`.

**Patterns:**
- Best-effort failures should be logged or converted to non-blocking fallback values, as in session tracking and display preferences in `modules/learning/index.php`.
- `AIAudit` stores employee, action, entity, display-safe metadata, IP address, and timestamp for configuration and AI operations.
- Provider client audit metadata is limited to success, model, HTTP status, latency, and token counts.
- Do not expose exception messages for production-facing authentication or provider failures; user-safe JSON is preferred.

## Comments

**When to Comment:**
- Document concurrency, transaction boundaries, provider-call boundaries, secret handling, and security invariants.
- Use comments to explain why a fallback or retry exists; avoid restating trivial code.
- Modern AI classes contain substantial top-of-file and inline comments for staged behavior and bounded operations.

**JSDoc/TSDoc:**
- PHPDoc is used for array shapes and return contracts, especially in AI service classes.
- JavaScript has no formal JSDoc requirement and is largely procedural.

## Module Design

**Exports:**
- PHP uses classes for reusable domain behavior and procedural files for pages/AJAX handlers.
- Keep provider clients, key storage, audit, settings, and course generation separate as in `modules/learning/classes/`.

**Barrel Files:**
- No barrel/autoloader pattern is detected. `_bootstrap.php` serves as an explicit endpoint dependency bundle for the AI API area, not a general barrel.

---

*Convention analysis: 2026-11-26*
