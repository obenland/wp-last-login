/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { setUsers, getUsernames, sortByLastLogin } = require( '../utils' );

test.describe( 'Users › sort by Last Login', () => {
	test.beforeEach( () => {
		// Users without a meta row used to go missing from the sorted list, see #4.
		setUsers( {
			wpll_a_older: { role: 'subscriber', days: 100 },
			wpll_b_no_meta: { role: 'subscriber', days: null },
			wpll_c_recent: { role: 'subscriber', days: 1 },
			wpll_d_zero: { role: 'subscriber' },
		} );
	} );

	test.afterEach( () => {
		setUsers( {} );
	} );

	test( 'clicking the column header sorts everyone, in both directions', async ( {
		page,
	} ) => {
		const never = /^wpll_(b_no_meta|d_zero)$/;

		await page.goto( '/wp-admin/users.php' );

		await sortByLastLogin( page, 'asc' );
		await expect( getUsernames( page ) ).toHaveText( [
			never,
			never,
			'wpll_a_older',
			'wpll_c_recent',
		] );

		await sortByLastLogin( page, 'desc' );
		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_c_recent',
			'wpll_a_older',
			never,
			never,
		] );
	} );
} );
