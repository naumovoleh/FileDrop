# FileDrop

FileDrop lets you upload one PDF or DOCX at a time, up to **10 MiB**.
Drag a file onto Upload or choose it from disk. My Files shows the total
count, storage used and time left. Download, rename or delete files there.

Only the browser session that uploaded a file can access it. Losing the
session ends access. Each document expires **24 hours after upload**, even
if the session is still active.

## Screenshots

Upload and My Files in Chromium at desktop and mobile widths.

<p>
  <a href="docs/screenshots/upload-desktop.png"><img src="docs/screenshots/upload-desktop.png" width="76%" alt="Upload on desktop with the drop zone, file size limit and 24-hour policy"></a>
  <a href="docs/screenshots/upload-mobile.png"><img src="docs/screenshots/upload-mobile.png" width="21%" alt="Upload on mobile with the file picker and browser session notice"></a>
</p>
<p>
  <a href="docs/screenshots/files-desktop.png"><img src="docs/screenshots/files-desktop.png" width="76%" alt="My Files on desktop showing sample PDFs and DOCX files with sizes, time left and actions"></a>
  <a href="docs/screenshots/files-mobile.png"><img src="docs/screenshots/files-mobile.png" width="21%" alt="My Files on mobile with download, rename and delete controls below each file name"></a>
</p>

## Start the application

