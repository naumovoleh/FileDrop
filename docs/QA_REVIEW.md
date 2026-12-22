# FileDrop independent review · 2026-12-22

## Resolution status

**2026-12-22 · The release blocker identified in the original review is
resolved for the local Compose stack.** R1–R6 and publisher contention
were retested. The original decision and observations below describe
`94f02b0`. They are retained as development history.

| Finding | Resolution | Verification |
| --- | --- | --- |
| Working copy | Restored `never` in `compose.yaml`. This matches Git HEAD. | `docker compose config --quiet` passed. |
| R1 · Resolved · `ef622e2` | Each scheduled command uses GNU timeout with a 45-second limit, five-second kill grace and its own one-minute overlap lock. | Restarted the real scheduler with both queries blocked. Both jobs recovered automatically. Also held cleanup past its deadline. See below. |
| R2 · Resolved · `431fc4f` | The image entrypoint matches the checkout UID on Linux, prepares mounted volumes and Apache log pipes, then drops to `www-data`. | UID 1000, mode 0755 checkout on a Linux Docker volume. Both Apache and scheduler ran as UID 1000, `.env` was 0600, and HTTP returned 200. Docker Desktop bind mount also returned 200 as UID 33. See `tests/Docker/permissions.sh`. |
| R3 · Resolved · `b3f5506` | Both reads now run inside a short transaction with the same cutoff. Rendering occurs afterwards. | `DocumentListTest` committed a deletion on another MySQL connection between reads. The first page kept the row and its total. The next request showed zero. Requires the stack's repeatable-read isolation. |
| R4 · Resolved · `6f3f46a` | Match the main Override namespace with the content-types namespace. | The malformed fixture returned 422 in PHPUnit and Chromium. A valid DOCX uploaded and downloaded byte for byte. |
| R5 · Resolved · `2577044` | Strip Unicode separators at both edges before checking the stem and suffix. | Chromium returned 422 for a blank stem and a suffix followed by a nonbreaking space. A valid padded name downloaded as `Trimmed.pdf`. Control-character rejection remained covered. |
| R6 · Resolved · `9a4ac19` | HTML download failures now show retry guidance and a link back to My Files. JSON clients retain the 503 message. | Made an owned PDF unreadable. Chromium returned 503 with private no-store headers and a working return link. PHPUnit checked the missing object and JSON responses. |
| Publisher contention · Resolved · `278f6eb` | A shared 60-second cache lock covers the full publication pass. A monotonic 35-second cutoff leaves time for the last confirm. | Both manual versus scheduled and manual versus manual scenarios produced one copy per event in the observed runs. |

### Recovery evidence

The disposable stack used MySQL 8.4 and RabbitMQ with the database cache.
The times below are UTC. No manual lock clearing was used.

1. With one due file and one pending event, held write locks on the two
   tables. Ran `php artisan schedule:run` in the scheduler at 14:41:26.
   MySQL showed both reads waiting and three independent cache locks.
   Restarted the scheduler container and let the database locks release.
2. At 14:42:00 the overlap locks still applied. At 14:43:00 the scheduler
   ran both commands. The expired row and bytes disappeared. RabbitMQ
   received the original pending ID. The newly created expiry event stayed
   in the outbox until the next publication pass.
3. Held three outbox rows for update for 19 seconds. Started the scheduled
   commands and then two direct publishers while the first outbox delete
   waited. Both direct runs reported an active publisher. The three IDs
   arrived once each after releasing the rows.
4. In that same pass, held the documents table for 65 seconds. The blocked
   cleanup started at 14:43:23. Its PHP process and timeout wrapper had
   exited by 14:44:09 and the schedule lock was released. The MySQL server
   could still show the blocked read until the table lock was released.
5. Stopped RabbitMQ and manually deleted two more documents. Publication
   failed, both rows remained, and the publisher lock was released. Restarted
   the broker and held both rows for update for six seconds while starting
   two direct publishers. One sent both events and the other skipped.
   Final AMQP inspection found six messages with six matching IDs across
   all scenarios. The outbox was empty.

Five tests for R3–R6 failed on the original code and passed after the fixes.
The focused runs passed 38 tests (304 assertions) and 9 tests (210 assertions).
The full `docker compose run --rm php php artisan test` run passed 47 tests
(514 assertions). Adding `tests/Integration` as the test path passed the
separate RabbitMQ test (27 assertions). Pint passed 43 files. Composer
validation and platform requirements passed. Both suites passed again on
a fresh export of `ef622e2`. Repeating `docker compose up -d --build` kept
the same settings checksum and private test file visible to the scheduler.

