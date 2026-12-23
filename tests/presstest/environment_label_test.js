/**
 * Area 06, Staging detection: the environment label in the admin bar, and who may confirm the
 * live site (Unit A, Asana task 1221015296311666).
 *
 * The local site's host ends in .local (PROJECT.md, Local copies), so the brief's detection
 * order makes it a local site whatever its pcf_siteurl, as long as WP_ENVIRONMENT_TYPE is unset
 * or local: these tests expect LOCAL. With WP_ENVIRONMENT_TYPE set to development the site is a
 * DEVELOPMENT site (Amendment 2026-12-10, a fourth environment, not local), so these tests would
 * fail: PressTest can't change the site's environment type, so the DEVELOPMENT pill (text,
 * colour, dropdown wording) is checked in tests/functional/06-staging-detection/environment-label.md,
 * steps 20e and 20f. The PressTest fixture can't make a PIE admin
 * (its users have @presstest.invalid addresses and no user meta), so the PIE-admin flows are in
 * tests/functional/06-staging-detection/. Needs "administrator" allowed in the site's PressTest
 * test data settings.
 *
 * Expected values from .claude/handoff/BRIEF.md (Definition of done) and the step's DESIGN.md
 * (Copy, States, Layout per breakpoint), never from running the code.
 *
 * The Tools menu link (Asana task 1221747979280256, step 1): "Confirm live site" under Tools is
 * listed only for a PIE admin on an unconfirmed production site. PressTest can make neither, so
 * here a plain administrator is checked to have no item and to be refused at both of the screen's
 * addresses with a 403 (that BRIEF.md's Definition of done, the client-admin item). The PIE-admin
 * flows are in tests/functional/06-staging-detection/confirm-live-site.md, H.
 */
const { test, expect } = require( 'presstest' );

// The confirmation screen. The brief names its admin-post action but not the screen's address:
// TEST-PLAN.md, Escalate. Change it here only when the brief says otherwise.
const CONFIRM_SCREEN = '/wp-admin/admin.php?page=pie-environment-confirm-live';
const CONFIRM_ACTION = 'pie_environment_confirm_live';
const NOT_ALLOWED = 'Sorry, you are not allowed';
// Step 1: the Tools item's label, and the address WordPress gives a Tools sub-page.
const CONFIRM_MENU_ITEM = 'Confirm live site';
const CONFIRM_SCREEN_UNDER_TOOLS = '/wp-admin/tools.php?page=pie-environment-confirm-live';

// The design's "Detected because" lines (States). Which one the local site shows depends on its
// pcf_siteurl and WP_ENVIRONMENT_TYPE; tests/functional/06-staging-detection/environment-label.md
// checks the exact one.
const DETECTED_BECAUSE = /Detected because (the site URL differs from the live URL, https?:\/\/\S+|WP_ENVIRONMENT_TYPE is set to local|the site address ends in \.(local|test) or is localhost|its address \(localhost\) is a local development address)/;

// The label is the admin bar node directly after core's site-name node (DESIGN.md, Layout).
const environmentNode = ( page ) => page.locator( '#wp-admin-bar-site-name + li' );
const pillIn = ( node ) => node.getByText( /^\s*local\s*$/i ).first();

/**
 * The LOCAL pill shows after the site name, and its dropdown says why, with nothing made safe yet
 * and nothing only a PIE admin may see.
 *
 * @param {import('@playwright/test').Page} page The page, already open.
 */
async function expectLocalLabelWithoutLiveSiteLink( page ) {
	const node = environmentNode( page );
	const pill = pillIn( node );

	await expect( pill ).toBeVisible();
	await expect( pill ).toHaveText( 'LOCAL', { useInnerText: true } );

	await pill.hover();
	await expect( node.getByText( 'Local site: safe mode is on' ) ).toBeVisible();
	await expect( node ).toContainText( DETECTED_BECAUSE );
	await expect( node.getByText( 'Nothing has been changed on this site yet.' ) ).toBeVisible();
	await expect( node.getByText( 'Made safe on this site:' ) ).toHaveCount( 0 );

	await expect( page.getByText( /This is the live site/ ) ).toHaveCount( 0 );
	await expect( page.getByText( 'Shown to PIE admins only' ) ).toHaveCount( 0 );
}

