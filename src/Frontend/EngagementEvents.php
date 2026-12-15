<?php
/**
 * GTM Kit plugin file.
 *
 * @package GTM Kit
 */

namespace TLA_Media\GTM_Kit\Frontend;

use TLA_Media\GTM_Kit\Options\Options;
use WP_Query;
use WP_User;

/**
 * GA4 engagement events.
 *
 * Emits the four GA4 standard engagement events: `login`, `sign_up`,
 * `search`, and `generate_lead`. The server-triggered events
 * (`login`, `sign_up`) hand off via a short-lived cookie so the
 * decision stays out of cached HTML; the search event is detected in
 * PHP but emitted from JS so the cache key (which already varies on
 * the query string) is the only per-request state involved, except for
 * a search redirected to its single result, which takes the cookie. The
 * `generate_lead` event ships from the existing CF7 integration's
 * client-side hook.
 *
 * The cookie serves analytics, so it is not stored for a visitor who has
 * declined statistics in a consent plugin that supports the WP Consent
 * API. The consent read happens only on the response that would set the
 * cookie (a login, a registration, a single-result search redirect),
 * never in rendered markup, so cached pages stay identical for every
 * visitor. The cookie is also declared to the WP Consent API so consent
 * plugins can list it.
 */
class EngagementEvents {

	/**
	 * Cookie name used to hand off server-triggered events to the
	 * frontend JS module. JS-readable, host-only, short-lived. See
	 * {@see self::write_cookie()} for the full attribute contract.
	 *
	 * @var string
	 */
	public const COOKIE_NAME = 'gtmkit_engagement_event';

	/**
	 * Cookie max-age in seconds. Long enough to survive redirects and
	 * the WooCommerce "Order received" detour, short enough to avoid
	 * stale events from earlier sessions.
	 *
	 * @var int
	 */
	public const COOKIE_MAX_AGE = 300;

	/**
	 * WP Consent API category the cookie belongs to, unless filtered.
	 *
	 * @var string
	 */
	public const CONSENT_CATEGORY = 'statistics';

	/**
	 * Optional cookie writer. When null, the module writes through
	 * PHP's `setcookie()`. Tests substitute a callable so no real
	 * cookies are written during the suite.
	 *
	 * @var callable|null
	 */
	private $cookie_writer;

	/**
	 * Construct.
	 *
	 * `Options` is required by {@see self::register()} to decide which
	 * hooks to attach but is not used directly by the instance methods,
	 * which is why the constructor only stores the cookie writer. The
	 * `Options` argument is kept on the constructor signature so the
	 * register-vs-construct API mirrors the rest of the Frontend
	 * namespace and reads consistently for future maintainers.
	 *
	 * @param Options       $options       An instance of Options (used by `register()`; retained for API symmetry).
	 * @param callable|null $cookie_writer Optional cookie writer used by tests. Signature: `fn( string $name, string $value, array $attributes ): void`.
	 */
	public function __construct( Options $options, ?callable $cookie_writer = null ) {
		unset( $options );
		$this->cookie_writer = $cookie_writer;
	}

	/**
	 * Register the module's hooks.
	 *
	 * Per-event toggles gate hook registration so disabled events do
	 * not even add a no-op handler; `did_action()` stays clean for
	 * customers debugging GTM containers.
	 *
	 * @param Options       $options       An instance of Options.
	 * @param callable|null $cookie_writer Optional cookie writer used by tests.
	 * @return self
	 */
	public static function register( Options $options, ?callable $cookie_writer = null ): self {
		$instance = new self( $options, $cookie_writer );

		if ( Options::to_boolean( $options->get( 'general', 'engagement_event_login_enabled' ) ) ) {
			add_action( 'wp_login', [ $instance, 'on_login' ], 10, 2 );
		}

		if ( Options::to_boolean( $options->get( 'general', 'engagement_event_signup_enabled' ) ) ) {
			add_action( 'user_register', [ $instance, 'on_user_register' ], 10, 1 );
			add_action( 'woocommerce_created_customer', [ $instance, 'on_woocommerce_created_customer' ], 99, 1 );
		}

		if ( Options::to_boolean( $options->get( 'general', 'engagement_event_search_enabled' ) ) ) {
			add_filter( 'body_class', [ $instance, 'filter_body_class' ], 10, 1 );
			// Priority 1 so the marker lands before any integration that
			// adds content via `wp_body_open` and reads `document.body`.
			add_action( 'wp_body_open', [ $instance, 'echo_search_term_marker' ], 1 );
			// Priority 9, ahead of WooCommerce's redirect of a product search
			// with a single match, which skips the results page.
			add_action( 'template_redirect', [ $instance, 'watch_single_result_redirect' ], 9 );
		}

		return $instance;
	}

