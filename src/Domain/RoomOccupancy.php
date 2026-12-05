<?php
declare(strict_types=1);

namespace AM\ReguestWp\Domain;

final readonly class RoomOccupancy {

	/**
	 * @param list<int>|null $children_ages
	 */
	public function __construct(
		public ?int $adults = null,
		public ?int $children = null,
		public ?array $children_ages = null,
	) {
		$num_children = $children ?? 0;
		$num_ages     = null === $children_ages ? 0 : count( $children_ages );

		if ( $num_children > 0 && $num_children !== $num_ages ) {
			throw InvalidGuestRequest::children_mismatch( (int) $num_children, (int) $num_ages );
		}
	}

	/**
	 * @return array<string, int|list<int>>
	 */
	public function to_api_array(): array {
		$data = [];
		if ( null !== $this->adults ) {
			$data['Adults'] = $this->adults;
		}
		if ( null !== $this->children ) {
			$data['Children'] = $this->children;
		}
		if ( null !== $this->children_ages ) {
			$data['ChildrenAges'] = $this->children_ages;
		}

		return $data;
	}
}
