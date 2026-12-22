# FileDrop plan

## Prepare the development environment

- [x] Verify that `main` tracks the existing FileDrop repository.
- [x] Check Docker Engine and Compose, build the PHP CLI image and verify
  Composer and the [Laravel 13 runtime requirements](https://laravel.com/docs/13.x/deployment#server-requirements).
- [x] Review the five requested skills, pin their source and test installation
  and Git exclusions in a disposable checkout.
- [x] Document the workflow and record the original setup prompt.
- [ ] Install the skills in this checkout using [the project instructions](AGENTS.md#install-on-each-checkout).
  Codex could not create `.agents/` here. Confirm five verified directories
  and no tracked files under `.agents/skills/`.

## After the user requests application development

Scaffold Laravel 13 in Docker while preserving the existing repository files.
Run its baseline tests before implementing features. Decide which additional
services are needed when the application requirements are known.

Publishing to GitHub requires separate, explicit user approval.
