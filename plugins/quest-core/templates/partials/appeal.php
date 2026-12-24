<?php
/**
 * The appeal part of the suspended page: the form, or where the appeal stands.
 * Vars: $s (the suspension), $appeal { can, last, again }, $form { error, text }.
 */
defined( 'ABSPATH' ) || exit;

$last = $appeal['last'];
$day  = fn( string $utc ): string => wp_date( 'j F Y', (int) strtotime( $utc . ' UTC' ) );
?>
<section class="q-appeal">
	<?php if ( $last && 'open' === $last->status ) : ?>
		<h2><?php esc_html_e( 'Your appeal is with the Quest team', 'quest-core' ); ?></h2>
		<p><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'You sent it on %s. We answer here and by email.', 'quest-core' ), $day( (string) $last->created_at ) ) ); ?></p>
		<blockquote><?php echo nl2br( esc_html( (string) $last->body ) ); ?></blockquote>
	<?php elseif ( $last && 'rejected' === $last->status ) : ?>
		<h2><?php esc_html_e( 'Your appeal was turned down', 'quest-core' ); ?></h2>
		<p><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'The Quest team looked again on %s, and the suspension stays:', 'quest-core' ), $day( (string) $last->decided_at ) ) ); ?></p>
		<blockquote><?php echo nl2br( esc_html( (string) $last->note ) ); ?></blockquote>
		<?php if ( $appeal['again'] ) : ?>
			<p class="q-muted"><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'You can appeal again from %s.', 'quest-core' ), wp_date( 'j F Y', $appeal['again'] ) ) ); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( $appeal['can'] ) : ?>
		<h2><?php echo $last ? esc_html__( 'Appeal again', 'quest-core' ) : esc_html__( 'Think this is a mistake?', 'quest-core' ); ?></h2>
		<form method="post" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php wp_nonce_field( 'quest_appeal', '_quest_nonce' ); ?>
			<input type="hidden" name="quest_action" value="appeal">
			<?php if ( '' !== $form['error'] ) : ?><p class="q-alert" id="q-appeal-error" role="alert"><?php echo esc_html( $form['error'] ); ?></p><?php endif; ?>
			<div class="q-field">
				<label for="q-appeal"><?php esc_html_e( 'Tell the Quest team why', 'quest-core' ); ?></label>
				<textarea id="q-appeal" name="appeal" rows="6" required minlength="<?php echo (int) Quest_Appeals::MIN_TEXT; ?>" maxlength="<?php echo (int) Quest_Appeals::MAX_TEXT; ?>" aria-describedby="q-appeal-hint<?php echo '' !== $form['error'] ? ' q-appeal-error' : ''; ?>"<?php echo '' !== $form['error'] ? ' aria-invalid="true" autofocus' : ''; ?>><?php echo esc_textarea( $form['text'] ); ?></textarea>
				<p class="q-muted" id="q-appeal-hint"><?php
					echo (int) $s['until']
						? esc_html__( 'You can appeal once, so say what happened and why the decision should change.', 'quest-core' )
						/* translators: %d: days */
						: esc_html( sprintf( __( 'Say what happened and why the decision should change. If we turn it down, you can appeal again after %d days.', 'quest-core' ), Quest_Appeals::AGAIN_DAYS ) );
				?></p>
			</div>
			<button class="q-btn" type="submit"><?php esc_html_e( 'Send my appeal', 'quest-core' ); ?></button>
		</form>
	<?php endif; ?>
</section>
