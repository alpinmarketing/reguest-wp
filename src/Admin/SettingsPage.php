<?php
declare(strict_types=1);

namespace AM\ReguestWp\Admin;

use AM\ReguestWp\Config\ApiEndpoint;
use AM\ReguestWp\Config\OptionsRepository;
use AM\ReguestWp\Delivery\RetryQueue;
use AM\ReguestWp\Logging\WpLogger;
use AM\ReguestWp\Plugin;
use AM\ReguestWp\Rest\WebhookController;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Reguest. Loaded in the admin context only.
 */
final class SettingsPage {

	public const string PAGE_SLUG = 'reguest-wp';

	private const string GROUP = 'reguest_wp_options_group';

	private const string SETTINGS_PAGE = 'reguest_wp';

	private const string CAPABILITY = 'manage_options';

	/** Label shown in the mapping dropdown, keyed by API field. */
	private const array API_FIELDS = [
		'EmailAddress'             => 'E-Mail (Required)',
		'ArrivalDate'              => 'Ankunft (Required)',
		'DepartureDate'            => 'Abreise (Required)',
		'MealType'                 => 'Verpflegung (Required, 0-6)',
		'GuestUserType'            => 'Gast-Typ (0: Person, 1: Firma, 2: Familie)',
		'Gender'                   => 'Geschlecht (0: unb, 1: m, 2: w, 3: d)',
		'Anrede'                   => 'Anrede (setzt Gender/GuestUserType)',
		'Title'                    => 'Titel',
		'FirstName'                => 'Vorname',
		'LastName'                 => 'Nachname',
		'FullName'                 => 'Vollständiger Name (ersetzt Vor-/Nachname)',
		'FamilyName'               => 'Familienname',
		'CompanyName'              => 'Firma',
		'BirthDate'                => 'Geburtsdatum',
		'StreetName'               => 'Straße',
		'PostalCode'               => 'Postleitzahl',
		'CityName'                 => 'Stadt',
		'CountryCode'              => 'Ländercode (ISO 3166-1 alpha-2)',
		'PhoneNumber'              => 'Telefonnummer',
		'MobileNumber'             => 'Mobilnummer',
		'FaxNumber'                => 'Faxnummer',
		'Text'                     => 'Nachricht / Text',
		'LanguageCode'             => 'Sprache (ISO 639-1)',
		'NewsletterSubscription'   => 'Newsletter-Anmeldung (true/false)',
		'AlternativeArrivalDate'   => 'Alternative Ankunft',
		'AlternativeDepartureDate' => 'Alternative Abreise',
		'OfferName'                => 'Angebotsname',
		'OfferCode'                => 'Angebots-Code',
		'ThirdPartyNotes'          => 'Notizen Dritter',
		'ForeignId'                => 'Externe Referenz-ID',
		'SourceOfBusiness'         => 'Herkunft (z.B. Website)',
		'Adults'                   => 'Erwachsene (für Zimmer)',
		'Children'                 => 'Kinder-Anzahl (für Zimmer)',
		'ChildrenAges'             => 'Alter der Kinder (kommagetrennt, für Zimmer)',
	];

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'add_menu' ] );
		add_action( 'admin_init', [ self::class, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue_assets' ] );
	}

	public static function add_menu(): void {
		add_options_page( 'Reguest API Settings', 'Reguest', self::CAPABILITY, self::PAGE_SLUG, [ self::class, 'render_page' ] );
	}

	public static function enqueue_assets( string $hook ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'reguest-wp-admin-style', Plugin::asset_url( 'admin/css/reguest-wp-admin-style.css' ), [], Plugin::version() );
		wp_enqueue_script( 'reguest-wp-admin-script', Plugin::asset_url( 'admin/js/reguest-wp-admin-script.js' ), [ 'jquery' ], Plugin::version(), true );
		wp_add_inline_script(
			'reguest-wp-admin-script',
			'window.reguestWp = ' . wp_json_encode(
				[
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'revealNonce' => wp_create_nonce( AdminActions::REVEAL_TOKEN_ACTION ),
				]
			) . ';',
			'before'
		);
	}

	public static function register_settings(): void {
		register_setting(
			self::GROUP,
			OptionsRepository::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ self::class, 'sanitize' ],
				'default'           => [],
			]
		);

		add_settings_section( 'reguest_wp_main_section', 'API Credentials', '__return_null', self::SETTINGS_PAGE );
		add_settings_field( 'reguest_wp_active', 'Plugin aktiv', [ self::class, 'field_active' ], self::SETTINGS_PAGE, 'reguest_wp_main_section' );
		add_settings_field( 'reguest_wp_debug', 'Debug Modus', [ self::class, 'field_debug' ], self::SETTINGS_PAGE, 'reguest_wp_main_section' );
		add_settings_field( 'reguest_wp_test_mode', 'Testmodus', [ self::class, 'field_test_mode' ], self::SETTINGS_PAGE, 'reguest_wp_main_section' );
		add_settings_field( 'reguest_wp_username', 'Benutzername', [ self::class, 'field_text' ], self::SETTINGS_PAGE, 'reguest_wp_main_section', [ 'id' => 'username', 'type' => 'text' ] );
		add_settings_field( 'reguest_wp_password', 'Passwort', [ self::class, 'field_password' ], self::SETTINGS_PAGE, 'reguest_wp_main_section' );
		add_settings_field( 'reguest_wp_uri', 'API Link', [ self::class, 'field_text' ], self::SETTINGS_PAGE, 'reguest_wp_main_section', [ 'id' => 'uri', 'type' => 'url' ] );

		add_settings_section( 'reguest_wp_form_section', 'Form Field Mapping', '__return_null', self::SETTINGS_PAGE );
		add_settings_field( 'reguest_wp_form_mapping', 'API Field => Form Field', [ self::class, 'field_mapping' ], self::SETTINGS_PAGE, 'reguest_wp_form_section' );

		add_settings_section( 'reguest_wp_webhook_section', 'Webhook Endpoint', '__return_null', self::SETTINGS_PAGE );
		add_settings_field( 'reguest_wp_webhook_url', 'Webhook URL', [ self::class, 'field_webhook_url' ], self::SETTINGS_PAGE, 'reguest_wp_webhook_section' );
		add_settings_field( 'reguest_wp_webhook_token', 'Webhook Token', [ self::class, 'field_webhook_token' ], self::SETTINGS_PAGE, 'reguest_wp_webhook_section' );
	}

	/**
	 * Settings API sanitize callback (nonce and capability are checked by options.php).
	 *
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $input ): array {
		$stored = OptionsRepository::raw();
		$input  = is_array( $input ) ? $input : [];

		$sanitized = [
			'active'    => isset( $input['active'] ) ? '1' : null,
			'debug'     => isset( $input['debug'] ) ? '1' : null,
			'test_mode' => isset( $input['test_mode'] ) ? '1' : null,
			'username'  => is_string( $input['username'] ?? null ) ? sanitize_text_field( $input['username'] ) : '',
			'uri'       => self::sanitize_uri( $input['uri'] ?? null, $stored['uri'] ?? '' ),
		];

		// Only replace the stored password when a new value is submitted. CR/LF/NUL are
		// stripped because the password is sent as an HTTP header.
		$password              = $input['password'] ?? null;
		$sanitized['password'] = ( is_string( $password ) && '' !== $password )
			? str_replace( [ "\r", "\n", "\0" ], '', $password )
			: ( is_string( $stored['password'] ?? null ) ? $stored['password'] : '' );

		$sanitized['form_mapping'] = [];
		if ( is_array( $input['form_mapping'] ?? null ) ) {
			foreach ( $input['form_mapping'] as $key => $value ) {
				if ( is_scalar( $value ) ) {
					// sanitize_text_field preserves case (e.g. 'ArrivalDate'); sanitize_key() would lowercase it.
					$sanitized['form_mapping'][ sanitize_text_field( (string) $key ) ] = sanitize_text_field( (string) $value );
				}
			}
		}

		$token                      = is_string( $stored['webhook_token'] ?? null ) ? $stored['webhook_token'] : '';
		$sanitized['webhook_token'] = ( ! empty( $input['regenerate_token'] ) || '' === $token )
			? bin2hex( random_bytes( 32 ) )
			: $token;

		return $sanitized;
	}

	private static function sanitize_uri( mixed $value, mixed $previous ): string {
		$previous = is_string( $previous ) ? $previous : '';
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}

		$endpoint = ApiEndpoint::from_string( esc_url_raw( trim( $value ) ) );
		if ( null === $endpoint ) {
			add_settings_error( OptionsRepository::OPTION, 'reguest_wp_invalid_uri', 'Der API Link ist keine gültige http(s)-URL und wurde nicht gespeichert.' );
			return $previous;
		}

		if ( $endpoint->upgraded_to_https ) {
			add_settings_error( OptionsRepository::OPTION, 'reguest_wp_uri_https', 'Der API Link wurde auf https:// umgestellt, weil die Zugangsdaten verschlüsselt übertragen werden müssen.', 'warning' );
		}

		return $endpoint->base_url;
	}

	public static function field_active(): void {
		self::checkbox( 'active' );
	}

	public static function field_debug(): void {
		self::checkbox( 'debug' );
		echo '<p class="description">Wenn aktiviert, werden detaillierte Fehler und Nachrichten auf dieser Seite protokolliert. Das Log enthält personenbezogene Daten der Anfragen. Im Live-Betrieb sollte dies deaktiviert sein, Fehler werden dann im Standard-Server-Log gespeichert.</p>';
	}

	public static function field_test_mode(): void {
		self::checkbox( 'test_mode' );
		echo '<p class="description">Wenn aktiviert, wird der API-Aufruf nur simuliert und die Daten werden nicht gesendet. Die erstellten Daten werden im Debug-Log angezeigt (wenn der Debug-Modus ebenfalls aktiv ist).</p>';
	}

	/**
	 * @param array{id?: string, type?: string} $args
	 */
	public static function field_text( array $args ): void {
		$options = OptionsRepository::raw();
		$id      = $args['id'] ?? '';
		$type    = $args['type'] ?? 'text';
		$value   = is_scalar( $options[ $id ] ?? null ) ? (string) $options[ $id ] : '';

		printf(
			'<input type="%1$s" name="%2$s[%3$s]" value="%4$s" class="regular-text" />',
			esc_attr( $type ),
			esc_attr( OptionsRepository::OPTION ),
			esc_attr( $id ),
			esc_attr( $value )
		);
	}

	public static function field_password(): void {
		if ( OptionsRepository::load()->password_from_environment ) {
			printf(
				'<p class="description">Wird über <code>%s</code> (wp-config.php bzw. Umgebungsvariable) gesetzt.</p>',
				esc_html( OptionsRepository::PASSWORD_CONSTANT )
			);
			return;
		}

		// The stored password is never output (empty = unchanged).
		printf(
			'<input type="password" name="%s[password]" value="" placeholder="Zum Ändern neu eingeben" class="regular-text" autocomplete="new-password" />',
			esc_attr( OptionsRepository::OPTION )
		);
		printf(
			'<p class="description">Empfohlen: Passwort als Konstante <code>%s</code> in der wp-config.php hinterlegen.</p>',
			esc_html( OptionsRepository::PASSWORD_CONSTANT )
		);
	}

	public static function field_mapping(): void {
		$mappings = OptionsRepository::load()->form_mapping;
		$name     = OptionsRepository::OPTION . '[form_mapping]';

		echo '<div id="reguest_wp_form_mapping">';
		foreach ( $mappings as $key => $value ) {
			echo '<div class="mapping-row">';
			echo '<label for="reguest_wp_options_form_mapping_' . esc_attr( $key ) . '">' . esc_html( $key ) . '</label>';
			echo '<input type="text" id="reguest_wp_options_form_mapping_' . esc_attr( $key ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $value ) . '" placeholder="Form field name" data-key="' . esc_attr( $key ) . '" class="regular-text" />';
			echo '<button type="button" class="button button-secondary remove-mapping-row">Entfernen</button>';
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="reguest-wp-mapping-add">';
		echo '<select id="reguest_wp_prototypes">';
		echo '<option value="">-- API Feld auswählen --</option>';
		foreach ( self::API_FIELDS as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		echo '<button type="button" class="button prototype-button" data-func="add">Hinzufügen</button>';
		echo '</div>';
	}

	public static function field_webhook_url(): void {
		echo '<input type="text" value="' . esc_attr( rest_url( WebhookController::ROUTE_NAMESPACE . WebhookController::ROUTE ) ) . '" class="large-text" readonly />';
		echo '<p class="description">Diesen Link als Webhook-URL im Formular eintragen.</p>';
	}

	public static function field_webhook_token(): void {
		if ( OptionsRepository::load()->token_from_environment ) {
			printf(
				'<p class="description">Wird über <code>%s</code> (wp-config.php bzw. Umgebungsvariable) gesetzt.</p>',
				esc_html( OptionsRepository::TOKEN_CONSTANT )
			);
			return;
		}

		// The token is not part of the page source; it is loaded on demand (nonce + capability).
		echo '<div class="reguest-wp-token">';
		echo '<input type="password" id="reguest-wp-webhook-token" value="" placeholder="••••••••••••••••" class="large-text" readonly autocomplete="off" />';
		echo '<button type="button" class="button" id="reguest-wp-reveal-token">Anzeigen</button>';
		echo '<button type="button" class="button" id="reguest-wp-copy-token">Kopieren</button>';
		echo '</div>';
		echo '<label class="reguest-wp-regenerate">';
		echo '<input type="checkbox" name="' . esc_attr( OptionsRepository::OPTION ) . '[regenerate_token]" value="1" /> ';
		echo 'Token neu generieren (beim nächsten Speichern)';
		echo '</label>';
		echo '<p class="description">Diesen Token als Webhook-Token im Formular eintragen. Eine Änderung erfordert die Aktualisierung aller verbundenen Formulare.</p>';
	}

	public static function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$options  = OptionsRepository::load();
		$failures = RetryQueue::failures();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a nonce-verified redirect.
		$notice = isset( $_GET['reguest_wp_notice'] ) ? sanitize_key( wp_unslash( $_GET['reguest_wp_notice'] ) ) : '';
		?>
		<div class="wrap reguest-wp-settings-form">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php if ( 'log_cleared' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p>Debug-Log wurde geleert.</p></div>
			<?php elseif ( 'failures_reset' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p>Hinweis zurückgesetzt.</p></div>
			<?php endif; ?>

			<?php if ( $failures['count'] > 0 ) : ?>
				<div class="notice notice-error">
					<p>
						<?php
						printf(
							'%1$d Anfrage(n) konnten auch nach mehreren Versuchen nicht an Re:Guest übertragen werden (zuletzt: %2$s). Details im Server-Log bzw. Debug-Log.',
							(int) $failures['count'],
							esc_html( $failures['last'] )
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( AdminActions::RESET_FAILURES_ACTION ); ?>" />
						<?php wp_nonce_field( AdminActions::RESET_FAILURES_ACTION ); ?>
						<p><button type="submit" class="button button-secondary">Hinweis zurücksetzen</button></p>
					</form>
				</div>
			<?php endif; ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SETTINGS_PAGE );
				submit_button( 'Änderungen speichern' );
				?>
			</form>

			<?php if ( $options->debug ) : ?>
				<hr>
				<h2>Debug Log</h2>
				<p>Hier werden die letzten 100 Einträge angezeigt, die bei der Kommunikation mit der Re:Guest API aufgetreten sind.</p>
				<?php
				$logs = get_transient( WpLogger::TRANSIENT );
				if ( is_array( $logs ) && [] !== $logs ) :
					?>
					<textarea readonly class="reguest-wp-log"><?php echo esc_textarea( implode( "\n", array_filter( $logs, 'is_string' ) ) ); ?></textarea>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( AdminActions::CLEAR_LOG_ACTION ); ?>" />
						<?php wp_nonce_field( AdminActions::CLEAR_LOG_ACTION ); ?>
						<p><button type="submit" class="button button-secondary">Log leeren</button></p>
					</form>
				<?php else : ?>
					<p>Das Log ist leer.</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function checkbox( string $key ): void {
		printf(
			'<input type="checkbox" name="%1$s[%2$s]" value="1" %3$s />',
			esc_attr( OptionsRepository::OPTION ),
			esc_attr( $key ),
			checked( ! empty( OptionsRepository::raw()[ $key ] ), true, false )
		);
	}
}
