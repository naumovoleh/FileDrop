# FileDrop prompt history

## 001 · 2026-12-22 · Prepare the development environment

### Original prompt

```text
I'm starting a new Laravel 13 project called FileDrop.

Let's prepare the development environment first.

Initialize Git, use the main branch and connect the
existing GitHub repository:

https://github.com/naumovoleh/filedrop

Check that Docker and Docker Compose are available.

Review and install the following project-level Codex
skills from:

https://github.com/AsyrafHussin/agent-skills/tree/main/skills

- laravel-best-practices
- php-best-practices
- laravel-owasp-security
- laravel-testing
- laravel-database-optimization

Install only these skills in .agents/skills/ and exclude
them from Git. Document their source and installation
instructions in AGENTS.md.

Create AGENTS.md with persistent instructions to use
the relevant skills, follow Laravel and PHP best practices,
apply SOLID, DRY and KISS principles, avoid overengineering
and verify generated code through automated testing.

Use Docker for the entire development environment.

Maintain meaningful Git commits throughout development.
Do not push to GitHub until I approve publication.

Create PLAN.md, README.md and AI_PROMPTS.md.

All documentation, code comments and commit messages
should be in English.

Throughout development, document each significant
prompt in AI_PROMPTS.md, including:

- Original prompt.
- Purpose.
- Why I structured the prompt this way.
- Expected result.
- Actual result.
- How I verified the implementation.
- Issues found and corrections.

Preserve original prompts and record actual results only.
Include this prompt as the first entry.

Add these documentation and Git workflow requirements
to AGENTS.md so they persist across sessions.

Don't start application development yet.
```

### Purpose

Prepare a reproducible Docker workspace and establish how future FileDrop
changes will be tested, documented and committed.

### Why I structured the prompt this way

Inferred from the request. Naming the repository, skill source and five
allowed skills makes the setup verifiable. Separating environment setup,
application development and publication leaves each decision with the user.

### Expected result

A working Docker toolchain on `main`, exactly five ignored project skills,
persistent instructions and a prompt log. No application scaffold or push.

### Actual result

The existing `main` branch already tracked the requested repository over SSH.
The Docker image ran PHP 8.4.29 and Composer 2.11.4. The project instructions,
README, plan, prompt history, Git exclusions and pinned installer were created
or updated. The five skills were installed and compared with the reviewed
source in a disposable checkout. Installation in the working checkout remains
blocked. No Laravel application was created and no changes were pushed.

### How I verified the implementation

- Compared `git branch -vv`, `git remote -v` and `git ls-remote --symref`
  over SSH and HTTPS. Both URLs resolved to `main` at `7600212`.
- Checked the Docker client and server (29.9.3) and Compose (v5.7.0).
  Ran `docker compose config --quiet`, built the image and ran the version
  commands in the README.
- Ran a non-root container check for a writable checkout, PHP 8.3 or later,
  all 13 required extensions and Composer 2. All checks passed. There was no
  application test suite to run.
- Reviewed the five skill manifests, rule indexes and file types at
  `03baa50b871f2726562db06fe8df7090d6b5c6c9`. The selected directories
  contained 186 Markdown and JSON files.
- Ran the installer twice in a temporary Git repository inside Docker.
  Compared all five directories with the reviewed checkout using `diff -r`,
  checked the manifest names and verified exclusions with `git check-ignore`.
  A third run detected a deliberately edited manifest and preserved it.

### Issues found and corrections

- Buildx could not write its activity file under the home directory.
  The build succeeded with a temporary `BUILDX_CONFIG` directory.
