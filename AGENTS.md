# AGENTS.md

This file provides guidance to coding agents working in this repository.

## Project

WP Last Login is a single-file WordPress plugin that adds a "Last Login" column (sortable and filterable) to the Users admin screen and tracks login timestamps per user in user meta.

## Commands

Local development runs inside `@wordpress/env` (Docker). Node and Composer are required on the host. Use Node 26: CI reads it from `.nvmrc`, and `engines` in `package.json` asks for it, though npm only warns about other versions.

- `composer install` — install PHPCS, WPCS, PHPCompatibilityWP, and `yoast/phpunit-polyfills`, which brings PHPUnit. The npm scripts run these from `vendor/` inside the container, so install them first.
- `npm ci` — install `@wordpress/env` and `@wordpress/scripts`.
- `npm run start` — boot the development site (WP latest, PHP 8.3, plugin active) at `http://localhost:8888` (`admin` / `password`). Linting PHP and the e2e tests need it running.
- `npm run start:tests` — boot the separate PHPUnit site from `.wp-env.tests.json` on port 8889. The `test-php*` scripts need it running.
- `npm run lint` — runs `lint:php`, `lint:md`, `lint:pkg-json` in sequence. Each can be invoked individually; `lint:php` / `lint:php:fix` run PHPCS/PHPCBF **inside the wp-env container** against `phpcs.xml.dist`.
- `npm run format` — `wp-scripts format` (Prettier) over tracked files, honoring `.prettierignore`.
- `npm run test-php` — runs PHPUnit against single-site WordPress. The plugin is mounted at a fixed path, so this also works from a worktree with another directory name.
- `npm run test-php-multisite` — same, multisite. `phpunit.yml` doesn't run it; on pull requests only the coverage job does.
- `npm run test-php-coverage` — runs both and fails unless together they cover every line of the plugin, including those that run while WordPress loads it. It needs Xdebug: `npm run start:tests -- --xdebug=coverage`.
- `npm run test-e2e` — runs the Playwright specs in `tests/e2e/specs/` against the development site on port 8888. The first run downloads the browsers.
- `npm run start:multisite` and `npm run test-e2e-multisite` — the same for the specs in `tests/e2e/multisite/`, against a network on port 8890 from `.wp-env.multisite.json`.
- Need to run tests against a specific combination? Set `WP_ENV_PHP_VERSION` and `WP_ENV_CORE` before starting either site (see `.github/workflows/phpunit.yml` for the exact env shape).

CI lives in `.github/workflows/`:

- `wpcs.yml` — PHPCS (PHP 8.3, `phpcs.xml.dist`) + markdownlint + package.json lint (`npm run lint:md` / `lint:pkg-json`). markdownlint wants a heading at the top of every file, which is why `CLAUDE.md` has one.
- `phpunit.yml` — three-row matrix: **PHP 8.1 / WP 6.5** (floor), **PHP 8.3 / WP latest**, **PHP 8.5 / WP trunk** (canary). The floor row cannot go below PHP 8.1: `wordpress:php7.4` and `wordpress:php8.0` are Debian 11 images, and wp-env's `apt-get install $PHPIZE_DEPS` now 404s against the archived bullseye pool.
- `phpunit-coverage.yml` — single-site and multisite PHPUnit on pull requests, with a coverage comment. Fails below 100%.
- `playwright.yml` — e2e tests on a single site and a network at the same time (PHP 8.3 / WP latest).
- `update-tested-up-to.yml` — weekly; tests against a new WordPress version, then bumps `Tested up to:` and merges the PR. The merge starts `push-asset-readme-update.yml`, which sends the new value to WordPress.org.

The jobs in the first four files are required checks on `trunk`. Don’t add `paths:` or `paths-ignore:` filters under `pull_request` there: a required check that never reports blocks the PR.

## Architecture

The entire plugin is `wp-last-login.php` — a flat, procedural file with `wpll_`-prefixed functions hooked into WordPress actions/filters. `uninstall.php` deletes all `wp-last-login` user meta on plugin uninstall.

### Data model

