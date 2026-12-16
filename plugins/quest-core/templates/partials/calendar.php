<?php
/**
 * Availability calendar: this month and the next 3 (4 months). Vars: $member_id.
 */
defined( 'ABSPATH' ) || exit;

$tz    = wp_timezone();
$first = new DateTimeImmutable( 'first day of this month', $tz );
$months = 4;
$days  = Quest_Availability::days( $member_id, $first->format( 'Y-m-d' ), (int) $first->diff( $first->modify( "+{$months} months" ) )->days );
$today = wp_date( 'Y-m-d' );
$start_of_week = (int) get_option( 'start_of_week', 1 );
$labels = array(
	'available'   => __( 'Available', 'quest-core' ),
	'off'         => __( 'Day off', 'quest-core' ),
	'unavailable' => __( 'Unavailable', 'quest-core' ),
	'booked'      => __( 'On a quest', 'quest-core' ),
);
?>
<div class="q-cal">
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
					<span class="q-cal__day is-<?php echo esc_attr( $past ? 'past' : $status ); ?><?php echo $date === $today ? ' is-today' : ''; ?>" title="<?php echo esc_attr( $past ? '' : $labels[ $status ] ); ?>"><?php echo esc_html( $d ); ?></span>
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
