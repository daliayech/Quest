<?php
/**
 * Public profile page: /u/{name}.
 * A theme can override this file with quest/profile.php.
 */

defined( 'ABSPATH' ) || exit;

$member    = Quest_Profiles::viewed_member();
$member_id = $member->ID;
$role      = Quest_Accounts::role_of( $member_id );
$level     = Quest_Profiles::level( $member_id );
$tier      = Quest_Profiles::tier( $level );
$layout    = Quest_Profiles::layout( $member_id );
$accent    = Quest_Profiles::accent( $member_id );
$avatar    = Quest_Profiles::image_url( $member_id, 'quest_avatar', 'medium' );
$banner    = Quest_Profiles::image_url( $member_id, 'quest_banner', 'full' );
$headline  = (string) get_user_meta( $member_id, 'quest_headline', true );
$bio       = (string) get_user_meta( $member_id, 'description', true );
$city      = (string) get_user_meta( $member_id, 'quest_city', true );
$country   = (string) get_user_meta( $member_id, 'quest_country', true );
$langs     = array_intersect_key( Quest_Accounts::languages(), array_flip( (array) get_user_meta( $member_id, 'quest_languages', true ) ) );
$skills    = Quest_Profiles::specialties( $member_id );
$links     = Quest_Profiles::links( $member_id );
$is_owner  = Quest_Profiles::is_owner( $member_id );
$sees_stats = Quest_Profiles::viewer_sees_stats();
$items     = 'explorer' === $role ? array() : Quest_Portfolio::items( $member_id );
$cv        = Quest_Profiles::cv( $member_id );
$cv_pdf    = (int) get_user_meta( $member_id, 'quest_cv_pdf', true );
$badge     = 'creator' === $role ? Quest_Availability::badge( $member_id ) : null;
$place     = implode( ', ', array_filter( array( $city, $country ) ) );

