<?php
declare(strict_types=1);

namespace AM\ReguestWp\Rest;

use AM\ReguestWp\Config\ApiEndpoint;
use AM\ReguestWp\Config\OptionsRepository;
use AM\ReguestWp\Delivery\ApiClient;
use AM\ReguestWp\Delivery\DeliveryResult;
use AM\ReguestWp\Delivery\RetryQueue;
use AM\ReguestWp\Domain\GuestRequestBuilder;
use AM\ReguestWp\Domain\InvalidGuestRequest;
use AM\ReguestWp\Logging\WpLogger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/reguest-wp/v1/submit
 *
 * Called server-to-server by form plugins. Authentication: header X-HF-Token
 * (random 256-bit token, constant-time comparison) in the permission_callback.
 */
final class WebhookController {

	public const string ROUTE_NAMESPACE = 'reguest-wp/v1';

	public const string ROUTE = '/submit';

	private const string REJECTION_LOGGED_TRANSIENT = 'reguest_wp_auth_fail_logged';

	public static function register(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ self::class, 'handle' ],
				'permission_callback' => [ self::class, 'authorize' ],
				'args'                => [
					// All other body fields are form-specific and defined by the admin field mapping.
					'_wp_locale' => [
						'description'       => 'Locale of the page the form was submitted from, e.g. de_DE.',
						'type'              => 'string',
						'required'          => false,
						'maxLength'         => 35,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	public static function authorize( WP_REST_Request $request ): true|WP_Error {
		$stored = OptionsRepository::load()->webhook_token;
		$sent   = $request->get_header( 'x-hf-token' ) ?? '';

		if ( '' === $stored || '' === $sent || ! hash_equals( $stored, $sent ) ) {
			self::log_rejection();
			return new WP_Error( 'reguest_wp_unauthorized', 'Unauthorized.', [ 'status' => 401 ] );
		}

		if ( ! RateLimiter::attempt() ) {
			return new WP_Error( 'reguest_wp_rate_limited', 'Too many requests.', [ 'status' => 429 ] );
		}

		return true;
	}

	public static function handle( WP_REST_Request $request ): WP_REST_Response {
		$options = OptionsRepository::load();
		$logger  = new WpLogger( $options->debug );

		$logger->log( 'Webhook received.' );

		if ( ! $options->is_configured() ) {
			$logger->log( 'Webhook rejected: plugin not configured (check Active, URI, Username, Password).' );
			return self::error( 'Plugin not configured.', 503 );
		}

		$endpoint = ApiEndpoint::from_string( $options->uri );
		if ( null === $endpoint ) {
			$logger->log( 'Configuration error: API Link is not a valid http(s) URL.' );
			return self::error( 'Server configuration error.', 503 );
		}

		$body = $request->get_json_params();
		// get_json_params() returns null on unparsable JSON despite its array docblock.
		if ( ! is_array( $body ) || [] === $body ) {
			$logger->log( 'Webhook rejected: empty or invalid JSON body.' );
			return self::error( 'Empty or invalid JSON body.', 400 );
		}
		unset( $body['_wp_locale'] );

		$locale = $request->get_param( '_wp_locale' );

		try {
			$guest_request = ( new GuestRequestBuilder( $logger ) )->build(
				$body,
				$options->form_mapping,
				is_string( $locale ) ? $locale : null
			);
			$payload       = $guest_request->to_api_array();

			if ( $options->test_mode ) {
				if ( $options->debug ) {
					$logger->log( "API Request Payload:\n" . (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				}
				$logger->log( 'TESTMODUS: API-Aufruf übersprungen.' );
				return new WP_REST_Response( [ 'success' => true ], 200 );
			}

			$client = new ApiClient( $endpoint, $options->username, $options->password, $logger, $options->debug );
			$result = $client->send( $payload );
		} catch ( InvalidGuestRequest $e ) {
			$logger->log( $e->getMessage() );
			return self::error( 'Invalid submission. Check debug log.', 422 );
		} catch ( \Throwable $e ) {
			$logger->log( 'Unexpected error: ' . $e::class . ': ' . $e->getMessage() );
			return self::error( 'API call failed. Check debug log.', 500 );
		}

		if ( DeliveryResult::Success === $result ) {
			return new WP_REST_Response( [ 'success' => true ], 200 );
		}

		if ( DeliveryResult::TransientFailure === $result && RetryQueue::enqueue( $payload ) ) {
			$logger->log( 'Re:Guest API temporarily unavailable; request queued for retry via WP-Cron.' );
			return new WP_REST_Response( [ 'success' => true, 'queued' => true ], 202 );
		}

		return self::error( 'API call failed. Check debug log.', 500 );
	}

	/**
	 * Logs failed authentication at most every 5 minutes, so unauthenticated
	 * requests cannot flood the log or cause a database write per request.
	 */
	private static function log_rejection(): void {
		if ( false !== get_transient( self::REJECTION_LOGGED_TRANSIENT ) ) {
			return;
		}

		set_transient( self::REJECTION_LOGGED_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
		( new WpLogger( OptionsRepository::load()->debug ) )->log(
			'Webhook rejected: token mismatch or missing. Further rejections are not logged for 5 minutes.'
		);
	}

	private static function error( string $message, int $status ): WP_REST_Response {
		return new WP_REST_Response( [ 'success' => false, 'error' => $message ], $status );
	}
}
