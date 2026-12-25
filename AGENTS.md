# AGENTS.md — report_courseradar

Contributor and agent guide for the Moodle plugin **Course Radar** (`report_courseradar`). Details below match the tree on `dev`. Do not invent capabilities, tables, settings, or features.

**GitHub:** https://github.com/SergioComeron/moodle-report_courseradar  
**Plugin path in Moodle:** `report/courseradar/`  
**Requires:** Moodle 4.5 (`$plugin->requires = 2024100700`), PHP 8.1+  
**Version:** `$plugin->release` in `version.php`; released semver in `.release-please-manifest.json` on `main`

`CLAUDE.md`, `README.md`, and `CONTRIBUTING.md` are older than this tree. Prefer this file, `docs/`, and the source when they disagree.

## Architecture

Course-scoped report. Teachers and managers with `report/courseradar:view` see the full report (`index.php`, tabs Overview / Resources / Students). Enrolled students without that capability see a personal self-view (`templates/student_view.mustache`). Interaction counts come from `{logstore_standard_log}` (`action = viewed`). Course modules named `label` and `subsection`, and modules in deletion, are excluded.

Optional data:

- Time spent: `block_dedication` table, or `mod_attendanceregister` tables, chosen by `report_courseradar/timesource`. Hidden when the chosen source is not installed.
- Live / on-demand sessions: `POST /Informes/GetInformeAsistenciaAlumno` via `classes/conexiones_client.php`. Cached in `{report_courseradar_conex}` (TTL 900 s) and MUC `conexiones` (TTL 900 s). OAuth tokens in MUC `oauth_tokens` (TTL 3600 s).

When `studentshowconexiones` is off, the student self-view currently shows only the maintenance string `studentnotice` and does not load student data.

## Key files

| Path | Role |
| --- | --- |
| `index.php` | Main page. PHP until `// phpcs:disable`, then HTML/CSS/JS. |
| `locallib.php` | Testable helpers (`report_courseradar_*`). |
| `lib.php` | Course navigation link for users with `report/courseradar:view`. |
| `charts.php` | JSON: activity chart, heatmap, sparklines. Requires the view capability and sesskey. |
| `conexiones.php` | JSON: live/recording cards and session detail. Sesskey required. |
| `student_extras.php` | JSON: class averages and the student's activity chart. Sesskey required. |
| `settings.php` | Site admin: Connections API, time source, student-view checkboxes. |
| `db/access.php` | Capability `report/courseradar:view` (`CONTEXT_COURSE`, `RISK_PERSONAL`). |
| `db/install.xml` | Table `report_courseradar_conex`. |
| `db/upgrade.php` | Upgrade steps and savepoints. |
| `db/caches.php` | MUC stores `oauth_tokens` and `conexiones`. |
| `db/tasks.php` | Scheduled task `report_courseradar\task\refresh_conexiones`. |
| `db/hooks.php` | `core\hook\navigation\secondary_extend` for the student nav link. |
| `classes/conexiones_client.php` | UDIMA/CEF Informes HTTP client. |
| `classes/conexiones_store.php` | Persistent cache and refresh queue. |
| `classes/hook/callbacks.php` | Student secondary-nav link. |
| `classes/task/refresh_conexiones.php` | Hourly queue worker (`TASK_LIMIT = 40`). |
| `templates/student_view.mustache` | Student dashboard. |
| `templates/sessions_list.mustache` | Shared session-detail renderer. |
| `lang/en/report_courseradar.php`, `lang/es/report_courseradar.php` | Strings, strict alphabetical order. |
| `tests/lib_test.php`, `tests/hook/callbacks_test.php` | PHPUnit (97 tests on `dev`). |
| `phpcs.xml` | Moodle CS ruleset; excludes `vendor/`. |
| `.github/workflows/ci.yml` | Moodle Plugin CI matrix. |
| `.github/workflows/release.yml` | release-please and installable ZIP on `main`. |
| `docs/vista-estudiante-apis.md` | Student-view API notes (Spanish). |
| `docs/PRODUCT.md`, `docs/DESIGN.md`, `docs/SECURITY.md` | Product, design, and security one-pagers. |

There is no `classes/privacy/` provider in this tree.

## Branch and release model

