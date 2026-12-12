# Makefile

# Define SED_INPLACE based on the operating system
ifeq ($(shell uname), Darwin)
  SED_INPLACE = sed -i ''
else
  SED_INPLACE = sed -i
endif

# ─── Port arbitration (local dev) ────────────────────────────────────────────
# wp-decker and the documentate plugin both default to ports 8888/8889, so only
# one wp-env stack can own them at a time. Before starting ours, stop whatever
# publishes the ports we need. `docker stop` (not `rm`) keeps the other stack's
# data — its own `make up` brings it back. Skipped under CI ($$CI set) and a
# no-op when Docker is down, so it only ever acts on a developer's machine —
# never stopping an environment CI just started.
# Usage: $(call free_ports,8888 8889)
define free_ports
	@if [ -z "$$CI" ] && docker version >/dev/null 2>&1; then \
		ids="$$(docker ps -q $(patsubst %,--filter publish=%,$(1)))"; \
		if [ -n "$$ids" ]; then \
			echo "Freeing port(s) '$(1)': stopping conflicting containers..."; \
			docker stop $$ids >/dev/null; \
		fi; \
	fi
endef

# Check if Docker is running
check-docker:
	@docker version  > /dev/null || (echo "" && echo "Error: Docker is not running. Please ensure Docker is installed and running." && echo "" && exit 1)

install-requirements:
	npm -g i @wordpress/env

# Ensure the environment is running. Used as a prerequisite by the test/check
# targets: the probe keeps repeated `make test` runs fast, and `wp-env start`
# is idempotent so re-running it is safe. Probes the development site (8888).
start-if-not-running: check-docker
	@if [ "$$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8888)" = "000" ]; then \
		echo "wp-env is not running. Starting..."; \
		npx wp-env start; \
		npx wp-env run cli wp plugin activate decker; \
		echo "Visit http://localhost:8888/wp-admin/ to access the Decker dashboard."; \
	else \
		echo "wp-env is already running."; \
	fi

# Bring up the environment. Always calls `wp-env start` (idempotent), so it
# (re)syncs the containers instead of skipping when something only appears up.
# WP_ENV_FLAGS passes options through to `wp-env start`; CI uses it to bring
# the environment up with Xdebug in coverage mode:
#   make up WP_ENV_FLAGS=--xdebug=coverage
WP_ENV_FLAGS ?=
up: check-docker
	$(call free_ports,8888 8889)
	npx wp-env start $(WP_ENV_FLAGS)
	-npx wp-env run cli wp plugin activate decker
	@echo "Visit http://localhost:8888/wp-admin/ to access the Decker dashboard."

# Alias for `up` (some folks type `make start`).
start: up

# Update WordPress core/themes and (re)start the environment.
update-env: check-docker
	npx wp-env start --update
	-npx wp-env run cli wp plugin activate decker

flush-permalinks:
	#npx wp-env run cli wp rewrite flush --hard
	npx wp-env run cli wp rewrite structure '/%postname%/'

# Function to create a user only if it does not exist
create-user:
	@if [ -z "$(USER)" ] || [ -z "$(EMAIL)" ] || [ -z "$(ROLE)" ]; then \
		echo "Error: Please, specify USER, EMAIL, ROLE and PASSWORD. Usage: make create-user USER=test1 EMAIL=test1@example.org ROLE=editor PASSWORD=password"; \
		exit 1; \
	fi
	npx wp-env run cli sh -c 'wp user list --field=user_login | grep -q "^$(USER)$$" || wp user create $(USER) $(EMAIL) --role=$(ROLE) --user_pass=$(PASSWORD)'

# Stop the environment (containers are stopped; data is preserved — use
# `destroy` to remove containers and volumes entirely).
down: check-docker
	npx wp-env stop

# Alias for `down` (some folks type `make stop`).
stop: down

# Clean the environments, the same that running "npx wp-env clean all"
clean:
	npx wp-env clean development
	npx wp-env clean tests

