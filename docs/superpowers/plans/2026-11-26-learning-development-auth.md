# Learning & Development Authentication Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:subagent-driven-development` (recommended) or `superpowers:executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add independent L&D passwords for existing HRMS employees while preserving employee-keyed L&D roles, sessions, and records.

**Architecture:** Add an L&D-only credential table and service keyed by `employee_id`; continue accepting employee ID/code and keep `ld_user_role` as the authorization source. Add temporary-password changes, admin provisioning/reset, a one-time operator CLI bootstrap, and a shared session guard covering authenticated page and AJAX entry points.

**Tech Stack:** PHP 8+, PDO with MySQL/MariaDB in the app, standalone PHP tests using the repository runner and PDO SQLite where practical.

**Spec:** `docs\superpowers\specs\2026-11-26-learning-development-auth-design.md`

## Global Constraints

- Never store or log plaintext passwords; use PHP `password_hash()` and `password_verify()`.
- Do not read, change, or authenticate against `user_account.password`; HRMS login behavior remains unchanged.
- Require a matching active `em_employees` record; use `employee_id` as the L&D session and data-ownership key.
- Store L&D authorization in `ld_user_role`; newly provisioned accounts get an explicit `learner` role, while bootstrap assigns `admin`.
- Require a password change before granting a full session after provisioning or reset.
- Do not add email recovery, public registration, hard-coded credentials, or a hard-coded employee 35.
- Do not import the supplied old dump or run migrations/bootstrap against a live database.
- Use only a dedicated test database for MySQL-backed HTTP/integration tests; the existing fixture requires a database name containing `test`.
- Preserve the pre-existing user edit in `modules\learning\login.php`.

## Review Focus

1. **Employee ID/code lookup:** numeric IDs and nonnumeric codes resolve to the intended active employee; cover both in `LearningAuthTest.php`.
2. **Credential separation:** only the L&D hash authenticates and HRMS password fields remain unchanged; cover in `LearningAuthTest.php`.
3. **Pending password change:** a temporary-password login cannot access ordinary pages or direct AJAX endpoints before changing the password; cover in the HTTP auth smoke test.
4. **Session invalidation:** password reset and employee deactivation block existing sessions on the next authenticated request, including direct AJAX calls; cover in `LearningSessionGuardTest.php` and HTTP smoke tests.
5. **Least-privilege provisioning:** new accounts receive explicit `learner` role, while CLI bootstrap grants one admin only and rejects invalid/inactive employees or repeat bootstrap; cover in `LearningAuthTest.php` and CLI tests.

---

### Task 1: Add L&D credential storage and service

**Files:**
- Create: `modules\learning\sql\ld_user_account.sql`
- Create: `modules\learning\classes\LearningAuth.php`
- Create: `tests\unit\LearningAuthTest.php`
- Modify: `tests\run.php`

**Interfaces:**
- `LearningAuth(PDO $pdo)`
- `authenticate(string $identifier, string $password): ?array` returns employee/session profile fields plus `password_change_required`, or `null` for a rejected login.
- `provision(int $employeeId, int $actorEmployeeId): string` creates an L&D credential with an explicit learner role and returns a one-time temporary password.
- `resetPassword(int $employeeId, int $actorEmployeeId): string` rotates the L&D password, marks change-required, and returns a one-time temporary password.
- `changeOwnPassword(int $employeeId, string $currentPassword, string $newPassword): void` handles an authenticated user's password change.
- `completeTemporaryPasswordChange(int $employeeId, string $newPassword): void` completes a change after the route has validated the restricted pending session.

- [ ] **Step 1: Write the failing credential-service tests.** Cover ID and code lookup, verification against only the L&D hash, inactive/missing employee rejection, missing L&D credential rejection, and explicit learner-role provisioning. Use an isolated SQLite fixture; never connect the tests to the app database.
- [ ] **Step 2: Run the targeted test to verify it fails.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth`

Expected: FAIL because the service/schema is not implemented.

- [ ] **Step 3: Implement the idempotent L&D schema and `LearningAuth` methods.** Key credentials by `employee_id`; include account-enabled, hash, force-change, lockout, last-login, and audit fields. Ensure the SQL is accepted by the existing L&D schema validator. Do not query or update HRMS password or lockout columns.
- [ ] **Step 4: Run the targeted test to verify it passes.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth`