get_header();
?>
<div class="q-profile q-profile--<?php echo esc_attr( $layout ); ?> q-profile--<?php echo esc_attr( $role ); ?>" style="--q-profile-accent: <?php echo esc_attr( $accent ); ?>">

	<?php if ( $is_owner && isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<p class="q-toast" role="status"><?php esc_html_e( 'Tutorial quest complete! This is your profile. Make it yours with Edit profile.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<header class="q-profile__head">
		<div class="q-profile__banner" <?php echo $banner ? 'style="background-image:url(' . esc_url( $banner ) . ')"' : ''; ?>></div>

		<div class="q-profile__id">
			<div class="q-avatar q-avatar--<?php echo esc_attr( $tier ); ?>" title="<?php echo esc_attr( Quest_Profiles::tier_label( $tier ) ); ?>">
				<?php if ( $avatar ) : ?>
					<img src="<?php echo esc_url( $avatar ); ?>" alt="">
				<?php else : ?>
					<span class="q-avatar__initial"><?php echo esc_html( mb_strtoupper( mb_substr( $member->display_name, 0, 1 ) ) ); ?></span>
				<?php endif; ?>
				<?php if ( 'explorer' !== $role ) : ?>
					<span class="q-avatar__level"><?php echo esc_html( $level ); ?></span>
				<?php endif; ?>
			</div>

			<div class="q-profile__names">
				<h1 class="q-profile__name"><?php echo esc_html( $member->display_name ); ?></h1>
				<p class="q-profile__title"><?php echo esc_html( Quest_Profiles::title( $member_id ) ); ?></p>
				<?php if ( $skills['occupation'] ) : ?>
					<p class="q-profile__occupation"><?php echo esc_html( $skills['occupation']->name ); ?></p>
				<?php endif; ?>
				<?php if ( $headline ) : ?>
					<p class="q-profile__headline"><?php echo esc_html( $headline ); ?></p>
				<?php endif; ?>
			</div>

			<div class="q-profile__actions">
				<?php if ( $badge ) : ?>
					<span class="q-status q-status--<?php echo esc_attr( $badge['key'] ); ?>"><?php echo esc_html( $badge['label'] ); ?></span>
				<?php endif; ?>
				<?php if ( $is_owner ) : ?>
					<a class="q-btn" href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>"><?php esc_html_e( 'Edit profile', 'quest-core' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<div class="q-profile__body">
		<aside class="q-profile__side">
			<?php if ( 'explorer' !== $role ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'Level', 'quest-core' ); ?></h2>
					<?php if ( $sees_stats ) : ?>
						<p class="q-level"><?php /* translators: %d: level number */ echo esc_html( sprintf( __( 'Level %d', 'quest-core' ), $level ) ); ?> · <?php echo esc_html( Quest_Profiles::tier_label( $tier ) ); ?></p>
						<div class="q-xp" aria-hidden="true"><span class="q-xp__fill" style="inline-size: 0%"></span></div>
						<p class="q-muted q-small"><?php esc_html_e( 'Stats and XP appear after the first Co-op quest.', 'quest-core' ); ?></p>
					<?php else : ?>
						<p class="q-muted q-small"><?php esc_html_e( 'Join as a Creator or Company to see levels and stats.', 'quest-core' ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( $bio || $place || $langs || $links ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'About', 'quest-core' ); ?></h2>
					<?php if ( $bio ) : ?>
						<div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( $bio ) ) ); ?></div>
					<?php endif; ?>
					<ul class="q-facts">
						<?php if ( $place ) : ?><li><?php echo esc_html( $place ); ?></li><?php endif; ?>
						<?php if ( $langs ) : ?><li><?php echo esc_html( implode( ', ', $langs ) ); ?></li><?php endif; ?>
						<?php if ( 'company' === $role ) :
							$website = (string) get_user_meta( $member_id, 'quest_company_website', true );
							$industry = (string) get_user_meta( $member_id, 'quest_company_industry', true );
							$size = Quest_Accounts::company_sizes()[ (string) get_user_meta( $member_id, 'quest_company_size', true ) ] ?? '';
							?>
							<?php if ( $industry ) : ?><li><?php echo esc_html( $industry ); ?></li><?php endif; ?>
							<?php if ( $size ) : ?><li><?php echo esc_html( $size ); ?></li><?php endif; ?>
							<?php if ( $website ) : ?><li><a href="<?php echo esc_url( $website ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( wp_parse_url( $website, PHP_URL_HOST ) ); ?></a></li><?php endif; ?>
						<?php endif; ?>
					</ul>
					<?php if ( $links ) : ?>
						<ul class="q-links">
							<?php foreach ( $links as $link ) : ?>
								<li><a href="<?php echo esc_url( $link['url'] ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $link['label'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( $skills['specialties'] ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'Specialties', 'quest-core' ); ?></h2>
					<div class="q-tags">
						<?php foreach ( $skills['specialties'] as $term ) : ?>
							<span class="q-tag"><?php echo esc_html( $term->name ); ?></span>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( 'creator' === $role ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'Availability', 'quest-core' ); ?></h2>
					<?php include QUEST_CORE_DIR . 'templates/partials/calendar.php'; ?>
				</section>
			<?php endif; ?>
		</aside>

		<div class="q-profile__main">
			<?php if ( 'explorer' !== $role ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'Quest log', 'quest-core' ); ?></h2>
					<p class="q-muted"><?php esc_html_e( 'No quests completed yet.', 'quest-core' ); ?></p>
				</section>

				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'Portfolio', 'quest-core' ); ?></h2>
					<?php if ( $items ) : ?>
						<div class="q-grid">
							<?php foreach ( $items as $item ) :
								$video   = (string) get_post_meta( $item->ID, 'quest_video', true );
								$link    = (string) get_post_meta( $item->ID, 'quest_link', true );
								$outside = (bool) get_post_meta( $item->ID, 'quest_outside', true );
								$embed   = $video ? wp_oembed_get( $video ) : '';
								?>
								<article class="q-piece">
									<div class="q-piece__media">
										<?php if ( has_post_thumbnail( $item ) ) : ?>
											<?php echo get_the_post_thumbnail( $item, 'large', array( 'loading' => 'lazy' ) ); ?>
										<?php elseif ( $embed ) : ?>
											<?php echo $embed; // phpcs:ignore WordPress.Security.EscapeOutput -- oEmbed HTML from allowed providers. ?>
										<?php elseif ( $video ) : ?>
											<a href="<?php echo esc_url( $video ); ?>" target="_blank" rel="nofollow noopener"><?php esc_html_e( 'Watch video', 'quest-core' ); ?></a>
										<?php endif; ?>
									</div>
									<h3 class="q-piece__title"><?php echo esc_html( get_the_title( $item ) ); ?></h3>
									<?php if ( $outside ) : ?>
										<span class="q-tag q-tag--quiet"><?php esc_html_e( 'Outside Quest', 'quest-core' ); ?></span>
									<?php endif; ?>
									<?php if ( $item->post_content ) : ?>
										<p class="q-muted q-small"><?php echo esc_html( wp_trim_words( $item->post_content, 30 ) ); ?></p>
									<?php endif; ?>
									<?php if ( $link ) : ?>
										<a class="q-small" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="nofollow noopener"><?php esc_html_e( 'View project', 'quest-core' ); ?></a>
									<?php endif; ?>
								</article>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<p class="q-muted"><?php echo $is_owner ? esc_html__( 'Your portfolio is empty. Add your best work from Edit profile.', 'quest-core' ) : esc_html__( 'Nothing here yet.', 'quest-core' ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( 'creator' === $role && ( $cv['experience'] || $cv['education'] || $cv_pdf ) ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'CV', 'quest-core' ); ?></h2>
					<?php foreach ( array( 'experience' => __( 'Experience', 'quest-core' ), 'education' => __( 'Education', 'quest-core' ) ) as $key => $heading ) : ?>
						<?php if ( $cv[ $key ] ) : ?>
							<h3 class="q-cv__heading"><?php echo esc_html( $heading ); ?></h3>
							<ol class="q-cv">
								<?php foreach ( $cv[ $key ] as $row ) : ?>
									<li>
										<strong><?php echo esc_html( $row['title'] ); ?></strong>
										<?php if ( $row['org'] ) : ?> · <?php echo esc_html( $row['org'] ); ?><?php endif; ?>
										<?php if ( $row['from'] || $row['to'] ) : ?>
											<span class="q-muted q-small"><?php echo esc_html( trim( $row['from'] . ' – ' . $row['to'], ' –' ) ); ?></span>
										<?php endif; ?>
										<?php if ( $row['text'] ) : ?><p class="q-small"><?php echo esc_html( $row['text'] ); ?></p><?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ( $cv_pdf ) : ?>
						<a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_get_attachment_url( $cv_pdf ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Download CV (PDF)', 'quest-core' ); ?></a>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( 'explorer' === $role ) : ?>
				<section class="q-panel">
					<p class="q-muted"><?php esc_html_e( 'Explorer · follows creators and discovers great work.', 'quest-core' ); ?></p>
				</section>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php
get_footer();
