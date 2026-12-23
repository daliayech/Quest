<?php
/**
 * Reviews box on a completed Co-op quest's page.
 *
 * Expects from quest-page.php: $qid, $uid, $is_co, $on_team, $co_name, $nonce, $pic.
 */

defined( 'ABSPATH' ) || exit;

$team       = Quest_Coop_Reviews::team( $qid );
$of_creator = Quest_Coop_Reviews::of_creators( $qid );
$of_company = Quest_Coop_Reviews::of_company( $qid );
$shown      = Quest_Coop_Reviews::shown( $qid );
$days       = Quest_Coop_Reviews::days_to_reveal( $qid );
$c_stats    = Quest_Rewards::stat_keys( 'creator' );
$k_stats    = Quest_Rewards::stat_keys( 'company' );

/** Score inputs, out of 20, with a live average. */
$score_fields = function ( array $stats ): string {
	$out = '<div class="q-rvform__scores" data-q-scores>';
	foreach ( $stats as $k => $label ) {
		$out .= '<label class="q-rvform__score"><span>' . esc_html( $label ) . '</span><span class="q-rvform__in"><input type="number" name="score[' . esc_attr( $k ) . ']" min="0" max="20" step="1" inputmode="numeric" required placeholder="—"><i>/20</i></span></label>';
	}
	$out .= '</div><p class="q-rvform__avg q-muted q-small" data-q-avg data-label="' . esc_attr__( 'Average: %s/20', 'quest-core' ) . '"></p>';
	return $out;
};

/** A sent review: scores and text. */
$show_review = function ( array $r, array $labels, string $from ) : string {
	$out = '<div class="q-rv"><p class="q-rv__from">' . esc_html( $from ) . ' <span class="q-rv__avg q-num">' . esc_html( number_format_i18n( Quest_Coop_Reviews::average( $r['scores'] ), 1 ) ) . '/20</span></p><ul class="q-rv__scores">';
	foreach ( $r['scores'] as $k => $v ) {
		$out .= '<li><span>' . esc_html( $labels[ $k ] ?? $k ) . '</span><b class="q-num">' . (int) $v . '</b><i style="--v:' . (int) $v . '" aria-hidden="true"></i></li>';
	}
	$out .= '</ul>';
	if ( '' !== trim( (string) $r['text'] ) ) {
		$out .= '<blockquote class="q-rv__text">' . wp_kses_post( wpautop( esc_html( (string) $r['text'] ) ) ) . '</blockquote>';
	}
	return $out . '</div>';
};
$wait_note = $days > 0
	/* translators: %d: days */
	? sprintf( _n( 'Reviews show when both sides have rated, or in %d day at the latest.', 'Reviews show when both sides have rated, or in %d days at the latest.', $days, 'quest-core' ), $days )
	: __( 'Reviews show when both sides have rated.', 'quest-core' );
