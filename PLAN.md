# FileDrop implementation and test plan

**Status — proposed for review, 2026-12-22.** Only the tooling and planning
work is complete. Wait for approval to implement. Publication requires
separate approval. The original brief is [prompt 003](AI_PROMPTS.md#003-review-and-plan-filedrop).

## 1. Scope supplied by the user

| ID | Required behavior |
| --- | --- |
| R1 | Upload PDF and DOCX asynchronously, at most 10 MiB per file. Validate extension, size, MIME, signature and actual format, including the ZIP container. |
| R2 | Provide clean, modern, responsive SaaS-style Upload and My Files pages. Support drag and drop, real progress, clear feedback, listing, secure download, display name editing and manual deletion. No previews. |
| R3 | No accounts. Associate uploads with the current browser session and enforce ownership server-side on every user operation. |
| R4 | Store metadata, including original names, in MySQL. Use Laravel private storage, UUID filenames and a configurable disk. Start locally and leave S3 for later. Renames preserve physical name, extension and expiry. |
| R5 | On success set a UTC expiry exactly 24 hours later. Deny access at expiry. Use Laravel Scheduler every minute for cleanup. Share `DocumentDeletionService` between HTTP and scheduled deletion. Reasons are `manual` and `expired`. Handle races, missing objects and partial failures. |
| R6 | Both deletion reasons generate a JSON email request through RabbitMQ. Configure the recipient in `.env`. Include Management UI and recover from broker outages. Producer only. Exclude SMTP, a consumer and actual delivery. |
| R7 | Laravel 13, PHP 8.4, MySQL, RabbitMQ, Blade, Bootstrap 5 and jQuery. Docker Compose runs everything including scheduling, persistent data and shared storage. Target `docker compose up -d --build` without host runtimes or cron. |
| R8 | Automated tests cover the lifecycle, security boundaries, validation, isolation, publishing and recovery. Exercise expiry without a 24-hour wait. |

## 2. Review and proposed product decisions

Everything below is a recommendation unless already specified above.
These defaults let an implementer proceed once the plan is approved.

| Decision for review | Proposed default and consequence |
| --- | --- |
| Session lifetime | Use a browser-session cookie with a 24-hour server idle limit. Closing the browser usually ends access, though session restore can preserve cookies. Clearing cookies or losing the session loses access permanently. Show this before upload, especially on shared computers. Cleanup still runs. |
| Upload behavior | One file per request. Reject multi-file drops with guidance. Allow duplicate names and repeated content as independent documents. Do not silently retry an ambiguous upload. Check My Files first. |
| Format compatibility | Reject encrypted documents, macro-enabled Word content, malformed packages and PDFs needing parser recovery. Some otherwise readable files will fail. Validate the proposed resource limits against real exports before release. |
| Rename | Edit the stem only. Show the fixed suffix separately. Keep the original basename private and immutable. Downloads use the current display name. |
| Expiry boundary | At the deadline, deny new access even if the scheduler is down. Let an already authorized, opened stream finish. A minute timer cannot guarantee physical erasure at the exact second. Target the first healthy run for normal load. |
| Notification | One logical request per finalized deletion, including an already missing file. Normally publish on the next scheduled run. Use the same configured recipient for both reasons. Omit filenames and session details. Accept possible duplicate deliveries with a stable event ID. |
| Abuse and retention | Start with 10 uploads/minute per session and 30/minute per IP, plus disk and backlog alerts. Limits are tunable. Monitor free space and reject uploads before exhausting storage. Confirm capacity, hard quotas, scanning needs and broker retention before public exposure. No automatic message eviction by default. |

## 3. Application boundaries

Use one Laravel application and its scheduler, one MySQL database and one
RabbitMQ broker. Keep the request asynchronous in the browser. The server
validates and stores the file before returning success. No upload worker,
queue framework adapter, repository layer, SPA or separate API is needed.

- Route through Laravel's web middleware. Use Blade for pages, Form Requests
  for input and focused rules for PDF and DOCX. Keep controllers thin.
- Use Eloquent for Document and the pending notification table. Use PHP
  backed enums for format and deletion reason. Centralize visibility in one
  owner-and-time query scope. Keep HTTP identity out of scheduled work.
- Put upload storage and compensation in one action. Put deletion transitions
  and storage removal in `DocumentDeletionService`. Only the scheduled
  outbox command needs an AMQP publisher. Use a narrow publisher interface
  for broker failure tests.
- Use immutable UTC times from Laravel's testable clock. Set PHP, Laravel
  and the MySQL connection to UTC. Preserve microseconds across writes and
  comparisons. Serialize API times as ISO 8601 UTC and render in local time.

### Browser identity and HTTP contract

Use database sessions and the database cache for locks and throttling.
Generate a random 32-byte owner token once per server session when either
page first loads. Store its SHA-256 digest on documents. Never accept ownership
from a submitted field or put the token in HTML, URLs, logs or browser storage.
Preserve the token across session ID rotation. Use [session blocking](https://laravel.com/docs/13.x/session#session-blocking)
for competing initialization and upload requests in the same session.
Require the session established by the page before mutation. If lost, reload
with an explanation. Never recover ownership from a document ID.

Schedule pruning of expired session records and keep the session payload
minimal. Avoid retaining session IP or user-agent data beyond its purpose.
Use a project-specific, host-only HttpOnly session cookie, SameSite=Lax,
Secure over HTTPS. Keep CSRF protection on every mutation and send the
token with same-origin AJAX. Disable caching of private pages, JSON and files
with `Cache-Control: private, no-store`. Revalidate My Files on history restore.
Avoid logging names, document contents, request bodies, tokens or recipients.

| Request | Successful result |
| --- | --- |
| GET `/` | Upload page with file picker, drop target, limits and session warning. |
| POST `/documents` | Multipart field `file`. Return 201 JSON only after storage and database success. |
| GET `/my-files` | Blade list of visible documents, newest first, 20 per page with stable ordering. |
| GET `/documents/{id}/download` | 200 attachment, validated content type and size, safe filename and `X-Content-Type-Options: nosniff`. |
| PATCH `/documents/{id}` | Only `display_name` is editable. Return 200 with the new representation. |
| DELETE `/documents/{id}` | 204 when finalized, 202 when deletion is durably pending. Never imply email was sent. |

The browser representation contains only UUID, display stem, extension, size
in bytes, upload time and expiry. All item lookups require matching owner,
no pending deletion and `expires_at > now`. Include these predicates in the
list query and its count. A UUID is a locator. It grants no permissions.
Unknown, foreign, pending and expired IDs give the same 404 with valid CSRF,
including when rename input is invalid. No existence checks on disk first.

For download, use a short row lock to recheck visibility and open the local
read stream, recheck time before authorizing, then release the lock before
sending bytes. Bound the open operation and revisit this strategy for remote
storage. Return 404 for confirmed absence and log an anomaly. Return 503 on
storage failure. Never serve a public URL, preview, or long-lived signed link.
Use the framework's attachment header builder with a safe ASCII fallback.

Trim names, allow ordinary Unicode, spaces, hyphens, underscores and internal
dots, limit the stem to 1–150 characters and the final filename to 255 UTF-8
bytes. Reject controls, bidi overrides, separators, empty or dot-only names,
trailing dots and a submitted `.pdf` or `.docx` suffix on rename. Escape
output in Blade and use text nodes in jQuery. Rename under a short row lock and recheck
visibility after waiting. Concurrent valid renames use the last committed edit.

Handle invalid input (422 with field errors), oversized HTTP bodies (413),
stale CSRF (419), throttling (429) and unavailable dependencies (503) with
clear, safe feedback. Treat a network failure as an unknown outcome.

### Frontend behavior

Use Bootstrap 5 and local, locked assets. Use the full jQuery build with
[AJAX](https://api.jquery.com/jQuery.ajax/), FormData and the browser's
[XHR upload progress events](https://developer.mozilla.org/en-US/docs/Web/API/XMLHttpRequest/upload).
Display a percentage only when total bytes are known. At transfer completion
show “Validating” until the server responds. Disable double submission,
retain actionable errors and offer a link to My Files on success.

Provide keyboard-accessible picking, visible focus, live status announcements
and a responsive list with size, expiry, download, rename and confirmed delete.
Handle empty lists, stale rows and session loss. Remove pending rows with an
accurate status message. Client-side expiry hints never authorize access.
Defer visual refinement.

## 4. Data model and access paths

MySQL 8.4 InnoDB, utf8mb4 for text. Use ASCII binary collation for canonical
lowercase UUIDs and hashes. Use UTC `DATETIME(6)` for application timestamps.
Fields are required unless marked nullable.

| Table | Columns |
| --- | --- |
| `documents` | `id CHAR(36)` UUIDv4 primary key, `owner_hash CHAR(64)`, `disk VARCHAR(64)`, `extension VARCHAR(4)`, `original_name VARCHAR(255)`, `display_name VARCHAR(150)`, `size_bytes INT UNSIGNED`, `uploaded_at`, `expires_at`, nullable `deletion_reason VARCHAR(7)`, nullable `cleanup_due_at`, `cleanup_attempts INT UNSIGNED DEFAULT 0` |
| `notification_outbox` | `event_id CHAR(36)` UUID primary key, `document_id CHAR(36) UNIQUE`, `reason VARCHAR(7)`, `deleted_at`, `recipient VARCHAR(254)`, `attempts INT UNSIGNED DEFAULT 0`, `next_attempt_at`, nullable `last_error_code VARCHAR(64)` |
| Framework tables | Standard database sessions, cache and cache locks. Avoid account, job and application audit tables unless later required. |

- Restrict extensions to `pdf` or `docx`, sizes to 1–10,485,760 and reasons
  to `manual` or `expired`. Pending rows have both reason and cleanup time.
  Derive the canonical MIME and immutable key `documents/{id}.{extension}`
  from validated metadata. Never change a disk alias's root under live data.
- My Files uses `(owner_hash, deletion_reason, uploaded_at, id)` with descending
  time and ID and an additional expiry filter. Point operations use the PK
  plus visibility checks.
- Expiry scans use `(deletion_reason, expires_at, id)` for unclaimed rows.
  Retry scans use `(cleanup_due_at, id)` for non-null due times. Run separate
  ordered, limited queries. Avoid offsets over changing results.
- Index the outbox on `(next_attempt_at, event_id)`. No cascading foreign key.
  The event must survive document removal. Store the minimal event fields
  once and construct the versioned JSON from them. Remove confirmed rows.
- Check plans with MySQL EXPLAIN and representative data before adding
  more indexes. Keep old disk definitions available until all their objects
  have been cleaned up.

## 5. Document lifecycle

### Validate before writing

1. Require one successful PHP upload. Check actual bytes, a safe original
   basename, the final case-insensitive extension and server fileinfo.
   Disregard client MIME and path claims. A valid file of exactly 10 MiB
   must pass. Configure PHP upload and POST limits and the HTTP body cap
   above this boundary, for example 12 MiB, to allow multipart overhead.
   Map [PHP request limit failures](https://www.php.net/manual/en/ini.core.php#ini.post-max-size)
   explicitly. Limit concurrent validation, CPU, memory and temp space.
2. PDF requires `application/pdf`, a PDF header and a structural parser.
   Propose the distribution's maintained [qpdf](https://qpdf.readthedocs.io/en/stable/cli.html#option-check)
   binary inside the image. Use an argument array and server temp path,
   no shell interpolation. Check encryption explicitly, require a clean
   structural check and at least one page. Bound runtime (initially 5 seconds),
   memory and captured output. Reject damaged, encrypted and warning-only
   files. Fail closed with 503 if the checker is unavailable. Signature
   checks alone cannot validate a page tree.
3. DOCX requires an OOXML Word MIME or ZIP MIME, ZIP signature and readable
   archive. Treat generic ZIP detection as inconclusive. Use PHP ZipArchive
   read-only and [bounded entry streams](https://www.php.net/manual/en/ziparchive.getstreamindex.php).
   Never extract to disk. Reject encrypted parts, duplicate normalized paths,
   absolute paths, traversal, backslashes, links and corrupt entries.
   Start with at most 1,000 entries, 50 MiB total expanded data and 8 MiB
   per parsed XML part. Check declared sizes first, then count actual bytes
   as read, verify integrity and stop on limits. Never unpack nested files.
4. Require valid `[Content_Types].xml`, `_rels/.rels` and an internal
   officeDocument relationship to the [Word main part](https://learn.microsoft.com/en-us/office/open-xml/word/structure-of-a-wordprocessingml-document),
   initially `word/document.xml`. Verify the non-macro Word document content
   type and the WordprocessingML document root and body by namespace.
   Reject VBA parts and macro content types. Reject DTDs and external
   entities, disable network access, entity expansion and XInclude. Never
   follow external links. See [OWASP XML guidance](https://cheatsheetseries.owasp.org/cheatsheets/XML_External_Entity_Prevention_Cheat_Sheet.html).
5. Structural validation reduces format confusion. It cannot certify
   malware-free content, absence of PDF scripts or safe embedded objects.
   Keep files private and attachment-only. Assess scanning or content
   disarm before exposing the service to untrusted public traffic.
   See [OWASP upload guidance](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html).

### Store and activate

Use a dedicated private [Laravel disk](https://laravel.com/docs/13.x/filesystem)
selected by `DOCUMENTS_DISK`, initially local and outside the public tree.
Generate a fresh UUIDv4 per upload. Prevent overwriting an existing key,
reserving the final key with exclusive creation on the local disk. Keep
this disk-specific operation isolated and use Laravel Storage for file I/O.
Never derive paths from the request. Treat false returns, short writes and
exceptions as failures.

Stream from the validated temp file. After a successful write, set
`uploaded_at` once and `expires_at = uploaded_at + 24 hours`, then insert
the metadata. Only committed rows are visible. Never renew on access or edit.

- On a failed write or confirmed insert rollback remove only the object
  created by this attempt. If commit outcome is uncertain, first query
  the primary database. Never delete on an ambiguous database failure.
- A crash can strand an object before insert. Schedule a bounded hourly
  reconciliation of the dedicated local prefix. Only consider well-formed
  application keys older than one hour, well beyond the enforced upload
  timeout. Recheck absence in MySQL immediately before deletion, skip on
  any database uncertainty and record counts. Protect fresh, unrelated
  and pending files. Uncommitted uploads generate no notification.
- A future S3 disk must revisit conditional creation, cleanup, permissions,
  stream latency and version retention. Changing configuration alone does
  not migrate existing data.

### Delete once and recover across systems

A MySQL transaction cannot atomically remove a file or publish to RabbitMQ.
Use a durable pending state on the document and a small transactional outbox.
No additional workflow engine or distributed transaction is needed.

| State | Visible to owner | Recovery action |
| --- | --- | --- |
| Active before deadline | Yes | None |
| Deadline reached, unclaimed | No | Claim as expired |
| Claimed, with or without bytes | No | Retry physical removal and finalization |
| Metadata removed, outbox pending | No | Retry the same event |
| Broker confirmed and outbox cleared | No | None |

1. **Claim.** In a short transaction, select the document by ID for
   [update](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html).
   For HTTP, verify ownership before revealing anything. Read fresh UTC
   time after acquiring the lock. Only an unclaimed, unexpired row can be
   claimed manually. At or after expiry return 404 to HTTP and let cleanup
   claim it as expired. Scheduled callers must recheck the deadline.
   Save the first reason and a due time, then commit. Visibility stops here.
   Retries always retain the original reason, even across the deadline.
2. **Remove.** Attempt private disk deletion immediately outside the
   transaction. A confirmed missing key on a healthy disk counts as done.
   Distinguish an unavailable mount or permissions failure from absence.
   On failure retain the row and schedule capped backoff. A failed retry
   update leaves the original claim recoverable. Return 202 only after a
   durable claim, 503 if the claim itself could not be established.
3. **Finalize.** Lock the pending row again. If gone, another caller finished.
   Otherwise insert one outbox row with a new stable event ID, the configured
   recipient, original reason and UTC finalization time, and hard-delete
   document metadata in the same transaction. Commit both or neither.
   If this fails after unlink, retry from the pending row. No second email
   request is created by repeated HTTP calls, retries or competing workers.
4. **Recover.** Run `documents:cleanup` every minute for both expired and
   pending rows through the same service. Start with batches of 100 per
   query and a 20-second budget per command. Give both scans a turn. Retry failures
   individually with 1, 2, 4, … up to 60 minutes between attempts. Alert
   on age and count. Concurrent removal of the same immutable key is safe.
   Row locks and uniqueness provide correctness even if scheduler locks expire.

Use bounded deadlock retries for SQL-only transitions. Never perform a
storage mutation or publish inside a retried transaction. If a scheduled
worker races an HTTP request, a missing row at finalization is a no-op.

A missing object discovered during download does not cause a deletion email.
Manual deletion or eventual expiry still completes the lifecycle. Physical
cleanup covers live application storage. Backups and already downloaded
copies require separate retention policies.

## 6. RabbitMQ contract and recovery

Propose a durable queue `filedrop.email.requests` in a dedicated vhost.
Use the default direct exchange with the queue name as the routing key.
The publisher declares the queue idempotently before use. Send persistent
AMQP 0-9-1 messages with `application/json` and `message_id = event_id`.
Use a small client such as [php-amqplib](https://github.com/php-amqplib/php-amqplib)
and lock its compatible release. No Laravel job serialization.

### Example v1 request

```json
{
  "schema_version": 1,
  "event_id": "718405da-7ec9-49bf-9567-1f5769fb3d5d",
  "type": "document.deleted",
  "recipient": "notifications@example.test",
  "document_id": "550e8400-e29b-41d4-a716-446655440000",
  "reason": "expired",
  "deleted_at": "2026-12-23T12:00:04.000000Z"
}
```

- Read `DELETION_NOTIFICATION_EMAIL` from `.env` via Laravel config. Validate
  it at init and reject a malformed setting. Supply a safe local default in
  the example environment file. Snapshot the address at
  finalization so a configuration change cannot redirect pending requests.
  Never include filenames, session identifiers, storage keys or file bytes.
- Run `notifications:publish` every minute independently of cleanup. Use one
  publisher command protected by a shared database cache lock with a finite
  lease longer than the command budget. Read up to 100 due rows in order.
  Reuse one connection. Publish one at a time outside SQL transactions.
  Bound connection and confirm waits, stop the batch on broker outage and
  cap the whole run at 20 seconds. Only the publisher connects to RabbitMQ.
- Require mandatory routing, a positive [publisher confirm](https://www.rabbitmq.com/docs/confirms)
  and **no return**. An unroutable message may still be acknowledged.
  Handle returns while waiting for confirms. On success remove that event
  by ID. On a return, nack, timeout, lost connection or topology error,
  retain it, record a sanitized error code, increment attempts and schedule
  capped exponential backoff. Never discard an unconfirmed event.
- A crash after broker acceptance but before SQL removal can publish again.
  The target is [at-least-once delivery](https://www.rabbitmq.com/docs/reliability).
  Reuse the same event ID and immutable payload. A future consumer must
  deduplicate. A broker confirm says nothing about email delivery.
- No consumer means messages accumulate. Monitor queue depth, oldest pending
  row, disk usage and scheduler heartbeat. If capping the queue, use
  [reject-publish](https://www.rabbitmq.com/docs/maxlength) with confirms
  so backlog stays in MySQL. Do not silently drop old messages or purge
  real data. Inspect test messages with requeue in Management UI.

## 7. Docker Compose target

The current Compose file provides a PHP CLI workspace only. The inspected
PHP 8.4.29 image has fileinfo and XML support. It lacks `pdo_mysql`, `zip`
and qpdf. The following is the proposed development stack.

| Service | Responsibilities and persistence |
| --- | --- |
| `php` | Keep the existing service name for tooling. Use a PHP 8.4 web image with Apache, rewrite support and only Laravel's `public/` as document root. Include Composer 2, required extensions and qpdf. Use a non-root application worker. Bind HTTP to `127.0.0.1:8080`. |
| `init` | One-shot service from the same image. Prepare writable directories, install locked Composer dependencies, initialize local settings and run pending migrations once. Exit nonzero on errors. |
| `scheduler` | Same code, vendor tree, key, time settings, user permissions and private document volume. Run `php artisan schedule:work` in the foreground with restart policy. No host cron. |
| `mysql` | MySQL 8.4, health check, least-privilege app credentials and a named data volume. No host database port required. |
| `rabbitmq` | Supported RabbitMQ 4 management image with stable node identity, named volume, health check and dedicated credentials. Keep AMQP internal. Bind [Management UI](https://www.rabbitmq.com/docs/management) to `127.0.0.1:15672`. |

Build Bootstrap 5 and jQuery assets in a Node image stage using a lockfile.
Serve local compiled assets. Ensure source mounts do not hide built assets
or dependencies. Mount source for development, populate shared dependencies
during init and copy built assets from a separate image path if necessary.
Exclude secrets, user files and local skills from build contexts.

**Clean checkout target** — `docker compose up -d --build` with Docker alone.

1. Provide development-only Compose defaults shared by all services even
   when `.env` is absent. Start MySQL and RabbitMQ independently. Wait for
   MySQL health before init. Use [Compose dependency conditions](https://docs.docker.com/compose/how-tos/startup-order/).
2. Init creates the ignored local `.env` from the example only when missing.
   Generate `APP_KEY` once if empty. Persist it across restarts. Never
   overwrite user settings. Keep the example's values consistent with
   Compose defaults, since Compose reads variables before init runs.
   Document DB, broker, disk, session and recipient settings. Keep real
   credentials out of Git and disable debug output outside development.
3. Start web and scheduler after successful init, even if RabbitMQ is
   offline. Check HTTP readiness, scheduler heartbeat, mounted storage
   identity and permissions. A missing volume must fail closed. Configure
   separate [scheduler overlap locks](https://laravel.com/docs/13.x/scheduling)
   for cleanup, publishing and reconciliation. Bound each run so broker
   timeouts cannot starve expiry. Document restart and backlog recovery.
4. Verify startup, repeat startup and container recreation with volumes
   retained. Document tested URLs and commands in README. Keep development
   and test data, cookies, disks and broker vhosts separate.

## 8. Implementation milestones

- [x] **M0 — preparation.** Verified Git, Docker and the PHP CLI environment.
  Installed five ignored skills, tested the installer and recorded the workflow.
  Reviewed the requirements. The proposed services are still unbuilt.
- [ ] **Review gate.** Confirm the proposed defaults, especially session loss,
  format restrictions, deletion timing and notification contents.
- [ ] **M1 — runnable baseline (R7, R8).** Scaffold Laravel 13 in Docker while
  preserving repository files. Add Compose services, lockfiles, runtime
  checks and isolated test configuration. Pass baseline tests and clean boot.
- [ ] **M2 — persistence and isolation (R3–R5).** Add migrations, indexes,
  factories, private disk, owner initialization, visibility rules and clock
  boundary tests. Verify MySQL plans and independent browser sessions.
- [ ] **M3 — upload (R1, R2, R4).** Implement validators, upload action,
  compensation, orphan reconciliation and Upload page. Pass fixture,
  size, progress and interrupted-write tests.
- [ ] **M4 — management (R2–R5).** Build My Files, download and rename.
  Verify headers, ownership, accessibility and immutable metadata.
- [ ] **M5 — deletion (R2, R5, R6).** Implement deletion service, manual
  action, cleanup command and transactional outbox together. Prove races,
  expiry, storage failures and crash recovery on MySQL.
- [ ] **M6 — producer (R6, R7).** Add AMQP client, publisher command, retry
  policy, broker inspection instructions and backlog diagnostics. Prove
  recovery against RabbitMQ.
- [ ] **M7 — acceptance (R1–R8).** Run the full matrix below from a fresh
  checkout, record results and residual risks, update docs and request review.

At each milestone run targeted tests, then the full suite, review the diff,
update PLAN and AI_PROMPTS, and make coherent English local commits. Keep
implementation boxes open until their checks actually pass. Do not push.

## 9. Automated tests and acceptance

Use the scaffold's installed PHPUnit setup unless the project already uses
Pest. Check the lockfile first. Run focused tests with
`docker compose run --rm php php artisan test --filter=...` and the complete
Laravel suite with `docker compose run --rm php php artisan test` once built.
Provide containerized integration and browser test commands in README.
Use a separate Compose test project with isolated volumes, MySQL schema,
RabbitMQ vhost and recipient. Never reset development data. Use Laravel
storage fakes for ordinary feature tests, real fixtures for validation and
a real shared volume for integration tests.

| Gate | Automated exercise and required observation |
| --- | --- |
| Upload boundary | Valid PDF and DOCX at 10,485,759 and 10,485,760 bytes succeed. Valid-looking files one byte over, empty, missing, partial and multiple uploads fail. Exercise the actual HTTP body cap. No invalid row, file or event remains. |
| Format checks | Include real Word/LibreOffice exports, Unicode and uppercase suffixes, spoofed client types, renamed text, mismatches, truncated and encrypted PDFs, signature-only data, parser warnings and timeout. Confirm no parser diagnostics reach users. |
| DOCX limits | Test ordinary ZIP, missing or misleading content types, invalid relationships, wrong root or namespace, bad CRC, duplicate and unsafe paths, macros, encrypted entries, DTDs, oversize expansion and too many entries. Use small controlled fixtures with lowered limits. Assert no extraction or network access. |
| Private storage | Same filename twice yields distinct keys and unchanged original metadata. Test forced UUID collision, write failure, failed insert, ambiguous commit, orphan grace period and reconciliation with DB unavailable. Direct public file URLs never work. |
| Session boundary | Two independent cookie jars share no listing, counts or operations. Try another session's UUID on each item route with valid CSRF. Require identical 404s and unchanged data. Test lost cookie, idle timeout, ID rotation, parallel tabs, missing CSRF and rate limits with middleware active. |
| Management | Check pagination, empty state, content bytes and headers, safe names, escaped markup and rejection of path/header controls. Rename changes only the stem. Reject attempted extension, owner, disk, reason or expiry changes. |
| Time | Freeze UTC at upload. Assert exact +24 hours. Test just before, at and after expiry without running cleanup. Check listing, download, rename and manual delete. Invoke cleanup directly, then again. Assert one expired event and no file. Repeat across a local daylight-saving change. |
| Deletion races | With independent committed MySQL connections and a synchronization barrier, race two manual requests, manual vs expiry, rename vs delete and overlapping cleanup. Verify one winning reason, no resurrection, one outbox row with publisher paused and no duplicate logical event. Avoid test-wide transactions in these tests. |
| Partial failures | Force missing object, unavailable disk, failure after claim, after unlink and during outbox insert. Pending rows remain hidden. Restore storage or SQL, advance the clock and rerun. Verify exactly one finalized removal and no unrelated data loss. |
| RabbitMQ | Test serialization for both reasons, configured address, preserved ID, safe payload and retry schedule with a fake publisher. With a real broker verify routing, persistence across restart, mandatory return, nack, timeout, broker stopped during deletion and restart. Simulate a crash after confirm. Duplicate messages must share the same ID. |
| Browser | Use a containerized browser with throttled transfer. Check keyboard and drag/drop, intermediate byte progress, validating state, duplicate-click prevention, mobile layout, rename, delete confirmation, stale state and retry feedback. |
| Operations | Clean boot twice without host tooling. Upload, recreate services and download with the same session. Seed a due row and observe scheduler cleanup within the next healthy minute plus processing time. Demonstrate continued deletion during broker outage and eventual queue recovery. |

**Final walkthrough.** Upload one PDF and one DOCX in browser A. Confirm
browser B cannot access either. Rename and download the first, then delete
it. Expire the second using an isolated test fixture. Verify both private
objects and document rows disappear. Inspect the two logical requests with
requeue in Management UI and compare IDs, reasons and recipient. Confirm no
email delivery component exists. Capture actual test output and any failed
or skipped checks before marking the plan complete.
