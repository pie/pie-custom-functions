<?php
/**
 * The environment label in the admin bar, and the PIE-admin-only "This is the live site"
 * confirmation that re-baselines the live URL.
 *
 * Including this file only adds hooks (S103), and adds none when pie/environment.php hasn't
 * loaded. The label shows when is_non_production().
 *
 * @package pie-custom-functions
 */

namespace Pie\Environment;

use function Pie\CustomFunctionsMUPlugin\is_pie_admin;
use function Pie\CustomFunctionsMUPlugin\reset_duplicate_site_url_lock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ENVIRONMENT_NODE_ID       = 'pie-environment';
const CONFIRM_LIVE_PAGE_SLUG    = 'pie-environment-confirm-live';
const CONFIRM_LIVE_NONCE_ACTION = 'pie_environment_confirm_live';
const CONFIRMED_QUERY_ARG       = 'pie-environment-confirmed';

// The callbacks hooked below, all but add_confirmed_query_arg, call functions from
// pie/environment.php. When that file didn't load, no hook is added, so its absence loses the
// label and the confirmation screen instead of a fatal on every request that shows the admin bar.
if ( ! function_exists( __NAMESPACE__ . '\\get_environment' ) ) {
	return;
}

// Priority 31: core adds the site-name node at 30 (wp_admin_bar_site_menu), and the label goes
// directly after it.
add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_environment_node', 31 );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_environment_styles' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_environment_styles' );
add_action( 'admin_menu', __NAMESPACE__ . '\\register_confirm_live_page' );
add_action( 'load-admin_page_pie-environment-confirm-live', __NAMESPACE__ . '\\check_confirm_live_page' );
add_action( 'admin_post_pie_environment_confirm_live', __NAMESPACE__ . '\\handle_confirm_live' );
add_action( 'admin_notices', __NAMESPACE__ . '\\render_confirmed_notice' );
add_filter( 'removable_query_args', __NAMESPACE__ . '\\add_confirmed_query_arg' );

/**
 * Whether the current user may confirm this is the live site: a PIE admin who can manage options.
 *
 * The live-site link, the confirmation screen and its handler all check this (S102).
 *
 * @return bool
 */
function can_confirm_live(): bool {
	return is_pie_admin() && current_user_can( 'manage_options' );
}

/**
 * The text that names a non-production environment.
 *
 * @param string $environment ENVIRONMENT_STAGING or ENVIRONMENT_LOCAL.
 * @return array{pill: string, heading: string, name: string} The pill text (shown uppercase by
 *                                                            the stylesheet), the dropdown
 *                                                            heading, and the name used in a
 *                                                            sentence.
 */
function get_environment_copy( string $environment ): array {
	return match ( $environment ) {
		ENVIRONMENT_STAGING => array(
			'pill'    => __( 'Staging', 'pie-custom-functions' ),
			'heading' => __( 'Staging site: safe mode is on', 'pie-custom-functions' ),
			'name'    => __( 'staging', 'pie-custom-functions' ),
		),
		ENVIRONMENT_LOCAL   => array(
			'pill'    => __( 'Local', 'pie-custom-functions' ),
			'heading' => __( 'Local site: safe mode is on', 'pie-custom-functions' ),
			'name'    => __( 'local', 'pie-custom-functions' ),
		),
	};
}

/**
 * Why the environment was detected, as the end of a sentence that starts "because".
 *
 * @param array{reason: string, detail: string} $reason From get_environment_reason().
 * @return string Plain text, not escaped; '' when no check decided (the environment came from
 *                the pie_hosting_companion_environment filter).
 */
function get_environment_reason_text( array $reason ): string {
	return match ( $reason['reason'] ) {
		REASON_URL      => sprintf(
			/* translators: %s: the saved live URL. */
			__( 'the site URL differs from the live URL, %s', 'pie-custom-functions' ),
			$reason['detail']
		),
		REASON_ENV_TYPE => sprintf(
			/* translators: %s: the value of WP_ENVIRONMENT_TYPE. */
			__( 'WP_ENVIRONMENT_TYPE is set to %s', 'pie-custom-functions' ),
			$reason['detail']
		),
		REASON_HOST     => LOCAL_HOSTNAME === $reason['detail']
			? __( 'its address (localhost) is a local development address', 'pie-custom-functions' )
			: sprintf(
				/* translators: %s: the end of the site's address, .local or .test. */
				__( 'the site address ends in %s or is localhost', 'pie-custom-functions' ),
				$reason['detail']
			),
		''              => '',
	};
}

/**
 * Add the environment label and its dropdown to the admin bar, after the site name.
 *
 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
 * @return void
 */
