/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { setUsers, getUsernames, sortByLastLogin } = require( '../utils' );

/**
 * Filters the Users screen by last login.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          option Option to select.
 */
async function filterByLastLogin( page, option ) {
	await page.getByLabel( 'Filter by last login' ).selectOption( option );
	await page.getByRole( 'button', { name: 'Filter' } ).click();
	await expect( page ).toHaveURL( /[?&]wpll_last_login=\w/ );
}

test.describe( 'Users › filter by last login', () => {
	test.afterEach( () => {
		setUsers( {} );
	} );

	test( 'lists users by how long ago they logged in, or without a recorded login', async ( {
		page,
	} ) => {
		setUsers( {
			wpll_001d: { role: 'subscriber', days: 1 },
			wpll_045d: { role: 'subscriber', days: 45 },
			wpll_100d: { role: 'subscriber', days: 100 },
			wpll_200d: { role: 'subscriber', days: 200 },
			wpll_400d: { role: 'subscriber', days: 400 },
			wpll_no_meta: { role: 'subscriber', days: null },
			wpll_zero: { role: 'subscriber' },
		} );
		await page.goto( '/wp-admin/users.php' );

		for ( const [ option, usernames ] of [
			[
				'Last login 30+ days ago',
				[ 'wpll_045d', 'wpll_100d', 'wpll_200d', 'wpll_400d' ],
			],
			[
				'Last login 90+ days ago',
				[ 'wpll_100d', 'wpll_200d', 'wpll_400d' ],
			],
			[ 'Last login 180+ days ago', [ 'wpll_200d', 'wpll_400d' ] ],
			[ 'Last login 365+ days ago', [ 'wpll_400d' ] ],
			[ 'No recorded login', [ 'wpll_no_meta', 'wpll_zero' ] ],
		] ) {
			await filterByLastLogin( page, option );
			await expect( getUsernames( page ) ).toHaveText( usernames );
			await expect(
				page
					.getByLabel( 'Filter by last login' )
					.getByRole( 'option', { selected: true } )
			).toHaveText( option );
		}
	} );

	test( 'combines with a role, a search, and sorting', async ( { page } ) => {
		setUsers( {
			wpll_x_older: { role: 'editor', days: 400 },
			wpll_x_old: { role: 'editor', days: 100 },
			wpll_x_recent: { role: 'editor', days: 1 },
			wpll_x_subscriber: { role: 'subscriber', days: 100 },
			wpll_y_old: { role: 'editor', days: 100 },
		} );

		await page.goto( '/wp-admin/users.php' );
		await page.getByRole( 'link', { name: /^Editor \(/ } ).click();
		await expect( page ).toHaveURL( /[?&]role=editor/ );
		await sortByLastLogin( page, 'asc' );
		await page.getByRole( 'searchbox' ).fill( 'wpll_x' );
		await filterByLastLogin( page, 'Last login 90+ days ago' );

		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_x_older',
			'wpll_x_old',
		] );
	} );

	test( 'the button doesn’t run a selected bulk action', async ( {
		page,
	} ) => {
		setUsers( { wpll_subscriber: { role: 'subscriber' } } );

		await page.goto( '/wp-admin/users.php' );
		await page
			.getByRole( 'checkbox', { name: 'Select wpll_subscriber' } )
			.check();
		await page
			.getByLabel( 'Select bulk action' )
			.first()
			.selectOption( 'Delete' );
		await filterByLastLogin( page, 'No recorded login' );

		await expect(
			page.getByRole( 'heading', { name: 'Users', exact: true } )
		).toBeVisible();
		await expect( getUsernames( page ) ).toHaveText( [
			'wpll_subscriber',
		] );
	} );
} );
