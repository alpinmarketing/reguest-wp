<?php
declare(strict_types=1);

namespace AM\ReguestWp\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the plugin settings. Secrets defined as wp-config.php constant or
 * environment variable take precedence over the values stored in wp_options.
 */
final class OptionsRepository {

	public const string OPTION = 'reguest_wp_options';

	public const string PASSWORD_CONSTANT = 'REGUEST_WP_PASSWORD';

	public const string TOKEN_CONSTANT = 'REGUEST_WP_WEBHOOK_TOKEN';

	public static function load(): Options {
		$raw = self::raw();

		$env_password = self::from_environment( self::PASSWORD_CONSTANT );
		$env_token    = self::from_environment( self::TOKEN_CONSTANT );

		$mapping = [];
		if ( is_array( $raw['form_mapping'] ?? null ) ) {
			foreach ( $raw['form_mapping'] as $api_key => $form_field ) {
				if ( is_scalar( $form_field ) ) {
					$mapping[ (string) $api_key ] = (string) $form_field;
				}
			}
		}

		return new Options(
			active: ! empty( $raw['active'] ),
			debug: ! empty( $raw['debug'] ),
			test_mode: ! empty( $raw['test_mode'] ),
			username: self::to_string( $raw['username'] ?? '' ),
			password: $env_password ?? self::to_string( $raw['password'] ?? '' ),
			uri: self::to_string( $raw['uri'] ?? '' ),
			form_mapping: $mapping,
			webhook_token: $env_token ?? self::to_string( $raw['webhook_token'] ?? '' ),
			password_from_environment: null !== $env_password,
			token_from_environment: null !== $env_token,
		);
	}

	/**
	 * Raw stored option, always an array.
	 *
	 * @return array<array-key, mixed>
	 */
	public static function raw(): array {
		$raw = get_option( self::OPTION, [] );

		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * Value of a wp-config.php constant or, if not defined, of an environment variable.
	 */
	public static function from_environment( string $name ): ?string {
		if ( defined( $name ) ) {
			$value = constant( $name );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}

		$value = getenv( $name );

		return ( is_string( $value ) && '' !== $value ) ? $value : null;
	}

	private static function to_string( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
