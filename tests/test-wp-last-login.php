<?php
/**
 * WP Last Login tests.
 *
 * @package wp-last-login
 */

/**
 * Tests for the wpll_* functions in wp-last-login.php.
 */
class Test_WP_Last_Login extends WP_UnitTestCase {

	/**
	 * Tests that wpll_wp_login writes a timestamp within the call window
	 * to user meta.
	 */
	public function test_wp_login_updates_meta() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'wpll_login_user' ) );

		$before = time();
		wpll_wp_login( 'wpll_login_user' );
		$after = time();

		$stored = (int) get_user_meta( $user_id, 'wp-last-login', true );
		$this->assertGreaterThanOrEqual( $before, $stored );
		$this->assertLessThanOrEqual( $after, $stored );
	}

	/**
	 * Tests that the wp_login action — not just direct callback invocation
	 * — writes the timestamp. Guards against the action registration being
	 * removed or the callback's parameter signature drifting.
	 */
	public function test_wp_login_action_updates_meta() {
		$user = self::factory()->user->create_and_get( array( 'user_login' => 'wpll_action_user' ) );

		$before = time();
		do_action( 'wp_login', 'wpll_action_user', $user );
		$after = time();

		$stored = (int) get_user_meta( $user->ID, 'wp-last-login', true );
		$this->assertGreaterThanOrEqual( $before, $stored );
		$this->assertLessThanOrEqual( $after, $stored );
	}

	/**
	 * Tests that confirming a second factor in the Two Factor plugin records the login time.
	 */
	public function test_two_factor_user_authenticated_updates_meta() {
		$user = self::factory()->user->create_and_get();

		$before = time();
		do_action( 'two_factor_user_authenticated', $user );
		$after = time();

		$stored = (int) get_user_meta( $user->ID, 'wp-last-login', true );
		$this->assertGreaterThanOrEqual( $before, $stored );
		$this->assertLessThanOrEqual( $after, $stored );
	}

	/**
	 * Tests that with Two Factor active, a correct password only counts as a login for users without a second step.
	 */
	public function test_password_is_no_login_while_two_factor_asks_for_second_step(): void {
		require_once WP_PLUGIN_DIR . '/two-factor/two-factor.php';

		$without = self::factory()->user->create_and_get();
		$with    = self::factory()->user->create_and_get();
		update_user_meta( $with->ID, '_two_factor_enabled_providers', array( 'Two_Factor_Email' ) );

		$before = time();
		do_action( 'wp_login', $without->user_login, $without );
		// Not through the action, because Two Factor ends the request there to show its form.
		wpll_wp_login( $with->user_login );

		$this->assertGreaterThanOrEqual( $before, (int) get_user_meta( $without->ID, 'wp-last-login', true ) );
		$this->assertSame( '0', get_user_meta( $with->ID, 'wp-last-login', true ) );
	}

	/**
	 * Tests that registering a user seeds a 0 timestamp.
	 */
	public function test_user_register_seeds_zero() {
		$user_id = self::factory()->user->create();

		$this->assertSame( '0', get_user_meta( $user_id, 'wp-last-login', true ) );
	}

	/**
	 * Tests that each user list gets the Last Login column after its own columns.
	 *
	 * @dataProvider data_column_filters
	 *
	 * @param string $hook Filter for the list's columns.
	 */
	public function test_user_lists_have_column( string $hook ): void {
		$this->assertSame(
			array(
				'username'      => 'Username',
				'wp-last-login' => 'Last Login',
			),
			apply_filters( $hook, array( 'username' => 'Username' ) )
		);
	}

	/**
	 * Data provider for test_user_lists_have_column().
	 *
	 * @return array[]
	 */
	public function data_column_filters(): array {
		return array(
			'site'                          => array( 'manage_users_columns' ),
			'network'                       => array( 'wpmu_users_columns' ),
			'one site in the network admin' => array( 'manage_site-users-network_columns' ),
		);
	}

	/**
	 * Tests that wpll_manage_users_custom_column renders an em-dash placeholder
	 * with an explanatory tooltip when the user has no recorded login (meta is 0).
	 */
	public function test_manage_users_custom_column_renders_placeholder() {
		$user_id = self::factory()->user->create();

		$value = wpll_manage_users_custom_column( '', 'wp-last-login', $user_id );
		$this->assertStringContainsString( '>—</span>', $value );
		$this->assertStringContainsString( 'title="No login recorded since the plugin was activated."', $value );
		$this->assertStringContainsString( 'aria-label="No login recorded since the plugin was activated."', $value );
	}

	/**
	 * Tests that the wpll_no_login_output filter receives the default
	 * placeholder markup and the user ID, and that its return value
	 * replaces the column output for users without a recorded login.
	 */
	public function test_manage_users_custom_column_honours_no_login_output_filter() {
		$user_id  = self::factory()->user->create();
		$received = array();

		$filter = static function ( $value, $filtered_user_id ) use ( &$received ) {
			$received = array( $value, $filtered_user_id );
			return '(No logins since October 9, 2026)';
		};
		add_filter( 'wpll_no_login_output', $filter, 10, 2 );

		try {
			$value = wpll_manage_users_custom_column( '', 'wp-last-login', $user_id );
		} finally {
			remove_filter( 'wpll_no_login_output', $filter );
		}

		$this->assertSame( '(No logins since October 9, 2026)', $value );
		$this->assertStringContainsString( '>—</span>', $received[0] );
		$this->assertSame( $user_id, $received[1] );
	}

	/**
	 * Tests that the wpll_no_login_output filter is not applied when the
	 * user has a recorded login.
	 */
	public function test_manage_users_custom_column_skips_no_login_output_filter_with_login() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );

		$filter = static function () {
			return 'filtered';
		};
		add_filter( 'wpll_no_login_output', $filter );

		try {
			$value = wpll_manage_users_custom_column( '', 'wp-last-login', $user_id );
		} finally {
			remove_filter( 'wpll_no_login_output', $filter );
		}

		$this->assertStringContainsString( '<time', $value );
	}

	/**
	 * Tests that wpll_manage_users_custom_column renders a <time> element
	 * with a UTC `datetime` attribute when the user has a login timestamp.
	 */
	public function test_manage_users_custom_column_renders_time() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );

		$value = wpll_manage_users_custom_column( '', 'wp-last-login', $user_id );
		$this->assertStringContainsString( '<time', $value );
		$this->assertStringContainsString( 'title=', $value );
		$this->assertStringContainsString( 'datetime="' . gmdate( 'c', 1_700_000_000 ) . '"', $value );
	}

	/**
	 * Tests that the wpll_date_format filter overrides the site's
	 * date_format option. Pins the timezone to UTC and asserts a literal
	 * date so the test fails on a real formatting bug instead of
	 * re-deriving the buggy value.
	 *
	 * 1_700_000_000 = 2023-11-14T22:13:20Z.
	 */
	public function test_manage_users_custom_column_honours_date_format_filter() {
		$original_tz = get_option( 'timezone_string' );
		update_option( 'timezone_string', 'UTC' );

		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );

		$filter = static function () {
			return 'Y-m-d';
		};
		add_filter( 'wpll_date_format', $filter );

		try {
			$value = wpll_manage_users_custom_column( '', 'wp-last-login', $user_id );
		} finally {
			remove_filter( 'wpll_date_format', $filter );
			update_option( 'timezone_string', $original_tz );
		}

		$this->assertStringContainsString( '>2023-11-14</time>', $value );
	}

	/**
	 * Tests that the date and tooltip use the site's timezone while `datetime` stays in UTC.
	 */
	public function test_manage_users_custom_column_uses_site_timezone() {
		update_option( 'timezone_string', 'Asia/Tokyo' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );

		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );

		$this->assertSame(
			'<time title="07:13" datetime="2023-11-14T22:13:20+00:00">2023-11-15</time>',
			apply_filters( 'manage_users_custom_column', '', 'wp-last-login', $user_id )
		);
	}

	/**
	 * Tests that a wpll_current_user_can callback added after plugin load gates the column and sorting.
	 */
	public function test_current_user_can_filter_applies_after_plugin_load() {
		$recent = self::factory()->user->create( array( 'user_login' => 'wpll_a_recent' ) );
		$older  = self::factory()->user->create( array( 'user_login' => 'wpll_b_older' ) );
		update_user_meta( $recent, 'wp-last-login', 1_700_000_000 );
		update_user_meta( $older, 'wp-last-login', 1_600_000_000 );

		$query_args = array(
			'orderby' => 'wp-last-login',
			'order'   => 'ASC',
			'fields'  => 'user_login',
			'include' => array( $recent, $older ),
		);

		add_filter( 'wpll_current_user_can', '__return_false' );

		try {
			$columns = apply_filters( 'manage_users_columns', array( 'username' => 'Username' ) );
			$hidden  = ( new WP_User_Query( $query_args ) )->get_results();
		} finally {
			remove_filter( 'wpll_current_user_can', '__return_false' );
		}
		$visible = ( new WP_User_Query( $query_args ) )->get_results();

		$this->assertSame( array( 'username' => 'Username' ), $columns );
		$this->assertSame( array( 'wpll_a_recent', 'wpll_b_older' ), $hidden, 'Without access, users are sorted by login name.' );
		$this->assertSame( array( 'wpll_b_older', 'wpll_a_recent' ), $visible, 'With access, users are sorted by last login.' );
	}

	/**
	 * Tests that wpll_manage_users_custom_column leaves other columns alone.
	 */
	public function test_manage_users_custom_column_passes_through() {
		$user_id = self::factory()->user->create();
		$value   = wpll_manage_users_custom_column( 'original', 'email', $user_id );
		$this->assertSame( 'original', $value );
	}

	/**
	 * Tests that the column is sortable, on a site and in the network admin.
	 */
	public function test_column_is_sortable(): void {
		foreach ( array( 'users', 'users-network' ) as $screen_id ) {
			$this->assertSame(
				array( 'wp-last-login' => 'wp-last-login' ),
				apply_filters( "manage_{$screen_id}_sortable_columns", array() ),
				$screen_id
			);
		}
	}

	/**
	 * Tests that wpll_pre_get_users rewrites orderby to meta_value_num and
	 * adds an EXISTS/NOT EXISTS meta_query so users with no meta row still
	 * appear in sorted results.
	 */
	public function test_pre_get_users_rewrites_orderby() {
		$query             = new WP_User_Query();
		$query->query_vars = array( 'orderby' => 'wp-last-login' );

		wpll_pre_get_users( $query );

		$this->assertSame( 'meta_value_num', $query->query_vars['orderby'] );
		$this->assertSame( 'OR', $query->query_vars['meta_query']['relation'] );
		$this->assertSame( 'wp-last-login', $query->query_vars['meta_query'][0]['key'] );
		$this->assertSame( 'EXISTS', $query->query_vars['meta_query'][0]['compare'] );
		$this->assertSame( 'NOT EXISTS', $query->query_vars['meta_query'][1]['compare'] );
	}

	/**
	 * Tests that wpll_pre_get_users wraps an upstream meta_query with AND
	 * instead of overwriting it, so other pre_get_users callbacks that add
	 * meta_query constraints continue to apply when sorting by last login.
	 */
	public function test_pre_get_users_preserves_existing_meta_query() {
		$existing          = array(
			array(
				'key'     => 'role_capability',
				'value'   => 'editor',
				'compare' => '=',
			),
		);
		$query             = new WP_User_Query();
		$query->query_vars = array(
			'orderby'    => 'wp-last-login',
			'meta_query' => $existing, //phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);

		wpll_pre_get_users( $query );

		$this->assertSame( 'AND', $query->query_vars['meta_query']['relation'] );
		$this->assertSame( $existing, $query->query_vars['meta_query'][0] );
		$this->assertSame( 'OR', $query->query_vars['meta_query'][1]['relation'] );
		$this->assertSame( 'EXISTS', $query->query_vars['meta_query'][1][0]['compare'] );
		$this->assertSame( 'NOT EXISTS', $query->query_vars['meta_query'][1][1]['compare'] );
	}

	/**
	 * Tests that wpll_pre_get_users ignores unrelated orderby values.
	 */
	public function test_pre_get_users_ignores_other_orderby() {
		$query             = new WP_User_Query();
		$query->query_vars = array( 'orderby' => 'login' );

		wpll_pre_get_users( $query );

		$this->assertSame( 'login', $query->query_vars['orderby'] );
		$this->assertArrayNotHasKey( 'meta_query', $query->query_vars );
	}

	/**
	 * Issue #4 regression guard: a real WP_User_Query sorted by
	 * wp-last-login must include users with no `wp-last-login` meta row.
	 *
	 * The pre-fix INNER JOIN dropped them silently. This is the
	 * unit-level companion to the Playwright e2e test and runs in
	 * <100ms with no browser/wp-env coordination.
	 */
	public function test_pre_get_users_includes_users_without_meta() {
		$with_login = self::factory()->user->create();
		update_user_meta( $with_login, 'wp-last-login', 1_700_000_000 );

		$seeded_zero = self::factory()->user->create();
		// user_register seeded 0; leave it.

		$no_meta = self::factory()->user->create();
		delete_user_meta( $no_meta, 'wp-last-login' );

		$query = new WP_User_Query(
			array(
				'orderby' => 'wp-last-login',
				'order'   => 'DESC',
				'fields'  => 'ID',
				'include' => array( $with_login, $seeded_zero, $no_meta ),
			)
		);
		$ids   = array_map( 'intval', $query->get_results() );

		$this->assertContains( $with_login, $ids );
		$this->assertContains( $seeded_zero, $ids );
		$this->assertContains( $no_meta, $ids );
		$this->assertSame( $with_login, $ids[0], 'Descending sort must put the timestamped user first.' );
	}

	/**
	 * Tests the day filters combined with a role, a search, and sorting by last login.
	 *
	 * @dataProvider data_login_filters
	 *
	 * @param string $filter   The requested filter.
	 * @param array  $expected Expected user logins, sorted by last login.
	 */
	public function test_login_filter_limits_user_list( string $filter, array $expected ): void {
		$last_logins = array(
			'wpll_f_recent' => time() - DAY_IN_SECONDS,
			'wpll_f_100d'   => time() - 100 * DAY_IN_SECONDS,
			'wpll_f_400d'   => time() - 400 * DAY_IN_SECONDS,
			'wpll_f_zero'   => 0,
			'wpll_f_nometa' => null,
			'other_400d'    => time() - 400 * DAY_IN_SECONDS,
		);
		foreach ( $last_logins as $user_login => $last_login ) {
			$user_id = self::factory()->user->create(
				array(
					'user_login' => $user_login,
					'role'       => 'editor',
				)
			);
			update_user_meta( $user_id, 'wp-last-login', $last_login );
			if ( null === $last_login ) {
				delete_user_meta( $user_id, 'wp-last-login' );
			}
		}
		$subscriber = self::factory()->user->create( array( 'user_login' => 'wpll_f_subscriber' ) );
		update_user_meta( $subscriber, 'wp-last-login', time() - 400 * DAY_IN_SECONDS );

		$_GET['wpll_last_login'] = $filter;

		$args = apply_filters(
			'users_list_table_query_args',
			array(
				'role'    => 'editor',
				'search'  => 'wpll_f_*',
				'orderby' => 'wp-last-login',
				'order'   => 'ASC',
				'fields'  => 'user_login',
			)
		);
		$this->assertSame( $expected, ( new WP_User_Query( $args ) )->get_results() );
	}

	/**
	 * Data provider for test_login_filter_limits_user_list().
	 *
	 * @return array[]
	 */
	public function data_login_filters(): array {
		return array(
			'90 days leaves out users without a recorded login' => array( '90', array( 'wpll_f_400d', 'wpll_f_100d' ) ),
			'365 days' => array( '365', array( 'wpll_f_400d' ) ),
		);
	}

	/**
	 * Tests that "none" finds stored zeros and missing meta rows, sorted by username.
	 */
	public function test_login_filter_lists_users_without_recorded_login(): void {
		$logged_in = self::factory()->user->create();
		update_user_meta( $logged_in, 'wp-last-login', 1_700_000_000 );
		$zero    = self::factory()->user->create();
		$no_meta = self::factory()->user->create();
		delete_user_meta( $no_meta, 'wp-last-login' );

		$_GET['wpll_last_login'] = 'none';

		$args = apply_filters(
			'users_list_table_query_args',
			array(
				'include' => array( $logged_in, $zero, $no_meta ),
				'orderby' => 'wp-last-login',
				'order'   => 'DESC',
				'fields'  => 'ID',
			)
		);
		$this->assertSame( array( $no_meta, $zero ), array_map( 'intval', ( new WP_User_Query( $args ) )->get_results() ) );
	}

	/**
	 * Tests that people who can't see last logins can't filter by them through the URL.
	 */
	public function test_login_filter_respects_current_user_can(): void {
		$_GET['wpll_last_login'] = 'none';
		add_filter( 'wpll_current_user_can', '__return_false' );

		$args = array( 'search' => '' );
		$this->assertSame( $args, apply_filters( 'users_list_table_query_args', $args ) );
		$this->assertSame( array(), wpll_get_login_filters() );
	}

	/**
	 * Tests the dropdown's options and selection, and that its button can't trigger a bulk action.
	 */
	public function test_login_filter_dropdown_reflects_selection(): void {
		set_current_screen( 'users' );
		$_GET['wpll_last_login'] = '90';

		ob_start();
		do_action( 'manage_users_extra_tablenav', 'top' );
		$document = new DOMDocument();
		$document->loadHTML( ob_get_clean() );
		$xpath = new DOMXPath( $document );

		$options = array();
		foreach ( $xpath->query( '//select[@name="wpll_last_login"]/option' ) as $option ) {
			$options[ $option->getAttribute( 'value' ) ] = $option->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}

		$this->assertSame(
			array(
				''     => 'Any last login',
				'30'   => 'Last login 30+ days ago',
				'90'   => 'Last login 90+ days ago',
				'180'  => 'Last login 180+ days ago',
				'365'  => 'Last login 365+ days ago',
				'none' => 'No recorded login',
			),
			$options
		);
		$this->assertSame( '90', $xpath->evaluate( 'string(//option[@selected]/@value)' ) );
		$this->assertSame(
			'filter_action',
			$xpath->evaluate( 'string(//input[@type="submit"]/@name)' ),
			'Core skips a selected bulk action, such as deleting users, only for a button with this name.'
		);
	}

	/**
	 * Tests where the dropdown must not appear.
	 *
	 * @dataProvider data_login_filter_dropdown_hidden
	 *
	 * @param string $which   Location of the table navigation.
	 * @param string $screen  Screen ID.
	 * @param string $can_see Callback for the wpll_current_user_can filter.
	 */
	public function test_login_filter_dropdown_is_hidden( string $which, string $screen, string $can_see ): void {
		set_current_screen( $screen );
		add_filter( 'wpll_current_user_can', $can_see );

		ob_start();
		do_action( 'manage_users_extra_tablenav', $which );
		$output = ob_get_clean();
		remove_filter( 'wpll_current_user_can', $can_see );

		$this->assertSame( '', $output );
	}

	/**
	 * Data provider for test_login_filter_dropdown_is_hidden().
	 *
	 * @return array[]
	 */
	public function data_login_filter_dropdown_hidden(): array {
		return array(
			'below the list, where it would override the one above' => array( 'bottom', 'users', '__return_true' ),
			'network admin, where the form submits via POST' => array( 'top', 'site-users-network', '__return_true' ),
			'without access to last logins' => array( 'top', 'users', '__return_false' ),
		);
	}

	/**
	 * Tests the network admin's filter links: which one is current, and which query args they keep.
	 *
	 * @dataProvider data_login_filter_links
	 *
	 * @param string $hook     Filter for the list's views.
	 * @param string $request  Requested URL.
	 * @param string $url      Expected link URL without the option value.
	 * @param string $selected Key of the link expected to be current.
	 */
	public function test_login_filter_links_reflect_request( string $hook, string $request, string $url, string $selected ): void {
		$this->go_to( $request );

		$expected = array(
			'all'       => 'All',
			'wpll-30'   => '<a href="' . $url . '30">Last login 30+ days ago</a>',
			'wpll-90'   => '<a href="' . $url . '90">Last login 90+ days ago</a>',
			'wpll-180'  => '<a href="' . $url . '180">Last login 180+ days ago</a>',
			'wpll-365'  => '<a href="' . $url . '365">Last login 365+ days ago</a>',
			'wpll-none' => '<a href="' . $url . 'none">No recorded login</a>',
		);

		$expected[ $selected ] = str_replace( '">', '" class="current" aria-current="page">', $expected[ $selected ] );

		$this->assertSame( $expected, apply_filters( $hook, array( 'all' => 'All' ) ) );
	}

	/**
	 * Data provider for test_login_filter_links_reflect_request().
	 *
	 * @return array[]
	 */
	public function data_login_filter_links(): array {
		return array(
			'network users, without page number and notice' => array(
				'views_users-network',
				'https://example.org/wp-admin/network/users.php?role=super&paged=2&deleted=1&wpll_last_login=90',
				'/wp-admin/network/users.php?role=super&#038;wpll_last_login=',
				'wpll-90',
			),
			'site users, keeping the site ID' => array(
				'views_site-users-network',
				'https://example.org/wp-admin/network/site-users.php?id=2&wpll_last_login=none',
				'/wp-admin/network/site-users.php?id=2&#038;wpll_last_login=',
				'wpll-none',
			),
		);
	}

	/**
	 * Tests which users the ability lists, and in which order.
	 *
	 * @dataProvider data_ability_input
	 *
	 * @param array|null $input    Input for the ability.
	 * @param int        $total    Expected number of users on all pages.
	 * @param string[]   $expected Expected usernames.
	 */
	public function test_ability_lists_users_by_last_login( ?array $input, int $total, array $expected ): void {
		$this->skip_without_abilities();

		foreach ( array( 100, 1, 400 ) as $days ) {
			$user_id = self::factory()->user->create( array( 'user_login' => "wpll_a_{$days}d" ) );
			update_user_meta( $user_id, 'wp-last-login', time() - $days * DAY_IN_SECONDS );
		}
		self::factory()->user->create( array( 'user_login' => 'wpll_a_zero' ) );
		$no_meta = self::factory()->user->create( array( 'user_login' => 'wpll_a_nometa' ) );
		delete_user_meta( $no_meta, 'wp-last-login' );
		wp_set_current_user( 1 );

		$result = wp_get_ability( 'wp-last-login/get-users' )->execute( $input );

		$this->assertSame( $expected, wp_list_pluck( $result['users'], 'username' ) );
		$this->assertSame( $total, $result['total'] );
	}

	/**
	 * Data provider for test_ability_lists_users_by_last_login().
	 *
	 * @return array[]
	 */
	public function data_ability_input(): array {
		return array(
			'without input, the most recent login first' => array( null, 3, array( 'wpll_a_1d', 'wpll_a_100d', 'wpll_a_400d' ) ),
			'inactive users, the oldest login first'     => array(
				array(
					'inactive_days' => 90,
					'order'         => 'asc',
				),
				2,
				array( 'wpll_a_400d', 'wpll_a_100d' ),
			),
			'second page'                                => array(
				array(
					'page'     => 2,
					'per_page' => 1,
				),
				3,
				array( 'wpll_a_100d' ),
			),
			'without a recorded login'                   => array( array( 'without_login' => true ), 3, array( 'admin', 'wpll_a_nometa', 'wpll_a_zero' ) ),
			'booleans from the URL of a REST request'    => array(
				array(
					'inactive_days' => '365',
					'without_login' => 'false',
					'network'       => 'false',
				),
				1,
				array( 'wpll_a_400d' ),
			),
		);
	}

	/**
	 * Tests what the ability tells about users with and without a recorded login.
	 */
	public function test_ability_describes_users(): void {
		$this->skip_without_abilities();

		update_option( 'timezone_string', 'America/Chicago' );
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'wpll_described',
				'display_name' => 'Described User',
				'role'         => 'editor',
			)
		);
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );
		wp_set_current_user( 1 );
		$ability = wp_get_ability( 'wp-last-login/get-users' );

		$this->assertSame(
			array(
				'user_id'      => $user_id,
				'username'     => 'wpll_described',
				'display_name' => 'Described User',
				'roles'        => array( 'editor' ),
				'last_login'   => '2023-11-14T16:13:20-06:00',
			),
			$ability->execute()['users'][0]
		);
		$this->assertNull( $ability->execute( array( 'without_login' => true ) )['users'][0]['last_login'] );
	}

	/**
	 * Tests that the ability needs the same access as the user lists with their Last Login column.
	 */
	public function test_ability_respects_access(): void {
		$this->skip_without_abilities();

		$ability = wp_get_ability( 'wp-last-login/get-users' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $ability->check_permissions( array() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( $ability->check_permissions( array() ) );
		$this->assertFalse( $ability->check_permissions( array( 'network' => true ) ) );

		add_filter( 'wpll_current_user_can', '__return_false' );
		$this->assertFalse( $ability->check_permissions( array() ) );
	}

	/**
	 * Tests that the ability only lists users of other sites when asked for the entire network.
	 */
	public function test_ability_lists_users_of_the_network(): void {
		$this->skip_without_abilities();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$user_id = self::factory()->user->create( array( 'user_login' => 'wpllothersite' ) );
		update_user_meta( $user_id, 'wp-last-login', time() );
		remove_user_from_blog( $user_id, get_current_blog_id() );
		wp_set_current_user( 1 );
		grant_super_admin( 1 );
		$ability = wp_get_ability( 'wp-last-login/get-users' );

		$this->assertSame( array(), $ability->execute()['users'] );
		$this->assertSame( array( 'wpllothersite' ), wp_list_pluck( $ability->execute( array( 'network' => true ) )['users'], 'username' ) );
	}

	/**
	 * Skips a test on WordPress versions before 6.9, which don't have the Abilities API.
	 */
	private function skip_without_abilities(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Needs the Abilities API of WordPress 6.9.' );
		}
	}

	/**
	 * Tests that translations load from `lang/`. The path is set on init, and only reflection can read it.
	 */
	public function test_load_textdomain_registers_path() {
		global $wp_textdomain_registry;

		$prop = new ReflectionProperty( $wp_textdomain_registry, 'custom_paths' );
		$prop->setAccessible( true );
		$custom_paths = $prop->getValue( $wp_textdomain_registry );

		$this->assertArrayHasKey( 'wp-last-login', $custom_paths );
		$this->assertStringEndsWith(
			'wp-last-login/lang',
			rtrim( (string) $custom_paths['wp-last-login'], '/' )
		);
	}

	/**
	 * Tests the exact CSS, including the width, on both kinds of user list screens.
	 */
	public function test_column_style_outputs_css() {
		$css = '<style>.column-wp-last-login { width: 14%; }</style>';

		$this->assertSame( $css, get_echo( 'do_action', array( 'admin_print_styles-users.php' ) ) );
		$this->assertSame( $css, get_echo( 'do_action', array( 'admin_print_styles-site-users.php' ) ) );
	}

	/**
	 * Tests that uninstall.php bails via wp_die when WP_UNINSTALL_PLUGIN is
	 * undefined — the guard that stops the file from running outside the
	 * WordPress uninstall path. Must run before test_uninstall_deletes_meta,
	 * which defines the constant for the rest of the suite; PHPUnit's default
	 * execution order preserves declaration order, so the position in this
	 * class is load-bearing.
	 */
	public function test_uninstall_bails_without_constant() {
		$this->assertFalse(
			defined( 'WP_UNINSTALL_PLUGIN' ),
			'WP_UNINSTALL_PLUGIN must be undefined for this test to exercise the guard.'
		);

		$this->expectException( WPDieException::class );
		require dirname( __DIR__ ) . '/uninstall.php';
	}

	/**
	 * Tests that uninstall.php deletes all wp-last-login user meta when
	 * WP_UNINSTALL_PLUGIN is defined.
	 */
	public function test_uninstall_deletes_meta() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'wp-last-login', 1_700_000_000 );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-last-login/wp-last-login.php' );
		}

		require dirname( __DIR__ ) . '/uninstall.php';

		$this->assertSame( '', get_user_meta( $user_id, 'wp-last-login', true ) );
	}
}
