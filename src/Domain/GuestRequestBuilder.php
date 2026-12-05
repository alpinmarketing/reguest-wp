<?php
declare(strict_types=1);

namespace AM\ReguestWp\Domain;

use AM\ReguestWp\Logging\Logger;

/**
 * Turns a raw webhook submission plus the admin field mapping into a GuestRequest.
 * Pure PHP: no WordPress dependencies.
 */
final readonly class GuestRequestBuilder {

	/** Known API keys; admin-entered mapping keys are matched case-insensitively. */
	private const array KNOWN_API_KEYS = [
		'EmailAddress', 'ArrivalDate', 'DepartureDate', 'MealType', 'GuestUserType',
		'Gender', 'Anrede', 'Title', 'FirstName', 'LastName', 'FullName', 'FamilyName',
		'CompanyName', 'BirthDate', 'StreetName', 'PostalCode', 'CityName', 'CountryCode',
		'PhoneNumber', 'MobileNumber', 'FaxNumber', 'Text', 'LanguageCode',
		'NewsletterSubscription', 'AlternativeArrivalDate', 'AlternativeDepartureDate',
		'OfferName', 'OfferCode', 'ThirdPartyNotes', 'ForeignId', 'SourceOfBusiness',
		'Adults', 'Children', 'ChildrenAges',
	];

	private const array DATE_FIELDS = [ 'ArrivalDate', 'DepartureDate', 'AlternativeArrivalDate', 'AlternativeDepartureDate', 'BirthDate' ];

	private const array BOOLEAN_FIELDS = [ 'NewsletterSubscription' ];

	public function __construct(
		private Logger $logger,
		private CountryCodeResolver $countries = new CountryCodeResolver(),
	) {}

	/**
	 * @param array<array-key, mixed> $form    Raw submission (form field name => value).
	 * @param array<string, string>   $mapping API field => form field name.
	 * @param string|null             $locale  Submission locale (e.g. "de_DE"), lower priority than a mapped LanguageCode.
	 *
	 * @throws InvalidGuestRequest When required data is missing or inconsistent.
	 */
	public function build( array $form, array $mapping, ?string $locale = null ): GuestRequest {
		$key_map = [];
		foreach ( self::KNOWN_API_KEYS as $key ) {
			$key_map[ strtolower( $key ) ] = $key;
		}

		/** @var array<string, scalar|null> $fields */
		$fields   = [];
		$salutation = null;
		$adults   = null;
		$children = null;
		$ages     = null;

		foreach ( $mapping as $api_key => $form_field ) {
			if ( '' === $form_field || '0' === $form_field || ! isset( $form[ $form_field ] ) || '' === $form[ $form_field ] ) {
				continue;
			}

			$key   = $key_map[ strtolower( $api_key ) ] ?? $api_key;
			$value = $form[ $form_field ];

			if ( 'Anrede' === $key ) {
				// Not a direct API field; resolves to Gender after the loop.
				$salutation = $value;
			} elseif ( 'CountryCode' === $key ) {
				$country = self::first( $value );
				if ( ! is_string( $country ) || '' === $country ) {
					$this->logger->log( 'Invalid value received for CountryCode; expected a string. Value skipped.' );
					continue;
				}
				$code = $this->countries->resolve( $country );
				if ( null === $code ) {
					$this->logger->log( "Country name '{$country}' could not be mapped to an ISO code and was skipped." );
					continue;
				}
				$fields[ $key ] = $code;
			} elseif ( in_array( $key, self::DATE_FIELDS, true ) ) {
				$fields[ $key ] = $this->normalize_date( $key, self::first( $value ) );
			} elseif ( 'ChildrenAges' === $key ) {
				$ages = self::parse_ages( $value );
			} elseif ( 'Adults' === $key ) {
				$adults = self::to_int( $value );
			} elseif ( 'Children' === $key ) {
				$children = self::to_int( $value );
			} elseif ( in_array( $key, self::BOOLEAN_FIELDS, true ) ) {
				$fields[ $key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			} else {
				$fields[ $key ] = is_array( $value ) ? self::implode_scalars( ', ', $value ) : ( is_scalar( $value ) ? $value : null );
			}
		}

		$gender = self::gender_from_salutation( $salutation );
		if ( null !== $gender ) {
			$fields['Gender'] = $gender;
		}

		if ( empty( $fields['EmailAddress'] ) ) {
			throw InvalidGuestRequest::missing_field( 'EmailAddress' );
		}
		if ( empty( $fields['ArrivalDate'] ) ) {
			throw InvalidGuestRequest::missing_field( 'ArrivalDate' );
		}
		if ( empty( $fields['DepartureDate'] ) ) {
			throw InvalidGuestRequest::missing_field( 'DepartureDate' );
		}

		// The number of ages provided is authoritative; overrides any manually entered Children count.
		if ( null !== $ages && [] !== $ages ) {
			$children = count( $ages );
		}

		$occupancy = ( null !== $adults || null !== $children || null !== $ages )
			? new RoomOccupancy( $adults, $children, $ages )
			: null;

		// A mapped LanguageCode wins over the submission locale; both are reduced to ISO 639-1.
		$language = $fields['LanguageCode'] ?? $locale;
		$language = is_scalar( $language ) ? strtolower( substr( trim( (string) $language ), 0, 2 ) ) : '';

		return new GuestRequest(
			email_address: (string) $fields['EmailAddress'],
			arrival_date: (string) $fields['ArrivalDate'],
			departure_date: (string) $fields['DepartureDate'],
			language_code: '' === $language ? null : $language,
			room_occupancy: $occupancy,
			fields: $fields,
		);
	}

	/**
	 * Some form plugins submit single values as one-element arrays.
	 */
	private static function first( mixed $value ): mixed {
		return is_array( $value ) ? ( $value[0] ?? null ) : $value;
	}

	private function normalize_date( string $key, mixed $value ): ?string {
		$value = is_scalar( $value ) ? (string) $value : '';

		// new DateTimeImmutable('') would silently resolve to "now".
		if ( '' !== $value ) {
			try {
				return ( new \DateTimeImmutable( $value ) )->format( 'Y-m-d' );
			} catch ( \Exception ) {
				// Logged below.
			}
		}

		$this->logger->log( "Invalid date format for {$key}; value skipped." );

		return null;
	}

	/**
	 * @return list<int>
	 */
	private static function parse_ages( mixed $value ): array {
		$ages = is_array( $value ) ? self::implode_scalars( ',', $value ) : ( is_scalar( $value ) ? (string) $value : '' );
		$ages = array_filter( preg_split( '/[,\s\.]+/', $ages ) ?: [], 'is_numeric' );

		return array_map( 'intval', array_values( $ages ) );
	}

	private static function to_int( mixed $value ): int {
		if ( is_array( $value ) ) {
			return [] === $value ? 0 : 1;
		}

		return is_scalar( $value ) ? (int) $value : 0;
	}

	/**
	 * @param array<array-key, mixed> $values
	 */
	private static function implode_scalars( string $separator, array $values ): string {
		return implode( $separator, array_map( static fn ( mixed $v ): string => is_scalar( $v ) ? (string) $v : '', $values ) );
	}

	private static function gender_from_salutation( mixed $salutation ): ?int {
		$salutation = self::first( $salutation );
		if ( ! is_string( $salutation ) || '' === $salutation ) {
			return null;
		}

		// Some form plugins wrap values in {}; strip braces and spaces before matching.
		return match ( strtolower( trim( $salutation, ' {}' ) ) ) {
			'herr', 'mr'        => 1,
			'frau', 'mrs', 'ms' => 2,
			default             => null,
		};
	}
}
