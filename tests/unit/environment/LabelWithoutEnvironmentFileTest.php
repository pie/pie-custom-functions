<?php
/**
 * Unit A: pie/environment-label.php costs only the label when pie/environment.php didn't load.
 *
 * Expected from .claude/handoff/BUILD-LOG.md (Ada, 2026-11-30, on fix round 1, KG-5) and
 * BRIEF.md, Amendments (the MU file does not depend on environment.php at load; S100, fragile
 * areas 1 and 4): if environment.php alone is missing or unreadable, environment-label.php
 * registers no hooks, or its callbacks return early, so a missing environment.php costs only the
 * label. It must never fatal on every request that shows the admin bar, all of wp-admin
 * included.
 *
 * The unit bootstrap loads pie/environment.php in this process, and a function can't be
 * undefined, so each test starts a second PHP process
 * (tests/unit/environment/fixtures/load-label-file.php) that loads only the label file, runs
 * the callbacks it registered for the admin bar node and the stylesheet, and reads what it
 * printed.
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use PHPUnit\Framework\TestCase;

/**
 * Tests for loading the label file with no environment.php functions.
 */
final class LabelWithoutEnvironmentFileTest extends TestCase {

	public function test_the_label_file_loads_without_environment_php(): void {
		$result = $this->load_label_file();

		$this->assertFalse( $result['environment_defined'], 'Precondition: Pie\Environment\get_environment() is not defined.' );
		$this->assertTrue( $result['loaded'], 'The label file includes without a fatal when environment.php did not load.' );
		$this->assertSame( array(), $this->errors_matching( $result, 'include:' ), 'Including the label file raises no error.' );
	}

	public function test_no_label_callback_fatals_without_environment_php(): void {
		$result = $this->load_label_file();

		$this->assertSame(
			array(),
			$result['errors'],
			'Running the admin bar and stylesheet callbacks must raise nothing (no call to an undefined Pie\Environment function).'
		);
	}

	public function test_no_label_is_added_without_environment_php(): void {
		$result = $this->load_label_file();

		$this->assertSame(
			0,
			$result['admin_bar_nodes_added'],
			'With no environment, the site is not known to be non-production: the admin bar gets no label node.'
		);
	}

	/**
	 * Errors recorded by the child process whose text starts with a prefix.
	 *
	 * @param array<string, mixed> $result The decoded child output.
	 * @param string               $prefix What the error starts with.
	 * @return array<int, string>
	 */
	private function errors_matching( array $result, string $prefix ): array {
		return array_values(
			array_filter(
				$result['errors'],
				static fn( string $error ): bool => 0 === strpos( $error, $prefix )
			)
		);
	}

	/**
	 * Runs the child process and decodes what it printed.
	 *
	 * @return array<string, mixed>
	 */
	private function load_label_file(): array {
		$command = sprintf(
			'%s %s %s %s 2>&1',
			escapeshellarg( PHP_BINARY ),
			escapeshellarg( __DIR__ . '/fixtures/load-label-file.php' ),
			escapeshellarg( dirname( __DIR__, 3 ) . '/tools/vendor/autoload.php' ),
			escapeshellarg( TESTS_CODE_DIR . '/pie/environment-label.php' )
		);

		$output = (string) shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec

		$this->assertSame( 1, preg_match( '/^RESULT:(.*)$/m', $output, $matches ), 'The child process printed a result. It printed: ' . $output );

		return json_decode( $matches[1], true );
	}
}
