<?php
/**
 * Quest board: open Co-op quests that are recruiting. /quests/
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$f = array(
	'q'        => mb_substr( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ), 0, 60 ),
	'category' => absint( $_GET['category'] ?? 0 ),
	'size'     => sanitize_key( wp_unslash( $_GET['size'] ?? '' ) ),
	'snipe'    => empty( $_GET['snipe'] ) ? 0 : 1,
);
$page = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$res    = Quest_Quests::board( $f, $page );
$uid    = get_current_user_id();
$sizes  = Quest_Quests::sizes();
$cats   = Quest_Quests::categories();
$filter = array_filter( $f );

get_header();
?>
<div class="q-board">
	<header class="q-board__head">
		<div>
			<h1><?php esc_html_e( 'Quest board', 'quest-core' ); ?></h1>
			<p class="q-muted"><?php echo esc_html( sprintf( /* translators: %d: bonus percent */ __( 'Co-op quests from companies, looking for creators now. Snipe an open role to claim it: a won snipe earns %d%% more XP.', 'quest-core' ), Quest_Trades::snipe_bonus() ) ); ?></p>
		</div>
		<?php if ( Quest_Quests::can_write( $uid ) ) : ?>
			<a class="q-btn q-btn--amber" href="<?php echo esc_url( Quest_Quests::new_url() ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'Post a Co-op quest', 'quest-core' ); ?></a>
		<?php endif; ?>
	</header>

	<form class="q-board__filters" method="get" action="<?php echo esc_url( Quest_Quests::board_url() ); ?>">
		<label class="q-field q-board__q"><span class="screen-reader-text"><?php esc_html_e( 'Search quests', 'quest-core' ); ?></span>
			<input type="search" name="q" value="<?php echo esc_attr( $f['q'] ); ?>" placeholder="<?php esc_attr_e( 'Search quests…', 'quest-core' ); ?>"></label>
		<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'Category', 'quest-core' ); ?></span>
			<select name="category">
				<option value=""><?php esc_html_e( 'All categories', 'quest-core' ); ?></option>
				<?php foreach ( $cats as $cat ) : ?><option value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php selected( $f['category'], $cat->term_id ); ?>><?php echo esc_html( $cat->name ); ?></option><?php endforeach; ?>
			</select></label>
		<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'Size', 'quest-core' ); ?></span>
			<select name="size">
				<option value=""><?php esc_html_e( 'Any size', 'quest-core' ); ?></option>
				<?php foreach ( $sizes as $key => $s ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['size'], $key ); ?>><?php echo esc_html( $s['label'] ); ?></option><?php endforeach; ?>
			</select></label>
		<label class="q-check q-board__snipe"><input type="checkbox" name="snipe" value="1" <?php checked( $f['snipe'], 1 ); ?>> <span><?php esc_html_e( 'Roles open to snipe', 'quest-core' ); ?></span></label>
		<button class="q-btn" type="submit"><?php esc_html_e( 'Filter', 'quest-core' ); ?></button>
		<?php if ( $filter ) : ?><a class="q-small" href="<?php echo esc_url( Quest_Quests::board_url() ); ?>"><?php esc_html_e( 'Clear', 'quest-core' ); ?></a><?php endif; ?>
	</form>

	<p class="q-muted" role="status">
		<?php /* translators: %s: number of quests */ echo esc_html( sprintf( _n( '%s open quest', '%s open quests', $res['total'], 'quest-core' ), number_format_i18n( $res['total'] ) ) ); ?>
	</p>

	<?php if ( $res['posts'] ) : ?>
		<ul class="q-qcards">
			<?php foreach ( $res['posts'] as $p ) :
				$qid     = $p->ID;
				$company = Quest_Quests::company( $qid );
				$budget  = Quest_Quests::budget( $qid );
				$size    = Quest_Quests::size( $budget );
				$roles   = Quest_Quests::roles( $qid );
				$open_r  = array_filter( $roles, fn( $r ) => 'open' === $r['status'] );
				$cat     = Quest_Quests::category( $qid );
				$days    = Quest_Quests::days_left( $qid );
				$logo    = Quest_Profiles::image_url( $company, 'quest_avatar', 'thumbnail' );
				?>
				<li>
					<a class="q-panel q-qcard q-qcard--<?php echo esc_attr( $size ); ?>" href="<?php echo esc_url( Quest_Quests::url( $qid ) ); ?>">
						<span class="q-qcard__top">
							<span class="q-qcard__size"><?php echo esc_html( $sizes[ $size ]['label'] ); ?></span>
							<span class="q-qcard__xp q-num">+<?php echo esc_html( number_format_i18n( $sizes[ $size ]['xp'] ) ); ?> XP</span>
						</span>
						<b class="q-qcard__title"><?php echo esc_html( get_the_title( $p ) ); ?></b>
						<span class="q-qcard__by">
							<span class="q-qcard__logo" aria-hidden="true"><?php if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt="" width="24" height="24" loading="lazy"><?php else : ?><?php echo esc_html( mb_strtoupper( mb_substr( Quest_Quests::name( $company ), 0, 1 ) ) ); ?><?php endif; ?></span>
							<?php echo esc_html( Quest_Quests::name( $company ) ); ?><?php echo Quest_Companies::tick( $company, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						</span>
						<?php if ( $open_r ) : ?><span class="q-qcard__snipe"><span aria-hidden="true">◎</span> <?php echo esc_html( sprintf( /* translators: %d: bonus percent */ __( 'Open to snipes · +%d%% XP', 'quest-core' ), Quest_Trades::snipe_bonus() ) ); ?></span><?php endif; ?>
						<span class="q-qcard__tags">
							<?php if ( $cat ) : ?><span class="q-tag q-tag--quiet"><?php echo esc_html( $cat->name ); ?></span><?php endif; ?>
							<?php foreach ( array_slice( $open_r, 0, 3 ) as $r ) : ?><span class="q-tag"><?php echo esc_html( $r['title'] ); ?></span><?php endforeach; ?>
						</span>
						<span class="q-qcard__foot">
							<span class="q-num q-qcard__pay"><?php echo esc_html( Quest_Finances::money( $budget ) ); ?></span>
							<span>
								<?php /* translators: 1: open roles, 2: all roles */ echo esc_html( sprintf( __( '%1$d of %2$d roles open', 'quest-core' ), count( $open_r ), count( $roles ) ) ); ?>
								<?php if ( null !== $days ) : ?> · <?php /* translators: %d: days */ echo esc_html( sprintf( _n( 'due in %d day', 'due in %d days', max( 0, $days ), 'quest-core' ), max( 0, $days ) ) ); ?><?php endif; ?>
							</span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $res['pages'] > 1 ) : ?>
			<nav class="q-fin__pager" aria-label="<?php esc_attr_e( 'Pages', 'quest-core' ); ?>">
				<?php if ( $page > 1 ) : ?><a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Quests::board_url( $filter + array( 'pg' => $page - 1 ) ) ); ?>"><?php esc_html_e( 'Previous', 'quest-core' ); ?></a><?php endif; ?>
				<span class="q-muted"><?php /* translators: 1: page, 2: pages */ echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'quest-core' ), $page, $res['pages'] ) ); ?></span>
				<?php if ( $page < $res['pages'] ) : ?><a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Quests::board_url( $filter + array( 'pg' => $page + 1 ) ) ); ?>"><?php esc_html_e( 'Next', 'quest-core' ); ?></a><?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php else : ?>
		<div class="q-panel q-empty">
			<p><b><?php echo $filter ? esc_html__( 'No quest matches these filters.', 'quest-core' ) : esc_html__( 'No open quests yet.', 'quest-core' ); ?></b></p>
			<p class="q-muted"><?php echo Quest_Quests::can_write( $uid ) ? esc_html__( 'Post the first one: describe the work, set the roles and pay, and creators can ask to join.', 'quest-core' ) : esc_html__( 'Companies post Co-op quests here. Check back soon, or keep your calendar and specialties up to date so companies invite you.', 'quest-core' ); ?></p>
		</div>
	<?php endif; ?>
</div>
<?php
get_footer();
