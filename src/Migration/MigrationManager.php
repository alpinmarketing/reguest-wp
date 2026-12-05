<?php
declare(strict_types=1);

namespace AM\ReguestWp\Migration;

use AM\ReguestWp\Config\ApiEndpoint;
use AM\ReguestWp\Config\OptionsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Versioned, transactional option migrations. Triggered in the admin context only.
 *
 * Version 1 and 2 are the former ad-hoc migrations; their legacy flags
 * (reguest_wp_migrated_v1/_v2) are honoured so they never run twice.
 */
final class MigrationManager {

	public const string VERSION_OPTION = 'reguest_wp_db_version';

	public const int TARGET_VERSION = 3;

	public static function maybe_migrate(): void {
		$current = self::current_version();
		if ( $current >= self::TARGET_VERSION ) {
			return;
		}

		global $wpdb;

		for ( $version = $current + 1; $version <= self::TARGET_VERSION; $version++ ) {
			$wpdb->query( 'START TRANSACTION' );
			try {
				self::run( $version );
				update_option( self::VERSION_OPTION, $version, true );
				$wpdb->query( 'COMMIT' );
			} catch ( \Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				// The options cache may hold values written inside the rolled-back transaction.
				wp_cache_supports( 'flush_group' ) ? wp_cache_flush_group( 'options' ) : wp_cache_flush();
				error_log( "ReGuest Plugin: migration {$version} failed and was rolled back: " . $e->getMessage() );
				return;
			}
		}
	}

	private static function current_version(): int {
		$stored = get_option( self::VERSION_OPTION, false );
		if ( is_numeric( $stored ) ) {
			return (int) $stored;
		}

		if ( get_option( 'reguest_wp_migrated_v2' ) ) {
			return 2;
		}

		return get_option( 'reguest_wp_migrated_v1' ) ? 1 : 0;
	}

	private static function run( int $version ): void {
		match ( $version ) {
			1 => self::migrate_webx_options(),
			2 => self::migrate_hotelfolio_options(),
			3 => self::normalize_options(),
			default => throw new \LogicException( 'Unknown migration version.' ),
		};
	}

	/**
	 * V1: webx_reguest_* individual options → reguest_wp_options.
	 */
	private static function migrate_webx_options(): void {
		if ( false === get_option( 'webx_reguest_username' ) ) {
			return;
		}

		$legacy = [
			'active'       => get_option( 'webx_reguest_active', null ),
			'username'     => get_option( 'webx_reguest_username', '' ),
			'password'     => get_option( 'webx_reguest_password', '' ),
			'uri'          => get_option( 'webx_reguest_uri', '' ),
			'form_mapping' => get_option( 'webx_reguest_form', [] ),
		];

		update_option( OptionsRepository::OPTION, self::fill_missing( OptionsRepository::raw(), $legacy ) );

		foreach ( [ 'webx_reguest_active', 'webx_reguest_username', 'webx_reguest_password', 'webx_reguest_uri', 'webx_reguest_form' ] as $old_option ) {
			delete_option( $old_option );
		}
	}

	/**
	 * V2: am_hotelfolio_reguest_options → reguest_wp_options (plugin rename).
	 */
	private static function migrate_hotelfolio_options(): void {
		$legacy = get_option( 'am_hotelfolio_reguest_options', false );
		if ( false === $legacy ) {
			return;
		}

		// Unreadable legacy data is left in place for manual inspection rather than deleted unseen.
		if ( ! is_array( $legacy ) ) {
			error_log( 'ReGuest Plugin: legacy option am_hotelfolio_reguest_options is not an array and was left untouched.' );
			return;
		}

		// reguest_wp_options may already exist (e.g. only with an auto-generated webhook token,
		// see v26.5.16). Its set values win; only empty or missing ones are filled from the legacy option.
		update_option( OptionsRepository::OPTION, self::fill_missing( OptionsRepository::raw(), $legacy ) );

		delete_option( 'am_hotelfolio_reguest_options' );
		delete_option( 'am_hotelfolio_reguest_migrated_to_v2_5' );
	}

	/**
	 * Values already set in $current are kept; empty (null, '', []) or missing keys are
	 * taken from $legacy. form_mapping is treated as a whole, not merged key by key.
	 *
	 * @param array<array-key, mixed> $current
	 * @param array<array-key, mixed> $legacy
	 * @return array<array-key, mixed>
	 */
	private static function fill_missing( array $current, array $legacy ): array {
		foreach ( $legacy as $key => $value ) {
			$is_empty_current = ! array_key_exists( $key, $current ) || null === $current[ $key ] || '' === $current[ $key ] || [] === $current[ $key ];
			$is_empty_legacy  = null === $value || '' === $value || [] === $value;

			if ( $is_empty_current && ! $is_empty_legacy ) {
				$current[ $key ] = $value;
			}
		}

		return $current;
	}

	/**
	 * V3: drop legacy flags, ensure a webhook token, upgrade the API link to https://.
	 */
	private static function normalize_options(): void {
		delete_option( 'reguest_wp_migrated_v1' );
		delete_option( 'reguest_wp_migrated_v2' );

		$options = OptionsRepository::raw();
		$changed = false;

		if ( ! is_string( $options['webhook_token'] ?? null ) || '' === $options['webhook_token'] ) {
			$options['webhook_token'] = bin2hex( random_bytes( 32 ) );
			$changed                  = true;
		}

		if ( is_string( $options['uri'] ?? null ) && '' !== $options['uri'] ) {
			$endpoint = ApiEndpoint::from_string( $options['uri'] );
			if ( null !== $endpoint && $endpoint->base_url !== $options['uri'] ) {
				$options['uri'] = $endpoint->base_url;
				$changed        = true;
			}
		}

		if ( $changed ) {
			// Direct write: the Settings API sanitize callback is registered later on admin_init.
			update_option( OptionsRepository::OPTION, $options );
		}
	}
}
