<?php
/**
 * Plugin Name: WP Last Login
 * Plugin URI:  http://en.wp.obenland.it/wp-last-login/#utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-last-login
 * Description: Displays the date of the last login in user lists.
 * Version:     11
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
 * Two Factor ends the request during wp_login to ask for the second step. Users are only logged in from here on.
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
 * Returns the meta query clause that finds users by last login.
 *
 * @since 12
 *
 * @param int|string $filter Number of days since the last login, or 'none' for users without a recorded login.
 * @return array
 */
function wpll_get_last_login_clause( $filter ) {
	if ( 'none' === $filter ) {
		return array(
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
	}

	// Starts at 1, because 0 means that no login was recorded.
	return array(
		'key'     => 'wp-last-login',
		'value'   => array( 1, time() - $filter * DAY_IN_SECONDS ),
		'compare' => 'BETWEEN',
		'type'    => 'NUMERIC',
	);
}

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

	// Users without a recorded login all tie on last login, and sorting by it would multiply the joined meta rows.
	if ( 'none' === $selected && isset( $args['orderby'] ) && 'wp-last-login' === $args['orderby'] ) {
		$args['orderby'] = 'login';
	}

	$args['meta_query'] = array( $args['meta_query'] ?? array(), wpll_get_last_login_clause( $selected ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

	return $args;
}
add_filter( 'users_list_table_query_args', 'wpll_filter_users_by_last_login' );

/**
 * Registers the ability to list users by last login.
 *
 * The Abilities API was added in WordPress 6.9. Older versions never run this.
 *
 * @since 12
 */
function wpll_register_ability() {
	wp_register_ability(
		'wp-last-login/get-users',
		array(
			'label'               => __( 'Get users by last login', 'wp-last-login' ),
			'description'         => __( 'Lists users with the time of their last login, for example to find accounts nobody has used for months. Users without a recorded login are listed separately, because they may have logged in before the plugin was activated.', 'wp-last-login' ),
			'category'            => 'user',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'inactive_days' => array(
						'type'        => 'integer',
						'description' => __( 'Only list users whose last login is at least this many days ago.', 'wp-last-login' ),
						'minimum'     => 0,
						'default'     => 0,
					),
					'without_login' => array(
						'type'        => 'boolean',
						'description' => __( 'List the users without a recorded login instead, sorted by username. Ignores inactive_days and order.', 'wp-last-login' ),
						'default'     => false,
					),
					'network'       => array(
						'type'        => 'boolean',
						'description' => __( 'List the users of the entire multisite network instead of those of the current site.', 'wp-last-login' ),
						'default'     => false,
					),
					'order'         => array(
						'type'        => 'string',
						'description' => __( 'Whether the oldest (asc) or the most recent login (desc) comes first.', 'wp-last-login' ),
						'enum'        => array( 'asc', 'desc' ),
						'default'     => 'desc',
					),
					'page'          => array(
						'type'        => 'integer',
						'description' => __( 'The page of results to return.', 'wp-last-login' ),
						'minimum'     => 1,
						'default'     => 1,
					),
					'per_page'      => array(
						'type'        => 'integer',
						'description' => __( 'The number of users per page.', 'wp-last-login' ),
						'minimum'     => 1,
						'maximum'     => 100,
						'default'     => 20,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'total' => array(
						'type'        => 'integer',
						'description' => __( 'The number of matching users on all pages.', 'wp-last-login' ),
					),
					'users' => array(
						'type'        => 'array',
						'description' => __( 'The matching users on this page.', 'wp-last-login' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'user_id'      => array(
									'type'        => 'integer',
									'description' => __( 'The ID of the user.', 'wp-last-login' ),
								),
								'username'     => array(
									'type'        => 'string',
									'description' => __( 'The name the user logs in with.', 'wp-last-login' ),
								),
								'display_name' => array(
									'type'        => 'string',
									'description' => __( 'The name shown for the user.', 'wp-last-login' ),
								),
								'roles'        => array(
									'type'        => 'array',
									'description' => __( 'The roles of the user on the current site.', 'wp-last-login' ),
									'items'       => array( 'type' => 'string' ),
								),
								'last_login'   => array(
									'type'        => array( 'string', 'null' ),
									'format'      => 'date-time',
									'description' => __( 'When the user last logged in, or null if no login was recorded.', 'wp-last-login' ),
								),
							),
							'required'   => array( 'user_id', 'username', 'display_name', 'roles', 'last_login' ),
						),
					),
				),
				'required'   => array( 'total', 'users' ),
			),
			'permission_callback' => 'wpll_ability_permission',
			'execute_callback'    => 'wpll_ability_get_users',
			'meta'                => array(
				'show_in_rest' => true,
				'public'       => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'wpll_register_ability' );

/**
 * Checks whether the current user can list users by last login.
 *
 * @since 12
 *
 * @param array $input The ability's input.
 * @return bool
 */
function wpll_ability_permission( $input ) {
	/** This filter is documented in wp-last-login.php */
	return current_user_can( rest_sanitize_boolean( $input['network'] ?? false ) ? 'manage_network_users' : 'list_users' ) && apply_filters( 'wpll_current_user_can', true );
}

/**
 * Lists users by last login.
 *
 * @since 12
 *
 * @param array $input The ability's input.
 * @return array Total number of matching users, and the users on the requested page.
 */
function wpll_ability_get_users( $input ) {
	// Before WordPress 7.1, REST requests pass on "false" as a string.
	$without_login = rest_sanitize_boolean( $input['without_login'] ?? false );
	$order         = $input['order'] ?? 'desc';

	$query = new WP_User_Query(
		array(
			'blog_id'    => rest_sanitize_boolean( $input['network'] ?? false ) ? 0 : get_current_blog_id(),
			'fields'     => 'all_with_meta',
			'number'     => $input['per_page'] ?? 20,
			'paged'      => $input['page'] ?? 1,
			'meta_query' => array( 'last_login' => wpll_get_last_login_clause( $without_login ? 'none' : $input['inactive_days'] ?? 0 ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'orderby'    => $without_login ? array( 'login' => 'asc' ) : array(
				'last_login' => $order,
				'ID'         => $order,
			),
		)
	);

	$users = array();
	foreach ( $query->get_results() as $user ) {
		$last_login = (int) get_user_meta( $user->ID, 'wp-last-login', true );
		$users[]    = array(
			'user_id'      => $user->ID,
			'username'     => $user->user_login,
			'display_name' => $user->display_name,
			'roles'        => array_values( $user->roles ),
			'last_login'   => $last_login ? wp_date( 'c', $last_login ) : null,
		);
	}

	return array(
		'total' => $query->get_total(),
		'users' => $users,
	);
}