destroy:
	npx wp-env destroy

# Reset the WordPress databases to a fresh install, then reactivate the plugin.
reset: check-docker
	npx wp-env reset
	-npx wp-env run cli wp plugin activate decker

# Pass the wp plugin-check
check-plugin: check-docker start-if-not-running
	@npx wp-env run cli wp plugin install plugin-check --activate --color || true
	# `wp plugin check` exits 0 even when it reports errors, so the exit code
	# decides nothing and a bare invocation could never fail the build. The
	# output is what has to be read.
	#
	# `offloading_files` is Guideline 8 (remote JS/CSS). Decker loads Bootstrap,
	# Remix Icon, DataTables and similar from CDNs on purpose and is not
	# submitted to WordPress.org, so OffloadedContent is excluded rather than
	# vendoring every library.
	@echo "Running WordPress Plugin Check..."
	@TMPFILE=$$(mktemp); \
	npx wp-env run cli wp plugin check decker \
		--exclude-directories=tests,.claude,.agents,.superpowers \
		--exclude-checks=file_type,image_functions,offloading_files \
		--ignore-warnings \
		--color 2>&1 | tee $$TMPFILE; \
	ERRORS=$$(sed 's/\x1B\[[0-9;]*[mK]//g' $$TMPFILE | grep -cE '\bERROR\b' || true); \
	rm -f $$TMPFILE; \
	echo ""; \
	if [ "$$ERRORS" -gt 0 ]; then \
		echo "Plugin Check: ✗ $$ERRORS error(s) found."; \
		exit 1; \
	fi; \
	echo "Plugin Check: ✓ No errors found."

# Combined check for lint, tests, untranslated, and more
check: fix lint check-plugin test check-untranslated mo

check-all: check

tests: test

# Run unit tests with PHPUnit. Use FILE or FILTER (or both).
test: start-if-not-running
	@CMD="./vendor/bin/phpunit"; \
	if [ -n "$(FILE)" ]; then CMD="$$CMD $(FILE)"; fi; \
	if [ -n "$(FILTER)" ]; then CMD="$$CMD --filter $(FILTER)"; fi; \
	npx wp-env run tests-cli --env-cwd=wp-content/plugins/decker $$CMD --testdox --colors=always

# Run the PHPUnit suite with coverage, writing the reports CI uploads to
# Codecov (clover.xml) plus a text summary and a browsable HTML report.
# IMPORTANT: the containers need Xdebug in coverage mode, which is not the
# default. If the report comes out at 0%, restart the environment with:
#   npx wp-env start --xdebug=coverage
test-coverage: start-if-not-running
	@mkdir -p artifacts/coverage
	@CMD="env XDEBUG_MODE=coverage ./vendor/bin/phpunit --testdox --colors=always --coverage-text=artifacts/coverage/coverage.txt --coverage-html artifacts/coverage/html --coverage-clover artifacts/coverage/clover.xml"; \
	if [ -n "$(FILE)" ]; then CMD="$$CMD $(FILE)"; fi; \
	if [ -n "$(FILTER)" ]; then CMD="$$CMD --filter $(FILTER)"; fi; \
	npx wp-env run tests-cli --env-cwd=wp-content/plugins/decker $$CMD; \
	EXIT_CODE=$$?; \
	echo ""; \
	grep -E "^\s*(Classes|Methods|Lines):" artifacts/coverage/coverage.txt 2>/dev/null || echo "Coverage data not available"; \
	echo "Full report: artifacts/coverage/html/index.html"; \
	exit $$EXIT_CODE

# Run unit tests in verbose mode. Honor TEST filter if provided.
test-verbose: start-if-not-running
	@CMD="./vendor/bin/phpunit"; \
	if [ -n "$(TEST)" ]; then CMD="$$CMD --filter $(TEST)"; fi; \
	CMD="$$CMD --debug --verbose"; \
	npx wp-env run tests-cli --env-cwd=wp-content/plugins/decker $$CMD --colors=always

