<?php
declare(strict_types=1);

namespace AM\ReguestWp\Logging;

interface Logger {

	public function log( string $message ): void;
}
