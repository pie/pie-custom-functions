<?php
/**
 * Unit A: get_duplicate_site_lock_key( string $url = '' ) and reset_duplicate_site_url_lock().
 *
 * Expected from .claude/handoff/BRIEF.md, Amendments (2026-11-30): the lock key is built from the
 * URL passed in, and from get_site_url() when none is passed (existing callers unchanged); the
 * reset passes get_option( 'siteurl' ), because get_site_url() takes the request's scheme and
 * confirming over https on an http siteurl would otherwise leave the site detected as staging
 * (Definition of done: the pill is gone after confirming). The marker, _[pcf_site_url]_, sits at
 * the URL's midpoint (SYSTEM.md, options table).
 *
 * The functions live in the MU loader, which calls WordPress as it loads. So each test stubs what
 * the loader calls, points plugin_dir_path() at a folder of copies holding only an opening tag of the pie/ files, and
 * loads the real MU file. Each test runs in its own process: the file can be loaded once.
 *
 * The unit bootstrap has already loaded the real pie/environment.php here, so its constants exist
 * in these tests whatever the empty stub says. Nothing in this file relies on them (the marker is
 * written out as MARKER). That the MU file works with the constant NOT defined is covered by
 * LockWithoutEnvironmentFileTest.
 *
 * @package pie-custom-functions
 */

// A test makes a throwaway folder of stub files in the system temp directory and clears an environment variable.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key;
use function Pie\CustomFunctionsMUPlugin\is_staging_site;
use function Pie\CustomFunctionsMUPlugin\reset_duplicate_site_url_lock;
use function Pie\CustomFunctionsMUPlugin\set_duplicate_site_url_lock;
use function Pie\Environment\get_environment;
use function Pie\Environment\is_non_production;

