<?php
/**
 * Coverage merger.
 *
 * Combines coverage dumps, such as those from `phpunit --coverage-php`, into
 * one Clover XML report plus a text summary, and fails below 100%.
 *
 * Usage: php tests/merge-coverage.php <out.xml> <file.cov>...
 *
 * @package wp-last-login
 */

declare( strict_types = 1 );

require dirname( __DIR__ ) . '/vendor/autoload.php';

$coverage = require $argv[2];

foreach ( array_slice( $argv, 3 ) as $coverage_file ) {
	$coverage->merge( require $coverage_file );
}

( new \SebastianBergmann\CodeCoverage\Report\Clover() )->process( $coverage, $argv[1] );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text report for the terminal.
echo ( new \SebastianBergmann\CodeCoverage\Report\Text( 50, 90, true, false ) )->process( $coverage );

$uncovered = array();
foreach ( $coverage->getData()->lineCoverage() as $file => $lines ) {
	foreach ( array_keys( $lines, array(), true ) as $line ) {
		$uncovered[] = "{$file}:{$line}\n";
	}
}

if ( $uncovered ) {
	fwrite( STDERR, "No test runs these lines:\n" . implode( '', $uncovered ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI helper, WP_Filesystem isn't bootstrapped.
	exit( 1 );
}
