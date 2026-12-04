<?php
/**
 * Environment detection: whether this site is production, a staging copy or a local copy.
 *
 * Functions and constants only. Including this file calls nothing (S103): the inputs are read on
 * the first call to get_environment() or get_environment_reason(), once per request. The label,
 * the confirmation screen and the protections in Units B to E call get_environment() and
 * is_non_production().
 *
 * @package pie-custom-functions
 */

namespace Pie\Environment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ENVIRONMENT_PRODUCTION = 'production';
const ENVIRONMENT_STAGING    = 'staging';
const ENVIRONMENT_LOCAL      = 'local';
const ENVIRONMENTS           = array( ENVIRONMENT_PRODUCTION, ENVIRONMENT_STAGING, ENVIRONMENT_LOCAL );

const REASON_URL      = 'url';
const REASON_ENV_TYPE = 'env_type';
const REASON_HOST     = 'host';

/**
 * The WP_ENVIRONMENT_TYPE values that decide the environment, and what each one makes it.
 * 'production' and any other value don't decide.
 */
const ENV_TYPE_ENVIRONMENTS = array(
	'staging'     => ENVIRONMENT_STAGING,
	'development' => ENVIRONMENT_LOCAL,
	'local'       => ENVIRONMENT_LOCAL,
);

const LOCAL_HOSTNAME      = 'localhost';
const LOCAL_HOST_SUFFIXES = array( '.local', '.test' );

/**
 * The marker get_duplicate_site_lock_key() inserts into the live URL it saves in pcf_siteurl, so
 * a search-and-replace on a clone doesn't rewrite it.
 *
 * The MU loader, pie-custom-functions-mu.php, writes the same value as its own literal in
 * get_duplicate_site_lock_key() and is_staging_site(), so it doesn't need this file to load. A
 * change here is made there too.
 */
const LIVE_URL_MARKER = '_[pcf_site_url]_';

/**
 * The live URL saved in pcf_siteurl, with the marker removed.
 *
 * The MU loader, pie-custom-functions-mu.php, writes pcf_siteurl (set_duplicate_site_url_lock()
 * and reset_duplicate_site_url_lock()); this reads it.
 *
 * @return string The live URL, or '' when pcf_siteurl isn't set.
 */
function get_live_site_url(): string {
	return str_replace( LIVE_URL_MARKER, '', get_option( 'pcf_siteurl', '' ) );
}

/**
 * Which local-type marker the URL's host matches: it ends in .local or .test, or is localhost.
 *
 * The host is lowercased first, so DEV.EXAMPLE.LOCAL and LOCALHOST match.
 *
 * @param string $site_url An absolute URL.
 * @return string '.local', '.test', 'localhost', or '' when the host isn't local-type or the URL
 *                has no host.
 */
function get_local_host_marker( string $site_url ): string {
	// parse_url() rather than wp_parse_url(), which only adds PHP < 5.4.7 support: this file's
	// pure functions call no WordPress function, so they can be tested without WordPress.
	$host = strtolower( (string) parse_url( $site_url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

	if ( '' === $host ) {
		return '';
	}

	foreach ( LOCAL_HOST_SUFFIXES as $suffix ) {
		if ( str_ends_with( $host, $suffix ) ) {
			return $suffix;
		}
	}

	if ( LOCAL_HOSTNAME === $host ) {
		return LOCAL_HOSTNAME;
	}

	return '';
}

/**
 * Decide the environment from its inputs. Pure: calls no WordPress function.
 *
 * The first check that matches decides, and `reason` names it:
 * 1. url: the live URL is set and differs from the site URL. Local if the site's host is
 *    local-type, else staging. `detail` is the live URL.
 * 2. env_type: WP_ENVIRONMENT_TYPE is staging (staging), or development or local (local).
 *    `detail` is the value.
 * 3. host: the site's host is localhost or ends in .local or .test (local). `detail` is the
 *    marker that matched.
 * Otherwise production, with an empty reason and detail.
 *
 * @param string      $site_url The siteurl option.
 * @param string      $live_url The saved live URL, without the marker; '' when none is saved.
 * @param string|null $env_type WP_ENVIRONMENT_TYPE when it is set explicitly, else null.
 * @return array{environment: string, reason: string, detail: string}
 */
function resolve_environment( string $site_url, string $live_url, ?string $env_type ): array {
	$local_host_marker = get_local_host_marker( $site_url );

	if ( '' !== $live_url && $live_url !== $site_url ) {
		return array(
			'environment' => '' === $local_host_marker ? ENVIRONMENT_STAGING : ENVIRONMENT_LOCAL,
			'reason'      => REASON_URL,
			'detail'      => $live_url,
		);
	}

	if ( null !== $env_type && array_key_exists( $env_type, ENV_TYPE_ENVIRONMENTS ) ) {
		return array(
			'environment' => ENV_TYPE_ENVIRONMENTS[ $env_type ],
			'reason'      => REASON_ENV_TYPE,
			'detail'      => $env_type,
		);
	}

	if ( '' !== $local_host_marker ) {
		return array(
			'environment' => ENVIRONMENT_LOCAL,
			'reason'      => REASON_HOST,
			'detail'      => $local_host_marker,
		);
	}

	return array(
		'environment' => ENVIRONMENT_PRODUCTION,
		'reason'      => '',
		'detail'      => '',
	);
}

/**
 * WP_ENVIRONMENT_TYPE when the site sets it, as a constant or an environment variable.
 *
 * Core's wp_get_environment_type() returns 'production' when nothing is set, which would hide
 * the difference between "not set" and "set to production".
 *
 * getenv() is checked with function_exists() first, as core does, because a host can disable it;
 * without it, only the constant counts.
 *
 * @return string|null The type as core reads it, or null when it isn't set.
 */
function get_explicit_environment_type(): ?string {
	$env_variable_set = function_exists( 'getenv' ) && false !== getenv( 'WP_ENVIRONMENT_TYPE' );

	if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) && ! $env_variable_set ) {
		return null;
	}

	return wp_get_environment_type();
}

