<?php
/**
 * Availability calendar: this month and the next 3 (4 months).
 * Vars: $member_id, optional $editable (owner: days become buttons that open the day panel).
 */
defined( 'ABSPATH' ) || exit;

$tz    = wp_timezone();
$first = new DateTimeImmutable( 'first day of this month', $tz );
$months = 4;
$days  = Quest_Availability::days( $member_id, $first->format( 'Y-m-d' ), (int) $first->diff( $first->modify( "+{$months} months" ) )->days );
$today = wp_date( 'Y-m-d' );
$editable = ! empty( $editable );
$notes = Quest_Availability::notes( $member_id, $editable );
$start_of_week = (int) get_option( 'start_of_week', 1 );
$labels = array(
	'available'   => __( 'Available', 'quest-core' ),
	'off'         => __( 'Day off', 'quest-core' ),
	'unavailable' => __( 'Unavailable', 'quest-core' ),
	'booked'      => __( 'On a quest', 'quest-core' ),
);
?>
<div class="q-cal<?php echo $editable ? ' q-cal--edit' : ''; ?>">
	<?php for ( $m = 0; $m < $months; $m++ ) :
		$month = $first->modify( "+{$m} month" );
		$lead  = ( (int) $month->format( 'w' ) - $start_of_week + 7 ) % 7;
		?>
		<div class="q-cal__month">
			<p class="q-cal__title"><?php echo esc_html( wp_date( 'F Y', $month->setTime( 12, 0 )->getTimestamp() ) ); ?></p>
			<div class="q-cal__grid">
				<?php for ( $w = 0; $w < 7; $w++ ) : ?>
					<span class="q-cal__dow"><?php echo esc_html( mb_substr( $GLOBALS['wp_locale']->get_weekday_abbrev( $GLOBALS['wp_locale']->get_weekday( ( $w + $start_of_week ) % 7 ) ), 0, 2 ) ); ?></span>
				<?php endfor; ?>
				<?php for ( $b = 0; $b < $lead; $b++ ) : ?>
					<span class="q-cal__blank"></span>
				<?php endfor; ?>
				<?php for ( $d = 1, $n = (int) $month->format( 't' ); $d <= $n; $d++ ) :
					$date   = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $d )->format( 'Y-m-d' );
					$status = $days[ $date ] ?? 'off';
					$past   = $date < $today;
					?>
					<?php
					$note    = $past ? null : ( $notes[ $date ] ?? null );
					$classes = 'q-cal__day is-' . ( $past ? 'past' : $status ) . ( $date === $today ? ' is-today' : '' ) . ( $note ? ' has-note' : '' );
					$title   = $past ? '' : $labels[ $status ] . ( $note ? ' · ' . $note['note'] : '' );
					?>
					<?php if ( $editable && ! $past && 'booked' !== $status ) : ?>
						<button type="button" class="<?php echo esc_attr( $classes ); ?>" title="<?php echo esc_attr( $title ); ?>"
							data-day="<?php echo esc_attr( $date ); ?>"
							data-day-label="<?php echo esc_attr( wp_date( 'l j F Y', ( new DateTimeImmutable( $date . ' 12:00', $tz ) )->getTimestamp() ) ); ?>"
							data-status="<?php echo esc_attr( $status ); ?>"
							data-note="<?php echo esc_attr( $note['note'] ?? '' ); ?>"
							data-public="<?php echo ! empty( $note['public'] ) ? '1' : ''; ?>"><?php echo esc_html( $d ); ?></button>
					<?php else : ?>
						<span class="<?php echo esc_attr( $classes ); ?>" title="<?php echo esc_attr( $title ); ?>"><?php echo esc_html( $d ); ?></span>
					<?php endif; ?>
				<?php endfor; ?>
			</div>
		</div>
	<?php endfor; ?>
	<ul class="q-cal__legend">
		<?php foreach ( $labels as $key => $label ) : ?>
			<li><span class="q-cal__swatch is-<?php echo esc_attr( $key ); ?>"></span><?php echo esc_html( $label ); ?></li>
		<?php endforeach; ?>
	</ul>
</div>
