<?php
/**
 * wp-admin → Quest Disputes: decide on reviews members say are unfair.
 * Vars: $view, $rows, $total, $page, $notice.
 */
defined( 'ABSPATH' ) || exit;

$base   = admin_url( 'admin.php?page=quest-disputes' );
$states = array(
	'kept'    => __( 'Review kept', 'quest-core' ),
	'hidden'  => __( 'Comment hidden', 'quest-core' ),
	'removed' => __( 'Review removed', 'quest-core' ),
	'gone'    => __( 'Closed: the review is gone (taken back or its work was deleted)', 'quest-core' ),
);
$person = function ( int $id ): string {
	$user = get_userdata( $id );
	return $user
		? '<a href="' . esc_url( Quest_Profiles::profile_url( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( $user->display_name ) . '</a>'
		: esc_html__( 'Former member', 'quest-core' );
};
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Disputes', 'quest-core' ); ?></h1>
	<?php Quest_Disputes::admin_switch( 'reviews' ); ?>
	<p class="description" style="max-width:860px;"><?php esc_html_e( 'Members send a review here when they think it is unfair. Read their reason, open the work to check it, then decide. Removing a review takes its scores out of the averages and reverses its rank points; the XP already earned is kept. Both members see your reason.', 'quest-core' ); ?></p>

	<?php if ( is_array( $notice ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<a class="nav-tab<?php echo 'open' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Waiting', 'quest-core' ); ?></a>
		<a class="nav-tab<?php echo 'closed' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', 'closed', $base ) ); ?>"><?php esc_html_e( 'Decided', 'quest-core' ); ?></a>
	</h2>

	<?php if ( ! $rows ) : ?>
		<p><?php echo 'open' === $view ? esc_html__( 'No disputes to decide right now.', 'quest-core' ) : esc_html__( 'Nothing decided yet.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $rows as $d ) :
		$copy    = json_decode( (string) $d->review, true );
		$copy    = is_array( $copy ) ? $copy : array();
		$scores  = (array) ( $copy['scores'] ?? array() );
		$labels  = Quest_Disputes::labels( $d->kind );
		$now     = 'open' === $d->status ? Quest_Disputes::review( $d->kind, (int) $d->object_id, (int) $d->party ) : null;
		$edited  = $now && $now['at'] !== $d->review_at;
		$upheld  = Quest_Disputes::upheld_against( (int) $d->writer );
		$lost    = Quest_Disputes::lost_by( (int) $d->subject );
		$exists  = (bool) get_post( (int) $d->object_id );
		$list    = function ( array $s ) use ( $labels ): string {
			$out = array();
			foreach ( $s as $k => $v ) {
				$out[] = esc_html( ( $labels[ $k ] ?? $k ) . ' ' . (int) $v . '/20' );
			}
			return implode( ' · ', $out );
		};
		?>
		<div class="card" style="max-width:860px;margin-top:16px;padding:12px 16px;">
			<h3 style="margin:.2em 0;">
				<?php echo $person( (int) $d->subject ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
				<?php esc_html_e( 'disputes a review by', 'quest-core' ); ?>
				<?php echo $person( (int) $d->writer ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
				<span style="font-weight:400;color:#646970;"><?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $d->created_at . ' UTC' ) ) ) ); ?></span>
			</h3>
			<table class="widefat striped" style="margin:8px 0;">
				<tbody>
					<tr><th style="width:170px;"><?php echo esc_html_x( 'About', 'subject', 'quest-core' ); ?></th><td><?php echo esc_html( Quest_Disputes::kind_label( $d->kind ) ); ?><?php if ( $exists ) : ?>: <a href="<?php echo esc_url( Quest_Disputes::object_url( $d->kind, (int) $d->object_id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( Quest_Disputes::object_title( $d->kind, (int) $d->object_id ) ); ?></a><?php endif; ?></td></tr>
					<tr><th><?php esc_html_e( 'Why it is unfair', 'quest-core' ); ?></th><td><?php echo wp_kses_post( nl2br( esc_html( (string) $d->reason ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Scores', 'quest-core' ); ?></th><td><?php echo $list( $scores ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><?php if ( $scores ) : ?><br><strong><?php /* translators: %s: average out of 20 */ echo esc_html( sprintf( __( 'Average %s/20', 'quest-core' ), number_format_i18n( array_sum( $scores ) / count( $scores ), 1 ) ) ); ?></strong><?php endif; ?></td></tr>
					<tr><th><?php esc_html_e( 'Comment', 'quest-core' ); ?></th><td><?php echo '' !== (string) ( $copy['text'] ?? '' ) ? wp_kses_post( nl2br( esc_html( $copy['text'] ) ) ) : '<em>' . esc_html__( 'No comment.', 'quest-core' ) . '</em>'; ?></td></tr>
					<?php if ( $edited ) : ?>
						<tr><th><?php esc_html_e( 'Edited since', 'quest-core' ); ?></th><td><?php echo $list( $now['scores'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><br><?php echo wp_kses_post( nl2br( esc_html( $now['text'] ) ) ); ?></td></tr>
					<?php endif; ?>
					<?php if ( $upheld || $lost ) : ?>
						<tr><th><?php esc_html_e( 'Past disputes', 'quest-core' ); ?></th><td>
							<?php if ( $upheld ) : ?><?php /* translators: %d: number of reviews */ echo esc_html( sprintf( _n( 'The reviewer had %d review hidden or removed.', 'The reviewer had %d reviews hidden or removed.', $upheld, 'quest-core' ), $upheld ) ); ?><br><?php endif; ?>
							<?php if ( $lost ) : ?><?php /* translators: %d: number of disputes */ echo esc_html( sprintf( _n( 'The member lost %d dispute.', 'The member lost %d disputes.', $lost, 'quest-core' ), $lost ) ); ?><?php endif; ?>
						</td></tr>
					<?php endif; ?>
					<?php if ( 'open' !== $d->status ) : ?>
						<tr><th><?php esc_html_e( 'Decision', 'quest-core' ); ?></th><td><strong><?php echo esc_html( $states[ $d->status ] ?? $d->status ); ?></strong>
							<?php if ( $d->decided_by ) : ?> · <?php echo esc_html( Quest_Quests::name( (int) $d->decided_by ) ); ?><?php endif; ?>
							<?php if ( $d->decided_at ) : ?> · <?php echo esc_html( wp_date( 'j M Y, H:i', (int) strtotime( $d->decided_at . ' UTC' ) ) ); ?><?php endif; ?>
							<?php if ( '' !== (string) $d->note ) : ?><br><?php echo wp_kses_post( nl2br( esc_html( $d->note ) ) ); ?><?php endif; ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( 'open' === $d->status ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="quest_dispute_decide">
					<input type="hidden" name="dispute" value="<?php echo (int) $d->id; ?>">
					<?php wp_nonce_field( 'quest_dispute_' . $d->id ); ?>
					<p><label><?php esc_html_e( 'Your reason (both members see it)', 'quest-core' ); ?><br>
						<textarea name="note" rows="2" required maxlength="500" style="width:100%;"></textarea></label></p>
					<p style="display:flex;flex-wrap:wrap;gap:8px;">
						<button class="button" name="decision" value="keep"><?php esc_html_e( 'Keep the review', 'quest-core' ); ?></button>
						<?php if ( $now && '' !== $now['text'] ) : ?>
							<button class="button" name="decision" value="hide"><?php esc_html_e( 'Hide the comment, keep the scores', 'quest-core' ); ?></button>
						<?php endif; ?>
						<button class="button button-primary" name="decision" value="remove" onclick="return confirm(this.dataset.ask);" data-ask="<?php esc_attr_e( 'Remove this review for good? This can’t be undone.', 'quest-core' ); ?>"><?php esc_html_e( 'Remove the review', 'quest-core' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<?php if ( $total > Quest_Disputes::PER_PAGE ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php echo wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', 'closed' === $view ? add_query_arg( 'view', 'closed', $base ) : $base ), 'format' => '', 'current' => $page, 'total' => (int) ceil( $total / Quest_Disputes::PER_PAGE ) ) ) ); ?>
		</div></div>
	<?php endif; ?>
</div>
