<?php
declare(strict_types=1);

namespace AM\ReguestWp\Logging;

defined( 'ABSPATH' ) || exit;

/**
 * Debug mode: last 100 entries in a transient shown on the settings page.
 * Otherwise: PHP error log.
 */
final readonly class WpLogger implements Logger {

	public const string TRANSIENT = 'reguest_wp_debug_log';

	private const int MAX_ENTRIES = 100;

	public function __construct( private bool $debug ) {}

	public function log( string $message ): void {
		if ( ! $this->debug ) {
			error_log( 'ReGuest Plugin: ' . $message );
			return;
		}

		$logs = get_transient( self::TRANSIENT );
		if ( ! is_array( $logs ) ) {
			$logs = [];
		}

		array_unshift( $logs, wp_date( 'Y-m-d H:i:s' ) . ' - ' . $message );

		set_transient( self::TRANSIENT, array_slice( $logs, 0, self::MAX_ENTRIES ), WEEK_IN_SECONDS );
	}
}
