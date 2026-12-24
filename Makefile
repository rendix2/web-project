all: dirs-build git php js db

# `docker compose exec` is root and passes by the entrypoint of the development image: every recipe line runs as www-data, the owner of the
# project (.docker/web/dev/as-dev). Outside that image (production, the host) there is no as-dev and nothing changes.
ifneq ($(wildcard /usr/local/bin/as-dev),)
SHELL := /usr/local/bin/as-dev
.SHELLFLAGS := /bin/sh -c
endif

# `docker compose exec` runs as root: with the default umask 022 the directories PHP creates in temp/, log/ and tests/_output are
# closed to Apache (www-data: 500 "Permission denied" on the container lock) and to the user of the host (cannot delete them).
# Every PHP / composer / npm command of this Makefile therefore runs with umask 000 (development only, never the production image).
PHP := umask 000 && php
COMPOSER := umask 000 && composer
NPM := umask 000 && npm

# One output directory per run AND per suite: tests/_output/<date>-<n of the run that day>/<Suite> (decided by the user 2026-12-22): a suite
# that ran never deletes what an earlier suite or run left (reports, screenshots of failures, the list `failed`), and nothing runs
# `codecept clean`. RUN is computed ONCE per `make` (`:=`) and passed on to the sub-makes, so `make test` writes into one run; the link
# tests/_output/latest points to the newest run (`codecept run -g failed` of the last run: `-o "paths: output: tests/_output/latest/<Suite>"`).
# Old runs are not deleted by any target: `make clean-output KEEP=10` does it, by hand, on purpose.
# ifeq: `:=` in a sub-make would override the RUN of the parent from the environment and give the sub-make ANOTHER number (alfred, 2026-12-22)
ifeq ($(origin RUN),undefined)
RUN := $(shell d=$$(date +%F); n=$$(ls -d tests/_output/$$d-* 2>/dev/null | sed "s#.*/$$d-##" | sort -n | tail -n 1); echo $$d-$$(( $${n:-0} + 1 )))
endif
export RUN
suite-output = -o "paths: output: tests/_output/$(RUN)/$(1)"

# --- production safety --------------------------------------------------
# /.docker-production-build only exists inside the image built by
# .docker/web/prod.Dockerfile (`RUN touch /.docker-production-build`, baked in at build time -
# unlike an ENV var, a `docker run -e` / compose `environment:` cannot undo it). Any target that
# can delete/recreate the schema, load fixtures or wipe vendor/node_modules/temp depends on this
# guard, so it refuses to run inside a production container no matter how it is invoked. The ONE exception
# is `make migrate` (decided by the user 2026-12-23): it only runs the migrations and runs on production too.
guard-not-production:
	@if [ -f /.docker-production-build ]; then \
		echo "Refusing to run: this is the production image (/.docker-production-build exists)."; \
		echo "Fixtures, schema drop/recreate and deleting dependencies must never run this way in production."; \
		exit 1; \
	fi

git:
	git config --global --add safe.directory /var/www/html
	# CI only (COMPOSER_CACHE_DIR is set by .github/docker-compose.codeception.yml): the cache directory is restored by actions/cache as the user of the
	# runner while composer runs as root, so git refuses the clones in it ("dubious ownership"); the GIT_CONFIG_* environment did not reach composer's git
	@if [ -n "$$COMPOSER_CACHE_DIR" ]; then git config --global --add safe.directory '*'; fi

# composer.lock / package-lock.json are never committed (.gitignore): a fresh checkout has none, so they are no prerequisite
php: composer.json
	#php bin/console nette:cache:purge
	$(COMPOSER) validate
	$(COMPOSER) install

js: package.json
	$(NPM) install
	$(NPM) run build

db: guard-not-production
	$(PHP) bin/console database:create
	$(PHP) bin/console orm:schema-tool:drop --force --full-database
	$(PHP) bin/console nette:cache:purge
	$(PHP) bin/console migrations:migrate --no-interaction
	$(PHP) bin/console doctrine:fixtures:load --no-interaction

dirs-build: create-dirs chmod-dirs

