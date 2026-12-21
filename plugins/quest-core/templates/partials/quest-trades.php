<?php
/**
 * Trades on a Co-op quest's page (#trades): counter-offers on invites, snipes on open roles,
 * and project pitches. Included by quest-page.php while the quest is recruiting or a pitch. Uses its $qid, $uid, $is_co, $mine,
 * $roles, $co_name, $nonce, $date, $pic and $spec_name.
 */

defined( 'ABSPATH' ) || exit;

$tr_rows = array(); // rid => role, the trades this viewer can see.
foreach ( $roles as $tr_rid => $tr_role ) {
	if ( 'invited' === $tr_role['status'] && ( $is_co || (int) $tr_role['creator'] === $uid ) ) {
		$tr_rows[ $tr_rid ] = $tr_role;
	}
}
$tr_pitches = $is_co ? Quest_Trades::open_pitches( $qid ) : array();
$tr_own     = ! $is_co && $uid ? Quest_Trades::pitch_of( $qid, $uid ) : null;
$tr_origin  = array(
	'snipe'   => __( 'From a snipe', 'quest-core' ),
	'pitch'   => __( 'From a snipe', 'quest-core' ),
	'project' => __( 'Project pitch', 'quest-core' ),
);
$tr_first   = array(
	'snipe'   => __( 'sniped', 'quest-core' ),
	'pitch'   => __( 'sniped', 'quest-core' ),
	'project' => __( 'pitched', 'quest-core' ),
);
// Availability on the quest dates, for the company weighing a creator.
$tr_free = function ( int $id ) use ( $qid ): string {
	$start = Quest_Quests::start( $qid );
	$end   = Quest_Quests::deadline( $qid );
	if ( ! $start || ! $end || $end < $start ) {
		return '';
	}
	$span = (int) ( new DateTimeImmutable( $start ) )->diff( new DateTimeImmutable( $end ) )->days + 1;
	$days = Quest_Availability::days( $id, $start, min( 120, $span ) );
	$busy = count( array_filter( $days, fn( $d ) => in_array( $d, array( 'booked', 'unavailable' ), true ) ) );
	return $busy
		/* translators: %d: number of days */
		? '<span class="q-trade__busy">' . esc_html( sprintf( _n( 'Busy %d day of the quest dates', 'Busy %d days of the quest dates', $busy, 'quest-core' ), $busy ) ) . '</span>'
		: '<span class="q-trade__free">' . esc_html__( 'Free on the quest dates', 'quest-core' ) . '</span>';
};

if ( ! $tr_rows && ! $tr_pitches && ! $tr_own ) {
	return;
}

