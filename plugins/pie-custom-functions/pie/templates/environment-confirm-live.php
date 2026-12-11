<?php
/**
 * The "Treat this site as the live site?" confirmation screen.
 *
 * Loaded by Pie\Environment\render_confirm_live_page(), which sets:
 *
 * @var bool     $unconfirmed_live     Whether the site runs as production with a live URL that
 *                                     hasn't been confirmed (saved by an older version).
 * @var string   $environment_name     The environment in a sentence: staging, development or
 *                                     local; '' on an unconfirmed live site.
 * @var string   $reason_text          Why it was detected, from get_environment_reason_text(); ''
 *                                     when no check decided, and on an unconfirmed live site.
 * @var bool     $decided_by_url       Whether the URL check decided.
 * @var bool     $stays_non_production Whether the site will still be staging, development or
 *                                     local after confirming.
 * @var string   $once_live_name       The environment after confirming, in a sentence: staging,
 *                                     development or local; '' when it will be production.
 * @var string   $once_live_reason     Why it will still be staging, development or local after
 *                                     confirming, from get_environment_reason_text(); '' when no
 *                                     check decides (the pie_hosting_companion_environment
 *                                     filter).
 * @var string   $once_live_env_type   The value of WP_ENVIRONMENT_TYPE when it decides the
 *                                     environment after confirming; '' when another check, or
 *                                     none, decides.
 * @var string   $live_url             The saved live URL.
 * @var string   $site_url             This site's URL (the siteurl option).
 * @var string[] $protections          The protections in force.
 * @var string   $cancel_url           Where Cancel goes.
 *
 * @package pie-custom-functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$allowed_html = array( 'strong' => array() );

if ( $unconfirmed_live ) {
	$intro = __( "This site's live address was saved by an older version of Hosting Companion and hasn't been confirmed yet.", 'pie-custom-functions' );
} elseif ( $decided_by_url ) {
	$intro = sprintf(
		/* translators: %s: the environment: staging, development or local. */
		__( 'Hosting Companion thinks this is a <strong>%s</strong> site because its URL has changed from the one it first saw.', 'pie-custom-functions' ),
		esc_html( $environment_name )
	);
} elseif ( '' === $reason_text ) {
	$intro = sprintf(
		/* translators: %s: the environment: staging, development or local. */
		__( 'Hosting Companion thinks this is a <strong>%s</strong> site.', 'pie-custom-functions' ),
		esc_html( $environment_name )
	);
} else {
	$intro = sprintf(
		/* translators: 1: the environment: staging, development or local, 2: why, e.g. "WP_ENVIRONMENT_TYPE is set to staging". */
		__( 'Hosting Companion thinks this is a <strong>%1$s</strong> site because %2$s.', 'pie-custom-functions' ),
		esc_html( $environment_name ),
		esc_html( $reason_text )
	);
}
?>
<div class="wrap pie-environment-confirm-screen">
	<h1><?php esc_html_e( 'Treat this site as the live site?', 'pie-custom-functions' ); ?></h1>

	<div class="pie-environment-confirm">
		<p><?php echo wp_kses( $intro, $allowed_html ); ?></p>

		<table class="pie-environment-confirm-urls">
			<tr>
				<th scope="row"><?php esc_html_e( 'Saved live URL', 'pie-custom-functions' ); ?></th>
				<td><?php echo esc_html( $live_url ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( "This site's URL", 'pie-custom-functions' ); ?></th>
				<td><strong><?php echo esc_html( $site_url ); ?></strong></td>
			</tr>
		</table>

		<?php if ( array() === $protections ) : ?>
			<p><?php esc_html_e( 'If this really is the live site (for example it moved to https or a new domain), confirm below. No protections are on.', 'pie-custom-functions' ); ?></p>
		<?php else : ?>
			<?php if ( $stays_non_production ) : ?>
				<p><?php esc_html_e( 'If this really is the live site (for example it moved to https or a new domain), confirm below. These protections stay on:', 'pie-custom-functions' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'If this really is the live site (for example it moved to https or a new domain), confirm below. These protections will stop straight away:', 'pie-custom-functions' ); ?></p>
			<?php endif; ?>
			<ul class="pie-environment-confirm-protections">
				<?php foreach ( $protections as $protection ) : ?>
					<li><span class="pie-environment-tick" aria-hidden="true">&#10003;</span><span><?php echo esc_html( $protection ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p>
			<?php
			echo wp_kses(
				__( "<strong>Don't do this on a staging, development or local copy:</strong> it would start sending real emails and taking real payments.", 'pie-custom-functions' ),
				$allowed_html
			);
			?>
		</p>

		<?php if ( $stays_non_production ) : ?>
			<p>
				<?php
				if ( '' !== $once_live_env_type ) {
					$still_note = sprintf(
						/* translators: 1: the environment: staging, development or local, 2: the value of WP_ENVIRONMENT_TYPE. */
						__( "Confirming registers this site's URL as the live URL, but the site will still be identified as <strong>%1\$s</strong> because WP_ENVIRONMENT_TYPE is set to %2\$s in wp-config.php. If this is the live site, update WP_ENVIRONMENT_TYPE to production.", 'pie-custom-functions' ),
						esc_html( $once_live_name ),
						esc_html( $once_live_env_type )
					);
				} elseif ( '' === $once_live_reason ) {
					$still_note = sprintf(
						/* translators: %s: the environment: staging, development or local. */
						__( "Confirming registers this site's URL as the live URL, but the site will still be identified as <strong>%s</strong>.", 'pie-custom-functions' ),
						esc_html( $once_live_name )
					);
				} else {
					$still_note = sprintf(
						/* translators: 1: the environment: staging, development or local, 2: why, e.g. "the site address ends in .local or is localhost". */
						__( "Confirming registers this site's URL as the live URL, but the site will still be identified as <strong>%1\$s</strong> because %2\$s.", 'pie-custom-functions' ),
						esc_html( $once_live_name ),
						esc_html( $once_live_reason )
					);
				}

				echo wp_kses( $still_note, $allowed_html );
				?>
			</p>
		<?php endif; ?>

		<form class="pie-environment-confirm-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pie_environment_confirm_live">
			<?php wp_nonce_field( \Pie\Environment\CONFIRM_LIVE_NONCE_ACTION ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, this is the live site', 'pie-custom-functions' ); ?></button>
			<a class="pie-environment-confirm-cancel" href="<?php echo esc_url( $cancel_url ); ?>"><?php esc_html_e( 'Cancel', 'pie-custom-functions' ); ?></a>
		</form>
	</div>
</div>
