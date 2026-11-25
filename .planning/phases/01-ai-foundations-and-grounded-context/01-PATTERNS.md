# Phase 1: AI Foundations and Grounded Context - Pattern Map

**Mapped:** 2026-11-26
**Files analyzed:** 19
**Analogs found:** 15 / 19

## File Classification

| New/Modified File | Role | Data Flow | Closest Analog | Match Quality |
|---|---|---|---|---|
| `modules/learning/classes/AIAuthorization.php` | authorization service | request-response / CRUD | `modules/learning/classes/LearningRole.php` | exact |
| `modules/learning/classes/AIEvidencePolicy.php` | evidence policy service | transform | `modules/learning/classes/AICourseContext.php` | exact |
| `modules/learning/classes/AITrace.php` (optional repository-native trace contract) | audit/trace service | event-driven | `modules/learning/classes/AIAudit.php` | exact |
| `modules/learning/classes/AICourseContext.php` | context/evidence service | CRUD / transform | same file | exact |
| `modules/learning/classes/AICourseJobStore.php` | persistence/service | CRUD / batch | same file | exact |
| `modules/learning/classes/AICourseGenerator.php` | service/orchestrator | request-response / batch | same file | exact |
| `modules/learning/classes/AICourseWriter.php` | transaction writer | CRUD / batch | same file | exact |
| `modules/learning/classes/OpenRouterClient.php` | provider client | request-response | same file | exact |
| `modules/learning/classes/AIAudit.php` | audit service | event-driven | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` | endpoint bootstrap/middleware | request-response | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php` | controller/endpoint | request-response | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/trainee-context.php` | controller/endpoint | request-response | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/job.php` | controller/endpoint | request-response / CRUD | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php` | controller/endpoint | streaming-like request-response | same file | exact |
| `modules/learning/pages/admin/ai-assistant/ajax/export-jobs.php` | export endpoint | file-I/O | `modules/learning/pages/admin/ai-assistant/ajax/audit.php` | role-match |
| `modules/learning/pages/admin/ai-assistant/ajax/audit.php` | read endpoint | request-response | `modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php` | role-match |
| `tests/run.php` | test runner | batch | none | no analog |
| `tests/fixtures/phase1.php` | test fixture | transform | none | no analog |
| `tests/unit/*.php`, `tests/integration/*.php`, `tests/http/*.php` | test | batch / HTTP | none | no analog |

## Pattern Assignments

### `modules/learning/classes/AIAuthorization.php` (authorization service, request-response)

**Analog:** `modules/learning/classes/LearningRole.php`

**Role resolution pattern** (lines 3-15 and 25-43):
```php
public static function resolve(PDO $pdo, array $user): string
{
    $stmt = $pdo->prepare('SELECT learning_role FROM ld_user_role WHERE employee_id = :employee_id LIMIT 1');
    $stmt->execute([':employee_id' => (int) ($user['employee_id'] ?? 0)]);
    $assignedRole = $stmt->fetchColumn();

    return self::resolveWithAssignment($user, $assignedRole !== false ? (string) $assignedRole : null);
}

public static function resolveWithAssignment(array $user, ?string $assignedRole): string
{
    if ($assignedRole !== null && in_array($assignedRole, self::ROLES, true)) {
        return $assignedRole;
    }
    // Existing hard-coded fallbacks are legacy compatibility only.
}
```

**Database role resolution** (lines 45-67):
```php
public static function forEmployee(PDO $pdo, int $employeeId): string
{
    $stmt = $pdo->prepare("SELECT e.employee_id, e.role_id, r.role_name, d.department_name,
                                  lr.learning_role AS assigned_learning_role
                           FROM em_employees e
                           LEFT JOIN em_roles r ON r.role_id = e.role_id
                           LEFT JOIN em_departments d ON d.department_id = e.department_id
                           LEFT JOIN ld_user_role lr ON lr.employee_id = e.employee_id
                           WHERE e.employee_id = :employee_id
                             AND e.employment_status = 'Active'
                           LIMIT 1");
    $stmt->execute([':employee_id' => $employeeId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    return $user ? self::resolveWithAssignment($user, $user['assigned_learning_role'] ?? null) : 'learner';
}
```

**Apply to new scope policy:** `AIAuthorization` must supplement `LearningRole` with server-owned assignment/course/job predicates. The new policy should not trust department names or client-supplied owner/learner values.

**Assignment/course lookup pattern from schema:** use the tracked schema as the authority:
- `ld_learning_path.instructor_id` and `ld_learning_path.assigned_to` (`ld_schema_2026-10-27_185738.sql`, lines 580-594)
- `ld_course.instructor_id` (`ld_schema_2026-10-27_185738.sql`, lines 337-350)
- `ld_course_instructor.course_id/instructor_id` (`ld_schema_2026-10-27_185738.sql`, lines 357-361)
- `ld_enrollment.learner_id/course_id/status` (`ld_schema_2026-10-27_185738.sql`, lines 468-481)

**Required scope matrix:**
- Admin: existing admin role; self-owned AI jobs only unless an explicit delegated-policy record exists.
- Instructor: assigned trainee plus instructor-owned course; use assignment/path/course rows, not department heuristics.
- Denied object: return `403` for scope/ownership, `404` only for absence after scope is not disclosed, `422` for malformed IDs.

---

### `modules/learning/classes/AIEvidencePolicy.php` (evidence policy service, transform)

**Analog:** `modules/learning/classes/AICourseContext.php`

**Existing live/snapshot selection** (lines 189-220):
```php
$snapshot = null;
$snapshotUsed = false;
$source = 'limited';
$gapSkills = [];

if ($courseSkillCount > 0) {
    $source = 'live';
    $gapSkills = $this->subtractSkillsByName($allSkills, $acquiredSkills);
} elseif ($included('snapshot') && $this->snapshotAvailable) {
    $snapshot = $this->loadSnapshot($employeeId);
    if ($snapshot !== null) {
        $snapshotUsed = true;
        $source = 'snapshot';
        // Stale snapshot remains warning-only today.
    }
}
```

**Existing context warning shape** (lines 300-327):
```php
$context = [
    'trainee' => [
        'name' => $employee['name'],
        'department' => $employee['department'],
        'position' => $employee['position'],
        'hire_date' => $employee['hire_date'],
        'employment_status' => $employee['employment_status'],
    ],
    'skills' => [
        'source' => $source,
        'acquired' => $this->skillNameList($acquiredSkills),
        'gaps' => $this->skillNameList($gapSkills),
        'selected' => $this->skillNameList($selectedSkills),
        'catalog' => $this->skillRefList(array_merge($gapSkills, $selectedSkills)),
    ],
    'warnings' => array_values(array_unique($warnings)),
    'limited_evidence' => $source !== 'live',
];
```

**Evidence policy must change this pattern:** return structured entries containing `key`, `source`, `as_of`, `freshness`, `coverage`, and `critical`; turn stale/missing critical evidence into a server-side block, while optional stale evidence remains an explicit warning.

**Action gate skeleton:**
```php
$gate = (new AIEvidencePolicy())->evaluate($context, [
    'action' => 'learning_recommendation',
    'critical' => ['active_employee', 'active_skills', 'live_or_fresh_snapshot'],
]);
if (!$gate['allowed']) {
    aiEndpointError(422, $gate['message'], [
        'evidence' => $gate['evidence'],
        'warnings' => $gate['warnings'],
    ]);
}
```

The snapshot fallback is in `ld_skill_snapshot`, whose `snapshot_date` is the tracked freshness date (`ld_schema_2026-10-27_185738.sql`, lines 1125-1140). A 30-day threshold may remain centralized or evidence-specific, but a critical gate must never be warning-only.

---

### `modules/learning/classes/AICourseContext.php` (context/evidence service, transform)

**Analog:** itself; this is a modification target.

**Trainee search pattern** (lines 32-79):
```php
$sql = "SELECT e.employee_id, e.first_name, e.last_name, e.hire_date,
               e.employment_status, d.department_name, p.position_name
          FROM em_employees e
          LEFT JOIN em_departments d ON d.department_id = e.department_id
          LEFT JOIN em_positions p ON p.position_id = e.position_id
         WHERE e.is_archived = 0
           AND e.employment_status = 'Active'
           AND (...)
         LIMIT :row_limit";

$stmt = $this->pdo->prepare($sql);
$stmt->bindValue(':query', '%' . $query . '%', PDO::PARAM_STR);
$stmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);
$stmt->execute();
```

**Required modifications:**
- Pass caller role and scope into `searchTrainees()` and `build()`.
- Search only instructors' assigned trainees and keep admin behavior inside existing admin boundaries.
- Remove name, department, position, hire date, and employment-status PII from the prompt-safe `context`; stable employee/skill/course IDs suffice.
- Preserve those values only in a server/UI result if operationally necessary, never in provider `messages`.
- Add source and date for live enrollments, active skills, and snapshot evidence.
- Reject unknown or inactive selected skill IDs before provider construction.

**Prepared-PDO import/style:** `AICourseContext` uses explicit `require_once __DIR__ . '/progress.php'` and `require_once __DIR__ . '/ProfileLink.php'`, plus `PDO::FETCH_ASSOC` and `prepare/execute` methods (lines 1-12).

---

### `modules/learning/classes/AICourseJobStore.php` (persistence/service, CRUD)

**Analog:** itself; modify it as the object-scoped persistence layer.

**Unscoped get that must be replaced** (lines 36-47):
```php
public function get(int $jobId, bool $forUpdate = false): ?array
{
    $sql = 'SELECT * FROM ld_ai_course_job WHERE id = :id LIMIT 1';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([':id' => $jobId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
```

**Caller-scoped copy target:**
```php
$sql = 'SELECT * FROM ld_ai_course_job
         WHERE id = :id
           AND created_by = :employee_id';
if ($forUpdate) {
    $sql .= ' FOR UPDATE';
}
```
Admins retain ownership-only reads/mutations by default. Add a separate explicit delegation predicate only if a delegated-policy row is implemented.

**Job/step persistence** (lines 145-175):
```php
"INSERT INTO ld_ai_course_job
    (created_by, course_owner_id, learner_id, provider, model,
     prompt_version, status, current_step, total_steps, completed_steps,
     brief_json, context_json)
 VALUES
    (:created_by, :course_owner_id, :learner_id, 'openrouter', :model,
     :prompt_version, :status, :current_step, :total_steps, 0,
     :brief_json, :context_json)"
```

The payload and step tables contain sensitive fields in `brief_json`, `context_json`, `request_json`, and `response_json` (`ld_schema_2026-10-27_185738.sql`, lines 47-107). Phase 1 should minimize context and set an explicit retention/purge contract; normal audit and export must never expose these fields.

**Snapshot/list warning:** `snapshot()` and `listJobs()` currently join names and query unscoped rows (lines 363-458). Replace with caller predicates and remove names/context/blueprint/provider body from normal list/export output.

---

### `modules/learning/classes/AICourseGenerator.php` (service/orchestrator, batch)

**Analog:** itself.

**Create and context preflight** (lines 66-198):
```php
if ($learnerId <= 0) {
    return $this->error('Choose a trainee first.', 422);
}
$contextResult = (new AICourseContext($this->pdo))->build(
    $learnerId,
    $brief['selected_skill_ids'],
    $brief['excluded_evidence']
);
if (!$contextResult['success']) {
    return $this->error((string) ($contextResult['message'] ?? 'The trainee context is unavailable.'), 422);
}
```

**Job reserve/provider separation:** `createJob()` opens a short named-lock/transaction, then calls `advance()` after commit. Keep this boundary: provider calls must remain outside PDO transactions.

**Scope and state changes:** Add caller scope checks to `advance()`, `approveOutline()`, `retry()`, `cancel()`, `getJob()`, and `listJobs()` (methods begin at lines 226, 389, 499, 553, and 621). `createJob()` currently accepts caller-supplied `ownerId`; resolve `ownerId` server-side after authorization.

**Stale running-state pattern:** preserve explicit failed/retry behavior rather than silently restarting. The existing provider boundary already supports retries and usage metadata.

---

### `modules/learning/classes/AICourseWriter.php` (transaction writer, CRUD)

**Analog:** itself.

**Transactional apply and lock** (lines 22-45):
```php
$this->pdo->beginTransaction();

$stmt = $this->pdo->prepare(
    'SELECT * FROM ld_ai_course_job WHERE id = :id LIMIT 1 FOR UPDATE'
);
$stmt->execute([':id' => $jobId]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);
```

**Idempotent repeat apply** (lines 38-51):
```php
if ($status === 'applied' && $existingCourseId > 0) {
    $this->pdo->commit();
    return $this->success('This draft course has already been applied.', $existingCourseId, []);
}
```

**Full rollback pattern** (lines 112-122):
```php
} catch (Throwable $e) {
    if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
    }
    return $this->error('The draft course could not be created. No partial course was saved.', 500);
}
```

Before applying, add owner/learner/active-scope checks and verify the job's evidence gate. Also verify active course/skill/module references before inserts. The existing writer is draft-only: it creates `ld_course` with `status = 'draft'` (`AICourseWriter.php`, lines 132-158), and must remain so.

---

### `modules/learning/classes/OpenRouterClient.php` (provider client, request-response)

**Analog:** itself.

**Injection seams** (lines 14-33):
```php
public function __construct(
    ?PDO $pdo = null,
    ?AIApiKeyStore $keyStore = null,
    ?callable $transport = null,
    ?callable $keyProvider = null,
    ?callable $sleeper = null,
    ?array $settings = null
)
```

**Provider bounds and response format** (lines 57-126):
- Requires an enabled model and cost-mode allowance.
- Applies explicit `temperature`, `max_tokens`, timeout, and retry settings.
- Sends strict JSON Schema only when caller supplies it.
- Returns usage, attempt count, retry count, latency, model, and HTTP status.

**Test transport analogue:**
```php
$client = new OpenRouterClient(
    $pdo,
    null,
    static fn(string $url, array $headers, string $body, int $timeout): array => [
        'status' => 429,
        'body' => json_encode(['error' => ['message' => 'test fixture']]),
        'error' => '',
    ],
    static fn(): ?string => 'test-key',
    static fn(float $seconds): void => null,
    ['max_retries' => 2]
);
```

Copy this injection pattern for 200/400/429/5xx/timeout fixtures. HTTP 200 must still pass JSON and domain/reference validation. The key and raw body must never enter audit metadata or tests' logs.

---

### `modules/learning/classes/AIAudit.php` (audit service, event-driven)

**Analog:** itself.

**Append-only metadata pattern** (lines 12-43):
```php
$stmt = $this->pdo->prepare(
    'INSERT INTO ld_ai_audit_log
        (employee_id, action, entity_type, entity_id, metadata_json, ip_address)
     VALUES (:employee_id, :action, :entity_type, :entity_id, :metadata_json, :ip_address)'
);
```

Add an allowlisted metadata sanitizer for:
- actor/role, trace/request ID, scope category, evidence freshness state
- prompt version, model, provider status, key ID/fingerprint/last4
- attempt/retry count, latency, usage/cost, validation category, job/step state

Explicitly forbid `key`, `api_key`, `ciphertext`, `nonce`, `prompt`, `context`, `body`, `request`, `response`, names, and exception text. Trace/provider metadata belongs in `ld_ai_audit_log.metadata_json`, with no raw provider payload.

---

### `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` (endpoint bootstrap, request-response)

**Analog:** itself.

**Headers/session/JSON helpers** (lines 1-42):
```php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function aiEndpointJson(int $status, array $payload): never
```

**Role and schema guard** (lines 49-65):
```php
$pdo = (new Database())->getConnection();
$employeeId = (int) $_SESSION['employee_id'];
$role = LearningRole::forEmployee($pdo, $employeeId);
$instructorChatAllowed = defined('AI_ENDPOINT_ALLOW_INSTRUCTOR')
    && AI_ENDPOINT_ALLOW_INSTRUCTOR
    && $role === 'instructor';
if ($role !== 'admin' && !$instructorChatAllowed) {
    aiEndpointError(403, 'Admin or trainer access is required.');
}
```

Copy `_bootstrap.php` in all AI endpoints; add `_bootstrap.php` to instantiate/return `AIAuthorization` and `AIEvidencePolicy` once the classes exist. It is not enough to check role; object scope must run before context/job/export operations.

---

### `modules/learning/pages/admin/ai-assistant/ajax/job.php` (controller/endpoint, CRUD)

**Analog:** itself.

**POST/CSRF dispatch pattern** (lines 1-19):
```php
$ctx = require __DIR__ . '/_bootstrap.php';
aiEndpointPostOnly();
CSRF::requireValid();

$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$jobId = (int) ($_POST['job_id'] ?? 0);
```

For every `create`, `approve`, `advance`, `retry`, `cancel`, `get`, `list`, and `apply`, resolve scope before calling the generator/writer. `create` must not accept a self-selected owner/learner without policy validation. `get/list/export` must filter by `created_by` and assignment/learner scope.

**Apply result pattern** (lines 55-64):
```php
$writer = new AICourseWriter($ctx['pdo'], $ctx['audit']);
$result = $writer->apply($jobId, $ctx['employeeId']);
if (($result['success'] ?? false) === true) {
    aiEndpointJson(200, $result);
}
```

Map missing scope to `403`, missing object to `404`, invalid state to `409`, invalid evidence/reference to `422`, and keep provider/outage statuses in the existing JSON helper.

---

### `modules/learning/pages/admin/ai-assistant/ajax/trainee-search.php` and `trainee-context.php`

**Analogs:** these files themselves, plus `_bootstrap.php`.

**Search endpoint pattern** (`trainee-search.php`, lines 1-12):
```php
$ctx = require __DIR__ . '/_bootstrap.php';
aiEndpointPostOnly();
CSRF::requireValid();
$query = trim((string) ($_POST['q'] ?? ''));
$result = (new AICourseContext($ctx['pdo']))->searchTrainees($query, 10);
aiEndpointJson(200, $result);
```

**Context endpoint pattern** (`trainee-context.php`, lines 1-21):
```php
$employeeId = (int) ($_POST['employee_id'] ?? 0);
$result = (new AICourseContext($ctx['pdo']))->build(
    $employeeId,
    array_slice($selectedSkillIds, 0, 50),
    array_slice($excludedEvidence, 0, 20)
);
aiEndpointJson($result['success'] ? 200 : 422, $result);
```

Before calling either method, verify the trainee with `AIAuthorization`. Context responses may return evidence source/date and user-visible warnings, but provider context must use the separate minimized shape.

---

### `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php` (controller/endpoint, request-response)

**Analog:** itself.

**JSON/history bounds** (lines 7-70):
```php
$rawBody = file_get_contents('php://input');
$payload = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($payload)) {
    aiEndpointError(400, 'The chat request is not valid JSON.');
}
```

The payload currently accepts client-supplied course objects and arbitrary history. Phase 1 must replace this with a server-owned course/job ID lookup and scope check, then construct the provider context from verified course/module/assignment records.

Preserve bounded question/history lengths and session rate-limit pattern (lines 72-98). Treat course context and history as untrusted data. Provider output remains non-persistent and must not claim a mutation was saved.

---

### `modules/learning/pages/admin/ai-assistant/ajax/export-jobs.php` and `audit.php`

**Analogs:** the existing AI read/export and audit endpoints.

Before export/list, add the same job-ownership and role scope used by `job.php`. Export only operational fields:
- job ID/status/model/prompt version/timestamp
- usage/cost/source/evidence state/validation outcome
- key fingerprint/last4, without plaintext key or ciphertext

Forbidden in exports/audits: `brief_json`, `context_json`, `request_json`, `response_json`, blueprint text, provider content, names, prompt text, raw exceptions, or key material.

---

### `tests/run.php`, test fixtures, unit/integration/HTTP tests (test)

**Analog:** no close repository analog; `TESTING.md` establishes no framework and recommends a standalone runner.

**Existing no-framework boundary:** use:
```bash
& "C:\xampp\php\php.exe" tests/run.php --group=phase1
& "C:\xampp\php\php.exe" tests/run.php
git diff --name-only --diff-filter=ACMRT -- "*.php" | ForEach-Object { php -l $_ }
```

**Required test files:**
- `tests/run.php`
- `tests/fixtures/phase1.php`
- `tests/integration/pdo_fixture.php`
- `tests/unit/AICourseContextTest.php`
- `tests/unit/AIAuthorizationTest.php`
- `tests/unit/AIAuditTest.php`
- `tests/unit/OpenRouterClientTest.php`
- `tests/integration/AICourseWriterTest.php`
- `tests/http/ai-scope-smoke.php`

Use synthetic employees, skills, courses, assignments, jobs, and active/inactive states. Reuse `OpenRouterClient` transport/key/sleeper closures for 200/400/429/5xx/timeout fixtures. Do not mock real `FOR UPDATE`, MySQL transactions, encryption/decryption, or authorization decisions where a PDO integration fixture can exercise them.

## Shared Patterns

### Endpoint Bootstrap and JSON
**Source:** `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`, lines 1-65

Use `session_start()`, JSON/no-store/security headers, `aiEndpointPostOnly()`, `CSRF::requireValid()`, `_bootstrap.php`, and `aiEndpointJson()/aiEndpointError()` for every AI endpoint.

### CSRF
**Source:** `modules/learning/classes/CSRF.php`, lines 35-66

```php
$token = $_SERVER['HTTP_X_CSRF_TOKEN']
    ?? $_POST['csrf_token']
    ?? $_GET['csrf_token']
    ?? '';

if (!self::validate($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}
```

State changes use `CSRF::requireValid()`. Read endpoints must enforce method and scope even where no CSRF is needed.

### Authorization
**Source:** `modules/learning/classes/LearningRole.php`, lines 45-67

Copy the database role resolution, then add assignment/course/job ownership checks. The same scope decision must cover search, context, chat, job list/get/mutation, apply, audit, and export.

### Prepared PDO and Transactions
**Source:** `modules/learning/pages/admin/ajax/save-kt-plan.php`, lines 67-110

Use prepared statements and short transactions:
```php
$pdo->beginTransaction();
// one unit of writes
$pdo->commit();
```

On failure:
```php
if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
    $pdo->rollBack();
}
```

Use `FOR UPDATE` for apply/job-step reservation and provider calls outside transactions. Named `GET_LOCK()` may remain for job creation, released immediately after reservation.

### Provider Key Privacy
**Source:** `modules/learning/classes/OpenRouterClient.php`, lines 1-10

Keep plaintext keys only in `AIApiKeyStore`/`OpenRouterClient` server memory. Audit and list only key ID/fingerprint/last four. Never log ciphertext, nonce, master key, request body, or provider response body.

### Audit Metadata
**Source:** `modules/learning/classes/AIAudit.php`, lines 12-43

Store actor, action, entity, display-safe IDs, role/scope category, model, outcome, usage/cost, latency, evidence state, validation category, and IP. Strip names and all prompt/context/provider-body fields.

## No Analog Found

| File | Role | Data Flow | Reason |
|---|---|---|---|
| `tests/run.php` | test runner | batch | No test framework or runner exists in the repository. |
| `tests/fixtures/phase1.php` | test fixture | transform | No fixture/factory convention exists; synthetic fixture structure is a Phase 1 Wave 0 addition. |
| `tests/integration/pdo_fixture.php` | test fixture | CRUD / transaction | No disposable test schema helper exists. |
| `tests/unit/*.php` | test | batch / transform | No conventional PHP test suite or assertion library exists. |
| `tests/http/ai-scope-smoke.php` | test | HTTP | No automated browser/HTTP test runner exists; use same-origin session/CSRF smoke tooling. |

## Metadata

**Analog search scope:** `modules/learning/classes/`, `modules/learning/pages/admin/ai-assistant/ajax/`, `modules/learning/pages/admin/ajax/`, `ld_schema_2026-10-27_185738.sql`, `.planning/codebase/`
**Files scanned:** 23 source/spec/test-relevant files
**Pattern extraction date:** 2026-11-26
