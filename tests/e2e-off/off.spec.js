const { test, expect } = require( '@playwright/test' );

// This site has define( 'TANGIBLE_ONBOARDER_DISABLE', true ) in wp-config.php. The demo plugin
// still registers a wizard with four steps to ask; the onboarder adds nothing for it.

test( 'the plugin itself still works', async ( { page } ) => {
	await page.goto( '/wp-admin/tools.php?page=onboarder-demo' );
	await expect( page.getByRole( 'heading', { name: 'Onboarder Demo', level: 1 } ) ).toBeVisible();
} );

test( 'there is no setup page', async ( { page } ) => {
	const response = await page.goto( '/wp-admin/admin.php?page=onboarder-demo-setup' );
	// WordPress refuses a page nobody registered; which refusal depends on its version.
	expect( response.status() ).toBeGreaterThanOrEqual( 400 );
	await expect( page.getByRole( 'link', { name: 'Exit setup' } ) ).toHaveCount( 0 );
} );

test( 'no notice asks anyone to finish setup', async ( { page } ) => {
	await page.goto( '/wp-admin/' );
	await expect( page.getByRole( 'heading', { name: 'Dashboard', level: 1 } ) ).toBeVisible();
	await expect( page.getByText( 'Continue setup' ) ).toHaveCount( 0 );
} );

test( 'the Plugins screen has no Setup link, and activating sends nobody to setup', async ( { page } ) => {
	await page.goto( '/wp-admin/plugins.php' );
	const row = page.locator( 'tr[data-slug="onboarder-demo"]' );
	await expect( row.getByRole( 'link', { name: /^Setup/ } ) ).toHaveCount( 0 );

	await row.getByRole( 'link', { name: 'Deactivate' } ).click();
	await page.locator( 'tr[data-slug="onboarder-demo"]' ).getByRole( 'link', { name: 'Activate' } ).click();
	// WordPress takes its own activate=true off the address once the page loads, so the message is the evidence.
	await expect( page.getByText( 'Plugin activated.' ) ).toBeVisible();
	await expect( page ).toHaveURL( /\/plugins\.php/ );
} );
