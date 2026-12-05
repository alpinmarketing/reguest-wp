<?php
declare(strict_types=1);

namespace AM\ReguestWp;

use AM\ReguestWp\Admin\AdminActions;
use AM\ReguestWp\Admin\SettingsPage;
use AM\ReguestWp\Delivery\RetryQueue;
use AM\ReguestWp\Migration\MigrationManager;
use AM\ReguestWp\Rest\WebhookController;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap: registers hooks only; services are instantiated lazily in their context.
 */
final class Plugin {

	public const string VERSION = '26.12.05.1';

	private static string $file = '';

	public static function boot( string $file ): void {
		self::$file = $file;

		add_action( 'rest_api_init', [ WebhookController::class, 'register' ] );

		// Callback is a static method; nothing is instantiated until WP-Cron fires the event.
		add_action( RetryQueue::HOOK, [ RetryQueue::class, 'handle' ], 10, 2 );

		if ( is_admin() ) {
			// Priority 5: migrations run before the settings are registered.
			add_action( 'admin_init', [ MigrationManager::class, 'maybe_migrate' ], 5 );
			SettingsPage::register();
			AdminActions::register();
		}
	}

	public static function asset_url( string $path ): string {
		return plugins_url( $path, self::$file );
	}
}
