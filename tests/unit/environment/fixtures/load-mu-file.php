<?php
/**
 * Child process for LockWithoutEnvironmentFileTest: loads the real MU loader with the
 * pie/environment.php constants not defined, then prints what the lock functions do as JSON on a
 * line starting with RESULT:.
 *
 * Not a test and not part of the plugin. It runs in its own PHP process because the unit
 * bootstrap has already loaded pie/environment.php (and so defined its constants) in the test's
 * process, and a constant can't be undefined.
 *
 * Usage: php load-mu-file.php <autoload.php> <pie-custom-functions-mu.php> <stub|absent>
 *
 * - stub:   pie/environment.php and pie/environment-label.php exist but define nothing.
 * - absent: those two files don't exist.
 *
 * @package pie-custom-functions
 */

// A throwaway folder in the system temp directory, and no warnings printed for a missing include.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DevelopmentFunctions, WordPress.PHP.IniSet, WordPress.Security.EscapeOutput

namespace PIE\CustomFunctions\Tests\Environment;

use Brain\Monkey;
use Brain\Monkey\Functions;

list( , $autoload, $mu_file, $mode ) = $argv;

ini_set( 'display_errors', '0' );

require_once $autoload;
define( 'ABSPATH', '/tmp/wordpress/' );

// A folder of one-line copies of the pie/ files, so the loader's includes load nothing, except
// that the two environment files are left out or left empty, as the mode says.
$plugin_dir = sys_get_temp_dir() . '/pie-mu-noenv-' . uniqid( '', true ) . '/';
mkdir( $plugin_dir . 'pie', 0777, true );
foreach ( glob( dirname( $mu_file ) . '/pie/*.php' ) as $file ) {
	if ( in_array( basename( $file ), array( 'environment.php', 'environment-label.php' ), true ) && 'absent' === $mode ) {
		continue;
	}
	file_put_contents( $plugin_dir . 'pie/' . basename( $file ), "<?php\n" );
}

$options = array( 'siteurl' => 'http://example.com' );

Monkey\setUp();
Functions\when( '__' )->returnArg();
Functions\when( 'plugin_dir_path' )->justReturn( $plugin_dir );
Functions\when( 'Pie\Utilities\pie_hide_plugin' )->justReturn( null );
Functions\when( 'get_users' )->justReturn( array() );
Functions\when( 'wp_list_pluck' )->justReturn( array() );
Functions\when( 'get_site_url' )->justReturn( 'http://example.com' );
Functions\when( 'get_option' )->alias(
	static function ( $name, $default_value = false ) use ( &$options ) {
		return array_key_exists( $name, $options ) ? $options[ $name ] : $default_value;
	}
);
Functions\when( 'add_option' )->alias(
	static function ( $name, $value ) use ( &$options ) {
		// As core's add_option() (wp-includes/option.php): false, and no write, when the option exists.
		if ( array_key_exists( $name, $options ) ) {
			return false;
		}
		$options[ $name ] = $value;
		return true;
	}
);
Functions\when( 'update_option' )->alias(
	static function ( $name, $value ) use ( &$options ) {
		$options[ $name ] = $value;
		return true;
	}
);

$result = array( 'loaded' => false );

try {
	require_once $mu_file;

	$result['loaded']        = true;
	$result['marker_const']  = defined( 'Pie\Environment\LIVE_URL_MARKER' );
	$result['saved_at_load'] = $options['pcf_siteurl'] ?? null;

	unset( $options['pcf_siteurl'] );
	\Pie\CustomFunctionsMUPlugin\set_duplicate_site_url_lock();
	$result['saved_by_set'] = $options['pcf_siteurl'] ?? null;
	$result['key_default']  = \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key();
	$result['key_url']      = \Pie\CustomFunctionsMUPlugin\get_duplicate_site_lock_key( 'https://example.com' );
	$result['staging_same'] = \Pie\CustomFunctionsMUPlugin\is_staging_site();

	$options['pcf_siteurl']  = 'https://li_[pcf_site_url]_ve.example.org';
	$result['staging_clone'] = \Pie\CustomFunctionsMUPlugin\is_staging_site();

	\Pie\CustomFunctionsMUPlugin\reset_duplicate_site_url_lock();
	$result['saved_by_reset'] = $options['pcf_siteurl'];
	$result['staging_after']  = \Pie\CustomFunctionsMUPlugin\is_staging_site();
} catch ( \Throwable $e ) {
	$result['error'] = get_class( $e ) . ': ' . $e->getMessage();
}

foreach ( glob( $plugin_dir . 'pie/*' ) as $file ) {
	unlink( $file );
}
rmdir( $plugin_dir . 'pie' );
rmdir( $plugin_dir );

echo 'RESULT:' . json_encode( $result ) . "\n";
