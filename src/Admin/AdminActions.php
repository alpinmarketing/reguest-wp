<?php
declare(strict_types=1);

namespace AM\ReguestWp\Admin;

use AM\ReguestWp\Config\OptionsRepository;
use AM\ReguestWp\Delivery\RetryQueue;
use AM\ReguestWp\Logging\WpLogger;

defined( 'ABSPATH' ) || exit;

/**
 * State-changing admin actions (POST via admin-post.php) and the token reveal (AJAX).
 * Each checks nonce and capability.
 */
final class AdminActions {

	public const string CLEAR_LOG_ACTION = 'reguest_wp_clear_log';

	public const string RESET_FAILURES_ACTION = 'reguest_wp_reset_failures';

	public const string REVEAL_TOKEN_ACTION = 'reguest_wp_reveal_token';

	private const string CAPABILITY = 'manage_options';

	public static function register(): void {
		add_action( 'admin_post_' . self::CLEAR_LOG_ACTION, [ self::class, 'clear_log' ] );
		add_action( 'admin_post_' . self::RESET_FAILURES_ACTION, [ self::class, 'reset_failures' ] );
		add_action( 'wp_ajax_' . self::REVEAL_TOKEN_ACTION, [ self::class, 'reveal_token' ] );
	}

	public static function clear_log(): void {
		self::authorize( self::CLEAR_LOG_ACTION );
		delete_transient( WpLogger::TRANSIENT );
		self::redirect_back( 'log_cleared' );
	}

	public static function reset_failures(): void {
		self::authorize( self::RESET_FAILURES_ACTION );
		RetryQueue::reset_failures();
		self::redirect_back( 'failures_reset' );
	}

	public static function reveal_token(): void {
		check_ajax_referer( self::REVEAL_TOKEN_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}

		$options = OptionsRepository::load();
		if ( $options->token_from_environment || '' === $options->webhook_token ) {
			wp_send_json_error( null, 404 );
		}

		nocache_headers();
		wp_send_json_success( [ 'token' => $options->webhook_token ] );
	}

	private static function authorize( string $action ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( 'Keine Berechtigung.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( $action );
	}

	private static function redirect_back( string $notice ): never {
		wp_safe_redirect(
			add_query_arg(
				[
					'page'              => SettingsPage::PAGE_SLUG,
					'reguest_wp_notice' => $notice,
				],
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
