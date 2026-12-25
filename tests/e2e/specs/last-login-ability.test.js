/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { setUpSite, logIn } = require( '../utils' );

/**
 * Asks for users who haven't logged in for 90 days, like a program that uses the REST API.
 *
 * @param {import('@playwright/test').Page} page Page of the signed-in user.
 * @return {Promise<import('@playwright/test').APIResponse>} Response.
 */
async function getInactiveUsers( page ) {
	const nonce = await page.request.get(
		'/wp-admin/admin-ajax.php?action=rest-nonce'
	);

	return page.request.get( '/', {
		params: {
			rest_route:
				'/wp-abilities/v1/abilities/wp-last-login/get-users/run',
			'input[inactive_days]': 90,
			'input[order]': 'asc',
		},
		headers: { 'X-WP-Nonce': await nonce.text() },
	} );
}

test.describe( 'Ability to get users by last login', () => {
	test( 'lists inactive users, for people who can see the list of users', async ( {
		page,
		browser,
	} ) => {
		setUpSite( {
			wpll_001d: { role: 'editor', days: 1 },
			wpll_100d: { role: 'editor', days: 100 },
			wpll_400d: { role: 'subscriber', days: 400 },
			wpll_zero: { role: 'subscriber' },
		} );

		const response = await getInactiveUsers( page );
		expect( response.status() ).toBe( 200 );
		expect( await response.json() ).toMatchObject( {
			total: 2,
			users: [
				{ username: 'wpll_400d', roles: [ 'subscriber' ] },
				{ username: 'wpll_100d', roles: [ 'editor' ] },
			],
		} );

		const editorPage = await logIn( browser, 'wpll_001d' );
		await expect(
			editorPage.getByRole( 'heading', { name: 'Profile' } )
		).toBeVisible();
		expect( ( await getInactiveUsers( editorPage ) ).status() ).toBe( 403 );
	} );
} );
