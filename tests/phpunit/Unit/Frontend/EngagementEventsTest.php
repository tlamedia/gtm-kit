<?php
/**
 * Unit tests for the GA4 engagement-event module.
 *
 * Exercises {@see \TLA_Media\GTM_Kit\Frontend\EngagementEvents} via the
 * BrainMonkey harness: filters are stubbed, no real cookies are written,
 * the swappable cookie writer captures every call so each event path is
 * asserted on directly. Acceptance criteria covered:
 *
 *  - Cookie writer is called with the expected payload for `wp_login`,
 *    `user_register`, and `woocommerce_created_customer` (the last
 *    upgrades `method` to `woocommerce`).
 *  - `user_register` in an admin context emits nothing.
 *  - Every filter introduced by the module is exercised by at least one
 *    case that asserts both the default path and the filtered path.
 *  - The `gtmkit_engagement_event_should_emit` veto suppresses the
 *    cookie write.
 *  - The cookie is written without the WP Consent API, and with it only
 *    when the visitor allows the consent category; the veto filter
 *    receives that answer as its default and keeps the last word.
 *  - The cookie is declared to the WP Consent API when an event that
 *    writes it is enabled.
 *  - The body class filter adds `gtmkit-search-results` only on a
 *    search-results page with a non-empty term, and never otherwise.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Unit\Frontend;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use TLA_Media\GTM_Kit\Frontend\EngagementEvents;
use TLA_Media\GTM_Kit\Options\Options;
use WP_User;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * Unit tests for {@see EngagementEvents}.
 */
final class EngagementEventsTest extends TestCase {

	/**
	 * Captured cookie-writer calls. Each entry is `{ name, value, attributes }`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $cookies = [];

	/**
	 * Pre-built engagement-events SUT for the common case where every
	 * default-path stub already matches the test.
	 *
	 * @var HeadersOpenEngagementEvents
	 */
	private HeadersOpenEngagementEvents $events;