?>
<section class="q-panel q-qrev" id="reviews">
	<div class="q-ov__head">
		<h2 class="q-panel__title"><?php esc_html_e( 'Reviews and assessments', 'quest-core' ); ?></h2>
	</div>
	<p class="q-muted q-small q-qpage__note"><?php echo esc_html( $wait_note ); ?> <?php esc_html_e( 'Sent reviews can’t be edited, but you can take yours back.', 'quest-core' ); ?></p>

	<?php if ( $is_co ) : ?>
		<ul class="q-qrev__list">
			<?php foreach ( $team as $cid => $role ) :
				$mine  = $of_creator[ $cid ] ?? null;
				$back  = $of_company[ $cid ] ?? null;
				$open  = isset( $shown[ $cid ] );
				$gone  = Quest_Coop_Reviews::is_gone( $qid, (int) $cid, 'coop_creator' );
				$lost  = Quest_Coop_Reviews::is_gone( $qid, (int) $cid, 'coop_company' );
				?>
				<li class="q-qrev__item">
					<p class="q-qrev__who"><span class="q-post__pic"><?php echo $pic( $cid, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><b><?php echo esc_html( Quest_Quests::name( $cid ) ); ?></b> <span class="q-muted q-small"><?php echo esc_html( $role['title'] ); ?></span></span>
						<?php if ( $open && $mine ) : ?><span class="q-pill q-pill--amber q-num">+<?php echo esc_html( number_format_i18n( (int) $shown[ $cid ]['xp'] ) ); ?> XP</span><?php endif; ?>
					</p>
					<?php if ( $gone ) : ?>
						<p class="q-qrev__wait"><?php esc_html_e( 'Your review of this creator was removed. Its scores no longer count.', 'quest-core' ); ?></p>
					<?php elseif ( ! $mine ) : ?>
						<form method="post" class="q-rvform" data-confirm="<?php esc_attr_e( 'Send this review? You can’t edit it afterwards.', 'quest-core' ); ?>">
							<?php echo $nonce( 'review_coop_creator' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<input type="hidden" name="creator" value="<?php echo (int) $cid; ?>">
							<p class="q-field__label"><?php /* translators: %s: creator */ echo esc_html( sprintf( __( 'Score %s out of 20 on each stat', 'quest-core' ), Quest_Quests::name( $cid ) ) ); ?></p>
							<?php echo $score_fields( $c_stats ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Assessment', 'quest-core' ); ?></span>
								<textarea name="text" rows="4" required minlength="<?php echo (int) Quest_Coop_Reviews::MIN_TEXT; ?>" maxlength="3000" placeholder="<?php esc_attr_e( 'What went well, what could be better, would you hire them again?', 'quest-core' ); ?>"></textarea></label>
							<button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Send review', 'quest-core' ); ?></button>
						</form>
					<?php else : ?>
						<?php echo $show_review( $mine, $c_stats, __( 'Your review', 'quest-core' ) ) . Quest_Disputes::controls( 'coop_creator', $qid, (int) $cid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php endif; ?>
					<?php if ( $mine || $gone ) : ?>
						<?php if ( $open && $back ) : ?>
							<?php echo $show_review( $back, $k_stats, sprintf( /* translators: %s: creator */ __( '%s rated you', 'quest-core' ), Quest_Quests::name( $cid ) ) ) . Quest_Disputes::controls( 'coop_company', $qid, (int) $cid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php elseif ( $lost ) : ?>
							<p class="q-qrev__wait"><?php /* translators: %s: creator */ echo esc_html( sprintf( __( '%s’s rating of you was removed.', 'quest-core' ), Quest_Quests::name( $cid ) ) ); ?></p>
						<?php elseif ( ! $open ) : ?>
							<p class="q-qrev__wait"><?php /* translators: %s: creator */ echo esc_html( sprintf( __( 'Waiting for %s to rate you. Your review stays hidden until then.', 'quest-core' ), Quest_Quests::name( $cid ) ) ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

	<?php elseif ( $on_team && isset( $team[ $uid ] ) ) :
		$mine = $of_company[ $uid ] ?? null;
		$got  = $of_creator[ $uid ] ?? null;
		$open = isset( $shown[ $uid ] );
		$gone = Quest_Coop_Reviews::is_gone( $qid, $uid, 'coop_company' );
		$lost = Quest_Coop_Reviews::is_gone( $qid, $uid, 'coop_creator' );
		?>
		<div class="q-qrev__item">
			<?php if ( $open && $got ) : ?>
				<p class="q-qrev__earned">
					<span class="q-pill q-pill--amber q-num">+<?php echo esc_html( number_format_i18n( (int) $shown[ $uid ]['xp'] ) ); ?> XP</span>
					<span class="q-pill q-num"><?php echo esc_html( sprintf( /* translators: %s: signed number */ __( '%s rank points', 'quest-core' ), ( $shown[ $uid ]['points'] > 0 ? '+' : '' ) . number_format_i18n( (int) $shown[ $uid ]['points'] ) ) ); ?></span>
				</p>
				<?php echo $show_review( $got, $c_stats, sprintf( /* translators: %s: company */ __( '%s’s assessment of you', 'quest-core' ), $co_name ) ) . Quest_Disputes::controls( 'coop_creator', $qid, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php elseif ( $lost ) : ?>
				<p class="q-qrev__wait"><?php /* translators: 1: company, 2: XP */ echo esc_html( sprintf( __( '%1$s’s review of you was removed. Its scores and rank points no longer count, and you keep the %2$s XP.', 'quest-core' ), $co_name, number_format_i18n( (int) ( $shown[ $uid ]['xp'] ?? 0 ) ) ) ); ?></p>
			<?php elseif ( $gone ) : ?>
			<?php elseif ( $mine ) : ?>
				<p class="q-qrev__wait"><?php /* translators: %s: company */ echo esc_html( sprintf( __( 'Waiting for %s’s review of you. Your rating stays hidden until then.', 'quest-core' ), $co_name ) ); ?></p>
			<?php else : ?>
				<p class="q-qrev__wait"><?php echo $got ? esc_html( sprintf( /* translators: %s: company */ __( '%s has reviewed you. Rate them to see your review, scores and XP.', 'quest-core' ), $co_name ) ) : esc_html__( 'Rate the company. You see their review of you once both sides have rated.', 'quest-core' ); ?></p>
			<?php endif; ?>

			<?php if ( $gone ) : ?>
				<p class="q-qrev__wait"><?php esc_html_e( 'Your rating of the company was removed. Its scores no longer count.', 'quest-core' ); ?></p>
			<?php elseif ( ! $mine ) : ?>
				<form method="post" class="q-rvform" data-confirm="<?php esc_attr_e( 'Send this rating? You can’t edit it afterwards.', 'quest-core' ); ?>">
					<?php echo $nonce( 'review_coop_company' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<p class="q-field__label"><?php /* translators: %s: company */ echo esc_html( sprintf( __( 'Rate %s out of 20', 'quest-core' ), $co_name ) ); ?></p>
					<?php echo $score_fields( $k_stats ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Comment (optional)', 'quest-core' ); ?></span>
						<textarea name="text" rows="3" maxlength="3000" placeholder="<?php esc_attr_e( 'How was the brief, the feedback, the deadlines?', 'quest-core' ); ?>"></textarea></label>
					<button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Send rating', 'quest-core' ); ?></button>
				</form>
			<?php else : ?>
				<?php echo $show_review( $mine, $k_stats, __( 'Your rating of the company', 'quest-core' ) ) . Quest_Disputes::controls( 'coop_company', $qid, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</section>
