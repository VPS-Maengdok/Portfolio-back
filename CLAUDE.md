# Portfolio back: working rules

Read this file before changing anything. The CI enforces most of it.

## Stack and architecture

- Symfony 7.4, PostgreSQL, Doctrine ORM and migrations.
- Production runs FrankenPHP 1.13.4 with PHP 8.4.27 (the base image of both Dockerfiles) behind Traefik.
- Layers under `src/`: `Controller`, `Service`, `Repository`, `Entity`, `DTO` (and `DTO/I18n`), `Serializer`, `Listener`, `Security`.
- Translated entity content lives in the `*I18n` entities; messages returned by the API live in the Symfony translations (`translations/messages.{fr,en,ko}.yaml` and `translations/validators.{fr,en,ko}.yaml`).
- The JSON of the API uses camelCase.
- This project has no administration interface. It exposes stable administration routes and an OpenAPI contract for the future Core API project. This is a decision of the project owner.
- Fixtures are the "example" fixtures.

## Decisions already taken

- API envelope: `{request: {result, code, msg, key}, data}`, with the real HTTP status. `key` is a stable English translation key and the front translates it.
- A quote request is saved in the database before any email is sent. Emails go through Symfony Messenger with a Doctrine transport.
- The price estimate is recomputed on the server.
- The native lazy objects of Doctrine (`enable_native_lazy_objects`) require PHP 8.4 or later; no `proxy_dir` and no `auto_generate_proxy_classes` are configured.

## Conventions enforced by the CI

1. No comments in the code (PHP, YAML, Twig, shell, Docker, env, XML). Allowed exceptions:
   - tool directives that are indispensable (`shellcheck disable`, `@phpstan-ignore`), justified in the commit message;
   - Symfony Flex markers (`###>` and `###<`);
   - the version comment after a pinned SHA (`# v1.2.3`), read by Dependabot;
   - the `@var` docblocks of `src/DTO`, used by PropertyInfo to type arrays.
2. Everything is in English in the code: identifiers, routes, branch names and commit messages. Database tables and columns are only renamed through a migration.
3. Every text displayed or returned goes through the fr, en and ko translations (Translator and `*I18n`). Each key exists in the three languages. Validation constraints and client-facing exceptions use translation keys, never literals.
4. The API returns stable error keys and real HTTP statuses in the envelope above.
5. No em dash in any text. Korean is never romanized.
6. One branch and one pull request per batch, back before front.

## Guards (job `conventions` and PHPUnit)

All scripts are in `.github/guards/`. Run them from the repository root:

    php .github/guards/guard.php comments
    php .github/guards/guard.php dashes
    php .github/guards/guard.php messages --baseline=.github/guards/hard-coded-messages-baseline.txt

- `comments`: the PHP tokenizer for `.php` files, line rules for YAML, shell, Twig, Dockerfile, env and XML files. An inline `#` after a value is only accepted as a version or a shellcheck directive.
- `dashes`: no em dash in tracked text files.
- `messages`: scope is `src/` and `templates/`. It flags a string literal that is not a translation key (lowercase dotted, such as `error.not_found`) in a `message:` argument, in a `'msg' =>` entry, and in the arguments of `new X(...)` when X is an HTTP exception (`*HttpException`), an `AuthenticationException`, an `AccessDeniedException` or the plain `Exception`. A single capitalized word is accepted (for example the `Bearer` challenge). Internal exceptions such as `LogicException` are not checked because their message is never returned to a client. Messages built outside these calls or in logs are not covered. Twig templates under `templates/` are also scanned: any letter left once Twig tags, HTML tags and `<style>` blocks are removed is a hard-coded text (use `|trans`). Text attributes (`alt`, `title`, `aria-label`, `placeholder`) and string literals shown by `{{ }}` or `{% set %}` (such as `|default('N/A')`) are flagged too; the arguments of `date`, `join`, `split`, `replace`, `trans`, `attribute`, macro calls and `==` comparisons, translation keys and HTML entities are ignored.
- The baseline file freezes the literals that existed before the guard. It can only shrink: when a literal is fixed, remove its line (a stale line fails the guard). Do not add lines: on pull requests, the `baseline-growth` step fails when the baseline has more lines than on the target branch. It does not detect an entry replaced by another one, and it is skipped when the target branch has no baseline yet.
- `TranslationParityTest` checks that every translation file is a covered domain in the three locales, that all locales define the same keys, that no translation is empty, that every key used in `src/` exists, and that no key is unused.
- `GuardScriptTest` tests the guards on fixtures.

## Tests

    docker compose exec portfolio_back php bin/phpunit
    docker compose exec portfolio_back php bin/phpunit tests/Service/PictureServiceTest.php
    docker compose exec portfolio_back php bin/phpunit --filter testName tests/Path/FileTest.php

The PHP image needs the `gd` extension (the dev Dockerfile installs it).

### Functional tests on PostgreSQL

Tests in `tests/Functional` (and the invalid token test of `AuthenticationEnvelopeTest`) use a real PostgreSQL database and belong to the PHPUnit group `database`. They extend `DatabaseTestCase`, which runs each test in a transaction rolled back at the end, disables the kernel reboot between requests, and refuses to run unless the database name ends with `_test`. The migrations seed the locales, the tests create everything else. Do not load production fixtures.

Local run with Docker (the `portfolio_back` service reaches the shared PostgreSQL server of the `postgresql` network through the `DATABASE_URL` of `.env`; the test database is the same name with the `_test` suffix, `app_test` for the sample URL):

    docker compose exec portfolio_back php bin/console doctrine:database:create --env=test --if-not-exists
    docker compose exec portfolio_back php bin/console doctrine:migrations:migrate --env=test --no-interaction
    docker compose exec portfolio_back php bin/phpunit
    docker compose exec portfolio_back php bin/phpunit --group database
    docker compose exec portfolio_back php bin/phpunit --exclude-group database

The database role of `DATABASE_URL` must be allowed to create databases. Re-run the migrate command after pulling new migrations.

In CI, the `checks` job starts a `postgres:17` service (user, password and database `app`, the `serverVersion` of `doctrine.yaml`), sets `DATABASE_URL` to it, creates the test database, applies the migrations, runs `doctrine:schema:validate` and then runs the whole suite. Without a reachable database, only `--exclude-group database` can pass.

Other CI jobs: `lint:container`, `lint:yaml`, `composer audit`, production image build, gitleaks and the compose port scripts in `.github/scripts/`.

## Batch procedure

1. `git fetch origin`, `git checkout main`, `git pull --ff-only origin main`, then create a new branch from `main` (never from an old batch branch or a `backup/*` branch).
2. One commit per step, Conventional Commits in English (`type(scope): subject`, lowercase type, no trailing period, header up to 100 characters). On pull requests, commitlint checks them (`.commitlintrc.json`).
3. Commit identity: commits are made solely in the name of `Maengdok <maengdok@outlook.com>` (author and committer), with no `Co-authored-by` or `Co-Authored-By` trailer and no "Generated with" mention.
4. Run the full test suite before opening the pull request. One pull request per batch.
5. No migration, dependency or change of behavior outside the batch scope.
