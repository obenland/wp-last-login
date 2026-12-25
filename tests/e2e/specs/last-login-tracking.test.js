/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	php,
	setUsers,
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

	test( 'confirming the second factor of the Two Factor plugin records the time', async ( {
		page,
		browser,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( 'two-factor' );
		php( `
			$user_id = get_user_by( 'login', 'wpll_subscriber' )->ID;
			update_user_meta( $user_id, '_two_factor_enabled_providers', array( 'Two_Factor_Dummy' ) );
			update_user_meta( $user_id, '_two_factor_provider', 'Two_Factor_Dummy' );
		` );

		const userPage = await logIn( browser, 'wpll_subscriber' );
		await expect(
			userPage.getByText( 'Are you really you?' )
		).toBeVisible();

		// Only what happens from here on counts for this test.
		php( `
			update_user_meta( get_user_by( 'login', 'wpll_subscriber' )->ID, 'wp-last-login', 0 );
		` );
		await userPage.getByRole( 'button', { name: 'Yup.' } ).click();
		await expect(
			userPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();

		await page.goto( '/wp-admin/users.php' );
		await expectRecentLogin( page, 'wpll_subscriber' );
	} );
} );
