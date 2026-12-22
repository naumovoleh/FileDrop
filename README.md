# FileDrop

FileDrop stores temporary documents for one browser session. This repository
runs a local Laravel 13 development stack with PHP 8.4, MySQL 8.4, RabbitMQ,
Apache and the Laravel scheduler. Git and Docker with Compose are the only
host tools required.

## Screenshots

Chromium shows Upload and My Files at 1360 × 820 and 390 × 844 CSS pixels.
The mobile captures use double resolution. Open any image for the full view.

<p>
  <a href="docs/screenshots/upload-desktop.png"><img src="docs/screenshots/upload-desktop.png" width="76%" alt="Upload on desktop with the drop zone, file size limit and 24-hour policy"></a>
  <a href="docs/screenshots/upload-mobile.png"><img src="docs/screenshots/upload-mobile.png" width="21%" alt="Upload on mobile with the file picker and browser session notice"></a>
</p>
<p>
  <a href="docs/screenshots/files-desktop.png"><img src="docs/screenshots/files-desktop.png" width="76%" alt="My Files on desktop showing sample PDFs and DOCX files with sizes, time left and actions"></a>
  <a href="docs/screenshots/files-mobile.png"><img src="docs/screenshots/files-mobile.png" width="21%" alt="My Files on mobile with download, rename and delete controls below each file name"></a>
</p>

## Start the application

From the repository root, run the following commands.

```sh
docker compose config --quiet
docker compose up -d --build
docker compose ps -a
```

