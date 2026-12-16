# API Data Freshness Audit — Loop/Polling Analysis

**Project:** HRMS Capzy (Learning Module)  
**Audit Date:** 2026-12-16  
**Scope:** All cross-module data endpoints (5 outbound + 5 inbound)  
**Goal:** Identify staleness risks and determine where polling/refresh loops can be added so data is not served stale.

---

## 1. Executive Summary

| Finding | Count |
|---|---|
| Total data endpoints audited | 10 |
| Endpoints with **no** refresh/poll loop (client or server) | 10 |
| Endpoints relying on **push-only** inbound (no pull fallback) | 4 |
| Endpoints relying on **daily cron snapshots** (up to 24h stale) | 2 |
| Endpoints returning **live DB queries** (fresh on every call, but consumer may cache) | 5 |

**Bottom line:** None of the 10 endpoints has a built-in refresh loop. Data freshness depends entirely on the *caller* re-fetching. Consumers that cache responses will serve stale data indefinitely. The audit recommends adding delta-fetch support (`since`/`after`), freshness metadata in responses, and client-side polling loops where real-time-ish data is needed.

---

## 2. Endpoint-by-Endpoint Audit

### 2.1 Outbound APIs (Learning → other modules — data flows OUT)

Each of these is a `GET` JSON endpoint protected by `ApiAuth::requireAuth('learning-development')`. All query the live `payr_bcp` database at request time, so the *response itself* is fresh. The staleness risk is on the **consumer side** (Time & Attendance, Performance Management, Learning Compliance, Workforce Analytics) — if they cache the payload and never re-fetch, the data goes stale.

#### A. `get-workforce-analytics.php`
- **Path:** `modules/learning/api/outbound/get-workforce-analytics.php`
- **Method:** GET
- **Auth:** `X-API-Key` (workforce-analytics)
- **Params:** `department_id`, `date_from`, `date_to`
- **Data returned:** enrollment stats, top courses, skill gaps, completion trend, expiring certificates, risk summary, skill snapshots, knowledge-transfer paths
- **Staleness risk:** HIGH — aggregates many tables; snapshot_date reflects the last cron materialization (daily), not live enrollment changes
- **Loop feasible?** YES — add `since` (datetime) param for delta fetches; return `X-Data-As-Of` header; consumer polls every 15–60 min

#### B. `get-training-completion.php`
- **Path:** `modules/learning/api/outbound/get-training-completion.php`
- **Method:** GET
- **Auth:** `X-API-Key` / Bearer (learning-development)
- **Params:** `learner_id`, `course_id`, `status`
- **Data returned:** per-enrollment completion status, scores, certificate status, recommendation trail
- **Staleness risk:** MEDIUM — completion status changes whenever a learner finishes a course
- **Loop feasible?** YES — add `since` (completed_at/enrolled_at) delta param; return count + latest timestamp; consumer polls on a schedule

#### C. `get-learning-performance.php`
- **Path:** `modules/learning/api/outbound/get-learning-performance.php`
- **Method:** GET
- **Auth:** `X-API-Key` (learning-development)
- **Params:** `learner_id`, `course_id`
- **Data returned:** quiz performance aggregates, skill proficiency per learner
- **Staleness risk:** MEDIUM — new quiz attempts and enrollment completions change results
- **Loop feasible?** YES — add `since` (attempted_at) delta param; consumer polls after quiz submissions

#### D. `get-compliance-training-log.php`
- **Path:** `modules/learning/api/outbound/get-compliance-training-log.php`
- **Method:** GET
- **Auth:** `X-API-Key` (learning-development)
- **Params:** `employee_id`, `status`
- **Data returned:** compliance training completions with expiry dates, mapped to `lc_trainings`
- **Staleness risk:** HIGH — compliance expiry dates change; status flips from "In Progress" to "Expired" when deadline passes
- **Loop feasible?** YES — add `since` (enrolled_at/completed_at) delta param; consumer polls daily or on compliance deadline events