# Ensure tests environment has admin user and plugin active
setup-tests-env:
	@echo "Setting up tests environment..."
	@npx wp-env run tests-cli wp core install \
		--url=http://localhost:8889 \
		--title="Decker Tests" \
		--admin_user=admin \
		--admin_password=password \
		--admin_email=admin@example.com \
		--skip-email 2>/dev/null || true
	@npx wp-env run tests-cli wp plugin activate decker 2>/dev/null || true
	@npx wp-env run tests-cli wp rewrite structure '/%postname%/' --hard 2>/dev/null || true

# Run E2E tests with Playwright against wp-env tests environment (port 8889).
#
# Depends on `up`, not `start-if-not-running`: these drive the site over HTTP,
# and that probe accepts another project's wp-env stack answering on 8888 as
# proof we are up, which leaves Playwright talking to the wrong WordPress.
test-e2e: check-docker up setup-tests-env
	WP_BASE_URL=http://localhost:8889 npm run test:e2e

test-e2e-visual: check-docker up setup-tests-env
	WP_BASE_URL=http://localhost:8889 npm run test:e2e -- --ui

# Run the CAS end-to-end test: the real client, over real HTTP, through a real
# Apereo CAS server, into a real WordPress with Decker.
#
# The CAS server is the public Apereo/pac4j demo at casserverpac4j.dev, whose
# FakeAuthenticationHandler accepts any credentials. Nothing secret is sent: the
# username is a disposable test account and the password is the literal string
# "password". No institutional credential and no production system is involved.
#
# The fixture terms are created with --user=admin: Decker's taxonomies require a
# capability and wp-cli runs as nobody by default.
#
# WP Cassify is installed and activated ONLY in the tests environment (port
# 8889), and is deactivated again whatever the outcome. That matters: an active
# Cassify redirects wp-login.php to CAS, so leaving it on would send your own
# login to an external demo server. It is deliberately NOT added to
# .wp-env.json, which would activate it in the development environment too.
CAS_BASE_URL ?= https://www.casserverpac4j.dev/
CAS_TEST_USER ?= deckertest
# Depends on `up`, not `start-if-not-running`: that probe only checks whether
# something answers on port 8888, and another project's stack answering is
# enough for it to decide we are already up. This is the only target that
# drives the site over HTTP, so a foreign stack owning the port means wp-cli
# configures one WordPress while the requests reach another -- which looks
# exactly like CAS being misconfigured. `up` frees the ports first.
test-cas: check-docker up setup-tests-env
	@set -e; \
	trap 'echo "Deactivating wp-cassify..."; npx wp-env run tests-cli wp plugin deactivate wp-cassify >/dev/null 2>&1 || true' EXIT INT TERM; \
	npx wp-env run tests-cli wp plugin install wp-cassify --activate; \
	if [ "$$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8889/wp-content/plugins/wp-cassify/readme.txt)" != "200" ]; then \
		echo ""; \
		echo "ERROR: the site on :8889 does not serve the plugin that was just installed."; \
		echo "Another wp-env stack is probably holding the port, so wp-cli and HTTP"; \
		echo "are talking to different WordPress installations. Run 'make up' and retry."; \
		echo ""; \
		exit 1; \
	fi; \
	npx wp-env run tests-cli wp option update wp_cassify_base_url '$(CAS_BASE_URL)'; \
	npx wp-env run tests-cli wp option update wp_cassify_login_servlet 'login'; \
	npx wp-env run tests-cli wp option update wp_cassify_logout_servlet 'logout'; \
	npx wp-env run tests-cli wp option update wp_cassify_service_validate_servlet 'p3/serviceValidate'; \
	npx wp-env run tests-cli wp option update wp_cassify_protocol_version '3'; \
	npx wp-env run tests-cli wp option update wp_cassify_create_user_if_not_exist ''; \
	npx wp-env run tests-cli wp option update wp_cassify_ssl_check_certificate 'enabled'; \
	npx wp-env run tests-cli wp option update wp_cassify_disable_authentication ''; \
	npx wp-env run tests-cli sh -c "wp user get $(CAS_TEST_USER) >/dev/null 2>&1 || wp user create $(CAS_TEST_USER) $(CAS_TEST_USER)@example.com --role=editor --user_pass=unused-cas-handles-login"; \
	npx wp-env run tests-cli sh -c "wp term list decker_board --field=name --user=admin | grep -qx 'CAS Live Board' || wp term create decker_board 'CAS Live Board' --user=admin"; \
	npx wp-env run tests-cli sh -c "for l in 'CAS Live Alpha' 'CAS Live Beta'; do wp term list decker_label --field=name --user=admin | grep -qx \"\$$l\" || wp term create decker_label \"\$$l\" --user=admin; done"; \
	DECKER_CAS_LIVE=1 \
	DECKER_CAS_SITE=http://localhost:8889 \
	DECKER_CAS_URL='$(CAS_BASE_URL)login' \
	DECKER_CAS_USER='$(CAS_TEST_USER)' \
	npx vitest run tests/js/decker-client-cas-live.test.js --coverage=false

