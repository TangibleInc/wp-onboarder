# wp-onboarder

`tangible/wp-onboarder` is a first-run setup wizard for WordPress plugins: steps, scopes and update traps, with no remote code.

**Status: being ported. There's no release yet.** Ported so far: the plan resolver (`Plan`), update traps (`Traps`), registration, the off switch and the onboarded record (`Onboarder`), activation tracking (`Activation`) and the wizard's submission logic (`Wizard`). The setup page (`Screen`), its render helpers (`Ui`) and its stylesheet are in too, so a registered plugin has a working wizard at `admin.php?page={slug}-setup`. Still to come: the redirects that lead there, the "setup pending" notice, and the Welcome and Done steps. The wizard is the onboarding module of [`tangible/framework`](https://github.com/TangibleInc/framework), extracted with its history at framework `main` `310d303`. What's left of that code sits in [`legacy/`](legacy/), unloaded and unshipped, and moves into `src/` file by file, under new names: options, hooks and constants are `tangible_onboarder_*`, sharing nothing with the framework's `tangible_onboarding_*`.

## What it will be

- A wizard a plugin registers: a Welcome step, the plugin's own steps, a Done step.
- Coordinated across plugins on a site: one activation redirect, site-wide answers asked once.
- Offline. The package makes no HTTP requests, and CI fails the build if a remote call appears in `src/`.
- Optional. A site can turn it off entirely with a constant, so a plugin must never depend on it: every setting a step collects is also on the plugin's own settings screen.
- PHP 8.2 and up. GPL-2.0-or-later.

## How a plugin bundles it

The demo plugin in [`tests/fixtures/onboarder-demo`](tests/fixtures/onboarder-demo) is set up the way a real consumer is:

- [`automattic/jetpack-autoloader`](https://github.com/Automattic/jetpack-autoloader): when several plugins bundle the package, the newest tagged copy on the site serves all of them.
- `automattic/jetpack-composer-plugin`: installs the package into `jetpack_vendor/`.
- [`tangible/wp-foundation`](https://github.com/TangibleInc/wp-foundation): the plugin describes itself once, as a `Tangible\Foundation\Plugin`, and hands that to `Onboarder::register()`. The onboarder requires it. Until both packages are on Packagist, the plugin's `composer.json` lists both repositories.
- [`tangible/wp-package-translations`](https://github.com/TangibleInc/wp-package-translations): the package keeps its own text domain, `tangible-onboarder`, and the plugin's language pack translates it.

Because the newest copy serves every plugin, this package never breaks its public API or its stored data under this name.

## Development

Needs PHP 8.2+, Composer, Node 24 and, for PHPUnit, a MySQL or MariaDB server. No Docker.

```sh
composer install
npm install

# PHPUnit, on the WordPress test suite. Needs an empty database, wp_onboarder_test by
# default; every table in it is dropped on each run.
WP_TESTS_DB_HOST=127.0.0.1 WP_TESTS_DB_USER=root WP_TESTS_DB_PASSWORD= composer test

# Structural rules for what ships: no remote calls, an ABSPATH guard in every file,
# no hooks at file scope, one literal text domain.
composer check

# Code style and static analysis, set up as in TangibleInc/lms-monorepo:
# PHP-CS-Fixer (Symfony rules, 4 spaces) and Phan, both over src/.
composer cs-check   # composer cs-fix to apply
composer phan

# The demo site: WordPress Playground on http://127.0.0.1:9400, logged in, with the
# demo plugin active. src/ is mounted live, so PHP edits show on reload.
npm run dev

# Browser tests against that site (starts it if it isn't running).
npm run fixture   # once, and after changing composer.json or .gitattributes
npm run test:e2e
npm run build:css # after changing anything in styles/; the built assets/wizard.css is committed
```

## Layout

| Path | What |
|---|---|
| `src/` | The package: PSR-4 `Tangible\Onboarder\`. Ships |
| `legacy/` | The framework's onboarding module and its tests, to be ported from. Doesn't ship |
| `tests/phpunit/` | Integration tests |
| `tests/structure/` | Checks on what ships |
| `tests/e2e/` | Playwright tests |
| `tests/fixtures/` | Demo plugins |

Only `src/`, `composer.json`, `LICENSE` and this README are in the Composer package (`.gitattributes`).

## License

GPL-2.0-or-later.
