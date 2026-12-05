<?php
declare(strict_types=1);

namespace AM\ReguestWp\Domain;

/**
 * A validated Re:Guest request (POST /v1/ReGuest/Requests).
 *
 * Required and cross-validated fields are typed properties; the remaining optional
 * API fields (freely mappable by the admin) are carried as a scalar map.
 */
final readonly class GuestRequest {

	private const string DATE_FORMAT = '!Y-m-d';

	/** Keys owned by typed properties or forced values; never taken from $fields. */
	private const array RESERVED_KEYS = [
		'EmailAddress',
		'ArrivalDate',
		'DepartureDate',
		'LanguageCode',
		'RoomOccupancies',
		'MealType',
		'GuestUserType',
	];

	/** GuestUserType is always 0 (Person); persons use FirstName/LastName per API docs. */
	private const array PERSON_EXCLUDED_KEYS = [ 'CompanyName', 'FamilyName' ];

	/**
	 * @param array<string, scalar|null> $fields Optional API fields (e.g. FirstName, Gender, BirthDate).
	 */
	public function __construct(
		public string $email_address,
		public string $arrival_date,
		public string $departure_date,
		public ?string $language_code = null,
		public ?RoomOccupancy $room_occupancy = null,
		public array $fields = [],
	) {
		if ( false === filter_var( $email_address, FILTER_VALIDATE_EMAIL ) ) {
			throw InvalidGuestRequest::invalid_email();
		}

		if ( ! self::is_before( $arrival_date, $departure_date ) ) {
			throw InvalidGuestRequest::date_order( 'ArrivalDate', 'DepartureDate' );
		}

		$alt_arrival   = $fields['AlternativeArrivalDate'] ?? null;
		$alt_departure = $fields['AlternativeDepartureDate'] ?? null;
		if ( is_string( $alt_arrival ) && is_string( $alt_departure ) && ! self::is_before( $alt_arrival, $alt_departure ) ) {
			throw InvalidGuestRequest::date_order( 'AlternativeArrivalDate', 'AlternativeDepartureDate' );
		}
	}

	/**
	 * Request body as expected by the Re:Guest API (PascalCase keys).
	 *
	 * @return array<string, mixed>
	 */
	public function to_api_array(): array {
		$data = [ 'Gender' => 0 ];

		foreach ( $this->fields as $key => $value ) {
			if ( ! in_array( $key, self::RESERVED_KEYS, true ) && ! in_array( $key, self::PERSON_EXCLUDED_KEYS, true ) ) {
				$data[ $key ] = $value;
			}
		}

		$data['EmailAddress']  = $this->email_address;
		$data['ArrivalDate']   = $this->arrival_date;
		$data['DepartureDate'] = $this->departure_date;

		if ( null !== $this->language_code ) {
			$data['LanguageCode'] = $this->language_code;
		}
		if ( null !== $this->room_occupancy ) {
			$data['RoomOccupancies'] = [ $this->room_occupancy->to_api_array() ];
		}

		$data['MealType']      = 0;
		$data['GuestUserType'] = 0;

		return $data;
	}

	/**
	 * @throws InvalidGuestRequest When a date is not in Y-m-d format.
	 */
	private static function is_before( string $from, string $to ): bool {
		$from_date = \DateTimeImmutable::createFromFormat( self::DATE_FORMAT, $from );
		$to_date   = \DateTimeImmutable::createFromFormat( self::DATE_FORMAT, $to );

		if ( false === $from_date || false === $to_date ) {
			throw InvalidGuestRequest::invalid_date();
		}

		return $from_date < $to_date;
	}
}
