<!-- refreshed: 2026-11-26 -->
# Architecture

**Analysis Date:** 2026-11-26

## System Overview

```text
Browser / login.js / fetch()
          |
          v
+----------------------------+
| Entry and authentication   |
| `index.php`                |
| `modules/learning/login.php`|
| `modules/learning/ajax/login.php` |
+-------------+--------------+
              |
              v
+-----------------------------------------+
| Learning shell and page router          |
| `modules/learning/index.php`            |
| `modules/learning/classes/Page.php`     |
| `modules/learning/page-loader.php`      |
+------------------+----------------------+
                   |
          role/page authorization
                   |
                   v
+-----------------------------------------+
| Role-oriented PHP view pages             |
| `modules/learning/pages/admin/`          |
| `modules/learning/pages/instructor/`     |
| `modules/learning/pages/learner/`        |
| `modules/learning/includes/`             |
+------------------+----------------------+
                   |
                   v
+-----------------------------------------+
| AJAX endpoints and domain classes        |
| `*/ajax/*.php`                           |
| `modules/learning/classes/*.php`         |
+------------------+----------------------+
                   |
                   v
+-----------------------------------------+
| MySQL through PDO                        |
| `database/db.php`                        |
+-----------------------------------------+
```

## Component Responsibilities

| Component | Responsibility | File |
|-----------|----------------|------|
| HRMS entry redirect | Sends unauthenticated users to the Learning login | `index.php` |
| Central login | Verifies credentials and maps a role to an HRMS module | `auth/login.php` |
| Shared auth guard | Requires `employee_id` and `role` in PHP session | `auth/guard.php` |
| Session guard | Enforces session timeout and API JSON responses | `auth/session.php` |
| Learning login | Authenticates directly by employee ID or employee code and resolves a Learning role | `modules/learning/login.php` |
| Learning shell | Starts session tracking, CSRF setup, display preferences, layout, and page rendering | `modules/learning/index.php` |
| Page router/controller | Discovers PHP pages, checks role prefixes, resolves navigation, and includes the selected view | `modules/learning/classes/Page.php` |
| Fragment loader | Returns a rendered page fragment for AJAX navigation | `modules/learning/page-loader.php` |
| Layout | Provides shared document head, header, sidebar, footer, and global scripts | `modules/learning/includes/header.php`, `modules/learning/includes/sidebar.php`, `modules/learning/includes/footer.php` |
| Role pages | Implements Admin, Trainer/Instructor, and Trainee/Learner features | `modules/learning/pages/admin/`, `modules/learning/pages/instructor/`, `modules/learning/pages/learner/` |
| AJAX handlers | Perform mutations and JSON reads for a particular page or feature | `modules/learning/pages/*/ajax/*.php`, `modules/learning/pages/*/*-subpage/ajax/*.php` |
| Domain classes | Encapsulate Learning entities and services as plain PHP classes | `modules/learning/classes/*.php` |
| Database facade | Constructs the configured PDO connection | `database/db.php` |

## Pattern Overview

**Overall:** Brownfield server-rendered PHP module with a thin page-router/controller, role-oriented page templates, AJAX handlers, and plain service/domain classes.

**Key Characteristics:**
- No framework or application router exists at the repository root.
- The Learning module is the dominant application boundary, under `modules/learning/`.
- `modules/learning/classes/Page.php` acts as a controller/router rather than a traditional framework controller base class.
- Individual `.php` pages combine presentation, request handling, database queries, and markup. The domain classes add reusable logic but do not replace the view scripts.
- Browser navigation and data mutations rely heavily on direct `fetch()` calls to co-located PHP endpoints.

## Layers

**Authentication and session layer:**
- Purpose: Establish identity, Learning role, session timeout, and database-backed device/session state.
- Location: `auth/`, `modules/learning/login.php`, `modules/learning/ajax/login.php`, `modules/learning/classes/UserSession.php`, `modules/learning/classes/LearningRole.php`
- Contains: Login scripts, guards, session mutation, role resolution.
- Depends on: `database/db.php` and shared PDO.
- Used by: Root entry, Learning shell, and protected AJAX endpoints.

**Presentation and navigation layer:**
- Purpose: Render role-specific pages and provide global layout.
- Location: `modules/learning/index.php`, `modules/learning/classes/Page.php`, `modules/learning/includes/`, `modules/learning/pages/`
- Contains: Server-rendered PHP and HTML, role navigation, CSS/JS hooks.
- Depends on: PHP sessions, Page controller, domain classes, and PDO through included scripts.
- Used by: Browser users and `modules/learning/page-loader.php`.

**Request/action layer:**
- Purpose: Handle JSON reads, writes, uploads, imports, exports, and AI operations.
- Location: `modules/learning/pages/**/ajax/`, `modules/learning/api/inbound/`, `modules/learning/api/outbound/`
- Contains: Direct PHP handlers, validation, session/CSRF checks, database statements.
- Depends on: Session state, `database/db.php`, page domain classes.
- Used by: Browser JavaScript and integration clients.

**Domain/service layer:**
- Purpose: Encapsulate reusable entities and workflows such as courses, enrollments, analytics, AI generation, audit, and profile/session handling.
- Location: `modules/learning/classes/`
- Contains: Plain classes with public methods and direct PDO queries.
- Depends on: PDO and other classes loaded with `require_once`.
- Used by: Page templates and AJAX endpoints.

**Persistence layer:**
- Purpose: Open MySQL connections and perform SQL.
- Location: `database/db.php`, `database/db2.php`
- Contains: PDO wrappers; `Database2` is a separate demo-style connection.
- Depends on: PHP PDO/MySQL and external configuration.
- Used by: Most application and Learning classes.

## Data Flow

### Initial HRMS Request

1. `/` executes `index.php` and redirects to `modules/learning/login.php`.
2. The Learning login reads a credential and loads employee/account data through `database/db.php` (`modules/learning/login.php`).
3. `LearningRole::resolve()` checks `ld_user_role` and falls back to role/department rules (`modules/learning/classes/LearningRole.php`).
4. The login stores identity and Learning role in `$_SESSION`, then redirects to `modules/learning/index.php`.

### Learning Page Request

1. `modules/learning/index.php` authenticates `employee_id`, touches the database-backed session record, creates CSRF state, and loads display preferences.
2. `modules/learning/classes/Page.php` recursively discovers allowed PHP pages, resolves the requested `page` query parameter, and validates its role prefix.
3. `Page::render()` includes the role dashboard or a view under `modules/learning/pages/<role>/` and wraps it in the shared page markup.
4. `modules/learning/includes/header.php`, `modules/learning/includes/sidebar.php`, and `modules/learning/includes/footer.php` supply the layout and global assets.

### AJAX Page-Loader Flow

1. Sidebar and utility links carry `data-page` attributes.
2. `modules/learning/js/utils/main.js` intercepts clicks and fetches `page-loader.php?page=<page>` with same-origin credentials.
3. `modules/learning/index.php` also contains an inline fallback handler for navigation and popstate.
4. `modules/learning/page-loader.php` checks session state, refreshes the database-backed session record, then asks `Page::getPage()` and `Page::render()` for HTML.
5. The response sets `X-Rendered-Page`; JavaScript replaces `.container`, re-executes inline scripts, updates active navigation, and pushes browser history.
6. Page-specific initializers run through `modules/learning/js/utils/page-init.js` on `page:loaded` and initial load.

### AJAX Mutation Flow

1. Browser code submits `fetch()` or `XMLHttpRequest` to an endpoint under `modules/learning/pages/*/ajax/`.
2. The endpoint starts a session, validates authentication/role or shared bootstrap state, and normally validates CSRF.
3. The endpoint constructs PDO through `Database`, validates input, instantiates domain classes, and executes prepared SQL.
4. It returns JSON or file responses directly; page scripts update the DOM or show global toast/status UI.

### Learning Role and Navigation

- `LearningRole` distinguishes `admin`, `instructor`, and `learner`.
- `Page::$rolePagePrefixes` restricts `admin/`, `instructor/`, and `learner/` page trees.
- Admin navigation merges selected Admin and Instructor items.
- Unknown pages or unauthorized role/page combinations fall back to `Page::getDashboardFile()`.

## Key Abstractions

**Page:**
- Purpose: Discovers, authorizes, selects, and renders server-side PHP pages.
- Examples: `modules/learning/classes/Page.php`
- Pattern: Plain PHP controller/router with role navigation configuration.

**LearningRole:**
- Purpose: Resolves Learning-specific role separately from the HRMS role.
- Examples: `modules/learning/classes/LearningRole.php`
- Pattern: Database-backed assignment with rule fallbacks.

**UserSession:**
- Purpose: Tracks current and revoked browser sessions, devices, and login history.
- Examples: `modules/learning/classes/UserSession.php`
- Pattern: Database-backed session registry with lazy table creation and throttled writes.

**Entity Classes:**
- Purpose: Encapsulate data operations for courses, lessons, quizzes, grades, enrollment, certificates, reports, etc.
- Examples: `modules/learning/classes/course.php`, `modules/learning/classes/lesson.php`, `modules/learning/classes/enrollment.php`
- Pattern: Plain classes receiving a PDO connection or constructing `Database` internally.

**AI Generation Services:**
- Purpose: Stage AI course generation, apply approved blueprints, communicate with OpenRouter, and audit activity.
- Examples: `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseJobStore.php`, `modules/learning/classes/AICourseWriter.php`
- Pattern: Service/orchestrator classes around a resumable database job state machine.

## Entry Points

**HRMS root entry:**
- Location: `index.php`
- Triggers: Browser request to repository root.
- Responsibilities: Redirect to Learning login.

**Central HRMS login:**
- Location: `auth/login.php`
- Triggers: POST from the central login UI; `login.js` is the browser caller.
- Responsibilities: Password verification, session creation, module routing.

**Learning login:**
- Location: `modules/learning/login.php`
- Triggers: POST to `modules/learning/ajax/login.php` or direct form submit.
- Responsibilities: Employee lookup, password verification, Learning role resolution.

**Learning shell:**
- Location: `modules/learning/index.php`
- Triggers: Authenticated browser navigation to the module.
- Responsibilities: Layout, session refresh, display preferences, initial page rendering.

**Fragment page loader:**
- Location: `modules/learning/page-loader.php`
- Triggers: `fetch()` navigation and browser popstate.
- Responsibilities: Return role-authorized HTML fragments.

**AI page and endpoints:**
- Location: `modules/learning/pages/admin/ai-assistant.php`, `modules/learning/pages/admin/ai-assistant/ajax/`
- Triggers: Admin AI Assistant navigation and AJAX actions.
- Responsibilities: AI setup dashboard, key/model configuration, analytics, generation jobs, and chat.

## Database Access

- `database/db.php` defines `Database`, which resolves `db_config.php`, `DB_*` environment variables, or local development defaults, then creates PDO.
- Most Learning classes receive or obtain a `PDO` connection, while some construct `new Database()` themselves.
- SQL is predominantly written directly with prepared statements; there is no ORM or repository framework.
- `database/db2.php` creates a separate demo-style connection and is not the primary application connection.
- `modules/learning/classes/LearningDatabaseTools.php` provides a separate connection path for database export/import tools, with environment overrides and application-connection fallback.
- Schema changes and feature setup are present in `ld_schema_2026-10-27_185738.sql`, `ld_database_2026-10-27_183230.sql`, and module SQL or lazy `CREATE TABLE IF NOT EXISTS` logic.

## Shared Services

- **CSRF:** `modules/learning/classes/CSRF.php`, exposed as `window.CSRF_TOKEN` and enforced by state-changing AI/AJAX endpoints.
- **Role resolution:** `modules/learning/classes/LearningRole.php`.
- **Session tracking:** `modules/learning/classes/UserSession.php`.
- **Database error visibility:** `modules/learning/classes/dberror.php`.
- **Navigation links:** `modules/learning/classes/backlink.php`, `modules/learning/classes/notificationlinks.php`, `modules/learning/classes/ProfileLink.php`.
- **Display preferences:** `modules/learning/classes/displaypreference.php`.
- **Audit:** `modules/learning/classes/AIAudit.php` for AI operations and `modules/learning/audit-system.php` for broader module auditing.
- **AI configuration, secrets, keys, and models:** `AIConfig.php`, `AISecretBox.php`, `AIApiKeyStore.php`, `AIModelCatalog.php`, `AIAdminSettings.php`.
- **Integration services:** inbound/outbound PHP endpoints under `modules/learning/api/inbound/` and `modules/learning/api/outbound/`.

## Learning Module AI/Course Architecture

**Admin UI and chat:**
- The AI shell is `modules/learning/pages/admin/ai-assistant.php`.
- Browser chat in `modules/learning/js/course-ai-chat.js` sends course context and conversation history to `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php`.
- `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` performs JSON response setup, authentication, Learning-role authorization, CSRF-ready prerequisites, PDO setup, schema checks, and audit construction.

**Staged course generation:**
- `AICourseGenerator` is the orchestration service.
- `AICourseContext` assembles trainee evidence from employee data, enrollments, course/module skills, external skills, quiz performance, program assessments, and snapshots.
- `AICoursePrompts` contains versioned `v1` prompts for outline, module, and evaluation stages.
- `AICourseBlueprint` validates outline/module/evaluation structures and performs deterministic quality checks.
- `AICourseJobStore` persists jobs and steps in `ld_ai_course_job` and `ld_ai_course_job_step`.
- Generation stages are: `outline -> module 1..N -> final evaluation -> deterministic quality checks`.
- Job steps are reserved in short transactions; provider calls run outside transactions; results are written in subsequent short transactions.

**Provider boundary:**
- `OpenRouterClient` handles model selection, API key resolution, cURL/transport, response parsing, retries, usage, and cost metadata.
- `AIApiKeyStore`, `AISecretBox`, `AIModelCatalog`, and `AIConfig` supply credentials, enabled models, cost mode, limits, and runtime settings.
- Generated provider calls are audited through `AIAudit`.

**Approval and application:**
- `modules/learning/pages/admin/ai-assistant/ajax/job.php` exposes create, list, approve, advance, retry, cancel, get, and apply actions.
- An outline is reviewed and can be approved by an admin.
- Each module is advanced and validated before the job becomes `ready`.
- `AICourseWriter::apply()` locks the job, requires `ready` status and passing quality checks, then transactionally creates a normal draft course, modules, lessons, quizzes, evaluation, and course skill links.
- Repeated apply returns the existing course; the writer does not create enrollments or trainee progress effects.

**Course chat:**
- The non-persistent chat endpoint allows admin or explicitly allowed instructor chat.
- It sends current course builder context and recent chat history to `OpenRouterClient::chat()`, but does not mutate the course.

## Architectural Constraints

- **Threading:** PHP request lifecycle is synchronous; no application background worker is present. Cron scripts exist under `modules/learning/cron/`.
- **Global state:** PHP session state and static caches/configuration are used heavily.
- **Circular imports:** Some classes are loaded repeatedly through `require_once`, while individual page and AJAX scripts mix setup and view/action responsibilities.
- **Database transactions:** AI generation intentionally separates provider latency from database row locks. Course application is a transaction.
- **Role enforcement:** Page router prefix checks complement endpoint-level role checks, but endpoint authorization must still be maintained in individual scripts.
- **Long-form PHP pages:** A page file may contain both markup and SQL/action logic, so changes often span view and handler concerns.

## Anti-Patterns

### Mixing Page Rendering and Data/Business Logic

**What happens:** Learning page files frequently perform session checks, SQL queries, class setup, and HTML rendering in the same file.
**Why it's wrong:** It makes authorization, persistence, and presentation difficult to isolate and test.
**Do this instead:** Keep `Page.php` routing thin and move repeated request logic into AJAX handlers and named classes under `modules/learning/classes/`.

### Treating Every AJAX Endpoint as an Independent Security Boundary

**What happens:** Endpoints use varied session, role, header, CSRF, and bootstrap patterns.
**Why it's wrong:** Inconsistent checks create authorization drift and missed edge cases.
**Do this instead:** Reuse a shared bootstrap/authorization pattern where feasible, and keep endpoint-specific validation alongside it.

### Direct PDO Everywhere

**What happens:** Many classes and page scripts issue SQL directly rather than through one repository/ORM abstraction.
**Why it's wrong:** Schema changes require edits across many files and make transaction boundaries harder to track.
**Do this instead:** Consolidate high-change domains into dedicated service/repository classes while preserving current prepared-statement conventions.

## Error Handling

**Strategy:** Browser-facing pages redirect or render fallback states; AJAX endpoints return JSON; AI endpoints use centralized JSON status helpers.

**Patterns:**
- Session redirects for document requests and JSON 401 responses for fetch requests.
- Try/catch blocks around database and provider operations, often with fallback display values.
- `DbError` collects database failures and renders a banner around buffered page output.
- AI endpoints use `aiEndpointJson()` and `aiEndpointError()` for consistent JSON responses.
- Course generation and application catch `Throwable` and return structured statuses.

## Cross-Cutting Concerns

**Logging:** PHP `error_log()` is used for failures and operational diagnostics.
**Validation:** Prepared statements, explicit PHP input validation, CSRF checks, schema readiness checks, and AI blueprint validation.
**Authentication:** PHP sessions plus employee/user account data; Learning role assignment is database-backed with fallback rules.

---

*Architecture analysis: 2026-11-26*
