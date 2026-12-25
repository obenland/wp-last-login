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
	getRow,
	getDash,
	expectRecentLogin,
} = require( '../utils' );

test.describe( 'Users › Last Login column', () => {
	test.beforeEach( () => {
		setUsers( {
			wpll_logged_in: { role: 'subscriber', days: 1 },
			wpll_never: { role: 'subscriber' },
		} );
		php( `
			update_user_meta( get_user_by( 'login', 'wpll_logged_in' )->ID, 'wp-last-login', strtotime( '2023-11-14T22:13:20Z' ) );
		` );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( 'wp-last-login-customizations' );
		setUsers( {} );
		php( `
			update_option( 'timezone_string', '' );
			update_option( 'date_format', 'F j, Y' );
			update_option( 'time_format', 'g:i a' );
			delete_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale' );
		` );
	} );

	test( 'shows the date, and the time on hover, in the site’s timezone and formats', async ( {
		page,
	} ) => {
		php( `
			update_option( 'timezone_string', 'Asia/Tokyo' );
			update_option( 'date_format', 'd.m.Y' );
			update_option( 'time_format', 'H:i' );
		` );

		await page.goto( '/wp-admin/users.php' );

		await expect(
			getRow( page, 'wpll_logged_in' ).getByText( '15.11.2023' )
		).toHaveAttribute( 'title', '07:13' );
	} );

	test( 'explains the dash for users without a recorded login', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/users.php' );

		await expect( getDash( page, 'wpll_never' ) ).toHaveText( '—' );
	} );

	test( 'appears in the user’s language', async ( { page } ) => {
		php( `
			update_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale', 'de_DE' );
		` );

		await page.goto( '/wp-admin/users.php' );

		await expect(
			page.getByRole( 'columnheader', { name: /^Letzter Login/ } ).first()
		).toBeVisible();
	} );

	test( 'filters change the date format and the dash', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( 'wp-last-login-customizations' );

		await page.goto( '/wp-admin/users.php' );

		await expect(
			getRow( page, 'wpll_logged_in' ).getByText( '2023-11-14 22:13' )
		).toBeVisible();
		await expect(
			getRow( page, 'wpll_never' ).getByText(
				'(No logins since October 9, 2026)'
			)
		).toBeVisible();
	} );

	test( 'a filter hides last logins from users who aren’t admins, but still records theirs', async ( {
		page,
		browser,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( 'wp-last-login-customizations' );
		php( `
			get_user_by( 'login', 'wpll_never' )->add_cap( 'list_users' );
		` );

		const userPage = await logIn( browser, 'wpll_never' );
		await expect(
			userPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();
		await userPage.goto( '/wp-admin/users.php' );

		await expect( getRow( userPage, 'wpll_logged_in' ) ).toBeVisible();
		await expect(
			userPage.getByRole( 'columnheader', { name: /^Last Login/ } )
		).toHaveCount( 0 );
		await expect(
			userPage.getByLabel( 'Filter by last login' )
		).toHaveCount( 0 );

		await page.goto( '/wp-admin/users.php' );
		await expect( page.getByLabel( 'Filter by last login' ) ).toBeVisible();
		await expectRecentLogin( page, 'wpll_never' );
	} );
} );