	/**
	 * Stub every WP function the module touches in a single call. Brain
	 * Monkey's `Functions\stubs` replaces the entire stub table on each
	 * call, so the test base class wires the full set once per test
	 * rather than letting helpers stomp each other. Individual tests
	 * override single functions via `Functions\when( name )->...`.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->cookies = [];

		Functions\stubs(
			[
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test stub replacing `wp_json_encode` in the unit harness.
				'wp_json_encode'   => static fn( $value ) => \json_encode( $value ),
				'home_url'         => static fn( $path = '/' ) => 'https://example.test' . $path,
				'wp_parse_url'     => static fn() => '/',
				'is_ssl'           => static fn() => true,
				'is_admin'         => static fn() => false,
				'get_option'       => static fn( $name, $fallback = false ) => $fallback,
				'add_filter'       => static fn() => true,
				'is_search'        => static fn() => false,
				'get_search_query' => static fn() => '',
			]
		);

		$this->events = new HeadersOpenEngagementEvents(
			new Options(),
			function ( string $name, string $value, array $attributes ): void {
				$this->cookies[] = [
					'name'       => $name,
					'value'      => $value,
					'attributes' => $attributes,
				];
			}
		);
	}

	/**
	 * Decode the last captured cookie payload as an associative array.
	 *
	 * @return array<string, mixed>
	 */
	private function last_payload(): array {
		$last = end( $this->cookies );
		if ( ! is_array( $last ) ) {
			return [];
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_decode -- Test helper decoding the JSON the SUT wrote via `wp_json_encode`.
		$decoded = \json_decode( $last['value'], true );
		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Build a minimal WP_User-shaped value for filter callbacks. The SUT
	 * never reads the user; it only hands the value back through filters.
	 *
	 * @return WP_User
	 */
	private function user_stub(): WP_User {
		return new WP_User();
	}

	/**
	 * `wp_login` writes the cookie with the default `method=wordpress` payload.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_wp_login_writes_default_payload(): void {
		Filters\expectApplied( 'gtmkit_engagement_event_login_method' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->andReturn( true );
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturnFirstArg();

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertCount( 1, $this->cookies );
		$this->assertSame( 'gtmkit_engagement_event', $this->cookies[0]['name'] );
		$this->assertSame(
			[
				'event'  => 'login',
				'method' => 'wordpress',
			],
			$this->last_payload()
		);
	}

	/**
	 * The `gtmkit_engagement_event_login_method` filter overrides the method.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_login_method_filter_overrides_default(): void {
		Filters\expectApplied( 'gtmkit_engagement_event_login_method' )->andReturn( 'sso' );
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->andReturn( true );
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturnFirstArg();

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( 'sso', $this->last_payload()['method'] ?? null );
	}

	/**
	 * `user_register` writes a default `sign_up` cookie.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_user_register
	 */
	public function test_user_register_writes_default_payload(): void {
		Filters\expectApplied( 'gtmkit_engagement_event_signup_method' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->andReturn( true );
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturnFirstArg();

		$this->events->on_user_register( 42 );

		$this->assertSame(
			[
				'event'  => 'sign_up',
				'method' => 'wordpress',
			],
			$this->last_payload()
		);
	}

	/**
	 * Admin-context registrations are suppressed to avoid bulk-import noise.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_user_register
	 */
	public function test_user_register_suppressed_in_admin(): void {
		Functions\when( 'is_admin' )->justReturn( true );

		$this->events->on_user_register( 42 );

		$this->assertSame( [], $this->cookies );
	}

	/**
	 * `woocommerce_created_customer` upgrades the cookie's method to `woocommerce`.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_woocommerce_created_customer
	 */
	public function test_woocommerce_customer_upgrades_method(): void {
		Filters\expectApplied( 'gtmkit_engagement_event_signup_method' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->andReturn( true );
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturnFirstArg();

		$this->events->on_user_register( 42 );
		$this->events->on_woocommerce_created_customer( 42 );

		$this->assertCount( 2, $this->cookies );
		$this->assertSame( 'woocommerce', $this->last_payload()['method'] ?? null );
	}

	/**
	 * The `gtmkit_engagement_event_should_emit` veto suppresses the cookie write.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_should_emit_filter_can_veto_cookie_write(): void {
		$this->events->consent_api_active = true;
		Functions\when( 'wp_has_consent' )->justReturn( true );
		Filters\expectApplied( 'gtmkit_engagement_event_consent_category' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_login_method' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->andReturn( false );

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( [], $this->cookies );
	}

	/**
	 * The cookie-name filter changes the name written to the response.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::cookie_name
	 */
	public function test_cookie_name_filter_overrides_default(): void {
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturn( 'gtmkit_alt' );

		$this->assertSame( 'gtmkit_alt', EngagementEvents::cookie_name() );
	}

	/**
	 * The body-class filter adds `gtmkit-search-results` on a non-empty
	 * search-results page.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::filter_body_class
	 */
	public function test_body_class_filter_adds_search_class(): void {
		Functions\when( 'is_search' )->justReturn( true );
		Functions\when( 'get_search_query' )->justReturn( 'widget' );
		Filters\expectApplied( 'gtmkit_is_search_results_page' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_search_term' )->andReturnFirstArg();

		$classes = $this->events->filter_body_class( [ 'theme-default' ] );

		$this->assertContains( 'gtmkit-search-results', $classes );
		$this->assertContains( 'theme-default', $classes );
	}

	/**
	 * An empty search query does not add the body class.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::filter_body_class
	 */
	public function test_body_class_filter_skips_empty_query(): void {
		Functions\when( 'is_search' )->justReturn( true );
		Filters\expectApplied( 'gtmkit_is_search_results_page' )->andReturnFirstArg();
		Filters\expectApplied( 'gtmkit_engagement_event_search_term' )->andReturnFirstArg();

		$classes = $this->events->filter_body_class( [ 'theme-default' ] );

		$this->assertNotContains( 'gtmkit-search-results', $classes );
	}

	/**
	 * The class is not added on a non-search page even when a filter
	 * could otherwise transform the term.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::filter_body_class
	 */
	public function test_body_class_filter_skips_non_search_page(): void {
		Filters\expectApplied( 'gtmkit_is_search_results_page' )->andReturnFirstArg();

		$classes = $this->events->filter_body_class( [ 'home' ] );

		$this->assertNotContains( 'gtmkit-search-results', $classes );
	}

	/**
	 * The `gtmkit_is_search_results_page` filter can opt a non-`is_search()`
	 * request into the search-results signal.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::is_search_results_page
	 */
	public function test_is_search_results_page_filter_can_opt_in(): void {
		Filters\expectApplied( 'gtmkit_is_search_results_page' )->andReturn( true );

		$this->assertTrue( $this->events->is_search_results_page() );
	}

	/**
	 * The `gtmkit_engagement_event_search_term` filter transforms the term
	 * before it reaches the marker.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::current_search_term
	 */
	public function test_search_term_filter_transforms_value(): void {
		Functions\when( 'get_search_query' )->justReturn( 'widget' );
		Filters\expectApplied( 'gtmkit_engagement_event_search_term' )->andReturn( 'WIDGET' );

		$this->assertSame( 'WIDGET', $this->events->current_search_term() );
	}

	/**
	 * Point the global query at a search with the given number of results.
	 *
	 * @param int $found_posts The number of posts found.
	 */
	private function search_found( int $found_posts ): void {
		$query              = new \WP_Query();
		$query->found_posts = $found_posts;
		$query->post        = (object) [ 'ID' => 42 ];

		$GLOBALS['wp_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Sets up the query the SUT reads.

		Functions\when( 'is_search' )->justReturn( true );
		Functions\when( 'get_search_query' )->justReturn( 'hoodie' );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/product/hoodie/' );
		Functions\when( 'remove_filter' )->justReturn( true );
	}

	/**
	 * Clear the global query.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['wp_query'] );
		parent::tear_down();
	}

	/**
	 * A search that redirects to its single result hands the search to
	 * the next page through the engagement cookie, with the term.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_a_redirect_to_the_single_result_queues_the_search(): void {
		$this->search_found( 1 );

		$removed = [];
		Functions\when( 'remove_filter' )->alias(
			static function ( string $hook, $callback, int $priority ) use ( &$removed ): bool {
				$removed[] = [ $hook, $priority ];
				return true;
			}
		);

		$location = $this->events->on_search_redirect( 'https://example.test/product/hoodie/' );

		$this->assertSame( [ [ 'wp_redirect', PHP_INT_MIN ] ], $removed, 'The filter removes itself after one redirect.' );
		$this->assertSame( 'https://example.test/product/hoodie/', $location );
		$this->assertCount( 1, $this->cookies );
		$this->assertSame(
			[
				'event'       => 'search',
				'search_term' => 'hoodie',
			],
			$this->last_payload()
		);
	}

	/**
	 * A redirect anywhere else, such as to another results page that
	 * reports the search itself, queues nothing.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_a_redirect_elsewhere_queues_nothing(): void {
		$this->search_found( 1 );

		$this->events->on_search_redirect( 'https://example.test/search/hoodie/' );

		$this->assertSame( [], $this->cookies );
	}

	/**
	 * A search with several results is not a single-result redirect.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_several_results_queue_nothing(): void {
		$this->search_found( 3 );

		$this->events->on_search_redirect( 'https://example.test/product/hoodie/' );

		$this->assertSame( [], $this->cookies );
	}

	/**
	 * The redirect is only watched on a search with a term.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::watch_single_result_redirect
	 */
	public function test_only_a_search_with_a_term_is_watched(): void {
		$watched = [];
		Functions\when( 'add_filter' )->alias(
			static function ( string $hook, $callback, int $priority ) use ( &$watched ): bool {
				$watched[] = [ $hook, $priority ];
				return true;
			}
		);
		$this->events->watch_single_result_redirect();
		$this->assertSame( [], $watched, 'Not a search page.' );

		Functions\when( 'is_search' )->justReturn( true );
		$this->events->watch_single_result_redirect();
		$this->assertSame( [], $watched, 'A search without a term.' );

		Functions\when( 'get_search_query' )->justReturn( 'hoodie' );
		$this->events->watch_single_result_redirect();
		$this->assertSame( [ [ 'wp_redirect', PHP_INT_MIN ] ], $watched, 'Watched ahead of every other redirect filter.' );
	}

	/**
	 * Fire each of the three events that write the cookie.
	 */
	private function fire_all_events(): void {
		$this->events->on_login( 'alice', $this->user_stub() );
		$this->events->on_user_register( 42 );

		$this->search_found( 1 );
		$this->events->on_search_redirect( 'https://example.test/product/hoodie/' );
	}

	/**
	 * Event names of every captured cookie, in order.
	 *
	 * @return array<int, string>
	 */
	private function written_events(): array {
		return array_map(
			static function ( array $cookie ): string {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_decode -- Test helper decoding the JSON the SUT wrote via `wp_json_encode`.
				$payload = \json_decode( $cookie['value'], true );
				return is_array( $payload ) ? (string) ( $payload['event'] ?? '' ) : '';
			},
			$this->cookies
		);
	}

	/**
	 * Without the WP Consent API every event still writes the cookie, and
	 * no consent is asked for.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_user_register
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_without_the_consent_api_every_event_writes(): void {
		Functions\expect( 'wp_has_consent' )->never();
		Filters\expectApplied( 'gtmkit_engagement_event_consent_category' )->never();

		$this->fire_all_events();

		$this->assertSame( [ 'login', 'sign_up', 'search' ], $this->written_events() );
	}

	/**
	 * With the WP Consent API and statistics allowed, every event writes.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_user_register
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_statistics_allowed_every_event_writes(): void {
		$this->events->consent_api_active = true;
		Functions\expect( 'wp_has_consent' )->times( 3 )->with( 'statistics' )->andReturn( true );

		$this->fire_all_events();

		$this->assertSame( [ 'login', 'sign_up', 'search' ], $this->written_events() );
	}

	/**
	 * With statistics declined no event writes, and the veto filter
	 * receives `false` as its default.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_user_register
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_search_redirect
	 */
	public function test_statistics_declined_no_event_writes(): void {
		$this->events->consent_api_active = true;
		Functions\expect( 'wp_has_consent' )->times( 3 )->with( 'statistics' )->andReturn( false );

		$defaults = [];
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->times( 3 )->andReturnUsing(
			static function ( $should_emit ) use ( &$defaults ) {
				$defaults[] = $should_emit;
				return $should_emit;
			}
		);

		$this->fire_all_events();

		$this->assertSame( [], $this->cookies );
		$this->assertSame( [ false, false, false ], $defaults );
	}

	/**
	 * A site can return `true` from the veto filter to write the cookie
	 * even for a visitor who declined.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_should_emit_filter_can_override_a_declined_visitor(): void {
		$this->events->consent_api_active = true;
		Functions\when( 'wp_has_consent' )->justReturn( false );
		Filters\expectApplied( 'gtmkit_engagement_event_should_emit' )->once()->with( false, 'login', \Mockery::type( 'array' ) )->andReturn( true );

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( [ 'login' ], $this->written_events() );
	}

	/**
	 * The category filter changes the category asked for, receiving the
	 * event name.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_consent_category_filter_changes_the_category(): void {
		$this->events->consent_api_active = true;
		Filters\expectApplied( 'gtmkit_engagement_event_consent_category' )->once()->with( 'statistics', 'login' )->andReturn( 'statistics-anonymous' );
		Functions\expect( 'wp_has_consent' )->once()->with( 'statistics-anonymous' )->andReturn( true );

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( [ 'login' ], $this->written_events() );
	}

	/**
	 * A non-string or empty category falls back to `statistics`.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_invalid_consent_category_falls_back_to_statistics(): void {
		$this->events->consent_api_active = true;
		Filters\expectApplied( 'gtmkit_engagement_event_consent_category' )->twice()->andReturnValues( [ [ 'marketing' ], '' ] );
		Functions\expect( 'wp_has_consent' )->twice()->with( 'statistics' )->andReturn( true );

		$this->events->on_login( 'alice', $this->user_stub() );
		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( [ 'login', 'login' ], $this->written_events() );
	}

	/**
	 * A category the WP Consent API does not know falls back to
	 * `statistics`, since the API would read it as `functional`.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::on_login
	 */
	public function test_unknown_consent_category_falls_back_to_statistics(): void {
		$this->events->consent_api_active = true;
		Filters\expectApplied( 'gtmkit_engagement_event_consent_category' )->once()->andReturn( 'analytics' );
		Functions\expect( 'wp_has_consent' )->once()->with( 'statistics' )->andReturn( false );

		$this->events->on_login( 'alice', $this->user_stub() );

		$this->assertSame( [], $this->written_events() );
	}

	/**
	 * Options with the given engagement event toggles.
	 *
	 * @param bool $login  Login event enabled.
	 * @param bool $signup Sign-up event enabled.
	 * @param bool $search Search event enabled.
	 * @return Options
	 */
	private function options_with_toggles( bool $login, bool $signup, bool $search ): Options {
		Functions\when( 'is_plugin_active' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn(
			[
				'general' => [
					'engagement_event_login_enabled'  => $login,
					'engagement_event_signup_enabled' => $signup,
					'engagement_event_search_enabled' => $search,
				],
			]
		);

		return new Options();
	}

	/**
	 * The cookie is declared to the WP Consent API under its filtered
	 * name when an event that writes it is enabled.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::declare_cookie
	 */
	public function test_cookie_is_declared_under_its_filtered_name(): void {
		Functions\when( '__' )->returnArg();
		Filters\expectApplied( 'gtmkit_engagement_event_cookie_name' )->andReturn( 'gtmkit_alt' );
		Functions\expect( 'wp_add_cookie_info' )
			->once()
			->with( 'gtmkit_alt', 'GTM Kit', 'statistics', '5 minutes', \Mockery::type( 'string' ), \Mockery::type( 'string' ), false, false, 'HTTP' );

		EngagementEvents::declare_cookie( $this->options_with_toggles( false, false, true ) );
	}

	/**
	 * With all three events off the cookie is never set, so it is not
	 * declared.
	 *
	 * @covers \TLA_Media\GTM_Kit\Frontend\EngagementEvents::declare_cookie
	 */
	public function test_cookie_is_not_declared_when_every_event_is_off(): void {
		Functions\expect( 'wp_add_cookie_info' )->never();

		EngagementEvents::declare_cookie( $this->options_with_toggles( false, false, false ) );
	}
}
