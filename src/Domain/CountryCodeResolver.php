<?php
declare(strict_types=1);

namespace AM\ReguestWp\Domain;

/**
 * Maps (German) country names to ISO 3166-1 alpha-2 codes.
 */
final readonly class CountryCodeResolver {

	private const array COUNTRY_MAP = [
		'deutschland'    => 'DE',
		'österreich'     => 'AT',
		'schweiz'        => 'CH',
		'belgien'        => 'BE',
		'bulgarien'      => 'BG',
		'kroatien'       => 'HR',
		'tschechien'     => 'CZ',
		'dänemark'       => 'DK',
		'estland'        => 'EE',
		'finnland'       => 'FI',
		'frankreich'     => 'FR',
		'griechenland'   => 'GR',
		'ungarn'         => 'HU',
		'irland'         => 'IE',
		'italien'        => 'IT',
		'lettland'       => 'LV',
		'litauen'        => 'LT',
		'luxemburg'      => 'LU',
		'malta'          => 'MT',
		'niederlande'    => 'NL',
		'polen'          => 'PL',
		'portugal'       => 'PT',
		'rumänien'       => 'RO',
		'slowakei'       => 'SK',
		'slowenien'      => 'SI',
		'spanien'        => 'ES',
		'schweden'       => 'SE',
		'zypern'         => 'CY',
		'united kingdom' => 'GB',
		'usa'            => 'US',
	];

	/**
	 * Two-letter input is taken as ISO code; otherwise the name is looked up.
	 */
	public function resolve( string $value ): ?string {
		if ( 1 === preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
			return strtoupper( $value );
		}

		// mb_strtolower handles Ö, ü etc. independent of the server locale.
		return self::COUNTRY_MAP[ mb_strtolower( trim( $value ), 'UTF-8' ) ] ?? null;
	}
}
