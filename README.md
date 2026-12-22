# FileDrop

FileDrop is a planned Laravel 13 project. This checkout provides a Docker
development environment. There is no Laravel application, web endpoint or
application test suite yet.

## Check the environment

Start Docker and run these commands from the repository root. You need Git,
Docker Engine and the Docker Compose plugin on the host. PHP 8.4 and Composer 2
run in the container.

```sh
docker version
docker compose version
docker compose config --quiet
docker compose build php
docker compose run --rm php php --version
docker compose run --rm php composer --version
```

The `php` service mounts this checkout at `/workspace`. Each command runs as
`www-data` and removes its container on exit. Files written in the checkout
persist. To open a shell, run `docker compose run --rm php sh`.

If Buildx cannot write its activity file in a restricted session, use
`BUILDX_CONFIG="$(mktemp -d)" docker compose build php` for that build.

## Planned lifecycle check

**For use after M4.** These steps describe the proposed local stack. The
current CLI workspace cannot run them yet. Use disposable local data only.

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

4. In another terminal, run `docker compose exec php php artisan notifications:publish`
   to publish pending requests immediately. If the scheduler has already
   published, there may be nothing left to send. Open [RabbitMQ Management](http://127.0.0.1:15672)
   using the local management credentials. Select the app vhost, then
   **Queues and Streams → filedrop.email.requests → Get messages**. Choose
   a [requeue mode](https://www.rabbitmq.com/docs/http-api-reference)
   and fetch both messages. Match the document IDs, distinct event IDs,
   configured recipient and reasons `manual` and `expired`. No email is sent.

For a faster check of the cleanup logic, run
`docker compose exec php php artisan documents:cleanup` after step 2 and
then publish. This skips the wait and does not verify scheduler execution.

## Limitations and deferred work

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
