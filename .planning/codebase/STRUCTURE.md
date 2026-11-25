# Codebase Structure

**Analysis Date:** 2026-11-26

## Directory Layout

```text
[project-root]/
├── index.php                  # Redirect entry to Learning login
├── login.js                   # Central login browser behavior
├── styles.css                 # Root-level styles
├── auth/                      # Central login, guards, logout, session helpers
├── database/                  # PDO database wrappers
├── assets/                    # Root/shared images
├── modules/learning/          # Primary brownfield HRMS application module
│   ├── index.php              # Authenticated Learning shell
│   ├── login.php              # Learning login page
│   ├── logout.php             # Learning logout
│   ├── page-loader.php        # AJAX HTML fragment endpoint
│   ├── ajax/                  # Module-level AJAX login
│   ├── api/                   # Inbound/outbound integration endpoints
│   ├── classes/               # Plain PHP domain and service classes
│   ├── includes/              # Shared layout partials
│   ├── pages/                 # Role-oriented PHP views and AJAX handlers
│   ├── js/                    # Browser navigation, page, and feature scripts
│   ├── css/                   # Shared and page-specific styles
│   ├── cron/                  # Scheduled maintenance and snapshot scripts
│   ├── errors/                # HTTP error pages
│   └── uploads/               # Uploaded Learning module assets
├── updates/                   # Update/schema tooling
├── ld_schema_*.sql            # Learning schema export
├── ld_database_*.sql          # Learning database snapshot/export
└── .planning/codebase/        # Generated codebase maps
```

## Directory Purposes

**`auth/`:**
- Purpose: Central HRMS authentication shared by the root app.
- Contains: Login/logout, session timeout guard, and role guard.
- Key files: `auth/login.php`, `auth/logout.php`, `auth/session.php`, `auth/guard.php`

**`database/`:**
- Purpose: PDO connection setup.
- Contains: Primary `Database` wrapper and secondary demo wrapper.
- Key files: `database/db.php`, `database/db2.php`

**`modules/learning/pages/admin/`:**
- Purpose: Administrator pages.
- Contains: Admin home, users, analytics, moderation, settings, workforce integration, AI Assistant.
- Key files: `modules/learning/pages/admin/admin-home.php`, `modules/learning/pages/admin/ai-assistant.php`, `modules/learning/pages/admin/user.php`

**`modules/learning/pages/instructor/`:**
- Purpose: Trainer/instructor pages.
- Contains: Training, e-learning course authoring, gradebook, analytics, certificates, and learner monitoring.
- Key files: `modules/learning/pages/instructor/instructor-home.php`, `modules/learning/pages/instructor/elearning.php`, `modules/learning/pages/instructor/training.php`

**`modules/learning/pages/learner/`:**
- Purpose: Trainee/learner pages.
- Contains: Home, study, catalog, grades/results, learning paths, calendar, notes, and notifications.
- Key files: `modules/learning/pages/learner/learner-home.php`, `modules/learning/pages/learner/study.php`, `modules/learning/pages/learner/catalog.php`

**`modules/learning/pages/*/ajax/`:**
- Purpose: JSON and file endpoints used by a role's pages.
- Contains: Mutation and read handlers co-located by role.
- Key files: `modules/learning/pages/admin/ajax/edit-user.php`, `modules/learning/pages/instructor/elearning-subpage/ajax/add-course.php`, `modules/learning/pages/learner/ajax/enroll-course.php`

**`modules/learning/pages/*/*-subpage/ajax/`:**
- Purpose: Nested page or tab-specific AJAX endpoints.
- Contains: Tab/resource-specific reads and mutations.
- Key files: `modules/learning/pages/instructor/elearning-subpage/ajax/`, `modules/learning/pages/instructor/analytics-subpage/ajax/`, `modules/learning/pages/admin/audit-subpage/ajax/`

**`modules/learning/classes/`:**
- Purpose: Plain PHP entity and service classes.
- Contains: Courses, modules, lessons, quizzes, users, analytics, integration, AI, session, and role abstractions.
- Key files: `modules/learning/classes/Page.php`, `modules/learning/classes/LearningRole.php`, `modules/learning/classes/UserSession.php`, `modules/learning/classes/AICourseGenerator.php`, `modules/learning/classes/AICourseWriter.php`

