<?php
/**
 * Integration tests for switch settings stored as text.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Common\GoogleTagGateway;
use TLA_Media\GTM_Kit\Frontend\ConsentSignalSourceRegistry;
use TLA_Media\GTM_Kit\Frontend\Frontend;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_UnitTestCase;

/**
 * A switch stored as a string that means off, for example by WP-CLI or
 * another tool writing the settings directly, is read as off before any
 * save has normalised it.
 */
final class StoredTextSwitchTest extends WP_UnitTestCase {

	/**
	 * Reset the inline script state between tests.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_cache_delete( 'gtmkit_script_settings', 'gtmkit' );
		wp_scripts()->remove( 'gtmkit' );
		remove_all_filters( 'gtmkit_consent_default_settings_enabled' );
		remove_all_filters( 'gtmkit_consent_default_state' );
		remove_all_filters( 'gtmkit_consent_signal_sources' );
	}

	/**
	 * The Google tag gateway stored as "false" is off.
	 *
	 * @return void
	 */
	public function test_gateway_stored_as_false_text_is_off(): void {
		$options = OptionsFactory::get_instance();
		$options->set_option( 'general', 'sgtm_domain', '' );
		$options->set_option( 'general', 'google_tag_gateway', 'false' );

		$this->assertFalse( ( new GoogleTagGateway( $options ) )->is_enabled() );
	}

	/**
	 * URL passthrough stored as "off" emits no passthrough command.
	 *
	 * @return void
	 */
	public function test_url_passthrough_stored_as_off_text_is_not_emitted(): void {
		$options = OptionsFactory::get_instance();
		$options->set_option( 'general', 'gcm_default_settings', true );
		$options->set_option( 'general', 'gcm_url_passthrough', 'off' );
		$options->set_option( 'general', 'gcm_ads_data_redaction', 'No' );
		$options->set_option( 'general', 'datalayer_name', '' );

		( new Frontend( $options ) )->enqueue_settings_and_data_script();
		$data   = wp_scripts()->get_data( 'gtmkit', 'before' );
		$inline = is_array( $data ) ? implode( '', $data ) : (string) $data;

		$this->assertStringContainsString( "gtag('consent', 'default'", $inline, 'The consent block must render for the assertion to mean anything.' );
		$this->assertStringNotContainsString( 'gtag("set", "url_passthrough", true);', $inline );
		$this->assertStringNotContainsString( 'gtag("set", "ads_data_redaction", true);', $inline );
	}

	/**
	 * Consent defaults stored as text grant only for a value that reads as on.
	 *
	 * @dataProvider consent_text_values
	 *
	 * @param mixed  $value    The stored value.
	 * @param string $expected The default state it must give.
	 *
	 * @return void
	 */
	public function test_consent_default_stored_as_text_grants_only_when_on( $value, string $expected ): void {
		$options = OptionsFactory::get_instance();
		$options->set_option( 'general', 'gcm_default_settings', true );
		$options->set_option( 'general', 'gcm_ad_storage', $value );

		$state = ( new ConsentSignalSourceRegistry( $options ) )->read_default_state();

		$this->assertIsArray( $state );
		$this->assertSame( $expected, $state['ad_storage'] );
	}

	/**
	 * Stored consent values and the state each must give.
	 *
	 * @return array<string, array{mixed, string}>
	 */
	public function consent_text_values(): array {
		return [
			'off text'        => [ 'off', 'denied' ],
			'false text'      => [ 'false', 'denied' ],
			'unreadable text' => [ 'maybe', 'denied' ],
			'on text'         => [ 'on', 'granted' ],
			'true'            => [ true, 'granted' ],
		];
	}
}
