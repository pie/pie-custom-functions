<?php
/**
 * Plugin Name: PIE test: environment harness
 * Description: For tests/functional/06-staging-detection/ on a LOCAL site only. Copied into wp-content/mu-plugins/ for a run and deleted afterwards.
 *
 * The local site's host ends in .local, so Unit A's detection always makes it a local site. This
 * stands in for the other kinds of site through the plugin's own filters (BRIEF.md, Decisions).
 * With neither option set it changes nothing.
 *
 * Option pie_test_environment_harness:
 * - "staging": the environment is staging.
 * - "development": the environment is development.
 * - "production": the environment is production.
 * - "url-only": staging while siteurl differs from pcf_siteurl (marker removed), production
 *   otherwise. That is a site whose host isn't local-type and that has no WP_ENVIRONMENT_TYPE.
 *
 * Option pie_test_environment_protection: a string added to the protections list, as Units B
 * to E add theirs.
 *
 * @package pie-custom-functions
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'pie_hosting_companion_environment',
	static function ( $environment ) {
		$mode = (string) get_option( 'pie_test_environment_harness', '' );
		if ( 'staging' === $mode || 'development' === $mode || 'production' === $mode ) {
			return $mode;
		}
		if ( 'url-only' === $mode ) {
			$live_url = str_replace( '_[pcf_site_url]_', '', (string) get_option( 'pcf_siteurl', '' ) );
			return ( '' !== $live_url && get_option( 'siteurl' ) !== $live_url ) ? 'staging' : 'production';
		}
		return $environment;
	},
	999
);

add_filter(
	'pie_hosting_companion_environment_protections',
	static function ( $protections ) {
		$protection = (string) get_option( 'pie_test_environment_protection', '' );
		if ( '' !== $protection ) {
			$protections   = (array) $protections;
			$protections[] = $protection;
		}
		return $protections;
	}
);
