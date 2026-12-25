/**
 * External dependencies
 */
const { execFileSync } = require( 'node:child_process' );

/**
 * WordPress dependencies
 */
const { expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PASSWORD = 'Correct-Horse-Battery-Staple-1';

/**
 * Runs PHP on the test site.
 *
 * @param {string} code PHP code.
 * @return {string} Its output.
 */
function php( code ) {
	return execFileSync(
		'wp-env',
		[
			'run',
			'cli',
			`--config=${ process.env.E2E_WP_ENV_CONFIG || '.wp-env.json' }`,
			...[ 'wp', 'eval', code.replace( /\s+/g, ' ' ) ],
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] }
	).trim();
}

/**
 * Replaces all users other than the admin.
 *
 * @param {Object} users Roles and days since the last login by username. Without days, a user
 *                       has no recorded login. With `null`, not even the default for new users.
 */
function setUsers( users ) {
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		foreach ( get_users( array( 'blog_id' => 0, 'login__not_in' => array( 'admin' ) ) ) as $user ) {
			is_multisite() ? wpmu_delete_user( $user->ID ) : wp_delete_user( $user->ID );
		}
		foreach ( json_decode( '${ JSON.stringify( users ) }', true ) as $login => $user ) {
			$id = wp_insert_user( array(
				'user_login' => $login,
				'user_email' => $login . '@example.test',
				'user_pass'  => '${ PASSWORD }',
				'role'       => $user['role'],
			) );
			if ( isset( $user['days'] ) ) {
				update_user_meta( $id, 'wp-last-login', time() - $user['days'] * DAY_IN_SECONDS );
			} elseif ( array_key_exists( 'days', $user ) ) {
				delete_user_meta( $id, 'wp-last-login' );
			}
		}
	` );
}

/**
 * Makes the Two Factor plugin ask a user for a second step, which only takes a click.
 *
 * @param {string} username Username.
 */
function requireSecondStep( username ) {
	php( `
		$user_id = get_user_by( 'login', '${ username }' )->ID;
		update_user_meta( $user_id, '_two_factor_enabled_providers', array( 'Two_Factor_Dummy' ) );
		update_user_meta( $user_id, '_two_factor_provider', 'Two_Factor_Dummy' );
	` );
}

/**
 * Submits the login form in a new browser session.
 *
 * @param {import('@playwright/test').Browser} browser  Browser.
 * @param {string}                             username Username.
 * @return {Promise<import('@playwright/test').Page>} The page that the form leads to.
 */
async function logIn( browser, username ) {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();

	await page.goto( '/wp-login.php?redirect_to=/wp-admin/profile.php' );
	// WordPress moves the focus after a delay, which could redirect what gets filled in.
	await expect(
		page.getByLabel( 'Username or Email Address' )
	).toBeFocused();
	await page.getByLabel( 'Username or Email Address' ).fill( username );
	await page.getByLabel( 'Password', { exact: true } ).fill( PASSWORD );
	await page.getByRole( 'button', { name: 'Log In' } ).click();

	return page;
}

/**
 * Finds a user's row in a user list.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          username Username.
 * @return {import('@playwright/test').Locator} Row.
 */
function getRow( page, username ) {
	return page
		.getByRole( 'row' )
		.filter( { has: page.getByText( username, { exact: true } ) } );
}

/**
 * Finds the usernames in a user list, in the order they are listed. Test users start with “wpll_”.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {import('@playwright/test').Locator} Usernames.
 */
function getUsernames( page ) {
	return page.getByRole( 'row' ).getByRole( 'link', { name: /^wpll_\w+$/ } );
}

/**
 * Sorts a user list by clicking the column's header, like a user would.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {string}                          order Order that the click leads to, 'asc' or 'desc'.
 */
async function sortByLastLogin( page, order ) {
	// The header appears again below the list.
	await page
		.getByRole( 'columnheader', { name: /^Last Login/ } )
		.first()
		.getByRole( 'link' )
		.click();
	await expect( page ).toHaveURL( new RegExp( `[?&]order=${ order }\\b` ) );
}

/**
 * Finds the dash that a user list shows for a user without a recorded login.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          username Username.
 * @return {import('@playwright/test').Locator} Dash.
 */
function getDash( page, username ) {
	return getRow( page, username ).getByTitle(
		'No login recorded since the plugin was activated.'
	);
}

/**
 * Expects that a user list shows a login within the last minutes.
 *
 * @param {import('@playwright/test').Page} page     Page with the user list.
 * @param {string}                          username Username.
 */
async function expectRecentLogin( page, username ) {
	const time = getRow( page, username ).locator( 'time' );

	await expect( time ).toBeVisible();
	const login = Date.parse( await time.getAttribute( 'datetime' ) );
	expect( Math.abs( Date.now() - login ) ).toBeLessThan( 5 * 60 * 1000 );
}

module.exports = {
	php,
	setUsers,
	requireSecondStep,
	logIn,
	getRow,
	getDash,
	getUsernames,
	sortByLastLogin,
	expectRecentLogin,
};
