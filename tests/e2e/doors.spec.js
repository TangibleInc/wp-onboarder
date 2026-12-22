const { test, expect } = require( '@playwright/test' );

const tools = '/wp-admin/tools.php?page=onboarder-demo';
const row = ( page ) => page.locator( 'tr[data-slug="onboarder-demo"]' );
const shot = ( page, name ) => page.screenshot( { path: `test-results/screens/${ name }.png` } );

// Each test starts from a site the plugin was never set up on.
test.beforeEach( async ( { page } ) => {
	await page.goto( tools );
	await page.getByRole( 'link', { name: 'Start setup over' } ).click();
	await expect( page.getByText( 'Saved by setup: []' ) ).toBeVisible();
} );

test( 'a notice leads back into setup until it is closed, and the Plugins screen always does', async ( { page } ) => {
	await page.goto( '/wp-admin/' );
	const notice = page.locator( '[data-tangible-onboarder-notice="onboarder-demo"]' );
	await expect( notice ).toContainText( 'Onboarder Demo: setup has 4 steps left.' );
	await shot( page, 'notice' );

	// It counts down as steps are answered.
	await notice.getByRole( 'link', { name: 'Continue setup' } ).click();
	await expect( page ).toHaveURL( /page=onboarder-demo-setup/ );
	await expect( page.locator( '.notice' ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Use this style' } ).click();
	await page.goto( '/wp-admin/' );
	await expect( notice ).toContainText( 'setup has 3 steps left.' );

	// Closing it is remembered.
	const recorded = page.waitForResponse( ( response ) => response.url().includes( 'admin-ajax.php' )
		&& ( response.request().postData() || '' ).includes( 'tangible_onboarder_dismiss_notice' ) );
	await notice.getByRole( 'button', { name: 'Dismiss this notice.' } ).click();
	expect( ( await recorded ).ok() ).toBe( true );
	await page.reload();
	await expect( page.getByRole( 'heading', { name: 'Dashboard', level: 1 } ) ).toBeVisible();
	await expect( notice ).toHaveCount( 0 );

	// The Plugins screen still has the way in.
	await page.goto( '/wp-admin/plugins.php' );
	await shot( page, 'plugins-row' );
	await row( page ).getByRole( 'link', { name: 'Setup (3 steps left)' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Choose what to include' } ) ).toBeVisible();
} );

test( 'activating the plugin opens setup, once', async ( { page } ) => {
	await page.goto( '/wp-admin/plugins.php' );
	await row( page ).getByRole( 'link', { name: 'Deactivate' } ).click();
	await row( page ).getByRole( 'link', { name: 'Activate' } ).click();
	await expect( page ).toHaveURL( /page=onboarder-demo-setup/ );
	await expect( page.getByRole( 'heading', { name: 'Choose a style', level: 2 } ) ).toBeVisible();

	// Leaving and activating again does not: the site has been here before.
	await page.goto( '/wp-admin/plugins.php' );
	await row( page ).getByRole( 'link', { name: 'Deactivate' } ).click();
	await row( page ).getByRole( 'link', { name: 'Activate' } ).click();
	// WordPress takes its own activate=true off the address once the page loads, so the message is the evidence.
	await expect( page.getByText( 'Plugin activated.' ) ).toBeVisible();
	await expect( page ).toHaveURL( /\/plugins\.php/ );
} );