# Validate the installable Agent Skill: its metadata, that everything it
# references exists, that its client actually runs, and that git is really
# tracking all of it.
#
# The git check is not paranoia. An unanchored `decker/` rule in .gitignore hid
# skills/decker/ twice during development: `git add -A` skipped the files
# without a word, the working tree looked clean, and `gh skill install` was the
# only thing that noticed the skill had shipped without its SKILL.md.
SKILL_DIR = skills/decker
check-skill:
	@set -e; \
	echo "Checking $(SKILL_DIR)..."; \
	test -f "$(SKILL_DIR)/SKILL.md" || { echo "ERROR: SKILL.md is missing."; exit 1; }; \
	grep -q '^name: decker$$' "$(SKILL_DIR)/SKILL.md" || { echo "ERROR: SKILL.md needs 'name: decker' in its frontmatter."; exit 1; }; \
	grep -q '^description: ' "$(SKILL_DIR)/SKILL.md" || { echo "ERROR: SKILL.md needs a description."; exit 1; }; \
	for f in $$(grep -oE 'references/[a-z-]+\.md' "$(SKILL_DIR)/SKILL.md" | sort -u); do \
		test -f "$(SKILL_DIR)/$$f" || { echo "ERROR: SKILL.md references $$f, which does not exist."; exit 1; }; \
	done; \
	node --input-type=module -e 'import("./$(SKILL_DIR)/scripts/decker-client.mjs")' >/dev/null; \
	node "$(SKILL_DIR)/scripts/decker-client.mjs" --nonexistent-command >/dev/null 2>&1 && \
		{ echo "ERROR: the client exits 0 on an unknown command."; exit 1; }; \
	untracked="$$(git ls-files --others --exclude-standard --ignored "$(SKILL_DIR)")"; \
	if [ -n "$$untracked" ]; then \
		echo "ERROR: these skill files are ignored by git and would not ship:"; \
		echo "$$untracked"; \
		exit 1; \
	fi; \
	for f in $$(find "$(SKILL_DIR)" -type f); do \
		git ls-files --error-unmatch "$$f" >/dev/null 2>&1 || { echo "ERROR: $$f is not tracked by git."; exit 1; }; \
	done; \
	grep -qE '^/skills$$' .distignore || { echo "ERROR: .distignore must keep /skills out of the plugin ZIP."; exit 1; }; \
	grep -qE '^/skills' .gitattributes && { echo "ERROR: /skills must NOT be export-ignored; gh skill install reads the repository."; exit 1; }; \
	if git ls-files | grep -qE '(^|/)session\.json$$|(^|/)\.env$$'; then \
		echo "ERROR: a session or environment file is tracked."; exit 1; \
	fi; \
	echo "Skill OK: metadata, references, client and packaging rules all check out."

