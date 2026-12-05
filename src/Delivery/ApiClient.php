<?php
declare(strict_types=1);

namespace AM\ReguestWp\Delivery;

use AM\ReguestWp\Config\ApiEndpoint;
use AM\ReguestWp\Logging\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Sends a request body to POST {base}/v1/ReGuest/Requests.
 */
final readonly class ApiClient {

	private const int TIMEOUT = 15;

	private const int MAX_REDIRECTS = 3;

	private const int MAX_LOGGED_BODY = 500;

	public function __construct(
		private ApiEndpoint $endpoint,
		private string $username,
		#[\SensitiveParameter] private string $password,
		private Logger $logger,
		private bool $debug,
	) {}

	/**
	 * @param array<array-key, mixed> $payload Request body (see GuestRequest::to_api_array()).
	 */
	#[\NoDiscard]
	public function send( array $payload ): DeliveryResult {
		$json = wp_json_encode( $payload );
		if ( false === $json ) {
			$this->logger->log( 'json_encode failed: ' . json_last_error_msg() );
			return DeliveryResult::PermanentFailure;
		}

		if ( $this->debug ) {
			$this->logger->log( "API Request Payload:\n" . (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		}

		try {
			// wp_safe_remote_post() blocks loopback, private and metadata IPs (SSRF).
			$response = wp_safe_remote_post(
				$this->endpoint->requests_url(),
				[
					'timeout'     => self::TIMEOUT,
					'redirection' => self::MAX_REDIRECTS,
					'headers'     => [
						'Content-Type'  => 'application/json',
						'User-Agent'    => 'ReguestWordpressApiClient/1.0',
						'Username'      => $this->username,
						'Password'      => $this->password,
						'ServiceAction' => 'Add',
					],
					'body'        => $json,
				]
			);
		} catch ( \Throwable $e ) {
			$this->logger->log( 'HTTP Error: ' . $e->getMessage() );
			return DeliveryResult::TransientFailure;
		}

		if ( is_wp_error( $response ) ) {
			$this->logger->log( 'HTTP Error: ' . $response->get_error_message() );
			return DeliveryResult::TransientFailure;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );

		if ( $this->debug ) {
			$this->logger->log( "API Response (HTTP {$status}):\n" . $body );
		}

		if ( $status < 200 || $status >= 300 ) {
			if ( ! $this->debug ) {
				$details = json_decode( $body, true );
				$message = ( is_array( $details ) && is_string( $details['ExceptionMessage'] ?? null ) )
					? 'API Error: ' . $details['ExceptionMessage']
					: 'Raw Response: ' . mb_substr( $body, 0, self::MAX_LOGGED_BODY );
				$this->logger->log( "HTTP Error: Status code {$status}. " . $message );
			}
			return DeliveryResult::from_http_status( $status );
		}

		$decoded = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$this->logger->log( 'JSON Decode Error: ' . json_last_error_msg() );
			return DeliveryResult::PermanentFailure;
		}

		$success = is_array( $decoded ) && true === ( $decoded['Success'] ?? null );

		if ( $this->debug ) {
			$this->logger->log( 'API Call Result: ' . ( $success ? 'Success' : 'Failure' ) );
		}

		return $success ? DeliveryResult::Success : DeliveryResult::PermanentFailure;
	}
}
