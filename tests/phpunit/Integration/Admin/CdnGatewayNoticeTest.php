<?php
/**
 * Integration tests for the notice raised when a CDN or host adds its own loader for the container.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Admin\CdnGatewayNotice}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Admin;

use TLA_Media\GTM_Kit\Admin\CdnGatewayNotice;
use TLA_Media\GTM_Kit\Admin\Notification;
use TLA_Media\GTM_Kit\Admin\NotificationsHandler;
use TLA_Media\GTM_Kit\Common\SnippetScan;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_UnitTestCase;

/**
 * The notice follows the gateway finding, and its dismissal lasts only while the loader is found.
 */
final class CdnGatewayNoticeTest extends WP_UnitTestCase {

	/**
	 * The notifications handler the notice writes to.
	 *
	 * @var NotificationsHandler
	 */
	private NotificationsHandler $handler;

	/**
	 * Seed a site whose container is active and whose pages carry nothing yet.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->set_general( [] );

		delete_option( SnippetScan::OPTION );
		delete_option( SnippetScan::BROWSER_CHECK_OPTION );
		delete_option( CdnGatewayNotice::DISMISSED_OPTION );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->handler = NotificationsHandler::get();
		$this->handler->setup_current_notifications();
		$this->handler->remove_notification_by_id( CdnGatewayNotice::NOTIFICATION_ID );
	}

	/**
	 * Store the general settings.
	 *
	 * @param array<string, mixed> $overrides Settings to change.
	 *
	 * @return void
	 */
	private function set_general( array $overrides ): void {
		OptionsFactory::get_instance()->set(
			[
				'general' => array_merge(
					[
						'gtm_id'           => 'GTM-58ZM9SF',
						'container_active' => true,
					],
					$overrides
				),
			]
		);
	}

	/**
	 * Read a fixture page.
	 *
	 * @param string $name The fixture file name, without its extension.
	 *
	 * @return string The page HTML.
	 */
	private function fixture( string $name ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local test fixture from disk; the remote-request alternative does not apply.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/Unit/Common/fixtures/snippet-scan/' . $name . '.html' );
	}

	/**
	 * Record a browser check of a fixture page.
	 *
	 * @param string $name The fixture file name.
	 *
	 * @return void
	 */
	private function check( string $name ): void {
		( new SnippetScan( OptionsFactory::get_instance() ) )->record_browser_check( $this->fixture( $name ) );
	}

	/**
	 * Evaluate the notice against the current state.
	 *
	 * @return void
	 */
	private function evaluate(): void {
		( new CdnGatewayNotice( new SnippetScan( OptionsFactory::get_instance() ), OptionsFactory::get_instance(), $this->handler ) )->evaluate();
	}

	/**
	 * The notice currently in the set, if any.
	 *
	 * @return Notification|null
	 */
	private function notice(): ?Notification {
		return $this->handler->get_notification_by_id( CdnGatewayNotice::NOTIFICATION_ID );
	}

	/**
	 * A found loader raises a notice, never a problem, naming Cloudflare when the evidence does.
	 *
	 * @return void
	 */
	public function test_raised_as_a_notice_when_the_loader_is_found(): void {
		$this->check( 'cdn-gateway-cloudflare' );
		$this->evaluate();

		$notice = $this->notice();

		$this->assertNotNull( $notice );
		$this->assertSame( Notification::NOTICE, $notice->get_type() );

		$message = (string) $notice->to_array()['message'];

		$this->assertStringContainsString( 'Cloudflare adds its own loader for your Google Tag Manager container GTM-58ZM9SF', $message );
		$this->assertStringContainsString( 'gtmkit.com/documentation/google-tag-gateway/', $message );
		$this->assertStringNotContainsString( 'twice', $message );
		$this->assertStringNotContainsString( 'switch', strtolower( $message ) );
	}

	/**
	 * Without Cloudflare's developer id the copy names the CDN or host generically.
	 *
	 * @return void
	 */
	public function test_an_unnamed_cdn_is_described_generically(): void {
		$this->check( 'cdn-gateway-unnamed' );
		$this->evaluate();

		$message = (string) $this->notice()->to_array()['message'];

		$this->assertStringContainsString( 'Your CDN or host adds its own loader', $message );
		$this->assertStringNotContainsString( 'Cloudflare', $message );
	}

	/**
	 * Nothing is raised without a finding, or while the container is not output.
	 *
	 * @return void
	 */
	public function test_not_raised_without_a_finding_or_an_active_container(): void {
		$this->evaluate();
		$this->assertNull( $this->notice() );

		$this->check( 'cdn-gateway-cloudflare-without-html-accept' );
		$this->evaluate();
		$this->assertNull( $this->notice() );

		$this->set_general( [ 'container_active' => false ] );
		$this->check( 'cdn-gateway-cloudflare-only' );
		$this->evaluate();
		$this->assertNull( $this->notice() );
	}

	/**
	 * A dismissed notice stays away while the loader is found.
	 *
	 * @return void
	 */
	public function test_dismissal_keeps_it_away_while_the_loader_is_found(): void {
		$this->check( 'cdn-gateway-cloudflare' );
		$this->evaluate();
		$this->assertNotNull( $this->notice() );

		CdnGatewayNotice::dismiss();
		$this->evaluate();
		$this->evaluate();

		$this->assertNull( $this->notice() );
		$this->assertTrue( CdnGatewayNotice::is_dismissed() );
	}

	/**
	 * Once the loader is gone the dismissal is spent, so its return is reported.
	 *
	 * @return void
	 */
	public function test_returns_after_the_loader_goes_and_comes_back(): void {
		$this->check( 'cdn-gateway-cloudflare' );
		CdnGatewayNotice::dismiss();
		$this->evaluate();
		$this->assertNull( $this->notice() );

		$this->check( 'cdn-gateway-cloudflare-without-html-accept' );
		$this->evaluate();
		$this->assertFalse( CdnGatewayNotice::is_dismissed() );

		$this->check( 'cdn-gateway-cloudflare' );
		$this->evaluate();
		$this->assertNotNull( $this->notice() );
	}

	/**
	 * An unsettled finding is not a disappearance, so the dismissal is kept.
	 *
	 * @return void
	 */
	public function test_an_unsettled_finding_keeps_the_dismissal(): void {
		CdnGatewayNotice::dismiss();
		$this->evaluate();

		$this->assertTrue( CdnGatewayNotice::is_dismissed() );
	}
}
