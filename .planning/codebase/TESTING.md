# Testing Patterns

**Analysis Date:** 2026-11-26

## Test Framework

**Runner:**
- No PHPUnit, Pest, Jest, Vitest, Cypress, Playwright, or other test runner configuration is detected.
- No `composer.json`, `package.json`, `phpunit.xml*`, or JavaScript test config is detected.
- No conventional `tests/` or `spec/` directory is detected.

**Assertion Library:**
- No automated assertion library is detected.
- PHP manual smoke checks and browser/API checks are the current verification mechanism.

**Run Commands:**
```bash
# Syntax-check every PHP file
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

```bash
# Syntax-check changed PHP files only
git diff --name-only --diff-filter=ACMRT -- "*.php" | ForEach-Object { php -l $_ }
```

```bash
# Start an existing XAMPP Apache/MySQL environment from Windows
# Use the XAMPP Control Panel or:
& "C:\xampp\xampp_start.exe"
```

```bash
# Open the application in a browser
start http://localhost/hrms-capzy/
```

```bash
# Learning portal entry point
start http://localhost/hrms-capzy/modules/learning/login.php
```

```bash
# Learning AI administration route (login as an admin first)
start http://localhost/hrms-capzy/modules/learning/index.php?page=admin/ai-assistant
```

```bash
# Optional preview shell
start "http://localhost/hrms-capzy/modules/learning/_verify_preview.php?page=admin/analytics&w=390&h=1200"
```

## Test File Organization

**Location:**
- Automated test files are not present.
- Manual preview tooling is limited to `modules/learning/_verify_preview.php`, which embeds `modules/learning/index.php` in an iframe.
- Endpoint names containing `test-*` are live provider operations, not unit tests:
  - `modules/learning/pages/admin/ai-assistant/ajax/test-key.php`
  - `modules/learning/pages/admin/ai-assistant/ajax/test-model.php`

**Naming:**
- No test naming convention exists.
- Provider test endpoints use `test-key.php` and `test-model.php`.

**Structure:**
```text
No automated test suite structure detected.
Manual browser/API verification is spread across page routes and AJAX endpoints.
```

## Test Structure

**Suite Organization:**
- No suites, fixtures, setup hooks, or teardown hooks are implemented.

**Patterns:**
- Learning AI endpoints validate POST method, JSON shape/length, role, schema readiness, and CSRF before provider or database work.
- `_bootstrap.php` is the practical integration boundary for AI endpoints in `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`.
- Provider clients accept transport closures and key providers for deterministic tests in `modules/learning/classes/OpenRouterClient.php`, but no test harness currently invokes them.
- `AICourseGenerator` accepts injected `OpenRouterClient` and `AIAudit` dependencies for testability, but no test suite wires fake implementations today.

**Recommended executable verification sequence:**
1. Run PHP syntax checks over changed files.
2. Import or verify the Learning database schema.
3. Log in with an active admin account.
4. Open the AI Assistant page.
5. Verify key save/test/activate, model sync/test, settings save, trainee search/context, job create/advance/retry/cancel, and apply.
6. Verify learner/instructor/admin role boundaries and invalid-CSRF rejection.

## Mocking

**Framework:** None.

**Patterns:**
- `OpenRouterClient` supports injected `$transport`, `$keyProvider`, `$sleeper`, and `$settings` constructor arguments in `modules/learning/classes/OpenRouterClient.php`.
- Use transport closure responses to represent HTTP status/body/error cases, and key/sleeper closures to avoid real secrets or delays in a future test harness.
- `AICourseGenerator` accepts a fake/mock `OpenRouterClient` and `AIAudit` through its constructor.
- `AICourseWriter` accepts an optional `AIAudit` implementation, and `AIApiKeyStore` accepts an optional `AISecretBox` and `AIAudit`.

**What to Mock:**
- OpenRouter HTTP transport and key resolution.
- Retry timers and retry/status combinations.
- Database result sets only when a real test PDO/fixture database is unavailable.
- Time-sensitive session counters and provider cost/time calculations.

**What NOT to Mock:**
- Real transaction and row-lock behavior for concurrency-critical tests.
- Real encryption/decryption when validating key lifecycle security.
- Authorization and role resolution for security regression tests.

## Fixtures and Factories

**Test Data:**
- SQL schema/data dumps are `ld_schema_2026-10-27_185738.sql` and `ld_database_2026-10-27_183230.sql` at the repository root.
- The admin endpoint `modules/learning/pages/admin/ajax/apply-ld-schema.php` can apply the Learning schema.
- There is no fixture/factory framework for PHP unit tests.

**Location:**
- No dedicated fixture directory is detected.
- Existing database dumps are the only repository-provided seed/import artifacts.

## Coverage

**Requirements:** None enforced.

**View Coverage:**
- No coverage tooling or report command is configured.

## Test Types

**Unit Tests:**
- No automated unit suite is present.
- The strongest unit-test seams are pure normalization/validation methods inside AI classes and injected provider transport/key/sleep dependencies.

**Integration Tests:**
- Manual integration coverage is expected through browser requests and AJAX endpoints.
- AI endpoint integration starts at `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`, then calls `AICourseGenerator`, `AICourseWriter`, `AIApiKeyStore`, `AIModelCatalog`, `AIAnalytics`, or `AIAudit`.
- Database integration is exercised through MySQL/PDO and schema readiness checks.

**E2E Tests:**
- No automated E2E framework is configured.
- Manual browser flows cover login, navigation, CSRF-protected mutations, provider operations, and job application.

## Learning AI Test Coverage

**AICourseGenerator:**
- Core staged behavior is implemented in `modules/learning/classes/AICourseGenerator.php`.
- Manual/production verification should cover create, outline approval, module advancement, final evaluation, retry, cancel, idempotent advance, provider failure, daily/monthly caps, and quality blocking.
- Concurrency-critical cases include simultaneous create/advance and `FOR UPDATE` job/step reservations.
- Existing test coverage: not detected.

**AICourseWriter:**
- Transactional apply behavior is implemented in `modules/learning/classes/AICourseWriter.php`.
- Verify repeated apply, ready-only apply, missing/invalid blueprint, quality blockers, foreign-key integrity, course/module/lesson/quiz/evaluation counts, and full rollback on failure.
- Existing test coverage: not detected.

**OpenRouter:**
- Transport, response parsing, model allowlisting, key resolution, retries, JSON-schema fallback, and timeout behavior are in `modules/learning/classes/OpenRouterClient.php`.
- Live smoke operations are `test-key.php` and `test-model.php` in `modules/learning/pages/admin/ai-assistant/ajax/`.
- Verification must cover 200 success, 400 schema fallback, 429/5xx retry behavior, malformed JSON, missing key, blocked model, and network timeout.
- Existing test coverage: not detected.

**AIAudit:**
- Append-only logging is in `modules/learning/classes/AIAudit.php`.
- Verify employee/action/entity metadata, IP truncation, JSON encoding fallback, and that no key/ciphertext/nonce/raw-body content is written.
- Existing test coverage: not detected.

**AIAnalytics:**
- Read-only dashboard/export behavior is in `modules/learning/classes/AIAnalytics.php`.
- Verify 7/30/90-day bounds, 5000-row export limit, status totals, cost/token totals, model grouping, and database-clock/date behavior.
- Existing test coverage: not detected.

**Practical endpoint matrix:**
```text
POST modules/learning/pages/admin/ai-assistant/ajax/job.php
  actions: create, approve, advance, retry, cancel, get, list, apply

