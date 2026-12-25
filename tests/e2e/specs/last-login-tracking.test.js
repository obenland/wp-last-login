/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { setUpSite, logIn, getDash, expectRecentLogin } = require( '../utils' );

test.describe( 'Recording logins', () => {
	test( 'logging in records the time', async ( { page, browser } ) => {
		setUpSite( { wpll_subscriber: { role: 'subscriber' } } );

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
	} ) => {
		setUpSite( {
			wpll_subscriber: { role: 'subscriber', secondStep: true },
		} );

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