function add_environment_node( \WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! is_non_production() ) {
		return;
	}

	$environment = get_environment();
	$copy        = get_environment_copy( $environment );
	$reason_text = get_environment_reason_text( get_environment_reason() );
	$protections = get_environment_protections();

	// No href: core renders a focusable div that opens the dropdown on hover, Enter and tap.
	$wp_admin_bar->add_node(
		array(
			'id'    => ENVIRONMENT_NODE_ID,
			'title' => sprintf(
				'<span class="pie-environment-pill pie-environment-pill-%1$s">%2$s<span class="pie-environment-caret" aria-hidden="true"></span></span>',
				esc_attr( $environment ),
				esc_html( $copy['pill'] )
			),
			'meta'  => array( 'tabindex' => 0 ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => ENVIRONMENT_NODE_ID,
			'id'     => 'pie-environment-heading',
			'title'  => esc_html( $copy['heading'] ),
		)
	);

	if ( '' !== $reason_text ) {
		$wp_admin_bar->add_node(
			array(
				'parent' => ENVIRONMENT_NODE_ID,
				'id'     => 'pie-environment-reason',
				'title'  => esc_html(
					sprintf(
						/* translators: %s: why the site was detected, e.g. "WP_ENVIRONMENT_TYPE is set to staging". */
						__( 'Detected because %s', 'pie-custom-functions' ),
						$reason_text
					)
				),
			)
		);
	}

	if ( array() === $protections ) {
		$wp_admin_bar->add_node(
			array(
				'parent' => ENVIRONMENT_NODE_ID,
				'id'     => 'pie-environment-protections-empty',
				'title'  => esc_html__( 'Nothing has been changed on this site yet.', 'pie-custom-functions' ),
			)
		);
	} else {
		$wp_admin_bar->add_node(
			array(
				'parent' => ENVIRONMENT_NODE_ID,
				'id'     => 'pie-environment-protections',
				'title'  => esc_html__( 'Made safe on this site:', 'pie-custom-functions' ),
			)
		);

		foreach ( array_values( $protections ) as $index => $protection ) {
			$wp_admin_bar->add_node(
				array(
					'parent' => ENVIRONMENT_NODE_ID,
					'id'     => 'pie-environment-protection-' . $index,
					'title'  => '<span class="pie-environment-tick" aria-hidden="true">&#10003;</span><span>' . esc_html( $protection ) . '</span>',
					'meta'   => array( 'class' => 'pie-environment-protection' ),
				)
			);
		}
	}

	if ( ! can_confirm_live() ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'parent' => ENVIRONMENT_NODE_ID,
			'id'     => 'pie-environment-confirm-live',
			'title'  => esc_html__( 'This is the live site…', 'pie-custom-functions' ),
			'href'   => add_query_arg( 'page', CONFIRM_LIVE_PAGE_SLUG, admin_url( 'admin.php' ) ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => ENVIRONMENT_NODE_ID,
			'id'     => 'pie-environment-confirm-live-hint',
			'title'  => esc_html__( 'Shown to PIE admins only', 'pie-custom-functions' ),
		)
	);
}

/**
 * Enqueue the label's stylesheet, on the front end and in wp-admin, only when the label shows.
 *
 * The confirmation screen's styles are in the same file; that screen is only reachable while the
 * label shows.
 *
 * @return void
 */
function enqueue_environment_styles(): void {
	if ( ! is_admin_bar_showing() || ! is_non_production() ) {
		return;
	}

	wp_enqueue_style(
		'pie-environment',
		plugin_dir_url( __FILE__ ) . 'css/environment.css',
		array( 'admin-bar' ),
		(string) filemtime( plugin_dir_path( __FILE__ ) . 'css/environment.css' )
	);
}

/**
 * Register the confirmation screen, with no menu entry, for PIE admins only.
 *
 * Anyone else gets core's "Sorry, you are not allowed to access this page." The parent
 * options.php keeps it out of the menu and gives the screen its title; its hook suffix is
 * admin_page_pie-environment-confirm-live.
 *
 * @return void
 */
function register_confirm_live_page(): void {
	if ( ! is_pie_admin() ) {
		return;
	}

	add_submenu_page(
		'options.php',
		__( 'Treat this site as the live site?', 'pie-custom-functions' ),
		__( 'Treat this site as the live site?', 'pie-custom-functions' ),
		'manage_options',
		CONFIRM_LIVE_PAGE_SLUG,
		__NAMESPACE__ . '\\render_confirm_live_page'
	);
}

/**
 * Stop with core's "not allowed" refusal: for a user who can't confirm, and for a missing or bad
 * nonce.
 *
 * @return void
 */
