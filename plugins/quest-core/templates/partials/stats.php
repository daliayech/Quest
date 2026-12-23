<?php
/**
 * Stats & rewards window. Vars: $member_id, $role, $is_owner, $sees_stats.
 */
defined( 'ABSPATH' ) || exit;

$prog     = Quest_Rewards::progress( $member_id );
$stats    = Quest_Rewards::stats( $member_id, $role );
$counters = Quest_Rewards::counters( $member_id, $role );
$current  = Quest_Profiles::title( $member_id );
$rank     = 'creator' === $role ? Quest_Rewards::rank_progress( $member_id ) : null;
$held     = Quest_Badges::held( $member_id );
$warnings = Quest_Badges::warnings( $member_id );
$ladders  = Quest_Badges::ladders_for( $role );
$total    = array_sum( array_map( fn( $l ) => count( $l['steps'] ), $ladders ) );
$show_b   = Quest_Badges::showcase_badges( $member_id );
$show_t   = Quest_Badges::showcase_title_id( $member_id );
$rated    = array_sum( array_column( $stats, 'count' ) ) > 0;
$num      = 'number_format_i18n';
?>
<?php if ( ! $sees_stats && ! $is_owner ) : ?>
	<div class="q-locked">
		<span class="q-locked__icon" aria-hidden="true">🔒</span>
		<p><?php esc_html_e( 'Stats, XP and rewards are visible to Creators and Companies. Join Quest to see them.', 'quest-core' ); ?></p>
		<a class="q-btn" href="<?php echo esc_url( Quest_Accounts::url( 'join' ) ); ?>"><?php esc_html_e( 'Join Quest', 'quest-core' ); ?></a>
	</div>
