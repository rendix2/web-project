Web Project
===========

A template of a Nette 3.2 application with user management. A fork of `nette/web-project`.

PHP 8.5+, PostgreSQL 17, Redis, Doctrine ORM, Latte, Bootstrap 5, Vite, Codeception, PHPStan. Everything runs in Docker.


What is in it
-------------

- **Accounts:** registration with activation by e-mail, a new activation e-mail, login with "stay logged in", password reset,
  change of password and of e-mail (confirmed from the new address), signed in devices, sign in history, deleting the own account.
- **Security:** limits of sign in and form attempts, password history, a check of leaked passwords, e-mails about changes of the
  credentials, security headers, permissions in one place.
- **Administration:** users (details, e-mail and password separately, roles, history), roles, an overview of sign ins. The role
  `Admin` cannot be deleted or renamed and the last active administrator stays.
- **Languages:** Czech, English, Slovak.


Start
-----

	docker compose up -d --build

The first time (the lock files are not in the repository):

	docker compose exec web-project-web as-dev composer install
	docker compose exec web-project-web as-dev sh -c 'npm install && npm run build'
	docker compose exec web-project-web make db

`make db` **drops the whole schema**, runs the migrations and loads the fixtures.

| Service | Address |
|---|---|
| Web | http://localhost:9180 |
| Adminer | http://localhost:9182 |
| PostgreSQL | localhost:5532 (database and user `web-project`, password `password`) |
| Redis | localhost:6379 |
| Selenium (noVNC) | http://localhost:7901 |

The check of breached passwords asks `https://api.pwnedpasswords.com` (only five characters of the hash of a password leave the
server); the tests ask the container `web-project-wiremock` instead. After a pull that adds it: `docker compose up -d`.

Accounts of the development fixtures:

| User name | Password | |
|---|---|---|
| `TestUsername` | `secret` | administrator, the tests use it |
| `DemoUsername` | `secret` | a long history to look at |

E-mails are not sent in development, they are written to `temp/web/mails/`.


Address of the application
--------------------------