	/**
	 * Handle `wp_login` and queue a `login` event.
	 *
	 * @param string  $user_login The login name of the user (unused, signature requirement).
	 * @param WP_User $user       The logged-in user.
	 */
	public function on_login( string $user_login, WP_User $user ): void {
		unset( $user_login );

		/**
		 * Method label for the `login` event. Defaults to `wordpress`
		 * for every login path (WP core, Woo My Account, REST). Sites
		 * with social-login plugins can override per provider.
		 *
		 * @param string  $method Default method label.
		 * @param WP_User $user   The logged-in user.
		 */
		// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- GA4 method labels are conventionally lowercase.
		$method = (string) apply_filters( 'gtmkit_engagement_event_login_method', 'wordpress', $user );

		$this->maybe_write_event(
			'login',
			[
				'event'  => 'login',
				'method' => $method,
			]
		);
	}

	/**
	 * Handle `user_register` and queue a `sign_up` event.
	 *
	 * Suppresses emission when the registration originates from an
	 * admin context (bulk import, programmatic user creation in the
	 * dashboard). The late `woocommerce_created_customer` hook
	 * upgrades the method to `woocommerce` when the registration was
	 * part of a Woo checkout or My Account flow.
	 *
	 * @param int $user_id Newly created user ID.
	 */
	public function on_user_register( int $user_id ): void {
		if ( is_admin() ) {
			return;
		}

		/**
		 * Method label for the `sign_up` event from the WordPress
		 * core hook. The Woo-specific hook upgrades this to
		 * `woocommerce` after the fact.
		 *
		 * @param string $method  Default method label.
		 * @param int    $user_id Newly created user ID.
		 */
		// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- GA4 method labels are conventionally lowercase.
		$method = (string) apply_filters( 'gtmkit_engagement_event_signup_method', 'wordpress', $user_id );

		$this->maybe_write_event(
			'sign_up',
			[
				'event'  => 'sign_up',
				'method' => $method,
			]
		);
	}

	/**
	 * Handle `woocommerce_created_customer` and upgrade the queued
	 * `sign_up` method to `woocommerce`. Runs at priority 99 so it
	 * lands after `user_register`.
	 *
	 * @param int $user_id Newly created customer user ID.
	 */
	public function on_woocommerce_created_customer( int $user_id ): void {
		if ( is_admin() ) {
			return;
		}

		/**
		 * Method label for the `sign_up` event when WooCommerce
		 * created the account. Lets sites distinguish checkout
		 * sign-ups from My Account sign-ups via the user meta.
		 *
		 * @param string $method  Default method label.
		 * @param int    $user_id Newly created customer user ID.
		 */
		$method = (string) apply_filters( 'gtmkit_engagement_event_signup_method', 'woocommerce', $user_id );

		$this->maybe_write_event(
			'sign_up',
			[
				'event'  => 'sign_up',
				'method' => $method,
			]
		);
	}

	/**
	 * Add the `gtmkit-search-results` body class on search results
	 * pages with a non-empty query. The class is the only reliable
	 * frontend signal because some themes manually emit the `<body>`
	 * tag and skip the `body_class()` template tag, but every theme
	 * that wants block compatibility includes the class list.
	 *
	 * Cache-safe: the class is a pure function of the query string,
	 * which the cache already keys on.
	 *
	 * @param array<int, string> $classes Existing body classes.
	 * @return array<int, string>
	 */
	public function filter_body_class( array $classes ): array {
		if ( ! $this->is_search_results_page() ) {
			return $classes;
		}

		if ( '' === $this->current_search_term() ) {
			return $classes;
		}

		$classes[] = 'gtmkit-search-results';

		return $classes;
	}