- The session denied creation of `.agents/` in this checkout. The installer
  is ready for a terminal with write access. See the [installation instructions](AGENTS.md#install-on-each-checkout).

## 002 · 2026-12-22 · Complete the local skill installation

### Prompt translated from Russian

The original wording is preserved in `dc64dda:AI_PROMPTS.md`, line 124.

```text
I've granted access.
```

### Purpose

Finish installing the five reviewed skills in the FileDrop checkout.

### Why I structured the prompt this way

Inferred from the request. The short update addressed the access restriction
reported in entry 001. The original scope and publication rules still applied.

### Expected result

The five requested skills match the pinned source and stay outside Git.

### Actual result

Docker installed all five skills and the upstream license in `.agents/skills/`.
The installer verified each directory against the pinned revision.

### How I verified the implementation

`docker compose config --quiet` passed. Running
`docker compose run --rm php sh scripts/install-skills.sh` produced five
`Verified` lines. I checked the directory count and each manifest name.
`git check-ignore --stdin` matched all 187 files, including the license.
`git ls-files -- .agents/skills` returned no tracked files.

### Issues found and corrections

The new access resolved the write restriction from entry 001. The existing
installer completed without changes.

## 003 Review and plan FileDrop

2026-12-22

### Original prompt

```text
We're building FileDrop, a web application for temporary
storage and management of PDF and DOCX documents.

Before writing any code, I want you to review my
requirements and architectural decisions, identify
anything I may have overlooked and create a detailed
implementation and testing plan.

Read AGENTS.md and use the relevant installed skills.

## Product requirements

Users should be able to upload PDF and DOCX files
asynchronously through a web interface.

The maximum file size is 10 MiB.

File metadata must be stored in MySQL.

A separate document management page should allow users
to view and manually delete their uploaded documents.

Files must be automatically deleted 24 hours after upload.

Both manual and automatic deletion must generate an
email notification request through RabbitMQ.

The recipient email address should be configurable
through the .env file.

## Technology stack

- Laravel 13 and PHP 8.4
- MySQL
- RabbitMQ
- Bootstrap 5
- jQuery
- Blade
- Docker Compose

## My architectural decisions

File storage

Use Laravel private storage and its native filesystem
abstraction.

Never use original filenames for physical storage.
Generate UUID-based filenames instead, for example:

550e8400-e29b-41d4-a716-446655440000.pdf

This prevents filename collisions, accidental overwrites
and unsafe filename handling.

Keep original filenames as metadata.

Make the storage disk configurable so we can potentially
switch to S3 in the future. Use local storage for now.

File security

Combine multiple validation mechanisms, including
extensions, file size, MIME types, file signatures
and actual document structure.

Pay particular attention to DOCX validation since
DOCX files are ZIP-based containers.

Document expiration

Store an individual expires_at timestamp for each
document upon successful upload.

Use UTC and Laravel Scheduler to check for expired
documents every minute.

Expired documents should become inaccessible immediately,
even before physical cleanup runs.

Document deletion

Avoid duplicating deletion logic.

Create a shared DocumentDeletionService used by both
the controller and the scheduled cleanup command.

Support two deletion reasons: manual and expired.

Consider concurrent deletion requests, missing files
and partial failures between MySQL and file storage.

RabbitMQ

We only need a producer that publishes structured JSON
notification requests.

No SMTP integration, email consumer or actual email
delivery is required.

Include RabbitMQ Management UI so messages can be
inspected manually.

Consider what happens if RabbitMQ is temporarily
unavailable during document deletion.

Suggest a simple, reliable recovery mechanism.
Consider a lightweight transactional outbox if justified.

Document ownership

We don't need registration or user accounts.

Associate documents with the current browser session
and enforce ownership on the server for every operation.

Consider session lifetime and user privacy.

Document management

Create two pages: Upload and My Files.

Additionally, implement secure downloads and display
name editing.

Renaming must not change the physical filename,
file extension or expiration timestamp.

Document previews are outside the current scope.

Infrastructure

Run everything through Docker Compose, including
the scheduler.

No local PHP, Composer, MySQL, RabbitMQ, Node.js
or manual cron configuration should be required.

Use persistent volumes and shared document storage
between the application and scheduler.

Aim for a simple startup using:

docker compose up -d --build

Frontend

Create a clean, modern SaaS-style interface with
drag-and-drop uploads, real upload progress,
responsive layouts and clear user feedback.

We'll refine the design separately.

Testing

Automated tests are mandatory.

Cover critical business logic, file validation,
session isolation, CRUD operations, expiration,
RabbitMQ publishing and failure recovery.

Make expiration testable without waiting 24 hours.

## Expected output

Create a comprehensive PLAN.md containing:

- Product requirements.
- Architecture and technical decisions.
- Database schema and indexes.
- Document lifecycle.
- RabbitMQ message structure.
- Docker infrastructure.
- Implementation milestones.
- Testing and acceptance criteria.
- Progress checkboxes.

Separate original requirements from additional
product decisions.

The plan should provide enough context for another
AI agent to implement the application independently.

Review my decisions critically and suggest improvements
where necessary.

Keep the architecture proportional to the size of
the application. Prefer native Laravel solutions
and avoid unnecessary dependencies.

Commit the planning documentation locally.

Present the proposed architecture and implementation
plan for my review before writing application code.
```

### Purpose

Review the proposed architecture and give the next implementer a testable
plan without starting application development.

### Why I structured the prompt this way

Inferred from the request. The product brief establishes the required
behavior, then calls out design choices and failure cases for review.
The requested handoff and review gate keep additional decisions visible
before implementation begins.

### Expected result

A locally committed English plan with separate requirements and proposals,
schema, lifecycle, broker contract, infrastructure, milestones and test gates.

### Actual result

[PLAN.md](PLAN.md) maps eight requirement groups to milestones and acceptance
checks. It proposes immediate access cutoff, resumable physical deletion,
a transactional outbox and a producer with at-least-once delivery.
The product defaults await review. No application or infrastructure code
changed. No application tests ran because there is no scaffold.

### How I verified the implementation

Read the project instructions, existing plan and all five local skill
guides. Reviewed the Compose and PHP image definitions, ran the PHP version
and module checks in the container and checked the proposed design against
the references linked in the plan. Reviewed the lifecycle against concurrent
requests, process crashes and an unavailable broker. Parsed the JSON example,
compared the logged prompt with the original and checked the Git diff.

### Issues found and corrections

The CLI image lacks pdo_mysql, zip and qpdf. Their installation and checks
are planned for M1. The plan distinguishes expiry from physical cleanup and
broker acceptance from email delivery. These remain design decisions pending
implementation and tests.

## 004 · 2026-12-22 · Use English throughout FileDrop

### Prompt translated from Russian

> For this project, you must do everything in English. Translate everything
> you've done into English and write everything you do from now on in English.

### Purpose

Make existing and future project work consistent in English.

### Why I structured the prompt this way

Inferred from the request. The wording covers both existing material and
future work.

### Expected result

All FileDrop content is available in English.

### Actual result

The tracked project files were already in English except for the quoted
prompt in entry 002. That entry now includes an English translation and a
reference to its original wording.

### How I verified the implementation

I checked the tracked files and commit messages for Cyrillic text and
verified the original prompt in commit `dc64dda`.

### Issues found and corrections

The previous prompt log rule required verbatim quotations in every language.
Entry 005 clarifies how to handle that conflict.

## 005 · 2026-12-22 · Clarify the language of project files and chat

### Prompt translated from Russian

> All files and the project must be in English, but you can speak to me
> in Russian.

### Purpose

Keep the project in English while allowing Russian in conversation.

### Why I structured the prompt this way

Inferred from the clarification. The user distinguished the language of
the deliverables from the language of our conversation.

### Expected result

Project files remain in English across sessions. Chat may continue in Russian.

### Actual result

[AGENTS.md](AGENTS.md#language) now applies English to project content and
commit messages. It allows Russian in chat and requires labeled translations
of non-English prompts.

### How I verified the implementation

I checked the updated instructions and prompt entries, scanned the tracked
files again for Cyrillic text and reviewed the Git diff.

### Issues found and corrections

The updated rule preserves English prompts verbatim and keeps the original
wording of translated prompts in the conversation.

## 006 Simplify the FileDrop plan

2026-12-22

### Original prompt

```text
I've reviewed the proposed architecture. Overall, I like
the direction, but I think we're overengineering some
parts of the application.

Let's keep the solution proportional to the current
product requirements.

A few adjustments I'd like to make:

1. File validation

Keep layered validation using file extensions, size,
server-detected MIME types, signatures and basic DOCX
structure checks.

Remove the qpdf dependency and avoid implementing a
comprehensive OOXML parser. Keep appropriate ZIP and
XML safety limits.

2. Storage

Keep private Laravel storage, UUID filenames and
the configurable storage disk.

Remove the scheduled orphan file reconciliation process.
Keep appropriate cleanup and error handling for failed
uploads and database operations.

3. Document deletion

Keep DocumentDeletionService, database locking,
idempotency and partial failure recovery.

Simplify the pending deletion mechanism. Reuse the
existing scheduled cleanup command for retries where
possible, without unnecessary retry fields and complex
backoff logic.

4. RabbitMQ

I want to keep the lightweight transactional outbox.
I think the reliability benefits justify the additional
table and publishing command.

Keep durable queues, persistent messages, publisher
confirms, unroutable message handling and stable event IDs.

Remove advanced monitoring, backlog alerts and scheduler
heartbeat infrastructure.

5. Sessions and database

Prefer standard Laravel session management with a
session-specific document ownership identifier.

Use standard timestamp precision instead of microseconds.

Avoid unnecessary custom infrastructure.

6. Testing

Prioritize meaningful automated tests covering core
functionality, file validation, session isolation,
expiration, deletion and notification reliability.

Move advanced crash simulations, forced UUID collisions,
complex concurrency stress tests and exhaustive document
format testing out of the current scope.

Keep real RabbitMQ integration testing and browser
verification without introducing additional permanent
testing infrastructure.

7. Frontend

Add a dedicated frontend and UX refinement milestone
before final acceptance.

Include total file count, total storage usage and
remaining document lifetime on the My Files page.

8. Developer experience

Keep the proposed Docker Compose architecture and
single-command startup.

Include simple documented instructions for verifying
automatic expiration without waiting 24 hours and
inspecting RabbitMQ notifications immediately.

Document deferred production improvements and remaining
limitations in README.md.

Prioritize the complete working document lifecycle
before optional improvements.

Review my suggestions critically. If any simplification
introduces a significant security or reliability risk,
explain it before applying the change.

Update PLAN.md and AI_PROMPTS.md accordingly.

Keep the revised plan concise, practical and focused
on implementation.

Don't start development yet.
```

### Purpose

Focus the first release on a working document lifecycle and reliable
deletion notifications. Keep the current work limited to documentation.

### Why I structured the prompt this way

Inferred from the request. Grouping changes by subsystem makes the scope
cuts explicit while identifying the security and reliability guarantees
that must survive them.

### Expected result

A shorter plan with practical acceptance checks, a separate UX milestone
and a README explaining local verification and deferred production work.

### Actual result

[PLAN.md](PLAN.md) now uses one pending deletion marker, minute-based
retries, a minimal outbox and standard sessions and timestamps. It puts
the complete lifecycle before UX refinement and final acceptance.
[README.md](README.md#planned-lifecycle-check) describes the planned local
checks and remaining limitations. No implementation files changed.

### How I verified the implementation

Compared the revised documents with the eight requested adjustments,
checked the sample JSON and internal links, and reviewed the Git diff.
The walkthrough, application tests and broker checks remain unexecuted.
This checkout still contains only the development workspace.

### Issues found and corrections

Removing deep PDF checks permits some malformed or active content. A crash
during upload can leave an untracked object. Unconsumed requests can fill
broker storage. These risks were explained before editing and documented
in the README. The plan retains private downloads, bounded archive reads,
upload compensation and durable retries.

## 007 Implement the approved FileDrop plan

2026-12-22

### Original prompt

```text
I've reviewed and approved the architecture and
implementation plan.

Read AGENTS.md, PLAN.md and AI_PROMPTS.md.

Implement FileDrop according to the approved plan,
starting with the Docker environment and Laravel setup.

Work through the milestones sequentially.

For each milestone, implement the functionality,
run the relevant tests inside Docker, review your
changes and update the progress in PLAN.md.

Create meaningful Git commits after each successfully
verified milestone.

Continue autonomously through the implementation plan.

If you encounter any issues, investigate the root cause
and resolve them. Let me know if a significant
architectural decision requires my input.

Keep the implementation simple and maintainable.

Prioritize functionality, security and reliability.
We'll refine the frontend design separately.

Once completed, provide the application URLs,
testing results and any remaining issues.

Do not push to GitHub yet.
```

### Purpose

Build and verify the approved document lifecycle in sequence, with local
commits and a reproducible handoff.

### Why I structured the prompt this way

Inferred from the request. Each milestone provides a checkpoint for review
and testing. The priorities put working behavior and failure recovery first
and reserve separate approval for publication.

### Expected result

A running local stack, verified application and browser flows, current
documentation, local milestone commits and a report of outstanding risks.

### Actual result and verification

- M1 scaffolded Laravel 13.48.0 on PHP 8.4.29. The locked npm install,
  Compose validation, PHP platform checks, migrations, Apache and broker
  Management HTTP checks passed. Both the focused EnvironmentTest and
  `docker compose run --rm php php artisan test` passed (1 test, 5 assertions).
  The scheduler read a private test file written by the web service.

### Issues found and corrections

- Compose resolves environment variables before creating a new checkout's
  `.env`. A one-off settings step now supplies generated passwords through
  separate database and broker volumes. Repeated CLI startup was also
  reinstalling dependencies, so setup checks the Composer manifests before
  reinstalling. The project keeps its original instructions and prompt log
  instead of the skeleton's documentation.

### M2 result, verification and corrections

Migrated the document and outbox tables. Added asynchronous private uploads
and session-scoped listing. Ran UploadTest, then the full Docker suite
(27 tests, 153 assertions), Pint and a Chromium smoke check of both pages.
The first boundary test exposed compressed padding in the DOCX fixture.
Writing a new uncompressed member produced exactly 10,485,760 bytes.
The database and stored bytes matched for both formats.

### M3 result, verification and corrections

Added private downloads, stem editing, manual and scheduled deletion,
retryable claims and transactional outbox writes. Verified all six routes,
the minute schedule, Pint, LifecycleTest and the full Docker suite
(35 tests, 268 assertions). The first run exposed an invalid static call
to a protected Eloquent scope. Calling it on the query builder fixed the
shared lookup. Corrected test expectations for associative key order and
a second visible file with the same name.

### M4 result, verification and corrections

Installed php-amqplib 3.8.0, scheduled an independent publisher and
tested nack, mandatory return followed by ack, timeout and missing ack.
Composer initially rejected the image without sockets. Rebuilt with the
extension and verified it. The full suite passed (39 tests, 328 assertions).
The separate RabbitMQ test passed (1 test, 27 assertions) and removed its
temporary vhost. In Chromium, the first test driver tried to read an upload
body after navigation. Verified status before navigation instead and used
that disposable upload for the expiry check. With the broker stopped, a
second upload, rename, byte-for-byte download and manual deletion succeeded.
Publication failed and retained both rows. After restart the publisher sent
both, emptied the outbox and preserved the original IDs, recipient and
delivery mode 2. Management API inspection with requeue verified both again
after another restart.

### M5 result, verification and corrections

Added responsive Blade views, transfer progress, validation feedback,
keyboard-accessible dialogs, countdowns and all-page expiry refresh.
A Blade syntax failure came from inline size directives. Splitting those
directives fixed rendering. The browser test now focuses the upload tab
before triggering the file chooser. At 1280 and 360 px Chromium verified
drag and drop or keyboard selection, duplicate-submit protection, errors,
rename, matching download bytes, cancellation, deletion and isolation.
A throttled 10 MiB upload showed progress from 1% through 100% before
validation. Apache returned 413 for a 13 MiB request. Session loss produced
419. In a disposable container a second-page expiry refreshed the first
page from 21 to 20 files and from 7,266 to 6,920 bytes. Focused tests
passed (34 tests) and the full Docker suite passed (39 tests, 331 assertions).

### M6 result, verification and corrections

Started a fresh Git export without vendor or local settings under separate
Compose names and ports, then removed that disposable stack. Tested the
README flow against the main local stack. A targeted MySQL update affected
one row. My Files and both download checks reflected the cutoff before
cleanup. The next minute tick removed the expired object and its metadata.
Authenticated to RabbitMQ Management and verified both document IDs using
requeue mode. Chromium reported an unload policy message in the broker's
bundled jQuery. Login and message inspection both worked. The three
documented loopback URLs opened in Playwright.

The HTTP check found duplicate nosniff headers. Apache now replaces the
application header and the repeated download had one nosniff value and
identical bytes. Scheduler error logs use the daily channel because
background commands redirect standard error. Added HTTPS cookie and
rate-limit regression checks. An in-memory expanded ZIP fixture exceeded
the PHP test process budget. A sparse temporary file exercises the same
limit with bounded test memory. Test configuration fixes the disk to local.

Ran Compose validation and rebuild, focused tests (30 passed), the full
Docker suite (42 tests, 465 assertions) and the separate real RabbitMQ suite
(1 test, 27 assertions). Composer validation, platform checks, both package
audits, Pint on 40 files, node --check and Git diff checks passed.
Seven requeued test messages remain for local inspection. No application
documents or pending events remain. The stack is running. No push or
production deployment was performed.

## 008 Refine the FileDrop frontend

2026-12-22

### Original prompt

```text
Let's refine the frontend and user experience.

I want FileDrop to feel like a polished, modern
SaaS product that is simple and intuitive to use.

Keep the existing Bootstrap 5, Blade and jQuery stack.

Design direction:

- Clean, minimalist interface.
- Modern sans-serif typography.
- Generous whitespace.
- Centered content with comfortable side margins.
- Clear visual hierarchy.
- Subtle borders and rounded corners.
- Consistent spacing and a restrained color palette.

Avoid generic admin dashboard layouts, excessive cards,
gradients and unnecessary decorative elements.

Focus on two primary user journeys.

Upload:

Make the upload area the main visual focus.
Include drag and drop, file selection, supported formats,
real upload progress, clear validation feedback and
visible information about the 24-hour retention policy.

My Files:

Create a clean document list with file type indicators,
file size, remaining storage time, download, rename
and delete actions.

Include useful empty states and confirmation dialogs.

Clearly communicate that documents are associated
with the current browser session.

Review the running application in a real browser
on desktop and mobile, including 390px width.

Test the complete user journey and fix any visual,
accessibility or usability issues.

Preserve existing backend functionality.

Capture clean desktop and mobile screenshots
for the README.

Commit the verified frontend improvements.
```

### Purpose

Make uploading and managing documents easy on both desktop and mobile
while keeping the current stack, endpoints and session rules.

### Why I structured the prompt this way

Inferred from the request. Specifying two journeys and a phone width gives
the review concrete acceptance criteria. Real screenshots make the results
visible to someone reading the repository before running the application.

### Expected result

A focused upload flow and a responsive file list with clear feedback,
keyboard and touch controls, verified screenshots and a local commit.

### Actual result and verification

Updated both Blade pages, the shared styles and jQuery interactions. Added
local SVGs and the Inter variable font with its license. Kept the API, upload
limits, storage and session rules unchanged. Four unedited Chromium captures
in [the README](README.md#screenshots) show Upload and My Files. The file
list uses test uploads with staggered timestamps in the isolated test database.

- Ran `docker compose config --quiet` and `docker compose up -d --build`.
  Verified the local font, Bootstrap and jQuery assets in the rebuilt app.
- Ran `docker compose run --rm php php artisan test --filter='EnvironmentTest|LifecycleTest|UploadTest'`
  (39 tests, 416 assertions). The added feature test checks escaped file
  names in the document list and each action's accessible name.
- Used Playwright with Chromium in a disposable Docker container at 1360 × 820
  and 390 × 844. Checked drag and drop, keyboard and touch selection, changing
  the file, local and server errors, duplicate submission, session isolation,
  rename, byte-for-byte downloads, cancellation and confirmed deletion.
  A throttled 10 MiB transfer reported 1% through 100% before validation.
  Clearing cookies during upload produced the expected session error.
- Tested long names from 320 to 1440 px. No horizontal scrolling appeared.
  Verified pagination with 21 files. When a file on page two expired, the
  draft rename stayed intact. Closing the dialog refreshed the count to 20
  and the total size from 7,266 to 6,920 bytes.
- Ran `docker compose run --rm php php artisan test` (43 tests, 476 assertions)
  and `docker compose run --rm php php artisan test tests/Integration`
  (1 test, 27 assertions). Both passed. Pint passed on LifecycleTest.php.
  In Node 22 on Docker, `node --check public/app.js` passed and `npm audit`
  reported no vulnerabilities.

### Issues found and corrections

The initial browser run timed out during heavy Docker CPU contention.
The focused suite completed and the separate browser run passed. Adjusted
wrapping for the session notice, made the time left explicit on mobile and
kept control targets at least 44 px tall. An axe check caught a low-contrast
transition between picker states. Removed that transition and hid the empty
selection heading until a file is chosen. The repeated axe WCAG A/AA and
best-practice checks found no violations in the tested journeys. Mobile
verification used touch emulation in Chromium. Physical devices, other
browser engines and screen readers were not tested.

## 009 Independent FileDrop review

2026-12-22

### Original prompt

```text
Act as an independent senior Laravel engineer and
QA reviewer.

Review the complete FileDrop repository against
the requirements in PLAN.md.

Read AGENTS.md and use the relevant installed skills.

Inspect the actual implementation without assuming
that previous AI-generated code or documentation
is correct.

Pay particular attention to:

- File upload security and private storage.
- Session-based access control.
- Document expiration and deletion.
- Database and filesystem consistency.
- RabbitMQ publishing and failure recovery.
- Concurrent operations and duplicate notifications.
- Laravel conventions and code quality.
- Unnecessary complexity and duplicated logic.
- Automated test coverage.
- Docker configuration and reproducibility.

Run the complete automated test suite.

Verify the application using the actual Docker
environment, MySQL, RabbitMQ and a real browser.

Test manual and automatic deletion, broker downtime,
notification recovery and session isolation.

Verify startup from a clean project copy using
an isolated Docker environment.

Do not modify application code during the initial review.

Report confirmed issues with severity, location,
impact and recommended fixes.

Separate actual defects from optional improvements.

Provide a requirements checklist and release readiness
assessment.

Clearly distinguish verified results from untested
scenarios.
```

### Purpose and rationale

Review the implementation against the approved plan. Inferred rationale
— running the real stack and separating the review from fixes preserves
the evidence for each finding and tests assumptions behind earlier results.

### Expected result

A release decision, requirements checklist, confirmed defects with fixes,
optional improvements and explicit limits on what was verified.

### Actual result and verification

The [review report](docs/QA_REVIEW.md) records the source locations, exact
test commands, browser journeys and controlled failure cases. A clean export
of `fc63467` started twice on Docker Desktop. PHPUnit passed 43 default tests
and one additional broker integration test. Chromium, MySQL and RabbitMQ
confirmed ordinary deletion, isolation and recovery after a broker outage.
The disposable project, volumes, image tag and temporary export were removed.

### Issues found and corrections

Release remains on hold. Interrupted scheduled tasks left persistent locks.
Other findings cover Linux permissions, list consistency, DOCX validation,
renaming and download errors. Concurrent publishers sent copies with stable
event IDs. No application fixes were made during this review. A separate
uncommitted `pull_policy` edit appeared after the clean export. Compose
rejected `never3` in the working copy. The edit was left untouched and
excluded from the review commit.

## 010 Resolve the FileDrop review findings

2026-12-22

### Original prompt

```text
I've reviewed QA_REVIEW.md.

I agree with the confirmed findings and want to resolve
them before release.

Please address R1 through R6, along with the concurrent
RabbitMQ publisher issue.

A few implementation priorities:

R1 — Scheduler recovery

Use explicit, bounded lock lifetimes and enforce reasonable
command execution limits. Verify automatic recovery after
an interrupted scheduler process.

R2 — Docker compatibility

Fix the Linux filesystem permission issue while preserving
the existing single-command startup experience.

Avoid globally writable permissions or running application
workers as root.

R3–R6

Apply focused corrections for the inconsistent document
totals, DOCX namespace validation, Unicode filename
validation and download error feedback.

RabbitMQ

Prevent unnecessary duplicate publishing when scheduled
and manually triggered publishers run concurrently.

Keep the existing lightweight outbox architecture,
stable event IDs and at-least-once delivery semantics.

Also inspect the uncommitted compose.yaml change mentioned
in the report and restore the invalid never3 value to
the intended never policy, preserving unrelated changes.

Keep the implementation simple.

Do not introduce new infrastructure, additional service
layers or unrelated functionality.

Leave optional improvements outside the current scope
unless they can be addressed through small, justified changes.

Add regression tests for the confirmed issues and rerun
both the complete test suite and integration tests.

Repeat the relevant real-world verification scenarios,
especially scheduler restart recovery and concurrent
RabbitMQ publishing.

Update QA_REVIEW.md with the resolution status of each
finding, preserving the original findings as development
history.

Update PLAN.md and AI_PROMPTS.md.

Create focused Git commits for the verified corrections.

Provide a concise summary of resolved issues, actual
verification results and remaining limitations.

Do not push to GitHub yet.
```

### Purpose and rationale

Resolve the confirmed release issues while retaining the existing
architecture. Inferred rationale — naming the findings and requiring
real restart and concurrency tests keeps the scope focused and makes
the results comparable with the initial review.

### Expected result

Bounded scheduler recovery, non-root Linux workers, consistent totals,
stricter validation, useful download errors and serialized publishers.
Preserve history, add regression coverage and keep commits local.

### Actual result and verification

The [resolution record](docs/QA_REVIEW.md#resolution-status) maps R1–R6
and publisher contention to their individual commits. Restoring `never`
matched the tracked Compose file. No unrelated changes were present.
The clean export of `a7548b1` started with `docker compose up -d --build`
using isolated ports, image name and volumes on Docker Desktop. The Linux
checkout volume was owned by UID 1000 with mode 0755. Apache and the
scheduler ran as UID 1000. The Docker permissions regression passed.

Five tests reproduced the original list, validation and download failures.
After the fixes the full suite passed 47 tests with 514 assertions and
the separate integration run passed 1 test with 27 assertions. Pint,
Composer validation and platform checks passed. Chromium confirmed upload,
rename and download behavior, including the HTML 503 recovery link.
Interrupted jobs resumed without clearing locks. Real RabbitMQ checks
found one copy of each of six events across restart, contention and outage
scenarios. This observation does not guarantee exactly-once delivery.

### Issues found and corrections

The first entrypoint revision prevented Apache from reopening its log
pipes after dropping privileges. Adjusted pipe ownership before starting
Apache and verified HTTP 200 on both mount types. Refreshing a temporary
copy during the first setup invalidated the MySQL initialization script's
bind mount. Recreated only the disposable database and repeated startup
from a clean export with stable mounts. Corrected the fixture formatting
flagged by Pint. The review retains the remaining testing limits, including
native Linux host coverage and uncertain broker acknowledgements.

## 011 Independently verify release readiness

2026-12-22

### Original prompt

```text
Review QA_REVIEW.md and the recent Git commits
addressing the reported issues.

Independently verify that all confirmed findings
R1–R6 and the concurrent RabbitMQ publishing issue
have been resolved correctly.

Pay particular attention to scheduler restart recovery,
Docker permissions and notification delivery.

Run the complete automated test suite and integration
tests. Verify that the corrections have not introduced
regressions.

Check the application against the original functional
requirements in PLAN.md.

Focus on release readiness. Avoid introducing new
features, architectural changes or optional improvements.

Report any remaining release blockers and provide
a final verification summary.

Do not modify application code or push to GitHub.
```

### Purpose and rationale

Check the fixes in the committed release candidate against the original
scope. Inferred rationale — restarting processes and checking actual AMQP
messages can expose problems that isolated tests with a simulated clock
or broker cannot detect.

### Expected result

An independent release decision with regression evidence for R1–R6,
publisher contention and the document lifecycle. Keep application code
unchanged and keep the result local.

### Actual result and verification

No blocker found for the local Compose release at `5c4ded9`. Reviewed
the changes from `fc63467` and used two disposable Compose projects with
separate ports, databases, storage and brokers. Seven regression cases
failed against read-only mounts of the original application, routes and
views. The same cases passed on the candidate with 72 assertions. R2
used the separate Docker permissions script and full startup checks.

- Ran `docker compose config --quiet` and `docker compose up -d --build`.
  Verified UID 33 on the Desktop bind mount and UID 1000 on a Linux volume
  with mode 0755. With RabbitMQ stopped, rebuilding and recreating web and
  scheduler preserved the settings and document checksums, session and row.
- Ran `docker compose run --rm php php artisan test` (47 tests, 514
  assertions) and the separate `php artisan test tests/Integration`
  command in the same service (1 test, 27 assertions). Composer validation,
  platform checks, Pint (43 files), JS syntax and both dependency audits
  passed. The focused runs overlap the default suite.
- Restarted scheduler while both MySQL reads were blocked. Three locks
  had 55 seconds left before restart. The 14:52 UTC tick skipped both
  tasks. At 14:53 both resumed without intervention. The original manual
  ID reached RabbitMQ, cleanup removed the expired bytes and row, and
  the new expiry ID arrived at 14:54. A separate blocked cleanup started
  at 14:52:28 and its process and lock were gone by 14:53:15 while the
  table was still locked.
- Stopped RabbitMQ during both deletion paths. Both outbox rows survived
  failed publication. Two direct commands skipped a scheduled publisher.
  A second direct command also skipped an active direct publisher.
  With a 41-second row lock, the publisher finished one send and the next
  pass drained the remaining row. Verified IDs, routing, JSON fields,
  configured recipient, timestamps and persistent delivery via AMQP.
  The first two messages also survived broker restart.
- Compared both 10 MiB downloads byte for byte over HTTP and rejected
  a PDF one byte over. Chromium at 1360 and 390 px exercised upload,
  rename, download, cancel and delete. Also checked session isolation,
  invalid DOCX namespace, Unicode rename cases, private HTML 503 with
  a return link and automatic refresh at an accelerated deadline.
  The server denied access before the next physical cleanup.

### Issues found and corrections

The default Buildx activity directory was read-only. The README workaround
using a temporary `BUILDX_CONFIG` worked. No application changes were
needed. The Linux volume ran on Docker Desktop. The checks did not cover
a separate native Linux host, a full day of elapsed time or production.
At-least-once delivery permits retries after interrupted sends. The
notification contract ends at RabbitMQ.
