<?php
/**
 * Integration tests for how the notifications handler writes its set back to storage.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Admin\NotificationsHandler}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Admin;

use TLA_Media\GTM_Kit\Admin\Notification;
use TLA_Media\GTM_Kit\Admin\NotificationsHandler;
use WP_UnitTestCase;

/**
 * A handler only writes back a set it has read, so a late first use cannot wipe the stored notifications.
 */
final class NotificationsHandlerStorageTest extends WP_UnitTestCase {

	/**
	 * The administrator whose notifications are stored.
	 *
	 * @var int
	 */
	private int $user_id;

	/**
	 * Store one notification for a fresh administrator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $this->user_id );

		$notification = new Notification( 'A stored notice.', 'Stored', [ 'id' => 'gtmkit-stored-notice' ] );
		update_user_option( $this->user_id, NotificationsHandler::STORAGE_KEY, [ $notification->to_array() ] );
	}

	/**
	 * The notifications stored for the administrator.
	 *
	 * @return mixed
	 */
	private function stored() {
		return get_user_option( NotificationsHandler::STORAGE_KEY, $this->user_id );
	}

	/**
	 * A handler first used after `init` never read storage, so shutting down leaves storage alone.
	 *
	 * This is the request an add-on reaches the handler on for the first
	 * time from a later `init` callback, such as a REST or front-end request.
	 *
	 * @return void
	 */
	public function test_a_handler_that_never_read_storage_does_not_wipe_it(): void {
		$this->assertGreaterThan( 0, did_action( 'init' ), 'The test runs after init, as a late first use does.' );

		$handler = new NotificationsHandler();
		$handler->remove_notification_by_id( 'gtmkit-unrelated-notice', false );
		$handler->update_storage();

		$stored = $this->stored();
		$this->assertIsArray( $stored );
		$this->assertCount( 1, $stored );
	}

	/**
	 * A handler that read storage still clears it once its last notification is removed.
	 *
	 * @return void
	 */
	public function test_a_handler_that_read_storage_still_clears_it_when_emptied(): void {
		$handler = new NotificationsHandler();
		$handler->setup_current_notifications();
		$handler->remove_notification_by_id( 'gtmkit-stored-notice', false );
		$handler->update_storage();

		$this->assertFalse( $this->stored() );
	}

	/**
	 * A handler that read storage keeps a notification it did not touch.
	 *
	 * @return void
	 */
	public function test_a_handler_that_read_storage_keeps_untouched_notifications(): void {
		$handler = new NotificationsHandler();
		$handler->setup_current_notifications();
		$handler->update_storage();

		$stored = $this->stored();
		$this->assertIsArray( $stored );
		$this->assertCount( 1, $stored );
	}

	/**
	 * Deactivating the plugin still removes the stored notifications.
	 *
	 * @return void
	 */
	public function test_deactivation_removes_stored_notifications(): void {
		$handler = new NotificationsHandler();
		$handler->setup_current_notifications();
		$handler->deactivate_hook();
		$handler->update_storage();

		$this->assertFalse( $this->stored() );
	}
}
