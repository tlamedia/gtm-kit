<?php
/**
 * Integration tests for the `gtmkit_consent_default_payload` filter.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Frontend\Frontend;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_UnitTestCase;

/**
 * Covers how the filtered Consent Mode default is validated and printed.
 */
final class ConsentDefaultPayloadFilterTest extends WP_UnitTestCase {

	/**
	 * The seven category options.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_OPTIONS = [
		'gcm_ad_personalization',
		'gcm_ad_storage',
		'gcm_ad_user_data',
		'gcm_analytics_storage',
		'gcm_personalization_storage',
		'gcm_functionality_storage',
		'gcm_security_storage',
	];

	/**
	 * Start every test with the consent default on, all categories denied,
	 * a wait of 500 ms and two region codes.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		foreach ( [ 'gtmkit_consent_default_payload', 'gtmkit_consent_signal_sources', 'gtmkit_consent_default_state', 'gtmkit_consent_default_settings_enabled', 'gtmkit_consent_region', 'gtmkit_header_script_settings', 'gtmkit_header_script_data' ] as $hook ) {
			remove_all_filters( $hook );
		}

		$options = OptionsFactory::get_instance();
		$options->set_option( 'general', 'gcm_default_settings', 1 );
		foreach ( self::CATEGORY_OPTIONS as $key ) {
			$options->set_option( 'general', $key, 0 );
		}
		$options->set_option( 'general', 'gcm_wait_for_update', 500 );
		$options->set_option( 'general', 'gcm_region', [ 'DK', 'US-CA' ] );
		$options->set_option( 'general', 'gcm_ads_data_redaction', 0 );
		$options->set_option( 'general', 'gcm_url_passthrough', 0 );
		$options->set_option( 'general', 'console_log', '' );
		$options->set_option( 'general', 'datalayer_name', '' );
	}

	/**
	 * Remove the filter callbacks a test added.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'gtmkit_consent_default_payload' );
		parent::tear_down();
	}

	/**
	 * A callback that returns the payload untouched prints exactly what no callback prints.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_pass_through_callback_prints_the_unfiltered_script(): void {
		$unfiltered = $this->render();

		add_filter( 'gtmkit_consent_default_payload', static fn( $payload ) => $payload );

		$this->assertSame( $unfiltered, $this->render() );
	}

	/**
	 * The filter receives the categories in order, then wait_for_update, then region.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_filter_receives_the_assembled_default(): void {
		$received = null;
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( $payload ) use ( &$received ) {
				$received = $payload;
				return $payload;
			}
		);

		$this->render();

		$this->assertSame(
			[
				'ad_personalization'      => 'denied',
				'ad_storage'              => 'denied',
				'ad_user_data'            => 'denied',
				'analytics_storage'       => 'denied',
				'personalization_storage' => 'denied',
				'functionality_storage'   => 'denied',
				'security_storage'        => 'denied',
				'wait_for_update'         => 500,
				'region'                  => [ 'DK', 'US-CA' ],
			],
			$received
		);
	}

	/**
	 * A changed category reaches both the default and window.gtmkit.consent.state.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_changed_category_reaches_default_and_state(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['analytics_storage'] = 'granted';
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertSame( 2, substr_count( $inline, "'analytics_storage': 'granted'" ) );
		$this->assertStringNotContainsString( "'analytics_storage': 'denied'", $inline );
		$this->assertStringContainsString( "'analytics_storage': 'granted'", $this->state_block( $inline ) );
	}

	/**
	 * A category value other than granted or denied, or a removed category, keeps the value from before the filter.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_invalid_or_missing_category_keeps_prior_value(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['ad_storage'] = "granted'); alert(1); //";
				unset( $payload['ad_user_data'] );
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertSame( 2, substr_count( $inline, "'ad_storage': 'denied'" ) );
		$this->assertSame( 2, substr_count( $inline, "'ad_user_data': 'denied'" ) );
		$this->assertStringNotContainsString( 'alert(1)', $inline );
	}

	/**
	 * Changing wait_for_update and region prints the new values.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_wait_for_update_and_region_can_be_changed(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['wait_for_update'] = 2000;
				$payload['region']          = [ 'gb', 'Denmark', 'CH' ];
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertStringContainsString( "'wait_for_update': 2000", $inline );
		$this->assertStringContainsString( "'region': [\"GB\",\"CH\"]", $inline );
		$this->assertStringNotContainsString( 'Denmark', $inline );
	}

	/**
	 * Removing the keys, or setting wait_for_update to 0 and region to an empty list, leaves the lines out.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_wait_for_update_and_region_can_be_removed(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				unset( $payload['wait_for_update'], $payload['region'] );
				return $payload;
			}
		);
		$removed = $this->render();

		remove_all_filters( 'gtmkit_consent_default_payload' );
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['wait_for_update'] = 0;
				$payload['region']          = [];
				return $payload;
			}
		);
		$emptied = $this->render();

		foreach ( [ $removed, $emptied ] as $inline ) {
			$this->assertStringNotContainsString( "'wait_for_update':", $inline );
			$this->assertStringNotContainsString( "'region':", $inline );
			$this->assertStringContainsString( "gtag('consent', 'default'", $inline );
		}
	}

	/**
	 * Both lines can be added when the settings leave them out.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_wait_for_update_and_region_can_be_added(): void {
		$options = OptionsFactory::get_instance();
		$options->set_option( 'general', 'gcm_wait_for_update', 0 );
		$options->set_option( 'general', 'gcm_region', [] );

		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['wait_for_update'] = 750;
				$payload['region']          = [ 'NO' ];
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertStringContainsString( "'wait_for_update': 750,\n\t\t\t\t'region': [\"NO\"]", $inline );
	}

	/**
	 * Unusable wait_for_update and region values keep the values from before the filter.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_unusable_wait_for_update_and_region_keep_prior_values(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['wait_for_update'] = -5;
				$payload['region']          = 'DK';
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertStringContainsString( "'wait_for_update': 500", $inline );
		$this->assertStringContainsString( "'region': [\"DK\",\"US-CA\"]", $inline );
	}

	/**
	 * A region list with no usable code keeps the region from before the
	 * filter, so a default meant for some countries does not apply everywhere.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_region_without_usable_codes_keeps_prior_region(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['region'] = [ 'usa', 'Denmark' ];
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertStringContainsString( "'region': [\"DK\",\"US-CA\"]", $inline );
	}

	/**
	 * Extra parameters with a snake_case key and a scalar or flat string list are printed after the known lines.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_extra_scalar_parameters_are_printed_last(): void {
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['new_flag']  = true;
				$payload['level']     = 3;
				$payload['mode']      = 'basic</script>';
				$payload['countries'] = [ 'a', 'b' ];
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertStringContainsString(
			"'region': [\"DK\",\"US-CA\"],\n\t\t\t\t'new_flag': true,\n\t\t\t\t'level': 3,\n\t\t\t\t'mode': \"basic<\\/script>\",\n\t\t\t\t'countries': [\"a\",\"b\"]",
			$inline
		);
		$this->assertStringNotContainsString( 'new_flag', $this->state_block( $inline ) );
	}

	/**
	 * Extra parameters with a bad key or a nested, mixed or object value are dropped.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_extra_parameters_with_bad_key_or_value_are_dropped(): void {
		$unfiltered = $this->render();

		add_filter(
			'gtmkit_consent_default_payload',
			static function ( array $payload ): array {
				$payload['Bad-Key']         = true;
				$payload["x'); alert(1)//"] = true;
				$payload[0]                 = 'numeric';
				$payload['nested']          = [ [ 'a' ] ];
				$payload['mixed']           = [ 'a', 1 ];
				$payload['keyed']           = [ 'a' => [ 'b' ] ];
				$payload['object']          = new \stdClass();
				$payload['nothing']         = null;
				return $payload;
			}
		);

		$this->assertSame( $unfiltered, $this->render() );
	}

	/**
	 * A filter that returns something other than an array is ignored.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_non_array_return_is_ignored(): void {
		$unfiltered = $this->render();

		add_filter( 'gtmkit_consent_default_payload', '__return_false' );

		$this->assertSame( $unfiltered, $this->render() );
	}

	/**
	 * The filter is not called while the consent default is switched off.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_settings_and_data_script
	 */
	public function test_filter_not_called_when_consent_default_is_off(): void {
		OptionsFactory::get_instance()->set_option( 'general', 'gcm_default_settings', 0 );

		$calls = 0;
		add_filter(
			'gtmkit_consent_default_payload',
			static function ( $payload ) use ( &$calls ) {
				++$calls;
				return $payload;
			}
		);

		$inline = $this->render();

		$this->assertSame( 0, $calls );
		$this->assertStringNotContainsString( "gtag('consent', 'default'", $inline );
	}

	/**
	 * Render the inline settings script.
	 *
	 * @return string
	 */
	private function render(): string {
		wp_cache_delete( 'gtmkit_script_settings', 'gtmkit' );
		wp_scripts()->remove( 'gtmkit' );

		( new Frontend( OptionsFactory::get_instance() ) )->enqueue_settings_and_data_script();

		$data = wp_scripts()->get_data( 'gtmkit', 'before' );
		return is_array( $data ) ? implode( '', $data ) : (string) $data;
	}

	/**
	 * The window.gtmkit.consent.state object from the script.
	 *
	 * @param string $inline The inline script.
	 *
	 * @return string
	 */
	private function state_block( string $inline ): string {
		$start = strpos( $inline, 'window.gtmkit.consent = {' );
		$this->assertNotFalse( $start );
		$end = strpos( $inline, '},', $start );
		return substr( $inline, $start, $end - $start );
	}
}
