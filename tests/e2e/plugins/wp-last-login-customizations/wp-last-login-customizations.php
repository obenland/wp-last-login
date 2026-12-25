<?php
/**
 * Plugin Name: WP Last Login Customizations
 * Description: The filter examples from the readme's FAQ, for the e2e tests.
 *
 * @package wp-last-login
 */

declare( strict_types = 1 );

add_filter(
	'wpll_date_format',
	static function (): string {
		return 'Y-m-d H:i';
	}
);

add_filter(
	'wpll_no_login_output',
	static function (): string {
		return '(No logins since October 9, 2026)';
	}
);

add_filter(
	'wpll_current_user_can',
	static function (): bool {
		return current_user_can( 'manage_options' );
	}
);
