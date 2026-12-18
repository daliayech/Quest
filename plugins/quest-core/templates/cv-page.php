<?php
/**
 * Full-page CV: /u/{name}/cv. Quest reads the creator's PDF and shows every page.
 * A theme can override this file with quest/cv.php.
 */

defined( 'ABSPATH' ) || exit;

$member    = Quest_Profiles::viewed_member();
$member_id = $member->ID;
$cv_pdf    = Quest_Profiles::cv_pdf( $member_id );
$pdf_url   = wp_get_attachment_url( $cv_pdf );
$avatar    = Quest_Profiles::image_url( $member_id, 'quest_avatar', 'thumbnail' );
$accent    = Quest_Profiles::accent( $member_id );

get_header();
?>
<div class="q-cvpage" style="--q-profile-accent: <?php echo esc_attr( $accent ); ?>">
	<header class="q-cvpage__bar">
		<a class="q-cvpage__who" href="<?php echo esc_url( Quest_Profiles::profile_url( $member_id ) ); ?>">
			<?php if ( $avatar ) : ?><img src="<?php echo esc_url( $avatar ); ?>" alt=""><?php endif; ?>
			<span>
				<strong><?php echo esc_html( $member->display_name ); ?></strong>
				<span class="q-muted q-small"><?php esc_html_e( 'Resume', 'quest-core' ); ?></span>
			</span>
		</a>
		<div class="q-cvpage__tools">
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Profiles::profile_url( $member_id ) . '#resume' ); ?>"><?php esc_html_e( 'Back to profile', 'quest-core' ); ?></a>
			<a class="q-btn" href="<?php echo esc_url( $pdf_url ); ?>" download><?php esc_html_e( 'Download PDF', 'quest-core' ); ?></a>
		</div>
	</header>

	<div class="q-pdf q-pdf--full" data-pdf="<?php echo esc_url( $pdf_url ); ?>" data-pdf-pages="0" data-pdf-error="<?php esc_attr_e( 'This resume could not be shown here. Use Download PDF instead.', 'quest-core' ); ?>">
		<p class="q-muted q-pdf__status"><?php esc_html_e( 'Reading the resume…', 'quest-core' ); ?></p>
	</div>
</div>
<?php
get_footer();