test-js:
	npm run test:js

# Start the existing wp-env with Xdebug before running the PHP pilot:
# make up WP_ENV_FLAGS=--xdebug=coverage
MUTATION_REPORT_DIR := artifacts/mutation
INFECTION_VERSION := 0.35.15
INFECTION_SHA256 := 3332e52a23bacbd8dccb1311d148d7ff588e41dd59ca1a53d0a251e22812ee18
MUTATION_PHP_FILE ?= class-decker-task-lock-state.php
MUTATION_PHP_TEST ?= DeckerTaskLocksTest

.PHONY: test-mutation test-mutation-php test-mutation-js
test-mutation: test-mutation-php test-mutation-js

test-mutation-php: check-docker
	@mkdir -p "$(MUTATION_REPORT_DIR)"
	@set -e; \
	phar="$(MUTATION_REPORT_DIR)/infection-$(INFECTION_VERSION).phar"; \
	if [ ! -f "$$phar" ]; then \
		tmp=$$(mktemp "$(MUTATION_REPORT_DIR)/infection.XXXXXX"); \
		trap 'rm -f "$$tmp"' EXIT; \
		curl -fLSs "https://github.com/infection/infection/releases/download/$(INFECTION_VERSION)/infection.phar" -o "$$tmp"; \
		printf '%s  %s\n' "$(INFECTION_SHA256)" "$$tmp" | shasum -a 256 -c -; \
		mv "$$tmp" "$$phar"; \
	fi; \
	printf '%s  %s\n' "$(INFECTION_SHA256)" "$$phar" | shasum -a 256 -c -; \
	./node_modules/.bin/wp-env run tests-cli --env-cwd=wp-content/plugins/decker \
		env XDEBUG_MODE=coverage php "$$phar" --configuration=tests/mutation/infection.json \
		"--test-framework-extra-args=--filter=$(MUTATION_PHP_TEST)" "--filter=$(MUTATION_PHP_FILE)" \
		--threads=1 --logger-json=../../$(MUTATION_REPORT_DIR)/php.json \
		--logger-summary-json=../../$(MUTATION_REPORT_DIR)/php-summary.json

test-mutation-js:
	./node_modules/.bin/stryker run tests/mutation/stryker.json $(MUTATION_JS_ARGS)

logs:
	npx wp-env logs

logs-test:
	npx wp-env logs --environment=tests


# Install PHP_CodeSniffer and WordPress Coding Standards in the container
install-phpcs: check-docker start-if-not-running
	@echo "Checking if PHP_CodeSniffer is installed..."
	@if ! npx wp-env run cli bash -c '[ -x "$$HOME/.composer/vendor/bin/phpcs" ]' > /dev/null 2>&1; then \
		echo "Installing PHP_CodeSniffer and WordPress Coding Standards..."; \
		npx wp-env run cli composer global config --no-plugins allow-plugins.dealerdirect/phpcodesniffer-composer-installer true; \
		npx wp-env run cli composer global require squizlabs/php_codesniffer wp-coding-standards/wpcs --no-interaction; \
	else \
		echo "PHP_CodeSniffer is already installed."; \
	fi


# Check code style with PHP Code Sniffer. Runs on the host against the
# require-dev copy, so linting needs neither Docker nor a global install, and
# the ruleset is the single place that decides what gets scanned.
lint:
	composer phpcs

# Automatically fix code style with PHP Code Beautifier
fix:
	composer phpcbf

# Run PHP Mess Detector ignoring vendor, node_modules and tests. PHPMD 3 wants
# one --exclude per pattern, anchored between slashes: it matches the absolute
# path, and a comma-separated list no longer works.
phpmd:
	phpmd analyze . --format text --ruleset cleancode --ruleset codesize --ruleset controversial --ruleset design --ruleset naming --ruleset unusedcode --exclude "*/vendor/*" --exclude "*/node_modules/*" --exclude "*/tests/*"

