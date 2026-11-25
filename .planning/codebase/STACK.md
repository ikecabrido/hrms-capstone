# Technology Stack

**Analysis Date:** 2026-11-26

## Languages

**Primary:**
- PHP 8.2.x - Server-rendered pages, session/authentication, JSON AJAX endpoints, database access, and AI integration. The installed XAMPP CLI is PHP 8.2.12.
- JavaScript (browser ES5/ES6 features) - Interactive UI behavior and `fetch()`-based AJAX calls in `modules/learning/js/` and root `login.js`.
- SQL - MariaDB/MySQL schema and application queries; schema snapshots are in `ld_database_2026-10-27_183230.sql`, `ld_schema_2026-10-27_185738.sql`, and `updates/*.sql`.
- HTML/CSS - Server-rendered PHP templates with plain CSS under `styles.css`, `modules/learning/css/`, and module/page markup.

**Secondary:**
- Shell/cron PHP - Scheduled maintenance scripts in `modules/learning/cron/`.

## Runtime

**Environment:**
- XAMPP on Windows for local development; PHP 8.2.12, Apache, and MariaDB 10.4.32 observed in the local runtime.
- Browser runtime for vanilla JavaScript, CSS, and server-rendered PHP.

**Package Manager:**
- No Composer, npm, Yarn, or pnpm manifest detected.
- Lockfile: Not applicable; frontend and PHP dependencies are vendored or loaded through CDN/plain PHP.

## Frameworks

**Core:**
- No application framework detected. This is a custom procedural/object-oriented PHP application.
- Page routing is convention-based through `modules/learning/page-loader.php` and module `index.php` files; the learning module receives a `page` query value and loads PHP page files dynamically.
- UI rendering uses PHP templates with direct HTML and inline PHP, plus vanilla JavaScript.

**Testing:**
- No PHPUnit/Jest/Vitest configuration or standard test suite detected.
- `OpenRouterClient` includes injectable transport/key/sleep closures for deterministic tests, but a complete test framework is not present.

**Build/Dev:**
- No build system or transpiler detected.
- Static CSS and JavaScript are served directly.
- Database setup and migrations are SQL/script driven rather than framework migrations.

## Key Dependencies

**Critical:**
- PHP PDO - Database abstraction; all primary application data access is written against PDO MySQL DSNs.
- `pdo_mysql` - MariaDB/MySQL driver used by PDO.
- PHP cURL extension - Outbound HTTP calls for the OpenRouter API and API key/model tests.
- PHP OpenSSL extension - AES-256-GCM encryption for stored AI provider keys via `modules/learning/classes/AISecretBox.php`.
- PHP mbstring - Unicode-aware validation and trimming in AI endpoints and course context handling.
- PHP JSON extension - JSON parsing/encoding for AJAX endpoints and provider payloads.

**Infrastructure:**
- Apache/XAMPP - Local web server and PHP execution environment.
- MariaDB/MySQL - Main application database.
- Font Awesome 6.5.1 - Icons loaded from cdnjs in `modules/learning/includes/header.php`.
- Google Fonts - Inter/Sora and related fonts loaded in learning pages.
- Quill 1.3.7 - Rich-text editor loaded in `modules/learning/pages/instructor/elearning-subpage/lesson.php`.
- html2canvas and jsPDF - Certificate/transcript PDF or image export on public/certificate pages.
- YouTube embeds - Lesson video content uses YouTube embed URLs in `modules/learning/pages/learner/study-subpage/lesson.php`.

## PHP/MySQL Patterns

**Database connection:**
- `database/db.php` defines the `Database` class. It resolves `db_config.php` from the project root or parent directory, then `DB_HOST`/`DB_PORT`/`DB_NAME`/`DB_USER`/`DB_PASS` environment variables, and finally hard-coded local development defaults.
- The local default DSN is MySQL/MariaDB with `charset=utf8mb4`; `database/db.php` sets `PDO::ERRMODE_EXCEPTION` and associative-fetch defaults.
- `database/db2.php` is a separate legacy/demo connection with a `demo` database default and `Database2`.
- SQL uses prepared statements and named placeholders for most application queries. Some maintenance scripts and administrative SQL use direct `PDO::query()` calls.

**Schema organization:**
- The `ld_` prefix identifies Learning & Development tables, for example `ld_course`, `ld_enrollment`, `ld_ai_api_key`, `ld_ai_model`, `ld_ai_setting`, `ld_ai_course_job`, and `ld_integration_log`.
- HR/core tables use prefixes such as `em_` (`em_employees`, `em_roles`, `em_departments`) and `user_account`.
- AI schema readiness is declared centrally in `modules/learning/classes/AIConfig.php::REQUIRED_TABLES` and checked through `information_schema.tables`.

**Application conventions:**
- Reusable domain behavior is organized into classes under `modules/learning/classes/`.
- Data mutation is primarily implemented in PHP AJAX endpoints under `modules/learning/pages/**/ajax/`.
- Pages are PHP entry files; JavaScript calls relative or computed AJAX endpoints using `fetch()`.
- Sessions carry employee ID, role, department, and role name. CSRF state is carried in `$_SESSION['csrf_token']`.

## Configuration

**Environment:**
- Database: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
- AI: `LD_AI_*` environment variables are read through `AIConfig::value()`.
- AI master-key configuration: `LD_AI_MASTER_KEY` or `LD_AI_MASTER_KEY_FILE`; `LD_AI_FINGERPRINT_PEPPER` and `LD_AI_BASE_URL` are also supported by the same generic `LD_AI_*` convention.
- AI deployments may set `LD_AI_CONFIG_FILE` to point to an optional PHP array configuration file outside the webroot.

**Build:**
- No package/build configuration detected.
- SQL is the deployment mechanism for schema/bootstrap changes.
- Runtime configuration defaults live in `database/db.php`, `modules/learning/classes/AIConfig.php`, and `modules/learning/classes/AIAdminSettings.php`.

## Platform Requirements

**Development:**
- XAMPP/Apache with PHP 8.2 or compatible.
- Required PHP extensions/modules: PDO, pdo_mysql, cURL, OpenSSL, mbstring, and JSON.
- MariaDB/MySQL reachable through `database/db.php` configuration.
- A writable session store and PHP session support.
- For AI use: configured master key, encrypted/provider key row, enabled model, and required `ld_ai_*` tables.

**Production:**
- Apache/PHP web server deployment or compatible XAMPP-style PHP hosting.
- MariaDB/MySQL database and HTTPS recommended for session, CSRF, and external API traffic.
- Outbound HTTPS access to `https://openrouter.ai/api/v1`.
- Provider secrets must remain outside version control through environment variables or an external PHP configuration file.

---

*Stack analysis: 2026-11-26*
