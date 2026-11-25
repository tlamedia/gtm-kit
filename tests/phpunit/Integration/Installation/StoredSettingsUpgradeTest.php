<?php
/**
 * Integration tests for the upgrade that normalises stored settings.
 *
 * Target: {@see \TLA_Media\GTM_Kit\Installation\Upgrade}.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Integration\Installation;

use TLA_Media\GTM_Kit\Installation\Upgrade;
use TLA_Media\GTM_Kit\Options\Options;
use TLA_Media\GTM_Kit\Options\OptionsFactory;
use WP_UnitTestCase;

/**
 * Stored settings of the wrong type are repaired once on upgrade, without a save.
 */
final class StoredSettingsUpgradeTest extends WP_UnitTestCase {

	/**
	 * How many times the stored settings were written.
	 *
	 * @var int
	 */
	private int $writes = 0;

	/**
	 * Count writes of the stored settings.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->writes = 0;
		add_action( 'update_option_' . Options::OPTION_NAME, [ $this, 'count_write' ] );
	}

	/**
	 * Stop counting and drop the options instance built from this test's settings.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_action( 'update_option_' . Options::OPTION_NAME, [ $this, 'count_write' ] );
		OptionsFactory::reset();

		parent::tear_down();
	}

	/**
	 * Count one write.
	 *
	 * @return void
	 */
	public function count_write(): void {
		++$this->writes;
	}

	/**
	 * Store the settings and run the upgrade from a given installed version.
	 *
	 * @param array<string, mixed> $stored The stored settings.
	 * @param string               $version The installed version.
	 *
	 * @return void
	 */
	private function upgrade_from( array $stored, string $version ): void {
		delete_option( Options::OPTION_NAME );
		add_option( Options::OPTION_NAME, $stored );
		update_option( 'gtmkit_version', $version, false );
		OptionsFactory::reset();
		$this->writes = 0;

		new Upgrade( OptionsFactory::get_instance() );
	}

	/**
	 * Readable booleans become real booleans and unreadable values take their
	 * default, even though another stored value fails a rule a save would apply,
	 * and settings with no schema entry are left alone.
	 *
	 * @return void
	 */
	public function test_stored_settings_are_repaired_without_a_save(): void {
		$this->upgrade_from(
			[
				'general' => [
					'gtm_id'              => 'GTM-ABC1234',
					'datalayer_name'      => 'data layer',
					'datalayer_page_type' => 'on',
					'container_active'    => 'yes',
					'console_log'         => 'off',
					'debug_log'           => [ 'x' ],
					'gcm_wait_for_update' => 'soon',
					'not_in_the_schema'   => 'on',
				],
				'premium' => [
					'addon_installed'      => 'on',
					'something_of_its_own' => 'on',
				],
			],
			'2.24.0'
		);

		$stored = get_option( Options::OPTION_NAME );

		$this->assertTrue( $stored['general']['datalayer_page_type'] );
		$this->assertTrue( $stored['general']['container_active'] );
		$this->assertFalse( $stored['general']['console_log'] );
		$this->assertFalse( $stored['general']['debug_log'] );
		$this->assertSame( 500, $stored['general']['gcm_wait_for_update'] );
		$this->assertSame( 'GTM-ABC1234', $stored['general']['gtm_id'] );
		$this->assertSame( 'data layer', $stored['general']['datalayer_name'], 'A value with no declared type is left alone.' );
		$this->assertSame( 'on', $stored['general']['not_in_the_schema'] );
		$this->assertTrue( $stored['premium']['addon_installed'] );
		$this->assertSame( 'on', $stored['premium']['something_of_its_own'] );
		$this->assertSame( 1, $this->writes );

		$this->assertTrue( OptionsFactory::get_instance()->get_all_raw()['general']['datalayer_page_type'], 'The options in memory read the repaired value.' );
	}

	/**
	 * Clean stored settings are not written.
	 *
	 * @return void
	 */
	public function test_clean_settings_are_not_written(): void {
		$clean = [
			'general' => [
				'gtm_id'              => 'GTM-ABC1234',
				'datalayer_page_type' => true,
				'console_log'         => false,
				'gcm_wait_for_update' => 500,
				'not_in_the_schema'   => 'on',
			],
		];

		$this->upgrade_from( $clean, '2.24.0' );

		$this->assertSame( 0, $this->writes );
		$this->assertSame( $clean, get_option( Options::OPTION_NAME ) );
	}

	/**
	 * Sites already on the release with the routine do not run it again.
	 *
	 * @return void
	 */
	public function test_the_routine_does_not_run_from_the_current_release(): void {
		$this->upgrade_from( [ 'general' => [ 'datalayer_page_type' => 'on' ] ], '2.24.1' );

		$this->assertSame( 'on', get_option( Options::OPTION_NAME )['general']['datalayer_page_type'] );
	}
}
