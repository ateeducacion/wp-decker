<?php
/**
 * Tests for the WP-CLI commands, run against a stand-in for WP-CLI.
 *
 * The commands file only declares its class when WP_CLI is defined. Defining it
 * here is safe: only decker.php reads it, when the plugin loads. These tests can't
 * run in a separate process: wp-env defines DISABLE_WP_CRON twice and the child
 * process fails on that warning. phpunit.xml.dist runs this file in its own suite,
 * before the rest, so no other test has loaded Decker_Demo_Data yet.
 *
 * @package Decker
 */

class DeckerWpcliTest extends Decker_Test_Base {

	/**
	 * Captured WP-CLI output.
	 *
	 * @var WP_CLI\Loggers\Execution
	 */
	private $logger;

	/**
	 * Loads the commands file with a recording stand-in for WP-CLI.
	 */
	public function set_up(): void {
		parent::set_up();
		do_action( 'init' );

		if ( ! defined( 'WP_CLI' ) ) {
			define( 'WP_CLI', true );
		}
		// The WP-CLI classes come from vendor/; load the helpers its runner needs
		// and capture its output with the logger WP-CLI uses in its own tests.
		if ( ! defined( 'WP_CLI_ROOT' ) ) {
			define( 'WP_CLI_ROOT', dirname( __DIR__, 3 ) . '/vendor/wp-cli/wp-cli' );
		}
		require_once WP_CLI_ROOT . '/php/utils.php';
		// Its debug() reads the runner's config, which only `wp` itself sets up.
		$this->logger = new class() extends WP_CLI\Loggers\Execution {
			public function debug( $message, $group = false ) {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		};
		WP_CLI::set_logger( $this->logger );

		require_once plugin_dir_path( DECKER_PLUGIN_FILE ) . 'includes/class-decker-wpcli.php';
	}

	/**
	 * The file registers the decker command.
	 */
	public function test_registers_the_command() {
		$this->assertArrayHasKey( 'decker', WP_CLI::get_root_command()->get_subcommands() );
	}

	/**
	 * create_sample_data loads the generator itself and creates the boards.
	 */
	public function test_create_sample_data_loads_the_generator() {
		$this->assertFalse( class_exists( 'Decker_Demo_Data', false ), 'Another test loaded the generator first.' );

		( new Decker_WPCLI() )->create_sample_data();

		$this->assertTrue( class_exists( 'Decker_Demo_Data', false ) );
		$this->assertNotEmpty( get_terms( array( 'taxonomy' => 'decker_board', 'hide_empty' => false ) ) );
		$this->assertStringContainsString( 'Sample data created successfully!', $this->logger->stdout );
	}
}
