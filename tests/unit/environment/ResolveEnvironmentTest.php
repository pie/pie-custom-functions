<?php
/**
 * Unit A: resolve_environment() decides production, staging or local from the site URL, the
 * saved live URL and an explicit WP_ENVIRONMENT_TYPE. The first check that matches decides, in
 * the brief's order: url, env_type, host.
 *
 * Expected values from .claude/handoff/BRIEF.md (Decisions, "Detection order"; Definition of
 * done, item 1), never from running the code.
 *
 * @package pie-custom-functions
 */

namespace PIE\CustomFunctions\Tests\Environment;

use PHPUnit\Framework\Attributes\DataProvider;
use PIE\CustomFunctions\Tests\TestCase;

use function Pie\Environment\get_local_host_marker;
use function Pie\Environment\resolve_environment;

/**
 * Tests for resolve_environment( string $site_url, string $live_url, ?string $env_type ): array.
 */
final class ResolveEnvironmentTest extends TestCase {

	/**
	 * Sites that aren't production: site URL, live URL, env_type, then the expected environment,
	 * reason and detail.
	 *
	 * @return array<string, array{string, string, ?string, string, string, string}>
	 */
	public static function non_production_cases(): array {
		return array(
			// 1. url: the live URL is set and differs. Local if the site's own host is local-type.
			'URL differs on a normal host: staging, by URL, detail the live URL' => array( 'https://staging.example.com', 'https://example.com', null, 'staging', 'url', 'https://example.com' ),
			'URL differs on a .local host: local, by URL'  => array( 'http://example.local', 'https://example.com', null, 'local', 'url', 'https://example.com' ),
			'URL differs on a .test host: local, by URL'   => array( 'http://example.test', 'https://example.com', null, 'local', 'url', 'https://example.com' ),
			'URL differs on localhost with a port: local, by URL' => array( 'http://localhost:10003', 'https://example.com', null, 'local', 'url', 'https://example.com' ),
			'URL differs with env_type production: the clone wins, staging' => array( 'https://staging.example.com', 'https://example.com', 'production', 'staging', 'url', 'https://example.com' ),
			'URL differs with env_type staging: the URL decides first' => array( 'https://staging.example.com', 'https://example.com', 'staging', 'staging', 'url', 'https://example.com' ),
			'URL differs with env_type development on a normal host: staging' => array( 'https://staging.example.com', 'https://example.com', 'development', 'staging', 'url', 'https://example.com' ),
			'URL differs with env_type staging on a .local host: local' => array( 'http://example.local', 'https://example.com', 'staging', 'local', 'url', 'https://example.com' ),
			'A .local live URL on a normal site host: the site host decides' => array( 'https://example.com', 'http://example.local', null, 'staging', 'url', 'http://example.local' ),
			'http to https on the same domain is a URL change' => array( 'https://example.com', 'http://example.com', null, 'staging', 'url', 'http://example.com' ),
			'A trailing slash is a URL change (strict comparison)' => array( 'https://example.com/', 'https://example.com', null, 'staging', 'url', 'https://example.com' ),

			// 2. env_type: staging, development or local decide; detail is the value.
			'URL matches, env_type staging: staging, by env_type' => array( 'https://example.com', 'https://example.com', 'staging', 'staging', 'env_type', 'staging' ),
			'URL matches, env_type development: local, by env_type' => array( 'https://example.com', 'https://example.com', 'development', 'local', 'env_type', 'development' ),
			'URL matches, env_type local: local, by env_type' => array( 'https://example.com', 'https://example.com', 'local', 'local', 'env_type', 'local' ),
			'No live URL, env_type staging: staging, by env_type' => array( 'https://example.com', '', 'staging', 'staging', 'env_type', 'staging' ),
			'URL matches on a .local host, env_type staging: env_type first' => array( 'http://example.local', 'http://example.local', 'staging', 'staging', 'env_type', 'staging' ),
			'URL matches on a .test host, env_type development: env_type' => array( 'http://example.test', 'http://example.test', 'development', 'local', 'env_type', 'development' ),

			// 3. host: localhost, or ending in .local or .test; detail names which.
			'URL matches, no env_type, .test host: local, by host' => array( 'http://example.test', 'http://example.test', null, 'local', 'host', '.test' ),
			'URL matches, no env_type, .local host: local, by host' => array( 'http://example.local', 'http://example.local', null, 'local', 'host', '.local' ),
			'URL matches, no env_type, localhost: local, by host' => array( 'http://localhost', 'http://localhost', null, 'local', 'host', 'localhost' ),
			'localhost with a port and a path: local, by host' => array( 'http://localhost:8080/wp', 'http://localhost:8080/wp', null, 'local', 'host', 'localhost' ),
			'A subdomain of a .local host: local, by host' => array( 'https://shop.example.local/', 'https://shop.example.local/', null, 'local', 'host', '.local' ),
			'env_type production does not decide: the .local host does' => array( 'http://example.local', 'http://example.local', 'production', 'local', 'host', '.local' ),
			'An unknown env_type does not decide: the .local host does' => array( 'http://example.local', 'http://example.local', 'qa', 'local', 'host', '.local' ),
			'No live URL on a .local host: local, by host' => array( 'http://example.local', '', null, 'local', 'host', '.local' ),

			// 3, continued: host names are case-insensitive, so the marker is the lowercase one.
			'An uppercase .LOCAL host: local, by host, lowercase marker' => array( 'https://DEV.EXAMPLE.LOCAL', 'https://DEV.EXAMPLE.LOCAL', null, 'local', 'host', '.local' ),
			'An uppercase .TEST host: local, by host, lowercase marker' => array( 'http://Example.TEST', 'http://Example.TEST', null, 'local', 'host', '.test' ),
			'An uppercase LOCALHOST: local, by host, lowercase marker' => array( 'https://LOCALHOST', 'https://LOCALHOST', null, 'local', 'host', 'localhost' ),
			'A mixed-case Localhost with a port: local, by host' => array( 'http://Localhost:8080/wp', 'http://Localhost:8080/wp', null, 'local', 'host', 'localhost' ),
			'URL differs on an uppercase .LOCAL host: local, by URL' => array( 'https://DEV.EXAMPLE.LOCAL', 'https://example.com', null, 'local', 'url', 'https://example.com' ),
		);
	}

