<?php
/**
 * Integration tests for how a purchase with contact details is printed.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Frontend\Frontend::enqueue_datalayer_content()}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Frontend\Frontend;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_UnitTestCase;

/**
 * The page never carries contact details inside the event it pushes directly.
 */
final class ConsentGatedPurchaseOutputTest extends WP_UnitTestCase {

	/**
	 * The payload the data layer filter hands over.
	 *
	 * @var array<string, mixed>
	 */
	private array $payload = [];

	/**
	 * Reset the script registry and feed the data layer a fixed payload.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		wp_cache_delete( 'gtmkit_script_settings', 'gtmkit' );
		wp_scripts()->remove( 'gtmkit' );
		wp_scripts()->remove( 'gtmkit-datalayer' );

		OptionsFactory::get_instance()->set_option( 'general', 'gtm_id', 'GTM-TEST123' );

		add_filter( 'gtmkit_datalayer_content', [ $this, 'payload' ], 999 );
	}

	/**
	 * Remove the payload filter.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'gtmkit_datalayer_content', [ $this, 'payload' ], 999 );

		parent::tear_down();
	}

	/**
	 * Filter callback returning the test payload.
	 *
	 * @return array<string, mixed>
	 */
	public function payload(): array {
		return $this->payload;
	}

	/**
	 * The inline script printed for the data layer.
	 *
	 * @return string
	 */
	private function printed(): string {
		( new Frontend( OptionsFactory::get_instance() ) )->enqueue_datalayer_content();

		return implode( "\n", (array) wp_scripts()->get_data( 'gtmkit-datalayer', 'before' ) );
	}

	/**
	 * A purchase with contact details is printed through the consent gate, with the details apart.
	 *
	 * @return void
	 */
	public function test_contact_details_are_printed_apart_from_the_event(): void {
		$this->payload = [
			'event'     => 'purchase',
			'ecommerce' => [
				'transaction_id' => '837',
				'customer'       => [
					'id'            => 7,
					'billing_email' => 'ada@example.test',
				],
			],
			'user_data' => [ 'sha256_email_address' => 'hashed-email' ],
		];

		$script = $this->printed();

		$this->assertStringContainsString( 'pushWhenConsented', $script );
		$this->assertStringNotContainsString( 'window.gtmkit.events.push( {', $script );

		preg_match( '/pushWhenConsented\( (\{.*\}), "dataLayer", (\{.*\}), (\{.*\}) \);/', $script, $call );
		$this->assertCount( 4, $call, 'The event, the held details and the site-wide settings are printed as separate arguments.' );

		$event = json_decode( $call[1], true );
		$held  = json_decode( $call[2], true );

		$this->assertArrayNotHasKey( 'user_data', $event );
		$this->assertSame( [ 'id' => 7 ], $event['ecommerce']['customer'] );
		$this->assertSame( 'hashed-email', $held['user_data']['sha256_email_address'] );
		$this->assertSame( 'ada@example.test', $held['ecommerce']['customer']['billing_email'] );
		$this->assertSame(
			[
				'unknownConsent' => 'allow',
				'containerId'    => 'GTM-TEST123',
			],
			json_decode( $call[3], true )
		);
	}

	/**
	 * A site can make unknown consent withhold the details, and only the two known values are printed.
	 *
	 * @return void
	 */
	public function test_the_unknown_consent_setting_reaches_the_page(): void {
		$this->payload = [
			'event'     => 'purchase',
			'user_data' => [ 'sha256_email_address' => 'hashed-email' ],
		];

		add_filter( 'gtmkit_consent_unknown', static fn() => 'deny' );
		$this->assertStringContainsString( '{"unknownConsent":"deny","containerId":"GTM-TEST123"}', $this->printed() );

		wp_scripts()->remove( 'gtmkit-datalayer' );
		remove_all_filters( 'gtmkit_consent_unknown' );
		add_filter( 'gtmkit_consent_unknown', static fn() => 'something else' );
		$this->assertStringContainsString( '{"unknownConsent":"allow","containerId":"GTM-TEST123"}', $this->printed() );

		remove_all_filters( 'gtmkit_consent_unknown' );
	}

