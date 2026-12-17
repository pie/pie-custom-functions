<?php
/**
 * Unit A: who may reach the confirmation screen and its handler, and for which sites.
 *
 * Expected from .claude/handoff/BRIEF.md, Amendment 2026-12-11 (the confirmed-lock rule), item (4):
 * the screen and its handler accept a site that is non-production or has an unconfirmed lock, and
 * refuse only a confirmed production site. Definition of done 7 (a plain administrator, and a bad or
 * missing nonce, are refused and nothing is written) and S102 (PIE admins only, checked before
 * anything else). Every refusal writes nothing: reset_duplicate_site_url_lock() is never called.
 *
 * The functions under test are in pie/environment-label.php. They call the MU file's
 * is_pie_admin(), is_live_url_confirmed() and reset_duplicate_site_url_lock(), which are stubbed
 * here, and core's wp_die() and wp_safe_redirect(), which are made to throw so the code's exit
 * after a redirect isn't reached. What the screen says is in the functional script, confirm-live-site.md.
 *
 * Each test runs in its own process: get_environment() caches its answer for the request.
 *
 * @package pie-custom-functions
 */

// A test clears or sets WP_ENVIRONMENT_TYPE.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\Environment\check_confirm_live_page;
use function Pie\Environment\handle_confirm_live;
use function Pie\Environment\has_live_site_to_confirm;
use function Pie\Environment\render_confirmed_notice;

