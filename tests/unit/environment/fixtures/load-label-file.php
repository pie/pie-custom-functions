<?php
/**
 * Child process for LabelWithoutEnvironmentFileTest: loads pie/environment-label.php with
 * pie/environment.php NOT loaded (no Pie\Environment\* functions defined), runs every callback
 * the file registered for the label, and prints what happened as JSON on a line starting with
 * RESULT:.
 *
 * Not a test and not part of the plugin. It runs in its own PHP process because the unit
 * bootstrap has already loaded pie/environment.php in the test's process, and a function can't be
 * undefined.
 *
 * Usage: php load-label-file.php <autoload.php> <pie/environment-label.php>
 *
 * @package pie-custom-functions
 */

// A throwaway script: it stubs WordPress with plain functions and prints its result.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DevelopmentFunctions, WordPress.PHP.IniSet, WordPress.Security.EscapeOutput, WordPress.NamingConventions, Squiz.Commenting, Generic.CodeAnalysis.UnusedFunctionParameter, WordPress.WP.I18n, WordPress.Security.NonceVerification

list( , $autoload, $label_file ) = $argv;

ini_set( 'display_errors', '0' );

require_once $autoload;
define( 'ABSPATH', '/tmp/wordpress/' );

$GLOBALS['hooks']     = array();
$GLOBALS['admin_bar'] = array();

// Hook registration is recorded, never run by WordPress.
function add_action( $hook, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
	return true;
}
function add_filter( $hook, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
	return true;
}
function has_action( $hook ) {
	return ! empty( $GLOBALS['hooks'][ $hook ] );
}

// What a label callback could reasonably call on a request that shows the admin bar, with a
// PIE admin logged in. None of these is a Pie\Environment function.
function is_admin_bar_showing() {
	return true;
}
function is_admin() {
	return false;
}
function is_user_logged_in() {
	return true;
}
function current_user_can( $capability ) {
	return true;
}
function get_current_user_id() {
	return 1;
}
function wp_get_current_user() {
	return (object) array(
		'ID'         => 1,
		'user_login' => 'pie',
		'roles'      => array( 'administrator' ),
	);
}
function get_option( $name, $default_value = false ) {
	return 'siteurl' === $name ? 'http://example.com' : $default_value;
}
function get_site_url() {
	return 'http://example.com';
}
function home_url() {
	return 'http://example.com';
}
function admin_url( $path = '' ) {
	return 'http://example.com/wp-admin/' . $path;
}
function plugin_dir_url( $file = '' ) {
	return 'http://example.com/wp-content/mu-plugins/';
}
function plugin_dir_path( $file = '' ) {
	return '/tmp/wordpress/wp-content/mu-plugins/';
}
function plugins_url( $path = '', $plugin = '' ) {
	return 'http://example.com/wp-content/mu-plugins/' . $path;
}
function apply_filters( $hook, $value = null ) {
	return $value;
}
function do_action( $hook ) {}
function did_action( $hook ) {
	return 1;
}
function wp_enqueue_style( ...$args ) {}
function wp_register_style( ...$args ) {}
function wp_add_inline_style( ...$args ) {}
function wp_nonce_url( $url ) {
	return $url;
}
function add_query_arg( ...$args ) {
	return 'http://example.com/?x=1';
}
function __( $text ) {
	return $text;
}
function esc_html__( $text ) {
	return $text;
}
function esc_attr__( $text ) {
	return $text;
}
function esc_html( $text ) {
	return $text;
}
function esc_attr( $text ) {
	return $text;
}
function esc_url( $text ) {
	return $text;
}
function wp_kses_post( $text ) {
	return $text;
}
function wp_strip_all_tags( $text ) {
	return $text;
}

/**
 * Stands in for WP_Admin_Bar: records the nodes added.
 */
$admin_bar_stub = new class() {
	public function add_node( $args ) {
		$GLOBALS['admin_bar'][] = $args;
	}
	public function add_menu( $args ) {
		$GLOBALS['admin_bar'][] = $args;
	}
	public function add_group( $args ) {
		$GLOBALS['admin_bar'][] = $args;
	}
	public function get_node( $id ) {
		return null;
	}
};

$result = array(
	'loaded'                => false,
	'environment_defined'   => function_exists( 'Pie\Environment\get_environment' ),
	'registered'            => array(),
	'ran'                   => array(),
	'errors'                => array(),
	'admin_bar_nodes_added' => 0,
);

try {
	require_once $label_file;
	$result['loaded'] = true;
} catch ( \Throwable $e ) {
	$result['errors'][] = 'include: ' . get_class( $e ) . ': ' . $e->getMessage();
}

// Every hook the file registered is recorded. The ones that put the label on the page (the
// admin bar node and the stylesheet) are run, the way WordPress runs them on a request that
// shows the admin bar. admin_post_* (the confirmation form) and the rest are not run.
foreach ( $GLOBALS['hooks'] as $hook => $callbacks ) {
	$result['registered'][] = $hook;
	if ( 'admin_bar_menu' !== $hook && false === strpos( $hook, 'enqueue' ) && false === strpos( $hook, 'admin_bar' ) ) {
		continue;
	}
	foreach ( $callbacks as $callback ) {
		if ( ! is_callable( $callback ) ) {
			$result['errors'][] = $hook . ': registered callback is not callable';
			continue;
		}
		try {
			call_user_func( $callback, $admin_bar_stub );
			$result['ran'][] = $hook;
		} catch ( \Throwable $e ) {
			$result['errors'][] = $hook . ': ' . get_class( $e ) . ': ' . $e->getMessage();
		}
	}
}

$result['admin_bar_nodes_added'] = count( $GLOBALS['admin_bar'] );

echo 'RESULT:' . json_encode( $result ) . "\n";
