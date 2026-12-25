<?php
/**
 * Plugin Name: WP Last Login
 * Plugin URI:  http://en.wp.obenland.it/wp-last-login/#utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-last-login
 * Description: Displays the date of the last login in user lists.
 * Version:     10
 * Author:      Konstantin Obenland
 * Author URI:  http://en.wp.obenland.it/#utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-last-login
 * Text Domain: wp-last-login
 * Domain Path: /lang
 * License:     GPLv2 or later
 *
 * @package wp-last-login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the plugin's translated strings.
 */
function wpll_load_textdomain() {
	load_plugin_textdomain( 'wp-last-login', false, 'wp-last-login/lang' );
}
add_action( 'init', 'wpll_load_textdomain' );

/**
 * Update the login timestamp.
 *
 * @param string $user_login The user's login name.
 */
function wpll_wp_login( $user_login ) {
	$user = get_user_by( 'login', $user_login );

	// The Two Factor plugin is about to ask for the second step, see wpll_two_factor_user_authenticated().
	if ( has_action( 'wp_login', array( 'Two_Factor_Core', 'wp_login' ) ) && Two_Factor_Core::is_user_using_two_factor( $user->ID ) ) {
		return;
	}

	update_user_meta( $user->ID, 'wp-last-login', time() );
}
add_action( 'wp_login', 'wpll_wp_login' );

/**
 * Update the login timestamp for two-factor authentication.
 *
 * The Two Factor plugin asks for the second step during the wp_login hook and
 * ends the request there, before or after the above callback depending on its
 * version. The user is only logged in once this callback is fired.
 *
 * @param WP_User $user The user object.
 */
function wpll_two_factor_user_authenticated( $user ) {
	update_user_meta( $user->ID, 'wp-last-login', time() );
}
add_action( 'two_factor_user_authenticated', 'wpll_two_factor_user_authenticated' );

/**
 * Set default data for new users.
 *
 * @param int $user_id The user ID.
 */
function wpll_user_register( $user_id ) {
	update_user_meta( $user_id, 'wp-last-login', 0 );
}
add_action( 'user_register', 'wpll_user_register' );

/**
 * Adds the last login column to the network admin user list.
 *
 * @param array $cols The default columns.
 * @return array
 */
function wpll_add_column( $cols ) {
	/**
	 * Filters whether the current user can see and sort by last logins.
	 *
	 * Callbacks can be added from must-use plugins, plugins, and themes.
	 *
	 * Example:
	 *
	 * function prefix_wpll_visibility() {
	 *     return current_user_can( 'manage_options' ); // Only for Admins
	 * }
	 * add_filter( 'wpll_current_user_can', 'prefix_wpll_visibility' );
	 *
	 * @param bool $can_see Whether the current user can see last logins. Default: true.
	 */
	if ( ! apply_filters( 'wpll_current_user_can', true ) ) {
		return $cols;
	}

	$cols['wp-last-login'] = __( 'Last Login', 'wp-last-login' );

	return $cols;
}
add_filter( 'manage_site-users-network_columns', 'wpll_add_column', 1 );
add_filter( 'manage_users_columns', 'wpll_add_column', 1 );
add_filter( 'wpmu_users_columns', 'wpll_add_column', 1 );

/**
 * Defines the width of the column.
 */
function wpll_column_style() {
	echo '<style>.column-wp-last-login { width: 14%; }</style>';
}
add_filter( 'admin_print_styles-users.php', 'wpll_column_style' );
add_filter( 'admin_print_styles-site-users.php', 'wpll_column_style' );

/**
 * Adds the last login column to the network admin user list.
 *
 * @param string $value       Value of the custom column.
 * @param string $column_name The name of the column.
 * @param int    $user_id     The user's id.
 * @return string
 */
