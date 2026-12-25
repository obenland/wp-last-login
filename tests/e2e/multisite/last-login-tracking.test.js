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
	requireSecondStep,
	logIn,
	getDash,
	expectRecentLogin,
} = require( '../utils' );

test.describe( 'Recording logins on a network', () => {
	test.beforeEach( () => {
		setUsers( { wpll_subscriber: { role: 'subscriber' } } );
		// The REST API can't activate Two Factor here, because it only works for the whole network.
		php( `
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			activate_plugin( 'two-factor/two-factor.php', '', true );
		` );
	} );

	test.afterEach( () => {
		php( `
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			deactivate_plugins( 'two-factor/two-factor.php' );
		` );
		setUsers( {} );
	} );

	test( 'with the Two Factor plugin, only finishing the second step records the time', async ( {
		page,
		browser,
	} ) => {
		requireSecondStep( 'wpll_subscriber' );

		const userPage = await logIn( browser, 'wpll_subscriber' );
		await expect(
			userPage.getByText( 'Are you really you?' )
		).toBeVisible();

		await page.goto( '/wp-admin/network/users.php' );
		await expect( getDash( page, 'wpll_subscriber' ) ).toBeVisible();

		await userPage.getByRole( 'button', { name: 'Yup.' } ).click();
		await expect(
			userPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();

		await page.reload();
		await expectRecentLogin( page, 'wpll_subscriber' );
	} );
} );