	/**
	 * Without a container id the gate is told nothing about the container.
	 *
	 * @return void
	 */
	public function test_no_container_id_is_printed_when_none_is_set(): void {
		$this->payload = [
			'event'     => 'purchase',
			'user_data' => [ 'sha256_email_address' => 'hashed-email' ],
		];

		OptionsFactory::get_instance()->set_option( 'general', 'gtm_id', '' );

		$this->assertStringContainsString( ', {"unknownConsent":"allow"} );', $this->printed() );
	}

	/**
	 * Page-level data is pushed ahead of a held purchase, and stays on it.
	 *
	 * @return void
	 */
	public function test_page_data_is_pushed_ahead_of_a_held_purchase(): void {
		$this->payload = [
			'pageType'     => 'order-received',
			'postTitle'    => 'Checkout',
			'event'        => 'purchase',
			'ecommerce'    => [
				'transaction_id' => '837',
				'customer'       => [
					'id'            => 7,
					'billing_email' => 'ada@example.test',
				],
			],
			'new_customer' => true,
			'event_id'     => 'shop_purchase_837',
			'user_data'    => [ 'sha256_email_address' => 'hashed-email' ],
		];

		$filtered = '';
		$capture  = static function ( $script ) use ( &$filtered ) {
			$filtered = $script;
			return $script;
		};
		add_filter( 'gtmkit_datalayer_script', $capture );
		$script = $this->printed();
		remove_filter( 'gtmkit_datalayer_script', $capture );

		$early = 'window.gtmkit.events.push( {"pageType":"order-received","postTitle":"Checkout"}, "dataLayer" );' . "\n";
		$gated = 'window.gtmkit.events.pushWhenConsented( {"pageType":"order-received","postTitle":"Checkout","event":"purchase","ecommerce":{"transaction_id":"837","customer":{"id":7}},"new_customer":true,"event_id":"shop_purchase_837"}, "dataLayer", {"user_data":{"sha256_email_address":"hashed-email"},"ecommerce":{"customer":{"billing_email":"ada@example.test"}}}, {"unknownConsent":"allow","containerId":"GTM-TEST123"} );' . "\n";

		$this->assertStringEndsWith( $early . $gated, $filtered, 'The whole script reaches the filter, page data first.' );
		$this->assertStringContainsString( $early . $gated, $script );
		$this->assertSame( 1, substr_count( $script, 'window.gtmkit.events.push( {' ) );
		$this->assertSame( 1, substr_count( $script, 'pushWhenConsented( {' ) );
	}

	/**
	 * Page-level data without contact details makes no extra push.
	 *
	 * @return void
	 */
	public function test_page_data_is_not_pushed_twice_when_nothing_is_held(): void {
		$this->payload = [
			'pageType'  => 'order-received',
			'event'     => 'purchase',
			'ecommerce' => [ 'transaction_id' => '837' ],
		];

		$this->assertSame(
			'window.gtmkit.events.push( {"pageType":"order-received","event":"purchase","ecommerce":{"transaction_id":"837"}}, "dataLayer" );',
			trim( $this->printed() )
		);
	}

	/**
	 * A purchase without contact details, and every other payload, is pushed as before.
	 *
	 * @return void
	 */
	public function test_a_payload_without_contact_details_is_pushed_as_before(): void {
		$this->payload = [
			'event'     => 'purchase',
			'ecommerce' => [ 'transaction_id' => '837' ],
		];

		$script = $this->printed();

		$this->assertStringNotContainsString( 'pushWhenConsented', $script );
		$this->assertStringContainsString( 'window.gtmkit.events.push( {"event":"purchase"', $script );
	}
}
