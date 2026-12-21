const { test, expect } = require( '@playwright/test' );

// Proves the consumer wiring end to end: the fixture plugin activates, the Jetpack
// autoloader finds the package in jetpack_vendor/, and a wp-admin page renders from it.
test( 'the demo plugin loads the onboarder from jetpack_vendor', async ( { page } ) => {
	await page.goto( '/wp-admin/tools.php?page=onboarder-demo' );
	await expect( page.getByRole( 'heading', { name: 'Onboarder Demo', level: 1 } ) ).toBeVisible();
	await expect( page.getByText( 'Onboarder loaded. Storage schema: 1' ) ).toBeVisible();
} );
