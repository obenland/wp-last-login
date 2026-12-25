<?php
/**
 * Opens the plugin file without WordPress and fails unless it stops right away.
 *
 * PHPUnit can't do this, since WordPress is always loaded there.
 *
 * Usage: XDEBUG_MODE=coverage php tests/direct-access.php <out.cov>
 *
 * @package wp-last-login
 */

declare( strict_types = 1 );

require dirname( __DIR__ ) . '/vendor/autoload.php';

$filter = new \SebastianBergmann\CodeCoverage\Filter();
$filter->includeFile( dirname( __DIR__ ) . '/wp-last-login.php' );

$coverage = new \SebastianBergmann\CodeCoverage\CodeCoverage(
	( new \SebastianBergmann\CodeCoverage\Driver\Selector() )->forLineCoverage( $filter ),
	$filter
);
$coverage->start( 'direct-access' );

register_shutdown_function(
	static function () use ( $coverage, $argv ): void {
		$coverage->stop();
		( new \SebastianBergmann\CodeCoverage\Report\PHP() )->process( $coverage, $argv[1] );
	}
);

require dirname( __DIR__ ) . '/wp-last-login.php';

fwrite( STDERR, "The plugin file kept running without WordPress.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WordPress isn't loaded.
exit( 1 );
