<?php
/**
 * Stats & rewards window. Vars: $member_id, $role, $is_owner, $sees_stats.
 */
defined( 'ABSPATH' ) || exit;

$prog     = Quest_Rewards::progress( $member_id );
$stats    = Quest_Rewards::stats( $member_id, $role );
$counters = Quest_Rewards::counters( $member_id, $role );
$titles   = Quest_Rewards::titles( $role );
$current  = Quest_Profiles::title( $member_id );
$rank     = 'creator' === $role ? Quest_Rewards::rank_progress( $member_id ) : null;
$earned   = Quest_Rewards::earned_badges( $member_id );
$badges   = array_filter( Quest_Rewards::badges(), fn( $b ) => in_array( $role, $b['roles'], true ) );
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
		<ul class="q-statbars">
			<?php foreach ( $stats as $key => $stat ) : ?>
				<li>
					<span class="q-statbars__label"><?php echo esc_html( $stat['label'] ); ?></span>
					<span class="q-statbars__bar"><span style="inline-size: <?php echo esc_attr( (string) ( $stat['avg'] / Quest_Rewards::STAT_MAX * 100 ) ); ?>%"></span></span>
					<span class="q-statbars__value"><?php echo $stat['count'] ? esc_html( number_format_i18n( $stat['avg'], 1 ) ) . '<small>/20</small>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( ! $rated ) : ?>
			<p class="q-muted q-small"><?php echo 'company' === $role ? esc_html__( 'After each Co-op quest, the creators score every stat out of 20. Ratings appear here after the first one.', 'quest-core' ) : esc_html__( 'After each Co-op quest, the company scores every stat out of 20. Each stat shows its average, and Overall combines them into a score out of 100.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</section>

	<!-- Badges -->
	<section class="q-panel q-panel--wide">
		<h3 class="q-panel__title">
			<?php esc_html_e( 'Badges', 'quest-core' ); ?>
			<span class="q-muted q-small"><?php echo esc_html( count( array_intersect( array_keys( $badges ), $earned ) ) . ' / ' . count( $badges ) ); ?></span>
		</h3>
		<ul class="q-badges">
			<?php foreach ( $badges as $key => $reward ) :
				$has = in_array( $key, $earned, true );
				?>
				<li class="q-badge<?php echo $has ? ' is-earned' : ''; ?>" title="<?php echo esc_attr( $reward['how'] ); ?>">
					<span class="q-badge__icon" aria-hidden="true"><?php echo esc_html( $reward['icon'] ); ?></span>
					<strong class="q-badge__name"><?php echo esc_html( $reward['name'] ); ?></strong>
					<span class="q-badge__how"><?php echo $has ? esc_html__( 'Unlocked', 'quest-core' ) : esc_html( $reward['how'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<!-- Titles -->
	<section class="q-panel">
		<h3 class="q-panel__title"><?php esc_html_e( 'Titles', 'quest-core' ); ?></h3>
		<ol class="q-ladder">
			<?php foreach ( $titles as $min => $name ) :
				$state = $prog['level'] >= $min ? ( $name === $current ? 'is-current' : 'is-earned' ) : '';
				?>
				<li class="<?php echo esc_attr( $state ); ?>">
					<span class="q-ladder__name"><?php echo esc_html( $name ); ?></span>
					<span class="q-ladder__req"><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'Level %d', 'quest-core' ), $min ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>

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
</div>
<?php endif; ?>
