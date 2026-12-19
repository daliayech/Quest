<?php
/**
 * Quests window: one tab for the member's quests (it replaced the old Manage tab).
 * Totals, filters and upcoming deadlines, then Co-op quests (creators and companies),
 * then a creator's Solo quests. Signed-in accounts see it; pay shows to the owner only,
 * and actions (editing, approving, sending files) stay on each quest's own page.
 *
 * Expects from profile-page.php: $member_id, $is_owner, $role.
 */

defined( 'ABSPATH' ) || exit;

// Co-op: the owner sees everything they are on (drafts and invites too); visitors see
// quests from Funded on, plus a company's open recruiting quests.
$coop = array();
foreach ( Quest_Quests::for_member( $member_id ) as $p ) {
	$st = Quest_Quests::state( $p->ID );
	if ( 'cancelled' === $st ) {
		continue;
	}
	if ( ! $is_owner ) {
		$public = in_array( $st, array( 'funded', 'active', 'review', 'completed', 'disputed' ), true )
			&& ( 'company' === $role || Quest_Quests::on_team( $p->ID, $member_id ) );
		$public = $public || ( 'company' === $role && 'recruiting' === $st && Quest_Quests::is_open( $p->ID ) );
		if ( ! $public ) {
			continue;
		}
	}
	$coop[] = $p;
}
$q_states = Quest_Quests::states();
$q_sizes  = Quest_Quests::sizes();
$solos    = 'creator' === $role ? Quest_Solo::for_creator( $member_id ) : array();

// Board numbers: group, deadline and next objective for each Co-op quest.
$q_today = new DateTimeImmutable( Quest_Availability::today(), wp_timezone() );
$q_info  = array();
foreach ( $coop as $p ) {
	$st   = Quest_Quests::state( $p->ID );
	$due  = Quest_Quests::deadline( $p->ID );
	$days = null;
	if ( $due ) {
		try {
			$days = (int) $q_today->diff( new DateTimeImmutable( $due, wp_timezone() ) )->format( '%r%a' );
		} catch ( Exception $e ) {
			$days = null;
		}
	}
	$next = '';
	foreach ( Quest_Quests::objectives( $p->ID ) as $o ) {
		if ( ! $o['done'] ) {
			$next = (string) $o['label'];
			break;
		}
	}
	$group             = 'review' === $st ? 'review' : ( 'completed' === $st ? 'done' : 'open' );
	$q_info[ $p->ID ] = array(
		'group' => $group,
		'due'   => $due,
		'days'  => 'open' === $group ? $days : null,
		'late'  => in_array( $st, array( 'funded', 'active' ), true ) && null !== $days && $days < 0,
		'next'  => in_array( $st, array( 'funded', 'active' ), true ) ? $next : '',
	);
}
$q_count = array( 'open' => 0, 'soon' => 0, 'review' => 0, 'done' => 0 );
foreach ( $q_info as $i ) {
	++$q_count[ $i['group'] ];
	$q_count['soon'] += ( null !== $i['days'] && $i['days'] <= 7 ) ? 1 : 0;
}
$q_upcoming = array_filter( $q_info, fn( $i ) => null !== $i['days'] );
uasort( $q_upcoming, fn( $a, $b ) => $a['days'] <=> $b['days'] );

