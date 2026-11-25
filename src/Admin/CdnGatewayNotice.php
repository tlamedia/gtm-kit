<?php
/**
 * GTM Kit plugin file.
 *
 * @package GTM Kit
 */

namespace TLA_Media\GTM_Kit\Admin;

use TLA_Media\GTM_Kit\Common\SnippetScan;
use TLA_Media\GTM_Kit\Common\SnippetScanDetector;
use TLA_Media\GTM_Kit\Options\Options;

/**
 * Tells the site owner when their CDN or host adds its own loader for the container.
 *
 * A CDN that offers Google's tag gateway can add a loader for the site's
 * container to every page on the way to the visitor, beside the one GTM Kit
 * prints. Nothing on the site looks different, so without this notice the
 * site owner has no way to know which loader their container starts from.
 *
 * The notice states the fact and nothing more. It is not a problem to fix,
 * so it carries no instruction, and it never describes the page as loading
 * the container twice: two loaders for one container start one measurement.
 *
 * It exists only while the loader is found, which is why it carries its own
 * dismissal rather than leaving it to the notifications system. The dismissal
 * is cleared once the loader is no longer found, so a later reappearance is
 * reported again.
 */
final class CdnGatewayNotice {

	/**
	 * The notification id.
	 *
	 * @var string
	 */
	public const NOTIFICATION_ID = 'gtmkit-cdn-gateway-loader';

	/**
	 * The option recording that the notice was dismissed while the loader is found.
	 *
	 * @var string
	 */
	public const DISMISSED_OPTION = 'gtmkit_cdn_gateway_notice_dismissed';

	/**
	 * The documentation page about the Google tag gateway.
	 *
	 * @var string
	 */
	public const DOCUMENTATION_URL = 'https://gtmkit.com/documentation/google-tag-gateway/#utm_source=gtmkit-plugin&utm_medium=software&utm_term=cdn-gateway&utm_content=notification';

	/**
	 * An instance of SnippetScan.
	 *
	 * @var SnippetScan
	 */
	private SnippetScan $snippet_scan;

	/**
	 * An instance of Options.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * An instance of NotificationsHandler.
	 *
	 * @var NotificationsHandler
	 */
	private NotificationsHandler $notifications_handler;

	/**
	 * Constructor.
	 *
	 * @param SnippetScan          $snippet_scan An instance of SnippetScan.
	 * @param Options              $options An instance of Options.
	 * @param NotificationsHandler $notifications_handler An instance of NotificationsHandler.
	 */
	public function __construct( SnippetScan $snippet_scan, Options $options, NotificationsHandler $notifications_handler ) {
		$this->snippet_scan          = $snippet_scan;
		$this->options               = $options;
		$this->notifications_handler = $notifications_handler;
	}

	/**
	 * Register the notice.
	 *
	 * @param SnippetScan $snippet_scan An instance of SnippetScan.
	 * @param Options     $options An instance of Options.
	 *
	 * @return void
	 */
	public static function register( SnippetScan $snippet_scan, Options $options ): void {

		if ( ! is_admin() ) {
			return;
		}

		$instance = new self( $snippet_scan, $options, NotificationsHandler::get() );

		add_action( 'admin_init', [ $instance, 'evaluate' ], 20 );
	}

	/**
	 * Add or withdraw the notice to match the current finding.
	 *
	 * @return void
	 */
	public function evaluate(): void {

		$finding = $this->snippet_scan->get_cdn_gateway();

		if ( $finding === null || ! $finding['found'] || ! $this->container_is_active() ) {
			$this->notifications_handler->remove_notification_by_id( self::NOTIFICATION_ID );

			// The loader is no longer found, so a dismissal given while it was
			// no longer applies. If it returns, the owner is told again. An
			// unsettled finding is not a disappearance, and keeps the record.
			// Read first, because this runs on every admin request.
			if ( $finding !== null && ! $finding['found'] && false !== get_option( self::DISMISSED_OPTION, false ) ) {
				delete_option( self::DISMISSED_OPTION );
			}

			return;
		}

		if ( self::is_dismissed() ) {
			$this->notifications_handler->remove_notification_by_id( self::NOTIFICATION_ID );

			return;
		}

		$this->notifications_handler->add_notification( $this->build( $finding ) );
	}

	/**
	 * Remember that the notice was dismissed.
	 *
	 * @return void
	 */
	public static function dismiss(): void {
		update_option( self::DISMISSED_OPTION, true, false );
	}

	/**
	 * Whether the notice has been dismissed while the loader is found.
	 *
	 * @return bool
	 */
	public static function is_dismissed(): bool {
		return (bool) get_option( self::DISMISSED_OPTION, false );
	}

	/**
	 * Whether GTM Kit outputs the container.
	 *
	 * @return bool
	 */
	private function container_is_active(): bool {
		return Options::to_boolean( $this->options->get( 'general', 'container_active' ) ) && (bool) apply_filters( 'gtmkit_container_active', true );
	}

	/**
	 * Build the notice.
	 *
	 * @param array{found: bool, path: string, container: string, cdn: string} $finding The gateway finding.
	 *
	 * @return Notification
	 */
	private function build( array $finding ): Notification {

		$container = ( $finding['container'] !== '' ) ? $finding['container'] : (string) $this->options->get( 'general', 'gtm_id' );

		if ( $finding['cdn'] === SnippetScanDetector::CDN_CLOUDFLARE ) {
			$message = sprintf(
				/* translators: %s is a Google Tag Manager container ID, for example GTM-ABC1234. */
				esc_html__( 'Cloudflare adds its own loader for your Google Tag Manager container %s to your pages, next to the one GTM Kit prints. Your container starts from Cloudflare\'s loader.', 'gtm-kit' ),
				esc_html( $container )
			);
		} else {
			$message = sprintf(
				/* translators: %s is a Google Tag Manager container ID, for example GTM-ABC1234. */
				esc_html__( 'Your CDN or host adds its own loader for your Google Tag Manager container %s to your pages, next to the one GTM Kit prints. Your container starts from that loader.', 'gtm-kit' ),
				esc_html( $container )
			);
		}

		// The dashboard lifts every link out of the message and renders it as
		// an action button beside the notice, so the link goes last.
		$message .= ' <a href="' . esc_url( self::DOCUMENTATION_URL ) . '">' . esc_html__( 'Read what this means', 'gtm-kit' ) . '</a>';

		return new Notification(
			$message,
			esc_html__( 'Google tag gateway:', 'gtm-kit' ),
			[
				'id'   => self::NOTIFICATION_ID,
				'type' => Notification::NOTICE,
			]
		);
	}
}