	/**
	 * Production sites: site URL, live URL, env_type.
	 *
	 * @return array<string, array{string, string, ?string}>
	 */
	public static function production_cases(): array {
		return array(
			'Empty live URL on a normal host with no env_type' => array( 'https://example.com', '', null ),
			'URL matches, env_type production'      => array( 'https://example.com', 'https://example.com', 'production' ),
			'URL matches, no env_type, normal host' => array( 'https://example.com', 'https://example.com', null ),
			'URL matches, an unknown env_type'      => array( 'https://example.com', 'https://example.com', 'qa' ),
			'URL matches, an empty env_type'        => array( 'https://example.com', 'https://example.com', '' ),
			'A host that starts with local. is not local-type' => array( 'https://local.example.com', 'https://local.example.com', null ),
			'A host ending in test without the dot' => array( 'https://mytest.com', 'https://mytest.com', null ),
			'A host with .local in the middle'      => array( 'https://example.local.com', 'https://example.local.com', null ),
			'.local in the path, not the host'      => array( 'https://example.com/site.local', 'https://example.com/site.local', null ),
			'.test in the path, not the host'       => array( 'https://example.com/a.test', 'https://example.com/a.test', null ),
		);
	}

	#[DataProvider( 'non_production_cases' )]
	public function test_a_non_production_site_is_detected_by_the_first_check_that_matches(
		string $site_url,
		string $live_url,
		?string $env_type,
		string $environment,
		string $reason,
		string $detail
	): void {
		$result = resolve_environment( $site_url, $live_url, $env_type );

		$this->assertSame(
			array(
				'detail'      => $detail,
				'environment' => $environment,
				'reason'      => $reason,
			),
			$this->sorted( $result )
		);
	}

	#[DataProvider( 'production_cases' )]
	public function test_a_site_no_check_matches_is_production_with_no_reason(
		string $site_url,
		string $live_url,
		?string $env_type
	): void {
		$result = resolve_environment( $site_url, $live_url, $env_type );

		// Production has no reason and no detail (BRIEF.md; Anna's answer to Tess's escalation 3,
		// 2026-11-30: the detail is '').
		$this->assertSame( array( 'detail', 'environment', 'reason' ), array_keys( $this->sorted( $result ) ) );
		$this->assertSame( 'production', $result['environment'] );
		$this->assertSame( '', $result['reason'] );
		$this->assertSame( '', $result['detail'] );
	}

