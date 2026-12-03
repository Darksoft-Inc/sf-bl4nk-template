# Agent workflow

This page holds project-specific notes for agents. `AGENTS.md` holds the general rules for the repository.

## Before starting

1. Pick one item from `TODO.md`.
2. Read the related code and configuration.
3. Read `config/reference.php` before changing bundle options.
4. Check `symfony.lock` before assuming a recipe or package is installed.
5. Keep the change limited to the picked item.

## Local setup checks

A fresh checkout needs these commands before browser tests work:

```bash
symfony console sass:build
php bin/console doctrine:schema:create --env=test
```

Run dev-env commands through `symfony console`: the CLI injects the `DATABASE_URL` and `MAILER_DSN` of the running Docker services, including the dynamic ports that `php bin/console` cannot see.

Run test-env commands with plain PHP (`php bin/console ... --env=test`, `php bin/phpunit`), never through the Symfony CLI. With the Docker services up, the CLI injects the container `DATABASE_URL`, which wins over the SQLite URL in `.env.test`, and the `dbname_suffix` `_test` points the run at the `app_test` database of the container, which no setup step creates. Every database test then fails on connect. `TESTING.md` names the failure messages of that mistake.

See `SETUP.md` and `TESTING.md` for details.

## Verification commands

Run the checks that apply to the change:

```bash
php bin/phpunit
symfony console lint:container
symfony console lint:yaml config/ datasets/ .github/
symfony console lint:twig templates/
symfony console lint:translations
vendor/bin/phpstan analyse --no-progress
vendor/bin/php-cs-fixer fix --dry-run
vendor/bin/twig-cs-fixer lint templates/
symfony console doctrine:schema:validate
```

Run `symfony console sass:build` after changing SCSS files. Run `vendor/bin/php-cs-fixer fix` (alias `format_php`) when the dry run reports style issues, and `vendor/bin/twig-cs-fixer fix` (alias `format_twig`) when the template lint reports them. Run `php bin/console ux:icons:lock` after using a new icon in a template.

## Limits

- Do not modify `AGENTS.md` as part of project tasks unless the user asks.
- Do not point the test environment at PostgreSQL or create an `app_test` database to make a test command work. The suite uses SQLite; run it with `php bin/phpunit`.
- Do not commit generated files from `var/`, `public/assets/`, or `assets/vendor/`.
- Do not add PHPStan suppressions or a baseline to hide errors.
- Do not use `json_decode()` for request data. Use `MapRequestPayload` or `MapQueryString`.
- Do not assume package configuration from older Symfony versions. Check `config/reference.php` and `config/schema.json`.
- Do not use real secrets in committed files.

## When changing behavior

- Write a failing test first for bug fixes.
- Update `docs/` when commands, configuration, or flows change.
- Mark the matching item in `TODO.md` as done after verification.
- State what changed and what command verified it.
- Generate a migration with `symfony console make:migration` while the dev database runs under Docker. Hand-write a migration only when the database is unreachable, and run `symfony console doctrine:migrations:migrate -n` to validate it once the services are up.