Expected: PASS for credential lookup, separation, inactive-account, and provisioning cases. Session revocation is wired in Task 4.

- [ ] **Step 5: Commit the task.**

```powershell
git add modules\learning\sql\ld_user_account.sql modules\learning\classes\LearningAuth.php tests\unit\LearningAuthTest.php tests\run.php
git commit -m "feat: add L&D credential storage" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```

### Task 2: Switch L&D sign-in and require temporary-password change

**Files:**
- Modify: `modules\learning\login.php`
- Modify: `modules\learning\ajax\login.php`
- Create: `modules\learning\change-password.php`
- Create: `modules\learning\ajax\change-password.php`
- Create: `tests\http\learning-auth-smoke.php`
- Create: `tests\http\learning-auth-test-router.php`
- Modify: `tests\run.php`

**Interfaces:**
- Consumes: `LearningAuth::authenticate()`, `changeOwnPassword()`, and `completeTemporaryPasswordChange()` from Task 1.
- Produces: Normal L&D sessions only after successful L&D password verification and, where required, a successful temporary-password change.

- [ ] **Step 1: Write failing HTTP-flow tests.** Verify that a normal L&D password creates the employee session; an HRMS-only password does not; a temporary password creates only a pending-change session; and a pending session cannot access an ordinary authenticated route.
- [ ] **Step 2: Run the targeted HTTP test to verify it fails.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth_http`

Expected: FAIL because the login handlers still authenticate against `user_account.password`.

- [ ] **Step 3: Update both login paths to use `LearningAuth`.** Keep employee ID/code input, preserve optional HRMS `user_id` only as session metadata, use optional role/position joins, and do not establish `employee_id` for a pending password-change session.
- [ ] **Step 4: Add the password-change page and endpoint.** Support both authenticated self-service changes and the restricted pending-password flow. Require CSRF protection and password confirmation; on successful pending change regenerate the session ID and establish the standard employee session. Ensure the pending state grants access only to this flow.
- [ ] **Step 5: Run the targeted HTTP test to verify it passes.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth_http`

Expected: PASS for regular login, distinct L&D credential, pending-change restrictions, authenticated self-service change, and successful transition to a full session. If `LD_TEST_DSN` is unset, the DB-backed HTTP cases must report SKIP rather than connect to the app database.

- [ ] **Step 6: Commit the task.**

```powershell
git add modules\learning\ajax\login.php modules\learning\change-password.php modules\learning\ajax\change-password.php tests\http\learning-auth-smoke.php tests\http\learning-auth-test-router.php tests\run.php
# Stage only the intended authentication hunks from the pre-edited login.php.
git add -p modules\learning\login.php
git commit -m "feat: use L&D-specific sign-in" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```

### Task 3: Add admin provisioning, password reset, and first-admin CLI

**Files:**
- Modify: `modules\learning\pages\admin\user-subpage\role-control.php`
- Modify: `modules\learning\pages\admin\user-subpage\ajax\update-role.php`
- Create: `modules\learning\pages\admin\user-subpage\ajax\provision-ld-account.php`
- Create: `modules\learning\pages\admin\user-subpage\ajax\reset-ld-password.php`
- Create: `scripts\bootstrap-ld-admin.php`
- Modify: `tests\unit\LearningAuthTest.php`
- Create: `tests\unit\LearningAuthAdminTest.php`
- Modify: `tests\run.php`

**Interfaces:**
- Consumes: `LearningAuth::provision()` and `LearningAuth::resetPassword()` from Task 1.
- Produces: Admin-only account provisioning/reset endpoints and an operator-only CLI bootstrap that requires an existing active employee ID/code.
- `LearningAuth::bootstrapAdmin(int $employeeId): string` creates the initial admin credential and assigns the L&D admin role.

