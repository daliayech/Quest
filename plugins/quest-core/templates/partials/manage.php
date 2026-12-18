<?php
/**
 * Manage window (owner only): every quest you are on, with deadlines and objectives.
 *
 * Expects from profile-page.php: $member_id, $role.
 *
 * The quest module (roadmap step 5) fills the filter quest_manage_quests with a list of arrays:
 * id, title, with (company or team), kind (coop|solo), status (invited|active|review|done),
 * due (Y-m-d), xp, pay, objectives (list of [label, done]), url.
 * Until then the Quest Badges test tool stores sample quests in user meta.
 */

defined( 'ABSPATH' ) || exit;

$sample = get_user_meta( $member_id, 'quest_sample_manage', true );
$list   = array_values( (array) apply_filters( 'quest_manage_quests', is_array( $sample ) ? $sample : array(), $member_id ) );
$today  = new DateTimeImmutable( Quest_Availability::today(), wp_timezone() );

$status_word = array(
	'invited' => __( 'Invited', 'quest-core' ),
	'active'  => __( 'In progress', 'quest-core' ),
	'review'  => __( 'Awaiting review', 'quest-core' ),
	'done'    => __( 'Completed', 'quest-core' ),
);

// Days until each deadline (negative = late) and objective progress.
foreach ( $list as $i => $q ) {
	$q          = (array) $q;
	$objs       = array_values( (array) ( $q['objectives'] ?? array() ) );
	$q['total'] = count( $objs );
	$q['ticks'] = count( array_filter( $objs, fn( $o ) => ! empty( $o[1] ) ) );
	$q['days']  = null;
	if ( ! empty( $q['due'] ) ) {
		try {
			$q['days'] = (int) $today->diff( new DateTimeImmutable( (string) $q['due'], wp_timezone() ) )->format( '%r%a' );
		} catch ( Exception $e ) {
			$q['days'] = null;
		}
	}
	$q['status'] = isset( $status_word[ $q['status'] ?? '' ] ) ? $q['status'] : 'active';
	$q['late']   = 'active' === $q['status'] && null !== $q['days'] && $q['days'] < 0;
	$list[ $i ]  = $q;
}

$open      = array_filter( $list, fn( $q ) => in_array( $q['status'], array( 'active', 'invited' ), true ) );
$due_soon  = array_filter( $open, fn( $q ) => null !== $q['days'] && $q['days'] <= 7 );
$in_review = array_filter( $list, fn( $q ) => 'review' === $q['status'] );
$done      = array_filter( $list, fn( $q ) => 'done' === $q['status'] );

$upcoming = array_filter( $open, fn( $q ) => null !== $q['days'] );
usort( $upcoming, fn( $a, $b ) => $a['days'] <=> $b['days'] );