function wpll_manage_users_custom_column( $value, $column_name, $user_id ) {
	if ( 'wp-last-login' !== $column_name ) {
		return $value;
	}

	$last_login = (int) get_user_meta( $user_id, 'wp-last-login', true );

	if ( $last_login ) {
		/**
		 * Date format to use with last login date.
		 *
		 * @param string $format Date format. Default: `date_format` option value.
		 */
		$format = apply_filters( 'wpll_date_format', get_option( 'date_format' ) );

		return sprintf(
			'<time title="%1$s" datetime="%2$s">%3$s</time>',
			esc_attr( wp_date( get_option( 'time_format' ), $last_login ) ),
			esc_attr( gmdate( 'c', $last_login ) ),
			esc_html( wp_date( $format, $last_login ) )
		);
	}

	$tooltip = __( 'No login recorded since the plugin was activated.', 'wp-last-login' );
	$value   = sprintf(
		'<span title="%1$s" aria-label="%1$s">%2$s</span>',
		esc_attr( $tooltip ),
		esc_html_x( '—', 'no last login recorded', 'wp-last-login' )
	);

	/**
	 * Filters the column output for users without a recorded login.
	 *
	 * The value is already-escaped HTML; callbacks returning custom
	 * markup are responsible for escaping it.
	 *
	 * @since 9
	 *
	 * @param string $value   Placeholder markup. Default: an em-dash with an explanatory tooltip.
	 * @param int    $user_id The user's ID.
	 */
	return apply_filters( 'wpll_no_login_output', $value, $user_id );
}
add_filter( 'manage_users_custom_column', 'wpll_manage_users_custom_column', 10, 3 );

/**
 * Register the column as sortable.
 *
 * @param array $columns User table columns.
 * @return array
 */
function wpll_add_sortable( $columns ) {
	$columns['wp-last-login'] = 'wp-last-login';

	return $columns;
}
add_filter( 'manage_users_sortable_columns', 'wpll_add_sortable' );
add_filter( 'manage_users-network_sortable_columns', 'wpll_add_sortable' );

/**
 * Handle ordering by last login.
 *
 * @param WP_User_Query $user_query Request arguments.
 * @return WP_User_Query
 */
function wpll_pre_get_users( $user_query ) {
	if ( isset( $user_query->query_vars['orderby'] ) && 'wp-last-login' === $user_query->query_vars['orderby'] ) {
		/** This filter is documented in wp-last-login.php */
		if ( ! apply_filters( 'wpll_current_user_can', true ) ) {
			return $user_query;
		}

		/*
		 * EXISTS OR NOT EXISTS forces a LEFT JOIN against usermeta so users
		 * without a `wp-last-login` row still appear in the result set. A
		 * plain `meta_key` arg INNER-JOINs and silently drops them — see #4.
		 */
		$last_login_clause = array(
			'relation' => 'OR',
			array(
				'key'     => 'wp-last-login',
				'compare' => 'EXISTS',
			),
			array(
				'key'     => 'wp-last-login',
				'compare' => 'NOT EXISTS',
			),
		);

		/*
		 * Preserve any meta_query a prior pre_get_users callback already
		 * set so we don't clobber upstream filters.
		 */
		$existing   = isset( $user_query->query_vars['meta_query'] ) ? $user_query->query_vars['meta_query'] : array();
		$meta_query = empty( $existing ) ? $last_login_clause : array(
			'relation' => 'AND',
			$existing,
			$last_login_clause,
		);

		$user_query->query_vars = array_merge(
			$user_query->query_vars,
			array(
				'meta_query' => $meta_query, //phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'orderby'    => 'meta_value_num',
			)
		);
	}

	return $user_query;
}
add_filter( 'pre_get_users', 'wpll_pre_get_users' );

/**
 * Returns the options for filtering users by last login.
 *
 * @since 10
 *
 * @return array Labels keyed by option value. Empty if the current user can't see last logins.
 */
