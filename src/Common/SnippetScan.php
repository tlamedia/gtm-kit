<?php
/**
 * GTM Kit plugin file.
 *
 * @package GTM Kit
 */

namespace TLA_Media\GTM_Kit\Common;

use TLA_Media\GTM_Kit\Admin\PluginAvailability;
use TLA_Media\GTM_Kit\Frontend\UrlExclusion;
use TLA_Media\GTM_Kit\Options\Options;
use WP_Error;

/**
 * Server-side scan of a sample page for tracking implementations.
 *
 * One scheduled request per day fetches a sample page the way an anonymous
 * visitor would receive it, identifies every tracking implementation in the
 * response, and stores the finding. Every consumer, the notices and the Site
 * Health test alike, reads that stored finding: nothing performs the fetch
 * inline, and nothing runs on a visitor request.
 *
 * A server-side fetch sees the HTML the server sends. It cannot see a
 * container that a consent platform or another loader injects later in the
 * browser, so an absent container is reported as "not found in the response",
 * never as "not loading". That distinction is what the third result state,
 * `inconclusive`, and the deliberately narrow wording exist for.
 *
 * A CDN can vary the page on the request's `Accept` header, adding a Google
 * tag gateway loader only for requests that accept HTML, so the scan asks for
 * the page the way a browser does. Where the server cannot reach the CDN at
 * all, because it resolves its own name internally, the settings app makes
 * the same request from the browser and posts the page back; only the
 * gateway finding derived from it is kept.
 */
final class SnippetScan {

	/**
	 * The standalone option holding the last scan result.
	 *
	 * Stored outside the `gtmkit` options array, and never autoloaded: the
	 * result is evidence about the site rather than configuration of it, and
	 * only the admin surfaces that report it ever read it.
	 *
	 * @var string
	 */
	public const OPTION = 'gtmkit_snippet_scan';

	/**
	 * The standalone option holding the gateway finding of the last browser check.
	 *
	 * Never autoloaded, and never holding the page itself: only the finding
	 * derived from it and when it was made.
	 *
	 * @var string
	 */
	public const BROWSER_CHECK_OPTION = 'gtmkit_cdn_gateway_check';

	/**
	 * The largest page the browser check accepts, in bytes.
	 *
	 * @var int
	 */
	public const BROWSER_CHECK_MAX_BYTES = 2097152;

	/**
	 * The scheduled event that performs the scan.
	 *
	 * @var string
	 */
	public const SCAN_HOOK = 'gtmkit_snippet_scan';

	/**
	 * The Action Scheduler group scheduled scans belong to.
	 *
	 * @var string
	 */
	private const SCHEDULER_GROUP = 'gtmkit';

	/**
	 * The shape of the stored result.
	 *
	 * A stored result carrying any other version is ignored, so a future
	 * change to the shape never has to migrate old data.
	 *
	 * @var int
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * At least one tracking implementation was identified in the response.
	 *
	 * @var string
	 */
	public const STATE_FOUND = 'found';

	/**
	 * The fetch succeeded, the response looked like a complete page, and no
	 * implementation was identified.
	 *
	 * @var string
	 */
	public const STATE_NOT_FOUND = 'not_found';

	/**
	 * Nothing can be concluded from this scan. See the `reason` field.
	 *
	 * @var string
	 */
	public const STATE_INCONCLUSIVE = 'inconclusive';

	/**
	 * The request to the site's own URL did not complete.
	 *
	 * @var string
	 */
	public const REASON_LOOPBACK_BLOCKED = 'loopback_blocked';

	/**
	 * The request failed for a reason other than a blocked loopback.
	 *
	 * @var string
	 */
	public const REASON_REQUEST_FAILED = 'request_failed';

	/**
	 * The response carried a status outside the 2xx range.
	 *
	 * @var string
	 */
	public const REASON_HTTP_STATUS = 'http_status';

	/**
	 * The response body was empty.
	 *
	 * @var string
	 */
	public const REASON_EMPTY_RESPONSE = 'empty_response';

	/**
	 * The response was not HTML.
	 *
	 * @var string
	 */
	public const REASON_NOT_HTML = 'not_html';