$when = function ( ?int $days ): string {
	if ( null === $days ) {
		return __( 'No deadline', 'quest-core' );
	}
	if ( $days < 0 ) {
		/* translators: %d: days */
		return sprintf( _n( '%d day late', '%d days late', -$days, 'quest-core' ), -$days );
	}
	if ( 0 === $days ) {
		return __( 'Due today', 'quest-core' );
	}
	/* translators: %d: days */
	return sprintf( _n( 'Due in %d day', 'Due in %d days', $days, 'quest-core' ), $days );
};
?>
<div class="q-mg">
	<p class="q-muted q-small q-mg__private"><?php esc_html_e( 'Only you can see this tab.', 'quest-core' ); ?></p>

	<dl class="q-record q-mg__sum">
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Open quests', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) count( $open ) ); ?>"><?php echo esc_html( number_format_i18n( count( $open ) ) ); ?></span></dd></div>
		<div class="q-stat q-record__item q-mg__sum--soon"><dt class="q-stat__label"><?php esc_html_e( 'Due in 7 days', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) count( $due_soon ) ); ?>"><?php echo esc_html( number_format_i18n( count( $due_soon ) ) ); ?></span></dd></div>
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Awaiting review', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) count( $in_review ) ); ?>"><?php echo esc_html( number_format_i18n( count( $in_review ) ) ); ?></span></dd></div>
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Completed', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) count( $done ) ); ?>"><?php echo esc_html( number_format_i18n( count( $done ) ) ); ?></span></dd></div>
	</dl>

	<?php if ( ! $list ) : ?>
		<section class="q-panel q-mg__empty">
			<h3 class="q-panel__title"><?php esc_html_e( 'No quests yet', 'quest-core' ); ?></h3>
			<p class="q-muted"><?php echo 'company' === $role ? esc_html__( 'Quests you post show up here with their team, deadlines and objectives.', 'quest-core' ) : esc_html__( 'Quests you join show up here with their deadlines and objectives, so you always know what is next.', 'quest-core' ); ?></p>
		</section>
	<?php else : ?>
	<div class="q-mg__grid">
		<section class="q-mg__main" aria-label="<?php esc_attr_e( 'Your quests', 'quest-core' ); ?>">
			<div class="q-mg__filters" role="group" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>" data-q-filters="manage" hidden>
				<button type="button" class="q-fchip" aria-pressed="true" data-q-filter="all"><?php esc_html_e( 'All', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $list ) ) ); ?></span></button>
				<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="open"><?php esc_html_e( 'Open', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $open ) ) ); ?></span></button>
				<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="review"><?php esc_html_e( 'Awaiting review', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $in_review ) ) ); ?></span></button>
				<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="done"><?php esc_html_e( 'Completed', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $done ) ) ); ?></span></button>
			</div>

			<ul class="q-mq-list">
				<?php foreach ( $list as $n => $q ) :
					$group = in_array( $q['status'], array( 'active', 'invited' ), true ) ? 'open' : $q['status'];
					$pct   = $q['total'] ? round( 100 * $q['ticks'] / $q['total'] ) : ( 'done' === $q['status'] ? 100 : 0 );
					$next  = null;
					foreach ( (array) ( $q['objectives'] ?? array() ) as $o ) {
						if ( empty( $o[1] ) ) {
							$next = (string) $o[0];
							break;
						}
					}
					$urgency = $q['late'] ? 'late' : ( 'open' === $group && null !== $q['days'] && $q['days'] <= 3 ? 'soon' : 'calm' );
					?>
					<li class="q-mq q-mq--<?php echo esc_attr( $q['status'] ); ?>" data-q-group="<?php echo esc_attr( $group ); ?>">
						<details<?php echo 0 === $n ? ' open' : ''; ?>>
							<summary class="q-mq__row">
								<span class="q-mq__state"><?php echo esc_html( $status_word[ $q['status'] ] ); ?></span>
								<span class="q-mq__name">
									<b><?php echo esc_html( (string) ( $q['title'] ?? '' ) ); ?></b>
									<span class="q-muted"><?php echo esc_html( implode( ' · ', array_filter( array( 'solo' === ( $q['kind'] ?? '' ) ? __( 'Solo', 'quest-core' ) : __( 'Co-op', 'quest-core' ), (string) ( $q['with'] ?? '' ) ) ) ) ); ?></span>
								</span>
								<span class="q-mq__due q-mq__due--<?php echo esc_attr( $urgency ); ?>">
									<?php if ( 'done' === $q['status'] || 'review' === $q['status'] ) : ?>
										<?php echo ! empty( $q['due'] ) ? esc_html( wp_date( 'j M', ( new DateTimeImmutable( $q['due'] . ' 12:00', wp_timezone() ) )->getTimestamp() ) ) : ''; ?>
									<?php else : ?>
										<?php echo esc_html( $when( $q['days'] ) ); ?>
									<?php endif; ?>
								</span>
								<span class="q-mq__prog" title="<?php /* translators: 1: done, 2: total */ echo esc_attr( sprintf( __( '%1$d of %2$d objectives done', 'quest-core' ), $q['ticks'], $q['total'] ) ); ?>">
									<span class="q-mq__bar"><span style="inline-size: <?php echo esc_attr( (string) $pct ); ?>%"></span></span>
									<span class="q-num"><?php echo esc_html( $q['ticks'] . '/' . $q['total'] ); ?></span>
								</span>
								<?php if ( ! empty( $q['xp'] ) ) : ?>
									<span class="q-mq__xp q-num">+<?php echo esc_html( number_format_i18n( (int) $q['xp'] ) ); ?> XP</span>
								<?php endif; ?>
							</summary>
							<div class="q-mq__body">
								<div>
									<p class="q-ov__label"><?php esc_html_e( 'Objectives', 'quest-core' ); ?></p>
									<ol class="q-steps">
										<?php foreach ( array_values( (array) ( $q['objectives'] ?? array() ) ) as $k => $o ) :
											$state = ! empty( $o[1] ) ? 'done' : ( (string) $o[0] === $next ? 'now' : 'todo' );
											?>
											<li class="q-steps__item q-steps__item--<?php echo esc_attr( $state ); ?>">
												<i aria-hidden="true"><?php echo 'done' === $state ? '✓' : esc_html( number_format_i18n( $k + 1 ) ); ?></i>
												<span><?php echo esc_html( (string) $o[0] ); ?><?php if ( 'done' === $state ) : ?><span class="screen-reader-text"> (<?php esc_html_e( 'done', 'quest-core' ); ?>)</span><?php elseif ( 'now' === $state ) : ?><span class="screen-reader-text"> (<?php esc_html_e( 'next', 'quest-core' ); ?>)</span><?php endif; ?></span>
											</li>
										<?php endforeach; ?>
									</ol>
								</div>
								<dl class="q-mq__facts">
									<?php if ( ! empty( $q['due'] ) ) : ?>
										<div><dt><?php esc_html_e( 'Deadline', 'quest-core' ); ?></dt><dd><?php echo esc_html( wp_date( 'D j M Y', ( new DateTimeImmutable( $q['due'] . ' 12:00', wp_timezone() ) )->getTimestamp() ) ); ?></dd></div>
									<?php endif; ?>
									<?php if ( $next ) : ?>
										<div><dt><?php esc_html_e( 'Next objective', 'quest-core' ); ?></dt><dd><?php echo esc_html( $next ); ?></dd></div>
									<?php endif; ?>
									<?php if ( ! empty( $q['pay'] ) ) : ?>
										<div><dt><?php esc_html_e( 'Pay', 'quest-core' ); ?></dt><dd class="q-num"><?php echo esc_html( (string) $q['pay'] ); ?></dd></div>
									<?php endif; ?>
									<?php if ( ! empty( $q['url'] ) ) : ?>
										<div class="q-mq__acts"><a class="q-btn q-btn--small" href="<?php echo esc_url( (string) $q['url'] ); ?>"><?php esc_html_e( 'Open quest', 'quest-core' ); ?></a></div>
									<?php endif; ?>
								</dl>
							</div>
						</details>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="q-muted q-mg__none" data-q-none hidden><?php esc_html_e( 'Nothing here right now.', 'quest-core' ); ?></p>
		</section>

		<aside class="q-panel q-mg__side">
			<h3 class="q-panel__title"><?php esc_html_e( 'Upcoming deadlines', 'quest-core' ); ?></h3>
			<?php if ( $upcoming ) : ?>
				<ol class="q-dl">
					<?php foreach ( $upcoming as $q ) :
						$urgency = $q['late'] ? 'late' : ( $q['days'] <= 3 ? 'soon' : 'calm' );
						$ts      = ( new DateTimeImmutable( $q['due'] . ' 12:00', wp_timezone() ) )->getTimestamp();
						?>
						<li class="q-dl__item q-dl__item--<?php echo esc_attr( $urgency ); ?>">
							<span class="q-dl__date"><b class="q-num"><?php echo esc_html( wp_date( 'j', $ts ) ); ?></b><?php echo esc_html( wp_date( 'M', $ts ) ); ?></span>
							<span class="q-dl__what"><b><?php echo esc_html( (string) $q['title'] ); ?></b><span><?php echo esc_html( $when( $q['days'] ) ); ?></span></span>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php else : ?>
				<p class="q-muted"><?php esc_html_e( 'No deadlines coming up.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</aside>
	</div>
	<?php endif; ?>
</div>
