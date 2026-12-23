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
 * Step 1, the Tools menu link (.claude/handoff/BRIEF.md for task 1221747979280256, Decisions and
 * Definition of done 1 to 3): should_list_confirm_live_page() is true only for a PIE admin with
 * manage_options on a production site whose live URL is unconfirmed; register_confirm_live_page()
 * puts the screen under tools.php then, under options.php otherwise, and nothing for a user who
 * isn't a PIE admin; the guard is hooked on 'load-' . the suffix add_submenu_page() returns, in both
 * placements. add_submenu_page() is stubbed to return the suffix WordPress would.
 *
 * Each test runs in its own process: get_environment() caches its answer for the request.
 *
 * @package pie-custom-functions
 */

// A test clears or sets WP_ENVIRONMENT_TYPE.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\Environment\check_confirm_live_page;
use function Pie\Environment\handle_confirm_live;
use function Pie\Environment\has_live_site_to_confirm;
use function Pie\Environment\register_confirm_live_page;
use function Pie\Environment\render_confirmed_notice;
use function Pie\Environment\should_list_confirm_live_page;

/**
 * Tests for has_live_site_to_confirm(), check_confirm_live_page(), handle_confirm_live(),
 * render_confirmed_notice(), should_list_confirm_live_page() and register_confirm_live_page().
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
	 * Who gets the Tools item, on which site. BRIEF.md (step 1), Decisions: listed only when
	 * can_confirm_live() (a PIE admin with manage_options), the site is production and the live URL
	 * is unconfirmed; not has_live_site_to_confirm(), which is also true on every non-production site.
	 * Definition of done 1: true for the one case, false when any one condition is missing.
	 *
	 * @return array<string, array{string, bool, bool, bool, bool}> Site kind, lock confirmed, is a PIE admin, can manage options, expected.
	 */
	public static function listing_cases(): array {
		return array(
			'PIE admin, manage_options, production, unconfirmed lock' => array( 'production', false, true, true, true ),
			'production by detection: an unconfirmed lock holding another URL does not decide (an older install since moved)' => array( 'staging', false, true, true, true ),
			'not a PIE admin'                            => array( 'production', false, false, true, false ),
			'a PIE admin who cannot manage options'      => array( 'production', false, true, false, false ),
			'neither a PIE admin nor able to manage options' => array( 'production', false, false, false, false ),
			'production, confirmed lock'                 => array( 'production', true, true, true, false ),
			'staging by URL, confirmed lock'             => array( 'staging', true, true, true, false ),
			'staging by WP_ENVIRONMENT_TYPE, unconfirmed lock' => array( 'staging-env-type', false, true, true, false ),
			'development by WP_ENVIRONMENT_TYPE, unconfirmed lock' => array( 'development-env-type', false, true, true, false ),
			'local by WP_ENVIRONMENT_TYPE, unconfirmed lock' => array( 'local-env-type', false, true, true, false ),
			'local by its .local host, unconfirmed lock' => array( 'local-host', false, true, true, false ),
		);
	}

	#[DataProvider( 'listing_cases' )]
	public function test_the_tools_item_is_listed_only_for_a_pie_admin_who_can_manage_options_on_an_unconfirmed_production_site(
		string $kind,
		bool $confirmed,
		bool $is_pie_admin,
		bool $can_manage,
		bool $expected
	): void {
		$this->given_a_site( $kind, $confirmed );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( $is_pie_admin );
		Functions\when( 'current_user_can' )->justReturn( $can_manage );

		$this->assertSame( $expected, should_list_confirm_live_page() );
	}

	public function test_the_tools_item_is_not_listed_on_a_site_the_environment_filter_makes_non_production(): void {
		// BRIEF.md, Decisions: "! is_non_production()", which applies pie_hosting_companion_environment
		// (API.md). Detection says production, the lock is unconfirmed, the user can confirm: only the
		// filter's staging stops the item.
		$this->given_a_site( 'production', false );
		Filters\expectApplied( 'pie_hosting_companion_environment' )->atLeast()->once()->andReturn( 'staging' );

		$this->assertFalse( should_list_confirm_live_page() );
	}

	public function test_the_tools_item_is_listed_on_a_site_the_environment_filter_makes_production(): void {
		// The other way round: local by WP_ENVIRONMENT_TYPE, but the filter says production, so the
		// site is production as is_non_production() answers it.
		$this->given_a_site( 'local-env-type', false );
		Filters\expectApplied( 'pie_hosting_companion_environment' )->atLeast()->once()->andReturn( 'production' );

		$this->assertTrue( should_list_confirm_live_page() );
	}

	/**
	 * Where a PIE admin who can manage options gets the screen, and the page hook suffix WordPress
	 * returns for that placement. BRIEF.md, Decisions: under tools.php, labelled "Confirm live site",
	 * when should_list_confirm_live_page() is true; otherwise registered as now, under options.php
	 * (no menu entry). The page title stays "Treat this site as the live site?" and the slug stays
	 * pie-environment-confirm-live (the admin-bar link keeps admin.php?page=pie-environment-confirm-live).
	 *
	 * @return array<string, array{string, bool, string, string}> Site kind, lock confirmed, expected parent, the suffix add_submenu_page() returns.
	 */
	public static function placement_cases(): array {
		return array(
			'production, unconfirmed lock: under Tools'    => array( 'production', false, 'tools.php', 'tools_page_pie-environment-confirm-live' ),
			'production, unconfirmed lock: whatever suffix WordPress returns' => array( 'production', false, 'tools.php', 'werkzeuge_page_pie-environment-confirm-live' ),
			'production, confirmed lock: no menu entry'    => array( 'production', true, 'options.php', 'admin_page_pie-environment-confirm-live' ),
			'staging by URL, confirmed lock: no menu entry' => array( 'staging', true, 'options.php', 'admin_page_pie-environment-confirm-live' ),
			'development, unconfirmed lock: no menu entry' => array( 'development-env-type', false, 'options.php', 'admin_page_pie-environment-confirm-live' ),
			'local, unconfirmed lock: no menu entry'       => array( 'local-env-type', false, 'options.php', 'admin_page_pie-environment-confirm-live' ),
			'local, unconfirmed lock: whatever suffix WordPress returns' => array( 'local-env-type', false, 'options.php', 'some_other_page_pie-environment-confirm-live' ),
		);
	}

	/**
	 * Definition of done 2 and 3: the parent follows should_list_confirm_live_page(), and the screen's
	 * guard is hooked on 'load-' . the suffix add_submenu_page() returned, in both placements, so the
	 * 403 and 409 refusals still fire under Tools (BRIEF.md, Decisions, "The guard must follow the page").
	 *
	 * @param string $kind            The site kind, as given_a_site() takes it.
	 * @param bool   $confirmed       Whether the lock is confirmed.
	 * @param string $expected_parent The parent slug expected.
	 * @param string $suffix          The page hook suffix the stubbed add_submenu_page() returns.
	 */
	#[DataProvider( 'placement_cases' )]
	public function test_a_pie_admin_gets_the_screen_under_tools_only_when_listed_with_the_guard_on_the_returned_page_hook(
		string $kind,
		bool $confirmed,
		string $expected_parent,
		string $suffix
	): void {
		$this->given_a_site( $kind, $confirmed );
		$calls = array();
		Functions\when( 'add_submenu_page' )->alias(
			static function ( ...$args ) use ( &$calls, $suffix ) {
				$calls[] = $args;
				return $suffix;
			}
		);
		$guard = null;
		Actions\expectAdded( 'load-' . $suffix )->once()->whenHappen(
			static function ( $callback ) use ( &$guard ) {
				$guard = $callback;
			}
		);

		register_confirm_live_page();

		$this->assertCount( 1, $calls, 'The screen is registered once.' );
		list( $parent_slug, $page_title, $menu_title, , $menu_slug ) = array_pad( $calls[0], 5, null );
		$this->assertSame( $expected_parent, $parent_slug, 'The parent menu.' );
		$this->assertSame( 'pie-environment-confirm-live', $menu_slug, 'The slug the admin-bar link and the typed address use.' );
		$this->assertSame( 'Treat this site as the live site?', $page_title, 'The page title stays.' );
		if ( 'tools.php' === $expected_parent ) {
			$this->assertSame( 'Confirm live site', $menu_title, 'The Tools item\'s label.' );
		}

		// What is hooked there is the screen's guard: it refuses a user who isn't a PIE admin with a
		// 403 before anything else (test_the_screen_refuses_a_user_who_is_not_a_pie_admin_before_anything_else).
		$this->assertIsCallable( $guard, 'A callback is hooked on load-' . $suffix . '.' );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( false );
		$this->expect_refusal( 403, static fn() => call_user_func( $guard ) );
	}

	public function test_the_guard_hooked_under_tools_still_refuses_a_confirmed_production_site_with_a_409(): void {
		// The guard under Tools gives the same refusals as on the hidden page: registered under Tools
		// (unconfirmed production), then asked about a confirmed production site, it gives the 409.
		$this->given_a_site( 'production', false );
		Functions\when( 'add_submenu_page' )->justReturn( 'tools_page_pie-environment-confirm-live' );
		$guard = null;
		Actions\expectAdded( 'load-tools_page_pie-environment-confirm-live' )->once()->whenHappen(
			static function ( $callback ) use ( &$guard ) {
				$guard = $callback;
			}
		);

		register_confirm_live_page();
		$this->assertIsCallable( $guard );

		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( true );
		$this->expect_refusal( 409, static fn() => call_user_func( $guard ) );
	}

	/**
	 * Sites a client administrator could be on.
	 *
	 * @return array<string, array{string, bool}> Site kind, lock confirmed.
	 */
	public static function client_admin_sites(): array {
		return array(
			'production, unconfirmed lock' => array( 'production', false ),
			'production, confirmed lock'   => array( 'production', true ),
			'staging by URL'               => array( 'staging', true ),
			'local, unconfirmed lock'      => array( 'local-env-type', false ),
		);
	}

	#[DataProvider( 'client_admin_sites' )]
	public function test_nothing_is_registered_for_a_user_who_is_not_a_pie_admin( string $kind, bool $confirmed ): void {
		// Definition of done 2: "registers nothing for a non-PIE admin", whatever the site. A client
		// administrator has manage_options.
		$this->given_a_site( $kind, $confirmed );
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_pie_admin' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'add_submenu_page' )->never();

		register_confirm_live_page();

		$this->assertFalse( has_action( 'load-tools_page_pie-environment-confirm-live' ), 'No guard under Tools.' );
		$this->assertFalse( has_action( 'load-admin_page_pie-environment-confirm-live' ), 'No guard on the hidden page.' );
	}

	/**
	 * Sets the options so the site is the given kind, and whether its lock was confirmed.
	 *
	 * @param string $kind      'production' (siteurl matches the lock, no env type), 'staging' (the
	 *                          URL differs), 'local-env-type', 'development-env-type' or
	 *                          'staging-env-type' (WP_ENVIRONMENT_TYPE is that value), or
	 *                          'local-host' (siteurl and the lock are https://example.local).
	 * @param bool   $confirmed Whether pcf_siteurl_confirmed is set.
	 */
	private function given_a_site( string $kind, bool $confirmed ): void {
		Functions\when( 'Pie\\CustomFunctionsMUPlugin\\is_live_url_confirmed' )->justReturn( $confirmed );

		if ( 'staging' === $kind ) {
			$this->siteurl = 'https://staging.example.com';
		}
		if ( 'local-host' === $kind ) {
			$this->siteurl = 'https://example.local';
			$this->lock    = 'https://e' . self::MARKER . 'xample.local';
		}
		$env_types = array(
			'local-env-type'       => 'local',
			'development-env-type' => 'development',
			'staging-env-type'     => 'staging',
		);
		if ( isset( $env_types[ $kind ] ) ) {
			Functions\when( 'wp_get_environment_type' )->justReturn( $env_types[ $kind ] );
			putenv( 'WP_ENVIRONMENT_TYPE=' . $env_types[ $kind ] );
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
