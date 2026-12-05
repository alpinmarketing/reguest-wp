<?php
declare(strict_types=1);

namespace AM\ReguestWp\Delivery;

use AM\ReguestWp\Config\ApiEndpoint;
use AM\ReguestWp\Config\OptionsRepository;
use AM\ReguestWp\Logging\WpLogger;

defined( 'ABSPATH' ) || exit;

/**
 * Re-sends requests that failed for transient reasons via WP-Cron.
 *
 * The payload contains personal data, so it is kept in a transient (JSON, not
 * autoloaded, expires automatically) and only its random id travels in the cron args.
 */
final class RetryQueue {

	public const string HOOK = 'reguest_wp_retry_delivery';

	public const string FAILURES_OPTION = 'reguest_wp_delivery_failures';

	private const string TRANSIENT_PREFIX = 'reguest_wp_retry_';

	/** Delay before retry n, in seconds: 5 min, 15 min, 60 min. */
	private const array DELAYS = [
		1 => 300,
		2 => 900,
		3 => 3600,
	];

	/** Upper bound for keeping a queued payload, even if the cron event got lost. */
	private const int PAYLOAD_TTL = DAY_IN_SECONDS;

	/**
	 * @param array<array-key, mixed> $payload
	 */
	#[\NoDiscard]
	public static function enqueue( array $payload ): bool {
		$json = wp_json_encode( $payload );
		if ( false === $json ) {
			return false;
		}

		$id = bin2hex( random_bytes( 16 ) );
		if ( ! set_transient( self::TRANSIENT_PREFIX . $id, $json, self::PAYLOAD_TTL ) ) {
			return false;
		}

		if ( ! self::schedule( $id, 1 ) ) {
			delete_transient( self::TRANSIENT_PREFIX . $id );
			return false;
		}

		return true;
	}

	/**
	 * WP-Cron callback.
	 */
	public static function handle( mixed $id, mixed $retry ): void {
		if ( ! is_string( $id ) || 1 !== preg_match( '/^[a-f0-9]{32}$/', $id ) || ! is_int( $retry ) ) {
			return;
		}

		$options = OptionsRepository::load();
		$logger  = new WpLogger( $options->debug );
		$key     = self::TRANSIENT_PREFIX . $id;
		$json    = get_transient( $key );

		if ( ! is_string( $json ) ) {
			$logger->log( 'Retry skipped: queued request has expired or was already processed.' );
			return;
		}

		$payload = json_decode( $json, true );
		if ( ! is_array( $payload ) ) {
			delete_transient( $key );
			$logger->log( 'Retry skipped: queued request is not valid JSON.' );
			return;
		}

		$endpoint = ApiEndpoint::from_string( $options->uri );
		$result   = DeliveryResult::TransientFailure;

		try {
			if ( $options->is_configured() && null !== $endpoint ) {
				$client = new ApiClient( $endpoint, $options->username, $options->password, $logger, $options->debug );
				$result = $client->send( $payload );
			} else {
				$logger->log( 'Retry postponed: plugin not configured.' );
			}
		} catch ( \Throwable $e ) {
			$logger->log( 'Retry failed unexpectedly: ' . $e::class . ': ' . $e->getMessage() );
		}

		if ( DeliveryResult::Success === $result ) {
			delete_transient( $key );
			$logger->log( "Queued request delivered (retry {$retry})." );
			return;
		}

		$next = $retry + 1;
		if ( DeliveryResult::TransientFailure === $result && isset( self::DELAYS[ $next ] ) ) {
			// Refresh the TTL so the payload outlives the next attempt.
			set_transient( $key, $json, self::PAYLOAD_TTL );
			if ( self::schedule( $id, $next ) ) {
				$logger->log( "Retry {$retry} failed; next attempt scheduled." );
				return;
			}
		}

		delete_transient( $key );
		self::record_failure();
		$message = "Request could not be delivered after {$retry} retries and was discarded.";
		$logger->log( $message );
		if ( $options->debug ) {
			// Without debug mode the logger already writes to the PHP error log; a lost inquiry must always end up there.
			error_log( 'ReGuest Plugin: ' . $message );
		}
	}

	public static function failures(): DeliveryFailures {
		$stored = json_decode( (string) get_option( self::FAILURES_OPTION, '' ), true );
		if ( ! is_array( $stored ) || ! is_int( $stored['count'] ?? null ) || ! is_string( $stored['last'] ?? null ) ) {
			return new DeliveryFailures();
		}

		try {
			return new DeliveryFailures( $stored['count'], $stored['last'] );
		} catch ( \InvalidArgumentException ) {
			return new DeliveryFailures();
		}
	}

	public static function reset_failures(): void {
		delete_option( self::FAILURES_OPTION );
	}

	private static function record_failure(): void {
		// wp_date() returns false only for an invalid timezone setting; fall back to UTC then.
		$now      = wp_date( 'Y-m-d H:i:s' );
		$failures = self::failures()->with_failure_at( false !== $now ? $now : gmdate( 'Y-m-d H:i:s' ) );
		$json     = wp_json_encode(
			[
				'count' => $failures->count,
				'last'  => $failures->last,
			]
		);

		if ( false !== $json ) {
			update_option( self::FAILURES_OPTION, $json, false );
		}
	}

	private static function schedule( string $id, int $retry ): bool {
		$scheduled = wp_schedule_single_event( time() + self::DELAYS[ $retry ], self::HOOK, [ $id, $retry ], true );

		return true === $scheduled;
	}
}
