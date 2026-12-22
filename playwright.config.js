// Browser tests run against two Playground demo sites, which need the fixture built first
// (`npm run fixture`): the demo site (`npm run site`), and the same site with the onboarder
// turned off in wp-config.php (`npm run site:off`).
const { defineConfig } = require( '@playwright/test' );

// A static file: with --login, every WordPress URL redirects until the client holds the
// login cookie, and this readiness check keeps none.
const server = ( script, port ) => ( {
	command: `npm run ${ script }`,
	url: `http://127.0.0.1:${ port }/wp-includes/images/blank.gif`,
	timeout: 180_000,
	reuseExistingServer: ! process.env.CI,
} );

module.exports = defineConfig( {
	timeout: 60_000,
	retries: process.env.CI ? 1 : 0,
	// One site, one test at a time: some tests deactivate the demo plugin.
	workers: 1,
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	use: { trace: 'retain-on-failure' },
	projects: [
		{ name: 'demo', testDir: 'tests/e2e', use: { baseURL: 'http://127.0.0.1:9400' } },
		{ name: 'off', testDir: 'tests/e2e-off', use: { baseURL: 'http://127.0.0.1:9401' } },
	],
	webServer: [ server( 'site', 9400 ), server( 'site:off', 9401 ) ],
} );