test.describe( 'The environment label', () => {
	test( 'a plain administrator sees LOCAL after the site name on the front end, without the live-site link', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );

		await page.goto( '/' );

		await expectLocalLabelWithoutLiveSiteLink( page );
	} );

	test( 'a plain administrator sees LOCAL after the site name in wp-admin, without the live-site link', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );

		await page.goto( '/wp-admin/' );

		await expectLocalLabelWithoutLiveSiteLink( page );
	} );

	test( 'a subscriber who sees the admin bar sees the label, without the live-site link', async ( { page, presstest } ) => {
		const subscriber = await presstest.createUser( { role: 'subscriber' } );
		await presstest.loginAs( page, subscriber );

		await page.goto( '/' );

		await expectLocalLabelWithoutLiveSiteLink( page );
	} );

	test( 'at 320px the pill keeps its text in the 46px bar and the dropdown stays on screen', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );
		await page.setViewportSize( { width: 320, height: 640 } );

		await page.goto( '/wp-admin/' );

		const node = environmentNode( page );
		const pill = pillIn( node );
		await expect( pill ).toBeVisible();
		await expect( pill ).toHaveText( 'LOCAL', { useInnerText: true } );
		const nodeBox = await node.boundingBox();
		expect( Math.round( nodeBox.height ) ).toBe( 46 );

		await pill.hover();
		for ( const text of [ 'Local site: safe mode is on', 'Nothing has been changed on this site yet.' ] ) {
			const line = node.getByText( text );
			await expect( line ).toBeVisible();
			const box = await line.boundingBox();
			expect( box.x ).toBeGreaterThanOrEqual( 0 );
			expect( box.x + box.width ).toBeLessThanOrEqual( 320 );
		}
	} );
} );

test.describe( 'Confirming the live site', () => {
	test( 'a plain administrator is refused the confirmation screen', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );

		await page.goto( CONFIRM_SCREEN );

		await expect( page.locator( 'body' ) ).toContainText( NOT_ALLOWED );
		await expect( page.getByRole( 'button', { name: 'Yes, this is the live site' } ) ).toHaveCount( 0 );
	} );

	test( 'a plain administrator posting the confirmation, with no nonce or a bad one, is refused', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );
		await page.goto( '/wp-admin/' );

		for ( const form of [ { action: CONFIRM_ACTION }, { action: CONFIRM_ACTION, _wpnonce: '0000000000' } ] ) {
			const response = await page.request.post( '/wp-admin/admin-post.php', { form } );
			expect( await response.text() ).toContain( NOT_ALLOWED );
		}

		await page.goto( '/wp-admin/' );
		await expect( page.getByText( 'This site is now treated as live.' ) ).toHaveCount( 0 );
		await expect( pillIn( environmentNode( page ) ) ).toBeVisible();
	} );

	test( 'a plain administrator has no "Confirm live site" item in the admin menu, and both of the screen\'s addresses get a 403', async ( { page, presstest } ) => {
		const admin = await presstest.createUser( { role: 'administrator' } );
		await presstest.loginAs( page, admin );

		await page.goto( '/wp-admin/tools.php' );

		const menu = page.getByRole( 'navigation', { name: 'Main menu' } );
		// Core's Tools submenu is open on tools.php. (Not the top "Tools" link: other plugins on a site
		// add their own links named "Tools".)
		await expect( menu.getByRole( 'link', { name: 'Available Tools', exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: CONFIRM_MENU_ITEM } ) ).toHaveCount( 0 );

		for ( const address of [ CONFIRM_SCREEN, CONFIRM_SCREEN_UNDER_TOOLS ] ) {
			const response = await page.goto( address );
			expect( response.status(), address ).toBe( 403 );
			await expect( page.locator( 'body' ) ).toContainText( NOT_ALLOWED );
			await expect( page.getByRole( 'button', { name: 'Yes, this is the live site' } ) ).toHaveCount( 0 );
		}
	} );

	test( 'a subscriber posting the confirmation is refused', async ( { page, presstest } ) => {
		const subscriber = await presstest.createUser( { role: 'subscriber' } );
		await presstest.loginAs( page, subscriber );
		await page.goto( '/' );

		const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: CONFIRM_ACTION } } );

		expect( await response.text() ).toContain( NOT_ALLOWED );
	} );
} );
