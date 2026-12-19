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
$border    = Quest_Profiles::border( $member_id );
$top_badges = 'explorer' === $role ? array() : Quest_Badges::showcase_badges( $member_id );
$warnings   = 'explorer' === $role ? array() : Quest_Badges::warnings( $member_id );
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
$cv_pdf    = Quest_Profiles::cv_pdf( $member_id );
$hobbies   = Quest_Profiles::hobbies( $member_id );
$diplomas  = Quest_Profiles::diplomas( $member_id );
$years     = Quest_Profiles::years_experience( $member_id );
$badge     = 'creator' === $role ? Quest_Availability::badge( $member_id ) : null;
$can_solo  = $is_owner && Quest_Solo::can_post( $member_id ); // "Post a Solo quest" in the header, tab bar, Feed and Quests tab.
$place     = implode( ', ', array_filter( array( $city, $country ) ) );

// The windows under the profile header, in order. The first one opens by default.
$windows = array();
if ( 'explorer' !== $role ) {
	$windows['overview'] = __( 'Overview', 'quest-core' );
}
$windows['about'] = __( 'About', 'quest-core' );
if ( 'explorer' !== $role ) {
	$windows['stats'] = __( 'Stats', 'quest-core' );
}
if ( is_user_logged_in() ) { // Feeds are for accounts only; visitors with no account don't see them.
	$windows['feed'] = __( 'Feed', 'quest-core' );
}
if ( 'explorer' !== $role && is_user_logged_in() ) {
	$windows['quests'] = __( 'Quests', 'quest-core' ); // One tab for all quests (was Quests + Manage); accounts only.
}
$audience = Quest_Audience::verified( $member_id );
if ( $audience || $is_owner ) { // Visitors only see a verified kit; the owner always gets the tab.
	$windows['audience'] = __( 'Audience', 'quest-core' );
}
if ( 'explorer' !== $role ) {
	$windows['resume'] = 'company' === $role ? __( 'Portfolio', 'quest-core' ) : __( 'Resume', 'quest-core' ); // Resume PDF (creators) + portfolio.
}
if ( 'creator' === $role ) {
	$windows['schedule'] = __( 'Schedule', 'quest-core' );
}
if ( $is_owner ) {
	$windows['finances'] = __( 'Finances', 'quest-core' ); // Private: only the owner ever gets this tab.
}