	/**
	 * The response looked like a truncated document.
	 *
	 * @var string
	 */
	public const REASON_INCOMPLETE_RESPONSE = 'incomplete_response';

	/**
	 * The scan URL matches an active exclusion pattern, so GTM Kit outputs
	 * nothing there by design.
	 *
	 * @var string
	 */
	public const REASON_URL_EXCLUDED = 'url_excluded';

	/**
	 * More than one distinct container is present.
	 *
	 * @var string
	 */
	public const DUPLICATE_CONTAINERS = 'multiple_containers';

	/**
	 * The same container is loaded by more than one script.
	 *
	 * @var string
	 */
	public const DUPLICATE_REPEATED = 'repeated_container';

	/**
	 * A Google tag is loaded directly alongside the container.
	 *
	 * @var string
	 */
	public const DUPLICATE_GTAG = 'gtag_alongside_gtm';

	/**
	 * Markers left in the page by tools that add tracking code but are not
	 * plugins GTM Kit already checks for by name.
	 *
	 * Used only to name a culprit once a duplicate has been established, and
	 * only after the active-plugin check has come up empty: a plugin that is
	 * demonstrably active beats a string in the HTML every time.
	 *
	 * @var array<int, array<string, string>>
	 */
	private const SIGNATURES = [
		[
			'pattern' => '~Google Tag Manager for WordPress by gtm4wp~i',
			'name'    => 'Google Tag Manager for WordPress',
		],
		[
			'pattern' => '~(?:added|snippet) by Site Kit|google-site-kit~i',
			'name'    => 'Site Kit by Google',
		],
		[
			'pattern' => '~MonsterInsights~i',
			'name'    => 'MonsterInsights',
		],
		[
			'pattern' => '~ExactMetrics~i',
			'name'    => 'ExactMetrics',
		],
		[
			'pattern' => '~snippet added by WPCode|wpcode-~i',
			'name'    => 'WPCode',
		],
		[
			'pattern' => '~Header Footer Code Manager|\bhfcm[-_]~i',
			'name'    => 'Header Footer Code Manager',
		],
	];

	/**
	 * Plugins that load a Google tag of their own, keyed by plugin file.
	 *
	 * These are not Tag Manager conflicts, so they stay out of the conflicting
	 * plugins list. They are consulted only to name the source of a Google tag
	 * found beside the container, where the tag may be injected inline without
	 * leaving the plugin's name anywhere in the page.
	 *
	 * Being active is not enough: a plugin can be active without outputting
	 * its tag, for example before it is connected to an account. Each entry
	 * therefore also carries a marker its own tag output always contains, and
	 * the plugin is named only when both hold.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const GTAG_SOURCES = [
		'google-listings-and-ads/google-listings-and-ads.php' => [
			'pattern' => '~["\']groups["\']\s*:\s*["\']GLA["\']~',
			'name'    => 'Google for WooCommerce',
		],
	];

	/**
	 * The `Accept` header a browser sends for a page.
	 *
	 * @var string
	 */
	private const ACCEPT_HTML = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';

	/**
	 * Seconds to wait for the sample page.
	 *
	 * @var int
	 */
	private const REQUEST_TIMEOUT = 10;

	/**
	 * The query argument carrying a manual rescan request.
	 *
	 * @var string
	 */
	private const RESCAN_ARG = 'gtmkit-snippet-rescan';

	/**
	 * The nonce action guarding a manual rescan.
	 *
	 * @var string
	 */
	private const RESCAN_NONCE = 'gtmkit-snippet-rescan';

	/**
	 * An instance of Options.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Constructor.
	 *
	 * @param Options $options An instance of Options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register the scan engine.
	 *
	 * The scan performs a blocking HTTP request, so it is attached in the
	 * admin and on cron requests only. A visitor request never reaches it:
	 * there is no hook here that a page render fires.
	 *
	 * @param Options $options An instance of Options.
	 *
	 * @return void
	 */
	public static function register( Options $options ): void {

		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}

		$instance = new self( $options );

		add_action( self::SCAN_HOOK, [ $instance, 'run_scheduled_scan' ] );

