<?php
/**
 * Quests window: the member's quest log. Co-op quests first (creators and companies),
 * then a creator's Solo quests.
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
?>
<div class="q-qlog">
	<div class="q-qlog__head">
		<p class="q-muted"><?php /* translators: %d: number of Co-op quests */ echo esc_html( sprintf( _n( '%d Co-op quest', '%d Co-op quests', count( $coop ), 'quest-core' ), count( $coop ) ) ); ?></p>
		<?php if ( $is_owner && Quest_Quests::can_write( $member_id ) ) : ?>
			<a class="q-btn q-btn--amber" href="<?php echo esc_url( Quest_Quests::new_url() ); ?>"><?php esc_html_e( 'Post a Co-op quest', 'quest-core' ); ?></a>
		<?php elseif ( $is_owner && 'creator' === $role ) : ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Quests::board_url() ); ?>"><?php esc_html_e( 'Browse the quest board', 'quest-core' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $coop ) : ?>
		<ul class="q-coopl">
			<?php foreach ( $coop as $p ) :
				$st   = Quest_Quests::state( $p->ID );
				$sz   = Quest_Quests::size( Quest_Quests::budget( $p->ID ) );
				$co   = Quest_Quests::company( $p->ID );
				$mine = Quest_Quests::role_of( $p->ID, $member_id );
				$objs = Quest_Quests::objectives( $p->ID );
				$dn   = count( array_filter( $objs, fn( $o ) => $o['done'] ) );
				?>
				<li>
					<a class="q-panel q-coopl__item" href="<?php echo esc_url( Quest_Quests::url( $p->ID ) ); ?>">
						<span class="q-qstate q-qstate--<?php echo esc_attr( $st ); ?>"><?php echo esc_html( $mine && 'invited' === $mine['status'] && 'recruiting' === $st ? __( 'Invited', 'quest-core' ) : $q_states[ $st ] ); ?></span>
						<b class="q-coopl__title"><?php echo esc_html( get_the_title( $p ) ); ?></b>
						<span class="q-muted q-small">
							<?php
							echo esc_html( implode( ' · ', array_filter( array(
								'company' === $role ? '' : Quest_Quests::name( $co ),
								$mine ? $mine['title'] : '',
								/* translators: %s: Small, Medium, Large or Epic */
								sprintf( __( '%s quest', 'quest-core' ), $q_sizes[ $sz ]['label'] ),
								Quest_Quests::deadline( $p->ID ) ? wp_date( 'j M Y', ( new DateTimeImmutable( Quest_Quests::deadline( $p->ID ) . ' 12:00', wp_timezone() ) )->getTimestamp() ) : '',
							) ) ) );
							?>
						</span>
						<?php if ( $objs ) : ?><span class="q-coopl__prog q-num" title="<?php esc_attr_e( 'Objectives done', 'quest-core' ); ?>"><?php echo esc_html( $dn . '/' . count( $objs ) ); ?></span><?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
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
		<ul class="q-sologrid">
			<?php foreach ( $solos as $s ) :
				$cover = Quest_Feed::media( $s->ID );
				$spec  = Quest_Solo::specialty( $s->ID );
				$score = Quest_Solo::score( $s->ID );
				$n_img = count( Quest_Solo::gallery( $s->ID ) );
				?>
				<li class="q-solocard">
					<a class="q-solocard__link" href="<?php echo esc_url( Quest_Solo::url( $s->ID ) ); ?>">
						<span class="q-solocard__cover">
							<?php if ( $cover && 'image' === $cover['type'] ) : ?>
								<img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $cover['id'], 'medium_large' ) ?: $cover['url'] ); ?>" alt="" loading="lazy">
							<?php elseif ( $cover ) : ?>
								<video src="<?php echo esc_url( $cover['url'] ); ?>#t=0.5" muted playsinline preload="metadata"></video>
								<span class="q-solocard__play" aria-hidden="true">▶</span>
							<?php else : ?>
								<span class="q-solocard__none" aria-hidden="true">⚔</span>
							<?php endif; ?>
							<?php if ( $n_img > 1 ) : ?>
								<span class="q-solocard__count q-num"><?php echo esc_html( '1/' . $n_img ); ?></span>
							<?php endif; ?>
						</span>
						<span class="q-solocard__body">
							<b class="q-solocard__title"><?php echo esc_html( Quest_Solo::title( $s->ID ) ); ?></b>
							<span class="q-solocard__meta">
								<?php if ( $spec ) : ?><span class="q-tag"><?php echo esc_html( $spec->name ); ?></span><?php endif; ?>
								<span class="q-muted q-small"><?php echo esc_html( get_the_date( 'j M Y', $s ) ); ?></span>
							</span>
							<span class="q-solocard__nums">
								<span title="<?php esc_attr_e( 'Overall score', 'quest-core' ); ?>"><b class="q-num"><?php echo null === $score['overall'] ? '—' : esc_html( (string) $score['overall'] ); ?></b>/100</span>
								<span><?php /* translators: %d: number of reviews */ echo esc_html( sprintf( _n( '%d review', '%d reviews', $score['count'], 'quest-core' ), $score['count'] ) ); ?></span>
								<span><?php /* translators: %d: number of likes */ echo esc_html( sprintf( _n( '%d like', '%d likes', count( Quest_Feed::likes( $s->ID ) ), 'quest-core' ), count( Quest_Feed::likes( $s->ID ) ) ) ); ?></span>
							</span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php endif; ?>
</div>
