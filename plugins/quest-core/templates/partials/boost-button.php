<?php
/**
 * "Boost" button and its pop-up, shown to the owner of an item (Quest_Boosts::button()).
 *
 * @var string      $boost_kind
 * @var int         $boost_obj
 * @var string      $boost_cls
 * @var object|null $running
 * @var object|null $waiting a paid boost that starts later
 */

defined( 'ABSPATH' ) || exit;

$b_uid    = get_current_user_id();
$b_kinds  = Quest_Boosts::kinds();
$b_dialog = 'q-boost-' . $boost_kind . '-' . $boost_obj;
$b_wallet = Quest_Coins::balance( $b_uid );
$b_disc   = Quest_Boosts::discount( $b_uid );
$b_block  = $running || $waiting ? '' : Quest_Boosts::blocked( $b_uid, $boost_kind, $boost_obj );
$b_fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$b_min    = wp_date( 'Y-m-d\TH:i', time() + 10 * MINUTE_IN_SECONDS );
$b_max    = wp_date( 'Y-m-d\TH:i', time() + Quest_Boosts::AHEAD * DAY_IN_SECONDS );
?>
<button type="button" class="<?php echo esc_attr( $boost_cls ); ?> q-boostbtn<?php echo $running || $waiting ? ' is-on' : ''; ?>" data-q-open="<?php echo esc_attr( $b_dialog ); ?>">
	<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2c3 3 4.5 6.5 4.5 10.5L12 17l-4.5-4.5C7.5 8.5 9 5 12 2z"/><path d="M7.5 12.5 5 15l2 2M16.5 12.5 19 15l-2 2M10 20l2 2 2-2"/></svg>
	<?php echo esc_html( $running ? __( 'Boosted', 'quest-core' ) : ( $waiting ? __( 'Boost scheduled', 'quest-core' ) : __( 'Boost', 'quest-core' ) ) ); ?>
