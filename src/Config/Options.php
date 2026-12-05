<?php
declare(strict_types=1);

namespace AM\ReguestWp\Config;

/**
 * Immutable, typed view of the plugin settings (option reguest_wp_options plus overrides).
 */
final readonly class Options {

	/**
	 * @param array<string, string> $form_mapping API field => form field name.
	 */
	public function __construct(
		public bool $active,
		public bool $debug,
		public bool $test_mode,
		public string $username,
		#[\SensitiveParameter] public string $password,
		public string $uri,
		public array $form_mapping,
		#[\SensitiveParameter] public string $webhook_token,
		public bool $password_from_environment,
		public bool $token_from_environment,
	) {}

	public function is_configured(): bool {
		return $this->active && '' !== $this->uri && '' !== $this->username && '' !== $this->password;
	}
}