# Finds the CLI container used by wp-env
cli-container:
	@docker ps --format "{{.Names}}" \
	| grep "\-cli\-" \
	| grep -v "tests-cli" \
	|| ( \
		echo "No main CLI container found. Please run 'make up' first." ; \
		exit 1 \
	)

# Fix wihout tty for use on git hooks
fix-no-tty: cli-container start-if-not-running
	@CONTAINER_CLI=$$( \
		docker ps --format "{{.Names}}" \
		| grep "\-cli\-" \
		| grep -v "tests-cli" \
	) && \
	echo "Running PHPCBF (no TTY) inside $$CONTAINER_CLI..." && \
	docker exec -i $$CONTAINER_CLI \
		phpcbf --standard=wp-content/plugins/decker/.phpcs.xml.dist wp-content/plugins/decker

# Lint wihout tty for use on git hooks
lint-no-tty: cli-container start-if-not-running
	@CONTAINER_CLI=$$( \
		docker ps --format "{{.Names}}" \
		| grep "\-cli\-" \
		| grep -v "tests-cli" \
	) && \
	echo "Running PHPCS (no TTY) inside $$CONTAINER_CLI..." && \
	docker exec -i $$CONTAINER_CLI \
		phpcs --standard=wp-content/plugins/decker/.phpcs.xml.dist wp-content/plugins/decker


# Update Composer dependencies
update: check-docker
	composer update --no-cache --with-all-dependencies

# Generate a .pot file for translations
pot:
	composer make-pot

# Update .po files from .pot file
po:
	composer update-po

# Generate .mo files from .po files
mo:
	composer make-mo

# Generate .l10n.php files from .po files.
# WordPress 6.5+ loads these instead of the .mo when both are present; the .mo
# stays as the fallback for the 6.1-6.4 range declared in readme.txt.
l10n-php:
	composer make-php

# Check the untranslated strings
check-untranslated:
	composer check-untranslated

# Build and validate the runtime translation files that ship in the package.
# They are generated from the committed .po sources and deliberately kept out
# of the repository, so packaging must never assume they are already present.
package-translations: mo l10n-php
	@set -e; \
	found=0; \
	for po in languages/decker-*.po; do \
		if [ ! -e "$$po" ]; then continue; fi; \
		found=1; \
		mo="$${po%.po}.mo"; \
		l10n="$${po%.po}.l10n.php"; \
		for f in "$$mo" "$$l10n"; do \
			if [ ! -s "$$f" ]; then \
				echo "Error: Missing or empty generated translation file: $$f" >&2; \
				exit 1; \
			fi; \
		done; \
	done; \
	if [ "$$found" -eq 0 ]; then \
		echo "Error: No translation source files found under languages/." >&2; \
		exit 1; \
	fi

# Generate the decker-X.X.X.zip package
package: package-translations
	@if [ -z "$(VERSION)" ]; then \
		echo "Error: No se ha especificado una versión. Usa 'make package VERSION=1.2.3'"; \
		exit 1; \
	fi
	# Update the version in decker.php & readme.txt
	$(SED_INPLACE) "s/^ \* Version:.*/ * Version:           $(VERSION)/" decker.php
	$(SED_INPLACE) "s/define( 'DECKER_VERSION', '[^']*'/define( 'DECKER_VERSION', '$(VERSION)'/" decker.php
	$(SED_INPLACE) "s/^Stable tag:.*/Stable tag: $(VERSION)/" readme.txt

	@# Create the ZIP package with proper folder structure.
	@# `wp dist-archive` reads .distignore straight from the working tree, so the
	@# runtime translations that .gitignore keeps out of the repository are
	@# packaged like any other file.
	@# --plugin-dirname is what makes the archive extract as decker/. Without it
	@# WordPress names the plugin folder after the ZIP file and every release
	@# lands in a new directory.
	@# `--force` does not empty an existing archive: dist-archive 3.1 shells out
	@# to the `zip` binary, which ADDS to one. Without this removal a file that a
	@# new .distignore rule excludes would survive from an earlier build.
	rm -f "$(CURDIR)/decker-$(VERSION).zip"
	./vendor/bin/wp dist-archive . "$(CURDIR)/decker-$(VERSION).zip" \
		--plugin-dirname=decker --force

	# Restore the version in decker.php & readme.txt
	$(SED_INPLACE) "s/^ \* Version:.*/ * Version:           0.0.0/" decker.php
	$(SED_INPLACE) "s/define( 'DECKER_VERSION', '[^']*'/define( 'DECKER_VERSION', '0.0.0'/" decker.php
	$(SED_INPLACE) "s/^Stable tag:.*/Stable tag: 0.0.0/" readme.txt