#### E. `get-attendance-data.php`
- **Path:** `modules/learning/api/outbound/get-attendance-data.php`
- **Method:** GET
- **Auth:** `X-API-Key` (learning-development)
- **Params:** `employee_id`, `conference_id`, `date_from`, `date_to`
- **Data returned:** conference attendance records mapped to `ta_attendance`
- **Staleness risk:** MEDIUM — attendance rows are created when a session is recorded; can be backfilled
- **Loop feasible?** YES — add `since` (scheduled_at/joined_at) delta param; consumer polls after each conference ends

---

### 2.2 Inbound APIs (other modules → Learning — data flows IN)

Each of these is a `POST` JSON endpoint (except `receive-employee-profile` which also supports `GET`). Protected by `ApiAuth::requireAuth` with module-specific keys. All use `IntegrationLog` for idempotency (external reference dedupe). Staleness risk: if the sending module fails to push, Learning never learns about the change — **there is no pull fallback**.

#### F. `receive-workforce-notification.php`
- **Path:** `modules/learning/api/inbound/receive-workforce-notification.php`
- **Method:** POST
- **Auth:** `X-API-Key` (workforce-analytics)
- **Payload:** notification_id, type, title, message, audience, [reference_type], [reference_id], [recipients], [data]
- **Idempotency:** `wa-notif-<notification_id>` via `ld_integration_event`
- **Staleness risk:** HIGH — push-only; if Workforce is down or the webhook fails, Learning has stale/empty risk/competency data
- **Loop feasible?** PARTIAL — Learning cannot poll Workforce (different module/schema). Mitigation: add a `GET /sync-status` endpoint so Workforce can confirm last successful push; add retry/redelivery for failed pushes

#### G. `receive-recognition-eligibility.php`
- **Path:** `modules/learning/api/inbound/receive-recognition-eligibility.php`
- **Method:** POST
- **Auth:** `X-API-Key` (employee-engagement)
- **Payload:** recognition_id, receiver_id, status, category, points
- **Idempotency:** `eer-rec-<recognition_id>`
- **Staleness risk:** MEDIUM — push-only; auto-enrolls learner in category-matched courses when approved
- **Loop feasible?** PARTIAL — add a `GET` listing endpoint so Learning can reconcile missing recognitions periodically

#### H. `receive-job-test-result.php`
- **Path:** `modules/learning/api/inbound/receive-job-test-result.php`
- **Method:** POST
- **Auth:** `X-API-Key` (recruitment)
- **Payload:** candidate_id, employee_id, test_name, score, passed, recommended_learning_path_id
- **Idempotency:** `lc-test-<employee_id>-<md5>`
- **Staleness risk:** MEDIUM — push-only; records assessment result and optionally auto-enrolls in learning path
- **Loop feasible?** PARTIAL — add a `GET` reconciliation endpoint so Learning can pull unprocessed test results

#### I. `receive-employee-profile.php`
- **Path:** `modules/learning/api/inbound/receive-employee-profile.php`
- **Method:** POST (snapshot) + GET (read live)
- **Auth:** `X-API-Key` (employee-management)
- **Payload (POST):** employee_id, first_name, last_name, email, department, position
- **Idempotency:** `em-profile-<employee_id>`
- **Staleness risk:** HIGH — documented as "read at time of use only; no local copy stored." The GET path reads live `em_employees`, so it is always fresh. The POST snapshot is stored but not used locally.
- **Loop feasible?** YES — the GET path is already live-read; add a `since` param to the GET for delta profile updates (department/position changes)

#### J. `receive-appraisal-data.php`
- **Path:** `modules/learning/api/inbound/receive-appraisal-data.php`
- **Method:** POST
- **Auth:** `X-API-Key` (performance-management)
- **Payload:** recommendation_id, employee_id, development_area, priority_level, status, recommendation_reason
- **Idempotency:** `pm-rec-<recommendation_id>`
- **Staleness risk:** MEDIUM — push-only; auto-invites employee to mapped courses when status = 'Approved'
- **Loop feasible?** PARTIAL — add a `GET` listing endpoint so Learning can pull unprocessed recommendations

---

## 3. Implementation Status

### ✅ Completed (Priority 1 — Outbound delta-fetch + freshness)

