# FileDrop AI prompts and engineering decisions

These are the ten key prompts I used to build and test FileDrop on
22 December 2026. Expand each entry to read the prompt. Entry 002 uses the corrected
10 MB limit (10,000,000 bytes).
I omitted routine setup messages, language preferences and submission
discussion. The explanations summarize my decisions and the results
recorded at each stage.

## How the work was organized

I planned the architecture first, then split implementation into milestones
and asked for a separate review. Here are four examples of how those
instructions shaped the application.

| Prompt | Why I structured it this way | What changed |
| --- | --- | --- |
| [002](#002-review-and-plan-filedrop) | I separated the requirements from my design proposals and asked for a critique before coding. That gave me a chance to challenge the scope while changes were still cheap. | The plan defined what happens when a document expires before cleanup or RabbitMQ is offline during deletion. |
| [003](#003-simplify-the-filedrop-plan) | I listed what to keep and what to cut for each subsystem. Losing a notification during an outage mattered more for this assignment than exhaustive PDF parsing. | I kept the transactional outbox and dropped qpdf and scheduled filesystem scans. |
| [004](#004-implement-the-approved-filedrop-plan) and [005](#005-refine-the-filedrop-frontend) | I asked for tests after each milestone and a separate browser pass because backend tests cannot show whether the upload flow works on a phone. | The browser review caught contrast and heading issues and checked both workflows at 390 px. |
| [006](#006-independent-filedrop-review) to [008](#008-independently-verify-release-readiness) | I asked for a read-only review first, then fixes and a separate verification pass. I wanted reproducible failures before changing working code. | The review found that an interrupted scheduler could block cleanup for almost a day. Bounded locks and execution timeouts let the next eligible run recover. |

**Tools and model selection.** I used Codex with five
[project-local skills](../AGENTS.md#project-skills). Laravel and PHP guidance
covered framework conventions and error handling. The OWASP, database
and testing skills guided the checks for access control, transactions and
failure recovery.

I used Codex with GPT-6 for release preparation in entry 009.
I did not record the model for each earlier stage.

**Independent verification.** The first review tested the committed
application against the plan before any fixes. It reproduced failures
despite a passing suite. The follow-up ran the new regression cases against
both revisions and checked real processes, files and messages. See the
[original findings and resolution record](QA_REVIEW.md).

## 001 Prepare the development environment

<details>
<summary>Original prompt</summary>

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

</details>

I asked Codex to prepare Docker and record the project rules before
writing application code. That gave later sessions the same environment,
coding conventions and testing requirements.

The installer passed twice in a disposable checkout. Once permissions
were available, it verified all five skills in the working copy. Git
ignored all 187 local files, including the license.

## 002 Review and plan FileDrop

<details>
<summary>Planning prompt with the corrected file size limit</summary>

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

The maximum file size is 10 MB.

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

</details>

I asked for a plan I could review before approving implementation.
I separated the required behavior from my design proposals so Codex
could question choices such as how to handle a broker outage.

The initial plan covered private UUID filenames, session ownership, UTC
expiry, shared deletion and durable notifications. Checked the JSON contract,
container extensions and failure paths. The CLI image lacked MySQL, ZIP
and the proposed qpdf tool. The next revision removed qpdf from scope.

## 003 Simplify the FileDrop plan

<details>
<summary>Original prompt</summary>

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

</details>

I reviewed the plan one subsystem at a time. I kept retries for failed
deletions and notifications because both affect the document lifecycle.
I limited document inspection to checks suitable for this assignment.

Checked all eight changes, document links and the sample message. The plan
kept bounded ZIP and XML inspection, ordinary Laravel sessions, per-minute
retries and stable event IDs. It added UX acceptance and documented the
risks of partial uploads, limited format checks and queue growth. Runtime
verification was still pending.

## 004 Implement the approved FileDrop plan

<details>
<summary>Original prompt</summary>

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

</details>

I asked for a test run and a commit after each milestone so that a
failure could be traced to a smaller set of changes.

| Stage | Implementation and verification |
| --- | --- |
| M1 | Started Laravel and the Docker services. One-off setup solved credential bootstrapping. The first isolated MySQL test passed. |
| M2 | Added private uploads and scoped lists. Fixed DOCX fixture compression and verified both formats at the original size limit. All 27 tests passed. |
| M3 | Added download, rename, shared deletion and outbox writes. Corrected a query scope call. All 35 tests passed. |
| M4 | Enabled sockets for php-amqplib. Checked negative acknowledgements, returns, timeouts and recovery with the broker stopped. Passed 39 tests plus one real broker test. |
| M5 | Fixed Blade rendering and checked keyboard use, progress, session loss and cross-page expiry in Chromium. Passed 39 tests. |
| M6 | Repeated clean startup and the local walkthrough. Removed a duplicate response header and fixed scheduler logging. Passed 42 tests plus one integration test. |

The [milestone record](PLAN.md#verification-record) includes assertion
counts and the limits of these checks.

## 005 Refine the FileDrop frontend

<details>
<summary>Original prompt</summary>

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

</details>

I focused the browser review on uploading and managing files. I specified
a 390 px viewport to check whether users could still read filenames,
see the time remaining and reach the file actions on a phone.

Verified upload, rename, download, delete and session isolation in Chromium
at 1360 and 390 px. Fixed contrast and an empty heading found by axe. A
rename draft survived expiry on another page. Captured the four
[screenshots](../README.md#screenshots). Passed 43 tests and one integration
test. Mobile checks used emulation.

## 006 Independent FileDrop review

<details>
<summary>Original prompt</summary>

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

</details>

I asked for a read-only review of the committed application. I wanted
to reproduce failures in a clean environment and record their impact
before deciding which fixes to make.

A clean export of `94f02b0` passed 43 tests and one integration test. The
review still put release on hold. Interrupted jobs retained locks for
almost a day. It also found Linux permission errors, inconsistent totals,
DOCX and rename validation gaps, lost download guidance and duplicate
publication. The invalid working-copy pull policy was kept separate.

## 007 Resolve the FileDrop review findings

<details>
<summary>Original prompt</summary>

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

</details>

I used the confirmed findings as the scope for this round. Each fix
had a concrete check, such as interrupting the scheduler and observing
whether cleanup resumed without manually clearing a lock.

Restored the Compose policy and verified [R1–R6 and publisher
serialization](QA_REVIEW.md#resolution-status). Corrected Apache log
pipe ownership after dropping privileges. UID 1000 startup, scheduler
recovery and overlapping publishers passed. Six distinct events arrived
across the broker checks. Passed 47 tests and one integration test.

## 008 Independently verify release readiness

<details>
<summary>Original prompt</summary>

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

</details>

I requested a separate verification pass against the original requirements.
Running regression cases on both revisions showed whether the tests
could detect the original defects.

Seven cases failed with the original code and passed on `1e79631`. The
Docker permissions check passed separately. Restarting the blocked scheduler
left both jobs able to resume without clearing locks. Across two clean stacks,
11 deletions produced 11 distinct messages and both outboxes drained.
The full suite passed 47 tests with 514 assertions, plus one integration
test with 27 assertions. The [verification record](PLAN.md#independent-review-and-open-work)
covers the local release decision.

## 009 Prepare the local release

<details>
<summary>Original prompt</summary>

```text
I've reviewed the findings.

Validate each issue against the actual implementation
and fix confirmed defects, security problems and missing
requirements.

Keep changes focused and avoid unnecessary refactoring.

Add regression tests where appropriate and rerun
the complete test suite after corrections.

Prepare the project for release.

## README.md

Create concise, professional English documentation
including:

- Project overview and screenshots.
- Technology stack.
- Architecture and important technical decisions.
- Docker installation and startup instructions.
- Environment configuration.
- Application and RabbitMQ Management URLs.
- Instructions for inspecting RabbitMQ messages.
- How to test expiration without waiting 24 hours.
- Automated testing commands.
- Known limitations.

Verify that all documented commands actually work.

## AI_PROMPTS.md

Finalize the AI-assisted development history using
the actual prompts and implementation results.

Explain my planning-first approach, architectural
decisions, model selection, use of agent skills
and independent verification.

Preserve original prompts verbatim and use collapsible
Markdown sections for lengthy prompts.

Keep the explanations concise and natural.

Do not invent prompts, decisions, issues, model usage
or verification results.

## Final verification

Review Git status and tracked files.

Ensure no credentials, uploaded documents, runtime
data, dependency directories or unrelated development
artifacts are committed.

Verify the application from a clean project copy
using the documented startup instructions.

Update PLAN.md and create the final logical Git commits.

Provide a concise release report covering completed
requirements, test results, remaining limitations
and repository status.

Do not push to GitHub until I approve publication.
```

</details>

I asked Codex to follow the README from a clean copy. That would expose
any setup step that depended on local settings, installed packages or
files missing from Git.

The earlier R1–R6 and publisher fixes were still present. Two related tests
failed before correction. An upload with only dots and Unicode separators
in its stem returned 201. A download from an unconfigured disk returned 500.
Commits `8092efd` and `1d5d05a` corrected those responses to 422 and 503.
The two tests passed with 13 assertions. Chromium confirmed both outcomes.

The [README](../README.md) now covers the architecture, startup, configuration,
expiration and message inspection. A fresh export with isolated Docker
names and ports passed both documented suites (49 tests, 527 assertions
and 1 integration test, 27 assertions) and the UID 1000 permissions check.
The MySQL update affected one test file. Its download returned 404 before
cleanup. The management API returned both deletion reasons and the same
two IDs on repeated reads with requeue enabled.

Checked the tracked file list, ignore rules and credential patterns. No
local secrets or uploaded files were found in the tracked tree. Compared
the earlier prompt blocks with the pre-release log and kept the existing
translations. Publication remains subject to separate approval.

## 010 Add optional GNU Make commands

<details>
<summary>Original prompt</summary>

```text
Let's improve the developer experience by adding
a simple, cross-platform Makefile to the project root.

The project should be easy to run on macOS, Linux
and Windows with Docker Desktop.

Review the existing Docker configuration and README
before implementing it.

Include the following commands:

- make help
- make setup
- make up
- make down
- make restart
- make logs
- make status
- make test
- make test-integration
- make lint
- make shell
- make cleanup
- make publish

The setup command should build and start the complete
application from a clean repository clone.

Keep the Makefile simple and self-documenting.
Use .PHONY targets and make help as the default target.

Reuse existing Docker Compose and Artisan commands.

Cross-platform compatibility:

- Support GNU Make on Linux, macOS and Windows
  environments where Make is available.
- Avoid host-specific shell commands and Bash-only syntax.
- Avoid dependencies on host utilities such as grep,
  awk, sed, chmod and Unix-specific path handling.
- Run application-related commands inside Docker
  containers wherever possible.
- Use Docker Compose V2 syntax.
- Ensure consistent behavior across operating systems.
- Keep Make optional.

Do not introduce destructive commands that remove
persistent volumes or application data.

Update README.md with:

- Quick start using Make.
- Quick start using standard Docker Compose commands.
- Windows PowerShell instructions.
- Linux and macOS instructions.
- A table of Makefile commands and their equivalent
  Docker Compose commands.

Verify all commands in the available environment.

Clearly distinguish tested platform compatibility
from compatibility that has only been reviewed.

Update AI_PROMPTS.md and create a focused Git commit.

Do not push to GitHub yet.
```

</details>

I kept Make optional and asked for the equivalent Compose commands
alongside each shortcut so a reviewer with only Docker Desktop could
still run the application and tests.

Added 13 phony targets and [both quick starts](../README.md#quick-start).
The default help and `make help` matched. The command table matched the
Make dry run. The first build timed out fetching the Composer image.
Pulling that image separately and rerunning `make setup` succeeded without
changes to the Docker configuration.

All targets ran on macOS in a clean Git export with isolated Docker names,
ports and volumes. Checked live logs, the interactive non-root shell,
cleanup of an expired test PDF and publication of its event. Restart
skipped both setup jobs. The active file, settings, database row and
RabbitMQ event survived both restart and a down/up cycle. Pint passed
43 files. PHPUnit passed 49 tests with 527 assertions and the separate
RabbitMQ test passed 27 assertions.

In a Linux container, GNU Make 4.4.1 ran help and expanded the recipes
with same-named files present. Native Linux and Windows PowerShell were
reviewed only.
