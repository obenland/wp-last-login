/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	setUsers,
	requireSecondStep,
	logIn,
	getDash,
	expectRecentLogin,
} = require( '../utils' );

test.describe( 'Recording logins', () => {
	test.beforeEach( () => {
		setUsers( { wpll_subscriber: { role: 'subscriber' } } );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( 'two-factor' );
		setUsers( {} );
	} );

	test( 'logging in records the time', async ( { page, browser } ) => {
		await page.goto( '/wp-admin/users.php' );
		await expect( getDash( page, 'wpll_subscriber' ) ).toBeVisible();

		const userPage = await logIn( browser, 'wpll_subscriber' );
		await expect(
			userPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();

		await page.reload();
		await expectRecentLogin( page, 'wpll_subscriber' );
	} );

	test( 'with the Two Factor plugin, only finishing the second step records the time', async ( {
		page,
		browser,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( 'two-factor' );
		requireSecondStep( 'wpll_subscriber' );

		const userPage = await logIn( browser, 'wpll_subscriber' );
		await expect(
			userPage.getByText( 'Are you really you?' )
		).toBeVisible();

		await page.goto( '/wp-admin/users.php' );
		await expect( getDash( page, 'wpll_subscriber' ) ).toBeVisible();

		await userPage.getByRole( 'button', { name: 'Yup.' } ).click();
		await expect(
			userPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();

		await page.reload();
		await expectRecentLogin( page, 'wpll_subscriber' );
	} );
} );
