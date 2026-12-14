<?php
/**
 * Unit A: the MU loader and its lock functions don't need pie/environment.php at load.
 *
 * Expected from .claude/handoff/BRIEF.md, Amendments (2026-11-30): get_duplicate_site_lock_key()
 * keeps its own `_[pcf_site_url]_` literal and "the MU file does not depend on environment.php at
 * load". Reason: set_duplicate_site_url_lock() runs on every request, so a missing or quarantined
 * pie/environment.php must cost the label, not the site (S100, fragile areas 1 and 4).
 *
 * The unit bootstrap loads pie/environment.php, which defines Pie\Environment\LIVE_URL_MARKER, in
 * this process, and a constant can't be undefined. So each test starts a second PHP process
 * (tests/unit/environment/fixtures/load-mu-file.php) that loads the real MU file with the
 * constant not defined, and reads what it printed.
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for loading the MU file with no environment.php constants.
 */
final class LockWithoutEnvironmentFileTest extends TestCase {

	private const MARKER = '_[pcf_site_url]_';

	/**
	 * How the two pie/environment*.php files are missing.
	 *
	 * @return array<string, array{string}>
	 */
	public static function missing_modes(): array {
		return array(
			'the files exist but define nothing' => array( 'stub' ),
			'the files do not exist'             => array( 'absent' ),
		);
	}

	#[DataProvider( 'missing_modes' )]
	public function test_the_mu_file_loads_and_the_lock_functions_work_without_environment_php( string $mode ): void {
		$result = $this->load_mu_file( $mode );

		$this->assertArrayNotHasKey( 'error', $result, 'The MU file must not throw when environment.php is missing.' );
		$this->assertTrue( $result['loaded'], 'The MU file loads.' );
		$this->assertFalse( $result['marker_const'], 'Precondition: Pie\Environment\LIVE_URL_MARKER is not defined.' );

		$key = 'http://ex' . self::MARKER . 'ample.com';

		$this->assertSame( $key, $result['saved_at_load'], 'Load adds pcf_siteurl: the URL with the marker at its midpoint.' );
		$this->assertSame( $key, $result['saved_by_set'], 'set_duplicate_site_url_lock() adds pcf_siteurl when it is missing.' );
		$this->assertSame( $key, $result['key_default'], 'get_duplicate_site_lock_key() with no URL uses get_site_url().' );
		// 19 characters: the marker goes in after the ninth.
		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $result['key_url'], 'get_duplicate_site_lock_key( $url ) marks the URL passed in.' );
	}

	#[DataProvider( 'missing_modes' )]
	public function test_staging_detection_and_the_reset_work_without_environment_php( string $mode ): void {
		$result = $this->load_mu_file( $mode );

		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertFalse( $result['staging_same'], 'A matching pcf_siteurl is not a clone.' );
		$this->assertTrue( $result['staging_clone'], 'A moved pcf_siteurl is a clone.' );
		$this->assertSame(
			'http://ex' . self::MARKER . 'ample.com',
			$result['saved_by_reset'],
			'reset_duplicate_site_url_lock() saves the siteurl option\'s URL with the marker.'
		);
		$this->assertFalse( $result['staging_after'], 'After the reset the site is no longer a clone.' );
	}

	/**
	 * Runs the child process and decodes what it printed.
	 *
	 * @param string $mode 'stub' or 'absent'.
	 * @return array<string, mixed>
	 */
	private function load_mu_file( string $mode ): array {
		$command = sprintf(
			'%s %s %s %s %s 2>&1',
			escapeshellarg( PHP_BINARY ),
			escapeshellarg( __DIR__ . '/fixtures/load-mu-file.php' ),
			escapeshellarg( dirname( __DIR__, 3 ) . '/tools/vendor/autoload.php' ),
			escapeshellarg( TESTS_CODE_DIR . '/pie-custom-functions-mu.php' ),
			escapeshellarg( $mode )
		);

		$output = (string) shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec

		$this->assertSame( 1, preg_match( '/^RESULT:(.*)$/m', $output, $matches ), 'The child process printed a result. It printed: ' . $output );

		return json_decode( $matches[1], true );
	}
}
