<?php
/**
 * Plugin Name:       RayEtun Events Calendar – Demo Site
 * Description:       Runs the public demo at events-calendar.rayetun.com: builds the site (Tools → Build the demo), holds every email, wipes visitors' bookings each night, and serves the "type a schedule" box. Stays active on the demo site only.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Requires Plugins:  rayetun-events-calendar
 * Author:            RayEtun
 * Author URI:        https://rayetun.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rayetun-events-calendar-demo
 *
 * Never shipped in the plugin zip: it lives in tools/demo-site/ in the
 * repository. Zip this folder and upload it to the demo site only.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RAYECDEMO_VERSION', '1.0.0' );
define( 'RAYECDEMO_DIR', plugin_dir_path( __FILE__ ) );
define( 'RAYECDEMO_URL', plugin_dir_url( __FILE__ ) );

require_once RAYECDEMO_DIR . 'inc/catalogue.php';
require_once RAYECDEMO_DIR . 'inc/guard.php';
require_once RAYECDEMO_DIR . 'inc/front.php';

if ( is_admin() ) {
	require_once RAYECDEMO_DIR . 'inc/admin.php';
}

register_activation_hook( __FILE__, 'rayecdemo_schedule_reset' );
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'rayecdemo_nightly_reset' );
	}
);
