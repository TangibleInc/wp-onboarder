// Browser tests run against the Playground demo site (`npm run site`), which needs the
// fixture built first (`npm run fixture`).
const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: 'tests/e2e',
	timeout: 60_000,
	retries: process.env.CI ? 1 : 0,
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	use: {
		baseURL: 'http://127.0.0.1:9400',
		trace: 'retain-on-failure',
	},
	webServer: {
		command: 'npm run site',
		// A static file: with --login, every WordPress URL redirects until the client holds the
		// login cookie, and this readiness check keeps none.
		url: 'http://127.0.0.1:9400/wp-includes/images/blank.gif',
		timeout: 180_000,
		reuseExistingServer: ! process.env.CI,
	},
} );