The hard wall-clock limit applies to scheduled jobs. A manual publisher
checks the time before each send and may finish an in-flight operation.
An interrupted send after broker acceptance can still be retried with
the same event ID. Consumer deduplication remains necessary. The Linux
filesystem test ran inside Docker Desktop on macOS. A separate native
Linux host and production load were outside this verification.

## Upload limit revision

The current limit is **10 MB (10,000,000 bytes)**. The earlier review
used a binary size limit. Its HTTP observations below predate this change.
The revised tests cover both formats at the limit and one byte over.

## Original review

Reviewed `main` at `94f02b0` against [PLAN.md](../PLAN.md). No React/Inertia.js
detected — applying Laravel OWASP checklist only. The UI uses Blade and jQuery.

**Release decision — hold.** The local demo works. Restarting the scheduler
while a task is running can delay physical deletion or notification retries
by nearly a day. Fix R1 and repeat both restart tests before relying on
minute-by-minute processing. Resolve R2 before promising general Linux setup.
The review changed no application code, infrastructure or automated tests.

**Working copy only · startup blocker.** During the review an unrelated
uncommitted edit changed `compose.yaml:5` from `never` to `never3`.
`docker compose config --quiet` then failed validation. Restore a supported
policy such as the committed `never` and revalidate before a local restart.
The clean build and tests below used the committed configuration. The
working copy edit was preserved.

## Confirmed defects

### R1 · High · A scheduler restart can suppress a task for 24 hours

