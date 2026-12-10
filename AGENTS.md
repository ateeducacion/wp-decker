# AGENTS.md — Decker

Decker manages tasks, boards and a knowledge base in WordPress. Minimum versions:
WordPress 6.1 and PHP 8.3. Keep `decker.php` as bootstrap, with domain classes in
`includes/`, admin screens in `admin/`, and frontend code in `public/`.

## Project boundaries

- Use the existing Bootstrap 5/jQuery UI and WordPress enqueue mechanisms.
- `Decker_Abilities::is_available()` gates optional Abilities API registration;
  the service is lazy. Keep the plugin working when those APIs are absent.
  Do not raise the WordPress minimum merely to follow an upstream skill.
- Task saves use the generation-token and takeover rules in `Decker_Task_Locks`
  and `Decker_Task_Lock_State`. Preserve stale-form rejection, including another
  tab of the same user. Edit locking is always enforced.
- Mail parser runtime code is copied by Composer into `admin/vendor/`; update the
  dependency/source, not the vendored copy.
- Preserve existing classes, hooks and stored identifiers unless the task changes
  their contract. `docs/adr/` documents durable decisions.

## Verification

- PHP: `make lint`, `make test`; do not replace `.phpcs.xml.dist` with a generic
  standard. Current source uses tabs; PHPCS is authoritative over stale editor hints.
- JS: `npm run test:js`; browser behavior: `make test-e2e`.
- Mutation pilot: `make test-mutation`. See [development](docs/development.md) for Xdebug setup and scoped runs.
- [Architecture](docs/architecture.md) maps components and authorization boundaries.
- Before pushing: run `make lint`, `make test` and `make check-untranslated`.
- Changed strings require the POT, Spanish PO and compiled catalogs in the same
  commit. PHPUnit does not catch untranslated strings.
- Packaging: `make check-plugin`. Complexity: `make phpmd` needs a global phpmd and
  there is no `phpmd.xml`; use `./vendor/bin/phpmd <files> text codesize,design` and
  ignore `CamelCase*`/`MissingImport` (WPCS is snake_case, so they fire repo-wide).
- wp-env uses the existing project configuration; do not create a second stack.
- Targets that drive the site over HTTP must depend on `up`, not `start-if-not-running`:
  that probe treats any answer on 8888 as "already running", including another
  project's wp-env stack, and then wp-cli configures one WordPress while the requests
  reach another.
- `wp-env run tests-cli` and the site on :8889 share the database but NOT the
  filesystem: a plugin installed with wp-cli there is invisible to the web container.
- PHPUnit loads only `decker.php` (see `tests/bootstrap.php`), never the site's active
  plugins, so activating one in the tests environment does not affect `make test`.
- Live CAS chain: `make test-cas` (opt-in, external demo CAS, not in CI).
  Agent skill: `make check-skill`.
- No JS linter is configured. `npx wp-scripts lint-js` fails en masse on existing
  files; do not reformat to it.

Read [translation notes](.agents/references/translations.md) when changing strings
or localized JS, including placeholder comments and plural forms.

## Working conventions

- Branches use English names with `feature/` or `hotfix/`; PRs target `main`.
- `.gitignore`/`.distignore` rules must be root-anchored (`/decker/`, not `decker/`):
  unanchored ones match at any depth and silently hide new directories, which
  `git add -A` then skips without a word.
- `make check-untranslated` regenerates the catalogs and bumps `PO-Revision-Date`;
  revert `languages/` when no strings actually changed.
- wp-cli needs `--user=admin` to create Decker taxonomy terms.
- Follow the repository PHPCS ruleset and current source. English PHPDoc precedes
  functions/methods. Unslash request data before sanitizing; escape at output.
- Check capabilities and resource ownership as well as nonces at write boundaries;
  follow the full caller chain before declaring a deliberately delegated guard missing.
