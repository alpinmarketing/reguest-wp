<?php
declare(strict_types=1);

namespace AM\ReguestWp\Config;

use Uri\Rfc3986\Uri;

/**
 * Validated Re:Guest base URL. Plain http:// is upgraded to https:// because the
 * credentials are sent as request headers.
 */
final readonly class ApiEndpoint {

	private const string REQUESTS_PATH = '/v1/ReGuest/Requests';

	private function __construct(
		public string $base_url,
		public bool $upgraded_to_https,
	) {}

	#[\NoDiscard]
	public static function from_string( string $url ): ?self {
		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}

		try {
			$uri = Uri::parse( $url );
			if ( null === $uri ) {
				return null;
			}

			$scheme = strtolower( (string) $uri->getScheme() );
			$host   = (string) $uri->getHost();
			if ( '' === $host || ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
				return null;
			}

			$upgraded = 'http' === $scheme;
			if ( $upgraded ) {
				$uri = $uri->withScheme( 'https' );
				if ( 80 === $uri->getPort() ) {
					$uri = $uri->withPort( null );
				}
			}

			// Query and fragment make no sense for a base URL and would break the appended path.
			$uri = $uri->withQuery( null )->withFragment( null );

			return new self( rtrim( $uri->toString(), '/' ), $upgraded );
		} catch ( \Throwable ) {
			return null;
		}
	}

	public function requests_url(): string {
		return $this->base_url . self::REQUESTS_PATH;
	}
}
