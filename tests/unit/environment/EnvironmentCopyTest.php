<?php
/**
 * Unit A: the text the label shows for each environment and reason, and that a value the label
 * doesn't expect gets a fallback rather than an UnhandledMatchError from mu-plugins.
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\Environment\get_environment_copy;
use function Pie\Environment\get_environment_reason_text;

/**
 * Tests for get_environment_copy() and get_environment_reason_text().
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class EnvironmentCopyTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once TESTS_CODE_DIR . '/pie/environment-label.php';
	}

	/**
	 * Environments and the pill text and name each gets.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function copy_cases(): array {
		return array(
			'staging'                          => array( 'staging', 'Staging', 'staging' ),
			'development'                      => array( 'development', 'Development', 'development' ),
			'local'                            => array( 'local', 'Local', 'local' ),
			'An unexpected value: staging'     => array( 'qa', 'Staging', 'staging' ),
			'production, never shown: staging' => array( 'production', 'Staging', 'staging' ),
		);
	}

	#[DataProvider( 'copy_cases' )]
	public function test_each_environment_has_its_own_text_and_anything_else_gets_the_staging_text(
		string $environment,
		string $pill,
		string $name
	): void {
		$copy = get_environment_copy( $environment );

		$this->assertSame( $pill, $copy['pill'] );
		$this->assertSame( $name, $copy['name'] );
		$this->assertSame( $pill . ' site: safe mode is on', $copy['heading'] );
	}

	public function test_an_unexpected_reason_gives_no_reason_text(): void {
		$this->assertSame(
			'',
			get_environment_reason_text(
				array(
					'reason' => 'something-else',
					'detail' => 'x',
				)
			)
		);
		$this->assertSame(
			'',
			get_environment_reason_text(
				array(
					'reason' => '',
					'detail' => '',
				)
			)
		);
	}

	public function test_a_development_env_type_is_named_in_the_reason(): void {
		$this->assertSame(
			'WP_ENVIRONMENT_TYPE is set to development',
			get_environment_reason_text(
				array(
					'reason' => 'env_type',
					'detail' => 'development',
				)
			)
		);
	}
}