1. Install [Docker Desktop](https://docs.docker.com/compose/install/) and start it.
   On Linux you can also use Docker Engine with the
   [Compose plugin](https://docs.docker.com/compose/install/linux/).
2. Open the project directory in a terminal. Use a checkout owned by your
   regular user. Leave local ports 8080 and 15672 free.
3. Run the following commands. Docker builds the frontend assets, installs
   locked dependencies, creates missing settings and runs migrations.

```sh
docker compose version
docker compose config --quiet
docker compose up -d --build
docker compose ps -a
```

Expect `settings` and `init` to exit with code 0. The four running services
are `php`, `scheduler`, `mysql` and `rabbitmq`. The broker may need a little
longer to start. PHP, Node.js and cron require no host installation.

| Service | Local URL |
| --- | --- |
| Upload | [127.0.0.1:8080](http://127.0.0.1:8080/) |
| My Files | [127.0.0.1:8080/my-files](http://127.0.0.1:8080/my-files) |
| RabbitMQ Management | [127.0.0.1:15672](http://127.0.0.1:15672/) |

For startup errors, run `docker compose logs settings init php scheduler`.
If Buildx cannot write its activity file, retry in a POSIX shell with
`BUILDX_CONFIG="$(mktemp -d)" docker compose up -d --build`.
Stop with `docker compose down` to retain the data volumes.

## Environment

First startup creates a local `.env` from [the template](.env.example).
Keep it private and retain it with the volumes. Changing a bootstrap
password in this file does not rotate credentials in an existing volume.

| Setting | Purpose |
| --- | --- |
| `APP_KEY`, `DB_PASSWORD`, `RABBITMQ_PASSWORD` | Generated on first startup. |
| `RABBITMQ_USER`, `RABBITMQ_VHOST` | Both default to `filedrop`. Use the generated password for Management. |
| `DELETION_NOTIFICATION_EMAIL` | Recipient saved when deletion completes. Set a valid address before deleting a test file. |
| `DOCUMENTS_DISK` | Defaults to the private `local` disk. Keep existing disks available until their documents expire and cleanup finishes. |
| `SESSION_LIFETIME`, `SESSION_EXPIRE_ON_CLOSE` | Default to 1440 idle minutes and a browser-session cookie. |

## Architecture

- **Laravel 13, PHP 8.4 and Apache** serve Blade pages. Bootstrap 5 and
  jQuery handle the interface and asynchronous upload progress. A Node 22
  build stage bundles local assets.
- **MySQL 8.4** stores metadata and sessions. Each request checks a
  session-specific owner ID and the UTC expiry. The server validates file
  size, extension, MIME, signature and basic DOCX structure. The web and
  scheduler containers share a private volume. UUID filenames let users
  rename files without moving their contents.
- **Deletion** uses the same service for both paths. It records the reason,
  hides the file and removes its bytes. One transaction then removes the
  metadata and saves a notification in the MySQL outbox. The scheduler
  retries incomplete deletions every minute.
- **RabbitMQ 4** receives persistent JSON via php-amqplib. A separate
  minute job publishes the outbox and removes only confirmed, routed
  events. A shared lock prevents simultaneous manual and scheduled
  publishers. Broker downtime leaves the outbox available for retry.

## Local lifecycle check

Use two disposable files. Copy both document UUIDs from the download links
in My Files. Delete one file with the trash button and confirm. To expire
the other without waiting 24 hours, open the MySQL client and enter
`DB_PASSWORD` from the local `.env` when prompted.

```sh
docker compose exec mysql mysql -u filedrop -p filedrop
```

Replace the placeholder with the **remaining test file's UUID**.

```sql
UPDATE documents SET expires_at = UTC_TIMESTAMP()
WHERE id = '<test-document-uuid>' AND deletion_reason IS NULL;
```

Check that one row changed. Reload My Files. The file should disappear
from the totals and its download link should return 404 immediately.
After the next scheduled cleanup, run the following query in the same
client with the same UUID. Expect zero rows remaining.

```sql
SELECT COUNT(*) FROM documents WHERE id = '<test-document-uuid>';
```

For an immediate check, run both commands in another terminal. They process
**all** due deletions and pending notifications in this local stack.

```sh
docker compose exec --user www-data php php artisan documents:cleanup
docker compose exec --user www-data php php artisan notifications:publish
```

### Inspect RabbitMQ messages

1. Sign in to [Management](http://127.0.0.1:15672/) with `RABBITMQ_USER`
   and `RABBITMQ_PASSWORD` from `.env`.
2. Under **Queues and Streams**, open
   [filedrop.email.requests](http://127.0.0.1:15672/#/queues/filedrop/filedrop.email.requests)
   in the `filedrop` vhost. The first publication creates the queue.
   Scheduled cleanup and publication run independently, so a new event
   may wait until the following minute.
3. Expand **Get messages**, select **Nack message requeue true** to keep
   the messages, request enough to include both tests and click **Get Message(s)**.
4. Match each `document_id` to its UUID. Expect `manual` and `expired`
   reasons, distinct `event_id` values and the configured `recipient`.

## Automated tests

With the stack and broker running, run both suites from the project root.

```sh
docker compose run --rm php php artisan test
docker compose run --rm php php artisan test tests/Integration
```

PHPUnit resets the isolated `filedrop_test` database. The separate RabbitMQ
test uses a temporary vhost and verifies both deletion paths after an outage.

Check Linux filesystem permissions in a disposable UID 1000 workspace
using the running PHP service's image.

```sh
docker run --rm -i --tmpfs /workspace:uid=1000,gid=1000,mode=0755 \
  -v /workspace/storage/app/private -v /run/filedrop -v /run/broker \
  "$(docker compose images -q php)" sh -s < tests/Docker/permissions.sh
```

## Limitations and deferred work

- The Compose stack targets local HTTP. Public deployment requires HTTPS,
  production credentials, restricted broker access and capacity planning.
- Format checks cannot guarantee valid or malware-free documents. PHP
  retains the last repeated scalar `file` part. Only one file is stored.
- Physical removal depends on the scheduler and storage. An authorized
  stream can finish after expiry. A crash during upload can leave an
  untracked private object.
- FileDrop produces email requests only. No consumer or SMTP service runs,
  so messages accumulate. Delivery is at least once. Consumers should
  deduplicate retries by `event_id`.

[Implementation plan](PLAN.md) · [QA review](docs/QA_REVIEW.md) ·
[Development history](AI_PROMPTS.md) · [Project instructions](AGENTS.md)