The links in the e-mails are built from `env.url` of the configuration, never from the address of the request (its `Host`
header is the sender's to choose). **The application does not start without it.**

- development: `config/env/dev.neon` (`http://localhost:9180`),
- production: `config/env/prod.neon`, e.g. `url: 'https://example.com'` (with the scheme; a path below the domain is allowed).
  The image is built with the `PRODUCTION_NEON` secret, so the address has to be in the secret.


Development
-----------

Run the commands in the web container. `make` writes as the owner of the project by itself; another command that writes files goes
through `as-dev` (`docker compose exec web-project-web as-dev <command>`), otherwise the files belong to root:

| Command | What it does |
|---|---|
| `make test` | all Codeception suites, one after another (Unit, Integration, Functional, Acceptance) |
| `make test-parallel` | the same, Integration and Functional in shards side by side |
| `make phpstan` | static analysis of `app/` and `tests/` |
| `make qa` / `make cs-fix` | coding standard |
| `make lint` | Latte, NEON, PHP syntax, `composer validate`, JavaScript |
| `make coverage` | line coverage, report in `tests/_output/coverage/` |
| `make migration` | a new empty migration |
| `make cached` | clears the web cache |
| `npm run build` | builds the front-end after a change in `assets/` |
| `php bin/console app:cleanup` | deletes expired records by hand; the job `cleanup` of `scheduler:run` does it every hour at :17 (the service `web-project-scheduler` calls `scheduler:run` every minute: `docker compose logs web-project-scheduler`; `php bin/console scheduler:list`) |

`make`, `make dirs-build` and `make php` delete or reinstall dependencies: read the `Makefile` before running them.

Architecture and conventions: [AGENTS.md](AGENTS.md).


A new project from this template
--------------------------------

Create it without installing (the computer does not need PHP 8.5, the dependencies are installed in Docker):

	composer create-project --no-install rendix2/web-project my-project
	cd my-project
	docker compose up -d --build
	docker compose exec web-project-web as-dev composer install
	docker compose exec web-project-web as-dev sh -c 'npm install && npm run build'
	docker compose exec web-project-web make db
	git init

`create-project` removes `composer.lock` and `package-lock.json` from `.gitignore`: **commit them**, the new project then does not
depend on the template and production gets the tested versions. A fix made later in the template has to be carried over by hand.

Then go through the list. This finds most of the places:

	git grep -nE "web-project|9180|9182|5532|6379|4544|5901|7901"

| Where | What to change |
|---|---|
| `docker-compose.yml` | service names, host ports (so that it runs next to the template), database name, user and password, `SERVERNAME`, `SERVERALIAS`; delete `NETTE_DEBUG_SECRET`, nothing reads it |
| `config/env/dev.neon`, `testDatabase.neon`, `prod.neon.dist` | database host, name, user, password, DSN |
| `config/ext/redis.neon` | Redis host |
| `config/env/testDatabase.neon` | host name of the wiremock service |
| `tests/Functional.suite.yml`, `tests/Acceptance.suite.yml` | URL of the web service |
| `tests/Functional/SessionLifetimeCest.php`, `PasswordChangeSignsOutOtherDevicesCest.php` | host names of Redis and of the web service |
| `.github/workflows/ci.yml`, `.github/docker-compose.codeception.yml` | service, image and cache names |
| `.docker/web/Dockerfile`, `prod.Dockerfile` | `ServerName` |
| `composer.json`, `package.json` | name, keywords, homepage |
| `app/UI/Web/Home/` | the home page and its texts; the Adminer link has the port in it |
| `app/UI/**/Mailing/`, `Translations/` | wording of the e-mails and pages |
| `app/Database/Fixtures/` | demo accounts and their passwords (`tests/Integration/FixturesCest` lists the fixtures, the tests sign in as `TestUsername`) |
| `AGENTS.md`, this file | notes of the template: rewrite |

After the changes start the containers as above and run `make test`.


Production
----------

`.docker/web/prod.Dockerfile` builds the image; its configuration is `config/env/prod.neon` (shape:
`config/env/prod.neon.dist`). Debug mode is off only inside that image. The image never migrates the database by itself.
`.github/workflows/docker-publish.yml` writes `prod.neon` from the secret `PRODUCTION_NEON` and publishes the image.

Expired records are deleted by the job `cleanup` of the scheduler (`scheduler:run`, every hour at :17; `app:cleanup` does the same by hand). Run a second container of the same image for it, with the user `www-data`:

	scheduler:
	    image: <the published image>
	    command: ["sh", "/var/www/html/bin/scheduler.sh"]
	    user: www-data
	    restart: unless-stopped

"Stay logged in": since the migration `Version20261225023453` every remembered sign in made before it is ended (its cookie has
no series), people sign in again. A token of a cookie that comes back after it was replaced ends the record and writes a warning
to the log. A record lives 90 days at most.

Sessions: since the migration `Version20261225040834` a session carries the session key of its user; every session started
before the deployment ends at its next request.

The first administrator of a new installation (the fixtures are only in development):

	php bin/console app:create-admin <username> <email> <name> <surname>

Roles: the migration `Version20261225053021` makes the name of a role unique (ignoring case) and fails while two roles share one.
Find them before the deployment and rename all but one:

	SELECT lower(name), count(*) FROM role GROUP BY lower(name) HAVING count(*) > 1;

**Not ready yet, finish before the first deployment:**

- **E-mails:** set `mail:` in `prod.neon` (`smtp: true`, host, port, username, password, encryption). No sender address
  (From) is set yet, an SMTP server may refuse such a mail.
- **Behind a reverse proxy:** configure the trusted proxy (`http: proxy:`), otherwise every visitor has the IP address of the proxy
  and shares its limits of attempts.
