# FileDrop

FileDrop lets you upload one PDF or DOCX at a time, up to **10 MB** (10,000,000 bytes).
Drag a file onto Upload or choose it from disk. My Files shows the total
count, storage used and time left. Download, rename or delete files there.

Only the browser session that uploaded a file can access it. Losing the
session ends access. Each document expires **24 hours after upload**, even
if the session is still active.

## Project documentation

- **[AI_PROMPTS.md](docs/AI_PROMPTS.md)** covers the prompts, the reasoning behind them and how they shaped the implementation.
- [PLAN.md](docs/PLAN.md) describes the architecture, document lifecycle and acceptance criteria.
- [QA_REVIEW.md](docs/QA_REVIEW.md) records the findings, fixes and verification results.

## Screenshots

Desktop and mobile previews rendered in Edge from static templates with sample data.

<p>
  <a href="docs/screenshots/upload-desktop.png"><img src="docs/screenshots/upload-desktop.png" width="76%" alt="Upload on desktop with the drop zone, file size limit and 24-hour policy"></a>
  <a href="docs/screenshots/upload-mobile.png"><img src="docs/screenshots/upload-mobile.png" width="21%" alt="Upload on mobile with the file picker and browser session notice"></a>
</p>
<p>
  <a href="docs/screenshots/files-desktop.png"><img src="docs/screenshots/files-desktop.png" width="76%" alt="My Files on desktop showing sample PDFs and DOCX files with sizes, time left and actions"></a>
  <a href="docs/screenshots/files-mobile.png"><img src="docs/screenshots/files-mobile.png" width="21%" alt="My Files on mobile with download, rename and delete controls below each file name"></a>
</p>

## Quick start

Start [Docker Desktop](https://docs.docker.com/compose/install/) with Linux
containers. Leave ports 8080 and 15672 free. GNU Make is optional. Both
startup paths build the assets, install locked dependencies, create missing
settings and run migrations inside Docker.

**Linux and macOS** — Open a terminal in the project root. Use a checkout
owned by your regular account. On Linux you can also install Docker Engine
with the [Compose plugin](https://docs.docker.com/compose/install/linux/).

**Windows PowerShell** — Start [Docker Desktop for Windows](https://docs.docker.com/desktop/setup/install/windows-install/)
in Linux container mode. Open PowerShell in the project root. If GNU Make
is available as `make` on your PATH, use the Make commands below. Otherwise
run the same Docker Compose commands directly in PowerShell. No Bash shell
is required on the host.

### With GNU Make

```sh
make setup
make status
```

Run `make` or `make help` for the command list. After the first build,
use `make up` to start the stack again.

### With Docker Compose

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

## Command reference

| Make | Docker Compose equivalent | Purpose |
| --- | --- | --- |
| `make help` | None required | Show the default help screen. |
| `make setup` | `docker compose up -d --build` | Build and start the complete stack. |
| `make up` | `docker compose up -d` | Start with the existing image. |
| `make down` | `docker compose down` | Remove containers and the network. Keep data volumes. |
| `make restart` | `docker compose restart --no-deps mysql rabbitmq php scheduler` | Restart the four services without rerunning setup jobs. |
| `make logs` | `docker compose logs --follow --tail 100` | Follow the last 100 lines per service. Press Ctrl+C to exit. |
| `make status` | `docker compose ps -a` | Include completed setup jobs. |
| `make test` | `docker compose run --rm php php artisan test` | Run the default PHPUnit suite. |
| `make test-integration` | `docker compose run --rm php php artisan test tests/Integration` | Test with a running RabbitMQ broker. |
| `make lint` | `docker compose run --rm php vendor/bin/pint --test` | Check PHP style without editing files. |
| `make shell` | `docker compose exec --user www-data php sh` | Open a shell in the running PHP container. |
| `make cleanup` | `docker compose exec --user www-data php php artisan documents:cleanup` | Remove expired files and retry pending deletions. |
| `make publish` | `docker compose exec --user www-data php php artisan notifications:publish` | Send pending requests to RabbitMQ. |

Use `make setup` after image changes. The shell, cleanup and publish commands
require the running PHP service. `make publish` reads the MySQL outbox and
sends messages to RabbitMQ.

**Compatibility checks** — All targets ran on macOS with GNU Make 3.81
and Docker Desktop. In a Linux container, GNU Make 4.4.1 ran the help target
and expanded the remaining commands in dry-run mode. Native Linux and
Windows PowerShell were reviewed only.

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
- **Access control.** The assignment did not require user accounts. To
  keep uploads private without a sign-in step, Laravel assigns a random
  owner ID to each browser session. MySQL stores sessions and document
  metadata. The server checks ownership and expiry when listing,
  downloading, renaming or deleting documents. Another session gets a
  404 even with the exact download URL. Clearing cookies ends access
  without changing the original deletion deadline.
- **Storage.** Laravel writes files under UUID names to a private Docker
  volume shared by the web app and scheduler. This keeps setup local
  and requires no cloud credentials. For a deployment across multiple
  hosts, I would use a private S3 bucket with the Laravel S3 adapter.
  Each document records its disk, so existing files can expire on the
  original disk while new uploads use the new one.
- **Validation.** The server checks file size, extension, MIME type,
  signature and basic DOCX structure.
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

For an immediate check, run `make cleanup` then `make publish` in another
terminal, or use the commands below. They process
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

With the stack and broker running, run `make test` then
`make test-integration`, or use Docker Compose directly.

```sh
docker compose run --rm php php artisan test
docker compose run --rm php php artisan test tests/Integration
```

PHPUnit resets the isolated `filedrop_test` database. The separate RabbitMQ
test uses a temporary vhost and verifies both deletion paths after an outage.

Optional Linux filesystem check for a POSIX terminal on macOS or Linux.
It uses the running PHP service's image in a disposable UID 1000 workspace.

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

[Project documentation](#project-documentation) · [Project instructions](AGENTS.md)
