/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { php, setUsers, getRow, getDash } = require( '../utils' );

test.describe( 'Plugins › stored logins', () => {
	test.beforeEach( () => {
		setUsers( { wpll_subscriber: { role: 'subscriber', days: 0 } } );
		php( `
			update_user_meta( get_user_by( 'login', 'wpll_subscriber' )->ID, 'wp-last-login', strtotime( '2023-11-14T12:00:00Z' ) );
		` );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'wp-last-login' );
		setUsers( {} );
	} );

	test( 'survive deactivating and reactivating the plugin', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/plugins.php' );
		await page
			.getByRole( 'link', {
				name: 'Deactivate WP Last Login',
				exact: true,
			} )
			.click();
		await expect( page.getByText( 'Plugin deactivated.' ) ).toBeVisible();
		await page
			.getByRole( 'link', {
				name: 'Activate WP Last Login',
				exact: true,
			} )
			.click();
		await expect( page.getByText( 'Plugin activated.' ) ).toBeVisible();

		await page.goto( '/wp-admin/users.php' );
		await expect(
			getRow( page, 'wpll_subscriber' ).getByText( 'November 14, 2023' )
		).toBeVisible();
	} );

	test( 'are removed when the plugin is deleted', async ( { page } ) => {
		// Deletes a copy, because the plugin's own folder on the test site is this repository.
		php( `
			$copy = WP_PLUGIN_DIR . '/wp-last-login-copy';
			wp_mkdir_p( $copy );
			copy( WP_PLUGIN_DIR . '/wp-last-login/uninstall.php', $copy . '/uninstall.php' );
			file_put_contents( $copy . '/wp-last-login.php', str_replace(
				'Plugin Name: WP Last Login',
				'Plugin Name: Copy of WP Last Login',
				file_get_contents( WP_PLUGIN_DIR . '/wp-last-login/wp-last-login.php' )
			) );
		` );

		await page.goto( '/wp-admin/plugins.php' );
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await page
			.getByRole( 'link', { name: 'Delete Copy of WP Last Login' } )
			.click();
		await expect(
			page.getByText( 'was successfully deleted' )
		).toBeVisible();

		await page.goto( '/wp-admin/users.php' );
		await expect( getDash( page, 'wpll_subscriber' ) ).toBeVisible();
	} );
} );

test( 'opening the plugin file directly shows nothing', async ( {
	request,
} ) => {
	const response = await request.get(
		'/wp-content/plugins/wp-last-login/wp-last-login.php'
	);

	expect( response.status() ).toBe( 200 );
	expect( await response.text() ).toBe( '' );
} );