$tr_ago = function ( string $utc ): string {
	$t = $utc ? strtotime( $utc . ' UTC' ) : 0;
	/* translators: %s: time, e.g. 3 hours */
	return $t ? sprintf( __( '%s ago', 'quest-core' ), human_time_diff( $t ) ) : '';
};
$tr_left = function ( int $ts ): string {
	if ( ! $ts ) {
		return '';
	}
	/* translators: %s: time, e.g. 6 days */
	return $ts > time() ? sprintf( __( 'Expires in %s', 'quest-core' ), human_time_diff( time(), $ts ) ) : __( 'Expires today', 'quest-core' );
};
$tr_terms = function ( array $o ) use ( $date ): string {
	$out = '<span class="q-trade__pay q-num">' . esc_html( Quest_Finances::money( (int) $o['pay'] ) ) . '</span>';
	if ( ! empty( $o['due'] ) ) {
		/* translators: %s: date */
		$out .= '<span class="q-trade__due">' . esc_html( sprintf( __( 'by %s', 'quest-core' ), $date( $o['due'] ) ) ) . '</span>';
	}
	return $out;
};
$tr_who = function ( int $id ) use ( $pic ): string {
	$rank = Quest_Rewards::ranks()[ Quest_Rewards::rank( $id ) ]['label'];
	$all  = Quest_Rewards::overall( Quest_Rewards::stats( $id, 'creator' ) );
	return '<a class="q-trade__who" href="' . esc_url( Quest_Profiles::profile_url( $id ) ) . '">'
		. '<span class="q-post__pic q-dock__pic--' . esc_attr( Quest_Profiles::border( $id ) ) . '" aria-hidden="true">' . $pic( $id, 36 ) . '</span>'
		. '<span><b>' . esc_html( Quest_Quests::name( $id ) ) . '</b><small class="q-muted">'
		/* translators: 1: level, 2: rank */
		. esc_html( sprintf( __( 'Level %1$d · %2$s', 'quest-core' ), Quest_Profiles::level( $id ), $rank ) )
		/* translators: %d: overall rating out of 100 */
		. ( null !== $all ? esc_html( ' · ' . sprintf( __( 'Overall %d', 'quest-core' ), $all ) ) : '' )
		. '</small></span></a>';
};
// A counter-offer form. $hidden: extra hidden fields; $action: trade_counter or trade_pitch_answer.
$tr_counter = function ( string $action, string $hidden, array $o, int $left ) use ( $nonce ): string {
	/* translators: %d: counter-offers left */
	$sum = sprintf( _n( 'Counter (%d left)', 'Counter (%d left)', $left, 'quest-core' ), $left );
	return '<details class="q-trade__counter"><summary class="q-btn q-btn--ghost">' . esc_html( $sum ) . '</summary>'
		. '<form method="post" class="q-trade__form">' . $nonce( $action ) . $hidden
		. '<label class="q-field"><span class="q-field__label">' . esc_html__( 'Pay (TND)', 'quest-core' ) . '</span><input type="text" name="pay" inputmode="decimal" required class="q-input--short" value="' . esc_attr( rtrim( rtrim( number_format( (int) $o['pay'] / 1000, 3, '.', '' ), '0' ), '.' ) ) . '"></label>'
		. '<label class="q-field"><span class="q-field__label">' . esc_html__( 'Delivery date (optional)', 'quest-core' ) . '</span><input type="date" name="due" min="' . esc_attr( Quest_Availability::today() ) . '" value="' . esc_attr( (string) ( $o['due'] ?? '' ) ) . '"></label>'
		. '<label class="q-field q-trade__note"><span class="q-field__label">' . esc_html__( 'Note (optional)', 'quest-core' ) . '</span><textarea name="note" rows="2" maxlength="' . (int) Quest_Trades::MAX_NOTE . '" placeholder="' . esc_attr__( 'Why this price or date?', 'quest-core' ) . '"></textarea></label>'
		. '<button class="q-btn q-btn--amber" type="submit">' . esc_html__( 'Send counter-offer', 'quest-core' ) . '</button></form></details>';
};
?>
<section class="q-panel q-trades" id="trades" aria-labelledby="q-trades-title">
	<h2 class="q-panel__title" id="q-trades-title"><?php esc_html_e( 'Trades', 'quest-core' ); ?></h2>
	<p class="q-muted q-small"><?php echo esc_html( sprintf( /* translators: 1: counters, 2: days */ __( 'Accept, counter or decline. Each side can counter %1$d times, and an offer nobody answers expires after %2$d days.', 'quest-core' ), Quest_Trades::MAX_COUNTERS, Quest_Trades::EXPIRE_DAYS ) ); ?></p>

	<?php foreach ( $tr_rows as $tr_rid => $tr_role ) :
		$tr_cid    = (int) $tr_role['creator'];
		$tr_offers = Quest_Trades::offers( $tr_role );
		$tr_cur    = end( $tr_offers );
		$tr_turn   = Quest_Trades::turn( $tr_role );
		$tr_side   = $is_co ? 'company' : 'creator';
		$tr_mine   = $tr_turn === $tr_side;
		$tr_role_h = '<input type="hidden" name="role" value="' . esc_attr( $tr_rid ) . '">';
		?>
		<article class="q-trade<?php echo $tr_mine ? ' q-trade--yours' : ''; ?>">
			<header class="q-trade__head">
				<?php echo $is_co ? $tr_who( $tr_cid ) : '<span class="q-trade__who"><span class="q-post__pic" aria-hidden="true">' . $pic( Quest_Quests::company( $qid ), 36 ) . '</span><span><b>' . esc_html( $co_name ) . '</b><small class="q-muted">' . esc_html__( 'Company', 'quest-core' ) . '</small></span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="q-trade__role"><?php echo esc_html( $tr_role['title'] ); ?><?php echo isset( $tr_origin[ $tr_role['origin'] ?? '' ] ) ? ' <span class="q-tag q-tag--quiet">' . esc_html( $tr_origin[ $tr_role['origin'] ] ) . '</span>' : ''; ?></span>
				<span class="q-trade__state<?php echo $tr_mine ? ' q-trade__state--you' : ''; ?>"><?php echo esc_html( $tr_mine ? __( 'Your move', 'quest-core' ) : ( 'company' === $tr_turn ? sprintf( /* translators: %s: company */ __( 'Waiting for %s', 'quest-core' ), $co_name ) : sprintf( /* translators: %s: creator */ __( 'Waiting for %s', 'quest-core' ), Quest_Quests::name( $tr_cid ) ) ) ); ?></span>
			</header>

			<ol class="q-trade__log">
				<?php foreach ( $tr_offers as $i => $o ) :
					$is_last = $i === count( $tr_offers ) - 1;
					$by_name = 'company' === $o['by'] ? $co_name : Quest_Quests::name( $tr_cid );
					?>
					<li class="q-trade__offer q-trade__offer--<?php echo esc_attr( $o['by'] ); ?><?php echo $is_last ? ' is-current' : ''; ?>">
						<span class="q-trade__by"><?php echo esc_html( $by_name ); ?> <small class="q-muted"><?php echo esc_html( 0 === $i ? ( $tr_first[ $tr_role['origin'] ?? '' ] ?? __( 'offered', 'quest-core' ) ) : __( 'countered', 'quest-core' ) ); ?> · <?php echo esc_html( $tr_ago( (string) $o['at'] ) ); ?></small></span>
						<span class="q-trade__terms"><?php echo $tr_terms( $o ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<?php if ( '' !== (string) $o['note'] ) : ?><p class="q-trade__msg"><?php echo esc_html( $o['note'] ); ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( $is_co && 'pitch' === $state ) : // invited creators are already booked on these dates ?><p class="q-trade__avail q-small"><?php echo $tr_free( $tr_cid ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p><?php endif; ?>
			<?php if ( 'project' === ( $tr_role['origin'] ?? '' ) ) {
				$tr_sample_ids = Quest_Pitches::samples( $qid );
				include __DIR__ . '/trade-samples.php';
			} ?>

			<footer class="q-trade__foot">
				<span class="q-muted q-small"><?php echo esc_html( $tr_left( Quest_Trades::expires_at( $tr_cur ) ) ); ?></span>
				<div class="q-trade__acts">
					<?php if ( $tr_mine ) : ?>
						<form method="post"><?php echo $nonce( 'trade_accept' ) . $tr_role_h; // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-btn q-btn--amber" type="submit"><?php echo esc_html( sprintf( /* translators: %s: pay */ __( 'Accept %s', 'quest-core' ), Quest_Finances::money( (int) $tr_cur['pay'] ) ) ); ?></button></form>
						<?php $tr_n = Quest_Trades::counters_left( $tr_role, $tr_side ); ?>
						<?php if ( $tr_n > 0 ) {
							echo $tr_counter( 'trade_counter', $tr_role_h, $tr_cur, $tr_n ); // phpcs:ignore WordPress.Security.EscapeOutput
						} else {
							echo '<span class="q-muted q-small">' . esc_html__( 'No counters left: accept or decline.', 'quest-core' ) . '</span>';
						} ?>
					<?php endif; ?>
					<?php
					if ( 'pitch' === $state ) {
						$tr_dl = $is_co ? array( __( 'Decline this pitch?', 'quest-core' ), __( 'Decline pitch', 'quest-core' ) ) : array( __( 'Withdraw your pitch?', 'quest-core' ), __( 'Withdraw pitch', 'quest-core' ) );
					} else {
						$tr_dl = $is_co ? array( __( 'Withdraw this offer? The role opens again.', 'quest-core' ), __( 'Withdraw offer', 'quest-core' ) ) : array( __( 'Decline this offer?', 'quest-core' ), __( 'Decline', 'quest-core' ) );
					}
					?>
					<form method="post" data-confirm="<?php echo esc_attr( $tr_dl[0] ); ?>"><?php echo $nonce( 'trade_decline' ) . $tr_role_h; // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-linkbtn q-small" type="submit"><?php echo esc_html( $tr_dl[1] ); ?></button></form>
				</div>
			</footer>
		</article>
	<?php endforeach; ?>

	<?php if ( $tr_pitches ) : ?>
		<h3 class="q-trades__sub"><?php echo esc_html( sprintf( /* translators: %d: number of pitches */ _n( '%d snipe waiting', '%d snipes waiting', count( $tr_pitches ), 'quest-core' ), count( $tr_pitches ) ) ); ?></h3>
		<?php foreach ( $tr_pitches as $tr_pid => $p ) :
			$tr_cid  = (int) $p['creator'];
			$tr_role = $roles[ $p['role'] ] ?? null;
			$tr_h    = '<input type="hidden" name="pitch" value="' . esc_attr( $tr_pid ) . '">';
			?>
			<article class="q-trade q-trade--pitch q-trade--yours">
				<header class="q-trade__head">
					<?php echo $tr_who( $tr_cid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="q-trade__role"><?php echo esc_html( $tr_role ? $tr_role['title'] : '' ); ?> <small class="q-muted"><?php echo esc_html( sprintf( /* translators: %s: pay */ __( '(you set %s)', 'quest-core' ), Quest_Finances::money( (int) ( $tr_role['pay'] ?? 0 ) ) ) ); ?></small></span>
					<span class="q-trade__state q-trade__state--you"><?php esc_html_e( 'Snipe', 'quest-core' ); ?></span>
				</header>
				<div class="q-trade__offer q-trade__offer--creator is-current">
					<span class="q-trade__by"><?php echo esc_html( Quest_Quests::name( $tr_cid ) ); ?> <small class="q-muted"><?php esc_html_e( 'sniped', 'quest-core' ); ?> · <?php echo esc_html( $tr_ago( (string) $p['at'] ) ); ?></small></span>
					<span class="q-trade__terms"><?php echo $tr_terms( $p ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<p class="q-trade__msg"><?php echo esc_html( $p['note'] ); ?></p>
				</div>
				<p class="q-trade__avail q-small"><?php echo $tr_free( $tr_cid ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				<?php $tr_sample_ids = array_map( 'intval', (array) $p['solos'] ); include __DIR__ . '/trade-samples.php'; ?>
				<footer class="q-trade__foot">
					<span class="q-muted q-small"><?php echo esc_html( $tr_left( Quest_Trades::expires_at( $p ) ) ); ?></span>
					<div class="q-trade__acts">
						<form method="post"><?php echo $nonce( 'trade_pitch_answer' ) . $tr_h; // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-btn q-btn--amber" type="submit" name="do" value="accept"><?php echo esc_html( sprintf( /* translators: %s: pay */ __( 'Confirm at %s', 'quest-core' ), Quest_Finances::money( (int) $p['pay'] ) ) ); ?></button></form>
						<?php echo $tr_counter( 'trade_pitch_answer', $tr_h . '<input type="hidden" name="do" value="counter">', $p, Quest_Trades::MAX_COUNTERS ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<form method="post" data-confirm="<?php esc_attr_e( 'Decline this snipe?', 'quest-core' ); ?>"><?php echo $nonce( 'trade_pitch_answer' ) . $tr_h; // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-linkbtn q-small" type="submit" name="do" value="decline"><?php esc_html_e( 'Decline', 'quest-core' ); ?></button></form>
					</div>
				</footer>
			</article>
		<?php endforeach; ?>
	<?php endif; ?>

	<?php if ( $tr_own ) :
		$tr_role = $roles[ $tr_own['role'] ] ?? null;
		?>
		<article class="q-trade q-trade--pitch">
			<header class="q-trade__head">
				<span class="q-trade__role"><?php echo esc_html( sprintf( /* translators: %s: role */ __( 'Your snipe for %s', 'quest-core' ), $tr_role ? $tr_role['title'] : '' ) ); ?></span>
				<span class="q-trade__state"><?php echo esc_html( sprintf( /* translators: %s: company */ __( 'Waiting for %s', 'quest-core' ), $co_name ) ); ?></span>
			</header>
			<div class="q-trade__offer q-trade__offer--creator is-current">
				<span class="q-trade__by"><?php esc_html_e( 'You', 'quest-core' ); ?> <small class="q-muted"><?php esc_html_e( 'sniped', 'quest-core' ); ?> · <?php echo esc_html( $tr_ago( (string) $tr_own['at'] ) ); ?></small></span>
				<span class="q-trade__terms"><?php echo $tr_terms( $tr_own ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<p class="q-trade__msg"><?php echo esc_html( $tr_own['note'] ); ?></p>
			</div>
			<footer class="q-trade__foot">
				<span class="q-muted q-small"><?php echo esc_html( $tr_left( Quest_Trades::expires_at( $tr_own ) ) ); ?></span>
				<div class="q-trade__acts">
					<form method="post" data-confirm="<?php esc_attr_e( 'Withdraw your snipe?', 'quest-core' ); ?>"><?php echo $nonce( 'trade_pitch_withdraw' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><input type="hidden" name="pitch" value="<?php echo esc_attr( $tr_own['id'] ); ?>"><button class="q-linkbtn q-small" type="submit"><?php esc_html_e( 'Withdraw snipe', 'quest-core' ); ?></button></form>
				</div>
			</footer>
		</article>
	<?php endif; ?>
</section>
