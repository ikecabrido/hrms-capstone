---
status: partial
phase: 01-ai-foundations-and-grounded-context
source:
  - 01-01-SUMMARY.md
  - 01-02-SUMMARY.md
  - 01-03-SUMMARY.md
  - 01-04-SUMMARY.md
  - 01-05-SUMMARY.md
started: 2026-11-26T06:10:00+08:00
updated: 2026-11-26T06:20:00+08:00
---

## Current Test

number: 2
name: Human UAT paused
expected: Human verification is outstanding.
awaiting: user response unavailable

## Tests

### 1. Evidence preview source, date, freshness, and warning readability
expected: |
  The evidence source, date, freshness, and stale/limited warning are readable in the
  context preview; personal profile fields are not displayed.
result: pass

### 2. Persisted workflow trace through apply
expected: |
  Create and advance a course job, then apply it on a later request.
  The persisted context, provider/job/authorization events, and writer audit should all
  show the exact same trace_id; the new apply request should not substitute a fresh trace.
result: blocked
blocked_by: user
reason: Human verification was requested, but no user response was available.

### 3. Provider retry and timeout behavior
expected: |
  An injected timeout/429 test should make exactly two attempts with max_retries=1,
  report one retry, and terminate after repeated timeout within the configured retry
  bound without making a live provider call.
result: blocked
blocked_by: user
reason: Human verification was requested, but no user response was available.

## Summary

total: 3
passed: 1
issues: 0
pending: 0
skipped: 0
blocked: 2

## Gaps