POST modules/learning/pages/admin/ai-assistant/ajax/keys.php
  key create/list/revoke/activate/deactivate

POST modules/learning/pages/admin/ai-assistant/ajax/test-key.php
  provider key test

POST modules/learning/pages/admin/ai-assistant/ajax/test-model.php
  provider model test

POST modules/learning/pages/admin/ai-assistant/ajax/models.php
  model enable/disable/catalog operations

POST modules/learning/pages/admin/ai-assistant/ajax/settings.php
  AI settings updates

POST modules/learning/pages/admin/ai-assistant/ajax/course-chat.php
  bounded non-persistent authoring chat

GET modules/learning/pages/admin/ai-assistant/ajax/audit.php
  recent audit entries

GET modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php
  trainee search

POST modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php
  trainee evidence/context

POST modules/learning/pages/admin/ai-assistant/ajax/export-jobs.php
  analytics export
```

## Common Patterns

**Manual HTTP Testing:**
- Use a browser session for CSRF validity and role checks.
- For authorized AJAX testing, include `csrf_token` in form data or `X-CSRF-Token` and `X-Requested-With: XMLHttpRequest`.
- Do not put real provider secrets in shell history, source, logs, screenshots, or committed fixtures.

**Async Testing:**
- No automated async test pattern exists.
- Test staged AI jobs over repeated POST calls and refresh the job snapshot after each step.
- Provider calls may take up to configured request timeout/retries, so manual timeouts should exceed those bounds.

**Error Testing:**
- Verify CSRF failure returns 403.
- Verify unauthenticated requests return 401.
- Verify wrong role returns 403.
- Verify method misuse returns 405.
- Verify malformed JSON and overlong input return 400/413/422.
- Verify provider and database outages return the documented 500/502/503 behavior.
- Confirm no partial course is committed after an apply, generation, or key/settings transaction failure.

**Database/Schema Verification:**
```bash
# Import a schema from XAMPP shell
C:\xampp\mysql\bin\mysql.exe -u root payr_bcp < ld_schema_2026-10-27_185738.sql
```

```bash
# Import the full database dump if the target database is empty
C:\xampp\mysql\bin\mysql.exe -u root payr_bcp < ld_database_2026-10-27_183230.sql
```

**Practical verification commands:**
```bash
# Check all PHP syntax
Get-ChildItem C:\xampp\htdocs\hrms-capzy -Recurse -Filter *.php |
  ForEach-Object { $r = php -l $_.FullName; if ($LASTEXITCODE -ne 0) { $r } }
```

```bash
# Search for endpoints missing the Learning AI CSRF guard
rg -n "requireValid|aiEndpointPostOnly" modules/learning/pages/admin/ai-assistant/ajax
```

```bash
# Search for unprotected state-changing SQL (manual review required)
rg -n "beginTransaction|INSERT INTO|UPDATE |DELETE FROM" modules/learning --glob "*.php"
```

```bash
# Start a PHP built-in server as an alternative local test server
php -S localhost:8080 -t C:\xampp\htdocs\hrms-capzy
```

---

*Testing analysis: 2026-11-26*
