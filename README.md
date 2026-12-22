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

## Working on FileDrop

- [Project instructions and local skill installation](AGENTS.md)
- [Current scope and next steps](PLAN.md)
- [Prompt history and verification](AI_PROMPTS.md)

Keep commits local on `main` until the user explicitly approves publication.
