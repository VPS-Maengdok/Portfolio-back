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

## Uploaded pictures and backups

- Project pictures are written to `public/uploads/projects/<project id>/` and served by
  Caddy at `PUBLIC_UPLOADS_BASE_URL` (`https://back.maengdok.fr/uploads` in production,
  set in `docker-compose.prod.yaml`; the API exposes it as `url` on every picture).
- In production this directory is the external Docker volume `portfolio_uploads`.
  It is not in the image and not in Git, and the database only stores the relative
  `path`: losing the volume loses every image file.
- Back it up regularly with one line (run on the host, nothing runs automatically):

  ```
  docker run --rm -v portfolio_uploads:/data:ro -v "$PWD":/backup alpine tar czf /backup/portfolio_uploads-$(date +%F).tar.gz -C /data .
  ```

  To restore, extract the archive into an empty `portfolio_uploads` volume the same way.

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

## Hidden employer and school

An experience or a project can hide its employer (`isCompanyVisible`), and a
project can hide its school (`isSchoolVisible`). When hidden, the public
serializers send `null` instead of the company or school and expose the generic
`companySector` of the translation. `GET /company/*` and `GET /school/*` are
reserved to administrators. Administration responses always carry the real
name with the flag.

A write is refused with a 422 (`hidden_employer.company_name_leak` or
`hidden_employer.school_name_leak`) when the hidden name appears in:

- a translated text, a slug or a link of a project or an experience (the final
  state of the entry is checked, so an update is checked against what is
  already stored);
- the URL, the repository URL or a translated label of a link written through
  `/link` and attached to a project with a hidden company or school; the link
  is refused, never rewritten;
- `freelanceCompanyName` of a curriculum, when it contains the name of a hidden
  company or school of an experience or a project attached to that curriculum.

Known limits:

- only exact occurrences are detected, ignoring the case: a slug such as
  `acme-corp` does not match the name `Acme Corp`, and an abbreviation or a
  misspelling is not detected;
- data saved before the flag was set are not examined again, and a later change
  of a flag or of an attachment does not recheck `freelanceCompanyName`;
- the school of an education is always public: it is curriculum content;
- pictures (`label`, `slug`) are not checked.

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
  Failed messages are covered in "Retention and erasure of quote requests".

## Retention and erasure of quote requests

Quote requests are kept 24 months from the last exchange (`purgeAfter`, computed
by `Quote::recordExchange()`), whatever their status: an accepted quote is purged
like the others, the invoice kept in the billing tool being the retention proof.

Commands (every output holds numbers only, never a name or an address):

- `php bin/console app:quote:purge [--dry-run] [--batch-size=100]` deletes the
  expired quote requests in bounded batches (1 to 1000), one transaction per
  batch, and only the quotes that are still expired when the batch runs. A failing
  batch is rolled back, the command stops with a failure exit code and a
  translated message. `--dry-run` only counts.
- `php bin/console app:messenger:purge-failed [--dry-run] [--days=30]` deletes the
  messages of the `failed` Messenger queue older than 30 days (1 to 3650). The
  native `messenger:failed:remove` cannot filter by age.
- `php bin/console app:access-token:purge` deletes the expired administration
  tokens.

Scheduling uses the cron of the host, with no scheduler service and no
dependency. `deploy/crontab` runs `deploy/retention.sh` every day at 03:17.

1. Copy the repository files to the host (the deployment already holds
   `docker-compose.prod.yaml` in `/opt/portfolio-back`; adjust `PORTFOLIO_DIR`
   in `deploy/crontab` and the path of the script if it differs).
2. Install it: `sudo install -m 0644 deploy/crontab /etc/cron.d/portfolio-back-retention`
   (the script must be executable: `chmod +x deploy/retention.sh`).
3. Monitor it: each run appends to `/var/log/portfolio-back/retention.log` one line
   `<UTC date> <command> exit=<code>` followed by the counts printed by the
   command, nothing else. Check that the last line is recent and that no recent
   line has a non zero code, for example
   `grep -c 'exit=[1-9]' /var/log/portfolio-back/retention.log` and
   `find /var/log/portfolio-back/retention.log -mmin -1500` (no output means
   no run in the last 25 hours). The script itself exits with 1 if any
   command failed, which cron reports by mail when a mailer is configured.

Client address: no address, and no hash of it, is stored with a quote, so there
is no `ipHash` to empty. The only trace is the key of the rate limiter (an HMAC of
the address) in the `cache.quote_limiter` pool, which expires with the limiter
window (one hour at most).

Messenger: `messenger_messages` (queues `async` and `failed`) holds the quote
reference and, for a failure, the class and code of the cause: no name, email or
message. When a quote is deleted before its notification is handled, the handler
throws an `UnrecoverableMessageHandlingException`: the message is not retried but
it is sent to the `failed` transport (a test covers it), where its orphan
reference stays until `app:messenger:purge-failed` removes it after 30 days.

Administration routes (role `ROLE_ADMIN`): `POST /quotes/export` (right of
access), `DELETE /quotes/{reference}` and `POST /quotes/erasure` (right to
erasure). The email address travels in the JSON body `{"email": "..."}`, never in
the URL. Described in `docs/openapi/admin.yaml`.

Where quote data can still exist after a deletion (for the GDPR register):

- the mailbox that receives the notification of each quote (`QUOTE_NOTIFICATION_RECIPIENT`):
  name, email and message in clear text, with the client address as Reply-To;
- the database backups, kept 30 days;
- the `failed` queue only holds the orphan reference, removed after 30 days;
- no `ipHash` is stored.

## Operations

Operations (deploy, rollback) are documented in the private ops handbook.
