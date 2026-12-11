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
 * Amendment 2026-12-11, the confirmed-lock rule: pcf_siteurl_confirmed ('1') says the lock was
 * saved by this version. set_duplicate_site_url_lock() adds it only when it creates the lock (a
 * new install); an existing lock stays unconfirmed, because an upgrade writes nothing.
 * reset_duplicate_site_url_lock() sets both. is_live_url_confirmed() reads it, get_environment()
 * goes through it, and is_staging_site() ignores it.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key;
use function Pie\CustomFunctionsMUPlugin\is_live_url_confirmed;
use function Pie\CustomFunctionsMUPlugin\is_staging_site;
use function Pie\CustomFunctionsMUPlugin\normalise_lock_url;
use function Pie\CustomFunctionsMUPlugin\reset_duplicate_site_url_lock;
use function Pie\CustomFunctionsMUPlugin\set_duplicate_site_url_lock;
use function Pie\Environment\get_environment;
use function Pie\Environment\get_environment_reason;
use function Pie\Environment\is_live_url;
use function Pie\Environment\is_non_production;
use function Pie\Environment\normalise_site_url;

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
	 * Every add_option() call after the MU file loaded: [ name, value ].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $adds = array();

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
		// As core's: WP_ENVIRONMENT_TYPE when it is set to a valid type, else production.
		Functions\when( 'wp_get_environment_type' )->alias(
			static function () {
				$type = getenv( 'WP_ENVIRONMENT_TYPE' );
				return in_array( $type, array( 'local', 'development', 'staging', 'production' ), true ) ? $type : 'production';
			}
		);

		Functions\when( 'get_option' )->alias(
			fn( $name, $default_value = false ) => array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $default_value
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				$this->adds[] = array( $name, $value );
				// As core's add_option() (wp-includes/option.php): false, and no write, when the option exists.
				if ( array_key_exists( $name, $this->options ) ) {
					return false;
				}
				$this->options[ $name ] = $value;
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

	public function test_set_duplicate_site_url_lock_adds_the_key_from_the_siteurl_option_and_never_overwrites(): void {
		$this->given_a_site( 'http://example.com', 'http://example.com' );
		unset( $this->options['pcf_siteurl'] );

		set_duplicate_site_url_lock();

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->options['pcf_siteurl'] );
		$this->assertSame( 0, $this->get_site_url_calls, 'The first lock comes from the siteurl option, not get_site_url().' );

		$this->request_url = 'http://other.example';
		set_duplicate_site_url_lock();

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->options['pcf_siteurl'], 'add_option does not overwrite.' );
		$this->assertSame( array(), $this->updates, 'The first writer only ever adds.' );
	}

	public function test_the_first_lock_ignores_the_scheme_of_the_request(): void {
		// The first load is over http (WP-CLI, or SSL ended at a proxy) on an https siteurl (KG-2).
		$this->given_a_site( 'https://example.com', 'http://example.com' );
		unset( $this->options['pcf_siteurl'] );

		set_duplicate_site_url_lock();

		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $this->options['pcf_siteurl'] );
	}

	public function test_the_reset_saves_the_siteurl_options_url_with_the_marker(): void {
		$this->given_a_site( 'http://example.com', 'http://example.com' );
		$this->options['pcf_siteurl'] = 'https://li' . self::MARKER . 've.example.org';

		reset_duplicate_site_url_lock();

		$this->assertContains(
			array( 'pcf_siteurl', 'http://ex' . self::MARKER . 'ample.com' ),
			$this->updates,
			'pcf_siteurl is updated to the siteurl URL with the marker at its midpoint.'
		);
		$this->assertSame( '1', $this->stored( 'pcf_siteurl_confirmed' ), 'The lock is confirmed (Amendment 2026-12-11).' );
		$this->assertSame(
			array(),
			array_values( array_diff( $this->names_written(), array( 'pcf_siteurl', 'pcf_siteurl_confirmed' ) ) ),
			'The reset writes no option but pcf_siteurl and pcf_siteurl_confirmed.'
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
	 * A site URL, the live URL saved in its lock, and whether they are the same site. The MU
	 * file's is_staging_site() and the label's get_environment() must agree on every one (KG-1).
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function lock_comparison_cases(): array {
		return array(
			'Identical'                              => array( 'https://example.com', 'https://example.com', true ),
			'An http lock on an https site (KG-2)'   => array( 'https://example.com', 'http://example.com', true ),
			'An https lock on an http site'          => array( 'http://example.com', 'https://example.com', true ),
			'A trailing slash on the site URL'       => array( 'https://example.com/', 'https://example.com', true ),
			'A trailing slash on the live URL'       => array( 'https://example.com/blog', 'https://example.com/blog/', true ),
			'Capitals in the live host'              => array( 'https://example.com', 'https://WWW.Example.com', false ),
			'Capitals only'                          => array( 'https://www.example.com', 'https://WWW.Example.COM', true ),
			'A staging subdomain'                    => array( 'https://staging.example.com', 'https://example.com', false ),
			'A WPMU DEV staging host'                => array( 'https://example.staging.tempurl.host', 'https://example.com', false ),
			'A WP Engine development install'        => array( 'https://exampledev.wpengine.com', 'https://example.com', false ),
			'www and no www are different sites'     => array( 'https://www.example.com', 'https://example.com', false ),
			'A different path'                       => array( 'https://example.com/shop', 'https://example.com', false ),
			'A path that differs only in case'       => array( 'https://example.com/Shop', 'https://example.com/shop', false ),
			'A different port'                       => array( 'https://example.com:8443', 'https://example.com', false ),
			'A local copy'                           => array( 'http://example.local', 'https://example.com', false ),
			'localhost with a port'                  => array( 'http://localhost:10003', 'https://example.com', false ),
			'A different domain with the same start' => array( 'https://example.co', 'https://example.com', false ),
		);
	}

	#[DataProvider( 'lock_comparison_cases' )]
	public function test_the_mu_file_and_the_label_compare_the_lock_the_same_way(
		string $site_url,
		string $live_url,
		bool $same_site
	): void {
		$this->given_a_site( $site_url, $site_url );
		$this->options['pcf_siteurl'] = get_duplicate_site_lock_key( $live_url );
		// A lock saved by this version, so the URL decides for the label too (Amendment 2026-12-11).
		$this->options['pcf_siteurl_confirmed'] = '1';

		$this->assertSame( normalise_site_url( $site_url ), normalise_lock_url( $site_url ), 'Both normalise the site URL alike.' );
		$this->assertSame( normalise_site_url( $live_url ), normalise_lock_url( $live_url ), 'Both normalise the live URL alike.' );
		$this->assertSame( $same_site, is_live_url( $site_url, $live_url ), 'environment.php.' );
		$this->assertSame( ! $same_site, is_staging_site(), 'is_staging_site() in the MU file.' );

		// With no WP_ENVIRONMENT_TYPE, a local address still makes the site non-production, so
		// the label only follows the URL on a normal host.
		if ( '' === \Pie\Environment\get_local_host_marker( $site_url ) ) {
			$this->assertSame( ! $same_site, is_non_production(), 'get_environment() for the label.' );
		}
	}

	public function test_a_new_install_adds_the_lock_and_marks_it_confirmed(): void {
		// No pcf_siteurl: loading the MU file is the first load on a new install.
		$this->given_a_site( 'http://example.com', 'http://example.com' );

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->stored( 'pcf_siteurl' ), 'The load added the lock.' );
		$this->assertSame( '1', $this->stored( 'pcf_siteurl_confirmed' ), 'The load marked it confirmed.' );
		$this->assertTrue( is_live_url_confirmed() );

		// And again, calling set_duplicate_site_url_lock() itself on a site with no lock.
		unset( $this->options['pcf_siteurl'], $this->options['pcf_siteurl_confirmed'] );

		set_duplicate_site_url_lock();

		$this->assertSame( 'http://ex' . self::MARKER . 'ample.com', $this->stored( 'pcf_siteurl' ) );
		$this->assertSame( '1', $this->stored( 'pcf_siteurl_confirmed' ) );
		$this->assertSame( array(), $this->updates, 'set_duplicate_site_url_lock() only adds.' );
	}

	public function test_an_existing_lock_stays_unconfirmed_and_set_duplicate_site_url_lock_writes_nothing(): void {
		// An install from an older version: a lock, and no pcf_siteurl_confirmed. Loading the
		// MU file is the first load after the upgrade.
		$old_lock = 'https://li' . self::MARKER . 've.example.org';
		$this->given_a_site( 'https://example.com', 'https://example.com', array( 'pcf_siteurl' => $old_lock ) );

		$this->assertSame( $old_lock, $this->stored( 'pcf_siteurl' ), 'The upgrade left the lock alone.' );
		$this->assertNull( $this->stored( 'pcf_siteurl_confirmed' ), 'The upgrade did not mark the lock confirmed.' );
		$this->assertFalse( is_live_url_confirmed() );

		set_duplicate_site_url_lock();

		$this->assertSame( $old_lock, $this->stored( 'pcf_siteurl' ) );
		$this->assertNull( $this->stored( 'pcf_siteurl_confirmed' ) );
		$this->assertSame( array(), $this->updates, 'Nothing is updated.' );
		$this->assertNotContains( 'pcf_siteurl_confirmed', array_column( $this->adds, 0 ), 'pcf_siteurl_confirmed is not added.' );
		$this->assertFalse( is_live_url_confirmed() );
	}

	public function test_the_reset_saves_the_lock_and_marks_an_older_lock_confirmed(): void {
		$this->given_a_site(
			'https://example.com',
			'https://example.com',
			array( 'pcf_siteurl' => 'https://li' . self::MARKER . 've.example.org' )
		);
		$this->assertFalse( is_live_url_confirmed(), 'Before: a lock from an older version.' );

		reset_duplicate_site_url_lock();

		$this->assertSame( 'https://e' . self::MARKER . 'xample.com', $this->stored( 'pcf_siteurl' ) );
		$this->assertSame( '1', $this->stored( 'pcf_siteurl_confirmed' ) );
		$this->assertTrue( is_live_url_confirmed(), 'After: confirmed.' );
		$this->assertSame( array( 'pcf_siteurl', 'pcf_siteurl_confirmed' ), $this->names_written() );
	}

	public function test_is_staging_site_gives_the_same_answer_whether_the_lock_is_confirmed_or_not(): void {
		$this->given_a_site( 'https://staging.example.com', 'https://staging.example.com' );

		// A clone: the lock holds another URL.
		$this->options['pcf_siteurl']           = get_duplicate_site_lock_key( 'https://example.com' );
		$this->options['pcf_siteurl_confirmed'] = '1';
		$this->assertTrue( is_staging_site(), 'A clone, confirmed lock.' );
		unset( $this->options['pcf_siteurl_confirmed'] );
		$this->assertTrue( is_staging_site(), 'A clone, unconfirmed lock: is_staging_site() is not gated.' );

		// The site it was installed on: the lock holds its own URL.
		$this->options['pcf_siteurl'] = get_duplicate_site_lock_key( 'https://staging.example.com' );
		$this->assertFalse( is_staging_site(), 'Not a clone, unconfirmed lock.' );
		$this->options['pcf_siteurl_confirmed'] = '1';
		$this->assertFalse( is_staging_site(), 'Not a clone, confirmed lock.' );

		$this->assertSame( array(), $this->updates, 'is_staging_site() writes nothing.' );
		$this->assertSame( array(), $this->adds );
	}

	public function test_an_unconfirmed_clone_is_still_a_clone_for_the_mu_file_but_not_staging_for_the_label(): void {
		// A live site on its real domain with a lock from an older version on its temporary
		// address (Amendment 2026-12-11, Why).
		$this->given_a_site(
			'https://www.nataramediation.com',
			'https://www.nataramediation.com',
			array( 'pcf_siteurl' => 'https://natara.te' . self::MARKER . 'mpurl.host' )
		);

		$this->assertTrue( is_staging_site(), 'The MU file and its callers are not gated by the flag.' );
		$this->assertSame( 'production', get_environment(), 'get_environment() reads the flag: unconfirmed, so the URL does not decide.' );
		$this->assertFalse( is_non_production(), 'No label.' );
		$this->assertSame( '', get_environment_reason()['reason'] );
		$this->assertSame( array(), $this->updates, 'Nothing is written.' );
		$this->assertNull( $this->stored( 'pcf_siteurl_confirmed' ) );
	}

	public function test_an_unconfirmed_clone_with_wp_environment_type_staging_is_staging_by_env_type(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=staging' );
		$this->given_a_site(
			'https://www.nataramediation.com',
			'https://www.nataramediation.com',
			array( 'pcf_siteurl' => 'https://natara.te' . self::MARKER . 'mpurl.host' )
		);

		$this->assertTrue( is_staging_site() );
		$this->assertSame( 'staging', get_environment() );
		$this->assertSame(
			array(
				'detail' => 'staging',
				'reason' => 'env_type',
			),
			array(
				'detail' => get_environment_reason()['detail'],
				'reason' => get_environment_reason()['reason'],
			),
			'Staging because of WP_ENVIRONMENT_TYPE, not the URL.'
		);
		putenv( 'WP_ENVIRONMENT_TYPE' );
	}

	public function test_a_confirmed_clone_is_staging_by_url_for_the_label_too(): void {
		$this->given_a_site(
			'https://staging.example.com',
			'https://staging.example.com',
			array(
				'pcf_siteurl'           => 'https://exam' . self::MARKER . 'ple.com',
				'pcf_siteurl_confirmed' => '1',
			)
		);

		$this->assertTrue( is_staging_site() );
		$this->assertSame( 'staging', get_environment() );
		$this->assertSame( 'url', get_environment_reason()['reason'] );
		$this->assertSame( 'https://example.com', get_environment_reason()['detail'] );
	}

	/**
	 * Sets the siteurl option and the URL get_site_url() reports for the request, then loads the
	 * real MU file. Counters start after the load, which itself calls the lock functions.
	 *
	 * @param string $siteurl     The siteurl option.
	 * @param string $request_url  What get_site_url() returns.
	 * @param array  $more_options Options already there before the MU file loads, such as an older lock.
	 */
	private function given_a_site( string $siteurl, string $request_url, array $more_options = array() ): void {
		$this->options     = array_merge( array( 'siteurl' => $siteurl ), $more_options );
		$this->request_url = $request_url;

		require_once TESTS_CODE_DIR . '/pie-custom-functions-mu.php';

		$this->get_site_url_calls = 0;
		$this->updates            = array();
		$this->adds               = array();
	}

	/**
	 * An option's value as WordPress stores it: a scalar becomes a string (true is '1').
	 *
	 * @param string $name The option.
	 * @return string|null The stored value, or null when the option doesn't exist.
	 */
	private function stored( string $name ): ?string {
		return array_key_exists( $name, $this->options ) ? (string) $this->options[ $name ] : null;
	}

	/**
	 * The names of the options written since the MU file loaded, by add_option() or
	 * update_option(), sorted.
	 *
	 * @return array<int, string>
	 */
	private function names_written(): array {
		$names = array_unique( array_column( array_merge( $this->adds, $this->updates ), 0 ) );
		sort( $names );
		return $names;
	}
}