# Show help with available commands
help:
	@echo "Available commands:"
	@echo ""
	@echo "General:"
	@echo "  up / start         - Start the WordPress environment (idempotent)"
	@echo "  down / stop        - Stop the environment (data preserved)"
	@echo "  update-env         - Update WordPress core/themes and restart"
	@echo "  logs               - Show the docker container logs"
	@echo "  logs-test          - Show logs from test environment"
	@echo "  clean              - Reset both environments' databases"
	@echo "  reset              - Reset the development database to a fresh install"
	@echo "  destroy            - Remove the environment (containers and volumes)"
	@echo "  flush-permalinks   - Flush the created permalinks"
	@echo "  create-user        - Create a WordPress user if it doesn't exist."
	@echo "                       Usage: make create-user USER=<username> EMAIL=<email> ROLE=<role> PASSWORD=<password>"
	@echo ""
	@echo "Linting & Code Quality:"
	@echo "  fix                - Automatically fix code style with PHP_CodeSniffer"
	@echo "  lint               - Check code style with PHP_CodeSniffer"
	@echo "  fix-no-tty         - Same as 'fix' but without TTY (for git hooks)"
	@echo "  lint-no-tty        - Same as 'lint' but without TTY (for git hooks)"
	@echo "  check-plugin       - Run WordPress plugin-check tests"
	@echo "  check-untranslated - Check for untranslated strings"
	@echo "  check              - Run fix, lint, plugin-check, tests, untranslated, and mo"
	@echo "  check-all          - Alias for 'check'"
	@echo ""
	@echo "Testing:"
	@echo "  test               - Run PHPUnit tests. Accepts optional variables:"
	@echo "                       FILTER=<pattern> (run tests matching the pattern)"
	@echo "                       FILE=<path>      (run tests in specific file)"
	@echo "                       Examples:"
	@echo "                         make test FILTER=MyTest"
	@echo "                         make test FILE=tests/MyTest.php"
	@echo "                         make test FILE=tests/MyTest.php FILTER=test_my_feature"
	@echo ""
	@echo "  test-coverage      - Run PHPUnit with coverage into artifacts/coverage/"
	@echo "                       (needs: npx wp-env start --xdebug=coverage)"
	@echo "  test-js            - Run JavaScript unit tests with Vitest"
	@echo "  test-e2e           - Run E2E tests (non-interactive)"
	@echo "  test-e2e-visual    - Run E2E tests with visual test UI"
	@echo ""
	@echo "Translations:"
	@echo "  pot                - Generate a .pot file for translations"
	@echo "  po                 - Update .po files from .pot file"
	@echo "  mo                 - Generate .mo files from .po files"
	@echo ""
	@echo "Packaging & Updates:"
	@echo "  update             - Update Composer dependencies"
	@echo "  package            - Create ZIP package. Usage: make package VERSION=x.y.z"
	@echo ""
	@echo "  help               - Show this help message"

# Set help as the default target if no target is specified
.DEFAULT_GOAL := help