</button>
<dialog class="q-dialog q-finder q-boost" id="<?php echo esc_attr( $b_dialog ); ?>" aria-labelledby="<?php echo esc_attr( $b_dialog ); ?>-t">
	<div class="q-dialog__head">
		<h2 id="<?php echo esc_attr( $b_dialog ); ?>-t"><?php /* translators: %s: what is boosted, e.g. Profile */ echo esc_html( sprintf( __( 'Boost: %s', 'quest-core' ), $b_kinds[ $boost_kind ]['label'] ) ); ?></h2>
		<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>
	<p class="q-boost__item"><b><?php echo esc_html( Quest_Boosts::title( $boost_kind, $boost_obj ) ); ?></b></p>
	<p class="q-muted q-small"><?php echo esc_html( sprintf( /* translators: %s: where it shows */ __( 'Shows with a “Recommended” label in reserved spots: %s It only shows to people whose search it matches. Boosts never change XP, ranks, ratings or leaderboards.', 'quest-core' ), $b_kinds[ $boost_kind ]['where'] ) ); ?></p>
	<?php if ( $running ) : ?>
		<?php $b_end = strtotime( $running->ends_at . ' UTC' ); ?>
		<div class="q-boost__live">
			<p><b><?php esc_html_e( 'Running now', 'quest-core' ); ?></b> · <?php /* translators: %s: date and time */ echo esc_html( sprintf( __( 'until %s', 'quest-core' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $b_end ) ) ); ?></p>
			<p class="q-num"><?php /* translators: 1: views, 2: target, 3: clicks */ echo esc_html( sprintf( __( '%1$s of %2$s views · %3$s clicks', 'quest-core' ), number_format_i18n( (int) $running->views ), number_format_i18n( (int) $running->target ), number_format_i18n( (int) $running->clicks ) ) ); ?></p>
			<a href="<?php echo esc_url( Quest_Coins::url() . '#boosts' ); ?>"><?php esc_html_e( 'See all your boosts', 'quest-core' ); ?></a>
		</div>
	<?php elseif ( $waiting ) : ?>
		<div class="q-boost__live">
			<p><b><?php esc_html_e( 'Scheduled', 'quest-core' ); ?></b> · <?php /* translators: 1: start, 2: end */ echo esc_html( sprintf( __( 'from %1$s until %2$s', 'quest-core' ), wp_date( $b_fmt, strtotime( $waiting->starts_at . ' UTC' ) ), wp_date( $b_fmt, strtotime( $waiting->ends_at . ' UTC' ) ) ) ); ?></p>
			<p class="q-small q-muted"><?php esc_html_e( 'The coins are already paid. Cancel before it starts and every coin comes back.', 'quest-core' ); ?></p>
			<form method="post" action="<?php echo esc_url( Quest_Coins::url() ); ?>">
				<input type="hidden" name="quest_coins_form" value="1">
				<input type="hidden" name="do" value="boost">
				<input type="hidden" name="when" value="cancel">
				<input type="hidden" name="boost" value="<?php echo esc_attr( (string) $waiting->id ); ?>">
				<?php wp_nonce_field( 'quest_coins', 'quest_coins_nonce' ); ?>
				<button type="submit" class="q-btn q-btn--ghost q-btn--small"><?php esc_html_e( 'Cancel the boost and get the coins back', 'quest-core' ); ?></button>
			</form>
		</div>
	<?php elseif ( $b_block ) : ?>
		<p class="q-alert"><?php echo esc_html( $b_block ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( Quest_Coins::url() ); ?>">
			<input type="hidden" name="quest_coins_form" value="1">
			<input type="hidden" name="do" value="boost">
			<input type="hidden" name="kind" value="<?php echo esc_attr( $boost_kind ); ?>">
			<input type="hidden" name="object" value="<?php echo esc_attr( (string) $boost_obj ); ?>">
			<?php wp_nonce_field( 'quest_coins', 'quest_coins_nonce' ); ?>
			<fieldset class="q-boost__days">
				<legend><?php esc_html_e( 'How long', 'quest-core' ); ?></legend>
				<?php foreach ( Quest_Boosts::DAYS as $i => $d ) :
					$b_price = Quest_Boosts::price( $b_uid, $boost_kind, $d );
					$b_full  = Quest_Boosts::get( "{$boost_kind}_{$d}" );
					?>
					<label class="q-boost__day<?php echo $b_price > $b_wallet ? ' is-short' : ''; ?>">
						<input type="radio" name="days" value="<?php echo esc_attr( (string) $d ); ?>" <?php checked( 1 === $i ); ?> <?php disabled( $b_price > $b_wallet ); ?>>
						<span class="q-boost__len"><?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day', '%d days', $d, 'quest-core' ), $d ) ); ?></span>
						<span class="q-boost__price q-num">
							<?php if ( $b_price < $b_full ) : ?><s><?php echo esc_html( number_format_i18n( $b_full ) ); ?></s> <?php endif; ?>
							<?php /* translators: %s: coins */ echo esc_html( sprintf( __( '%s coins', 'quest-core' ), number_format_i18n( $b_price ) ) ); ?>
						</span>
						<span class="q-boost__aim q-small q-muted"><?php /* translators: %s: views */ echo esc_html( sprintf( __( 'aims for %s views', 'quest-core' ), number_format_i18n( $b_price * Quest_Boosts::get( 'views_per_coin' ) ) ) ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<fieldset class="q-boost__when">
				<legend><?php esc_html_e( 'When it starts', 'quest-core' ); ?></legend>
				<label><input type="radio" name="when" value="now" checked> <?php esc_html_e( 'Right now', 'quest-core' ); ?></label>
				<label><input type="radio" name="when" value="later"> <?php esc_html_e( 'Later, on', 'quest-core' ); ?></label>
				<input type="datetime-local" name="starts_at" class="q-input" min="<?php echo esc_attr( $b_min ); ?>" max="<?php echo esc_attr( $b_max ); ?>" value="<?php echo esc_attr( $b_min ); ?>" aria-label="<?php esc_attr_e( 'Start day and time', 'quest-core' ); ?>" data-q-boost-at>
				<span class="q-small q-muted"><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Pick a time in the next %d days, for example when you launch something. The coins are paid now; cancel before it starts to get them all back.', 'quest-core' ), Quest_Boosts::AHEAD ) ); ?></span>
			</fieldset>
			<?php if ( $b_disc ) : ?>
				<p class="q-small q-boost__perk"><?php /* translators: %d: percent */ echo esc_html( sprintf( __( 'Your rank gives you %d%% off.', 'quest-core' ), $b_disc ) ); ?></p>
			<?php endif; ?>
			<p class="q-boost__wallet"><span class="q-coin" aria-hidden="true"></span> <?php /* translators: %s: coins */ echo esc_html( sprintf( __( 'You have %s coins', 'quest-core' ), number_format_i18n( $b_wallet ) ) ); ?> · <a href="<?php echo esc_url( Quest_Coins::url() . '#packs' ); ?>"><?php esc_html_e( 'Get coins', 'quest-core' ); ?></a></p>
			<p class="q-small q-muted"><?php /* translators: %d: percent */ echo esc_html( sprintf( __( 'If the site is quiet and the boost ends below %d%% of its views, the coins for the missing views come back.', 'quest-core' ), Quest_Boosts::get( 'refund_below' ) ) ); ?></p>
			<div class="q-boost__go">
				<button type="button" class="q-btn q-btn--ghost" data-q-close><?php esc_html_e( 'Cancel', 'quest-core' ); ?></button>
				<button type="submit" class="q-btn"><?php esc_html_e( 'Start the boost', 'quest-core' ); ?></button>
			</div>
		</form>
	<?php endif; ?>
</dialog>