All 5 outbound endpoints now accept an optional `?since=YYYY-MM-DD HH:MM:SS` query parameter for delta/incremental polling, return an `X-Data-As-Of` response header, include `fetched_at` in the JSON body, and send `Cache-Control: no-cache, must-revalidate` to prevent browser caching of stale responses.

| Endpoint | `since` param | `X-Data-As-Of` header | `fetched_at` body field | Status |
|---|---|---|---|---|
| get-workforce-analytics.php | ✅ (aliased to `date_from`) | ✅ | ✅ | Implemented |
| get-training-completion.php | ✅ (filters `e.enrolled_at`) | ✅ | ✅ | Implemented |
| get-learning-performance.php | ✅ (filters `qa.attempted_at`) | ✅ | ✅ | Implemented |
| get-compliance-training-log.php | ✅ (filters `e.enrolled_at`) | ✅ | ✅ | Implemented |
| get-attendance-data.php | ✅ (filters `vc.scheduled_at`) | ✅ | ✅ | Implemented |

All 5 files pass `php -l` syntax validation.

### 📦 Reusable polling client

Created `modules/learning/js/utils/poll-data.js` — an ES-module-compatible polling helper that:
- Re-fetches on a configurable interval (default 60s)
- Sends the last seen `fetched_at` as `since` for delta fetches
- Only invokes `onUpdate` when data actually changed
- Exposes staleness via `onStale` callback when data exceeds `staleAfterMs` (default 30 min)
- Sends `X-API-Key` from a `<meta name="api-key">` tag or `window.LD_API_KEY`
- Uses `cache: 'no-cache'` to bypass browser cache

### 🔲 Pending (Priority 2 — Inbound pull/reconciliation GET branches)

The 4 push-only inbound endpoints still rely entirely on the sending module to push data. If a push fails, Learning data goes stale with no pull fallback. Recommended: add `GET` branches to:

- `receive-appraisal-data.php` — pull unprocessed `pm_training_recommendations` by `since`
- `receive-recognition-eligibility.php` — pull unprocessed recognitions by `since`
- `receive-job-test-result.php` — pull unprocessed job test results by `since`
- `receive-workforce-notification.php` — GET sync-status endpoint for last successful push

### 🔲 Pending (Priority 3 — Cron snapshot frequency)

`materialize-engagement-snapshots.php` and `materialize-skill-snapshots.php` run daily (up to 24h stale). Consider running every 15–30 min (they are idempotent via `ON DUPLICATE KEY UPDATE`) or triggering on enrollment/certificate/quiz state changes.

### 🔲 Pending (Priority 4 — Wire polling into dashboards)

Dashboards that consume outbound APIs should import `poll-data.js` and poll on an interval, displaying "Last refreshed" from `fetched_at` and labeling data stale when it exceeds the freshness threshold.

---

## 4. Staleness Risk Matrix (after Priority 1 changes)

| Endpoint | Direction | Fresh on every call? | Consumer caches? | Has poll loop? | Staleness risk | Recommended loop |
|---|---|---|---|---|---|---|
| get-workforce-analytics | Outbound | Yes (live SQL) | Likely | ✅ `since` + header | Medium→Low | Poll every 15–60 min with `since` |
| get-training-completion | Outbound | Yes (live SQL) | Likely | ✅ `since` + header | Medium→Low | Poll every 30 min with `since` |
| get-learning-performance | Outbound | Yes (live SQL) | Likely | ✅ `since` + header | Medium→Low | Poll every 30 min with `since` |
| get-compliance-training-log | Outbound | Yes (live SQL) | Likely | ✅ `since` + header | High→Medium | Poll daily with `since` |
| get-attendance-data | Outbound | Yes (live SQL) | Likely | ✅ `since` + header | Medium→Low | Poll after each conference |
| receive-workforce-notification | Inbound | N/A (push) | N/A | ❌ none yet | High | GET sync-status + retry |
| receive-recognition-eligibility | Inbound | N/A (push) | N/A | ❌ none yet | Medium | GET reconciliation |
| receive-job-test-result | Inbound | N/A (push) | N/A | ❌ none yet | Medium | GET reconciliation |
| receive-employee-profile | Inbound | Yes (GET is live-read) | No | ❌ none yet | High (POST snapshot unused) | GET already live; add `since` |
| receive-appraisal-data | Inbound | N/A (push) | N/A | ❌ none yet | Medium | GET reconciliation |

