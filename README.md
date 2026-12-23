# wp-onboarder

`tangible/wp-onboarder` is a first-run setup wizard for WordPress plugins: steps, scopes and update traps, with no remote code.

**Status: being ported. There's no release yet.** Ported so far: the plan resolver (`Plan`), update traps (`Traps`), registration, the off switch and the onboarded record (`Onboarder`), activation tracking (`Activation`), the wizard's submission logic (`Wizard`), the setup page (`Screen`), its render helpers (`Ui`) and its stylesheet. A registered plugin has a working wizard at `admin.php?page={slug}-setup`, and the ways into it: the redirect after activation and after an update that set a trap (`Redirects`), a "Setup" link on the Plugins screen (`PluginRow`) and the "setup pending" notice (`Notice`). The first and last screens are in too: Welcome, for a plugin that describes one (`Welcome`), and Done (`Done`). Each has a slot where another package can ask its own question. A plugin that used the framework's module before keeps its progress: what that module recorded is copied over once (`FrameworkRecords`), so a finished setup stays finished. The tangible.one parts of the framework's wizard (connecting an account, usage data, release notes, the licence key) are not this package's: they stay in `legacy/` until the packages that own them exist. The wizard is the onboarding module of [`tangible/framework`](https://github.com/TangibleInc/framework), extracted with its history at framework `main` `310d303`. What's left of that code sits in [`legacy/`](legacy/), unloaded and unshipped, and moves into `src/` file by file, under new names: options, hooks and constants are `tangible_onboarder_*`. The framework's `tangible_onboarding_*` options are only ever read.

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

## What a plugin writes

```php
$plugin = new \Tangible\Foundation\Plugin(
    slug: 'example-plugin',
    title: 'Example Plugin',
    version: '1.2.0',
    file: __FILE__,
);
\Tangible\Onboarder\Onboarder::register($plugin, [
    'exit_url' => admin_url('options-general.php?page=example-plugin'),
    'welcome'  => ['headline' => 'A cleaner admin,', 'accent' => 'for free.'], // optional: see Welcome
]);
```

Call it when the plugin's main file loads, not inside a `plugins_loaded` callback, so the onboarder is listening when WordPress activates the plugin. Steps arrive through the `tangible_onboarder_steps` filter (see `Plan` and `Wizard`); the last screen is shaped through `tangible_onboarder_done` (see `Done`). For a step's `handle`, `on_skip` and `on_back`, the onboarder has already checked the nonce and that the user can `manage_options`.

A site turns the onboarder off with `define('TANGIBLE_ONBOARDER_DISABLE', true);` in `wp-config.php`. Then there is no setup page, redirect, notice or link.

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

# Browser tests against that site and a second one with the onboarder turned off
# (http://127.0.0.1:9401, `npm run site:off`). Starts whichever isn't running.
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
| `tests/e2e/` | Playwright tests, on the demo site |
| `tests/e2e-off/` | Playwright tests, on the demo site with the onboarder turned off |
| `tests/fixtures/` | Demo plugins |

Only `src/`, `composer.json`, `LICENSE` and this README are in the Composer package (`.gitattributes`).

## License

GPL-2.0-or-later.