/**
 * The detected environment, reason and detail, resolved on the first call of the request.
 *
 * @return array{environment: string, reason: string, detail: string}
 */
function get_resolved_environment(): array {
	static $resolved = null;

	if ( null === $resolved ) {
		$resolved = resolve_environment(
			get_option( 'siteurl' ),
			get_live_site_url(),
			get_explicit_environment_type()
		);
	}

	return $resolved;
}

/**
 * The environment this site runs as: the detected one, then filtered.
 *
 * @return string ENVIRONMENT_PRODUCTION, ENVIRONMENT_STAGING or ENVIRONMENT_LOCAL.
 */
function get_environment(): string {
	return filter_environment( get_resolved_environment() );
}

/**
 * The environment this site would run as once its URL is saved as the live URL: detected with
 * the live URL equal to the site URL, so the URL check can't decide, then filtered as
 * get_environment() filters it.
 *
 * @return array{environment: string, reason: string, detail: string} As
 *                                                                   filter_resolved_environment()
 *                                                                   returns it.
 */
function get_environment_once_live(): array {
	$site_url = get_option( 'siteurl' );

	return filter_resolved_environment(
		resolve_environment( $site_url, $site_url, get_explicit_environment_type() )
	);
}

/**
 * A detected environment, reason and detail with the environment filtered.
 *
 * When the filter changes the environment, no check decided it, so the reason and detail are ''.
 * Otherwise they are the detected ones.
 *
 * @param array{environment: string, reason: string, detail: string} $resolved The detected
 *                                                                           environment, reason
 *                                                                           and detail.
 * @return array{environment: string, reason: string, detail: string}
 */
function filter_resolved_environment( array $resolved ): array {
	$environment = filter_environment( $resolved );

	if ( $environment !== $resolved['environment'] ) {
		return array(
			'environment' => $environment,
			'reason'      => '',
			'detail'      => '',
		);
	}

	return $resolved;
}

/**
 * Apply the pie_hosting_companion_environment filter to a detected environment.
 *
 * @param array{environment: string, reason: string, detail: string} $resolved The detected
 *                                                                           environment, reason
 *                                                                           and detail.
 * @return string ENVIRONMENT_PRODUCTION, ENVIRONMENT_STAGING or ENVIRONMENT_LOCAL: the filtered
 *                value, or the detected one when the filter returns anything else.
 */
function filter_environment( array $resolved ): string {
	/**
	 * Filters the environment this site runs as.
	 *
	 * Also runs on the confirmation screen, with the environment the site would be detected as
	 * once its URL is saved as the live URL.
	 *
	 * @param string $environment The detected environment: 'production', 'staging' or 'local'.
	 * @param array  $resolved    The detected environment, reason and detail.
	 */
	$environment = apply_filters( 'pie_hosting_companion_environment', $resolved['environment'], $resolved );

	if ( ! in_array( $environment, ENVIRONMENTS, true ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The plugin logs with error_log() (STANDARDS.md, P15).
		error_log(
			sprintf(
				'[PIE Environment] pie_hosting_companion_environment returned %1$s; using "%2$s".',
				wp_json_encode( $environment ),
				$resolved['environment']
			)
		);
		return $resolved['environment'];
	}

	return $environment;
}

/**
 * Why the environment was detected: the check that decided, and its detail.
 *
 * Both are '' for a production site no check decided, and whenever the
 * pie_hosting_companion_environment filter changes the detected environment
 * (filter_resolved_environment()).
 *
 * @return array{reason: string, detail: string}
 */
function get_environment_reason(): array {
	$filtered = filter_resolved_environment( get_resolved_environment() );

	return array(
		'reason' => $filtered['reason'],
		'detail' => $filtered['detail'],
	);
}

/**
 * Whether this site runs as staging or local.
 *
 * @return bool
 */
function is_non_production(): bool {
	return ENVIRONMENT_PRODUCTION !== get_environment();
}

/**
 * The protections in force on this site, one line of text each. Units B to E add theirs.
 *
 * @return string[]
 */
function get_environment_protections(): array {
	/**
	 * Filters the protections listed in the environment label and on the confirmation screen.
	 *
	 * @param string[] $protections One line of text per protection.
	 */
	return apply_filters( 'pie_hosting_companion_environment_protections', array() );
}
