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

## Example project for local testing

`php bin/console app:seed:example-project` creates, in `dev` and `test` only (it exits
with an error in any other environment), an example project (`isExample`, fr/en/ko)
with three generated 1600x1000 screenshots and their fr/en/ko `alt`. No HTTP call, no
token, no user.

- Idempotent: a complete example project is left untouched and reported. Complete means
  the expected number of pictures (3, 1 or 0), fr/en/ko translations on the project and
  fr/en/ko `alt` on every picture, and every picture file present on disk.
- An incomplete example project (for example left without picture by an older failed run)
  is reported with what is missing and the command exits with a non-zero code, changing
  nothing. `--repair` deletes only the incomplete example projects (database, pictures,
  files, `projects/<id>` folder) and recreates them; complete and non example projects
  are never touched.
- `--reset` deletes the example projects, their pictures and their files, then recreates them.
- `--without-gallery` also creates a second example project with no picture.
- `--single-image` also creates a third example project with exactly one picture
  (slug `example-project-single-image`). Options can be combined, and `--reset` always
  deletes all three example projects before recreating the requested ones.
- `--count=N` (1 to 50) also creates N varied example projects (`example-list-01`, ...) to fill the project list, one in five with a picture; it can be re-run with a larger N, and `--reset` deletes them too.
- Files go to `public/uploads/projects/<project id>/` and are served at
  `http://localhost:8000/uploads/projects/<project id>/<name>.png`. Set
  `CSP_IMG_ORIGINS=http://localhost:8000` on the front in development.

```
docker compose exec portfolio_back php bin/console app:seed:example-project --without-gallery
```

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
  Purging failed messages is handled separately.

## Operations

Operations (deploy, rollback) are documented in the private ops handbook.
