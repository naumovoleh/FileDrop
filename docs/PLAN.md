# FileDrop implementation and test plan

The architecture and implementation plan were approved in [entry 004](AI_PROMPTS.md#004-implement-the-approved-filedrop-plan).
[Original brief](AI_PROMPTS.md#002-review-and-plan-filedrop)
and [scope revision](AI_PROMPTS.md#003-simplify-the-filedrop-plan) define the requirements.

## Product scope

- Upload one PDF or DOCX per asynchronous request, at most **10 MB**
  (10,000,000 bytes). Keep original names in MySQL and bytes on a private disk.
- Provide Upload and My Files. No accounts or previews. Only the owning
  session may list, download, rename or delete its documents. Show total
  file count, total storage used and each document's remaining lifetime.
- Deny access **24 hours after upload**. Run cleanup every minute. Manual
  and expired deletions each produce one logical RabbitMQ email request.
  The recipient comes from `.env`. No consumer, SMTP or email delivery.
- Use Laravel 13, PHP 8.4, MySQL, RabbitMQ, Blade, Bootstrap 5 and jQuery.
  Run all services and development tools in Docker Compose.

## Implementation decisions

### Data and ownership

Use standard Laravel database sessions. Store one random `owner_id` UUID
in the session on the first page visit. Require that session for uploads.
Never accept an owner from the browser or use the session cookie as a
document key. Keep CSRF protection, HttpOnly and SameSite cookies, Secure
over HTTPS and standard Laravel throttling. Session defaults are a browser
session cookie and a 24-hour idle limit. Explain that losing the session
ends access permanently, while expiry still runs.

Use MySQL InnoDB, UTC and whole-second `DATETIME` fields. Use Laravel's
testable clock for all decisions. Store UUIDs as `CHAR(36)`.

| Table | Columns | Indexes |
| --- | --- | --- |
| `documents` | `id` UUID, `owner_id` UUID, `disk`, `extension`, `original_name`, `display_name`, `size_bytes` unsigned integer, `uploaded_at`, `expires_at`, nullable `deletion_reason` | PK `id`, list `(owner_id, deletion_reason, uploaded_at, id)`, cleanup `(deletion_reason, expires_at, id)` |
| `notification_outbox` | `event_id` UUID, `document_id` UUID, `reason`, `recipient`, `deleted_at` | PK `event_id`, unique `document_id`, pending order `(deleted_at, event_id)` |

Keep Laravel's session and cache tables. No foreign key from the outbox
to deleted documents. A non-null deletion reason is the only pending marker.

### Pages and endpoints

Use Blade, web middleware, thin controllers, Form Requests and one Eloquent
visibility scope. Require session ownership, `deletion_reason IS NULL` and
`expires_at > now` for every user operation, including totals. Unknown,
foreign, pending and expired IDs give the same 404. Keep private responses
uncached. Escape names and exclude paths, owner IDs and secrets from responses.

| Route | Behavior |
| --- | --- |
| GET `/` | File picker and drop zone. Show size, type and session limits. |
| POST `/documents` | Submit one multipart `file` using jQuery and XHR upload events. Show actual transfer progress, then validation. Return 201 only after storage and metadata succeed. |
| GET `/my-files` | Newest first, 20 per page. Compute count and sum of bytes over **all** visible rows before pagination. Use the same cutoff for rows and totals. Show zero for an empty list. |
| GET `/documents/{id}/download` | Recheck visibility before opening the private stream. Serve an attachment with safe filename, canonical MIME and `nosniff`. An authorized stream may finish after expiry. |
| PATCH `/documents/{id}` | Allow only a trimmed display stem of 1–150 characters. Reject paths, controls and replacement suffixes. Lock and recheck visibility. Preserve original name, key, extension and timestamps. |
| DELETE `/documents/{id}` | Confirm in the UI. Return 204 on finalization, 202 if durably pending. Refresh rows and totals. |

Compute remaining time from server UTC and `expires_at`. Refresh the list
when the countdown reaches zero. The server always enforces the deadline.
Show actionable feedback for invalid input, oversized requests, session loss,
throttling and storage failures. Prevent duplicate submits.

### Upload and storage

1. Check upload success, actual nonzero size, safe basename, case-insensitive
   suffix, server fileinfo MIME and signature. Ignore the browser MIME.
   Allow multipart overhead in PHP and Apache, for example 12 MiB.
2. PDF requires `.pdf`, `application/pdf` and a leading `%PDF-` signature.
   This is a format check only. See [limitations](../README.md#limitations-and-deferred-work).
3. DOCX requires `.docx`, Word OOXML or ZIP MIME, ZIP signature and a readable
   ZipArchive. Require `[Content_Types].xml`, `_rels/.rels` and
   `word/document.xml`. Check the non-macro Word main content type and
   document root. Reject unsafe paths, duplicates, encrypted entries and
   obvious VBA parts. Never extract files or follow links.
4. Start with 1,000 entries, 50 MiB declared expanded total and 8 MiB per
   XML part read. Limit actual bytes streamed for inspected parts. Reject
   DTDs and disable external entities, network access and entity expansion.
5. Stream to Laravel Storage on `DOCUMENTS_DISK` (private local by default)
   under `documents/{uuid}.{extension}`. Use a fresh UUID per upload.
   Record the disk and metadata after a successful write. Set `uploaded_at`
   once and `expires_at` exactly 24 hours later. Duplicate names are allowed.
6. On write failure or confirmed insert rollback, remove only this attempt's
   partial or complete object. On uncertain commit, check MySQL before
   deleting anything. If still uncertain, leave the file in place.
   Log unresolved cleanup by UUID without sensitive data.
   Failed uploads produce no notification. No scheduled filesystem scan.

### Shared deletion and retries

Both the controller and `documents:cleanup` call `DocumentDeletionService`.

1. In a short transaction, lock the row for update and recheck eligibility
   with fresh time. HTTP requires a visible owned document. Cleanup claims
   due rows as `expired`. Commit the first reason (`manual` or `expired`)
   before touching storage. Pending rows stay hidden and keep their reason.
2. Delete the object outside SQL. Confirmed absence on a healthy disk counts
   as success. On disk or permission failure, leave the claim for retry.
3. Lock the pending row again. If gone, stop. In one transaction insert
   the outbox event and delete the metadata. A rollback leaves the pending
   row retriable even if the file is already gone.
4. Every minute, process pending rows and newly expired rows in ID chunks
   without offsets. Visit each candidate at most once per pass, log errors
   and continue past failures. Retry pending work next minute. No counters,
   retry timestamps or separate retry command.

### RabbitMQ

Use a small AMQP client such as php-amqplib. Snapshot the validated
`DELETION_NOTIFICATION_EMAIL` at finalization. Send persistent JSON to
the durable `filedrop.email.requests` queue using this v1 contract.

```json
{
  "schema_version": 1,
  "event_id": "718405da-7ec9-49bf-9567-1f5769fb3d5d",
  "type": "document.deleted",
  "recipient": "notifications@example.test",
  "document_id": "550e8400-e29b-41d4-a716-446655440000",
  "reason": "expired",
  "deleted_at": "2026-12-23T12:00:04Z"
}
```

Schedule `notifications:publish` every minute, independently of cleanup.
Limit each scheduled command to 45 seconds with a five-second termination
grace period and its own one-minute overlap lock. All publishers also
share a 60-second cache lock. Stop starting new sends after 35 seconds.
Declare the queue idempotently. Use the default exchange, the queue name
as routing key, mandatory routing and `message_id = event_id`.
Publish outside SQL with bounded waits.
Remove a row only after a positive [confirm](https://www.rabbitmq.com/docs/confirms)
with no return. Keep returned, nacked, timed-out or unconfirmed rows for the
next run. Stop the pass on broker outage. Target at-least-once delivery. Retries
reuse the payload and ID so a future consumer can deduplicate.

## Compose target

Start with `docker compose up -d --build`. Use a Node build stage for locked
frontend assets. No host runtimes or cron. Keep local secrets out of Git.

| Service | Responsibility |
| --- | --- |
| `settings` | Prepare local credentials and locked dependencies before the database and broker start. |
| `php` | PHP 8.4, Apache serving only `public/` on localhost:8080, Composer, pdo_mysql, zip, fileinfo, sockets and XML. |
| `init` | Wait for healthy MySQL, create a missing app key, check permissions, copy assets and migrate. Preserve existing settings. |
| `scheduler` | Same app image, dependencies, configuration and private volume as web. Run `php artisan schedule:work` with separate overlap protection for each command. |
| `mysql` | MySQL 8.4, persistent data, app user and database both named `filedrop` locally. |
| `rabbitmq` | Management image, stable node name, persistent data, dedicated credentials and Management UI on localhost:15672. |

Start web and scheduler after init succeeds even if RabbitMQ is offline.
Keep MySQL and AMQP internal. Check shared storage permissions and ensure
mounts preserve built assets. Verify startup twice without data loss.

## Milestones and acceptance

- [x] **M0** — Dockerized PHP CLI workspace, local skills and revised plan.
- [x] **M1** — Scaffold Laravel after approval. Verify clean Compose startup and baseline tests.
- [x] **M2** — Add migrations, session ownership, validation, private upload and a working list.
- [x] **M3** — Complete downloads, rename, manual deletion, expiry and transactional outbox.
- [x] **M4** — Publish to RabbitMQ and prove retry after outage. Verify the full lifecycle before polish.
- [x] **M5** — Refine frontend and UX. Verify drag and drop, keyboard controls, responsive layouts, progress, totals, countdowns, empty states and errors.
- [x] **M6** — Run final acceptance, verify the [local walkthrough](../README.md#local-lifecycle-check) and update documentation with observed results.
- [x] **Frontend follow-up** — Refine Upload and My Files, check the desktop and 390 px journeys and capture [screenshots](../README.md#screenshots).

Use the scaffold's test framework, an isolated MySQL test database, storage
fakes and representative real fixtures. Run focused tests, then
`docker compose run --rm php php artisan test`. Use the existing broker
with an isolated test vhost and verify the UI in a normal browser.
No additional permanent test services.

| Check | Required evidence |
| --- | --- |
| Upload | Accept valid PDF and DOCX at 10,000,000 bytes. Reject both at 10,000,001 bytes. Reject empty, oversized, mismatched, ordinary ZIP and unsafe XML samples. Failed writes and inserts leave no visible row or event. Verify compensation. |
| Ownership and CRUD | Two sessions cannot see or change each other's files or totals. Check pagination, attachment bytes and headers, immutable rename fields, expired sessions and CSRF. |
| Time and deletion | Freeze time. Assert exactly +24 hours. Test the second before expiry, at expiry and after, without cleanup. Repeat cleanup and delete attempts. Check missing files, temporary disk failure, outbox insert rollback and retained manual reason. Assert one logical event per deletion. |
| Publisher | Test both reasons, configured recipient, stable ID, nack, return and timeout. With real RabbitMQ, verify routing, persistence and recovery after unavailability using test-only settings. |
| Browser | Upload, rename, download and delete in a desktop and narrow viewport. Verify remaining time, all-page totals, session isolation and automatic removal using the README steps. |

Record results per milestone and commit locally. Publication requires separate approval.

## Verification record

- M1 — Compose configuration, build, first startup, platform checks and repeat
  startup passed. The repeat kept the same `.env`, migrations and private
  test file. Apache and the management interface responded. PHPUnit 12.5.50
  passed the isolated MySQL baseline (1 test, 5 assertions).
- M2 — UploadTest passed 26 tests. Full suite passed 27 tests with 153
  assertions. Verified PDF and DOCX uploads at the original size limit, session scoping,
  two-page totals, CSRF, invalid files, rollback and lost confirmation.
- M3 — LifecycleTest passed 8 tests, including prepare and finalization
  failures, isolation, attachment bytes and exact expiry boundaries.
  Full suite passed 35 tests with 268 assertions.
- M4 — Four publisher failure cases passed. Full suite passed 39 tests
  with 328 assertions. The isolated RabbitMQ integration test passed 27
  assertions. With the local broker stopped, two real deletion events stayed
  pending. Both IDs survived publication, requeue inspection and restart.
- M5 — Chromium at 1280 and 360 px passed upload, rename, download,
  delete, isolation, keyboard and layout checks. Confirmed real progress,
  validation, session loss, 413 and cross-page refresh. Full suite passed
  39 tests with 331 assertions.
- M6 — Clean checkout startup and the README walkthrough passed. MySQL
  enforced the cutoff before the minute tick. The scheduler removed bytes
  and metadata. Verified both reasons in RabbitMQ Management. Final Docker
  runs passed 42 tests (465 assertions) and 1 isolated broker test (27
  assertions). Platform checks, audits, Pint and JS syntax checks passed.
  No blocked milestones. Production work and publication remain deferred.
- Frontend follow-up — The [requested refinements](AI_PROMPTS.md#005-refine-the-filedrop-frontend)
  kept the existing API, Bootstrap 5, Blade and jQuery. Chromium verified both
  journeys at 1360 × 820 and 390 × 844, including real transfer progress,
  isolated sessions, keyboard and touch input, download bytes, validation
  and confirmations. When a file on another page expired during a rename,
  the draft stayed open and totals refreshed after closing the dialog.
  Automated axe checks passed after fixing contrast and an empty heading.
  Focused tests passed (39 tests, 416 assertions), followed by the full suite
  (43 tests, 476 assertions) and RabbitMQ integration (1 test, 27 assertions).
  Mobile checks used Chromium emulation. Physical devices and screen readers
  remain untested.

## Independent review and open work

The [2026-12-22 review](QA_REVIEW.md) verified the committed tree at
`94f02b0` in a disposable Compose project. Both suites passed again. The
review found failure cases outside the original acceptance checks.

- [x] **R1** — Both interrupted jobs recovered on the first eligible tick
  without clearing locks. A blocked cleanup was terminated within its budget.
- [x] **R2** — Restored `pull_policy: never`. Verified startup on a Linux
  volume owned by UID 1000 with mode 0755 and non-root application processes.
- [x] **R3–R6** — Verified a shared MySQL read snapshot, DOCX override
  namespace checks, Unicode separator trimming and HTML download guidance.
- [x] **Publisher** — A scheduled publisher excluded two manual runs.
  Two direct commands also competed after a broker outage. Six distinct
  events arrived once each across the checks. At-least-once delivery remains.

The [resolution record](QA_REVIEW.md#resolution-status) covers the
regressions and limitations. The default suite passed 47 tests with 514
assertions and RabbitMQ integration passed 1 test with 27 assertions.
Strict rejection of repeated scalar multipart fields remains outside this
change. Publication and production deployment are deferred.

### Independent release verification · 2026-12-22

No remaining blocker found for the local Compose release at `1e79631`.
[Verification details](AI_PROMPTS.md#008-independently-verify-release-readiness)
cover both clean stacks, the interrupted scheduler, competing publishers,
broker recovery and the browser lifecycle. Seven regression cases failed
on the original code and passed on the candidate. The Docker permissions
check passed separately. The default and integration suites passed again
with 47 tests (514 assertions) and 1 test (27 assertions), respectively.

Final AMQP reads found six distinct messages in one disposable stack and
five in the other, matching all eleven deletions. Both outboxes were empty.
This observation is consistent with the at-least-once contract. Native
Linux host and production verification remain outside this run.

### Local release candidate · 2026-12-22

- [x] Rechecked R1–R6 and publisher contention against the implementation
  and prior recovery evidence. The scheduler, permissions and publishing
  code are unchanged since the independent verification.
- [x] Fixed two additional cases. Upload stems containing only dots and
  Unicode separators now return 422 (`8092efd`). An unavailable disk
  configuration now gives the same private 503 guidance as a missing
  file (`1d5d05a`). Both regressions failed before the fixes and passed
  afterwards. Chromium confirmed both responses.
- [x] Verified the [README](../README.md) commands in a fresh export without
  local settings, assets or dependencies. Separate Docker names and ports
  kept the running project isolated. Both one-off services exited 0.
  Checked the three default URLs on the existing local stack.
- [x] Passed 49 default tests (527 assertions) and one real RabbitMQ test
  (27 assertions) after correction and again in the fresh export.
  The UID 1000 Docker check, Pint, Composer validation and platform checks,
  JavaScript syntax and both dependency audits passed.
- [x] Tested manual and accelerated expiry paths. Access ended before
  cleanup. Repeated Management API reads with requeue preserved both
  event IDs and matched the two document IDs, reasons and recipient.
  A separate expired PDF disappeared on the next scheduled cleanup.
- [x] Reviewed tracked files, Git exclusions, prompt text and documentation
  links. See [entry 009](AI_PROMPTS.md#009-prepare-the-local-release).

No open blocker for the local Compose scope. The [known limitations](../README.md#limitations-and-deferred-work)
still apply. Publication requires approval. Production deployment is deferred.

### Optional Make workflow · 2026-12-22

- [x] Added the [command reference](../README.md#command-reference) and
  [verified all 13 targets](AI_PROMPTS.md#010-add-optional-gnu-make-commands)
  on macOS with Docker Desktop. A fresh export started with `make setup`.
  Restart and down/up retained settings, documents and broker data.
  Both test suites and Pint passed. Linux container checks covered help
  and dry runs. Native Linux and Windows execution remain unverified.

### Decimal upload limit

The PHP rule supplies the 10,000,000-byte limit to the file picker.
In Edge, the static upload form running the application JavaScript accepted
both extensions at the limit and rejected each one byte over. The check
also covered byte, kB and MB labels. The updated Laravel upload tests
and full suite still need a run with Docker API access.
