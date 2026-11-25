<?php
/**
 * Uninstall all GTM Kit data.
 *
 * @package GTM Kit
 */

// Exit if accessed directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gtmkit' );
delete_option( 'gtmkit_version' );
delete_option( 'gtmkit_initial_version' );
delete_option( 'gtmkit_activation_prevent_redirect' );
delete_option( 'gtmkit_support_sync' );
delete_option( 'gtmkit_snippet_scan' );
delete_option( 'gtmkit_cdn_gateway_check' );
delete_option( 'gtmkit_cdn_gateway_notice_dismissed' );
delete_option( 'gtmkit_sgtm_loader' );
delete_option( 'gtmkit_upgrade_notice_dismissals' );
delete_option( 'gtmkit_sgtm_loader_notice_dismissed' );
delete_option( 'gtmkit_gtg_notice_dismissed' );
delete_option( 'gtmkit_gtg_blocked_notice_dismissed' );
delete_option( 'gtmkit_gtg_health' );
delete_option( 'gtmkit_review_ask' );

// Remove settings-change lock rows a request left behind, for example when it ended before releasing its lock.
global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of rows written straight into the options table, with no API to delete them by prefix.
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'gtmkit_settings_change_lock_' ) . '%'
	)
);

// Remove the per-user introductions seen-state across all users.
delete_metadata( 'user', 0, '_gtmkit_introductions', '', true );
