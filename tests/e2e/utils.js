/**
 * External dependencies
 */
const { execFileSync } = require( 'node:child_process' );

/**
 * WordPress dependencies
 */
const { expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PASSWORD = 'Correct-Horse-Battery-Staple-1';

/** Container that runs WP-CLI, once it is known. */
let container = '';

/**
 * Runs PHP on the test site.
 *
 * Talks to the container directly, because `wp-env run` takes more than twice as long.
 *
 * @param {string} code PHP code.
 */
function php( code ) {
	container ||= execFileSync(
		'wp-env',
		[
			'run',
			'cli',
			`--config=${ process.env.E2E_WP_ENV_CONFIG || '.wp-env.json' }`,
			'hostname',
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	).trim();

	execFileSync( 'docker', [ 'exec', container, 'wp', 'eval', code ], {
		stdio: [ 'ignore', 'ignore', 'inherit' ],
	} );
}

/**
 * Prepares the test site: replaces all users other than the admin, and undoes what tests change.
 *
 * Does everything in one command, because starting WP-CLI is what takes time.
 *
 * @param {Object} users     Settings by username: `role`, and the last login as a date (`lastLogin`)
 *                           or in `days` ago. Without either, a user has no recorded login. With
 *                           `days: null`, not even the default for new users. With `secondStep`,
 *                           the Two Factor plugin is active and asks the user for a second step,
 *                           which only takes a click.
 * @param {string} [code=''] PHP code for anything else that a test needs. Runs last.
 */
function setUpSite( users, code = '' ) {
	php( `
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';

		activate_plugin( 'wp-last-login/wp-last-login.php', '', is_multisite() );
		deactivate_plugins( array(
			'two-factor/two-factor.php',
			'wp-last-login-customizations/wp-last-login-customizations.php',
		) );
		update_option( 'timezone_string', '' );
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
		delete_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale' );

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
			if ( isset( $user['lastLogin'] ) ) {
				update_user_meta( $id, 'wp-last-login', strtotime( $user['lastLogin'] ) );
			} elseif ( isset( $user['days'] ) ) {
				update_user_meta( $id, 'wp-last-login', time() - $user['days'] * DAY_IN_SECONDS );
			} elseif ( array_key_exists( 'days', $user ) ) {
				delete_user_meta( $id, 'wp-last-login' );
			}
			if ( isset( $user['secondStep'] ) ) {
				activate_plugin( 'two-factor/two-factor.php' );
				update_user_meta( $id, '_two_factor_enabled_providers', array( 'Two_Factor_Dummy' ) );
				update_user_meta( $id, '_two_factor_provider', 'Two_Factor_Dummy' );
			}
		}

		${ code }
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
	setUpSite,
	logIn,
	getRow,
	getDash,
	getUsernames,
	sortByLastLogin,
	expectRecentLogin,
};
