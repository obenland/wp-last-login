/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	setUsers,
	getRow,
	getDash,
	getUsernames,
	sortByLastLogin,
} = require( '../utils' );

test.describe( 'Network Admin › user lists', () => {
	test.beforeEach( () => {
		setUsers( {
			wpll_x_older: { role: 'editor', days: 400 },
			wpll_x_recent: { role: 'editor', days: 1 },
			wpll_y_old: { role: 'editor', days: 100 },
			wpll_y_zero: { role: 'subscriber' },
			wpll_z_no_meta: { role: 'subscriber', days: null },
		} );
	} );

	test.afterEach( () => {
		setUsers( {} );
	} );

	test( 'the network’s users can be sorted by last login', async ( {
		page,
	} ) => {
		const never = /^wpll_(y_zero|z_no_meta)$/;

		await page.goto( '/wp-admin/network/users.php' );
		await expect( getDash( page, 'wpll_y_zero' ) ).toBeVisible();
		await expect(
			getRow( page, 'wpll_x_recent' ).locator( 'time' )
		).toBeVisible();

		await sortByLastLogin( page, 'asc' );
		await expect( getUsernames( page ) ).toHaveText( [
			never,
			never,
			'wpll_x_older',
			'wpll_y_old',
			'wpll_x_recent',
		] );

		await sortByLastLogin( page, 'desc' );
		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_x_recent',
			'wpll_y_old',
			'wpll_x_older',
			never,
			never,
		] );
	} );

	test( 'the network’s users can be searched, then filtered by last login', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/network/users.php' );
		await page.getByRole( 'searchbox' ).fill( 'wpll_x' );
		await page.getByRole( 'button', { name: 'Search Users' } ).click();
		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_x_older',
			'wpll_x_recent',
		] );

		await page
			.getByRole( 'link', { name: 'Last login 90+ days ago' } )
			.click();

		await expect( getUsernames( page ) ).toHaveText( [ 'wpll_x_older' ] );
		await expect(
			page.getByRole( 'link', { name: 'Last login 90+ days ago' } )
		).toHaveAttribute( 'aria-current', 'page' );
	} );

	test( 'the users of one site show their last login and can be filtered by it', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/network/site-users.php?id=1' );
		await expect( getDash( page, 'wpll_y_zero' ) ).toBeVisible();
		await expect(
			getRow( page, 'wpll_x_recent' ).locator( 'time' )
		).toBeVisible();

		await page.getByRole( 'link', { name: 'No recorded login' } ).click();

		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_y_zero',
			'wpll_z_no_meta',
		] );
		await expect( page ).toHaveURL( /\/network\/site-users\.php\?id=1&/ );
	} );
} );