<?php else : ?>
<div class="q-stats">

	<!-- Ratings -->
	<section class="q-panel q-panel--wide q-ratings">
		<?php $overall = Quest_Rewards::overall( $stats ); ?>
		<div class="q-ratings__head">
			<h3 class="q-panel__title"><?php echo 'company' === $role ? esc_html__( 'Ratings from creators', 'quest-core' ) : esc_html__( 'Ratings from companies', 'quest-core' ); ?></h3>
			<div class="q-overall<?php echo null === $overall ? ' is-empty' : ''; ?>">
				<span class="q-overall__label"><?php esc_html_e( 'Overall', 'quest-core' ); ?></span>
				<strong class="q-overall__value"><?php echo null === $overall ? '—' : esc_html( (string) $overall ); ?></strong><span class="q-overall__max">/100</span>
			</div>
		</div>
		<ul class="q-statbars" data-q-fill>
			<?php foreach ( $stats as $key => $stat ) : ?>
				<li>
					<?php
					// Good / Great / Perfect, the same steps as the stat titles (16, 18, 20 out of 20, from 5 reviews).
					$tier = '';
					if ( $stat['count'] >= 5 ) {
						$tier = $stat['avg'] >= 20 ? __( 'Perfect', 'quest-core' ) : ( $stat['avg'] >= 18 ? __( 'Great', 'quest-core' ) : ( $stat['avg'] >= 16 ? __( 'Good', 'quest-core' ) : '' ) );
					}
					?>
					<span class="q-statbars__label"><?php echo esc_html( $stat['label'] ); ?><?php if ( $tier ) : ?> <span class="q-statbars__tier"><?php echo esc_html( $tier ); ?></span><?php endif; ?></span>
					<span class="q-statbars__bar"><span style="inline-size: <?php echo esc_attr( (string) ( $stat['avg'] / Quest_Rewards::STAT_MAX * 100 ) ); ?>%"></span></span>
					<span class="q-statbars__value"><?php echo $stat['count'] ? esc_html( number_format_i18n( $stat['avg'], 1 ) ) . '<small>/20</small>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( ! $rated ) : ?>
			<p class="q-muted q-small"><?php echo 'company' === $role ? esc_html__( 'After each Co-op quest, the creators score every stat out of 20. Ratings appear here after the first one.', 'quest-core' ) : esc_html__( 'After each Co-op quest, the company scores every stat out of 20. Each stat shows its average, and Overall combines them into a score out of 100.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</section>

	<!-- Level and XP -->
	<section class="q-panel q-stats__xp">
		<div class="q-stats__lvl q-lvl q-lvl--big"><?php echo esc_html( (string) $prog['level'] ); ?></div>
		<div class="q-stats__xpinfo">
			<h3 class="q-panel__title"><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'Level %d', 'quest-core' ), $prog['level'] ) ); ?> · <?php echo esc_html( $current ); ?></h3>
			<div class="q-xp q-xp--big" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $prog['percent'] ); ?>"><span class="q-xp__fill" style="inline-size: <?php echo esc_attr( (string) $prog['percent'] ); ?>%"></span></div>
			<p class="q-stats__xpline">
				<strong><?php echo esc_html( $num( $prog['xp'] ) ); ?> XP</strong>
				<span class="q-muted">
					<?php /* translators: 1: XP still needed, 2: next level */ echo esc_html( sprintf( __( '%1$s XP to level %2$d', 'quest-core' ), $num( $prog['need'] ), $prog['level'] + 1 ) ); ?>
				</span>
			</p>
		</div>
		<dl class="q-stats__counters">
			<?php foreach ( $counters as $label => $value ) : ?>
				<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $num( $value ) ); ?></dd></div>
			<?php endforeach; ?>
		</dl>
	</section>

	<?php if ( $is_owner && 'explorer' !== $role ) :
		$xp_rows   = Quest_XP::history( $member_id, 10 );
		$xp_totals = Quest_XP::totals( $member_id );
		?>
	<!-- Where the XP came from (owner only) -->
	<section class="q-panel q-panel--wide q-xplog">
		<details open>
			<summary class="q-panel__title"><?php esc_html_e( 'Where your XP came from', 'quest-core' ); ?> <span class="q-muted q-small"><?php esc_html_e( 'Only you see this', 'quest-core' ); ?></span></summary>
			<?php if ( $xp_totals ) : ?>
				<ul class="q-xplog__totals">
					<?php foreach ( array( 'coop', 'order', 'solo' ) as $src ) :
						if ( empty( $xp_totals[ $src ] ) ) {
							continue;
						}
						?>
						<li><span><?php echo esc_html( Quest_XP::source_label( $src ) ); ?></span><b class="q-num"><?php echo esc_html( $num( $xp_totals[ $src ]['xp'] ) ); ?> XP</b></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $xp_rows ) : ?>
				<ol class="q-xplog__list">
					<?php foreach ( $xp_rows as $row ) :
						list( $href, $title ) = Quest_XP::object_link( $row );
						$who = (int) $row->from_user ? get_the_author_meta( 'display_name', (int) $row->from_user ) : '';
						?>
						<li>
							<b class="q-xplog__xp q-num">+<?php echo esc_html( $num( (int) $row->xp ) ); ?></b>
							<span class="q-xplog__what">
								<span><?php echo esc_html( Quest_XP::source_label( $row->source ) ); ?><?php if ( $title ) : ?>: <?php if ( $href ) : ?><a href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $title ); ?></a><?php else : ?><?php echo esc_html( $title ); ?><?php endif; ?><?php endif; ?></span>
								<small class="q-muted">
									<?php if ( $who ) : /* translators: %s: reviewer name */ ?><?php echo esc_html( sprintf( __( 'from %s', 'quest-core' ), $who ) ); ?> · <?php endif; ?>
									<?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $row->created_at . ' UTC' ) ) ); ?>
									<?php if ( (int) $row->points ) : ?> · <span class="q-num"><?php echo esc_html( ( $row->points > 0 ? '+' : '' ) . number_format_i18n( (int) $row->points ) ); ?></span> <?php esc_html_e( 'rank points', 'quest-core' ); ?><?php endif; ?>
									<?php if ( $row->note ) : ?> · <?php echo esc_html( $row->note ); ?><?php endif; ?>
								</small>
							</span>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php else : ?>
				<p class="q-muted q-small"><?php esc_html_e( 'Nothing yet. Reviews on your Co-op quests, Showcase orders and Solo quests give XP, and each one will be listed here.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</details>
	</section>
	<?php endif; ?>

	<?php if ( $rank ) : ?>
	<!-- Rank -->
	<section class="q-panel q-panel--wide q-rank">
		<h3 class="q-panel__title"><?php esc_html_e( 'Rank', 'quest-core' ); ?></h3>
		<div class="q-rank__now">
			<span class="q-avatar q-avatar--<?php echo esc_attr( $rank['rank'] ); ?> q-avatar--tiny q-avatar--mid" aria-hidden="true"></span>
			<div class="q-rank__info">
				<strong class="q-rank__name"><?php echo esc_html( $rank['label'] ); ?></strong>
				<span class="q-muted">
					<?php /* translators: %s: rank points */ echo esc_html( sprintf( __( '%s rank points', 'quest-core' ), number_format_i18n( $rank['points'] ) ) ); ?>
					<?php if ( $rank['next'] ) : ?>
						· <?php /* translators: 1: points needed, 2: next rank */ echo esc_html( sprintf( __( '%1$s more to reach %2$s', 'quest-core' ), number_format_i18n( $rank['need'] ), $rank['next_label'] ) ); ?>
					<?php else : ?>
						· <?php esc_html_e( 'Top rank reached', 'quest-core' ); ?>
					<?php endif; ?>
				</span>
				<div class="q-xp q-xp--big"><span class="q-xp__fill q-rank__fill--<?php echo esc_attr( $rank['rank'] ); ?>" style="inline-size: <?php echo esc_attr( (string) $rank['percent'] ); ?>%"></span></div>
			</div>
		</div>

		<ol class="q-rankladder">
			<?php foreach ( Quest_Rewards::ranks() as $key => $r ) :
				$reached = $rank['points'] >= $r['min'];
				?>
				<li class="<?php echo $reached ? 'is-earned' : ''; ?><?php echo $key === $rank['rank'] ? ' is-current' : ''; ?>">
					<span class="q-avatar q-avatar--<?php echo esc_attr( $key ); ?> q-avatar--tiny" aria-hidden="true"></span>
					<strong><?php echo esc_html( $r['label'] ); ?></strong>
					<span class="q-muted q-small"><?php /* translators: %s: points */ echo esc_html( sprintf( __( '%s pts', 'quest-core' ), number_format_i18n( $r['min'] ) ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>

		<details class="q-rank__how">
			<summary><?php esc_html_e( 'How rank points work', 'quest-core' ); ?></summary>
			<p class="q-small"><?php esc_html_e( 'Every review moves your rank points, based on the average of its scores out of 20. Good reviews add points, weak ones take points away, so you can be promoted or demoted. Scores in between are shared out, for example 17/20 gives +21.', 'quest-core' ); ?></p>
			<ul class="q-rank__table">
				<?php foreach ( array_reverse( Quest_Rewards::RANK_POINTS, true ) as $stars => $pts ) : ?>
					<li><span><span class="q-stars"><?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) ); ?></span> <span class="q-muted q-small"><?php /* translators: %d: score out of 20 */ echo esc_html( sprintf( __( 'average %d/20', 'quest-core' ), ( $stars - 1 ) * 5 ) ); ?></span></span><strong class="<?php echo $pts > 0 ? 'is-in' : ( $pts < 0 ? 'is-out' : '' ); ?>"><?php echo esc_html( ( $pts > 0 ? '+' : ( $pts < 0 ? '−' : '' ) ) . abs( $pts ) ); ?></strong></li>
				<?php endforeach; ?>
			</ul>
			<p class="q-muted q-small"><?php esc_html_e( 'Co-op reviews from the company count fully. Reviews on Solo quests from other creators and companies count one fifth. Explorer reviews do not change your rank.', 'quest-core' ); ?></p>
		</details>
	</section>
	<?php endif; ?>

	<?php if ( $warnings ) : ?>
	<!-- Warnings -->
	<section class="q-panel q-panel--wide q-warnbox">
		<h3 class="q-panel__title"><?php esc_html_e( 'Needs work', 'quest-core' ); ?></h3>
		<ul class="q-warnlist">
			<?php foreach ( $warnings as $w ) : ?>
				<li>
					<?php echo Quest_Badges::warning_art( $w, 48 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div>
						<strong><?php echo esc_html( $w['name'] ); ?></strong>
						<span class="q-muted q-small"><?php /* translators: 1: stat, 2: average */ echo esc_html( sprintf( __( '%1$s average is %2$s/20. This badge shows on the profile until it climbs back to 12/20.', 'quest-core' ), $w['stat'], number_format_i18n( $w['avg'], 1 ) ) ); ?></span>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>

	<?php if ( $is_owner && $held ) : ?>
	<!-- Showcase picker -->
	<section class="q-panel q-panel--wide q-showcase">
		<h3 class="q-panel__title"><?php esc_html_e( 'Your showcase', 'quest-core' ); ?></h3>
		<p class="q-muted q-small"><?php esc_html_e( 'Pick 1 title to show under your name and up to 5 badges to show next to your level.', 'quest-core' ); ?></p>
		<form method="post" class="q-showcase__form" data-max="<?php echo esc_attr( (string) Quest_Badges::SHOWCASE_MAX ); ?>">
			<input type="hidden" name="quest_action" value="profile_showcase">
			<?php wp_nonce_field( 'quest_profile_showcase', '_quest_nonce' ); ?>
			<label class="q-field">
				<span><?php esc_html_e( 'Title', 'quest-core' ); ?></span>
				<select name="showcase_title">
					<?php foreach ( $held as $bid ) :
						$b = Quest_Badges::badge( $bid );
						?>
						<option value="<?php echo esc_attr( $bid ); ?>"<?php selected( $show_t, $bid ); ?>><?php echo esc_html( $b['name'] . ' (' . $b['rarity'] . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<p class="q-showcase__count q-small"><?php esc_html_e( 'Badges', 'quest-core' ); ?> <strong class="js-showcase-count"><?php echo esc_html( (string) count( $show_b ) ); ?></strong>/<?php echo esc_html( (string) Quest_Badges::SHOWCASE_MAX ); ?></p>
			<ul class="q-pickgrid">
				<?php foreach ( $held as $bid ) :
					$b = Quest_Badges::badge( $bid );
					?>
					<li>
						<label class="q-pick">
							<input type="checkbox" name="showcase_badges[]" value="<?php echo esc_attr( $bid ); ?>"<?php checked( in_array( $bid, $show_b, true ) ); ?>>
							<?php echo Quest_Badges::art( $bid, 52 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span><?php echo esc_html( $b['name'] ); ?></span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<button class="q-btn"><?php esc_html_e( 'Save showcase', 'quest-core' ); ?></button>
		</form>
	</section>
	<?php endif; ?>

	<!-- Titles -->
	<section class="q-panel q-panel--wide">
		<h3 class="q-panel__title"><?php esc_html_e( 'Titles', 'quest-core' ); ?> <span class="q-muted q-small"><?php echo esc_html( count( $held ) . ' / ' . $total ); ?></span></h3>
		<?php if ( $held ) : ?>
			<ul class="q-titlechips">
				<?php foreach ( $held as $bid ) :
					$b = Quest_Badges::badge( $bid );
					?>
					<li class="q-titlechip q-titlechip--<?php echo esc_attr( sanitize_html_class( strtolower( $b['rarity'] ) ) ); ?> q-tier q-tier--<?php echo esc_attr( Quest_Badges::title_tier( $bid ) ); ?><?php echo $bid === $show_t ? ' is-current' : ''; ?> q-ttip"<?php echo Quest_Badges::title_tip( $bid, $role ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>><span class="q-tiertext"><?php echo esc_html( $b['name'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="q-muted q-small"><?php esc_html_e( 'Every badge below comes with a title of the same name. Earn one to unlock it.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</section>

	<!-- Badges -->
	<section class="q-panel q-panel--wide">
		<h3 class="q-panel__title"><?php esc_html_e( 'Badges', 'quest-core' ); ?> <span class="q-muted q-small"><?php echo esc_html( count( $held ) . ' / ' . $total ); ?></span></h3>
		<p class="q-muted q-small"><?php esc_html_e( 'Lower steps share their ladder’s design with an Iron, Bronze, Silver, Gold, Platinum or Diamond ring. The top 3 steps of every ladder are unique: Epic, Legendary and Mythic. Badges for averages and ranks are lost if the value drops, and come back when you reach it again.', 'quest-core' ); ?></p>
		<?php
		$first = true;
		foreach ( Quest_Badges::groups() as $gkey => $glabel ) :
			$group = array_filter( $ladders, fn( $l ) => $l['group'] === $gkey );
			if ( ! $group ) {
				continue;
			}
			$g_total = array_sum( array_map( fn( $l ) => count( $l['steps'] ), $group ) );
			$g_held  = count( array_filter( $held, fn( $id ) => isset( $group[ strtok( $id, ':' ) ] ) ) );
			?>
			<details class="q-bgroup"<?php echo $first ? ' open' : ''; ?>>
				<summary><span><?php echo esc_html( $glabel ); ?></span> <span class="q-muted q-small"><?php echo esc_html( $g_held . ' / ' . $g_total ); ?></span></summary>
				<?php foreach ( $group as $lkey => $ladder ) : ?>
					<div class="q-bladder">
						<h4 class="q-bladder__name"><?php echo esc_html( $ladder['label'] ); ?><?php if ( $ladder['drops'] ) : ?> <span class="q-drop" title="<?php esc_attr_e( 'Lost if the value drops', 'quest-core' ); ?>">↕</span><?php endif; ?></h4>
						<ul class="q-bsteps">
							<?php foreach ( $ladder['steps'] as $i => $step ) :
								$bid = "$lkey:$i";
								$b   = Quest_Badges::badge( $bid );
								$has = in_array( $bid, $held, true );
								?>
								<li class="q-bstep<?php echo $has ? ' is-earned' : ''; ?>">
									<?php echo Quest_Badges::art( $bid, 64, $has ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<strong><?php echo esc_html( $b['name'] ); ?></strong>
									<span><?php echo esc_html( $b['req'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</details>
			<?php
			$first = false;
		endforeach;
		?>
		<p class="q-muted q-small q-credit"><?php echo wp_kses( __( 'Badge icons by <a href="https://game-icons.net" rel="noopener" target="_blank">game-icons.net</a> (CC BY 3.0).', 'quest-core' ), array( 'a' => array( 'href' => true, 'rel' => true, 'target' => true ) ) ); ?></p>
	</section>

</div>
<?php endif; ?>