Open [FileDrop](http://127.0.0.1:8080/) and
[RabbitMQ Management](http://127.0.0.1:15672/). The broker can take a little
longer to start. Use `RABBITMQ_USER` and `RABBITMQ_PASSWORD` from the generated
local `.env`. The app vhost is `filedrop`. MySQL and AMQP have no host ports.

On Linux use a checkout owned by your regular user. The image entrypoint
uses root briefly to match `www-data` to the checkout UID and prepare Docker
volumes. It drops privileges before running Composer, Artisan or Apache.
Use `docker compose exec --user www-data php` for commands in the running
container because Docker exec bypasses the entrypoint.

The one-off `settings` container creates missing local settings, generates
random database and broker passwords and installs locked PHP dependencies.
The one-off `init` container waits for MySQL, generates a missing app key,
checks storage, copies Bootstrap, jQuery and the Inter font and migrates.
Both containers should exit with status 0. The browser loads all assets
from FileDrop, including the font and icons. Web and scheduler share the
checkout and private documents volume. Both can run with the broker offline.

Keep `.env` and the Docker volumes together. Rebuilding preserves both.
Changing bootstrap passwords in `.env` will not rotate accounts in existing
volumes. Stop with `docker compose down` and omit `-v` to retain local data.
Use `docker compose logs settings init php scheduler` to diagnose startup.
Background command warnings go to the daily logs in `storage/logs/`.
If Buildx cannot write its activity file in a restricted session, prefix the
build command with `BUILDX_CONFIG="$(mktemp -d)"`.

## Using FileDrop

1. On [Upload](http://127.0.0.1:8080/), choose or drop one PDF or DOCX
   up to 10 MiB. Check the name and size, then select **Upload file**.
   The progress bar measures the transfer. FileDrop checks the document
   before opening [My Files](http://127.0.0.1:8080/my-files).
2. Use the same browser session and hostname to see your documents. The
   arrow downloads a file, the pencil changes its name without changing
   its extension, and the trash icon asks for confirmation before deleting.
3. Each file expires 24 hours after upload. The totals cover all pages.
   The list refreshes at the earliest expiry, even for a file on another page.

The browser session cookie expires on close and the server allows 24 hours
of inactivity. A new session cannot recover old files. The server checks
expiry on each operation and limits requests to 120 per minute per IP.
The default `DOCUMENTS_DISK=local` stores private data in a named volume.
Keep old disks available until their documents have been removed.

## Test in Docker

```sh
docker compose run --rm php php artisan test
```

PHPUnit uses the isolated MySQL database `filedrop_test`. Tests can reset
that schema. Keep application data in `filedrop`. The PHP service runs as
`www-data` and mounts this checkout at `/workspace`.

With RabbitMQ running, run `docker compose run --rm php php artisan test tests/Integration`
to exercise both deletion paths against a temporary vhost. The test simulates
an unavailable port, restores the AMQP endpoint, checks message persistence
settings and reads back both requests. It deletes its own vhost on exit.

To check Linux permissions after building the image, run the regression
check with an empty UID 1000 workspace and disposable volumes.

```sh
docker run --rm -i --tmpfs /workspace:uid=1000,gid=1000,mode=0755 \
  -v /workspace/storage/app/private -v /run/filedrop -v /run/broker \
  filedrop-php:dev sh -s < tests/Docker/permissions.sh
```

## Local lifecycle check

Use disposable local data only. Change `DELETION_NOTIFICATION_EMAIL` in
`.env` to configure the recipient. The address is saved with each deletion
event. A failed deletion stays hidden and retries every minute. A broker
outage leaves requests in MySQL until RabbitMQ confirms them.

The two scheduled commands run independently. Each gets 45 seconds plus
5 seconds to terminate. An abandoned scheduler lock expires after one
minute. Allow for the following minute tick when checking recovery.
Manual and scheduled publishers share a separate 60-second lock. A
competing invocation reports `Another publisher is running.` and exits.
After 35 seconds a publisher stops starting new sends. Pending events
stay in MySQL for the next run.

1. Run `docker compose up -d --build`. Open [Upload](http://127.0.0.1:8080),
   upload two test files and open My Files. Save both UUIDs from the
   download links. Delete the second file manually.
2. Open the MySQL client with `docker compose exec mysql mysql -u filedrop -p filedrop`.
   Use the local database password from `.env`. Replace the placeholder
   in both SQL statements with the first file's UUID. Confirm exactly one
   row changed.

   ```sql
   UPDATE documents
   SET expires_at = UTC_TIMESTAMP()
   WHERE id = '<test-document-uuid>' AND deletion_reason IS NULL;
   ```

3. Reload My Files immediately. The expired row should disappear from the
   list and totals, and its download link should return 404. Leave the
   scheduler running. After the next minute tick, run the query below
   in the same client. The count should be zero after cleanup.

   ```sql
   SELECT COUNT(*) FROM documents WHERE id = '<test-document-uuid>';
   ```

4. In another terminal, run `docker compose exec --user www-data php php artisan notifications:publish`
   to publish pending requests immediately. If the scheduler has already
   published, there may be nothing left to send. Open [RabbitMQ Management](http://127.0.0.1:15672)
   using the local management credentials. Open the
   [request queue](http://127.0.0.1:15672/#/queues/filedrop/filedrop.email.requests)
   and expand **Get messages**. Choose **Nack message requeue true**,
   request enough messages to include earlier tests and click **Get Message(s)**.
   Match the two document IDs, distinct event IDs,
   configured recipient and reasons `manual` and `expired`. No email is sent.

For a faster check of the cleanup logic, run
`docker compose exec --user www-data php php artisan documents:cleanup` after step 2 and
then publish. This skips the wait and does not verify scheduler execution.

## Local acceptance results

The [review follow-up](docs/QA_REVIEW.md#resolution-status) covers scheduler
restart recovery, concurrent publishers, Linux volume permissions and
regressions for list consistency, validation and download failures.

Verified on 2026-12-22 with PHP 8.4.29, Laravel 13.48.0 and PHPUnit 12.5.50.

- A clean Git export started without `.env` or `vendor/` using isolated
  Docker names and ports. Rebuilding the main stack preserved the app key,
  database and shared private storage.
- The default suite passed 47 tests with 514 assertions. The real RabbitMQ
  suite passed 1 test with 27 assertions. Composer validation, platform checks,
  dependency audits, Pint and the JavaScript syntax check passed.
- Chromium verified PDF and DOCX operations at 1360 and 390 px, real upload
  progress, session isolation and automatic totals refresh across pages.
  Layout checks covered widths from 320 to 1440 px. Automated axe checks
  passed for the tested states. Mobile testing used touch emulation.
  The walkthrough confirmed a 404 before scheduled removal, followed by
  physical cleanup and both messages in the management UI.
- With RabbitMQ stopped, deletion still worked. Publishing after recovery
  drained both outbox rows. The messages retained their IDs after a broker
  restart. See [the verification record](PLAN.md#verification-record).

## Limitations and deferred work

- This is a local HTTP stack. Before public deployment configure HTTPS,
  production credentials, restricted broker permissions and storage quotas.
  The local RabbitMQ account can administer the test vhost.
- [Layered upload checks](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html)
  can accept damaged, encrypted or active PDFs. Basic DOCX checks cover only
  selected parts. Keep downloads private and attachment-only. Assess malware
  scanning and deeper format checks before public use.
- Session loss ends access. The 24-hour deadline blocks new requests.
  An open download may finish. Physical deletion depends on the scheduler
  and storage availability. An interrupted upload can leave an untracked
  private file beyond 24 hours. Revisit reconciliation if strict erasure
  guarantees are required.
- RabbitMQ can receive duplicates after an uncertain confirmation. Any
  future consumer must deduplicate by event ID. Without a consumer, messages
  accumulate. Broker outages also grow the MySQL outbox. Define retention,
  capacity limits, monitoring and alerting before production.
- Production load and crash testing, forced UUID collisions and exhaustive
  format coverage are deferred. The initial checks focus on the document
  lifecycle, real broker behavior and browser verification.

## Working on FileDrop

- [Project instructions and local skill installation](AGENTS.md)
- [Current scope and next steps](PLAN.md)
- [Prompt history and verification](AI_PROMPTS.md)

Keep commits local on `main` until the user explicitly approves publication.