**`modules/learning/includes/`:**
- Purpose: Shared page shell and navigation partials.
- Contains: Header, sidebar, footer, notifications, and role navigation.
- Key files: `modules/learning/includes/header.php`, `modules/learning/includes/sidebar.php`, `modules/learning/includes/footer.php`

**`modules/learning/js/`:**
- Purpose: Browser behavior and page-specific initialization.
- Contains: Navigation, course builders, AI chat, notifications, realtime UI, and utility scripts.
- Key files: `modules/learning/js/utils/main.js`, `modules/learning/js/utils/page-init.js`, `modules/learning/js/course-ai-chat.js`, `modules/learning/js/course-builder.js`

**`modules/learning/css/`:**
- Purpose: Shared layout/base styles and role/page styles.
- Contains: Base, components, layout, and page CSS.
- Key files: `modules/learning/css/styles.css`, `modules/learning/css/layout/sidebar.css`, `modules/learning/css/pages/ai-assistant.css`

**`modules/learning/api/inbound/`:**
- Purpose: Receive employee/appraisal/job-test/recognition/workforce data.
- Contains: Integration endpoint scripts.
- Key files: `modules/learning/api/inbound/receive-employee-profile.php`, `modules/learning/api/inbound/receive-workforce-notification.php`

**`modules/learning/api/outbound/`:**
- Purpose: Expose Learning/HR/workforce data to external callers.
- Contains: Read-oriented integration endpoints.
- Key files: `modules/learning/api/outbound/get-learning-performance.php`, `modules/learning/api/outbound/get-training-completion.php`

**`modules/learning/cron/`:**
- Purpose: Scheduled maintenance and snapshot generation.
- Contains: Backup/restore, engagement/skill snapshots, instructor designation, and reminder scripts.
- Key files: `modules/learning/cron/backup-database.php`, `modules/learning/cron/materialize-engagement-snapshots.php`

## Key File Locations

**Entry Points:**
- `index.php`: Root redirect to the Learning login.
- `auth/login.php`: Central HRMS JSON login endpoint.
- `modules/learning/login.php`: Learning login page and server POST handling.
- `modules/learning/index.php`: Authenticated Learning shell and initial page render.
- `modules/learning/page-loader.php`: AJAX page fragment endpoint.

**Configuration and Database:**
- `database/db.php`: Primary PDO wrapper and configuration resolution.
- `database/db2.php`: Secondary demo connection.
- `modules/learning/classes/LearningDatabaseTools.php`: Privileged database import/export connection.
- `ld_schema_2026-10-27_185738.sql`: Learning/schema snapshot.
- `ld_database_2026-10-27_183230.sql`: Database snapshot.

**Core Routing:**
- `modules/learning/classes/Page.php`: Page discovery, role authorization, navigation, and rendering.
- `modules/learning/classes/LearningRole.php`: Learning role resolution.
- `modules/learning/page-loader.php`: Fragment rendering endpoint.

**Authentication and Sessions:**
- `auth/guard.php`: Shared document/API employee/role guard.
- `auth/session.php`: Session timeout and session variables.
- `modules/learning/classes/UserSession.php`: Database-backed device/session registry.
- `modules/learning/logout.php`: Learning logout.

**AI and Course Generation:**
- `modules/learning/pages/admin/ai-assistant.php`: AI administration UI.
- `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php`: Shared AI endpoint bootstrap.
- `modules/learning/pages/admin/ai-assistant/ajax/job.php`: AI course job action endpoint.
- `modules/learning/pages/admin/ai-assistant/ajax/course-chat.php`: Non-persistent course authoring chat.
- `modules/learning/classes/AICourseGenerator.php`: Resumable staged generator.
- `modules/learning/classes/AICourseJobStore.php`: Job/step persistence.
- `modules/learning/classes/AICourseContext.php`: Trainee evidence context.
- `modules/learning/classes/AICoursePrompts.php`: Versioned generation prompts.
- `modules/learning/classes/AICourseBlueprint.php`: Blueprint validation and quality.
- `modules/learning/classes/AICourseWriter.php`: Transactional application to normal course tables.
- `modules/learning/classes/OpenRouterClient.php`: External AI provider transport.

**Testing:**
- Not detected as a dedicated repository test framework or test directory.

## Naming Conventions

