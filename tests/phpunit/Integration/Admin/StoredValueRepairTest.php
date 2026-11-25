<?php
/**
 * Integration tests for a save that carries stored values of the wrong type.
 *
 * The settings app sends every stored value of a group back with each save,
 * so a value stored in a shape validation refuses would block every save,
 * although the user never touched it and a toggle cannot send it back in any
 * other shape. A save repairs such a value instead, and still refuses an
 * invalid value the user did change.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Options\Options::set()} through the
 * `set-options` route, and {@see \TLA_Media\GTM_Kit\Options\SettingsWriter::preview()}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Admin;

use TLA_Media\GTM_Kit\Options\Options;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use TLA_Media\GTM_Kit\Options\OptionValidator;
use TLA_Media\GTM_Kit\Options\SettingsWriter;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Covers the repair of untouched stored values on save and in a preview.
 */
final class StoredValueRepairTest extends WP_UnitTestCase {

	/**
	 * The general settings as stored before each test.
	 *
	 * @var array<string, mixed>
	 */
	private const STORED = [
		'gtm_id'              => 'GTM-OLD1234',
		'datalayer_name'      => 'dataLayer',
		'datalayer_page_type' => 'on',
		'container_active'    => 'on',
		'console_log'         => [ 'enabled' ],
		'debug_log'           => 'maybe',
		'gcm_wait_for_update' => [ 'x' ],
	];

	/**
	 * Seed the stored settings, sign in an administrator, and start a fresh REST server.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( Options::OPTION_NAME, [ 'general' => self::STORED ] );
		OptionsFactory::reset();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting WordPress's own REST server global so routes register afresh for this test.
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	/**
	 * Drop the options instance built from this test's settings.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		OptionsFactory::reset();

		parent::tear_down();
	}

	/**
	 * Save the general group the way the settings app does: every stored value, with the changes laid over it.
	 *
	 * @param array<string, mixed> $changes The general settings the user changed.
	 *
	 * @return WP_REST_Response
	 */
	private function save( array $changes ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/gtmkit/v1/set-options' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( [ 'general' => array_merge( self::STORED, $changes ) ] ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Every readable form of a boolean passes validation, so it never blocks a save.
	 *
	 * @return void
	 */
	public function test_the_validator_accepts_every_readable_boolean(): void {
		$validator = new OptionValidator();

		foreach ( [ 'on', 'off', 'yes', 'no', ' TRUE ', 'False', '', null ] as $value ) {
			$this->assertTrue(
				$validator->validate( 'general', 'console_log', $value )->is_valid(),
				sprintf( '%s is a readable boolean.', wp_json_encode( $value ) )
			);
		}

		$this->assertFalse( $validator->validate( 'general', 'console_log', 'maybe' )->is_valid() );
		$this->assertFalse( $validator->validate( 'general', 'console_log', [ 'on' ] )->is_valid() );
	}

	/**
	 * Untouched stored values are repaired, and the change the user made is saved.
	 *
	 * Readable booleans keep their meaning. A boolean with no readable meaning,
	 * and an integer of the wrong type, fall back to the setting's default.
	 *
	 * @return void
	 */
	public function test_a_save_repairs_untouched_stored_values(): void {
		$response = $this->save( [ 'gtm_id' => 'GTM-NEW1234' ] );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		$stored = get_option( Options::OPTION_NAME )['general'];
		$this->assertSame( 'GTM-NEW1234', $stored['gtm_id'] );
		$this->assertTrue( $stored['datalayer_page_type'] );
		$this->assertTrue( $stored['container_active'] );
		$this->assertFalse( $stored['console_log'], 'An unreadable boolean takes its default.' );
		$this->assertFalse( $stored['debug_log'], 'An unknown word takes its default.' );
		$this->assertSame( 500, $stored['gcm_wait_for_update'], 'An integer of the wrong type takes its default.' );
	}

	/**
	 * A value of the wrong type that the user changed is refused, and nothing is written.
	 *
	 * @return void
	 */
	public function test_a_changed_value_of_the_wrong_type_is_still_refused(): void {
		$response = $this->save( [ 'console_log' => [ 'something else' ] ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( [ 'general.console_log' ], array_keys( $response->as_error()->get_error_data()['params'] ) );
		$this->assertSame( self::STORED, get_option( Options::OPTION_NAME )['general'] );
	}

	/**
	 * A changed data layer name the rules refuse is still refused, and nothing is written.
	 *
	 * @return void
	 */
	public function test_a_changed_invalid_data_layer_name_is_still_refused(): void {
		$response = $this->save( [ 'datalayer_name' => 'data layer' ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( [ 'general.datalayer_name' ], array_keys( $response->as_error()->get_error_data()['params'] ) );
		$this->assertSame( self::STORED, get_option( Options::OPTION_NAME )['general'] );
	}

	/**
	 * A preview does not report an untouched, repairable setting as invalid.
	 *
	 * @return void
	 */
	public function test_a_preview_does_not_list_untouched_repairable_settings(): void {
		$preview = ( new SettingsWriter( OptionsFactory::get_instance() ) )->preview( [ 'general' => [ 'gtm_id' => 'GTM-NEW1234' ] ] );

		$this->assertSame( [], $preview['invalid'] );
		$this->assertSame( 'GTM-NEW1234', $preview['settings']['general.gtm_id']['proposed'] );
	}

	/**
	 * A preview still reports a changed value of the wrong type.
	 *
	 * @return void
	 */
	public function test_a_preview_still_lists_a_changed_invalid_value(): void {
		$preview = ( new SettingsWriter( OptionsFactory::get_instance() ) )->preview( [ 'general' => [ 'console_log' => [ 'something else' ] ] ] );

		$this->assertSame( [ 'general.console_log' ], array_keys( $preview['invalid'] ) );
	}
}