A single user meta key, `wp-last-login`, stores a Unix timestamp. Two states mean “no recorded login”: `0`, which `wpll_user_register` sets for new users, and no meta row at all, for users who existed before the plugin was activated. Nothing is seeded on activation, because that timed out on large sites. Handle both states in every query.

Display timestamps with `wp_date()`, which converts them to the site's timezone. `date_i18n()` expects an already shifted timestamp and showed UTC until version 10.

### Login capture

Two hooks write the timestamp:

1. `wp_login` → `wpll_wp_login` — normal logins. Leaves users alone who still have to finish Two Factor’s second step.
2. `two_factor_user_authenticated` → `wpll_two_factor_user_authenticated` — logins with the Two Factor plugin, once the second step is done.

Two Factor shows its second step during `wp_login` and ends the request there. Up to version 0.14 it did so at the default priority, usually before our callback. Since 0.15 it runs last, so our callback sees a correct password before the login is complete. Moving our callback behind it isn’t an option: other code that redirects on `wp_login` and exits would keep us from recording those logins.

The check is specific to Two Factor on purpose. Not every plugin with a second step announces its end through `wp_login` (WP 2FA doesn’t), so skipping unfinished logins in general would stop recording some users altogether. It looks for Two Factor’s callback instead of the active plugin, because Jetpack’s single sign-on removes that callback when WordPress.com has already asked for a second step. Those logins are complete and need to be recorded.

### Column rendering (conditional)

All hooks are registered unconditionally. `wpll_add_column` and `wpll_pre_get_users` apply `wpll_current_user_can` when they run, and leave the columns or the query alone if it returns false. Don't move that check back to load time: must-use plugins would call `current_user_can()` before pluggable functions exist, and themes would add their callback too late. Login capture never consults the filter, so site owners can gate visibility by role without disabling tracking.

Column functions are registered on three column filters — `manage_users_columns`, `wpmu_users_columns`, `manage_site-users-network_columns` — plus two sortable filters — `manage_users_sortable_columns` and `manage_users-network_sortable_columns` (note the hyphen; this is the network-admin variant) — and `manage_users_custom_column` for the cell content. Sorting is implemented in `wpll_pre_get_users` by rewriting `orderby` to `meta_value_num` with an `EXISTS` / `NOT EXISTS` meta query. A plain `meta_key` would drop users without a meta row.

### Filtering by last login

`wpll_get_login_filters` defines the options (30/90/180/365 days, `none`) and returns nothing if `wpll_current_user_can` denies access, which disables the controls and the query alike. The selection travels in the `wpll_last_login` query arg, and `wpll_filter_users_by_last_login` turns it into a meta query on `users_list_table_query_args`, which core applies to all three user lists.

The controls differ because core's screens do: `users.php` wraps the list in a GET form, so it gets a dropdown (`manage_users_extra_tablenav`). The network admin's lists submit via POST and drop query args, and the network Users screen has no table nav hook, so they get links (`views_users-network`, `views_site-users-network`).

Combined with `none`, sorting by last login becomes sorting by username. Everyone listed ties on last login, and the filter's and the sort's meta clauses together would join every user's meta rows with each other.

The day options must never include users without a recorded login (`0` or no meta row). We don't know whether those users are inactive.

### Ability

`wpll_register_ability` registers `wp-last-login/get-users` with the Abilities API (WordPress 6.9), which AI assistants reach through the MCP adapter. It needs the `public` meta flag for that, and the same flag under `mcp` for adapter versions before 0.6; `show_in_rest` alone isn’t enough. Users with and without a recorded login are never mixed in one result, so sorting only ever sees real timestamps. `wpll_current_user_can` applies here, too.

### Public filters