$q_when = function ( ?int $days ): string {
	if ( null === $days ) {
		return '';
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
<div class="q-qlog">
	<dl class="q-record q-mg__sum">
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Open quests', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) $q_count['open'] ); ?>"><?php echo esc_html( number_format_i18n( $q_count['open'] ) ); ?></span></dd></div>
		<div class="q-stat q-record__item q-mg__sum--soon"><dt class="q-stat__label"><?php esc_html_e( 'Due in 7 days', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) $q_count['soon'] ); ?>"><?php echo esc_html( number_format_i18n( $q_count['soon'] ) ); ?></span></dd></div>
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Awaiting review', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) $q_count['review'] ); ?>"><?php echo esc_html( number_format_i18n( $q_count['review'] ) ); ?></span></dd></div>
		<div class="q-stat q-record__item"><dt class="q-stat__label"><?php esc_html_e( 'Completed', 'quest-core' ); ?></dt><dd><span class="q-num" data-q-count="<?php echo esc_attr( (string) $q_count['done'] ); ?>"><?php echo esc_html( number_format_i18n( $q_count['done'] ) ); ?></span></dd></div>
	</dl>

	<div class="q-mg__grid">
	<section class="q-mg__main" aria-label="<?php esc_attr_e( 'Co-op quests', 'quest-core' ); ?>">
	<div class="q-qlog__head">
		<h3 class="q-qlog__sub"><?php esc_html_e( 'Co-op quests', 'quest-core' ); ?></h3>
		<?php if ( $is_owner && Quest_Quests::can_write( $member_id ) ) : ?>
			<a class="q-btn q-btn--amber" href="<?php echo esc_url( Quest_Quests::new_url() ); ?>"><?php esc_html_e( 'Post a Co-op quest', 'quest-core' ); ?></a>
		<?php elseif ( $is_owner && 'creator' === $role ) : ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Quests::board_url() ); ?>"><?php esc_html_e( 'Browse the quest board', 'quest-core' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $coop ) : ?>
		<div class="q-mg__filters" role="group" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>" data-q-filters="quests" hidden>
			<button type="button" class="q-fchip" aria-pressed="true" data-q-filter="all"><?php esc_html_e( 'All', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $coop ) ) ); ?></span></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="open"><?php esc_html_e( 'Open', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( $q_count['open'] ) ); ?></span></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="review"><?php esc_html_e( 'Awaiting review', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( $q_count['review'] ) ); ?></span></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="done"><?php esc_html_e( 'Completed', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( $q_count['done'] ) ); ?></span></button>
		</div>
		<ul class="q-coopl">
			<?php foreach ( $coop as $p ) :
				$st   = Quest_Quests::state( $p->ID );
				$sz   = Quest_Quests::size( Quest_Quests::budget( $p->ID ) );
				$co   = Quest_Quests::company( $p->ID );
				$mine = Quest_Quests::role_of( $p->ID, $member_id );
				$objs = Quest_Quests::objectives( $p->ID );
				$dn   = count( array_filter( $objs, fn( $o ) => $o['done'] ) );
				$info = $q_info[ $p->ID ];
				$urg  = $info['late'] ? 'late' : ( null !== $info['days'] && $info['days'] <= 3 ? 'soon' : 'calm' );
				// Pay stays private: only the member themself sees it (their role's pay, or the company's budget).
				$pay  = $is_owner ? ( 'company' === $role ? Quest_Quests::budget( $p->ID ) : (int) ( $mine['pay'] ?? 0 ) ) : 0;
				?>
				<li class="q-panel q-coopl__card" data-q-group="<?php echo esc_attr( $info['group'] ); ?>">
					<a class="q-coopl__item" href="<?php echo esc_url( Quest_Quests::url( $p->ID ) ); ?>">
						<span class="q-qstate q-qstate--<?php echo esc_attr( $st ); ?>"><?php echo esc_html( $mine && 'invited' === $mine['status'] && 'recruiting' === $st ? __( 'Invited', 'quest-core' ) : $q_states[ $st ] ); ?></span>
						<b class="q-coopl__title"><?php echo esc_html( get_the_title( $p ) ); ?></b>
						<span class="q-muted q-small">
							<?php
							echo esc_html( implode( ' · ', array_filter( array(
								'company' === $role ? '' : Quest_Quests::name( $co ),
								$mine ? $mine['title'] : '',
								/* translators: %s: Small, Medium, Large or Epic */
								sprintf( __( '%s quest', 'quest-core' ), $q_sizes[ $sz ]['label'] ),
								$info['due'] ? wp_date( 'j M Y', ( new DateTimeImmutable( $info['due'] . ' 12:00', wp_timezone() ) )->getTimestamp() ) : '',
							) ) ) );
							?>
						</span>
						<?php if ( $objs ) : ?><span class="q-coopl__prog q-num" title="<?php esc_attr_e( 'Objectives done', 'quest-core' ); ?>"><?php echo esc_html( $dn . '/' . count( $objs ) ); ?></span><?php endif; ?>
					</a>
					<?php if ( null !== $info['days'] || $info['next'] || $pay ) : ?>
						<p class="q-coopl__meta q-small">
							<?php if ( null !== $info['days'] && in_array( $st, array( 'funded', 'active' ), true ) ) : ?><span class="q-mq__due q-mq__due--<?php echo esc_attr( $urg ); ?>"><?php echo esc_html( $q_when( $info['days'] ) ); ?></span><?php endif; ?>
							<?php if ( $info['next'] ) : ?><span><?php esc_html_e( 'Next:', 'quest-core' ); ?> <b><?php echo esc_html( $info['next'] ); ?></b></span><?php endif; ?>
							<?php if ( $pay ) : ?><span title="<?php esc_attr_e( 'Only you can see this', 'quest-core' ); ?>"><?php echo 'company' === $role ? esc_html__( 'Budget:', 'quest-core' ) : esc_html__( 'Your pay:', 'quest-core' ); ?> <b class="q-num"><?php echo esc_html( Quest_Finances::money( $pay ) ); ?></b> <span aria-hidden="true">🔒</span></span><?php endif; ?>
						</p>
					<?php endif; ?>
					<?php if ( 'draft' !== $st && 'recruiting' !== $st ) {
						include __DIR__ . '/quest-work.php';
					} ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="q-muted q-mg__none" data-q-none hidden><?php esc_html_e( 'Nothing here right now.', 'quest-core' ); ?></p>
	<?php else : ?>
		<section class="q-empty">
			<p><?php
			if ( 'company' === $role ) {
				echo $is_owner ? esc_html__( 'No Co-op quests yet. Post one: describe the work, split it into roles with their pay, and invite creators.', 'quest-core' ) : esc_html__( 'No Co-op quests yet.', 'quest-core' );
			} else {
				echo $is_owner ? esc_html__( 'No Co-op quests yet. When a company invites you, the quest shows up here and on your calendar.', 'quest-core' ) : esc_html__( 'No Co-op quests yet.', 'quest-core' );
			}
			?></p>
		</section>
	<?php endif; ?>
	</section>

	<aside class="q-panel q-mg__side">
		<h3 class="q-panel__title"><?php esc_html_e( 'Upcoming deadlines', 'quest-core' ); ?></h3>
		<?php if ( $q_upcoming ) : ?>
			<ol class="q-dl">
				<?php foreach ( $q_upcoming as $qid => $i ) :
					$urg = $i['late'] ? 'late' : ( $i['days'] <= 3 ? 'soon' : 'calm' );
					$ts  = ( new DateTimeImmutable( $i['due'] . ' 12:00', wp_timezone() ) )->getTimestamp();
					?>
					<li class="q-dl__item q-dl__item--<?php echo esc_attr( $urg ); ?>">
						<span class="q-dl__date"><b class="q-num"><?php echo esc_html( wp_date( 'j', $ts ) ); ?></b><?php echo esc_html( wp_date( 'M', $ts ) ); ?></span>
						<span class="q-dl__what"><a href="<?php echo esc_url( Quest_Quests::url( $qid ) ); ?>"><b><?php echo esc_html( get_the_title( $qid ) ); ?></b></a><span><?php echo esc_html( $q_when( $i['days'] ) ); ?></span></span>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php else : ?>
			<p class="q-muted"><?php esc_html_e( 'No deadlines coming up.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</aside>
	</div>

	<?php if ( 'creator' === $role ) : ?>
	<h3 class="q-qlog__sub"><?php esc_html_e( 'Solo quests', 'quest-core' ); ?></h3>
	<div class="q-qlog__head">
		<p class="q-muted"><?php /* translators: %d: number of Solo quests */ echo esc_html( sprintf( _n( '%d Solo quest', '%d Solo quests', count( $solos ), 'quest-core' ), count( $solos ) ) ); ?></p>
		<?php if ( $is_owner && Quest_Solo::can_post( $member_id ) ) : ?>
			<button type="button" class="q-btn q-btn--amber" data-q-open-solo><?php esc_html_e( 'Post a Solo quest', 'quest-core' ); ?></button>
		<?php endif; ?>
	</div>

	<?php if ( ! $solos ) : ?>
		<section class="q-empty">
			<p><?php echo $is_owner ? esc_html__( 'No quests yet. Post a Solo quest to show your own work: other members score it out of 20, and it builds your quest log.', 'quest-core' ) : esc_html__( 'No quests yet.', 'quest-core' ); ?></p>
		</section>
	<?php else : ?>
		<?php include __DIR__ . '/solo-grid.php'; ?>
	<?php endif; ?>
	<?php endif; ?>
</div>