# only creates what is missing, deletes nothing (tests/Unit/MakefileDeletesDependenciesOnlyOnReinstallCest)
create-dirs: guard-not-production
	mkdir -p log backup temp

	mkdir -p temp/web
	mkdir -p temp/web/cache
	mkdir -p temp/web/mails

	mkdir -p temp/console
	mkdir -p temp/console/cache

	# the application and the console with the test database (App\Bootstrap::isTestDatabase())
	mkdir -p temp/web-test/cache temp/web-test/mails temp/console-test/cache

	mkdir -p log/web
	mkdir -p log/console

	# Codeception: the temp directory of every suite (tests/*.suite.yml) and its log
	mkdir -p temp/codeception/integration temp/codeception/mutation temp/codeception/regression temp/codeception/security temp/codeception/concurrency temp/codeception/mail temp/codeception/negative temp/codeception/performance temp/codeception/smoke temp/codeception/functional temp/codeception/acceptance temp/codeception/e2e
	mkdir -p log/codeception

# only the own files: chmod of a file of somebody else (left by root from before as-dev) is refused, and it is open already (umask 000)
chmod-dirs:
	find temp log -user "$$(id -u)" -exec chmod 777 {} +

# the ONLY target that deletes vendor, node_modules and temp: a clean install, run it on purpose (no other target depends on it)
reinstall: clean dirs-build git php js db

clean: guard-not-production
	rm -rf temp vendor node_modules

cached:
	rm -rf temp/web/cache
	mkdir -p temp/web/cache
	chmod 777 temp/web/cache -R

	rm -rf temp/console/cache
	mkdir -p temp/console/cache
	chmod 777 temp/console/cache -R

migration:
	$(PHP) bin/console migrations:generate

# then the keys `doctrine:*` of Redis (the cached mapping and DQL, config/ext/nettrine.neon) go: they survive a deploy
migrate:
	$(PHP) bin/console migrations:migrate --no-interaction
	$(PHP) bin/console orm:clear-cache:metadata
	$(PHP) bin/console orm:clear-cache:query

update:
	git config --global --add safe.directory /var/www/html
	$(COMPOSER) update
	$(NPM) update
	$(NPM) run build

# dependencies: used but not in composer.json, dev packages used by production code, packages nobody uses (composer-dependency-analyser.php)
deps:
	$(PHP) vendor/bin/composer-dependency-analyser

lint:
	$(PHP) latte-lint
	$(PHP) vendor/bin/neon-lint config
	find app -name "*.php" -print0 | xargs -0 -n1 -P4 php -l > /dev/null
	$(COMPOSER) validate
	$(PHP) vendor/bin/composer-dependency-analyser
	$(NPM) run lint

# PHPStan analyses app/ and tests/: the actors of the tests ($I->...) are generated by codecept build first
# PHPStan has its own temp/phpstan (app/PHPStan/object-manager.php)
phpstan: git
	$(PHP) vendor/bin/codecept build
	$(PHP) vendor/bin/phpstan analyse -vvv

# the layers of app/ (deptrac.yaml): the model (Entity, Facade, Service...) never depends on the UI
deptrac:
	$(PHP) vendor/bin/deptrac analyse --no-progress

# coding standard: ruleset.xml (contributte/qa adjusted; the same file in alfred, web-project and family-tree)
qa:
	$(COMPOSER) qa

# phpcbf fixes what it can, the rest of `make qa` is fixed by hand
cs-fix:
	$(COMPOSER) cs-fix

# refactoring (rector.php: the PHP version of composer.json, dead code, type declarations): dry run / change
rector:
	$(PHP) vendor/bin/rector process --dry-run

rector-fix:
	$(PHP) vendor/bin/rector process

# --- tests (Codeception; Functional/Acceptance need the running web container, Acceptance also selenium-chrome) ---
# the database of the tests (config/env/testDatabase.neon, its name ends with _test): dropped, created, migrated and filled with
# the fixtures. The tests never touch the dev database.
test-database: guard-not-production
	rm -rf temp/console-test/cache temp/web-test/cache
	umask 000 && APP_TEST_DB=1 php bin/create-test-database.php

test-build:
	umask 000 && mkdir -p tests/_output/$(RUN) && ln -sfn $(RUN) tests/_output/latest
	$(PHP) vendor/bin/codecept build

# Unit = no container, no database (tests/Unit.suite.yml); Integration = the DI container + the database, no web server
unit: test-build
	$(PHP) vendor/bin/codecept run --steps -v Unit $(call suite-output,Unit)

integration: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Integration $(call suite-output,Integration)

# Mutation = tests that exist because Infection found behaviour nothing watched (tests/Mutation.suite.yml, AGENTS.md "Mutation testing")
mutation: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Mutation $(call suite-output,Mutation)

# Regression = bugs that happened, Security = the attacks (one folder per kind), Performance = the number of SQL
# statements of a request (tests/*.suite.yml, AGENTS.md)
# Smoke = is the application alive at all (seconds): runs first
smoke: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Smoke $(call suite-output,Smoke)

