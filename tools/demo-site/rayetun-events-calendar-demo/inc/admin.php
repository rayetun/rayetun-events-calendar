<?php
/**
 * Tools → Build the demo.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	static function () {
		add_management_page( 'Build the demo', 'Build the demo', 'manage_options', 'rayecdemo', 'rayecdemo_admin_page' );
	}
);

/**
 * The page: build, rebuild the pages, or reset the bookings now.
 *
 * @return void
 */
function rayecdemo_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$done = '';
	if ( isset( $_POST['rayecdemo_action'] ) && check_admin_referer( 'rayecdemo' ) ) {
		$action = sanitize_key( wp_unslash( $_POST['rayecdemo_action'] ) );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- photo downloads take a while.
		}
		require_once RAYECDEMO_DIR . 'inc/build.php';
		if ( 'build' === $action ) {
			$done = rayecdemo_build( true );
		} elseif ( 'pages' === $action ) {
			$done = rayecdemo_build( false );
		} elseif ( 'reset' === $action ) {
			rayecdemo_reset();
			$done = 'Bookings reset and dates moved back into place.';
		}
	}

	$built = (int) get_option( 'rayecdemo_built' );
	$reset = (int) get_option( 'rayecdemo_last_reset' );
	$held  = (int) get_option( 'rayecdemo_mail_held' );
	?>
	<div class="wrap">
		<h1>Build the demo</h1>
		<?php if ( $done ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $done ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! rayecdemo_ready() ) : ?>
			<div class="notice notice-error"><p>Activate RayEtun Accessible Events Calendar first.</p></div>
		<?php endif; ?>
		<p>Builds the public demo: the Riverside Arts Centre events, the pages, the header, footer and site styles. Safe to run again: events keep their addresses and pages are updated in place.</p>
		<ul>
			<li>Built: <?php echo $built ? esc_html( wp_date( 'j M Y, H:i', $built ) ) : 'not yet'; ?></li>
			<li>Last nightly reset: <?php echo $reset ? esc_html( wp_date( 'j M Y, H:i', $reset ) ) : 'not yet'; ?></li>
			<li>Emails held (never sent): <?php echo (int) $held; ?></li>
		</ul>
		<form method="post">
			<?php wp_nonce_field( 'rayecdemo' ); ?>
			<p>
				<button class="button button-primary" name="rayecdemo_action" value="build">Build everything</button>
				<button class="button" name="rayecdemo_action" value="pages">Rebuild pages, header, footer and styles only</button>
				<button class="button" name="rayecdemo_action" value="reset">Reset bookings now</button>
			</p>
		</form>
	</div>
	<?php
}
