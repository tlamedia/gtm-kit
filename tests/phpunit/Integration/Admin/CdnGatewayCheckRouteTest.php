<?php
/**
 * Integration tests for the route the settings app posts its browser check to.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Admin\AdminAPI::check_cdn_gateway()}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Admin;

use TLA_Media\GTM_Kit\Common\SnippetScan;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * The route analyses the posted page, keeps only the finding, and refuses what it should.
 */
final class CdnGatewayCheckRouteTest extends WP_UnitTestCase {

	/**
	 * Register the routes afresh, on a site with a container.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( 'gtmkit_version', GTMKIT_VERSION );
		OptionsFactory::get_instance()->set(
			[
				'general' => [
					'gtm_id'           => 'GTM-58ZM9SF',
					'container_active' => true,
				],
			]
		);
		delete_option( SnippetScan::BROWSER_CHECK_OPTION );

		\TLA_Media\GTM_Kit\gtmkit_admin_init();

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting WordPress's own REST server global so routes register afresh for this test.
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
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
	 * Post a body to the route.
	 *
	 * @param string $body The raw request body.
	 *
	 * @return WP_REST_Response
	 */
	private function post( string $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/gtmkit/v1/cdn-gateway-check' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * An administrator's check stores the finding and answers with it.
	 *
	 * @return void
	 */
	public function test_the_finding_is_stored_and_returned(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$response = $this->post( (string) wp_json_encode( [ 'html' => $this->fixture( 'cdn-gateway-cloudflare' ) ] ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['data']['finding']['found'] );
		$this->assertSame( '/k7qz/', $response->get_data()['data']['finding']['path'] );
		$this->assertFalse( $response->get_data()['data']['checkDue'] );

		$stored = get_option( SnippetScan::BROWSER_CHECK_OPTION );

		$this->assertSame( [ 'checked_at', 'gateway' ], array_keys( $stored ) );
		$this->assertStringNotContainsString( '<script', maybe_serialize( $stored ) );
		$this->assertStringNotContainsString( 'google_tags_first_party', maybe_serialize( $stored ) );
		$this->assertArrayNotHasKey( SnippetScan::BROWSER_CHECK_OPTION, wp_load_alloptions() );
	}

	/**
	 * A user who cannot save settings cannot post a check.
	 *
	 * @return void
	 */
	public function test_a_user_without_the_capability_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$response = $this->post( (string) wp_json_encode( [ 'html' => $this->fixture( 'cdn-gateway-cloudflare' ) ] ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertFalse( get_option( SnippetScan::BROWSER_CHECK_OPTION ) );
	}

	/**
	 * A cookie-authenticated request without the REST nonce is treated as logged out, and refused.
	 *
	 * @return void
	 */
	public function test_a_request_without_the_nonce_is_refused(): void {
		global $wp_rest_auth_cookie;

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Simulating cookie authentication, which WordPress core records in this global of its own.
		$wp_rest_auth_cookie = true;
		unset( $_REQUEST['_wpnonce'], $_SERVER['HTTP_X_WP_NONCE'] );

		rest_cookie_check_errors( null );

		$response = $this->post( (string) wp_json_encode( [ 'html' => $this->fixture( 'cdn-gateway-cloudflare' ) ] ) );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restoring WordPress core's global set above.
		$wp_rest_auth_cookie = false;

		$this->assertSame( 401, $response->get_status() );
		$this->assertFalse( get_option( SnippetScan::BROWSER_CHECK_OPTION ) );
	}

	/**
	 * A body over the size limit is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function test_an_oversized_page_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$page     = '<html><body>' . str_repeat( 'x', SnippetScan::BROWSER_CHECK_MAX_BYTES ) . '</body></html>';
		$response = $this->post( (string) wp_json_encode( [ 'html' => $page ] ) );

		$this->assertSame( 413, $response->get_status() );
		$this->assertFalse( get_option( SnippetScan::BROWSER_CHECK_OPTION ) );
	}

	/**
	 * A body that is not an HTML page is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function test_a_body_that_is_not_a_page_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$response = $this->post( (string) wp_json_encode( [ 'html' => '{"not":"a page"}' ] ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertFalse( get_option( SnippetScan::BROWSER_CHECK_OPTION ) );
	}
}