	/**
	 * On a search request, watch for a redirect to the single result.
	 *
	 * WooCommerce sends a product search with exactly one match straight
	 * to the product page, so the results page that carries the search
	 * marker never renders. The search is then handed to the next page
	 * through the engagement cookie, the same cache-safe route the
	 * `login` and `sign_up` events take.
	 */
	public function watch_single_result_redirect(): void {
		if ( ! $this->is_search_results_page() || '' === $this->current_search_term() ) {
			return;
		}

		// First in line, so the location is compared before a language or
		// tracking plugin rewrites it.
		add_filter( 'wp_redirect', [ $this, 'on_search_redirect' ], PHP_INT_MIN, 1 );
	}

	/**
	 * Queue the `search` event when a search redirects to its single result.
	 *
	 * Only a redirect to the permalink of the one post the search found
	 * counts, so a redirect that lands on another results page, which
	 * reports the search itself, is never counted twice.
	 *
	 * @param mixed $location The redirect target.
	 * @return mixed The redirect target, unchanged.
	 */
	public function on_search_redirect( $location ) {
		global $wp_query;

		remove_filter( 'wp_redirect', [ $this, 'on_search_redirect' ], PHP_INT_MIN );

		if (
			! is_string( $location )
			|| ! $wp_query instanceof WP_Query
			|| 1 !== (int) $wp_query->found_posts
			|| empty( $wp_query->post )
			|| get_permalink( $wp_query->post ) !== $location
		) {
			return $location;
		}

		$this->maybe_write_event(
			'search',
			[
				'event'       => 'search',
				'search_term' => $this->current_search_term(),
			]
		);

		return $location;
	}

