<?php
declare(strict_types=1);

namespace AM\ReguestWp\Domain;

/**
 * The submitted form data cannot be turned into a valid Re:Guest request.
 * Messages contain field names and counts only (no personal data) and are safe to log.
 */
final class InvalidGuestRequest extends \DomainException {

	public static function missing_field( string $field ): self {
		return new self( "Aborting send. Required API field '{$field}' is missing or empty. Please check your form mapping in the settings." );
	}

	public static function invalid_email(): self {
		return new self( 'Aborting send due to invalid email address format.' );
	}

	public static function invalid_date(): self {
		return new self( 'Aborting send due to invalid date for comparison.' );
	}

	public static function date_order( string $from_field, string $to_field ): self {
		return new self( "Aborting send. {$to_field} must be after {$from_field}." );
	}

	public static function children_mismatch( int $children, int $ages ): self {
		return new self( "Aborting send. Mismatch between number of children ({$children}) and provided ages ({$ages})." );
	}
}
