const { test, expect } = require( '@playwright/test' );

const setup = '/wp-admin/admin.php?page=onboarder-demo-setup';
const tools = '/wp-admin/tools.php?page=onboarder-demo';

// Each test starts from a wizard nobody has answered.
test.beforeEach( async ( { page } ) => {
	await page.goto( tools );
	await page.getByRole( 'link', { name: 'Start setup over' } ).click();
	await expect( page.getByText( 'Saved by setup: []' ) ).toBeVisible();
} );

// Steps cross-fade into each other; a screenshot waits for that to end.
const settled = ( page ) => page.evaluate( () => Promise.allSettled( document.getAnimations().map( ( animation ) => animation.finished ) ) );
const shot = async ( page, name ) => {
	await settled( page );
	await page.screenshot( { path: `test-results/screens/${ name }.png`, fullPage: true } );
};

test( 'the wizard walks from the first step to the last and saves each answer', async ( { page } ) => {
	await page.goto( setup );

	// The page is a takeover: its own top bar, no wp-admin chrome.
	await expect( page.locator( '#adminmenumain' ) ).toBeHidden();
	await expect( page.getByRole( 'link', { name: 'Exit setup' } ) ).toHaveAttribute( 'href', /tools\.php\?page=onboarder-demo/ );
	await expect( page ).toHaveTitle( /Onboarder Demo setup/ );

	const progress = page.getByRole( 'navigation', { name: 'Setup progress' } );
	await expect( progress.getByRole( 'listitem' ) ).toHaveText( [ 'Welcome', 'Style', 'Content', 'Key', 'Tips', 'Done' ] );
	await expect( progress.locator( '[aria-current="step"]' ) ).toHaveText( 'Welcome' );

	// Welcome: what the plugin says about itself, and one way on.
	await expect( page.getByRole( 'heading', { name: 'Welcome to Onboarder Demo', level: 2 } ) ).toBeVisible();
	await expect( page.getByText( 'Test fixture for tangible/wp-onboarder.' ) ).toBeVisible();
	await expect( page.locator( '.tgbl-hero__headline' ) ).toHaveText( 'A setup wizard, already built.' );
	await expect( page.locator( '.tgbl-stats dt' ) ).toHaveText( [ '5', '0', '1' ] );
	await expect( page.getByRole( 'button', { name: 'Skip this step' } ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'button', { name: 'Back' } ) ).toHaveCount( 0 );
	await shot( page, '0-welcome' );
	await page.getByRole( 'button', { name: 'Get started' } ).click();
	await expect( progress.locator( '[aria-current="step"]' ) ).toHaveText( 'Style' );

	// Option cards: pick one.
	await expect( page.getByRole( 'heading', { name: 'Choose a style', level: 2 } ) ).toBeVisible();
	await shot( page, '1-style' );
	await page.locator( '.tui-option-card', { hasText: 'Modern' } ).click();
	await expect( page.locator( '.tui-option-card.is-selected' ) ).toContainText( 'Modern' );
	await page.getByRole( 'button', { name: 'Use this style' } ).click();

	// Toggle rows, with a running total and an aside.
	await expect( page.getByRole( 'heading', { name: 'Choose what to include' } ) ).toBeVisible();
	await expect( progress.locator( '[aria-current="step"]' ) ).toHaveText( 'Content' );
	await expect( progress.getByRole( 'listitem' ).nth( 1 ) ).toContainText( 'complete' );
	await expect( page.locator( '[data-tgbl-estimate]' ) ).toHaveText( '134' );
	await page.getByRole( 'checkbox', { name: /Courses/ } ).check();
	await expect( page.locator( '[data-tgbl-estimate]' ) ).toHaveText( '140' );
	await shot( page, '2-content' );
	await page.getByRole( 'button', { name: 'Continue' } ).click();

	// A handler that refuses with a reason keeps the step open and says why.
	await expect( page.getByRole( 'heading', { name: 'Add a key' } ) ).toBeVisible();
	await page.getByRole( 'textbox', { name: 'Key' } ).fill( 'wrong' );
	await page.getByRole( 'textbox', { name: 'Key' } ).press( 'Enter' );
	await expect( page.getByRole( 'alert' ) ).toHaveText( 'That key was refused. Demo keys start with "demo-".' );
	await expect( page.getByRole( 'heading', { name: 'Add a key' } ) ).toBeVisible();
	await shot( page, '3-key-refused' );
	await page.getByRole( 'button', { name: 'Skip this step' } ).click();

	// Answer buttons in the footer, and no skip.
	await expect( page.getByRole( 'heading', { name: 'Show tips in the editor?' } ) ).toBeVisible();
	await expect( page.getByRole( 'button', { name: 'Skip this step' } ) ).toHaveCount( 0 );
	await expect( progress.getByRole( 'listitem' ).nth( 3 ) ).toContainText( 'skipped' );
	await shot( page, '4-tips' );
	await page.getByRole( 'button', { name: 'Show tips' } ).click();

	// Done, then out to where the step sends us.
	await expect( page.getByRole( 'heading', { name: 'Demo is ready' } ) ).toBeVisible();
	await expect( page.getByText( 'Everything here can be changed later.' ) ).toBeVisible();
	await expect( page.getByRole( 'link', { name: /Writing a setup step/ } ) ).toHaveAttribute( 'target', '_blank' );
	await shot( page, '5-done' );
	await page.getByRole( 'button', { name: 'Finish setup' } ).click();
	await expect( page ).toHaveURL( /tools\.php\?page=onboarder-demo/ );
	await expect( page.getByText( 'Saved by setup: {"style":"modern","content":["posts","pages","courses"],"tips":"yes"}' ) ).toBeVisible();

	// A return visit has nothing left to ask.
	await page.goto( setup );
	await expect( page.getByRole( 'heading', { name: 'Nothing left to ask.' } ) ).toBeVisible();
	await shot( page, '6-nothing-left' );
} );

test( 'Back reopens the step before, with its answer still chosen', async ( { page } ) => {
	await page.goto( setup );
	await page.getByRole( 'button', { name: 'Get started' } ).click();
	await page.locator( '.tui-option-card', { hasText: 'Modern' } ).click();
	await page.getByRole( 'button', { name: 'Use this style' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Choose what to include' } ) ).toBeVisible();

	await page.getByRole( 'button', { name: 'Back' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Choose a style' } ) ).toBeVisible();
	await expect( page.getByRole( 'radio', { name: /Modern/ } ) ).toBeChecked();
} );

test( 'the wizard works from the keyboard alone', async ( { page } ) => {
	await page.goto( setup );
	await page.getByRole( 'button', { name: 'Get started' } ).click();
	// Into the radio group, down to the second card, Enter to continue.
	await page.getByRole( 'radio', { name: /Classic/ } ).focus();
	await page.keyboard.press( 'ArrowDown' );
	await expect( page.getByRole( 'radio', { name: /Modern/ } ) ).toBeChecked();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByRole( 'heading', { name: 'Choose what to include' } ) ).toBeVisible();
} );