[`routes/console.php:7–8`](../routes/console.php#L7) uses the default
`withoutOverlapping()` lifetime of 1,440 minutes on both background commands.
The cache is persistent. If the container exits before the background
`schedule:finish` command, the lock survives its owner. In the installed
Laravel 13.48.0, see `ManagesAttributes.php:186`, `CacheEventMutex.php:42`
and `Event.php:893–899` under `Illuminate/Console/Scheduling`.

Reproduced twice in the disposable stack. With an expired document, hold
its MySQL row lock across a minute tick. Once cleanup is waiting, restart
`scheduler`, then release the row. Repeat separately with pending outbox
rows locked during publication. Inspect `cache_locks`, scheduler logs, files,
outbox and queue after the following tick.

- Cleanup retained **86,388 seconds** on its lock after restart. At the
  next tick only publishing ran. The expired row and bytes remained, with
  access still denied. Clearing the stale mutex let the next tick remove them.
- Publishing retained **86,393 seconds** after restart. Three events stayed
  pending through the next tick with a healthy broker. After clearing the
  mutex, direct publication drained all three. These are measured lock
  lifetimes and observed skipped ticks. The test did not wait a full day.

Bound the work per run and give each command an explicit lock lifetime
slightly longer than its enforced runtime budget. Keep independent locks.
Test interruption and automatic recovery within the agreed delay. For
manual recovery, stop scheduling, verify no instances are active, then
run `php artisan schedule:clear-cache` once before restarting. Clearing
mutexes indiscriminately can admit overlapping work.

### R2 · Medium · Clean setup requires write access as UID 33

[`compose.yaml:6–17`](../compose.yaml#L6), [`docker/php/Dockerfile:24`](../docker/php/Dockerfile#L24)
and [`docker/prepare.sh:4–9`](../docker/prepare.sh#L4). The checkout mount
replaces the image's writable workspace. On a Linux filesystem with a
UID 1000 checkout and mode 0755, running the original preparation script
as `www-data` failed at `cp` with `Permission denied` creating `.env`.
This was a permission reproduction inside the built Linux container.
The full Docker Desktop startup on macOS succeeded.

Support the checkout owner's UID/GID for writable development paths, including
app and credentials volumes, or isolate generated files in writable volumes.
Check permissions early and document supported setups. Verify on a native
Linux checkout without globally relaxing permissions or running Apache as root.

### R3 · Low · List rows and totals can describe different states

[`DocumentController.php:25–32`](../app/Http/Controllers/DocumentController.php#L25)
uses one cutoff but two autocommit queries. In a controller probe, a query
listener triggered a committed manual deletion on a second MySQL connection
after the aggregate. The returned view had **one file counted but zero rows displayed**. This was a controlled interleaving. Refresh fixes the display.

Read both queries inside one short repeatable-read transaction on this
MySQL setup. Keep the shared timestamp and render outside the transaction.
Test a deletion on another connection between the two reads.

### R4 · Low · Invalid DOCX main content declaration passes validation

[`DocxInspector.php:94–117`](../app/Services/DocxInspector.php#L94) checks
the namespace of the root but only the local name of the main `Override`.
Setting `xmlns=""` on that one element in the fixture returned HTTP 201.
The package lacks a Word main declaration in the required namespace.
Check the namespace on the matching child as well as its name and type.
Add a negative fixture. No macro execution or data exposure was demonstrated.

### R5 · Low · Blank display names and disguised suffixes are accepted

[`RenameDocumentRequest.php:21–34`](../app/Http/Requests/RenameDocumentRequest.php#L21)
trims ASCII spaces only. PATCH returned 204 for two nonbreaking spaces and
for `Report.pdf` followed by U+00A0. The first appeared as a visually empty
stem, the second as a double extension. The physical key and real extension
stayed intact. Trim Unicode space separators at both edges before validation,
retain control-character rejection and cover both inputs in PHPUnit.

### R6 · Low · Failed downloads lose the recovery message

[`documents.blade.php:37`](../resources/views/documents.blade.php#L37)
opens a regular link. [`DocumentController.php:49–53`](../app/Http/Controllers/DocumentController.php#L49)
sets an exception message, but the default HTML response to an unreadable
file showed only `503 Service Unavailable` in Chromium. The AJAX error
handler never runs. Provide a short HTML error with retry guidance and a
link to My Files, preserving HTTP 503 and private cache headers.

## Delivery semantics and optional improvements

- **Confirmed operational risk · Medium.** [`PublishNotifications.php:26–31`](../app/Console/Commands/PublishNotifications.php#L26)
  reads a batch without claiming it. The scheduler mutex does not cover
  the direct command in the [walkthrough](../README.md#local-lifecycle-check).
  To reproduce, hold two outbox rows for update for five seconds and start
  two direct publishers. Each reported two sends. RabbitMQ gained four
  messages with two distinct event IDs. Both copies of each event had the
  same ID. This meets at-least-once delivery and preserves one logical event
  per document. It can cause duplicate work even with successful confirms.
  Use one bounded command-level lock shared by direct and scheduled runs.
  Retain downstream deduplication by event ID for ambiguous confirmations.
- **Multipart edge case.** With two scalar parts named `file`, PHP exposed
  only the last to [`UploadDocumentRequest.php:27–33`](../app/Http/Requests/UploadDocumentRequest.php#L27).
  The response was 201 and only the second document was stored. Arrays and
  distinct extra fields are rejected. The one-stored-file limit holds.
  If every multi-part submission containing multiple files must fail, enforce
  cardinality before PHP collapses fields or use a counted array contract.
- **Code quality.** The visibility scope, Form Requests, locked rechecks,
  shared deletion service and outbox have distinct purposes. Keep the rename
  authorization lookup for uniform 404s and the second check after waiting
  for the lock. The original implementation repeated the size limit in JS
  and PHP. The upload form now receives the byte limit from the server.

## Requirements checklist

| Requirement | Verdict and evidence |
| --- | --- |
| Docker Compose, locked assets, persistent data | Passed on Docker Desktop with separate image, project name, ports and volumes. Both one-off services exited 0. Repeat build preserved the entire settings file, session, both database rows and file hashes. Web and scheduler also started with the broker stopped. See R1 and R2. |
| MySQL schema and UTC | Verified InnoDB, UUID columns, indexes including unique outbox document ID, UTC settings and an 86,400-second lifetime on both formats. |
| One private PDF or DOCX per upload | Both formats passed at the original HTTP upload limit. One byte over returned 422. Over the server limit returned 413. Checked private UUID paths, mode 0600, matching hashes and a 404 for a public storage URL. See R4 and the multipart edge case. |
| Upload failures and compensation | PHPUnit covered bad signatures, mismatches, empty files, ZIP and XML limits, DTD, encryption, unsafe paths, partial writes and insert failure. The lost-response test throws from a transaction event inside a test transaction. Actual connection loss during COMMIT remains unverified. |
| Session ownership and CSRF | Second Chromium context had zero totals and 404 for download, rename and delete. Aging database sessions removed access. Clearing cookies during upload gave a session error. Missing CSRF token without a same-origin header gave 419. Checked HttpOnly, SameSite and session cookie lifetime. HTTPS cookie and throttling were framework tests. |
| Upload and My Files | Chromium 159 at 1360 × 820 and 390 × 844. Picker and synthetic drop worked. A real upload reported 13%, 47%, 100%, then validation. Verified 20 + 1 pagination, identical all-page byte totals and automatic refresh when a document on page two expired. See R3. |
| Rename and download | Verified both formats byte for byte, canonical MIME, attachment, no-store and nosniff. PHPUnit checked immutable metadata and escaped names. See R5 and R6. |
| Manual deletion and retries | Cancel kept the row. Confirmation returned 204. Denying directory writes produced 202, hid the document and retained its bytes without an outbox event. Restoring access and running two cleanups produced one manual event. Two concurrent deletes and a rename returned 204, 404, 404 with one event. Outbox rollback and missing objects were also covered by PHPUnit. |
| Expiry and physical cleanup | PHPUnit exercised the second before, at and after the deadline. After shortening a real deadline, the countdown refreshed and all three operations returned 404 while bytes and metadata still existed. The next scheduled cleanup removed both. A separate six-second lock wait spanning expiry denied rename and delete. See R1. |
| Broker outage and recovery | Stopped RabbitMQ for manual deletion and kept it unavailable through expiry processing. Direct publication failed and the scheduled attempt logged a connection error. Both outbox rows survived. The next healthy tick drained them. AMQP reads matched both original IDs, reasons, recipient, schema, timestamp, message ID and persistent delivery mode. Both survived broker restart. The Management login page returned 200. Queue inspection used AMQP and the integration test used the management API. |
| Confirms and concurrent publishing | Real routing and durable queue verified in a temporary vhost. Nack, mandatory return followed by ack, timeout and missing confirm used mocks. Concurrent publication produced physical copies as described above. No consumer or SMTP required. |

## Verification commands and scope

Used a clean `git archive HEAD` export without local settings, assets or
dependencies. A temporary Compose override isolated the image tag and
localhost ports 38081 and 35673. Docker Desktop reused cached build layers.
No existing FileDrop database, storage volume or broker was used.

| Command in the isolated copy | Result |
| --- | --- |
| `docker compose config --quiet`, `docker compose up -d --build` twice, `docker compose ps -a` | Passed on macOS, PHP 8.4.29, Laravel 13.48.0, MySQL 8.4.13, RabbitMQ 4.4.2 |
| `docker compose run --rm php php artisan test tests/Feature/LifecycleTest.php` | 9 tests, 126 assertions passed |
| `docker compose run --rm php php artisan test` | 43 tests, 476 assertions passed with PHPUnit 12.5.50 on MySQL |
| `docker compose run --rm php php artisan test tests/Integration` | 1 additional test, 27 assertions passed |
| `docker compose exec -T php` with `php artisan route:list --json`, `php artisan schedule:list` | Six session routes plus health check, two independent minute jobs |
| `docker compose exec -T php` with `composer validate`, `composer check-platform-reqs`, `vendor/bin/pint --test`, `composer audit` | Passed, 42 files checked by Pint, no advisories reported |
| Node 22 container with `npm ci --ignore-scripts`, `npm audit`, `node --check public/app.js` | Passed, no advisories reported |
| `docker compose stop rabbitmq`, `docker compose start rabbitmq`, `docker compose restart rabbitmq`, `docker compose restart scheduler`, `docker compose up -d php scheduler` | See recovery, restart and offline startup observations above |

The focused suite is a subset of the default run. The integration directory
is separate in `phpunit.xml`. Keep both runs in acceptance checks. Prioritize
automated regressions for interrupted jobs, competing publishers, concurrent
list reads, malformed namespaces and whitespace-only stems. The restart,
concurrency and browser checks above were disposable probes. A second
reviewer checked R1, R4, R5 and concurrent publishing against source only.

**Untested** — full 24-hour wall-clock wait, actual loss of a MySQL commit
reply, sustained load, forced UUID collisions, full OOXML/PDF conformance,
malware detection, native Linux end-to-end startup, TLS deployment, proxy
settings, other browser engines, physical devices and assistive technology.
Dependency audit results apply only to the versions and time checked.
