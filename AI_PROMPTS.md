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

### Original prompt

```text
я выдал доступ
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
