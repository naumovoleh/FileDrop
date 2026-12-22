# FileDrop project instructions

Read [PLAN.md](PLAN.md) before starting work. The current scope is environment
preparation. Wait for the user to request application development before
scaffolding Laravel 13 or adding features.

## Project skills

Ignore all globally installed skills. Use only the skills installed under
`.agents/skills/` in this checkout. Before changing code, read each relevant
`SKILL.md` and the rule files that apply to the task. Use multiple skills
when their scopes overlap. Check examples against the project's actual
PHP, Laravel and test framework versions.

| Skill | When to use it |
| --- | --- |
| `laravel-best-practices` | Laravel structure, routing, validation, models and framework conventions |
| `php-best-practices` | PHP types, interfaces, error handling and code review |
| `laravel-owasp-security` | Authorization, untrusted input, uploads, downloads and security reviews |
| `laravel-testing` | Test design, fixtures, assertions and regression coverage |
| `laravel-database-optimization` | Migrations, Eloquent queries, indexes, transactions and performance |

### Install on each checkout

The five skills come from [AsyrafHussin/agent-skills](https://github.com/AsyrafHussin/agent-skills/tree/main/skills)
under the MIT license. The [installer](scripts/install-skills.sh) pins
[the reviewed revision](https://github.com/AsyrafHussin/agent-skills/tree/03baa50b871f2726562db06fe8df7090d6b5c6c9/skills).
Run from the repository root with Docker running.

```sh
docker compose build php
docker compose run --rm php sh scripts/install-skills.sh
```

Expect one `Verified` line per skill. The installer checks Git exclusions,
copies the upstream license and compares the five directories with the pinned
source. If an existing skill differs, inspect the diff and preserve local edits
before reinstalling. Review upstream changes before changing the pin.
Keep `.agents/skills/` ignored. Never force-add it or substitute global skills.

## Development and verification

- Run all development tools and services in Docker. Use
  `docker compose run --rm php <command>` for PHP, Composer, Artisan and tests.
  Add other services to Compose only when the work requires them.
- Follow Laravel and PHP best practices. Apply SOLID, DRY and KISS. Keep
  responsibilities clear, reuse established framework conventions and remove
  real duplication. Avoid speculative abstractions and unnecessary dependencies.
- Verify generated code with automated tests. Cover the requested behavior,
  failure cases and regressions. Use isolated test data. Once Laravel is
  installed, run the relevant tests followed by the full suite with
  `docker compose run --rm php php artisan test`. For environment changes,
  validate Compose and exercise the affected tools in a container.
- Report the commands run, observed results and any checks still blocked.
  Distinguish environment checks from application tests.

## Language

- Use English for all project files and content, including documentation,
  code, comments, UI text, error messages, tests and commit messages.
- Chat replies and progress updates may be in Russian.
- In the prompt log, preserve English prompts verbatim. For other languages,
  record a faithful English translation and label it with the source language.
  Keep the original wording in the conversation.

## Documentation and Git

- Keep [README.md](README.md) current with tested setup commands and
  [PLAN.md](PLAN.md) current with completed, blocked and planned work.
- Append each significant user prompt to [AI_PROMPTS.md](AI_PROMPTS.md)
  in order. Include the prompt following the language rules above, its purpose,
  why it was structured that way, expected and actual results, verification
  steps, issues found and corrections. Label inferred rationale. Record only
  observed outcomes and identify unverified work. Preserve prior entries.
- Work on `main`. Inspect the worktree and index before editing or committing.
  Preserve unrelated changes, stage only intended files and review the diff.
  Make meaningful local commits as each coherent change is verified.
- Keep secrets, local settings and downloaded skills out of Git. Do not push
  to GitHub or otherwise publish until the user explicitly approves publication.
