<?php
/**
 * Integration tests for switch settings stored as text.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Common\GoogleTagGateway;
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
}