**Files:**
- PHP class files use `PascalCase` for many AI/shared services (`AICourseGenerator.php`, `LearningRole.php`) and lowercase entity names for older domain classes (`course.php`, `lesson.php`).
- Role pages use hyphenated feature names such as `learning-path.php`, `instructor-skill-gap.php`, and `skill-gap.php`.
- AJAX filenames use verb/resource names such as `edit-course.php`, `get-course.php`, and `archive-learning-path.php`.
- Subpage directories use `<feature>-subpage/` and place handlers in `<feature>-subpage/ajax/`.

**Directories:**
- Role boundaries use `admin/`, `instructor/`, and `learner/`.
- Shared browser code uses `js/`, `css/`, and `assets/` or `uploads/`.
- Service/domain code uses `classes/`.
- Scheduled jobs use `cron/`.

**PHP Symbols:**
- Classes use PascalCase; public methods use lowerCamelCase.
- Database-backed entity classes expose retrieval and mutation methods and often use an injected `PDO` or construct `Database`.

## Where to Add New Code

**New Learning Page:**
- Implementation: `modules/learning/pages/<role>/<feature>.php`
- Page-specific reads/mutations: `modules/learning/pages/<role>/ajax/`
- For nested tabs or subpages: `modules/learning/pages/<role>/<feature>-subpage/` plus its `ajax/` directory.
- Register/add navigation only in `modules/learning/classes/Page.php`; the router also discovers files recursively.

**New Role/Feature AJAX Endpoint:**
- Place co-located under `modules/learning/pages/<role>/ajax/` or the relevant `*-subpage/ajax/`.
- Begin with session/authentication checks and CSRF where the endpoint mutates state.
- Use prepared PDO statements and a named class in `modules/learning/classes/` for reusable logic.

**New Domain or Shared Service:**
- Place the implementation in `modules/learning/classes/`.
- Reuse `database/db.php`/`PDO` and `require_once` dependencies explicitly.
- Add role checks in the caller or in a shared bootstrap, not only in the presentation page.

**New AI Endpoint:**
- Place it beside `modules/learning/pages/admin/ai-assistant/ajax/`.
- Use `modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php` for session, role, schema, PDO, and audit setup.
- Keep provider logic in `modules/learning/classes/OpenRouterClient.php` or a dedicated AI service; do not embed provider calls in page markup.

**New Browser Feature:**
- Place scripts in `modules/learning/js/`; role-specific scripts may use `js/admin/`.
- Register dynamically loaded page scripts in `modules/learning/js/utils/page-init.js` or in the page itself.
- Place styles in `modules/learning/css/pages/`, `modules/learning/css/components/`, or `modules/learning/css/layout/` as appropriate.

**New Shared Layout Element:**
- Place partials in `modules/learning/includes/`.
- Include from `modules/learning/index.php` or a role/page shell.

**New Integration Endpoint:**
- Inbound: `modules/learning/api/inbound/`
- Outbound: `modules/learning/api/outbound/`
- Share authentication and transport validation through `modules/learning/classes/apiauth.php` and integration logging through `modules/learning/classes/integrationlog.php`.

**New Scheduled Job:**
- Place executable PHP in `modules/learning/cron/`.
- Use direct PDO setup and make destructive or restore operations explicit and externally scheduled.

**New SQL/Migration Artifact:**
- Add schema or database artifacts at repository root or under the module's existing update locations.
- Apply through the database export/import or admin schema endpoints when appropriate.

## Special Directories

**`modules/learning/uploads/`:**
- Purpose: Uploaded profile and Learning assets.
- Generated: Mixed; runtime user uploads are generated.
- Committed: Repository snapshot includes upload assets and `.htaccess`, but runtime uploads should be treated as deployment state.

**`modules/learning/cron/`:**
- Purpose: Scheduled maintenance logs/scripts.
- Generated: PHP scripts are source; `.log` files are runtime-generated.
- Committed: Source is committed; logs are runtime artifacts.

**`updates/`:**
- Purpose: Update tooling and generated update assets.
- Generated: Mixed.
- Committed: Repository contents are source/deployment artifacts.

**`.planning/codebase/`:**
- Purpose: GSD codebase analysis documents.
- Generated: Yes.
- Committed: Intended for planning context.

**`modules/learning/pages/*/ajax/`:**
- Purpose: Publicly reachable PHP endpoint directories.
- Generated: No.
- Committed: Yes.

---

*Structure analysis: 2026-11-26*