/**
 * Tests for has_live_site_to_confirm(), check_confirm_live_page(), handle_confirm_live() and
 * render_confirmed_notice().
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class ConfirmLiveTest extends TestCase {

	private const MARKER = '_[pcf_site_url]_';

	/**
	 * The siteurl option.
	 *
	 * @var string
	 */
	private string $siteurl = 'https://example.com';

	/**
	 * The pcf_siteurl option: by default the saved lock of this very site, so a production site.
	 *
	 * @var string
	 */
	private string $lock = 'https://e' . self::MARKER . 'xample.com';

	/**
	 * What the stubbed core wp_die() was asked: [ message, response code ], or null if it wasn't called.
	 *
	 * @var array{0: string, 1: int}|null
	 */
	private ?array $died = null;

	/**
	 * How many times reset_duplicate_site_url_lock() ran.
	 *
	 * @var int
	 */
	private int $resets = 0;

	/**
	 * Where wp_safe_redirect() was sent, or null if it wasn't called.
	 *
	 * @var string|null
	 */
	private ?string $redirected_to = null;

	/**
	 * Stubs WordPress and the MU file's functions; a PIE admin who can manage options, by default.
	 */
	protected function setUp(): void {
		parent::setUp();
		putenv( 'WP_ENVIRONMENT_TYPE' );
		$_POST = array();

		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'admin_url' )->justReturn( 'https://example.com/wp-admin/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( $key, $value, $url ) => $url . '?' . $key . '=' . $value
		);
		Functions\when( 'get_option' )->alias(
			fn( $name, $default_value = false ) => array(
				'siteurl'     => $this->siteurl,
				'pcf_siteurl' => $this->lock,
			)[ $name ] ?? $default_value
		);

		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( true );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\reset_duplicate_site_url_lock' )->alias(
			function () {
				++$this->resets;
			}
		);
		Functions\when( 'wp_verify_nonce' )->alias(
			static fn( $nonce, $action ) => ( 'good-nonce' === $nonce && 'pie_environment_confirm_live' === $action ) ? 1 : false
		);
		Functions\when( 'wp_die' )->alias(
			function ( $message = '', $title = '', $args = array() ) {
				$this->died = array( $message, $args['response'] ?? 500 );
				throw new \RuntimeException( 'wp_die' );
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			function ( $url ) {
				$this->redirected_to = $url;
				throw new \RuntimeException( 'wp_safe_redirect' );
			}
		);

		require_once TESTS_CODE_DIR . '/pie/environment-label.php';
	}

	/**
	 * Clears what a test may have set.
	 */
	protected function tearDown(): void {
		$_POST = array();
		putenv( 'WP_ENVIRONMENT_TYPE' );
		parent::tearDown();
	}

	/**
	 * The four kinds of site, and whether there is a live site to confirm.
	 *
	 * @return array<string, array{string, bool, bool}> Site kind, lock confirmed, expected answer.
	 */
	public static function site_cases(): array {
		return array(
			'staging (the URL differs), confirmed lock' => array( 'staging', true, true ),
			'local env_type, confirmed lock'            => array( 'local-env-type', true, true ),
			'local env_type, unconfirmed lock'          => array( 'local-env-type', false, true ),
			'production, unconfirmed lock'              => array( 'production', false, true ),
			'production, confirmed lock'                => array( 'production', true, false ),
		);
	}

	#[DataProvider( 'site_cases' )]
	public function test_there_is_a_live_site_to_confirm_unless_the_site_is_production_with_a_confirmed_lock(
		string $kind,
		bool $confirmed,
		bool $expected
	): void {
		$this->given_a_site( $kind, $confirmed );

		$this->assertSame( $expected, has_live_site_to_confirm() );
	}

	#[DataProvider( 'site_cases' )]
	public function test_the_screen_refuses_only_a_confirmed_production_site( string $kind, bool $confirmed, bool $has_live_site ): void {
		$this->given_a_site( $kind, $confirmed );

		if ( $has_live_site ) {
			check_confirm_live_page();
			$this->assertNull( $this->died, 'The screen opens.' );
			return;
		}

		$this->expect_refusal( 409, static fn() => check_confirm_live_page() );
	}

	public function test_the_screen_refuses_a_user_who_is_not_a_pie_admin_before_anything_else(): void {
		// An unconfirmed production site is open to a PIE admin; a plain administrator still gets "not allowed", not "nothing to confirm".
		$this->given_a_site( 'production', false );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( false );

		$this->expect_refusal( 403, static fn() => check_confirm_live_page() );
	}

	public function test_the_screen_refuses_a_pie_admin_who_cannot_manage_options(): void {
		$this->given_a_site( 'staging', true );
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->expect_refusal( 403, static fn() => check_confirm_live_page() );
	}

	#[DataProvider( 'site_cases' )]
	public function test_confirming_saves_the_live_url_unless_the_site_is_production_with_a_confirmed_lock(
		string $kind,
		bool $confirmed,
		bool $has_live_site
	): void {
		$this->given_a_site( $kind, $confirmed );
		$_POST['_wpnonce'] = 'good-nonce';

		if ( $has_live_site ) {
			$this->expect_exception( 'wp_safe_redirect', static fn() => handle_confirm_live() );
			$this->assertNull( $this->died );
			$this->assertSame( 1, $this->resets, 'The lock is saved, once.' );
			$this->assertStringStartsWith( 'https://example.com/wp-admin/?pie-environment-confirmed=', (string) $this->redirected_to, 'It goes to the dashboard, with the confirmed flag.' );
			return;
		}

		$this->expect_refusal( 409, static fn() => handle_confirm_live() );
		$this->assertSame( 0, $this->resets, 'A refusal saves nothing.' );
		$this->assertNull( $this->redirected_to );
	}

	/**
	 * Posts that must be refused with "not allowed", and nothing saved, on a site there is something to confirm on.
	 *
	 * @return array<string, array{array<string, string>, bool, bool}> The POST, is a PIE admin, can manage options.
	 */
	public static function refused_posts(): array {
		return array(
			'no nonce'                            => array( array(), true, true ),
			'a bad nonce'                         => array( array( '_wpnonce' => '0000000000' ), true, true ),
			'a good nonce, not a PIE admin'       => array( array( '_wpnonce' => 'good-nonce' ), false, true ),
			'a good nonce, cannot manage options' => array( array( '_wpnonce' => 'good-nonce' ), true, false ),
			'no nonce, not a PIE admin'           => array( array(), false, false ),
		);
	}

	/**
	 * A refused POST is refused whichever of the user or the nonce is the reason.
	 *
	 * @param array<string, string> $post         The POST.
	 * @param bool                  $is_pie_admin Whether the user is a PIE admin.
	 * @param bool                  $can_manage   Whether the user can manage options.
	 */
	#[DataProvider( 'refused_posts' )]
	public function test_the_handler_refuses_a_missing_or_bad_nonce_and_a_user_who_cannot_confirm_and_saves_nothing(
		array $post,
		bool $is_pie_admin,
		bool $can_manage
	): void {
		// An unconfirmed production site: open to a PIE admin with a good nonce, so only the user or the nonce is the reason.
		$this->given_a_site( 'production', false );
		$_POST = $post;
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( $is_pie_admin );
		Functions\when( 'current_user_can' )->justReturn( $can_manage );

		$this->expect_refusal( 403, static fn() => handle_confirm_live() );
		$this->assertSame( 0, $this->resets, 'A refusal saves nothing.' );
		$this->assertNull( $this->redirected_to );
	}

	/**
	 * Runs render_confirmed_notice() with the confirmed flag in the query string, on the given screen.
	 *
	 * @param string|null $flag      The value of pie-environment-confirmed, or null for no flag.
	 * @param string      $screen_id The current admin screen's ID.
	 * @return string What the notice printed.
	 */
	private function render_notice( ?string $flag, string $screen_id = 'dashboard' ): string {
		$_GET = null === $flag ? array() : array( 'pie-environment-confirmed' => $flag );
		Functions\when( 'sanitize_key' )->alias( static fn( $key ) => strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $key ) ) );
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'get_current_screen' )->justReturn( (object) array( 'id' => $screen_id ) );

		ob_start();
		render_confirmed_notice();

		return (string) ob_get_clean();
	}

	/**
	 * What the notice says: after confirming, the lock is the live URL, https://example.com.
	 */
	public function test_the_notice_shows_nothing_for_no_flag_or_an_unknown_value(): void {
		$this->given_a_site( 'staging', true );

		$this->assertSame( '', $this->render_notice( null ), 'No flag.' );
		$this->assertSame( '', $this->render_notice( 'banana' ), 'An unknown value.' );
		$this->assertSame( '', $this->render_notice( '0' ), 'A value that is not one of the two.' );
		$this->assertSame( '', $this->render_notice( '' ), 'An empty value.' );
	}

	public function test_the_notice_for_a_confirmed_unconfirmed_live_site_says_so_with_the_live_url(): void {
		$this->given_a_site( 'production', true );

		$this->assertSame(
			'<div class="notice notice-success"><p>This site is confirmed as the live site. https://example.com is saved as the live URL.</p></div>',
			$this->render_notice( 'unconfirmed-live' )
		);
	}

	public function test_the_notice_for_a_confirmed_site_that_is_still_non_production_names_the_environment_and_why(): void {
		// A staging site: the URL differs from the live URL, so after confirming it is still staging.
		$this->given_a_site( 'staging', true );

		$this->assertSame(
			'<div class="notice notice-success"><p>https://example.com is registered as the live URL, but the site is currently identified as staging because the site URL differs from the live URL, https://example.com.</p></div>',
			$this->render_notice( '1' )
		);
	}

	public function test_the_notice_for_a_site_still_non_production_because_of_wp_environment_type_says_what_to_update(): void {
		// BRIEF.md, Amendments, 2026-12-11 (last row): the WP_ENVIRONMENT_TYPE reason gets its own
		// sentence, with the value and the instruction to update it. The lock matches the site URL,
		// so the URL isn't the reason; the environment type is.
		$this->given_a_site( 'local-env-type', true );

		$this->assertSame(
			'<div class="notice notice-success"><p>https://example.com is registered as the live URL, but the site is currently identified as local because WP_ENVIRONMENT_TYPE is set to local in wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.</p></div>',
			$this->render_notice( '1' )
		);
	}

	public function test_the_wp_environment_type_notice_names_the_value_the_site_is_set_to(): void {
		// A different value from the one above: the type in the sentence is the configured one.
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( true );
		Functions\when( 'wp_get_environment_type' )->justReturn( 'development' );
		putenv( 'WP_ENVIRONMENT_TYPE=development' );

		$this->assertSame(
			'<div class="notice notice-success"><p>https://example.com is registered as the live URL, but the site is currently identified as development because WP_ENVIRONMENT_TYPE is set to development in wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.</p></div>',
			$this->render_notice( '1' )
		);
	}

	public function test_the_notice_for_a_site_a_filter_keeps_non_production_gives_no_reason(): void {
		// BRIEF.md, Amendments, 2026-12-11 (last row): "Other reasons: same first sentence pattern
		// ("registered" / "identified as"), no wp-config hint". A site the detection calls production
		// (URL matches the lock, no environment type) that the pie_hosting_companion_environment
		// filter turns into staging has no detected reason, so the sentence ends after the environment.
		$this->given_a_site( 'production', true );
		Filters\expectApplied( 'pie_hosting_companion_environment' )->atLeast()->once()->andReturn( 'staging' );

		$this->assertSame(
			'<div class="notice notice-success"><p>https://example.com is registered as the live URL, but the site is currently identified as staging.</p></div>',
			$this->render_notice( '1' )
		);
	}

	public function test_the_notice_for_a_site_confirmed_and_now_live_says_it_is_treated_as_live(): void {
		// Flag 1 on a production site: the URLs match now, so the site is treated as live.
		$this->given_a_site( 'production', true );

		$this->assertSame(
			'<div class="notice notice-success"><p>This site is now treated as live. https://example.com is saved as the live URL, and the staging protections are off.</p></div>',
			$this->render_notice( '1' )
		);
	}

	public function test_the_notice_shows_only_on_the_dashboard_and_only_to_a_user_who_can_confirm(): void {
		$this->given_a_site( 'production', true );

		$this->assertSame( '', $this->render_notice( 'unconfirmed-live', 'plugins' ), 'Not the dashboard.' );

		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( false );
		$this->assertSame( '', $this->render_notice( 'unconfirmed-live' ), 'Not a PIE admin.' );
	}

	/**
	 * Sets the options so the site is the given kind, and whether its lock was confirmed.
	 *
	 * @param string $kind      'production' (siteurl matches the lock, no env type), 'staging' (the
	 *                          URL differs) or 'local-env-type' (WP_ENVIRONMENT_TYPE is local).
	 * @param bool   $confirmed Whether pcf_siteurl_confirmed is set.
	 */
	private function given_a_site( string $kind, bool $confirmed ): void {
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( $confirmed );

		if ( 'staging' === $kind ) {
			$this->siteurl = 'https://staging.example.com';
		}
		if ( 'local-env-type' === $kind ) {
			Functions\when( 'wp_get_environment_type' )->justReturn( 'local' );
			putenv( 'WP_ENVIRONMENT_TYPE=local' );
		}
	}

	/**
	 * Runs a callback that must stop with wp_die() and the given response code.
	 *
	 * @param int      $response The expected HTTP response code: 403 not allowed, 409 nothing to confirm.
	 * @param callable $callback What to run.
	 */
	private function expect_refusal( int $response, callable $callback ): void {
		$this->expect_exception( 'wp_die', $callback );
		$this->assertNotNull( $this->died );
		$this->assertSame( $response, $this->died[1] );
	}

	/**
	 * Runs a callback that must throw the stub's exception with the given message.
	 *
	 * @param string   $message  The stub that stopped the code.
	 * @param callable $callback What to run.
	 */
	private function expect_exception( string $message, callable $callback ): void {
		try {
			$callback();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( $message, $e->getMessage() );
			return;
		}
		$this->fail( 'Expected the code to stop at ' . $message . '.' );
	}
}
