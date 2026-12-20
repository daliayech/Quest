<?php
/**
 * Tutorial pop-up (Quest_Tutorial). Opened by the "?" button in the top bar,
 * and by itself once after a member's first sign-in (data-q-tutorial-auto).
 *
 * @var array $steps
 * @var bool  $auto
 */

defined( 'ABSPATH' ) || exit;

$q_total = count( $steps );
?>
<dialog class="q-dialog q-tut" id="q-tutorial" aria-labelledby="q-tut-title-0" data-q-tutorial
	<?php echo $auto ? ' data-q-tutorial-auto' : ''; ?>
	data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_tutorial' ) ); ?>">
	<div class="q-tut__beam" aria-hidden="true"></div>
	<button type="button" class="q-dialog__close q-tut__x" data-q-tut-close aria-label="<?php esc_attr_e( 'Close the tutorial', 'quest-core' ); ?>">&times;</button>

	<?php foreach ( $steps as $q_i => $q_step ) : ?>
		<section class="q-tut__step" data-q-tut-step="<?php echo (int) $q_i; ?>"<?php echo $q_i ? ' hidden' : ''; ?> aria-labelledby="q-tut-title-<?php echo (int) $q_i; ?>">
			<div class="q-tut__art" aria-hidden="true">
				<?php if ( 'logo' === $q_step['icon'] ) : ?>
					<span class="q-tut__logo"><svg viewBox="0 0 300 290"><use href="#q-mark"/></svg></span>
				<?php else : ?>
					<span class="q-tut__icon"><?php echo Quest_Tutorial::icon( $q_step['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG paths. ?></span>
				<?php endif; ?>
				<span class="q-tut__ring"></span>
			</div>
			<p class="q-tut__kicker"><?php echo esc_html( $q_step['kicker'] ); ?> <span class="q-tut__count"><?php echo esc_html( sprintf( /* translators: 1: step number, 2: number of steps */ __( '%1$d / %2$d', 'quest-core' ), $q_i + 1, $q_total ) ); ?></span></p>
			<h2 class="q-tut__title" id="q-tut-title-<?php echo (int) $q_i; ?>"><?php echo esc_html( $q_step['title'] ); ?></h2>
			<p class="q-tut__text"><?php echo esc_html( $q_step['text'] ); ?></p>
			<?php if ( $q_step['points'] ) : ?>
				<ul class="q-tut__points">
					<?php foreach ( $q_step['points'] as $q_point ) : ?>
						<li><?php echo esc_html( $q_point ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>

	<div class="q-tut__foot">
		<div class="q-tut__dots" role="group" aria-label="<?php esc_attr_e( 'Tutorial steps', 'quest-core' ); ?>">
			<?php for ( $q_i = 0; $q_i < $q_total; $q_i++ ) : ?>
				<button type="button" class="q-tut__dot" data-q-tut-go="<?php echo (int) $q_i; ?>"<?php echo $q_i ? '' : ' aria-current="step"'; ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %d: step number */ __( 'Go to step %d', 'quest-core' ), $q_i + 1 ) ); ?>"></button>
			<?php endfor; ?>
		</div>
		<button type="button" class="q-btn q-btn--ghost" data-q-tut-prev hidden><?php esc_html_e( 'Back', 'quest-core' ); ?></button>
		<button type="button" class="q-btn" data-q-tut-next data-next="<?php esc_attr_e( 'Next', 'quest-core' ); ?>" data-done="<?php esc_attr_e( 'Let\'s go', 'quest-core' ); ?>"><?php esc_html_e( 'Next', 'quest-core' ); ?></button>
	</div>
</dialog>