- [ ] **Step 1: Write failing authorization and bootstrap tests.** Cover non-admin denial, active-employee requirement, learner default, admin role only during bootstrap, one-time bootstrap rejection when an enabled L&D admin account already exists, and no employee-35 hardcoding.
- [ ] **Step 2: Run the targeted test to verify it fails.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth_admin`

Expected: FAIL because provisioning/reset/bootstrap entry points do not exist.

- [ ] **Step 3: Implement the admin controls and endpoints.** Use CSRF validation and current L&D admin authorization; show a generated temporary password once, never persist or log it, and keep role assignment in `ld_user_role`. Remove only the HRMS `user_account` prerequisite that would block an otherwise active L&D employee account.
- [ ] **Step 4: Implement `scripts\bootstrap-ld-admin.php`.** Reject web execution, require an explicit active employee ID/code, generate a strong temporary password and print it once, assign L&D admin, and fail closed if an enabled L&D admin account already exists unless explicit recovery mode is requested. Add `LearningAuth::bootstrapAdmin(int $employeeId): string` for the one-time role/account operation.
- [ ] **Step 5: Run the targeted test to verify it passes.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth_admin`

Expected: PASS for admin-only provisioning/reset and safe bootstrap behavior. Password-reset session revocation is verified in Task 4.

- [ ] **Step 6: Commit the task.**

```powershell
git add modules\learning\pages\admin\user-subpage\role-control.php modules\learning\pages\admin\user-subpage\ajax\update-role.php modules\learning\pages\admin\user-subpage\ajax\provision-ld-account.php modules\learning\pages\admin\user-subpage\ajax\reset-ld-password.php scripts\bootstrap-ld-admin.php tests\unit\LearningAuthTest.php tests\unit\LearningAuthAdminTest.php tests\run.php
git commit -m "feat: manage L&D credentials" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```

### Task 4: Enforce active/revoked-session checks across L&D requests

**Files:**
- Create: `modules\learning\classes\LearningSessionGuard.php`
- Modify: `modules\learning\classes\UserSession.php`
- Modify: `modules\learning\index.php`
- Modify: `modules\learning\page-loader.php`
- Modify: authenticated entry points under `modules\learning\pages\**\ajax\` and `modules\learning\ajax\`
- Create: `tests\unit\LearningSessionGuardTest.php`
- Extend: `tests\http\learning-auth-smoke.php`
- Modify: `tests\run.php`

**Interfaces:**
- `LearningSessionGuard::validate(PDO $pdo, int $employeeId, string $sessionToken): bool`
- `UserSession::revokeAll(int $employeeId): int`
- The guard checks active HRMS employment, enabled L&D credentials, and the current registered session's revoked state before endpoint-specific data access.

- [ ] **Step 1: Write failing guard and route tests.** Verify inactive employees, disabled L&D accounts, and revoked sessions are denied; verify a password reset revokes all registered sessions; verify direct AJAX calls cannot bypass the guard.
- [ ] **Step 2: Run the targeted guard test to verify it fails.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_session_guard`

Expected: FAIL because session state is not checked consistently across requests.

- [ ] **Step 3: Implement the shared guard and session revocation.** Check session/account/employment status before request-specific work. Integrate it into index/page-loader and every authenticated L&D PHP request entry point; wire `LearningAuth::resetPassword()` to `UserSession::revokeAll()`. Leave API-key-only cross-module endpoints unchanged.
- [ ] **Step 4: Run the targeted guard and HTTP tests to verify they pass.**

Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_session_guard`
Run: `C:\xampp\php\php.exe tests\run.php --filter=learning_auth_http`

Expected: Both filters PASS for active sessions and rejection/revocation after reset, employee deactivation, or account disablement, including direct authenticated AJAX requests. If `LD_TEST_DSN` is unset, DB-backed HTTP cases must report SKIP.

- [ ] **Step 5: Run the full repository test runner and lint changed PHP files.**

Run: `C:\xampp\php\php.exe tests\run.php`

Expected: PASS for the full suite. Run `php -l` on every changed PHP file; all must report no syntax errors. If any existing integration test requires an unset `LD_TEST_DSN`, report it as blocked and do not point it at the app database.

- [ ] **Step 6: Commit the task.**

```powershell
git add modules\learning\classes\LearningSessionGuard.php modules\learning\classes\UserSession.php modules\learning\index.php modules\learning\page-loader.php tests\unit\LearningSessionGuardTest.php tests\http\learning-auth-smoke.php tests\run.php
# Add only the individually inventoried authenticated endpoint files; never stage the whole pages directory.
git commit -m "fix: invalidate inactive L&D sessions" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```
