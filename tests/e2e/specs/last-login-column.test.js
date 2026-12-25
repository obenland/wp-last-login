/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	setUpSite,
	logIn,
	getRow,
	getDash,
	expectRecentLogin,
} = require( '../utils' );

/** Users on the test site. */
const USERS = {
	wpll_logged_in: { role: 'subscriber', lastLogin: '2023-11-14T22:13:20Z' },
	wpll_never: { role: 'subscriber' },
};
/** Turns on the filter examples from the readme. */
const CUSTOMIZE = `
	activate_plugin( 'wp-last-login-customizations/wp-last-login-customizations.php' );
`;

test.describe( 'Users › Last Login column', () => {
	test( 'shows the date, and the time on hover, in the site’s timezone and formats', async ( {
		page,
	} ) => {
		setUpSite(
			USERS,
			`
				update_option( 'timezone_string', 'Asia/Tokyo' );
				update_option( 'date_format', 'd.m.Y' );
				update_option( 'time_format', 'H:i' );
			`
		);

		await page.goto( '/wp-admin/users.php' );

		await expect(
			getRow( page, 'wpll_logged_in' ).getByText( '15.11.2023' )
		).toHaveAttribute( 'title', '07:13' );
	} );

	test( 'explains the dash for users without a recorded login', async ( {
		page,
	} ) => {
		setUpSite( USERS );

		await page.goto( '/wp-admin/users.php' );

		await expect( getDash( page, 'wpll_never' ) ).toHaveText( '—' );
	} );

	test( 'appears in the user’s language', async ( { page } ) => {
		setUpSite(
			USERS,
			`update_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale', 'de_DE' );`
		);

		await page.goto( '/wp-admin/users.php' );

		await expect(
			page.getByRole( 'columnheader', { name: /^Letzter Login/ } ).first()
		).toBeVisible();
	} );

	test( 'filters change the date format and the dash', async ( { page } ) => {
		setUpSite( USERS, CUSTOMIZE );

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
	} ) => {
		setUpSite(
			USERS,
			`
				${ CUSTOMIZE }
				get_user_by( 'login', 'wpll_never' )->add_cap( 'list_users' );
			`
		);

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
