<?php
declare(strict_types=1);
/**
 * Plugin Name: Reguest WP
 * Plugin URI: https://github.com/alpinmarketing/reguest-wp
 * Description: Sends form submissions to the ReGuest API via a generic webhook endpoint.
 * Version: 26.12.5.3
 * Requires at least: 7.1
 * Requires PHP: 8.5
 * Author: Ing. Christian Fohrmann
 * Author URI: https://www.alpinmarketing.at
 */

defined( 'ABSPATH' ) || exit;

( static function (): void {
	$autoload = __DIR__ . '/vendor/autoload.php';

	if ( ! is_readable( $autoload ) ) {
		// Incomplete package (e.g. built without composer dump-autoload): degrade gracefully instead of a fatal error.
		add_action(
			'admin_notices',
			static function (): void {
				echo '<div class="notice notice-error"><p>Reguest WP: <code>vendor/autoload.php</code> fehlt. Bitte das vollständige Release-ZIP installieren.</p></div>';
			}
		);
		return;
	}

	require_once $autoload;

	\AM\ReguestWp\Plugin::boot( __FILE__ );
} )();
