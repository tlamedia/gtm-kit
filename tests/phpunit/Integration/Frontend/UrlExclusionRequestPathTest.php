<?php
/**
 * Integration tests for reading the request path the URL exclusion matches.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Frontend\UrlExclusion;
use WP_UnitTestCase;

/**
 * Tests for {@see UrlExclusion::current_request_path()}.
 */
final class UrlExclusionRequestPathTest extends WP_UnitTestCase {

	/**
	 * Saved REQUEST_URI to restore after each test.
	 *
	 * @var string|null
	 */
	private $saved_request_uri;

	/**
	 * Stash REQUEST_URI.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->saved_request_uri = $_SERVER['REQUEST_URI'] ?? null;
		remove_all_filters( 'gtmkit_excluded_url_patterns' );
		remove_all_filters( 'gtmkit_is_url_excluded' );
	}

	/**
	 * Restore REQUEST_URI.
	 */
	public function tear_down(): void {
		if ( $this->saved_request_uri === null ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->saved_request_uri;
		}
		parent::tear_down();
	}

	/**
	 * Percent-encoded characters survive, and the query string is dropped.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::current_request_path
	 */
	public function test_percent_encoded_octets_are_kept(): void {
		$_SERVER['REQUEST_URI'] = '/shop/my%20page/?orderby=price';
		$this->assertSame( '/shop/my%20page/', UrlExclusion::current_request_path() );

		$_SERVER['REQUEST_URI'] = '/%C3%A6ble/';
		$this->assertSame( '/%C3%A6ble/', UrlExclusion::current_request_path() );
	}

	/**
	 * A path with no request URI falls back to the root.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::current_request_path
	 */
	public function test_missing_request_uri_is_root(): void {
		unset( $_SERVER['REQUEST_URI'] );
		$this->assertSame( '/', UrlExclusion::current_request_path() );
	}

	/**
	 * An exclusion written with a space or a non-ASCII character matches the
	 * encoded request for that page.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::is_excluded
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::current_request_path
	 */
	public function test_exclusion_matches_encoded_request(): void {
		$patterns = [
			[
				'pattern' => '/æble*',
				'mode'    => 'glob',
			],
			[
				'pattern' => '/my page/*',
				'mode'    => 'glob',
			],
		];

		$_SERVER['REQUEST_URI'] = '/%C3%A6ble/';
		$this->assertTrue( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ) );

		$_SERVER['REQUEST_URI'] = '/my%20page/child/';
		$this->assertTrue( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ) );

		$_SERVER['REQUEST_URI'] = '/ble/';
		$this->assertFalse( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ) );
	}
}
