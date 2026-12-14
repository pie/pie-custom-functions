<?php
/**
 * Unit A: get_environment(), get_environment_reason() and is_non_production() read the site's
 * inputs, resolve them once per request and let the pie_hosting_companion_environment filter
 * have the last word on the environment.
 *
 * Expected values from .claude/handoff/BRIEF.md (Decisions: the functions, "Inputs", "Detection
 * order") and SYSTEM.md (the options table: pcf_siteurl holds the live URL with
 * _[pcf_site_url]_ inserted). Amendment 2026-12-11: get_environment() reads whether the live URL
 * was confirmed through the MU file's is_live_url_confirmed(); the tests written before it describe
 * a confirmed lock. Each test runs in its own process: the result is cached for the
 * request, and WP_ENVIRONMENT_TYPE can't be undefined once defined.
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\Environment\get_environment;
use function Pie\Environment\get_environment_once_live;
use function Pie\Environment\get_environment_reason;
use function Pie\Environment\is_non_production;

/**
 * Tests for the environment functions that read WordPress.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class GetEnvironmentTest extends TestCase {

	/**
	 * The marker set_duplicate_site_url_lock() inserts into pcf_siteurl (SYSTEM.md, options).
	 */
	private const MARKER = '_[pcf_site_url]_';

	/**
	 * How many times the code read the siteurl option.
	 *
	 * @var int
	 */
	private int $siteurl_reads = 0;

	/**
	 * No WP_ENVIRONMENT_TYPE unless a test sets one; wp_get_environment_type() as core's, in case
	 * the code asks core for an explicitly set value.
	 */
	protected function setUp(): void {
		parent::setUp();
		putenv( 'WP_ENVIRONMENT_TYPE' );

		Functions\when( 'wp_get_environment_type' )->alias(
			static function () {
				$type = getenv( 'WP_ENVIRONMENT_TYPE' );
				if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE ) {
					$type = WP_ENVIRONMENT_TYPE;
				}
				return in_array( $type, array( 'local', 'development', 'staging', 'production' ), true ) ? $type : 'production';
			}
		);
	}

	/**
	 * Clears the environment variable a test may have set.
	 */
	protected function tearDown(): void {
		putenv( 'WP_ENVIRONMENT_TYPE' );
		parent::tearDown();
	}

	public function test_a_clone_is_staging_and_the_marker_is_stripped_from_the_live_url(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );

		$this->assertSame( 'staging', get_environment() );
		$this->assertTrue( is_non_production() );
		$reason = get_environment_reason();
		$this->assertSame( 'url', $reason['reason'] );
		$this->assertSame( 'https://example.com', $reason['detail'] );
	}

	public function test_the_site_it_was_first_loaded_on_is_production(): void {
		$this->given_options( 'https://example.com', 'https://exam' . self::MARKER . 'ple.com' );

		$this->assertSame( 'production', get_environment() );
		$this->assertFalse( is_non_production() );
		$this->assertSame( '', get_environment_reason()['reason'] );
	}

	public function test_a_missing_pcf_siteurl_is_not_a_url_change(): void {
		$this->given_options( 'https://example.com', false );

		$this->assertSame( 'production', get_environment() );
		$this->assertFalse( is_non_production() );
	}

	public function test_a_missing_pcf_siteurl_on_a_local_host_falls_through_to_the_host_check(): void {
		$this->given_options( 'http://example.local', false );

		$this->assertSame( 'local', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'host', $reason['reason'] );
		$this->assertSame( '.local', $reason['detail'] );
	}

	public function test_a_wp_environment_type_constant_decides_when_the_url_matches(): void {
		define( 'WP_ENVIRONMENT_TYPE', 'staging' );
		$this->given_options( 'https://example.com', 'https://exam' . self::MARKER . 'ple.com' );

		$this->assertSame( 'staging', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'env_type', $reason['reason'] );
		$this->assertSame( 'staging', $reason['detail'] );
	}

	public function test_a_wp_environment_type_environment_variable_decides_when_the_url_matches(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=development' );
		$this->given_options( 'https://example.com', 'https://exam' . self::MARKER . 'ple.com' );

		$this->assertSame( 'development', get_environment() );
		$this->assertTrue( is_non_production() );
		$reason = get_environment_reason();
		$this->assertSame( 'env_type', $reason['reason'] );
		$this->assertSame( 'development', $reason['detail'] );
	}

	public function test_the_filter_has_the_last_word_on_the_environment(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$filtered = array();
		Filters\expectApplied( 'pie_hosting_companion_environment' )
			->atLeast()->once()
			->andReturnUsing(
				static function ( $environment ) use ( &$filtered ) {
					$filtered[] = $environment;
					return 'production';
				}
			);

		$this->assertSame( 'production', get_environment() );
		$this->assertFalse( is_non_production() );
		$this->assertSame( 'staging', $filtered[0], 'The filter is given the detected environment.' );
	}

	/**
	 * When the filter changes the environment, the detected reason no longer explains it, so the
	 * reason and detail are empty (BRIEF.md, BQ3 e; Ada's decision on fix round 3). When the
	 * filter returns the detected environment, the detected reason stays (the tests below).
	 */
	public function test_a_filter_that_changes_the_environment_empties_the_reason_and_detail(): void {
		// Detected: staging, because the URL changed. The filter says production.
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'production' );

		$this->assertSame( 'production', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( '', $reason['reason'] );
		$this->assertSame( '', $reason['detail'] );
	}

	public function test_the_emptied_reason_does_not_depend_on_get_environment_being_called_first(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'production' );

		$reason = get_environment_reason();
		$this->assertSame( '', $reason['reason'] );
		$this->assertSame( '', $reason['detail'] );
	}

	public function test_a_filter_that_makes_a_production_site_staging_leaves_no_reason(): void {
		// Detected: production, with an empty reason. The filter says staging.
		$this->given_options( 'https://example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'staging' );

		$this->assertSame( 'staging', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( '', $reason['reason'] );
		$this->assertSame( '', $reason['detail'] );
	}

	public function test_a_filter_that_changes_a_local_site_to_staging_drops_the_host_reason(): void {
		// Detected: local, because the host ends in .local. The filter says staging.
		$this->given_options( 'http://example.local', false );
		$this->given_the_filter_returns( 'staging' );

		$this->assertSame( 'staging', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( '', $reason['reason'] );
		$this->assertSame( '', $reason['detail'] );
	}

	public function test_a_filter_that_returns_the_detected_environment_keeps_the_detected_reason(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'staging' );

		$this->assertSame( 'staging', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'url', $reason['reason'] );
		$this->assertSame( 'https://example.com', $reason['detail'] );
	}

	public function test_a_filter_that_returns_the_detected_local_environment_keeps_the_host_reason(): void {
		$this->given_options( 'http://example.local', false );
		$this->given_the_filter_returns( 'local' );

		$this->assertSame( 'local', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'host', $reason['reason'] );
		$this->assertSame( '.local', $reason['detail'] );
	}

	public function test_once_live_a_filter_that_changes_the_environment_empties_the_reason_and_detail(): void {
		// Once live, detected: staging by WP_ENVIRONMENT_TYPE. The filter says production.
		define( 'WP_ENVIRONMENT_TYPE', 'staging' );
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'production' );

		$once_live = get_environment_once_live();
		$this->assertSame( 'production', $once_live['environment'] );
		$this->assertSame( '', $once_live['reason'] );
		$this->assertSame( '', $once_live['detail'] );
	}

	public function test_once_live_a_filter_that_changes_a_local_site_to_staging_drops_the_reason(): void {
		// The case the url-only harness makes: detected local by host once live, the filter says
		// staging, so no "because the site address ends in .local" next to "staging".
		$this->given_options( 'http://example.local', 'http://exam' . self::MARKER . 'ple.local' );
		$this->given_the_filter_returns( 'staging' );

		$once_live = get_environment_once_live();
		$this->assertSame( 'staging', $once_live['environment'] );
		$this->assertSame( '', $once_live['reason'] );
		$this->assertSame( '', $once_live['detail'] );
	}

	public function test_once_live_a_filter_that_returns_the_detected_environment_keeps_the_detected_reason(): void {
		define( 'WP_ENVIRONMENT_TYPE', 'staging' );
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );
		$this->given_the_filter_returns( 'staging' );

		$once_live = get_environment_once_live();
		$this->assertSame( 'staging', $once_live['environment'] );
		$this->assertSame( 'env_type', $once_live['reason'] );
		$this->assertSame( 'staging', $once_live['detail'] );
	}

	public function test_once_live_a_filter_that_returns_the_detected_local_environment_keeps_the_host_reason(): void {
		$this->given_options( 'http://example.local', 'http://exam' . self::MARKER . 'ple.local' );
		$this->given_the_filter_returns( 'local' );

		$once_live = get_environment_once_live();
		$this->assertSame( 'local', $once_live['environment'] );
		$this->assertSame( 'host', $once_live['reason'] );
		$this->assertSame( '.local', $once_live['detail'] );
	}

	public function test_an_unconfirmed_lock_does_not_make_a_clone_staging(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com', false );

		$this->assertSame( 'production', get_environment() );
		$this->assertFalse( is_non_production() );
		$reason = get_environment_reason();
		$this->assertSame( '', $reason['reason'] );
		$this->assertSame( '', $reason['detail'] );
	}

	public function test_an_unconfirmed_lock_on_a_local_host_is_local_by_host(): void {
		$this->given_options( 'http://example.local', 'https://exam' . self::MARKER . 'ple.com', false );

		$this->assertSame( 'local', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'host', $reason['reason'] );
		$this->assertSame( '.local', $reason['detail'] );
	}

	public function test_an_unconfirmed_lock_with_wp_environment_type_staging_is_staging_by_env_type(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=staging' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- the env var core reads.
		$this->given_options( 'https://www.example.com', 'https://example.te' . self::MARKER . 'mpurl.host', false );

		$this->assertSame( 'staging', get_environment() );
		$reason = get_environment_reason();
		$this->assertSame( 'env_type', $reason['reason'] );
		$this->assertSame( 'staging', $reason['detail'] );
	}

	public function test_the_inputs_are_read_and_resolved_once_per_request(): void {
		$this->given_options( 'https://staging.example.com', 'https://exam' . self::MARKER . 'ple.com' );

		get_environment();
		get_environment();
		get_environment_reason();
		is_non_production();

		$this->assertSame( 1, $this->siteurl_reads );
	}

	/**
	 * Makes the pie_hosting_companion_environment filter return a fixed environment.
	 *
	 * @param string $environment What the filter returns.
	 */
	private function given_the_filter_returns( string $environment ): void {
		Filters\expectApplied( 'pie_hosting_companion_environment' )
			->atLeast()->once()
			->andReturn( $environment );
	}

	/**
	 * Stubs get_option() with the site's siteurl, pcf_siteurl and pcf_siteurl_confirmed, and the
	 * MU file's is_live_url_confirmed() to match (Amendment 2026-12-11).
	 *
	 * @param string       $siteurl     The siteurl option.
	 * @param string|false $pcf_siteurl The pcf_siteurl option, or false when it isn't set.
	 * @param bool         $confirmed   Whether the lock is confirmed (pcf_siteurl_confirmed is '1').
	 */
	private function given_options( string $siteurl, $pcf_siteurl, bool $confirmed = true ): void {
		Functions\when( 'get_option' )->alias(
			function ( $name, $default_value = false ) use ( $siteurl, $pcf_siteurl, $confirmed ) {
				if ( 'siteurl' === $name ) {
					++$this->siteurl_reads;
					return $siteurl;
				}
				if ( 'pcf_siteurl' === $name ) {
					return false === $pcf_siteurl ? $default_value : $pcf_siteurl;
				}
				if ( 'pcf_siteurl_confirmed' === $name && $confirmed ) {
					return '1';
				}
				return $default_value;
			}
		);
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( $confirmed );
	}
}
