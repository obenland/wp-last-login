/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Users › filter by last login', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'wp-last-login' );
		await requestUtils.deleteAllUsers();

		// New users have no recorded login, unlike the admin running the tests.
		for ( const [ username, role ] of [
			[ 'wpll_e2e_editor', 'editor' ],
			[ 'wpll_e2e_subscriber', 'subscriber' ],
		] ) {
			await requestUtils.createUser( {
				username,
				email: `${ username }@example.test`,
				password: 'password',
				roles: [ role ],
			} );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllUsers();
	} );

	test( 'keeps the role and sort order when filtering', async ( {
		page,
	} ) => {
		const users = page.locator( '#the-list tr .column-username strong a' );

		await page.goto(
			'/wp-admin/users.php?role=editor&orderby=wp-last-login&order=desc'
		);
		await page
			.getByLabel( 'Filter by last login' )
			.selectOption( 'No recorded login' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();

		await expect( users ).toHaveText( [ 'wpll_e2e_editor' ] );
		await expect( page.getByLabel( 'Filter by last login' ) ).toHaveValue(
			'none'
		);
		expect( page.url() ).toContain( 'orderby=wp-last-login' );

		await page
			.getByLabel( 'Filter by last login' )
			.selectOption( 'Last login 30+ days ago' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();

		await expect( users ).toHaveCount( 0 );
	} );
} );
