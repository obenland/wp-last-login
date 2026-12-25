# WP Last Login

Contributors: obenland
Tags: admin, user, login, last login, login date
Donate link: <https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=K32M878XHREQC>
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 12
License: GPLv2 or later
License URI: <https://www.gnu.org/licenses/gpl-2.0.html>

Adds a sortable "Last Login" column to the Users screen — spot inactive accounts and see who's actually using your site.

## Description

**WP Last Login** records when each user signs in and surfaces it as a sortable column on the Users screen — so you can see who's active, identify dormant accounts, and confirm that real people are coming back.

### Features

* Sortable "Last Login" column on the Users screen, including the network admin user list on multisite.
* Filter users by how long ago they last logged in, or by having no recorded login.
* Hover any date to reveal the exact login time.
* Captures logins via the standard `wp_login` action, so it works with any login flow that triggers it — including the [Two Factor](https://wordpress.org/plugins/two-factor/) plugin, WooCommerce, BuddyBoss, and most social-login plugins.
* Lets AI assistants and other tools that use WordPress’s Abilities API ask who hasn’t logged in for a while. Needs WordPress 6.9 or newer, and an account that can see the list of users.
* Users without a recorded login show a neutral em-dash (—) — never a misleading "never" — and still sort correctly when ordered by last login.
* Lightweight: one user meta key, no settings page, no extra database tables.
* Filter hooks let you customize the date format, the placeholder shown for users without a recorded login, or hide the column from non-admin roles.


## Installation

1. Download WP Last Login.
2. Unzip the folder into the `/wp-content/plugins/` directory.
3. Activate the plugin through the 'Plugins' menu in WordPress.


## Frequently Asked Questions

### Why does the column show an em-dash (—) for all my users?

The plugin records a login when a user signs in *after* it's been activated. WordPress doesn't store historical login data, so existing accounts will start populating their "Last Login" the next time each user logs in. Hovering the dash shows a tooltip explaining the same.

### How do I find inactive users?

Pick an option from the “Any last login” menu above the list on the Users screen and click “Filter”. On the network admin’s user lists, the same options are links above the list. You can combine the filter with a role, a search, and sorting. In the network admin, search first and then pick the filter, because a new search clears it. On networks with more than 10,000 users, WordPress only shows the first page of the list unless you search.

“Last login 90+ days ago” lists users whose most recent login is at least 90 days old. It leaves out users without a recorded login, because they may have logged in before the plugin was activated. To see those, choose “No recorded login”.

### How do I change the date format or show the time?

The date follows your site's general date format (Settings → General); the exact time appears on hover. To override the date format, use the `wpll_date_format` filter:

    add_filter( 'wpll_date_format', function() {
        return 'Y-m-d H:i';
    } );

### How do I change what's shown for users without a recorded login?

Filter `wpll_no_login_output`. It receives the default placeholder markup and the user ID, and whatever you return is printed as-is, so escape any custom output:

    add_filter( 'wpll_no_login_output', function( $output, $user_id ) {
        return esc_html__( '(No logins since October 9, 2026)', 'my-textdomain' );
    }, 10, 2 );

### How do I hide the column from non-admin users?

Filter `wpll_current_user_can` and return a capability check, for example in a small plugin, a must-use plugin, or your theme’s `functions.php`. Login tracking still happens — only seeing, sorting, and filtering by last login is gated, including for AI assistants and other tools:

    add_filter( 'wpll_current_user_can', function() {
        return current_user_can( 'manage_options' );
    } );

### Does it work with multisite, Two Factor, WooCommerce, BuddyBoss, or social login plugins?

Yes. The plugin hooks into WordPress's standard `wp_login` action, so any login method that triggers it is captured. The Two Factor plugin (which interrupts `wp_login`) is supported via a dedicated hook.

### What happens to my data if I deactivate the plugin?

Deactivating leaves stored login timestamps intact, so reactivating preserves history. Uninstalling (deleting the plugin entirely) removes all of the plugin's user meta.


## Screenshots

1. Last login column in the user table.


## Changelog

### 12

* Added a way for AI assistants and other tools to ask who hasn’t logged in for a while, or who has no recorded login. It uses WordPress’s Abilities API, so it needs WordPress 6.9 or newer. AI assistants also need the MCP Adapter plugin.

### 11

* Fixed logins with the Two Factor plugin being recorded after the password was entered. They now count once the second step is done.

### 10

* Added a filter to the Users screen for users who haven’t logged in for 30, 90, 180, or 365 days, and for users without a recorded login. See <https://wordpress.org/support/topic/filtering-users-after-last-login/>
* Fixed login dates and times being shown in UTC instead of the site’s timezone.
* Fixed the FAQ’s `wpll_current_user_can` example, which had no effect or caused a fatal error depending on where it was added. It now works from must-use plugins, plugins, and themes.

### 9

* Added the `wpll_no_login_output` filter to customize what is displayed for users without a recorded login. See <https://wordpress.org/support/topic/feature-request-filter-the-for-users-without-login-data/>

### 8

* Fixed users with no recorded login being dropped from the list when sorting by Last Login.
* Removed the activation routine that seeded a default value for every existing user, which could time out on sites with large user bases. Sorting no longer depends on it. Props @fwielstra.
* Replaced the "Never." placeholder with a neutral em-dash and an explanatory tooltip.
* Raised the minimum PHP version to 8.1. PHP 7.4 and 8.0 reached end of life and no longer receive security updates.
* Tested up to WordPress 7.1.

### 7

* Added compatibility with Two Factor plugin. Props @bkno.
* Improved date display to display login time on hover.

### 6

* Revamped file structure to remove unnecessary files.
* Fixed a bug where login dates were overwritten on plugin reactivation. Props @richardbuff.

### 5

* Improved uninstall routine (no longer queries all users).
* Updated utility class.
* Tested with WordPress 6.1.

### 4

* Improved date display to account for the timezone of the site. Props @knutsp.

### 3

* Fixed a bug where users who haven't logged in disappear from user lists when ordering by last login. See <https://wordpress.org/support/topic/new-users-dont-get-the-meta-field/>

### 2

* Maintenance release.
* Updated code to adhere to WordPress Coding Standards.
* Tested with WordPress 5.0.

### 1.4.0

* Fixed a long standing bug, where sorting users by last login didn't work.
* Tested with WordPress 4.3.

### 1.3.0

* Maintenance release.
* Tested with WordPress 4.0.

### 1.2.1

* Reverts changes to wp_login() as the second argument seems not to be set at all times.

### 1.2.0

* Users are now sortable by last login!
* Updated utility class.
* Added Danish translation. Props thomasclausen.

### 1.1.2

* Fixed a bug where content of other custom columns were not displayed.

### 1.1.1

* Updated utility class.

### 1.1.0

* Made the display of the column filterable.
* Widened the column a bit to accommodate for large date strings.

### 1.0

* Initial Release.


## Upgrade Notice


## Plugin Filter Hooks

**wpll_current_user_can** (*boolean*)
> Whether the current user can see, sort, and filter by last login, also through AI assistants and other tools.
> Default: true


**wpll_date_format** (*string*)
> The date format string for the date output.


**wpll_no_login_output** (*string*, *int*)
> The markup displayed for users without a recorded login, and the user's ID.
> Default: an em-dash with an explanatory tooltip