---

## 5. Example: Polling a dashboard with `poll-data.js`

```html
<!-- In your dashboard page, add the API key as a meta tag -->
<meta name="api-key" content="{{ $apiKey }}">

<script type="module">
  import { pollData } from './js/utils/poll-data.js';

  const stop = pollData(
    '/modules/learning/api/outbound/get-training-completion.php',
    { learner_id: 42 },
    (data, meta) => {
      document.getElementById('last-refreshed').textContent = meta.fetchedAt;
      renderTrainingTable(data);
    },
    {
      intervalMs: 60000,          // poll every minute
      staleAfterMs: 300000,       // flag stale after 5 minutes
      onStale: ({ endpoint, ageMs }) => {
        console.warn(`Data from ${endpoint} is ${ageMs / 1000}s old`);
      },
      onError: (err) => console.error('Poll failed:', err),
    }
  );

  // Cleanup when navigating away:
  // window.addEventListener('beforeunload', stop);
</script>
```

---

## 6. Example consumer-side call (delta fetch)

```http
GET /modules/learning/api/outbound/get-training-completion.php?since=2026-12-15 09:00:00
X-API-Key: <learning-development-key>
```

Response includes:
```http
X-Data-As-Of: 2026-12-16 10:15:30
Cache-Control: no-cache, must-revalidate
```

```json
{
  "success": true,
  "data": [...],
  "count": 12,
  "fetched_at": "2026-12-16 10:15:30",
  "filters": { "since": "2026-12-15 09:00:00" }
}
```

---

## 7. Implementation Checklist

- [x] Add `since`/`after` datetime param to `get-workforce-analytics.php`
- [x] Add `since`/`after` datetime param to `get-training-completion.php`
- [x] Add `since`/`after` datetime param to `get-learning-performance.php`
- [x] Add `since`/`after` datetime param to `get-compliance-training-log.php`
- [x] Add `since`/`after` datetime param to `get-attendance-data.php`
- [x] Add `X-Data-As-Of` / `fetched_at` freshness header to all 5 outbound endpoints
- [x] Create `js/utils/poll-data.js` reusable polling helper
- [ ] Add GET reconciliation branch to `receive-appraisal-data.php`
- [ ] Add GET reconciliation branch to `receive-recognition-eligibility.php`
- [ ] Add GET reconciliation branch to `receive-job-test-result.php`
- [ ] Add GET sync-status branch to `receive-workforce-notification.php`
- [ ] Add `since` param to `receive-employee-profile.php` GET branch for delta profile pulls
- [ ] Wire polling into dashboards that consume outbound APIs
- [ ] Increase cron frequency for engagement/skill snapshots (daily → every 30 min)
- [ ] Add "stale data" UI label when `fetched_at` exceeds freshness threshold

---

## 8. Files Referenced

**Outbound endpoints:**
- `modules/learning/api/outbound/get-workforce-analytics.php`
- `modules/learning/api/outbound/get-training-completion.php`
- `modules/learning/api/outbound/get-learning-performance.php`
- `modules/learning/api/outbound/get-compliance-training-log.php`
- `modules/learning/api/outbound/get-attendance-data.php`

**Inbound endpoints:**
- `modules/learning/api/inbound/receive-workforce-notification.php`
- `modules/learning/api/inbound/receive-recognition-eligibility.php`
- `modules/learning/api/inbound/receive-job-test-result.php`
- `modules/learning/api/inbound/receive-employee-profile.php`
- `modules/learning/api/inbound/receive-appraisal-data.php`

**Cron (snapshot freshness):**
- `modules/learning/cron/materialize-engagement-snapshots.php`
- `modules/learning/cron/materialize-skill-snapshots.php`

**Auth / logging:**
- `modules/learning/classes/apiauth.php`
- `modules/learning/classes/integrationlog.php`

**Frontend:**
- `modules/learning/js/utils/main.js` (SPA page loader — no data polling currently)
- `modules/learning/js/layout/realtime.js` (clock only, no data refresh)
