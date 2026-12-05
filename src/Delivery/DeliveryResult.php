<?php
declare(strict_types=1);

namespace AM\ReguestWp\Delivery;

enum DeliveryResult {

	case Success;

	/** Network error, timeout, HTTP 408/429/5xx: worth retrying later. */
	case TransientFailure;

	/** Rejected by the API (4xx, Success=false, invalid response): retrying will not help. */
	case PermanentFailure;

	public static function from_http_status( int $status ): self {
		return ( 0 === $status || 408 === $status || 429 === $status || $status >= 500 )
			? self::TransientFailure
			: self::PermanentFailure;
	}
}