1. Branch from `dev`. Open the pull request against **`dev`**, not `main`.
2. After review, `dev` is merged into `main` with a GitHub pull request (example: PR #28, `dev` → `main`).
3. Push to `main` runs `.github/workflows/release.yml`: release-please opens/updates a release PR and auto-merges it; the ZIP job then bumps `$plugin->version` and attaches `report_courseradar-<tag>.zip`.
4. CI (`.github/workflows/ci.yml`) runs on push and pull request to `main` and `dev`. Matrix: Moodle 4.5 × PHP 8.1–8.3 × pgsql/mariadb, and Moodle 5.2 × PHP 8.3–8.4 × pgsql/mariadb.

Use conventional commits (`feat:`, `fix:`, `docs:`, `ci:`, `chore:`, …). Do not add `Co-authored-by` trailers.

Local hooks: `bash scripts/install-hooks.sh` installs `scripts/pre-push` (phpcs via `phpcs.xml`, then PHPUnit if a Moodle root with `vendor/bin/phpunit` is found). Override the Moodle root with `COURSERADAR_MOODLE_ROOT`.

## Coding notes that match this tree

- PHP must pass Moodle CS with zero warnings (`moodle-plugin-ci codechecker --max-warnings 0`).
- SQL uses named parameters (`SQL_PARAMS_NAMED`) and `$DB->get_in_or_equal`.
- Student lists come from `report_courseradar_get_students($context)`: enrolled, not suspended, without `report/courseradar:view`.
- Lang strings: lowercase, `_` allowed, descriptions end in `_desc`, alphabetical order in both EN and ES.
- Inline JS helpers use the `cr` prefix. Do not use Bootstrap `collapse` on `<tr>`; use `crToggle`.
- CSS classes use the `cr-` prefix. New UI work follows `docs/DESIGN.md`.
- After adding strings, purge Moodle caches.

## `verify` procedure

Run from the plugin root unless a step says otherwise. Moodle must contain this plugin at `report/courseradar/` (copy or symlink). Do not leave `vendor/` in the plugin tree when running `moodle-plugin-ci`; CI checks out the plugin without Composer dependencies.

```bash
PLUGIN="$(pwd)"
# MOODLE_ROOT = Moodle tree that contains this plugin at report/courseradar/

# 0. Paths that this guide and the one-pagers rely on
test -f AGENTS.md && test -f docs/PRODUCT.md && test -f docs/DESIGN.md && test -f docs/SECURITY.md
test -f index.php && test -f locallib.php && test -f lib.php && test -f settings.php
test -f charts.php && test -f conexiones.php && test -f student_extras.php
test -f db/access.php && test -f db/install.xml && test -f db/caches.php && test -f db/tasks.php
test -f classes/conexiones_client.php && test -f classes/conexiones_store.php
test -f templates/student_view.mustache && test -f templates/sessions_list.mustache
test -f tests/lib_test.php && test -f tests/hook/callbacks_test.php
test -f phpcs.xml && test -f .github/workflows/ci.yml && test -f .github/workflows/release.yml
test -f lang/en/report_courseradar.php && test -f lang/es/report_courseradar.php

# 1. PHP lint (same idea as CI phplint)
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l

# 2. Moodle CodeSniffer
# phpcs.xml excludes vendor/ and refs the moodle standard.
composer install
vendor/bin/phpcs --standard=phpcs.xml
# Equivalent moodle standard on plugin PHP only (do not scan vendor/):
vendor/bin/phpcs --standard=moodle --extensions=php --ignore=vendor/ .

# 3. PHPUnit (Moodle 4.5+ with PHPUnit initialised)
# From MOODLE_ROOT, plugin present at report/courseradar/
cd "$MOODLE_ROOT"
php admin/tool/phpunit/cli/init.php   # Moodle 5.x: public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite report_courseradar_testsuite

# 4. CI checks (moodle-plugin-ci), matching .github/workflows/ci.yml
# GitHub Actions runs these from the Moodle tree after:
#   moodle-plugin-ci install --plugin ./plugin --db-host=127.0.0.1
# Local equivalent, with PLUGIN and MOODLE_ROOT set:
moodle-plugin-ci phplint "$PLUGIN"
moodle-plugin-ci phpcpd "$PLUGIN"
moodle-plugin-ci codechecker --max-warnings 0 "$PLUGIN"
moodle-plugin-ci phpdoc --moodle "$MOODLE_ROOT" "$PLUGIN"
moodle-plugin-ci validate --moodle "$MOODLE_ROOT" "$PLUGIN"
moodle-plugin-ci savepoints "$PLUGIN"
moodle-plugin-ci phpunit --moodle "$MOODLE_ROOT" --fail-on-warning "$PLUGIN"
```

`verify` is complete only when every command above exits 0. GitHub Actions on the pull request is the matrix confirmation (PHP × Moodle × database). After any UI change, also capture desktop and mobile screenshots as required by `docs/DESIGN.md`.
