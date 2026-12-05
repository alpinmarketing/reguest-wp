<?php
declare(strict_types=1);

namespace AM\ReguestWp\Delivery;

/**
 * Requests that could not be delivered even after all retries.
 */
final readonly class DeliveryFailures {

	/**
	 * @param string $last Local time of the last failure (Y-m-d H:i:s), empty if none.
	 */
	public function __construct(
		public int $count = 0,
		public string $last = '',
	) {
		if ( $count < 0 ) {
			throw new \InvalidArgumentException( 'The failure count must not be negative.' );
		}
		if ( '' !== $last && false === \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $last ) ) {
			throw new \InvalidArgumentException( 'The last failure time must use the format Y-m-d H:i:s.' );
		}
	}

	/**
	 * One more failure at the given time.
	 */
	#[\NoDiscard]
	public function with_failure_at( string $time ): self {
		return clone( $this, [ 'count' => $this->count + 1, 'last' => $time ] );
	}

	public function has_failures(): bool {
		return $this->count > 0;
	}
}