		if ( is_admin() ) {
			add_action( 'admin_init', [ $instance, 'schedule_daily_event' ] );
			add_action( 'admin_init', [ $instance, 'handle_rescan_request' ] );
		}
	}

	/**
	 * Schedule the daily scan.
	 *
	 * Action Scheduler when the site has it, WP-Cron otherwise, matching how
	 * the plugin schedules its other daily work.
	 *
	 * @return void
	 */
	public function schedule_daily_event(): void {

		// Both branches describe the same daily recurrence from the same
		// starting point. A single action would fire once and leave nothing
		// behind: this method only runs on admin_init, so a store nobody logs
		// into would stop scanning while Site Health and the dashboard still
		// presented the last result as current.
		$first_run = strtotime( 'midnight' );

		if ( class_exists( 'ActionScheduler' ) ) {
			if ( ! as_next_scheduled_action( self::SCAN_HOOK ) ) {
				as_schedule_recurring_action( $first_run, DAY_IN_SECONDS, self::SCAN_HOOK, [], self::SCHEDULER_GROUP );
			}

			return;
		}

		if ( ! wp_next_scheduled( self::SCAN_HOOK ) ) {
			wp_schedule_event( $first_run, 'daily', self::SCAN_HOOK );
		}
	}

	/**
	 * Cancel every scheduled scan.
	 *
	 * Called on deactivation, so a deactivated plugin leaves no scheduled
	 * request behind on either scheduler.
	 *
	 * @return void
	 */
	public static function clear_scheduled_event(): void {

		wp_clear_scheduled_hook( self::SCAN_HOOK );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::SCAN_HOOK, [], self::SCHEDULER_GROUP );
		}
	}

	/**
	 * Perform the scheduled scan.
	 *
	 * @return void
	 */
	public function run_scheduled_scan(): void {
		$this->run_scan();
	}

	/**
	 * Perform a scan and store its result.
	 *
	 * @return array<string, mixed> The stored result.
	 */
	public function run_scan(): array {

		$url = $this->get_scan_url();

		$result = $this->scan( $url );

		update_option( self::OPTION, $result, false );

		return $result;
	}

	/**
	 * Resolve the URL the scan requests.
	 *
	 * @return string
	 */
	public function get_scan_url(): string {

		/**
		 * Filters the sample page the tracking scan requests.
		 *
		 * One request runs per scan, against the site's home page by
		 * default. Point this at another URL when the home page is not
		 * representative of the site's pages, for example when it is a
		 * redirect or a landing page that carries no tracking.
		 *
		 * @param string $url The URL to scan.
		 */
		$url = (string) apply_filters( 'gtmkit_snippet_scan_url', home_url( '/' ) );

		return $url;
	}

	/**
	 * Fetch the sample page and interpret the response.
	 *
	 * @param string $url The URL to scan.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function scan( string $url ): array {

		if ( $this->is_excluded( $url ) ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, self::REASON_URL_EXCLUDED );
		}

		$response = wp_remote_get(
			$url,
			[
				'timeout'     => self::REQUEST_TIMEOUT,
				'redirection' => 5,
				// No cookies and no cache-busting argument: the scan must see
				// what an anonymous visitor receives, full-page cache and all.
				'cookies'     => [],
				// Asked for the way a browser asks for a page, because an edge
				// that varies the response on this header serves visitors a
				// different page than it serves a bare request.
				'headers'     => [ 'Accept' => self::ACCEPT_HTML ],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, $this->reason_for_error( $response ) );
		}

		$status    = (int) wp_remote_retrieve_response_code( $response );
		$final_url = $this->get_final_url( $response, $url );

		if ( $status < 200 || $status >= 300 ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, self::REASON_HTTP_STATUS, $status, $final_url );
		}

		$body = (string) wp_remote_retrieve_body( $response );

		if ( trim( $body ) === '' ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, self::REASON_EMPTY_RESPONSE, $status, $final_url );
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		$content_type = is_array( $content_type ) ? (string) reset( $content_type ) : (string) $content_type;

		if ( ! $this->looks_like_html( $body, $content_type ) ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, self::REASON_NOT_HTML, $status, $final_url );
		}

		$implementations = SnippetScanDetector::detect( $body, $this->get_own_output_fingerprint() );

		if ( $implementations !== [] ) {
			// Evidence of tracking stands on its own. Only the absence of
			// evidence needs a complete document to mean anything, so
			// completeness is checked below rather than here.
			return $this->build_result(
				$url,
				self::STATE_FOUND,
				'',
				$status,
				$final_url,
				$implementations,
				$this->analyse_duplicates( $implementations, $body ),
				$this->analyse_gateway( $implementations )
			);
		}

		if ( ! $this->looks_complete( $body ) ) {
			return $this->build_result( $url, self::STATE_INCONCLUSIVE, self::REASON_INCOMPLETE_RESPONSE, $status, $final_url );
		}

		return $this->build_result( $url, self::STATE_NOT_FOUND, '', $status, $final_url );
	}

	/**
	 * Whether the scan URL is one GTM Kit deliberately outputs nothing on.
	 *
	 * Scanning an excluded URL would find no container and prove nothing, so
	 * the result is inconclusive rather than a finding.
	 *
	 * @param string $url The URL to scan.
	 *
	 * @return bool
	 */
	private function is_excluded( string $url ): bool {

		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || $path === '' ) {
			$path = '/';
		}

		return UrlExclusion::is_excluded( $path, $this->options->get( 'general', 'excluded_url_patterns' ) );
	}

	/**
	 * Map a transport error to a result reason.
	 *
	 * A request to the site's own URL that never completes is, in practice,
	 * a site whose server cannot reach itself: loopback requests are blocked
	 * by a firewall, a hosting rule or a DNS split. Anything else is reported
	 * as a plain request failure so the wording never overstates the cause.
	 *
	 * @param WP_Error $error The transport error.
	 *
	 * @return string
	 */
	private function reason_for_error( WP_Error $error ): string {

		$blocked = [
			'http_request_failed',
			'http_request_not_executed',
		];

		return in_array( $error->get_error_code(), $blocked, true )
			? self::REASON_LOOPBACK_BLOCKED
			: self::REASON_REQUEST_FAILED;
	}

	/**
	 * Resolve the URL the response was finally served from.
	 *
	 * @param array<string, mixed> $response The response.
	 * @param string               $fallback The requested URL.
	 *
	 * @return string
	 */
	private function get_final_url( array $response, string $fallback ): string {

		if ( ! isset( $response['http_response'] ) ) {
			return $fallback;
		}

		$http_response = $response['http_response'];

		if ( ! $http_response instanceof \WP_HTTP_Requests_Response ) {
			return $fallback;
		}

		$final = (string) $http_response->get_response_object()->url;

		return ( $final !== '' ) ? $final : $fallback;
	}

	/**
	 * Whether the response is HTML.
	 *
	 * @param string $body The response body.
	 * @param string $content_type The response content type header.
	 *
	 * @return bool
	 */
	private function looks_like_html( string $body, string $content_type ): bool {

		if ( $content_type !== '' && stripos( $content_type, 'html' ) === false ) {
			return false;
		}

		return stripos( $body, '<html' ) !== false || stripos( $body, '<body' ) !== false;
	}

	/**
	 * Whether the response looks like a whole document rather than a truncated one.
	 *
	 * @param string $body The response body.
	 *
	 * @return bool
	 */
	private function looks_complete( string $body ): bool {
		return stripos( $body, '</html>' ) !== false || stripos( $body, '</body>' ) !== false;
	}

	/**
	 * Describe GTM Kit's own output, so implementations can be told apart.
	 *
	 * @return array<string, string> Keys: `container`, `domain`, `loader`.
	 */
	public function get_own_output_fingerprint(): array {

		$domain = (string) $this->options->get( 'general', 'sgtm_domain' );
		$loader = (string) $this->options->get( 'general', 'sgtm_container_identifier' );
		$issued = ( new StapeLoader( $this->options ) )->get_active();

		if ( null !== $issued ) {
			// Stape names the issued loader file, so the identifier no longer matches it.
			$loader = $issued['path'];
		}

		return [
			'container' => (string) $this->options->get( 'general', 'gtm_id' ),
			'domain'    => ( $domain !== '' ) ? $domain : 'www.googletagmanager.com',
			'loader'    => ( $loader !== '' ) ? $loader : 'gtm',
		];
	}

	/**
	 * Assemble a result.
	 *
	 * @param string                           $url The URL that was scanned.
	 * @param string                           $state One of the STATE_* constants.
	 * @param string                           $reason One of the REASON_* constants, or an empty string.
	 * @param int                              $status The HTTP status code, or 0.
	 * @param string                           $final_url The URL after redirects.
	 * @param array<int, array<string, mixed>> $implementations The identified implementations.
	 * @param array<string, mixed>|null        $duplicate The duplicate finding, or null for none.
	 * @param array<string, mixed>|null        $gateway The gateway finding, or null for none.
	 *
	 * @return array<string, mixed>
	 */
	private function build_result( string $url, string $state, string $reason, int $status = 0, string $final_url = '', array $implementations = [], ?array $duplicate = null, ?array $gateway = null ): array {

		return [
			'schema'           => self::SCHEMA_VERSION,
			'url'              => $url,
			'final_url'        => ( $final_url !== '' ) ? $final_url : $url,
			'scanned_at'       => time(),
			'state'            => $state,
			'reason'           => $reason,
			'status'           => $status,
			'implementations'  => $implementations,
			'container_output' => $this->container_output_is_on(),
			'cmp'              => CMPDetection::detect_active_cmp(),
			'duplicate'        => $duplicate ?? self::no_duplicate(),
			'gateway'          => $gateway ?? self::no_gateway(),
		];
	}

	/**
	 * The gateway finding of a page that carries no loader from a CDN or host.
	 *
	 * @return array{found: bool, path: string, container: string, cdn: string}
	 */
	private static function no_gateway(): array {

		return [
			'found'     => false,
			'path'      => '',
			'container' => '',
			'cdn'       => '',
		];
	}

	/**
	 * Find a loader a CDN or host added for this site's own container.
	 *
	 * A gateway loader for some other container is not this finding: it is a
	 * second container, and {@see self::analyse_duplicates()} reports it so.
	 *
	 * @param array<int, array<string, mixed>> $implementations The identified implementations.
	 *
	 * @return array{found: bool, path: string, container: string, cdn: string}
	 */
	private function analyse_gateway( array $implementations ): array {

		foreach ( $implementations as $implementation ) {
			if ( $this->is_own_gateway_loader( $implementation ) ) {
				return [
					'found'     => true,
					'path'      => (string) ( $implementation['path'] ?? '' ),
					'container' => strtoupper( (string) $implementation['container'] ),
					'cdn'       => (string) ( $implementation['cdn'] ?? '' ),
				];
			}
		}

		return self::no_gateway();
	}

	/**
	 * Whether an implementation is a CDN or host gateway loader for this site's container.
	 *
	 * @param array<string, mixed> $implementation An identified implementation.
	 *
	 * @return bool
	 */
	private function is_own_gateway_loader( array $implementation ): bool {

		$own = (string) $this->options->get( 'general', 'gtm_id' );

		return SnippetScanDetector::is_gateway_loader( $implementation )
			&& $own !== ''
			&& strcasecmp( (string) $implementation['container'], $own ) === 0;
	}

	/**
	 * The duplicate finding of a page that loads tracking at most once.
	 *
	 * @return array<string, mixed>
	 */
	private static function no_duplicate(): array {

		return [
			'type'       => '',
			'containers' => [],
			'culprit'    => '',
		];
	}

	/**
	 * Decide whether the page loads tracking more than once, and how.
	 *
	 * The three cases are kept apart because the fix differs for each: a
	 * second container is somebody else's measurement running alongside
	 * yours, the same container twice is one measurement counted twice, and a
	 * Google tag beside a container is a tag that may also be firing from
	 * inside it.
	 *
	 * Only script elements and inline bootstraps count as loads. The noscript
	 * iframe is the fallback of an implementation that is already counted,
	 * and a bare container ID is not loaded by anything. A loader a CDN or
	 * host adds for this site's own container is reported as a finding of
	 * its own, not as a second load: the container starts from whichever
	 * loader runs first. Its container still counts, so a different
	 * container beside it is reported as a second container and a Google
	 * tag beside it as a Google tag alongside the container.
	 *
	 * @param array<int, array<string, mixed>> $implementations The identified implementations.
	 * @param string                           $body The response body, for naming a culprit.
	 *
	 * @return array<string, mixed>
	 */
	private function analyse_duplicates( array $implementations, string $body ): array {

		$gtm_loads   = 0;
		$gtag_loads  = 0;
		$containers  = [];
		$gateway_gtm = false;

		foreach ( $implementations as $implementation ) {
			if ( ! SnippetScanDetector::counts_as_load( $implementation ) ) {
				continue;
			}

			// The gateway's container is running on the page, so a different
			// container or a Google tag beside it is reported. Its load is not
			// counted, so GTM Kit's loader for the same container is not
			// reported as the container loading twice.
			if ( $this->is_own_gateway_loader( $implementation ) ) {
				$container                = strtoupper( (string) $implementation['container'] );
				$containers[ $container ] = $container;
				$gateway_gtm              = true;
				continue;
			}

			if ( (string) $implementation['type'] === SnippetScanDetector::TYPE_GTAG ) {
				++$gtag_loads;
				continue;
			}

			++$gtm_loads;

			$container = (string) $implementation['container'];
			if ( $container !== '' ) {
				$containers[ strtoupper( $container ) ] = strtoupper( $container );
			}
		}

		$type = '';

		if ( count( $containers ) > 1 ) {
			$type = self::DUPLICATE_CONTAINERS;
		} elseif ( $gtm_loads > 1 ) {
			$type = self::DUPLICATE_REPEATED;
		} elseif ( ( $gtm_loads > 0 || $gateway_gtm ) && $gtag_loads > 0 ) {
			$type = self::DUPLICATE_GTAG;
		}

		if ( $type === '' ) {
			return self::no_duplicate();
		}

		return [
			'type'       => $type,
			'containers' => array_values( $containers ),
			'culprit'    => $this->identify_culprit( $body, $type ),
		];
	}

	/**
	 * Name what is adding the second implementation, if it can be named.
	 *
	 * Active plugins come first: a plugin that is demonstrably running is a
	 * stronger answer than a string that happens to appear in the HTML. For a
	 * Google tag beside the container, plugins known to load a Google tag of
	 * their own are checked next, and named only when their own tag is in the
	 * page; they never add a container, so they cannot explain the other two
	 * findings. The shipped signature list then covers
	 * the tools that add tracking code without being plugins GTM Kit tracks by
	 * name, above all theme hardcodes and code-snippet plugins. When nothing
	 * answers, the finding is reported without a name rather than with a guess.
	 *
	 * @param string $body The response body.
	 * @param string $type The duplicate finding, one of the DUPLICATE_* constants.
	 *
	 * @return string The name, or an empty string.
	 */
	private function identify_culprit( string $body, string $type ): string {

		Util::load_plugin_api();

		$availability = new PluginAvailability();
		$availability->register();

		foreach ( $availability->get_plugins( 'conflicting' ) as $plugin ) {
			if ( $availability->is_active( $plugin ) ) {
				return (string) $plugin['name'];
			}
		}

		if ( $type === self::DUPLICATE_GTAG ) {
			foreach ( self::GTAG_SOURCES as $plugin_file => $source ) {
				if ( is_plugin_active( $plugin_file ) && preg_match( $source['pattern'], $body ) === 1 ) {
					return $source['name'];
				}
			}
		}

		foreach ( self::SIGNATURES as $signature ) {
			if ( preg_match( $signature['pattern'], $body ) === 1 ) {
				return $signature['name'];
			}
		}

		return '';
	}

	/**
	 * Whether GTM Kit intends to output the container.
	 *
	 * A site that reports itself as somewhere the container does not belong
	 * is answered first: GTM Kit intends no container there, so a page
	 * without one is the intended result rather than evidence that something
	 * stripped it out.
	 *
	 * @return bool
	 */
	private function container_output_is_on(): bool {

		if ( SiteEnvironment::suppresses_container( $this->options ) ) {
			return false;
		}

		return Options::to_boolean( $this->options->get( 'general', 'container_active' ) )
			&& (bool) apply_filters( 'gtmkit_container_active', true )
			&& (string) $this->options->get( 'general', 'gtm_id' ) !== '';
	}

	/**
	 * Get the stored result of the last scan.
	 *
	 * @return array<string, mixed>|null The result, or null when no usable result is stored.
	 */
	public function get_result(): ?array {

		$stored = get_option( self::OPTION );

		if ( ! is_array( $stored ) || ( $stored['schema'] ?? 0 ) !== self::SCHEMA_VERSION ) {
			return null;
		}

		if ( ! isset( $stored['state'] ) || ! in_array( $stored['state'], [ self::STATE_FOUND, self::STATE_NOT_FOUND, self::STATE_INCONCLUSIVE ], true ) ) {
			return null;
		}

		return $stored;
	}

	/**
	 * Whether the scanned page carried a tracking implementation.
	 *
	 * Three-valued on purpose. `null` means the question is open: no scan has
	 * run, or the last one could not answer it. A caller that treats `null`
	 * as `false` turns "we do not know" into "your site is not measured",
	 * which is the one mistake this whole engine exists to avoid.
	 *
	 * @return bool|null True or false when the last scan settled it, null otherwise.
	 */
	public function has_container(): ?bool {

		$result = $this->get_result();

		if ( $result === null || $result['state'] === self::STATE_INCONCLUSIVE ) {
			return null;
		}

		return $result['state'] === self::STATE_FOUND;
	}

	/**
	 * Whether the scanned page loaded tracking more than once.
	 *
	 * Three-valued for the same reason as {@see self::has_container()}: a
	 * scan that found nothing, or could not be completed, has not established
	 * that the page is free of duplicates.
	 *
	 * @return bool|null True or false when the last scan settled it, null otherwise.
	 */
	public function has_duplicate_tracking(): ?bool {

		$result = $this->get_result();

		if ( $result === null || $result['state'] !== self::STATE_FOUND ) {
			return null;
		}

		return (string) $result['duplicate']['type'] !== '';
	}

	/**
	 * Whether a CDN or host adds its own loader for this site's container.
	 *
	 * Three-valued like {@see self::has_container()}. Answered from the daily
	 * scan and the latest browser check together: present when either found
	 * the loader, absent when the latest of each that settled the question
	 * did not, and `null` while neither has.
	 *
	 * @return bool|null True or false when settled, null otherwise.
	 */
	public function has_cdn_gateway(): ?bool {

		$finding = $this->get_cdn_gateway();

		return ( $finding === null ) ? null : $finding['found'];
	}

	/**
	 * The gateway finding, from the daily scan and the latest browser check together.
	 *
	 * @return array{found: bool, path: string, container: string, cdn: string}|null The finding, or null while neither has settled it.
	 */
	public function get_cdn_gateway(): ?array {

		$daily   = null;
		$browser = null;
		$result  = $this->get_result();

		if ( $result !== null && $result['state'] !== self::STATE_INCONCLUSIVE ) {
			// A result stored before the finding existed carries no key, and
			// reads as not found.
			$daily = self::normalise_gateway( $result['gateway'] ?? null );
		}

		$check = $this->get_browser_check();

		if ( $check !== null ) {
			$browser = $check['gateway'];
		}

		foreach ( [ $browser, $daily ] as $finding ) {
			if ( $finding !== null && $finding['found'] ) {
				return $finding;
			}
		}

		return ( $daily === null && $browser === null ) ? null : self::no_gateway();
	}

	/**
	 * Analyse a page the settings app fetched in the browser, and keep the gateway finding.
	 *
	 * The page goes through the same detector and analysis as the daily scan.
	 * Only the derived finding and a timestamp are stored; the page itself is
	 * discarded.
	 *
	 * @param string $html The page as the browser received it.
	 *
	 * @return array{found: bool, path: string, container: string, cdn: string}|null The finding, or null when the page is not HTML and nothing was stored.
	 */
	public function record_browser_check( string $html ): ?array {

		if ( strlen( $html ) > self::BROWSER_CHECK_MAX_BYTES || ! $this->looks_like_html( $html, '' ) ) {
			return null;
		}

		$finding = $this->analyse_gateway( SnippetScanDetector::detect( $html, $this->get_own_output_fingerprint() ) );

		update_option(
			self::BROWSER_CHECK_OPTION,
			[
				'checked_at' => time(),
				'gateway'    => $finding,
			],
			false
		);

		return $finding;
	}

	/**
	 * The stored result of the latest browser check.
	 *
	 * @return array{checked_at: int, gateway: array{found: bool, path: string, container: string, cdn: string}}|null The check, or null when none is stored.
	 */
	public function get_browser_check(): ?array {

		$stored = get_option( self::BROWSER_CHECK_OPTION );

		if ( ! is_array( $stored ) || ! isset( $stored['checked_at'] ) ) {
			return null;
		}

		$gateway = self::normalise_gateway( $stored['gateway'] ?? null );

		return [
			'checked_at' => (int) $stored['checked_at'],
			'gateway'    => $gateway,
		];
	}

	/**
	 * Whether the settings app should run the browser check now.
	 *
	 * At most once a day: the check is due when none is stored or the stored
	 * one is more than a day old. It is also due when the stored check found
	 * a loader and a later daily scan settled without one. The daily scan may
	 * not see a loader the browser does, so it cannot clear that finding on
	 * its own, but the loader may also be gone, and only the browser can tell
	 * which. Without this, a loader that was switched off would be reported
	 * for up to a day after the daily scan stopped seeing it.
	 *
	 * @return bool
	 */
	public function is_browser_check_due(): bool {

		$check = $this->get_browser_check();

		if ( $check === null || ( time() - $check['checked_at'] ) > DAY_IN_SECONDS ) {
			return true;
		}

		if ( ! $check['gateway']['found'] ) {
			return false;
		}

		$result = $this->get_result();

		return $result !== null
			&& $result['state'] !== self::STATE_INCONCLUSIVE
			&& (int) ( $result['scanned_at'] ?? 0 ) > $check['checked_at']
			&& ! self::normalise_gateway( $result['gateway'] ?? null )['found'];
	}

	/**
	 * What the settings app needs to run the browser check and report the finding.
	 *
	 * @return array{finding: array{found: bool, path: string, container: string, cdn: string}|null, checkDue: bool, scanUrl: string}
	 */
	public function get_cdn_gateway_client_state(): array {

		return [
			'finding'  => $this->get_cdn_gateway(),
			'checkDue' => $this->is_browser_check_due(),
			'scanUrl'  => $this->get_scan_url(),
		];
	}

	/**
	 * Read a stored gateway finding defensively.
	 *
	 * @param mixed $stored The stored finding.
	 *
	 * @return array{found: bool, path: string, container: string, cdn: string}
	 */
	private static function normalise_gateway( $stored ): array {

		if ( ! is_array( $stored ) || empty( $stored['found'] ) ) {
			return self::no_gateway();
		}

		return [
			'found'     => true,
			'path'      => (string) ( $stored['path'] ?? '' ),
			'container' => (string) ( $stored['container'] ?? '' ),
			'cdn'       => (string) ( $stored['cdn'] ?? '' ),
		];
	}

	/**
	 * Handle a manual rescan requested from an admin screen.
	 *
	 * @return void
	 */
	public function handle_rescan_request(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified below, once the request is known to be a rescan.
		if ( ! isset( $_GET[ self::RESCAN_ARG ] ) ) {
			return;
		}

		$capability = (string) apply_filters( 'gtmkit_admin_capability', is_multisite() ? 'manage_network_options' : 'manage_options' );

		if ( ! current_user_can( $capability ) || ! check_admin_referer( self::RESCAN_NONCE ) ) {
			return;
		}

		$this->run_scan();

		wp_safe_redirect( remove_query_arg( [ self::RESCAN_ARG, '_wpnonce' ] ) );
		exit;
	}

	/**
	 * Build the URL that triggers a manual rescan of the current screen.
	 *
	 * @return string
	 */
	public function get_rescan_url(): string {
		return wp_nonce_url( add_query_arg( self::RESCAN_ARG, '1' ), self::RESCAN_NONCE );
	}
}