- `wpll_current_user_can` (bool) — gate seeing, sorting, and filtering by last login. Applied at the point of use, not at load.
- `wpll_date_format` (string) — override the date format (defaults to the site's `date_format` option).
- `wpll_no_login_output` (string, user ID) — override the placeholder for users without a recorded login. Printed as is, so callbacks escape their own markup.

## Testing notes

- `tests/bootstrap.php` loads the plugin via `muplugins_loaded` and resolves the WP test library from (in order) `WP_TESTS_DIR`, `WP_DEVELOP_DIR`, a sibling `../../../../tests/phpunit` path, or `/tmp/wordpress-tests-lib`. Under `npm run test-php` the wp-env container provides the test library, not Composer.
- Tests extend `WP_UnitTestCase`. Creating a user via the factory triggers `user_register`, which seeds `wp-last-login = 0` — rely on that rather than inserting meta manually when testing the "never logged in" path.
- All three wp-env sites have the same pinned version of the real Two Factor plugin, inactive outside of the tests that need it. In PHPUnit, don’t run the `wp_login` action for a user with a second step: Two Factor ends the process.
- When asserting "meta was set to now," sample `time()` before and after the call and assert the stored value is within the window, not an exact value (see `test_wp_login_updates_meta`). `time()` can advance mid-test.
- `phpunit.xml` scopes coverage to `./` excluding `tests/`, `vendor/`, `node_modules/` — so `uninstall.php` and the login, column, and filter code paths are all measured. `tests/bootstrap.php` measures what runs while WordPress loads the plugin, and `tests/direct-access.php` the guard against opening the plugin file directly.
- Each feature has an e2e test; add one with every new feature. Each test, or group of tests that only read, starts with one call of `setUpSite()` from `tests/e2e/utils.js`. It replaces **all** users other than `admin` and undoes what other tests changed, so tests don’t clean up after themselves. When a test changes something new on the site, undo it there. Put everything a test needs into that one call: each command takes about half a second.
- Both e2e suites can run at the same time, each against its own site, like in CI. Within a suite, tests run one after the other, because they share the site’s users.
- The single-site e2e site has `tests/e2e/plugins/wp-last-login-customizations`, which holds the filter examples from the readme's FAQ. It is inactive outside of the tests that need it.
- Never delete the plugin on a wp-env site, not even in a test: its folder there is this repository.

## Conventions

- WordPress Coding Standards (enforced by CI via `phpcs.xml.dist`, which layers `PHPCompatibilityWP` on top of `WordPress`). Yoda conditions, `snake_case`, `wpll_` prefix on every global function.
- Escape on output (`esc_attr`, `esc_html`) — follow the pattern in `wpll_manage_users_custom_column` when adding markup.
- For a release, bump the `Version:` header in `wp-last-login.php`, `Stable tag:` in `README.md`, and `version` in `package.json` together, and add an entry under `## Changelog` in `README.md`. `Requires at least:` (WP) and `Requires PHP:` must match what CI's PHPUnit matrix actually exercises.
- Supported PHP range: **8.1 – 8.5**, declared in `composer.json` as `">=8.1"` (and `config.platform.php`), in `README.md` as `Requires PHP: 8.1`, pinned via `<config name="testVersion" value="8.1-"/>` in `phpcs.xml.dist`, and exercised by the PHPUnit matrix. Avoid language features newer than 8.1 (no `readonly` classes, no `json_validate()`) — PHPCompatibilityWP will flag them.
- Actions in `.github/workflows/` are pinned to a full commit, with the version in a comment; Dependabot updates both. A tag can be moved to other code, and some of these steps see the WordPress.org password.

## Release

Pushing a git tag triggers `.github/workflows/deploy.yml`, which deploys to the WordPress.org SVN repo via `10up/action-wordpress-plugin-deploy`. Pushes to `trunk` that change `README.md` or `.wordpress-org/` trigger `push-asset-readme-update.yml` to sync only `Tested up to:` and the assets to WordPress.org without cutting a release. Other readme changes, including release notes, go out with the next release. Nothing is synced while `Stable tag:` names a version that isn’t on WordPress.org yet, so tag right after merging. `.distignore` controls what's excluded from the deployed zip — add new dev-only files (tests, configs, lockfiles, AGENTS.md, CLAUDE.md) there or they'll ship to users.

## Playground

`.wordpress-org/blueprints/blueprint.json` configures the WordPress.org live preview (PHP 8.3) with users that logged in just now, yesterday, and never. It doesn't install the plugin itself.
