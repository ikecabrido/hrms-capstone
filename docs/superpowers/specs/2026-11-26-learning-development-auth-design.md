# Learning & Development Authentication Design

**Status:** Proposal pending user approval

## Intent

Allow employees to sign in to Learning & Development (L&D) with their existing HRMS employee ID or employee code, but with a password managed independently by L&D. This supports module-specific access without changing an employee's HRMS password.

The supplied old `bcp_deployment.sql` contains 20 HRMS accounts (user IDs 1–20, mapped to employee IDs 1001–1020). It has no user ID, employee ID, or employee code `35`, and predates `ld_user_role`. The current local database probe also found no employee/account/role mapping for 35. This design cannot make 35 sign in until a matching active employee record exists in the database used by the site. The old dump must not be imported into the live database as a login fix.

## Goals

- Authenticate L&D with a separate password hash keyed to an existing active HRMS employee.
- Accept the existing employee ID or employee code as the login identifier.
- Preserve `employee_id` as the L&D session and data-ownership key.
- Preserve `ld_user_role` as the source of L&D-specific role assignments.
- Let L&D admins provision access and reset another employee's L&D password.
- Require a password change after account creation/reset; let signed-in users change their own L&D password.
- Bootstrap the first L&D admin through a one-time operator-only CLI command.
- Revoke L&D sessions after password reset and invalidate sessions when the linked HRMS employee becomes inactive.
- Assign an explicit L&D `learner` role to newly provisioned accounts; the bootstrap command assigns `admin`.
- Keep HRMS password hashes and login behavior untouched.

## Non-goals

- Supporting identities without an `em_employees` record.
- Creating or restoring employee 35 from the old database dump.
- Changing HRMS passwords, lockouts, or account management.
- Email-based password recovery, public registration, or email delivery.
- Changing L&D learning features or the active AI Foundations phase.
- Running schema migrations or the bootstrap command against any database as part of this design.

## Approaches considered

1. **Keep shared HRMS password authentication.** This matches current code but does not provide the requested independent L&D password.
2. **Add password fields to `ld_user_role`.** This mixes credentials with authorization and makes account lifecycle depend on role assignments.
3. **Add an L&D credential table keyed by employee ID.** Chosen direction: separate L&D password storage, retain employee-keyed sessions/data, and leave the L&D role table separate.

## Proposed design

### Credential storage and login

Add an idempotent schema migration for `ld_user_account`, keyed by `employee_id` and related to `em_employees`. Store only a password hash (using PHP's password hashing APIs), password-change-required state, failed-attempt/lockout state, last-login time, and creation/update audit fields. Never store or log plaintext passwords.

The login accepts either an employee ID or employee code, requires an active `em_employees` record and an L&D credential row, and verifies only the L&D hash. It must not read or update `user_account.password`, `failed_login_attempts`, `locked_until`, or `last_login`. Role/position/department joins are optional profile data and must not prevent authentication when their related row is missing. Existing L&D role resolution continues through `LearningRole` and `ld_user_role`.

On normal sign-in, regenerate the session ID and populate the existing employee identity and profile session fields. Keep `employee_id` authoritative. Preserve the HRMS `user_id` session value when an associated `user_account` exists; it may be null otherwise, as `UserSession` already accepts a nullable user ID. Record L&D login time in `ld_user_account`.

### Temporary passwords and password changes

L&D admins can create L&D access for an active employee and reset another employee's L&D password through the existing L&D user/role administration surface. Provisioning or reset generates a strong temporary password, shows it once, marks the credential as requiring a change, and does not expose it again. The admin communicates it out of band; no email workflow is introduced.

A temporary-password login creates only a restricted pending-change session, without `employee_id`, and redirects to a dedicated password-change flow. Existing L&D pages and APIs therefore continue to reject the pending session. After a successful password change, regenerate the session ID and establish the normal employee session. Signed-in users can change their own L&D password. Use CSRF protection, password confirmation/validation, generic login errors, and bounded per-account lockout without modifying HRMS lockout state.

After an L&D admin resets a password, revoke all of that employee's registered L&D sessions. If the linked HRMS employee becomes inactive, reject and invalidate the L&D session on its next authenticated request, not merely on a later sign-in. New accounts receive an explicit `learner` entry in `ld_user_role` so they do not inherit an HRMS role; an admin can promote them through existing L&D role controls.

Use a shared session guard for every authenticated L&D request, including direct AJAX endpoints. The guard checks that the employee remains active, the L&D credential remains enabled, and the registered session has not been revoked before request-specific data access.

### First-admin bootstrap

Provide a one-time CLI bootstrap restricted to command-line execution. It accepts an existing active employee ID/code, creates the L&D credential with a temporary password, and assigns the L&D admin role. It fails closed if an L&D admin already exists; it must not hard-code employee 35 or embed a default password. The operator must supply the actual employee identifier from the current target database. If all L&D admins later lose access, the same operator-only recovery path may be used under an explicit recovery mode.

### Compatibility and directly related changes

- Update both the L&D login page and its AJAX endpoint consistently; the current page and endpoint both authenticate against `user_account.password`.
- Update the common password-change/pending-session flow and the L&D admin credential controls.
- Keep role management in `ld_user_role`; do not store role in the credential table.
- Remove the existing `user_account`-presence prerequisite from L&D role controls only if it blocks an active employee with a valid L&D credential; continue requiring an active `em_employees` record.
- Do not alter unrelated pre-existing edits in `modules/learning/login.php`.

## Constraints and verification

- The browser's exact server error has not been reproduced. A dummy invalid-ID request returned the normal invalid-credentials response; this does not prove the successful-authentication path is healthy.
- The old dump and current local database do not contain employee 35. Test coverage must use fixtures for an active mapped employee and must not require the user's real credentials.
- Add focused tests for ID/code lookup, separate-hash verification, inactive/missing employee rejection, explicit learner-role provisioning, temporary-password gating, session identity, session revocation, and admin-only provisioning/reset.
- Run the repository's focused PHP tests and lint for changed files; do not execute the old dump or bootstrap command against a live database during tests.

## Builder decisions

- Select a clear L&D-specific account status and temporary-password UX consistent with existing UI patterns.
- Choose password minimums and lockout thresholds consistent with established project policy where available; document any new values.
- Keep the operator CLI prompt secure (no password in arguments, environment output, or logs).
- Confirm the target database schema supports the employee relationship and optional HRMS `user_id` mapping before writing the migration.
