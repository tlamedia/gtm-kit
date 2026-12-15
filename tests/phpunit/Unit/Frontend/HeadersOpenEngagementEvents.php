<?php
/**
 * Test subclass that drops the `headers_sent()` guard from the SUT.
 *
 * Patchwork (used by the BrainMonkey unit harness) cannot redefine PHP
 * internals without an opt-in `patchwork.json`; subclassing the SUT
 * keeps the unit-test rig free of that extra configuration.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Unit\Frontend;

use TLA_Media\GTM_Kit\Frontend\EngagementEvents;

/**
 * Engagement-events SUT with the headers-sent guard permanently open and
 * the WP Consent API presence set by the test.
 */
final class HeadersOpenEngagementEvents extends EngagementEvents {

	/**
	 * Whether the WP Consent API counts as active. Off by default, as on a
	 * site without it.
	 *
	 * @var bool
	 */
	public bool $consent_api_active = false;

	/**
	 * Categories the WP Consent API counts as known.
	 *
	 * @var array<int, string>
	 */
	public array $known_consent_categories = [ 'functional', 'preferences', 'statistics', 'statistics-anonymous', 'marketing' ];

	/**
	 * Treat headers as always open so the cookie writer is exercised in
	 * unit tests regardless of the surrounding PHPUnit output state.
	 *
	 * @return bool
	 */
	protected function headers_already_sent(): bool {
		return false;
	}

	/**
	 * Report the WP Consent API as active or not, as the test set it.
	 *
	 * @return bool
	 */
	protected function consent_api_available(): bool {
		return $this->consent_api_active;
	}

	/**
	 * Report a category as known when it is in the test's list.
	 *
	 * @param string $category Consent category.
	 * @return bool
	 */
	protected function is_known_consent_category( string $category ): bool {
		return in_array( $category, $this->known_consent_categories, true );
	}
}