	/**
	 * Echo a `<script>` setting `document.body.dataset.gtmkitSearchTerm`
	 * on `wp_body_open`. The frontend module reads the dataset rather
	 * than re-parsing the URL so URL-rewriting plugins do not throw
	 * the matcher off.
	 *
	 * Setting via JS (rather than directly on the `<body>` tag) keeps
	 * the surface compatible with themes that strip unknown body
	 * attributes via filter, and avoids needing a custom
	 * `body_attributes` hook that WordPress does not provide.
	 *
	 * Term is JSON-encoded so quotes and special characters survive
	 * intact. Cache-safe: the term is part of the URL query string,
	 * which the cache already keys on.
	 */
	public function echo_search_term_marker(): void {
		if ( ! $this->is_search_results_page() ) {
			return;
		}

		$term = $this->current_search_term();
		if ( '' === $term ) {
			return;
		}

		// JSON_HEX_TAG / _AMP / _APOS / _QUOT escape the four characters
		// that could break out of an inline `<script>` tag, so the
		// encoded value is safe to print without further escaping.
		// Re-escaping with `esc_html()` would corrupt the JSON syntax.
		$encoded = wp_json_encode( $term, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $encoded ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $encoded is a JSON-encoded string with HTML-special characters escaped via JSON flags above; re-escaping would corrupt the JS literal.
		echo '<script id="gtmkit-engagement-search-term">document.body.dataset.gtmkitSearchTerm=' . $encoded . ';</script>';
	}

	/**
	 * Whether the current request is a search results page.
	 *
	 * Defaults to `is_search()` AND non-empty query. The
	 * `gtmkit_is_search_results_page` filter lets sites with custom
	 * search templates that bypass `is_search()` opt in.
	 *
	 * @return bool
	 */
	public function is_search_results_page(): bool {
		global $wp_query;

		$base = function_exists( 'is_search' ) && is_search();

		/**
		 * Whether the current request should be treated as a search
		 * results page for the purpose of emitting the `search`
		 * engagement event. Useful for headless or block-based
		 * templates that bypass `is_search()`.
		 *
		 * @param bool          $is_search Current decision.
		 * @param WP_Query|null $query     The current main query.
		 */
		return (bool) apply_filters(
			'gtmkit_is_search_results_page',
			$base,
			$wp_query instanceof WP_Query ? $wp_query : null
		);
	}

	/**
	 * Resolve and filter the current search term.
	 *
	 * @return string Trimmed, decoded search term; empty string when
	 *                the query is empty.
	 */
	public function current_search_term(): string {
		$raw = '';
		if ( function_exists( 'get_search_query' ) ) {
			$raw = (string) get_search_query( false );
		}

		// `get_search_query` returns the URL-decoded value already.
		$term = trim( $raw );

		/**
		 * The search term carried by the `search` engagement event.
		 * Runs before the term reaches the frontend so the same value
		 * the JS pushes is the value the filter sees.
		 *
		 * @param string $term Trimmed, URL-decoded search term.
		 */
		$term = (string) apply_filters( 'gtmkit_engagement_event_search_term', $term );

		return trim( $term );
	}

	/**
	 * Write the engagement-event cookie if the visitor allows it, the
	 * final-veto filter permits, and headers have not yet been sent.
	 *
	 * The cookie serves analytics, so it is not stored for a visitor who
	 * has declined statistics in a consent plugin that supports the WP
	 * Consent API. Without the WP Consent API there is no per-visitor
	 * answer the server can read, and the cookie is written. The consent
	 * result is the default handed to the veto filter, which keeps the
	 * last word.
	 *
	 * @param string               $event_name Event name (used by filters and logging only).
	 * @param array<string, mixed> $payload    Cookie payload.
	 */
	private function maybe_write_event( string $event_name, array $payload ): void {
		/**
		 * Final veto applied just before the cookie is written. Lets
		 * a site drop any engagement event for any reason without
		 * touching the admin toggles, or return `true` to write the
		 * cookie even for a visitor who declined.
		 *
		 * @param bool                  $should_emit Whether the visitor allows the cookie: the WP Consent API answer for the consent category, or `true` without the WP Consent API.
		 * @param string                $event_name  Event name.
		 * @param array<string, mixed>  $payload     Event payload that will be written.
		 */
		$should_emit = (bool) apply_filters( 'gtmkit_engagement_event_should_emit', $this->visitor_allows_cookie( $event_name ), $event_name, $payload );
		if ( ! $should_emit ) {
			return;
		}

		// `setcookie()` silently fails after headers have been sent
		// (it warns instead). Bail early so the rest of the request
		// is not contaminated by a stray warning.
		if ( ! $this->headers_already_sent() ) {
			$this->write_cookie( $payload );
		}
	}

	/**
	 * Test seam around PHP's native `headers_sent()`.
	 *
	 * Patchwork (used by the BrainMonkey unit harness) cannot redefine
	 * PHP internals without an opt-in `patchwork.json`. Wrapping the
	 * call in a protected method lets the unit tests override it via a
	 * subclass without needing the JSON file or special test
	 * configuration.
	 *
	 * @return bool
	 */
	protected function headers_already_sent(): bool {
		return headers_sent();
	}

	/**
	 * Whether the visitor allows the engagement-event cookie.
	 *
	 * Asks the WP Consent API when it is active, and allows the cookie
	 * when it is not.
	 *
	 * @param string $event_name Event name, passed to the category filter.
	 * @return bool
	 */
	private function visitor_allows_cookie( string $event_name ): bool {
		if ( ! $this->consent_api_available() ) {
			return true;
		}

		/**
		 * WP Consent API category the engagement-event cookie is
		 * checked against. Change it when the site's consent plugin
		 * files analytics under another category.
		 *
		 * @param string $category   Consent category. Default `statistics`.
		 * @param string $event_name Event name: `login`, `sign_up` or `search`.
		 */
		$category = apply_filters( 'gtmkit_engagement_event_consent_category', self::CONSENT_CATEGORY, $event_name );
		if ( ! is_string( $category ) || '' === $category ) {
			$category = self::CONSENT_CATEGORY;
		}

		// The WP Consent API reads an unknown category as `functional`, which
		// is normally always allowed, so a mistyped category would set the
		// cookie for a visitor who declined statistics.
		if ( ! $this->is_known_consent_category( $category ) ) {
			$category = self::CONSENT_CATEGORY;
		}

		return (bool) wp_has_consent( $category );
	}

	/**
	 * Test seam: whether the WP Consent API knows the category.
	 *
	 * @param string $category Consent category.
	 * @return bool
	 */
	protected function is_known_consent_category( string $category ): bool {
		if ( ! function_exists( 'wp_validate_consent_category' ) ) {
			return true;
		}

		return wp_validate_consent_category( $category ) === $category;
	}

	/**
	 * Test seam: whether the WP Consent API is active.
	 *
	 * A function defined in one unit test stays defined for the rest of
	 * the process, so tests override this method instead of relying on
	 * whether `wp_has_consent()` happens to exist.
	 *
	 * @return bool
	 */
	protected function consent_api_available(): bool {
		return function_exists( 'wp_has_consent' );
	}

	/**
	 * Write the engagement-event cookie.
	 *
	 * The raw JSON payload is handed to `setcookie()` unmodified.
	 * `setcookie()` URL-encodes the value on the way out, so the
	 * frontend module only needs a single `decodeURIComponent` to
	 * recover the JSON. Adding our own `rawurlencode()` here would
	 * double-encode and break the JS-side `JSON.parse`.
	 *
	 * @param array<string, mixed> $payload Payload encoded as JSON.
	 */
	private function write_cookie( array $payload ): void {
		$json = wp_json_encode( $payload );
		if ( ! is_string( $json ) ) {
			return;
		}

		$value = $json;

		$name = self::cookie_name();

		$attributes = [
			'expires'  => time() + self::COOKIE_MAX_AGE,
			'path'     => self::cookie_path(),
			'domain'   => '',
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		];

		if ( null !== $this->cookie_writer ) {
			( $this->cookie_writer )( $name, $value, $attributes );
			return;
		}

		// PHP 7.3+ accepts the array form of `setcookie()`; this
		// project requires PHP 7.4+ so the array form is safe. The `@`
		// suppresses the warning PHP emits if a header sneaks out
		// between {@see self::headers_already_sent()} and this call
		// (extremely rare but cheaper to silence than to introduce a
		// second guard).
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- See block comment above.
		@setcookie( $name, $value, $attributes );
	}

	/**
	 * Filterable cookie name.
	 *
	 * @return string
	 */
	public static function cookie_name(): string {
		/**
		 * Cookie name used to hand off engagement events from the
		 * server to the frontend module. Override when a different
		 * cookie name is required for reverse-proxy or namespacing
		 * reasons.
		 *
		 * @param string $name Default cookie name.
		 */
		$name = (string) apply_filters( 'gtmkit_engagement_event_cookie_name', self::COOKIE_NAME );

		return '' !== $name ? $name : self::COOKIE_NAME;
	}

	/**
	 * Declare the engagement-event cookie to the WP Consent API, so
	 * consent plugins can list and classify it.
	 *
	 * Declared only when at least one of the events that write the
	 * cookie is enabled. Does nothing without the WP Consent API.
	 *
	 * @param Options $options An instance of Options.
	 */
	public static function declare_cookie( Options $options ): void {
		if ( ! function_exists( 'wp_add_cookie_info' ) ) {
			return;
		}

		$enabled =
			Options::to_boolean( $options->get( 'general', 'engagement_event_login_enabled' ) )
			|| Options::to_boolean( $options->get( 'general', 'engagement_event_signup_enabled' ) )
			|| Options::to_boolean( $options->get( 'general', 'engagement_event_search_enabled' ) );
		if ( ! $enabled ) {
			return;
		}

		wp_add_cookie_info(
			self::cookie_name(),
			'GTM Kit',
			self::CONSENT_CATEGORY,
			__( '5 minutes', 'gtm-kit' ),
			__( 'Carries a login, a sign-up or a search with a single result to the next page so it can be counted. It is removed as soon as that page has read it.', 'gtm-kit' ),
			__( 'The search term the visitor typed, for a search with a single result. Nothing for a login or a sign-up beyond the event name and how it happened.', 'gtm-kit' ),
			false,
			false,
			'HTTP'
		);
	}

	/**
	 * Site-relative cookie path so subdirectory installs scope the
	 * cookie correctly.
	 *
	 * @return string
	 */
	public static function cookie_path(): string {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		return is_string( $path ) && '' !== $path ? $path : '/';
	}
}
