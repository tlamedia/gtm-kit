<?php
/**
 * Integration tests for reading the request path the URL exclusion matches.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Frontend;

use TLA_Media\GTM_Kit\Frontend\UrlExclusion;
use TLA_Media\GTM_Kit\Options\OptionSchema;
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

	/**
	 * A full URL pasted into a glob row is saved with its path still
	 * encoded, and matches that page however the request spells it.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::is_excluded
	 * @covers \TLA_Media\GTM_Kit\Options\OptionSchema::sanitize_excluded_url_patterns
	 */
	public function test_pasted_url_with_encoded_path_matches_after_save(): void {
		$patterns = OptionSchema::sanitize_excluded_url_patterns(
			[
				[
					'pattern' => 'https://shop.test/%C3%A6ble/',
					'mode'    => 'glob',
				],
				[
					'pattern' => '/my%20page/*',
					'mode'    => 'glob',
				],
			]
		);

		$this->assertSame( '/%C3%A6ble/', $patterns[0]['pattern'] );

		foreach ( [ '/%C3%A6ble/', '/%c3%a6ble', '/æble/' ] as $request ) {
			$_SERVER['REQUEST_URI'] = $request;
			$this->assertTrue( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ), $request );
		}

		$_SERVER['REQUEST_URI'] = '/my%20page/child/';
		$this->assertTrue( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ) );

		$_SERVER['REQUEST_URI'] = '/ble/';
		$this->assertFalse( UrlExclusion::is_excluded( UrlExclusion::current_request_path(), $patterns ) );
	}

	/**
	 * An encoded `*` or `?` in a glob stands for the character itself, not a
	 * wildcard, and a `%` without two hex digits after it stays literal.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\UrlExclusion::is_excluded
	 */
	public function test_encoded_wildcard_in_glob_is_literal(): void {
		$star = [
			[
				'pattern' => '/sale%2A',
				'mode'    => 'glob',
			],
		];
		$this->assertTrue( UrlExclusion::is_excluded( '/sale%2A', $star ) );
		$this->assertFalse( UrlExclusion::is_excluded( '/sale-today', $star ) );

		$question = [
			[
				'pattern' => '/faq%3F',
				'mode'    => 'glob',
			],
		];
		$this->assertTrue( UrlExclusion::is_excluded( '/faq%3F', $question ) );
		$this->assertFalse( UrlExclusion::is_excluded( '/faqs', $question ) );

		$percent = [
			[
				'pattern' => '/100%-off',
				'mode'    => 'glob',
			],
		];
		$this->assertTrue( UrlExclusion::is_excluded( '/100%-off', $percent ) );
	}
}
