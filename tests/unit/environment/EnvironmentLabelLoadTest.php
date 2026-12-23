<?php
/**
 * Unit A: including pie/environment-label.php only adds hooks. It runs no query and no write at
 * MU load (S103), and the confirmation action is for logged-in users only.
 *
 * Expected from .claude/handoff/BRIEF.md: Decisions ("pie/environment-label.php (hooks only)",
 * "admin_bar_menu", the admin-post action pie_environment_confirm_live) and Definition of done
 * (including the file runs no query and no write). pie/environment.php is covered by
 * bootstrap.php: it loads before any WordPress function is stubbed, so a call at include fails
 * the whole run.
 *
 * Step 1, the Tools menu link (BRIEF.md for task 1221747979280256, Decisions, "The guard must follow
 * the page", and Definition of done 3): the screen's guard is no longer hooked on the fixed
 * load-admin_page_pie-environment-confirm-live at file load; register_confirm_live_page() hooks it on
 * the page hook add_submenu_page() returns, on admin_menu (S103).
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PIE\CustomFunctions\Tests\TestCase;

/**
 * Tests for what including the label file does.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class EnvironmentLabelLoadTest extends TestCase {

	public function test_including_the_label_file_reads_and_writes_nothing(): void {
		$reads_and_writes = array(
			'get_option',
			'update_option',
			'add_option',
			'delete_option',
			'get_site_option',
			'update_site_option',
			'add_site_option',
			'get_transient',
			'set_transient',
			'get_user_meta',
			'update_user_meta',
			'get_users',
			'get_userdata',
			'wp_get_current_user',
			'get_current_user_id',
			'is_user_logged_in',
			'current_user_can',
		);
		foreach ( $reads_and_writes as $function ) {
			Functions\expect( $function )->never();
		}
		// Any method called on $wpdb (a query) fails the test.
		$GLOBALS['wpdb'] = \Mockery::mock( 'wpdb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		require_once TESTS_CODE_DIR . '/pie/environment-label.php';

		$this->addToAssertionCount( 1 );
	}

	public function test_including_the_label_file_hooks_the_label_and_the_confirm_action(): void {
		require_once TESTS_CODE_DIR . '/pie/environment-label.php';

		$this->assertNotFalse( has_action( 'admin_bar_menu' ), 'The label is added on admin_bar_menu.' );
		$this->assertNotFalse(
			has_action( 'admin_post_pie_environment_confirm_live' ),
			'The confirmation form posts to admin-post.php, action pie_environment_confirm_live.'
		);
		$this->assertFalse(
			has_action( 'admin_post_nopriv_pie_environment_confirm_live' ),
			'A logged-out visitor has no handler for the confirmation action.'
		);
	}

	public function test_including_the_label_file_registers_the_screen_on_admin_menu_and_hooks_no_fixed_guard(): void {
		require_once TESTS_CODE_DIR . '/pie/environment-label.php';

		$this->assertNotFalse(
			has_action( 'admin_menu', 'Pie\\Environment\\register_confirm_live_page' ),
			'The screen is registered on admin_menu, by register_confirm_live_page().'
		);
		$this->assertFalse(
			has_action( 'load-admin_page_pie-environment-confirm-live' ),
			'The guard is not hooked on the fixed hidden-page hook at file load.'
		);
		$this->assertFalse(
			has_action( 'load-tools_page_pie-environment-confirm-live' ),
			'Nor on a fixed Tools hook: the hook comes from add_submenu_page().'
		);
	}
}