- Read only the domain docs needed by the task. Keep changes focused and report
  what changed, what was verified, and any unresolved check failure concisely.
- Agent guidance/workflow changes need frontmatter, link, provenance and `actionlint`
  checks. Runtime changes need the relevant tests above. Do not weaken CI gates.
- No production deployment, release publication or data mutation is implied by
  a local implementation task. Respect authorization already given in the session.

English source strings use the plugin text domain; Spanish translations and
assertions preserve the user-facing language. Update catalogs with string changes,
use plural-aware translation functions, and add `translators:` comments for
placeholders. JS strings/nonces/URLs use the existing localization pipeline.

## Skills

Load only the skill relevant to the task. Local contracts override generic examples.
- [acceptance-test](.agents/skills/acceptance-test/SKILL.md): Map agreed behavior to the existing Playwright specs and fixtures.
- [blueprint](.agents/skills/blueprint/SKILL.md): WordPress Playground blueprint JSON.
- [browser-native](.agents/skills/browser-native/SKILL.md): Assess native API alternatives, including assets enqueued by WordPress and PHP.
- [document-architecture](.agents/skills/document-architecture/SKILL.md): Extend the architecture overview and existing ADRs.
- [github-actions-hardening](.agents/skills/github-actions-hardening/SKILL.md): Author/review GitHub Actions workflows.
- [playwright-cli](.agents/skills/playwright-cli/SKILL.md): Terminal browser exploration; keep the existing test runner.
- [security-audit](.agents/skills/security-audit/SKILL.md): Requested vulnerability audits.
- [wp-ability-auth](.agents/skills/wp-ability-auth/SKILL.md): Review capability and object checks while preserving the existing permission model and errors.
- [wp-abilities-api](.agents/skills/wp-abilities-api/SKILL.md): Optional Abilities API integration.
- [wp-mutate](.agents/skills/wp-mutate/SKILL.md): Triage survivors from the existing PHP and JavaScript mutation targets. Verify PHP coverage in wp-env.
- [wp-performance](.agents/skills/wp-performance/SKILL.md): Measured backend performance work.
- [wp-plugin-development](.agents/skills/wp-plugin-development/SKILL.md): WordPress hooks, lifecycle and settings.
- [wp-plugin-directory-guidelines](.agents/skills/wp-plugin-directory-guidelines/SKILL.md): Distribution/readme and directory checks.
- [wp-plugin-security](.agents/skills/wp-plugin-security/SKILL.md): WordPress input/output and authorization review.
- [wp-project-triage](.agents/skills/wp-project-triage/SKILL.md): Identify existing WordPress tooling and layout.
- [wp-rest-api](.agents/skills/wp-rest-api/SKILL.md): REST schemas, routes and permissions.

### Skill maintenance

Install upstream skills with `gh skills install OWNER/REPO skills/NAME --dir .agents/skills`.
Keep upstream text and `metadata.github-*` unchanged; fix upstream and reinstall.
Local skills have no GitHub provenance and the updater skips them. Put project
exceptions in local guidance, not inside installed upstream folders.

WordPress skills may target 7.0+: verify APIs against this project's supported
versions. Do not upgrade requirements, scaffold new packages or change architecture
merely because a generic skill recommends it. Resolve example `skills/...` paths
under the actual `.agents/skills/` installation; use existing commands first.

New Claude entries are symlinks to `../../.agents/skills/NAME`.
Preserve existing Claude copies; the workflow updates both host directories.

`.github/workflows/update-agent-skills.yml` checks weekly/on dispatch, scoped to
installed skills, and opens a review PR on `main`. It never merges updates.
Review prompt diffs as behavior changes. PRs made with the default GitHub token
may not trigger CI; do not assume green checks will appear automatically.

Maintainer preference: use `actions/checkout@v7` and
`erseco/update-agent-skills@v1`. Use `peter-evans/create-pull-request@v8` too. Keep all actions in the skill-update workflow on version tags, not SHAs.
