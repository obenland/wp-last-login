<?php
/**
 * PHPUnit bootstrap file for setting up WordPress testing.
 *
 * @package wp-last-login
 */

define( 'TESTS_PLUGIN_DIR', dirname( __DIR__ ) );

// Determine correct location for plugins directory to use.
if ( false !== getenv( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', getenv( 'WP_PLUGIN_DIR' ) );
} else {
	define( 'WP_PLUGIN_DIR', dirname( TESTS_PLUGIN_DIR ) );
}

// Load Composer dependencies if applicable.
if ( file_exists( TESTS_PLUGIN_DIR . '/vendor/autoload.php' ) ) {
	require_once TESTS_PLUGIN_DIR . '/vendor/autoload.php';
}

// Detect where to load the WordPress tests environment from.
if ( false !== getenv( 'WP_TESTS_DIR' ) ) {
	$_tests_dir = getenv( 'WP_TESTS_DIR' );
} elseif ( false !== getenv( 'WP_DEVELOP_DIR' ) ) {
	$_tests_dir = getenv( 'WP_DEVELOP_DIR' ) . '/tests/phpunit';
} elseif ( file_exists( TESTS_PLUGIN_DIR . '/../../../../tests/phpunit/includes/functions.php' ) ) {
	$_tests_dir = TESTS_PLUGIN_DIR . '/../../../../tests/phpunit';
} else { // Fallback.
	$_tests_dir = '/tmp/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test suite at {$_tests_dir}. Set WP_TESTS_DIR or WP_DEVELOP_DIR, or run tests via `npm run test-php`.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI helper, WP_Filesystem isn't bootstrapped.
	exit( 1 );
}

// Force plugin to be active.
$GLOBALS['wp_tests_options'] = array(
	'active_plugins' => array( basename( TESTS_PLUGIN_DIR ) . '/wp-last-login.php' ),
);

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually loads the plugin under test into the WP test harness.
 */
function _manually_load_plugin() {
	require dirname( __DIR__ ) . '/wp-last-login.php';

	// The plugin's ability is in one of WordPress's own categories, which the test suite leaves out.
	remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

$_coverage_file = getenv( 'BOOTSTRAP_COVERAGE' );

// PHPUnit only counts lines that run during a test, so count those that run while WordPress loads here.
if ( $_coverage_file ) {
	$_filter = new \SebastianBergmann\CodeCoverage\Filter();
	$_filter->includeFile( TESTS_PLUGIN_DIR . '/wp-last-login.php' );

	$_coverage = new \SebastianBergmann\CodeCoverage\CodeCoverage(
		( new \SebastianBergmann\CodeCoverage\Driver\Selector() )->forLineCoverage( $_filter ),
		$_filter
	);
	$_coverage->start( 'bootstrap' );
}

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';

if ( $_coverage_file ) {
	$_coverage->stop();
	( new \SebastianBergmann\CodeCoverage\Report\PHP() )->process( $_coverage, $_coverage_file );
}
