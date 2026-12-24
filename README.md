# Maengdok - Portfolio back

Symfony API of the portfolio, served by FrankenPHP (classic mode, no worker) on
port 8080 and exposed directly to Traefik on `back.maengdok.fr`.

## Local

```bash
cp .env.sample .env        # then fill in the real local values
docker compose up -d --build
curl "http://localhost:8000/curriculum/first?locale=fr"
```

The repository is bind-mounted on `/srv/app`; the API listens on
`127.0.0.1:8000` only. Networks: `portfolio`, `postgresql` (external).

## Production image

- `docker/prod.Dockerfile`: `dunglas/frankenphp` (PHP 8.4, Debian bookworm),
  extensions `pdo_pgsql`, `intl`, `opcache`, runs as `www-data`.
- No secret in the image: `.env`, `.env.dev` and `public/uploads` are excluded by
  `.dockerignore`; the image only contains a `.env` with `APP_ENV=prod`.
  Every real value comes from `env_file: .env` in `docker-compose.prod.yaml`.
- Server config in `docker/Caddyfile` (both images): HTTP on 8080, `/uploads/*`
  (writable volume) served as static files only, PHP is never executed there.
- Networks: `proxy` (Traefik), `portfolio`, `postgresql`. No published port.
- Real client IP: `SYMFONY_TRUSTED_PROXIES=private_ranges` and
  `SYMFONY_TRUSTED_HEADERS` are set in the prod compose. Safe because only
  containers on these private Docker networks (Traefik) can reach the back, and
  Traefik overwrites any `X-Forwarded-For` sent by the client.

## CI

Every pull request, and every push to `main`, runs
`.github/workflows/ci.yml`:

- `checks` job, with a `postgres:17` service: `composer validate`, `composer install`,
  `lint:container`, `lint:yaml config`, creation of the test database, the migrations,
  `doctrine:schema:validate` and the whole PHPUnit suite;
- `composer audit` on `composer.lock`: fails on a high or critical advisory
  (lower severities are listed, not blocking);
- a build of the production image (`docker/prod.Dockerfile`), not pushed;
- a gitleaks secret scan of the new commits;
- the tests of the GHCR cleanup and published ports scripts, and the check of `docker-compose.prod.yaml`;
- the conventions job: no comments outside the documented exceptions, no em dash, no hard-coded
  validation or exception message, and a baseline that never grows;
- commitlint on the commit messages (Conventional Commits).

Each push to `main` publishes the production image to GitHub Container Registry,
tagged `sha-<commit>` (`release.yml`). Deploys are manual and need an approval
(`deploy.yml`). Dependabot opens weekly update pull requests against `main`.

## Quote notification emails

A quote request is saved first, then a message holding only the quote reference
is queued on the `async` Messenger transport (Doctrine, table
`messenger_messages`). The `portfolio_messenger` service runs
`messenger:consume async`, reloads the quote and sends a plain text email to
`QUOTE_NOTIFICATION_RECIPIENT` through `MAILER_DSN`, with the client address as
Reply-To. Three retries (1, 5 and 25 minutes), then the `failed` transport:
`php bin/console messenger:failed:show` and `messenger:failed:retry`.

- Dev and test default to `null://null` and a non personal recipient. In
  production both variables are mandatory and are set in the server `.env`
  (never in the repository); the SMTP DSN carries the credentials.
- `messenger_messages` holds only quote references: list it in the GDPR register.
  Purging failed messages is handled separately.

## Operations

Operations (deploy, rollback) are documented in the private ops handbook.