function wpll_get_login_filters() {
	/** This filter is documented in wp-last-login.php */
	if ( ! apply_filters( 'wpll_current_user_can', true ) ) {
		return array();
	}

	$filters = array();
	foreach ( array( 30, 90, 180, 365 ) as $days ) {
		/* translators: %s: Number of days. */
		$filters[ $days ] = sprintf( __( 'Last login %s+ days ago', 'wp-last-login' ), number_format_i18n( $days ) );
	}
	$filters['none'] = __( 'No recorded login', 'wp-last-login' );

	return $filters;
}

/**
 * Returns the selected option for filtering users by last login.
 *
 * @since 10
 *
 * @return string Option value. Empty if there is no valid selection.
 */
function wpll_get_selected_login_filter() {
	$selected = isset( $_GET['wpll_last_login'] ) ? sanitize_key( $_GET['wpll_last_login'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters the list.

	return isset( wpll_get_login_filters()[ $selected ] ) ? $selected : '';
}

/**
 * Displays the last login filter above the user list.
 *
 * @since 10
 *
 * @param string $which The location of the extra table nav markup: 'top' or 'bottom'.
 */
function wpll_login_filter_dropdown( $which ) {
	$filters = wpll_get_login_filters();

	// The list in the network admin submits via POST, see wpll_login_filter_links().
	if ( 'top' !== $which || is_network_admin() || ! $filters ) {
		return;
	}

	$selected = wpll_get_selected_login_filter();
	?>
	<div class="alignleft actions">
		<label class="screen-reader-text" for="wpll_last_login"><?php esc_html_e( 'Filter by last login', 'wp-last-login' ); ?></label>
		<select name="wpll_last_login" id="wpll_last_login">
			<option value=""><?php esc_html_e( 'Any last login', 'wp-last-login' ); ?></option>
			<?php foreach ( $filters as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $selected, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filter', 'wp-last-login' ), '', 'filter_action', false, array( 'id' => 'wpll-filter-submit' ) ); ?>
	</div>
	<?php
}
add_action( 'manage_users_extra_tablenav', 'wpll_login_filter_dropdown' );

/**
 * Adds the last login filter to the links above the user lists in the network admin.
 *
 * @since 10
 *
 * @param array $views The links above the user list.
 * @return array
 */
function wpll_login_filter_links( $views ) {
	$selected = wpll_get_selected_login_filter();
	$url      = remove_query_arg( array_merge( wp_removable_query_args(), array( 'paged' ) ) );

	foreach ( wpll_get_login_filters() as $value => $label ) {
		$views[ 'wpll-' . $value ] = sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( add_query_arg( 'wpll_last_login', $value, $url ) ),
			(string) $value === $selected ? ' class="current" aria-current="page"' : '',
			esc_html( $label )
		);
	}

	return $views;
}
add_filter( 'views_users-network', 'wpll_login_filter_links' );
add_filter( 'views_site-users-network', 'wpll_login_filter_links' );

/**
 * Limits the user list to the selected last login filter.
 *
 * @since 10
 *
 * @param array $args Arguments for the user list's WP_User_Query.
 * @return array
 */
function wpll_filter_users_by_last_login( $args ) {
	$selected = wpll_get_selected_login_filter();
	if ( '' === $selected ) {
		return $args;
	}

	if ( 'none' === $selected ) {
		$clause = array(
			'relation' => 'OR',
			array(
				'key'     => 'wp-last-login',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => 'wp-last-login',
				'value' => 0,
				'type'  => 'NUMERIC',
			),
		);

		// These users all tie on last login, and sorting by it would multiply the joined meta rows.
		if ( isset( $args['orderby'] ) && 'wp-last-login' === $args['orderby'] ) {
			$args['orderby'] = 'login';
		}
	} else {
		// Starts at 1, because 0 means that no login was recorded.
		$clause = array(
			'key'     => 'wp-last-login',
			'value'   => array( 1, time() - $selected * DAY_IN_SECONDS ),
			'compare' => 'BETWEEN',
			'type'    => 'NUMERIC',
		);
	}

	$args['meta_query'] = array( $args['meta_query'] ?? array(), $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

	return $args;
}
add_filter( 'users_list_table_query_args', 'wpll_filter_users_by_last_login' );