regression: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Regression $(call suite-output,Regression)

# Security = one suite, one folder per kind of attack (tests/Security/*): `make security`, one folder: `codecept run Security Xss`
# Negative = what the application must refuse (every form, link and page with garbage)
negative: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Negative $(call suite-output,Negative)

security: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Security $(call suite-output,Security)

performance: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Performance $(call suite-output,Performance)

# Mail = every mail in every language (tests/Mail)
mail: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Mail $(call suite-output,Mail)

# Concurrency = two requests at the same moment as two processes (tests/Concurrency): changes shared rows, runs alone
concurrency: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Concurrency $(call suite-output,Concurrency)

functional: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Functional $(call suite-output,Functional)

acceptance: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Acceptance $(call suite-output,Acceptance)

# a whole way of a user in the browser (registration, password, e-mail, administration)
e2e: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v E2E $(call suite-output,E2E)

# the suites cheapest first; stops at the first failing one
test: test-build test-database
	$(PHP) vendor/bin/codecept run --steps -v Unit $(call suite-output,Unit)
	$(PHP) vendor/bin/codecept run --steps -v Smoke $(call suite-output,Smoke)
	$(PHP) vendor/bin/codecept run --steps -v Integration $(call suite-output,Integration)
	$(PHP) vendor/bin/codecept run --steps -v Mutation $(call suite-output,Mutation)
	$(PHP) vendor/bin/codecept run --steps -v Regression $(call suite-output,Regression)
	$(PHP) vendor/bin/codecept run --steps -v Security $(call suite-output,Security)
	$(PHP) vendor/bin/codecept run --steps -v Concurrency $(call suite-output,Concurrency)
	$(PHP) vendor/bin/codecept run --steps -v Mail $(call suite-output,Mail)
	$(PHP) vendor/bin/codecept run --steps -v Negative $(call suite-output,Negative)
	$(PHP) vendor/bin/codecept run --steps -v Performance $(call suite-output,Performance)
	$(PHP) vendor/bin/codecept run --steps -v Functional $(call suite-output,Functional)
	$(PHP) vendor/bin/codecept run --steps -v Acceptance $(call suite-output,Acceptance)
	$(PHP) vendor/bin/codecept run --steps -v E2E $(call suite-output,E2E)

# Integration and Functional split into SHARDS processes side by side (Codeception --shard), each with its own temp dir of
# NetteDIModule (it deletes it between tests). The tests of the group `serial` share data with the others (a limit per IP, every
# row of a grid, the schema) and run alone afterwards. Fails when any shard or the serial run fails.
SHARDS ?= 4

test-parallel: test-build test-database
	$(PHP) vendor/bin/codecept run Unit $(call suite-output,Unit)
	$(MAKE) shards SUITE=Integration
	$(MAKE) shards SUITE=Mutation
	$(MAKE) shards SUITE=Regression
	$(MAKE) shards SUITE=Security
	# Concurrency changes shared rows (the fixture administrator is deactivated for a test): one process, never in shards
	$(PHP) vendor/bin/codecept run Concurrency $(call suite-output,Concurrency)
	$(MAKE) shards SUITE=Mail
	$(MAKE) shards SUITE=Negative
	$(PHP) vendor/bin/codecept run Performance $(call suite-output,Performance)
	$(MAKE) shards SUITE=Functional
	$(PHP) vendor/bin/codecept run Acceptance $(call suite-output,Acceptance)

shards:
	@umask 000; pids=""; for i in $$(seq 1 $(SHARDS)); do \
		php vendor/bin/codecept run $(SUITE) --shard $$i/$(SHARDS) --skip-group serial \
			$(call suite-output,$(SUITE)-shard-$$i) \
			-o "modules: config: Contributte\Codeception\Module\NetteDIModule: tempDir: ../../temp/codeception/$(SUITE)-shard-$$i" \
			> temp/shard-$(SUITE)-$$i.log 2>&1 & pids="$$pids $$!"; \
	done; \
	failed=0; i=0; for pid in $$pids; do i=$$((i+1)); \
		if wait $$pid; then tail -n 2 temp/shard-$(SUITE)-$$i.log; else cat temp/shard-$(SUITE)-$$i.log; failed=1; fi; \
	done; exit $$failed
	$(PHP) vendor/bin/codecept run $(SUITE) --group serial $(call suite-output,$(SUITE)-serial)

# deletes the old runs but the newest KEEP (default 10); the only target that deletes anything of tests/_output
clean-output: guard-not-production
	@ls -1d tests/_output/20*-* 2>/dev/null | sort -V | head -n -$(or $(KEEP),10) | xargs -r rm -rf

