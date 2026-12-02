Web Project
===========

Nette 3.2 application with user management: registration, activation, login ("stay logged in"), password reset, change of
e-mail and password, administration of users and roles. A fork of `nette/web-project`.

PHP 8.5+, PostgreSQL 17, Redis, Doctrine ORM, Latte, Bootstrap 5, Vite. Everything runs in Docker.


Start
-----

	docker compose up -d --build

The first time (the lock files are not in the repository):

	docker compose exec web-project-web composer install
	docker compose exec web-project-web sh -c 'npm install && npm run build'
	docker compose exec web-project-web make db

`make db` drops the whole schema, runs the migrations and loads the fixtures.

| Service | Address |
|---|---|
| Web | http://localhost:9180 |
| Adminer | http://localhost:9182 |
| PostgreSQL | localhost:5532 |

The administrator of the development fixtures is in `app/Database/Fixtures/UserFixture.php`.


Development
-----------

Run the commands in the web container (`docker compose exec web-project-web <command>`):

| Command | What it does |
|---|---|
| `make test` | all Codeception suites, one after another (Unit, Integration, Functional, Acceptance) |
| `make phpstan` | static analysis of `app/` and `tests/` |
| `make qa` / `make cs-fix` | coding standard |
| `make lint` | Latte, NEON, PHP syntax, `composer validate` |
| `make coverage` | line coverage, report in `tests/_output/coverage/` |
| `make cached` | clears the caches |

Architecture and conventions: [AGENTS.md](AGENTS.md).


Production
----------

`.docker/web/prod.Dockerfile` builds the image; its configuration is `config/env/prod.neon` (shape:
`config/env/prod.neon.dist`). Debug mode is off only inside that image. The image never migrates the database by itself.
