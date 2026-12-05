<?php
declare(strict_types=1);

namespace AM\ReguestWp\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide fixed-window limit for authenticated webhook calls. Protects the
 * Re:Guest account against form-spam floods or a leaked token.
 */
final class RateLimiter {

	private const string TRANSIENT_PREFIX = 'reguest_wp_rate_';

	private const int DEFAULT_PER_MINUTE = 30;

	#[\NoDiscard]
	public static function attempt(): bool {
		/**
		 * Maximum accepted webhook calls per minute (0 disables the limit).
		 *
		 * @param int $limit
		 */
		$limit = apply_filters( 'reguest_wp_rate_limit_per_minute', self::DEFAULT_PER_MINUTE );
		$limit = is_numeric( $limit ) ? (int) $limit : self::DEFAULT_PER_MINUTE;
		if ( $limit <= 0 ) {
			return true;
		}

		$key   = self::TRANSIENT_PREFIX . intdiv( time(), MINUTE_IN_SECONDS );
		$count = get_transient( $key );
		$count = is_numeric( $count ) ? (int) $count : 0;

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );

		return true;
	}
}