function refuse_not_allowed(): void {
	wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'pie-custom-functions' ), '', array( 'response' => 403 ) );
}

/**
 * Stop because the site already runs as production, so there is nothing to confirm.
 *
 * @return void
 */
function refuse_already_live(): void {
	wp_die( esc_html__( 'This site is already treated as the live site. There is nothing to confirm.', 'pie-custom-functions' ), '', array( 'response' => 409 ) );
}

/**
 * Refuse the confirmation screen, before any output, to anyone who can't confirm, and on a
 * production site.
 *
 * @return void
 */
function check_confirm_live_page(): void {
	if ( ! can_confirm_live() ) {
		refuse_not_allowed();
	}

	if ( ! is_non_production() ) {
		refuse_already_live();
	}
}

/**
 * Render the confirmation screen. check_confirm_live_page() has run on its load hook.
 *
 * @return void
 */
function render_confirm_live_page(): void {
	$reason               = get_environment_reason();
	$environment_name     = get_environment_copy( get_environment() )['name'];
	$reason_text          = get_environment_reason_text( $reason );
	$decided_by_url       = REASON_URL === $reason['reason'];
	$once_live            = get_environment_once_live();
	$stays_non_production = ENVIRONMENT_PRODUCTION !== $once_live['environment'];
	$once_live_name       = $stays_non_production ? get_environment_copy( $once_live['environment'] )['name'] : '';
	$once_live_reason     = get_environment_reason_text( $once_live );
	$live_url             = get_live_site_url();
	$site_url             = get_option( 'siteurl' );
	$protections          = get_environment_protections();
	$referer              = wp_get_referer();
	$cancel_url           = false === $referer ? admin_url() : $referer;

	require __DIR__ . '/templates/environment-confirm-live.php';
}

/**
 * Handle the confirmation form: save this site's URL as the live URL, then go to the dashboard.
 *
 * Every refusal writes nothing. A missing or bad nonce gets the same refusal as a user who can't
 * confirm.
 *
 * @return void
 */
function handle_confirm_live(): void {
	if ( ! can_confirm_live() ) {
		refuse_not_allowed();
	}

	if (
		! isset( $_POST['_wpnonce'] )
		|| false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), CONFIRM_LIVE_NONCE_ACTION )
	) {
		refuse_not_allowed();
	}

	if ( ! is_non_production() ) {
		refuse_already_live();
	}

	reset_duplicate_site_url_lock();

	wp_safe_redirect( add_query_arg( CONFIRMED_QUERY_ARG, '1', admin_url() ) );
	exit;
}

/**
 * Show the success notice on the dashboard after a PIE admin confirms.
 *
 * @return void
 */
function render_confirmed_notice(): void {
	// Display only: the flag says which notice to show and changes nothing. The write it reports
	// was checked with a nonce in handle_confirm_live().
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $_GET[ CONFIRMED_QUERY_ARG ] ) || '1' !== $_GET[ CONFIRMED_QUERY_ARG ] ) {
		return;
	}

	if ( 'dashboard' !== get_current_screen()->id || ! can_confirm_live() ) {
		return;
	}

	$live_url = get_live_site_url();

	if ( ! is_non_production() ) {
		$message = sprintf(
			/* translators: %s: the URL saved as the live URL. */
			__( 'This site is now treated as live. %s is saved as the live URL, and the staging protections are off.', 'pie-custom-functions' ),
			$live_url
		);
	} else {
		$reason_text = get_environment_reason_text( get_environment_reason() );
		$name        = get_environment_copy( get_environment() )['name'];

		$message = '' === $reason_text
			? sprintf(
				/* translators: 1: the URL saved as the live URL, 2: the environment, staging or local. */
				__( '%1$s is saved as the live URL. This site is still treated as %2$s.', 'pie-custom-functions' ),
				$live_url,
				$name
			)
			: sprintf(
				/* translators: 1: the URL saved as the live URL, 2: the environment, staging or local, 3: why, e.g. "WP_ENVIRONMENT_TYPE is set to staging". */
				__( '%1$s is saved as the live URL. This site is still treated as %2$s, because %3$s.', 'pie-custom-functions' ),
				$live_url,
				$name,
				$reason_text
			);
	}

	printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html( $message ) );
}

/**
 * Let core remove the confirmed flag from the address bar, so a reload doesn't show the notice
 * again.
 *
 * @param string[] $args Query arguments core removes.
 * @return string[]
 */
function add_confirmed_query_arg( array $args ): array {
	$args[] = CONFIRMED_QUERY_ARG;

	return $args;
}
