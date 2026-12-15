<?php
/**
 * Unit tests for the setup wizard redirect after a first activation.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use RuntimeException;
use TLA_Media\GTM_Kit\Admin\SetupWizard;
use TLA_Media\GTM_Kit\Common\RestAPIServer;
use TLA_Media\GTM_Kit\Common\Util;
use TLA_Media\GTM_Kit\Options\Options;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * The redirect serves a browser and never ends a WP-CLI command.
 */
final class SetupWizardRedirectTest extends TestCase {

	/**
	 * Build the wizard on a site where GTM Kit was activated a moment ago.
	 *
	 * @return SetupWizard
	 */
	private function wizard_after_first_activation(): SetupWizard {
		if ( ! defined( 'GTMKIT_VERSION' ) ) {
			define( 'GTMKIT_VERSION', '1.0.0' );
		}
		if ( ! defined( 'GTMKIT_PATH' ) ) {
			define( 'GTMKIT_PATH', '/fake/plugin/path/' );
		}
		if ( ! defined( 'GTMKIT_URL' ) ) {
			define( 'GTMKIT_URL', 'https://example.test/wp-content/plugins/gtm-kit/' );
		}

		Functions\stubs(
			[
				'wp_doing_ajax'    => false,
				'wp_doing_cron'    => false,
				'is_network_admin' => false,
				'get_transient'    => true,
				'delete_transient' => true,
				'update_option'    => true,
				'admin_url'        => 'https://example.test/wp-admin/admin.php',
				'add_query_arg'    => 'https://example.test/wp-admin/admin.php?page=gtmkit_setup_wizard',
			]
		);
		Functions\when( 'get_option' )->alias(
			static fn( $name, $default_value = false ) => ( $name === 'gtmkit_initial_version' ) ? GTMKIT_VERSION : $default_value
		);

		$options = new Options();

		return new SetupWizard( $options, new Util( $options, new RestAPIServer() ) );
	}

	/**
	 * A browser request is sent to the wizard.
	 *
	 * @return void
	 */
	public function test_browser_request_is_redirected(): void {
		$wizard = $this->wizard_after_first_activation();

		// Throwing stands in for the exit that follows the redirect.
		Functions\expect( 'wp_safe_redirect' )
			->once()
			->with( 'https://example.test/wp-admin/admin.php?page=gtmkit_setup_wizard' )
			->andThrow( new RuntimeException( 'redirected' ) );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'redirected' );

		$wizard->maybe_redirect_after_activation();
	}

	/**
	 * A WP-CLI command runs on, and the redirect stays pending for a browser.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_wp_cli_command_is_not_redirected(): void {
		define( 'WP_CLI', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP-CLI's own constant.

		$wizard = $this->wizard_after_first_activation();

		Functions\expect( 'wp_safe_redirect' )->never();
		Functions\expect( 'delete_transient' )->never();

		$wizard->maybe_redirect_after_activation();
	}
}