	/**
	 * Sites before and after a PIE admin confirms: the site URL, the saved live URL, env_type,
	 * then the environment before, the environment after and the reason after. Confirming makes
	 * the live URL the site's own, so the URL check can no longer decide; whatever else decides
	 * still does (BRIEF.md, Amendments, 2026-11-30: the note shows whenever the site will still
	 * be non-production after confirming).
	 *
	 * @return array<string, array{string, string, ?string, string, string, string}>
	 */
	public static function confirming_cases(): array {
		return array(
			'A clone on a normal host: staging, then production'                     => array( 'https://staging.example.com', 'https://example.com', null, 'staging', 'production', '' ),
			'A clone with env_type production: staging, then production'             => array( 'https://staging.example.com', 'https://example.com', 'production', 'staging', 'production', '' ),
			'A clone with env_type local: staging by URL, then local by env_type'    => array( 'https://staging.example.com', 'https://example.com', 'local', 'staging', 'local', 'env_type' ),
			'A clone with env_type staging: staging by URL, then by env_type'        => array( 'https://staging.example.com', 'https://example.com', 'staging', 'staging', 'staging', 'env_type' ),
			'A clone on a .local host: local by URL, then local by host'             => array( 'http://example.local', 'https://example.com', null, 'local', 'local', 'host' ),
			'A clone on a .local host with env_type development: then by env_type'   => array( 'http://example.local', 'https://example.com', 'development', 'local', 'local', 'env_type' ),
			'A clone on localhost: local by URL, then local by host'                 => array( 'http://localhost:10003', 'https://example.com', null, 'local', 'local', 'host' ),
		);
	}

	#[DataProvider( 'confirming_cases' )]
	public function test_after_confirming_the_url_no_longer_decides_but_any_other_reason_still_does(
		string $site_url,
		string $live_url,
		?string $env_type,
		string $before,
		string $after,
		string $after_reason
	): void {
		$this->assertSame( $before, resolve_environment( $site_url, $live_url, $env_type )['environment'], 'Before confirming.' );

		// Confirming saves the site's own URL as the live URL (BRIEF.md, Decisions, "Re-baseline").
		$result = resolve_environment( $site_url, $site_url, $env_type );

		$this->assertSame( $after, $result['environment'], 'After confirming.' );
		$this->assertSame( $after_reason, $result['reason'] );
	}

	/**
	 * URLs and the marker get_local_host_marker() gives: the lowercase marker whatever the case
	 * the host is written in, and '' when the host isn't local-type or the URL has no host.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function marker_cases(): array {
		return array(
			'A .local host'                      => array( 'http://example.local', '.local' ),
			'A .test host'                       => array( 'http://example.test', '.test' ),
			'localhost'                          => array( 'http://localhost', 'localhost' ),
			'localhost with a port and a path'   => array( 'http://localhost:8080/wp', 'localhost' ),
			'An uppercase .LOCAL host'           => array( 'https://DEV.EXAMPLE.LOCAL', '.local' ),
			'An uppercase .TEST host'            => array( 'https://DEV.EXAMPLE.TEST', '.test' ),
			'An uppercase LOCALHOST'             => array( 'https://LOCALHOST', 'localhost' ),
			'A mixed-case Localhost with a port' => array( 'http://Localhost:10003', 'localhost' ),
			'A normal host'                      => array( 'https://example.com', '' ),
			'An uppercase normal host'           => array( 'https://EXAMPLE.COM', '' ),
			'A host that only contains local'    => array( 'https://local.example.com', '' ),
			'Text that is not a URL'             => array( 'not a url', '' ),
			'An empty string'                    => array( '', '' ),
			'A relative path, no host'           => array( '/wp-admin/', '' ),
			'A scheme with no host'              => array( 'http://', '' ),
		);
	}

	#[DataProvider( 'marker_cases' )]
	public function test_the_local_host_marker_is_lowercase_and_empty_when_there_is_no_local_host( string $site_url, string $expected ): void {
		$deprecations = array();

		// Passing a null host on to a string function is a PHP 8.1 deprecation: none may be raised.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( int $errno, string $errstr ) use ( &$deprecations ): bool {
				$deprecations[] = $errstr;
				return true;
			},
			E_DEPRECATED
		);

		try {
			$marker = get_local_host_marker( $site_url );
		} finally {
			restore_error_handler();
		}

		$this->assertSame( $expected, $marker );
		$this->assertSame( array(), $deprecations, 'No PHP deprecation for this URL.' );
	}

	/**
	 * A URL with no host is production, the same as any other site no check matches.
	 */
	public function test_a_site_url_with_no_host_is_production(): void {
		foreach ( array( 'not a url', '' ) as $site_url ) {
			$result = resolve_environment( $site_url, $site_url, null );

			$this->assertSame( 'production', $result['environment'], "Site URL '{$site_url}'." );
			$this->assertSame( '', $result['reason'] );
			$this->assertSame( '', $result['detail'] );
		}
	}

	/**
	 * The result with its keys in order, so a comparison checks the keys and values, not the
	 * order the code built them in.
	 *
	 * @param array $result What resolve_environment() returned.
	 * @return array
	 */
	private function sorted( array $result ): array {
		ksort( $result );
		return $result;
	}
}