/**
 * Tests for the lock key and the re-baseline.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class DuplicateSiteLockTest extends TestCase {

	private const MARKER = '_[pcf_site_url]_';

	/**
	 * The options the stubbed WordPress holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = array();

	/**
	 * What get_site_url() returns: the URL of the request, with the request's scheme.
	 *
	 * @var string
	 */
	private string $request_url = '';

	/**
	 * How many times the code called get_site_url() after the MU file loaded.
	 *
	 * @var int
	 */
	private int $get_site_url_calls = 0;

	/**
	 * Every update_option() call after the MU file loaded: [ name, value ].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $updates = array();

	/**
	 * A folder of copies holding only an opening tag of the pie/ files, so the loader's include_once lines load nothing.
	 *
	 * @var string
	 */
	private string $plugin_dir = '';

	/**
	 * Stubs what the MU loader calls as it loads.
	 */
	protected function setUp(): void {
		parent::setUp();
		putenv( 'WP_ENVIRONMENT_TYPE' );

		$this->plugin_dir = sys_get_temp_dir() . '/pie-mu-' . uniqid( '', true ) . '/';
		mkdir( $this->plugin_dir . 'pie', 0777, true );
		foreach ( glob( TESTS_CODE_DIR . '/pie/*.php' ) as $file ) {
			file_put_contents( $this->plugin_dir . 'pie/' . basename( $file ), "<?php\n" );
		}
		foreach ( array( 'environment.php', 'environment-label.php' ) as $name ) {
			file_put_contents( $this->plugin_dir . 'pie/' . $name, "<?php\n" );
		}

		Functions\when( 'plugin_dir_path' )->justReturn( $this->plugin_dir );
		Functions\when( 'Pie\Utilities\pie_hide_plugin' )->justReturn( null );
		Functions\when( 'get_users' )->justReturn( array() );
		Functions\when( 'wp_list_pluck' )->justReturn( array() );
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );

		Functions\when( 'get_option' )->alias(
			fn( $name, $default_value = false ) => array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $default_value
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( ! array_key_exists( $name, $this->options ) ) {
					$this->options[ $name ] = $value;
				}
				return true;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->updates[]        = array( $name, $value );
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'get_site_url' )->alias(
			function () {
				++$this->get_site_url_calls;
				return $this->request_url;
			}
		);
	}

	/**
	 * Removes the folder of empty files.
	 */
	protected function tearDown(): void {
		foreach ( glob( $this->plugin_dir . 'pie/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $this->plugin_dir . 'pie' );
		rmdir( $this->plugin_dir );
		parent::tearDown();
	}

	public function test_the_key_is_built_from_the_url_passed_in(): void {
		$this->given_a_site( 'https://wrong.example', 'https://wrong.example' );

		// 18 characters, so the marker goes in after the ninth: 'http://ex' + marker + 'ample.com'.
		$this->assertSame(
			'http://ex' . self::MARKER . 'ample.com',
			get_duplicate_site_lock_key( 'http://example.com' )
		);
		$this->assertSame( 0, $this->get_site_url_calls, 'A URL was passed, so get_site_url() is not asked.' );
	}

	public function test_the_key_puts_the_marker_in_the_middle_of_an_odd_length_url_and_strips_back_to_the_url(): void {
		$this->given_a_site( 'https://wrong.example', 'https://wrong.example' );

		// 19 characters: the midpoint is intval( 19 / 2 ) = 9.
		$key = get_duplicate_site_lock_key( 'https://example.com' );

		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $key );
		$this->assertSame( 'https://example.com', str_replace( self::MARKER, '', $key ) );
	}

	public function test_with_no_url_the_key_is_built_from_get_site_url(): void {
		$this->given_a_site( 'http://example.com', 'https://example.com' );

		$key = get_duplicate_site_lock_key();

		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $key, 'get_site_url() takes the request scheme.' );
		$this->assertSame( 1, $this->get_site_url_calls );
	}

	public function test_an_empty_url_falls_back_to_get_site_url(): void {
		$this->given_a_site( 'http://example.com', 'http://example.com' );

		$this->assertSame(
			'http://ex' . self::MARKER . 'ample.com',
			get_duplicate_site_lock_key( '' )
		);
		$this->assertSame( 1, $this->get_site_url_calls );
	}

	public function test_set_duplicate_site_url_lock_still_adds_the_key_from_get_site_url_and_never_overwrites(): void {
		$this->given_a_site( 'http://example.com', 'http://example.com' );
		unset( $this->options['pcf_siteurl'] );

		set_duplicate_site_url_lock();

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->options['pcf_siteurl'] );
		$this->assertSame( 1, $this->get_site_url_calls, 'The existing caller still uses get_site_url().' );

		$this->request_url = 'http://other.example';
		set_duplicate_site_url_lock();

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->options['pcf_siteurl'], 'add_option does not overwrite.' );
		$this->assertSame( array(), $this->updates, 'The first writer only ever adds.' );
	}

	public function test_the_reset_saves_the_siteurl_options_url_with_the_marker(): void {
		$this->given_a_site( 'http://example.com', 'http://example.com' );
		$this->options['pcf_siteurl'] = 'https://li' . self::MARKER . 've.example.org';

		reset_duplicate_site_url_lock();

		$this->assertSame(
			array( array( 'pcf_siteurl', 'http://ex' . self::MARKER . 'ample.com' ) ),
			$this->updates,
			'One write, to pcf_siteurl only: the siteurl URL with the marker at its midpoint.'
		);
	}

	public function test_the_reset_ignores_the_scheme_of_the_request(): void {
		// A PIE admin confirms over https (for example FORCE_SSL_ADMIN) on an http siteurl.
		$this->given_a_site( 'http://example.com', 'https://example.com' );
		$this->options['pcf_siteurl'] = 'https://li' . self::MARKER . 've.example.org';
		$this->assertTrue( is_staging_site(), 'Before: the site is a clone.' );

		reset_duplicate_site_url_lock();

		$this->assertSame(
			'http://ex' . self::MARKER . 'ample.com',
			$this->options['pcf_siteurl'],
			'The saved URL has the siteurl option\'s scheme, not the request\'s.'
		);
		$this->assertFalse( is_staging_site(), 'After: the MU file no longer sees a clone.' );
		$this->assertSame( 'production', get_environment(), 'After: no STAGING pill.' );
		$this->assertFalse( is_non_production() );
	}

	public function test_the_reset_ignores_a_request_on_a_different_host_too(): void {
		$this->given_a_site( 'https://example.com', 'http://alias.example.net' );
		$this->options['pcf_siteurl'] = 'https://li' . self::MARKER . 've.example.org';

		reset_duplicate_site_url_lock();

		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $this->options['pcf_siteurl'] );
		$this->assertFalse( is_staging_site() );
	}

	/**
	 * Sets the siteurl option and the URL get_site_url() reports for the request, then loads the
	 * real MU file. Counters start after the load, which itself calls the lock functions.
	 *
	 * @param string $siteurl     The siteurl option.
	 * @param string $request_url What get_site_url() returns.
	 */
	private function given_a_site( string $siteurl, string $request_url ): void {
		$this->options     = array( 'siteurl' => $siteurl );
		$this->request_url = $request_url;

		require_once TESTS_CODE_DIR . '/pie-custom-functions-mu.php';

		$this->get_site_url_calls = 0;
		$this->updates            = array();
	}
}