get_header();
?>
<div class="q-profile q-profile--<?php echo esc_attr( $layout ); ?> q-profile--<?php echo esc_attr( $role ); ?>" style="--q-profile-accent: <?php echo esc_attr( $accent ); ?>">

	<?php $notice = $is_owner ? Quest_Profiles::take_notice() : array(); ?>
	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>
	<?php if ( $is_owner && isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<p class="q-toast" role="status"><?php esc_html_e( 'Tutorial quest complete! This is your profile. Make it yours with Edit profile.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<header class="q-profile__head">
		<?php $bvideo = Quest_Profiles::banner_video( $member_id ); ?>
		<div class="q-profile__banner<?php echo $bvideo ? ' has-video' : ''; ?>" <?php echo $banner ? 'style="background-image:url(' . esc_url( $banner ) . ')"' : ''; ?>>
			<?php if ( $bvideo ) : // Looping, muted; fx.js pauses it off screen and for reduced motion. ?>
				<video class="q-profile__video" data-q-bvideo src="<?php echo esc_url( $bvideo ); ?>" autoplay muted loop playsinline preload="auto"<?php echo $banner ? ' poster="' . esc_url( $banner ) . '"' : ''; ?> aria-hidden="true" tabindex="-1"></video>
			<?php elseif ( ! $banner ) : // Default banner: a live night city drawn by theme JS (WebGL). The SVG city stays as the fallback. ?>
				<canvas class="q-sky" data-q-sky aria-hidden="true"></canvas>
			<?php endif; ?>
		</div>

		<div class="q-profile__id">
			<div class="q-profile__pic">
				<div class="q-avatar q-avatar--<?php echo esc_attr( $border ); ?>"<?php if ( 'plain' !== $border ) : ?> title="<?php /* translators: %s: rank */ echo esc_attr( sprintf( __( '%s rank', 'quest-core' ), Quest_Profiles::border_label( $border ) ) ); ?>"<?php endif; ?>>
					<?php if ( $avatar ) : ?>
						<img src="<?php echo esc_url( $avatar ); ?>" alt="">
					<?php else : ?>
						<span class="q-avatar__initial"><?php echo esc_html( mb_strtoupper( mb_substr( $member->display_name, 0, 1 ) ) ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( 'explorer' !== $role ) : ?>
					<?php /* translators: %d: level number */ ?>
					<span class="q-lvl q-lvl--tag"><span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Level %d', 'quest-core' ), $level ) ); ?></span><span aria-hidden="true"><?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( (string) $level ); ?></span></span>
				<?php endif; ?>
			</div>

			<div class="q-profile__names">
				<h1 class="q-profile__name"><?php echo esc_html( $member->display_name ); ?><?php echo 'company' === $role ? Quest_Companies::tick( $member_id, 26 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
				<?php
				// Under the name: the occupation, or the first specialty if no occupation is set. Companies: industry and city.
				if ( 'company' === $role ) {
					$company = Quest_Companies::details( $member_id );
					$job     = implode( ' · ', array_filter( array( $company['industry'], $company['city'] ) ) );
				} else {
					$job = $skills['occupation'] ? $skills['occupation']->name : ( $skills['specialties'] ? $skills['specialties'][0]->name : '' );
				}
				?>
				<?php if ( $job ) : ?>
					<p class="q-profile__headline q-profile__occupation"><?php echo esc_html( $job ); ?></p>
				<?php endif; ?>
				<div class="q-profile__meta">
					<span data-q-decode class="q-profile__title q-tier q-tier--<?php echo esc_attr( 'explorer' === $role ? 'plain' : Quest_Badges::title_tier( Quest_Badges::showcase_title_id( $member_id ) ) ); ?>"><?php echo esc_html( Quest_Profiles::title( $member_id ) ); ?></span>
					<?php if ( 'plain' !== $border ) : ?>
						<?php /* translators: %s: rank name, e.g. Gold */ ?>
						<span class="q-rankchip q-rankchip--<?php echo esc_attr( $border ); ?>"><?php echo esc_html( sprintf( __( '%s rank', 'quest-core' ), Quest_Profiles::border_label( $border ) ) ); ?></span>
					<?php endif; ?>
					<?php if ( $top_badges || $warnings ) : ?>
						<span class="q-hbadges">
							<?php foreach ( $top_badges as $bid ) : ?>
								<a class="q-hbadge" href="#stats"><?php echo Quest_Badges::art( $bid, 34 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
							<?php endforeach; ?>
							<?php foreach ( $warnings as $w ) : ?>
								<a class="q-hbadge q-hbadge--warn" href="#stats"><?php echo Quest_Badges::warning_art( $sees_stats ? $w : array_diff_key( $w, array( 'avg' => 1 ) ), 34 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
							<?php endforeach; ?>
						</span>
					<?php endif; ?>
				</div>
			</div>

			<div class="q-profile__actions">
				<?php if ( $badge ) : ?>
					<span class="q-status q-status--<?php echo esc_attr( $badge['key'] ); ?>"><?php echo esc_html( $badge['label'] ); ?></span>
				<?php endif; ?>
				<?php if ( $is_owner && Quest_Quests::can_write( $member_id ) ) : ?>
					<a class="q-btn q-btn--amber q-btn--post" href="<?php echo esc_url( Quest_Quests::new_url() ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'Post a Co-op quest', 'quest-core' ); ?></a>
				<?php endif; ?>
				<?php if ( $can_solo ) : ?>
					<button type="button" class="q-btn q-btn--amber q-btn--post" data-q-open-solo><span aria-hidden="true">+</span> <?php esc_html_e( 'Post a Solo quest', 'quest-core' ); ?></button>
				<?php endif; ?>
				<?php if ( $is_owner ) : ?>
					<a class="q-btn q-btn--ghost q-btn--lime" href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>"><?php esc_html_e( 'Edit profile', 'quest-core' ); ?></a>
					<a class="q-btn q-btn--ghost q-btn--viewas" href="<?php echo esc_url( Quest_Members::visitor_url( $member_id ) ); ?>" title="<?php esc_attr_e( 'See your profile as people who are not logged in see it', 'quest-core' ); ?>"><?php esc_html_e( 'View as visitor', 'quest-core' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( 'explorer' !== $role ) :
			$xp = Quest_Rewards::progress( $member_id );
			?>
			<div class="q-profile__xp">
				<div class="q-xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $xp['percent'] ); ?>" aria-label="<?php /* translators: %d: next level */ echo esc_attr( sprintf( __( 'Experience to level %d', 'quest-core' ), $xp['level'] + 1 ) ); ?>">
					<span class="q-xp__fill" style="inline-size: <?php echo esc_attr( (string) $xp['percent'] ); ?>%"></span>
				</div>
				<span class="q-profile__xpnum"><strong class="q-num"><?php echo esc_html( number_format_i18n( $xp['xp'] ) ); ?></strong> / <span class="q-num"><?php echo esc_html( number_format_i18n( $xp['to'] ) ); ?></span> XP</span>
				<span class="q-profile__xpnum q-profile__xpnum--next"><?php /* translators: 1: XP still needed, 2: next level */ printf( esc_html__( '%1$s XP to level %2$d', 'quest-core' ), '<span class="q-num">' . esc_html( number_format_i18n( $xp['need'] ) ) . '</span>', (int) $xp['level'] + 1 ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( 'explorer' !== $role && is_user_logged_in() && class_exists( 'Quest_Quests' ) ) :
			// Quest totals under the XP bar: the same quests the Quests tab lists for this viewer.
			$q_tot = Quest_Quests::profile_totals( Quest_Quests::profile_quests( $member_id, $is_owner ) );
			$q_tot_items = array(
				'open'   => __( 'Open quests', 'quest-core' ),
				'soon'   => __( 'Due in 7 days', 'quest-core' ),
				'review' => __( 'Awaiting review', 'quest-core' ),
				'done'   => __( 'Completed', 'quest-core' ),
			);
			?>
			<dl class="q-record q-mg__sum q-profile__quests" aria-label="<?php esc_attr_e( 'Quests', 'quest-core' ); ?>">
				<?php foreach ( $q_tot_items as $k => $label ) : ?>
					<div class="q-stat q-record__item<?php echo 'soon' === $k ? ' q-mg__sum--soon' : ''; ?>"><dt class="q-stat__label"><?php echo esc_html( $label ); ?></dt><dd><a class="q-num" href="#quests" data-q-count="<?php echo esc_attr( (string) $q_tot[ $k ] ); ?>"><?php echo esc_html( number_format_i18n( $q_tot[ $k ] ) ); ?></a></dd></div>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>

		<?php if ( 'explorer' !== $role && ( $sees_stats || $is_owner ) ) :
			// Track record: real counters from Quest_Rewards plus the overall rating. Companies see these first when hiring.
			$record  = Quest_Rewards::counters( $member_id, $role );
			$stat_list = Quest_Rewards::stats( $member_id, $role );
			$overall   = Quest_Rewards::overall( $stat_list );
			?>
			<dl class="q-record" aria-label="<?php esc_attr_e( 'Track record', 'quest-core' ); ?>">
				<div class="q-stat q-record__item q-record__item--overall">
					<dt class="q-stat__label"><?php esc_html_e( 'Overall rating', 'quest-core' ); ?></dt>
					<dd class="q-stat__value"><?php if ( null === $overall ) : ?>—<?php else : ?><span class="q-num" data-q-count="<?php echo esc_attr( (string) $overall ); ?>"><?php echo esc_html( number_format_i18n( $overall ) ); ?></span><small>/100</small><?php endif; ?></dd>
				</div>
				<?php foreach ( array_slice( $record, 0, 2, true ) as $label => $value ) : ?>
					<div class="q-stat q-record__item">
						<dt class="q-stat__label"><?php echo esc_html( $label ); ?></dt>
						<dd class="q-stat__value"><span class="q-num" data-q-count="<?php echo esc_attr( (string) (int) $value ); ?>"><?php echo esc_html( number_format_i18n( (int) $value ) ); ?></span></dd>
					</div>
				<?php endforeach; ?>
				<div class="q-stat q-record__item q-record__item--stats">
					<dt class="q-stat__label"><?php esc_html_e( 'Stats', 'quest-core' ); ?> <small>/20</small></dt>
					<dd>
						<ul class="q-minis">
							<?php foreach ( $stat_list as $s_key => $s ) : ?>
								<li title="<?php echo esc_attr( $s['label'] ); ?>"><span><?php echo esc_html( $s['label'] ); ?></span><b><?php echo $s['count'] > 0 ? esc_html( number_format_i18n( $s['avg'], 1 ) ) : '—'; ?></b></li>
							<?php endforeach; ?>
						</ul>
					</dd>
				</div>
			</dl>
		<?php endif; ?>
	</header>

	<div class="q-dock" data-q-dock>
	<div class="q-dock__mini" aria-hidden="true">
		<span class="q-dock__pic q-dock__pic--<?php echo esc_attr( $border ); ?>"><?php if ( $avatar ) : ?><img src="<?php echo esc_url( $avatar ); ?>" alt="" width="38" height="38"><?php else : ?><?php echo esc_html( mb_strtoupper( mb_substr( $member->display_name, 0, 1 ) ) ); ?><?php endif; ?></span>
		<span class="q-dock__who"><b><?php echo esc_html( $member->display_name ); ?></b><?php if ( 'explorer' !== $role ) : ?><span><?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( (string) $level ); ?><?php if ( 'plain' !== $border ) : ?> · <?php echo esc_html( Quest_Profiles::border_label( $border ) ); ?><?php endif; ?></span><?php endif; ?></span>
	</div>
	<nav class="q-tabs q-ptabs" role="tablist" aria-label="<?php esc_attr_e( 'Profile sections', 'quest-core' ); ?>">
		<?php foreach ( $windows as $key => $label ) : ?>
			<a class="q-tabs__tab<?php echo 'finances' === $key ? ' q-tabs__tab--private' : ''; ?>" href="#<?php echo esc_attr( $key ); ?>" role="tab" data-tab="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?><?php if ( 'finances' === $key ) : ?> <span class="q-private" title="<?php esc_attr_e( 'Only you can see this', 'quest-core' ); ?>" aria-hidden="true">🔒</span><?php endif; ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( $can_solo ) : ?>
		<button type="button" class="q-btn q-btn--amber q-dock__act q-dock__post" data-q-open-solo tabindex="-1"><span aria-hidden="true">+</span> <?php esc_html_e( 'Solo quest', 'quest-core' ); ?></button>
	<?php endif; ?>
	<?php if ( $is_owner && ! $can_solo ) : // Creators get "+ Solo quest" here instead: the bar has room for one button. ?>
		<a class="q-btn q-dock__act" href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>" tabindex="-1"><?php esc_html_e( 'Edit profile', 'quest-core' ); ?></a>
	<?php endif; ?>
	<span class="q-dock__prog" aria-hidden="true"></span>
	</div>

	<?php if ( isset( $windows['overview'] ) ) : ?>
	<!-- Overview window -->
	<section id="overview" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Overview', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/' . ( 'company' === $role ? 'overview-company.php' : 'overview.php' ); ?>
		</div>
	</section>

	<?php endif; ?>

	<!-- About window -->
	<section id="about" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'About', 'quest-core' ); ?></h2></header>
		<div class="q-window__body q-window__body--grid">
			<?php $q_has_contact = (bool) array_filter( Quest_Profiles::contact( $member_id ) ); ?>
			<?php if ( $bio || $q_has_contact ) : ?>
				<section class="q-panel q-panel--wide">
					<h3 class="q-panel__title"><?php echo 'company' === $role ? esc_html__( 'About us', 'quest-core' ) : esc_html__( 'About me', 'quest-core' ); ?></h3>
					<?php if ( $bio ) : ?><div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( $bio ) ) ); ?></div><?php endif; ?>
					<?php include QUEST_CORE_DIR . 'templates/partials/contact.php'; ?>
				</section>
			<?php endif; ?>

			<section class="q-panel">
				<h3 class="q-panel__title"><?php esc_html_e( 'At a glance', 'quest-core' ); ?></h3>
				<dl class="q-facts q-facts--list">
					<?php if ( null !== $years ) : ?>
						<dt><?php esc_html_e( 'Experience', 'quest-core' ); ?></dt>
						<dd><?php /* translators: %d: number of years */ echo esc_html( sprintf( _n( '%d year', '%d years', $years, 'quest-core' ), $years ) ); ?></dd>
					<?php endif; ?>
					<?php if ( $place ) : ?><dt><?php esc_html_e( 'Based in', 'quest-core' ); ?></dt><dd><?php echo esc_html( $place ); ?></dd><?php endif; ?>
					<?php if ( $langs ) : ?><dt><?php esc_html_e( 'Languages', 'quest-core' ); ?></dt><dd><?php echo esc_html( implode( ', ', $langs ) ); ?></dd><?php endif; ?>
					<?php if ( 'company' === $role ) :
						$website  = (string) get_user_meta( $member_id, 'quest_company_website', true );
						$industry = (string) get_user_meta( $member_id, 'quest_company_industry', true );
						$size     = Quest_Accounts::company_sizes()[ (string) get_user_meta( $member_id, 'quest_company_size', true ) ] ?? '';
						?>
						<?php if ( $industry ) : ?><dt><?php esc_html_e( 'Industry', 'quest-core' ); ?></dt><dd><?php echo esc_html( $industry ); ?></dd><?php endif; ?>
						<?php if ( $size ) : ?><dt><?php esc_html_e( 'Team size', 'quest-core' ); ?></dt><dd><?php echo esc_html( $size ); ?></dd><?php endif; ?>
						<?php $founded = Quest_Companies::details( $member_id )['founded']; ?>
						<?php if ( $founded ) : ?><dt><?php esc_html_e( 'Founded', 'quest-core' ); ?></dt><dd class="q-num"><?php echo esc_html( (string) $founded ); ?></dd><?php endif; ?>
						<?php if ( $website ) : ?><dt><?php esc_html_e( 'Website', 'quest-core' ); ?></dt><dd><a href="<?php echo esc_url( $website ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( wp_parse_url( $website, PHP_URL_HOST ) ?: preg_replace( '#^[a-z]+://#i', '', $website ) ); ?></a></dd><?php endif; ?>
					<?php endif; ?>
				</dl>
				<?php if ( $links ) : ?>
					<ul class="q-links">
						<?php foreach ( $links as $link ) : ?>
							<li><a href="<?php echo esc_url( $link['url'] ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>

			<?php if ( $skills['occupation'] || $skills['specialties'] ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Specialties', 'quest-core' ); ?></h3>
					<div class="q-tags">
						<?php if ( $skills['occupation'] ) : ?><span class="q-tag q-tag--strong"><?php echo esc_html( $skills['occupation']->name ); ?></span><?php endif; ?>
						<?php foreach ( $skills['specialties'] as $term ) : ?>
							<span class="q-tag"><?php echo esc_html( $term->name ); ?></span>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php $hires = 'company' === $role ? Quest_Companies::hires( $member_id ) : array(); ?>
			<?php if ( $hires ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'We hire for', 'quest-core' ); ?></h3>
					<div class="q-tags">
						<?php foreach ( $hires as $term ) : ?><span class="q-tag"><?php echo esc_html( $term->name ); ?></span><?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( $diplomas ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Diplomas', 'quest-core' ); ?></h3>
					<ul class="q-diplomas">
						<?php foreach ( $diplomas as $row ) : ?>
							<li>
								<strong><?php echo esc_html( $row['title'] ); ?></strong>
								<?php if ( $row['school'] || $row['year'] ) : ?>
									<span class="q-muted q-small"><?php echo esc_html( implode( ' · ', array_filter( array( $row['school'], $row['year'] ) ) ) ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( $hobbies ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Hobbies', 'quest-core' ); ?></h3>
					<div class="q-tags">
						<?php foreach ( $hobbies as $hobby ) : ?>
							<span class="q-tag q-tag--quiet"><?php echo esc_html( $hobby ); ?></span>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( 'explorer' === $role ) : ?>
				<p class="q-muted"><?php esc_html_e( 'Explorer · follows creators and discovers great work.', 'quest-core' ); ?></p>
			<?php endif; ?>
			<?php if ( $is_owner && 'creator' === $role && ! $diplomas && ! $hobbies && null === $years ) : ?>
				<p class="q-muted"><?php esc_html_e( 'Add your diplomas, hobbies and years of experience from Edit profile, About tab.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( isset( $windows['stats'] ) ) : ?>
	<!-- Stats window -->
	<section id="stats" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Stats', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/stats.php'; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['feed'] ) ) : ?>
	<!-- Feed window -->
	<section id="feed" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Feed', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/feed.php'; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['quests'] ) ) : ?>
	<!-- Quests window: the creator's quest log -->
	<section id="quests" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Quests', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/quests.php'; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['audience'] ) ) : ?>
	<!-- Audience window: the verified UGC media kit -->
	<section id="audience" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Audience', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/audience.php'; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['resume'] ) ) : ?>
	<!-- CV window -->
	<section id="resume" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar">
			<h2 data-q-split><?php echo esc_html( $windows['resume'] ); ?></h2>
			<?php if ( $cv_pdf ) : ?>
				<div class="q-window__tools">
					<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Profiles::cv_url( $member_id ) ); ?>"><?php esc_html_e( 'Full page', 'quest-core' ); ?></a>
					<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( wp_get_attachment_url( $cv_pdf ) ); ?>" download><?php esc_html_e( 'Download', 'quest-core' ); ?></a>
				</div>
			<?php endif; ?>
		</header>
		<div class="q-window__body">
			<?php if ( 'creator' === $role ) : ?>
			<section class="q-panel q-resume__file">
				<h3 class="q-panel__title"><?php esc_html_e( 'Resume', 'quest-core' ); ?></h3>
			<?php if ( $cv_pdf ) : ?>
				<div class="q-pdf q-pdf--preview" data-pdf="<?php echo esc_url( wp_get_attachment_url( $cv_pdf ) ); ?>" data-pdf-pages="2" data-pdf-error="<?php esc_attr_e( 'This resume could not be shown here. Use Download instead.', 'quest-core' ); ?>">
					<p class="q-muted q-pdf__status"><?php esc_html_e( 'Loading resume…', 'quest-core' ); ?></p>
				</div>
				<p class="q-pdf__more"><a class="q-btn" href="<?php echo esc_url( Quest_Profiles::cv_url( $member_id ) ); ?>"><?php esc_html_e( 'Read the full resume', 'quest-core' ); ?></a></p>
			<?php else : ?>
				<p class="q-muted"><?php echo $is_owner ? esc_html__( 'No resume yet. Upload a PDF from Edit profile, Resume tab.', 'quest-core' ) : esc_html__( 'No resume uploaded yet.', 'quest-core' ); ?></p>
			<?php endif; ?>
			</section>
			<?php endif; ?>

			<!-- Portfolio (was its own tab) -->
			<section class="q-panel q-resume__portfolio">
				<h3 class="q-panel__title"><?php esc_html_e( 'Portfolio', 'quest-core' ); ?></h3>
				<?php
				$featured = (string) get_user_meta( $member_id, 'quest_portfolio_site', true );
				if ( $featured ) :
					$site      = Quest_Site_Preview::get( $featured );
					$site_size = 'big';
					include QUEST_CORE_DIR . 'templates/partials/site.php';
				endif;
				?>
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
									<?php elseif ( $link ) :
										$site      = Quest_Site_Preview::get( $link );
										$site_size = 'card';
										include QUEST_CORE_DIR . 'templates/partials/site.php';
									endif; ?>
								</div>
								<h4 class="q-piece__title"><?php echo esc_html( get_the_title( $item ) ); ?></h4>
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
				<?php elseif ( ! $featured ) : ?>
					<p class="q-muted"><?php echo $is_owner ? esc_html__( 'Your portfolio is empty. Add your best work from Edit profile, Resume tab.', 'quest-core' ) : esc_html__( 'Nothing here yet.', 'quest-core' ); ?></p>
				<?php endif; ?>
			</section>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['schedule'] ) ) : ?>
	<!-- Schedule window -->
	<section id="schedule" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Schedule', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php if ( $badge ) : ?>
				<p><span class="q-status q-status--<?php echo esc_attr( $badge['key'] ); ?>"><?php echo esc_html( $badge['label'] ); ?></span></p>
			<?php endif; ?>
			<?php if ( $is_owner ) :
				$nonce_field = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">';
				$weekly      = Quest_Availability::weekly( $member_id );
				?>
				<form method="post" class="q-workdays">
					<span class="q-workdays__label"><?php esc_html_e( 'Usual work days', 'quest-core' ); ?></span>
					<div class="q-chips">
						<?php
						$start = (int) get_option( 'start_of_week', 1 );
						for ( $w = 0; $w < 7; $w++ ) :
							$day = ( $w + $start ) % 7;
							?>
							<label class="q-chip">
								<input type="checkbox" name="days[]" value="<?php echo esc_attr( (string) $day ); ?>" <?php checked( in_array( $day, $weekly, true ) ); ?>>
								<span><?php echo esc_html( $GLOBALS['wp_locale']->get_weekday_abbrev( $GLOBALS['wp_locale']->get_weekday( $day ) ) ); ?></span>
							</label>
						<?php endfor; ?>
					</div>
					<?php echo $nonce_field( 'profile_availability' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<button class="q-btn q-btn--small" type="submit" data-unsaved="<?php esc_attr_e( 'Save work days', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save', 'quest-core' ); ?></button>
				</form>
				<p class="q-muted q-small"><?php esc_html_e( 'Click any day to change it or leave a note.', 'quest-core' ); ?></p>
			<?php endif; ?>

			<?php $editable = $is_owner; include QUEST_CORE_DIR . 'templates/partials/calendar.php'; ?>

			<?php if ( $is_owner ) : ?>
				<div class="q-daypanel" data-daypanel hidden>
					<form method="post" class="q-daypanel__card" role="dialog" aria-modal="true" aria-labelledby="q-daypanel-title">
						<header class="q-daypanel__head">
							<h3 id="q-daypanel-title" data-daypanel-title></h3>
							<button type="button" class="q-daypanel__close" data-daypanel-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
						</header>
						<input type="hidden" name="from" data-daypanel-from>

						<fieldset class="q-daypanel__choices">
							<legend class="q-field__label"><?php esc_html_e( 'On this day I am', 'quest-core' ); ?></legend>
							<label class="q-daychoice q-daychoice--available"><input type="radio" name="status" value="available"> <span><?php esc_html_e( 'Available', 'quest-core' ); ?></span></label>
							<label class="q-daychoice q-daychoice--unavailable"><input type="radio" name="status" value="unavailable"> <span><?php esc_html_e( 'Unavailable', 'quest-core' ); ?></span></label>
							<label class="q-daychoice q-daychoice--reset"><input type="radio" name="status" value="reset"> <span><?php esc_html_e( 'Follow my usual work days', 'quest-core' ); ?></span></label>
						</fieldset>

						<label class="q-field">
							<span class="q-field__label"><?php esc_html_e( 'Until (optional, to change several days at once)', 'quest-core' ); ?></span>
							<input type="date" name="to" data-daypanel-to>
						</label>

						<label class="q-field">
							<span class="q-field__label"><?php esc_html_e( 'Note', 'quest-core' ); ?></span>
							<textarea name="note" rows="2" maxlength="190" data-daypanel-note placeholder="<?php esc_attr_e( 'e.g. Travelling, half day, mornings only…', 'quest-core' ); ?>"></textarea>
						</label>
						<label class="q-check"><input type="checkbox" name="note_public" value="1" data-daypanel-public> <span><?php esc_html_e( 'Show this note to visitors', 'quest-core' ); ?></span></label>

						<?php echo $nonce_field( 'availability_day' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<div class="q-daypanel__actions">
							<button type="button" class="q-btn q-btn--ghost" data-daypanel-close><?php esc_html_e( 'Cancel', 'quest-core' ); ?></button>
							<button type="submit" class="q-btn"><?php esc_html_e( 'Save day', 'quest-core' ); ?></button>
						</div>
					</form>
				</div>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( isset( $windows['finances'] ) ) : ?>
	<!-- Finances window: private to the owner -->
	<section id="finances" class="q-window q-tabpanel" role="tabpanel">
		<header class="q-window__bar"><h2 data-q-split><?php esc_html_e( 'Finances', 'quest-core' ); ?></h2></header>
		<div class="q-window__body">
			<?php include QUEST_CORE_DIR . 'templates/partials/finances.php'; ?>
		</div>
	</section>
	<?php endif; ?>
	<?php include QUEST_CORE_DIR . 'templates/partials/levelup.php'; ?>
	<?php if ( $can_solo ) : ?>
		<?php include QUEST_CORE_DIR . 'templates/partials/solo-form.php'; ?>
	<?php endif; ?>
</div>
<?php
get_footer();