# line coverage of app/ (codeception.yml `coverage:`) over all suites: pcov is in the dev image only and off by default
# (pcov.enabled=0, normal runs stay fast), this run switches it on; HTML report in tests/_output/<run>/Coverage/coverage/
coverage: test-build test-database
	$(PHP) -d pcov.enabled=1 vendor/bin/codecept run --coverage --coverage-html --coverage-text $(call suite-output,Coverage)

# the report CI uploads: only the suites that are measured, after `make test` ran all of them
coverage-ci: test-database
	$(PHP) -d pcov.enabled=1 vendor/bin/codecept run Unit,Integration,Mutation,Regression,Security,Negative --coverage --coverage-html --coverage-text $(call suite-output,Coverage)

# mutation testing of the security core (infection.json5): slow (every mutant runs the tests), run it by hand or at night.
# FILTER limits it to files by a path regex, e.g. `make infection FILTER=LinkTokenService`
# One part (the same on a stronger machine): `make infection PART=app/Service THREADS=4`; PART is a path below app/ (a folder or a file), THREADS the
# parallel mutants (the tests share one database: more than 1 only on a machine where that is safe); the log of a part is copied to
# temp/infection/parts/infection-<part>.log (the plain log is overwritten by every run)
# Two workarounds, both explained in AGENTS.md "Mutation testing (Infection)":
# - the JIT is off for the whole run (tests/infection-ini/jit-off.ini): pcov + JIT write a warning to stderr and Infection stops the tests on it
# - the coverage is made here, not by Infection, and every test in its junit.xml gets the time of its whole class (bin/infection-junit.php): Infection allows a mutant
#   5 s + 5 x (the time of the FIRST test of each class that covers the line), but the adapter runs WHOLE test files, so a mutant
#   that no test notices ran out of time and was reported as "timed out" instead of "escaped"
INFECTION_COVERAGE := temp/infection/coverage
INFECTION_PHP := PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d:$(CURDIR)/tests/infection-ini php
infection: test-build test-database
	rm -rf $(INFECTION_COVERAGE)
	umask 000 && $(INFECTION_PHP) -d pcov.enabled=1 vendor/bin/codecept run Unit,Integration,Mutation,Regression,Security,Negative --skip-group=jit-settings --skip-group=serial --no-colors --coverage-phpunit coverage-xml --xml junit.xml -o "paths: output: $(CURDIR)/$(INFECTION_COVERAGE)" -o "coverage: enabled: true" -o "coverage: include: [app/*]" --disable-coverage-php > /dev/null
	php bin/infection-junit.php $(INFECTION_COVERAGE)/junit.xml
	umask 000 && $(INFECTION_PHP) vendor/bin/infection --coverage=$(INFECTION_COVERAGE) --skip-initial-tests --show-mutations --only-covering-test-cases --threads=$(or $(THREADS),1) $(if $(PART),--filter=$(PART),) $(FILTER)
	@if [ -n "$(PART)" ]; then mkdir -p temp/infection/parts && cp temp/infection/infection.log "temp/infection/parts/infection-$$(echo $(PART) | tr / -).log"; fi

# Only the lines changed since BASE (a commit / branch, default origin/main): used by the job `mutant` of .github/workflows/ci.yml on every push, after the tests passed (the whole source weekly: mutant.yml).
# Fails when a mutant of a changed line escapes (--min-msi=100); a change outside the source of infection.json5 has nothing to mutate.
BASE ?= origin/main
infection-diff: test-build test-database
	rm -rf $(INFECTION_COVERAGE)
	umask 000 && $(INFECTION_PHP) -d pcov.enabled=1 vendor/bin/codecept run Unit,Integration,Mutation,Regression,Security,Negative --skip-group=jit-settings --skip-group=serial --no-colors --coverage-phpunit coverage-xml --xml junit.xml -o "paths: output: $(CURDIR)/$(INFECTION_COVERAGE)" -o "coverage: enabled: true" -o "coverage: include: [app/*]" --disable-coverage-php > /dev/null
	php bin/infection-junit.php $(INFECTION_COVERAGE)/junit.xml
	git config --global --add safe.directory $(CURDIR)
	umask 000 && $(INFECTION_PHP) vendor/bin/infection --coverage=$(INFECTION_COVERAGE) --skip-initial-tests --show-mutations --only-covering-test-cases --git-diff-lines --git-diff-base=$(BASE) --min-msi=100 --min-covered-msi=100
