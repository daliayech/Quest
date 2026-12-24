<?php
/**
 * wp-admin → Quest Reports → Appeals. Included by admin-reports.php.
 * Vars: $rows (to answer), $closed (answered), and the helpers $person, $when, $text, $record.
 */
defined( 'ABSPATH' ) || exit;
?>
<p class="description" style="max-width:860px;"><?php esc_html_e( 'Suspended members who say the decision was wrong, the longest wait first. They see your answer when they sign in, and get it by email.', 'quest-core' ); ?></p>
<?php if ( ! $rows ) : ?><p><?php esc_html_e( 'No appeals to answer right now.', 'quest-core' ); ?></p><?php endif; ?>

<?php foreach ( $rows as $a ) :
	$member = (int) $a->user_id;
	$susp   = Quest_Sanctions::suspension( $member );
	?>
	<div class="card" style="max-width:860px;margin-top:16px;padding:12px 16px;">
		<h3 style="margin:.2em 0;">
			<?php echo $person( $member ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			<span style="font-weight:400;color:#646970;"><?php /* translators: %s: time span */ echo esc_html( sprintf( __( 'appealed %s ago', 'quest-core' ), human_time_diff( (int) strtotime( $a->created_at . ' UTC' ) ) ) ); ?></span>
		</h3>
		<table class="widefat striped" style="margin:8px 0;"><tbody>
			<tr><th style="width:170px;"><?php esc_html_e( 'Their appeal', 'quest-core' ); ?></th><td style="overflow-wrap:anywhere;"><?php echo $text( (string) $a->body ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td></tr>
			<tr><th><?php esc_html_e( 'The suspension', 'quest-core' ); ?></th><td>
				<?php echo esc_html( ucfirst( sprintf( /* translators: %s: "until 3 January" */ __( 'suspended %s', 'quest-core' ), Quest_Sanctions::until_text( $susp ) ) ) ); ?><br>
				<?php /* translators: 1: date, 2: staff member */ echo esc_html( sprintf( __( 'Given on %1$s by %2$s:', 'quest-core' ), wp_date( 'j M Y, H:i', (int) $susp['at'] ), Quest_Quests::name( (int) $susp['by'] ) ) ); ?>
				<?php echo $text( (string) $susp['reason'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td></tr>
			<tr><th><?php esc_html_e( 'The member', 'quest-core' ); ?></th><td><?php echo esc_html( $record( $member ) ); ?> · <a href="<?php echo esc_url( Quest_Records::member_url( $member, 'history' ) ); ?>"><?php esc_html_e( 'See their history and reports', 'quest-core' ); ?></a></td></tr>
		</tbody></table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="quest_appeal_decide">
			<input type="hidden" name="appeal" value="<?php echo (int) $a->id; ?>">
			<?php wp_nonce_field( 'quest_appeal_' . $a->id ); ?>
			<p><label><?php esc_html_e( 'Your answer (the member sees it). Needed if the suspension stays.', 'quest-core' ); ?><br>
				<textarea name="note" rows="2" maxlength="<?php echo (int) Quest_Sanctions::MAX_REASON; ?>" style="width:100%;"></textarea></label></p>
			<p style="display:flex;flex-wrap:wrap;gap:8px;">
				<button class="button button-primary" name="do" value="lift"><?php esc_html_e( 'Lift the suspension', 'quest-core' ); ?></button>
				<button class="button" name="do" value="keep"><?php esc_html_e( 'Keep the suspension', 'quest-core' ); ?></button>
			</p>
		</form>
	</div>
<?php endforeach; ?>

<?php if ( $closed ) : ?>
	<h2><?php esc_html_e( 'Answered', 'quest-core' ); ?></h2>
	<table class="widefat striped" style="max-width:1200px;">
		<thead><tr>
			<th><?php esc_html_e( 'When', 'quest-core' ); ?></th><th><?php esc_html_e( 'The member', 'quest-core' ); ?></th><th><?php esc_html_e( 'Their appeal', 'quest-core' ); ?></th><th><?php esc_html_e( 'Decision', 'quest-core' ); ?></th>
		</tr></thead>
		<tbody>
			<?php foreach ( $closed as $a ) : ?>
				<tr>
					<td><?php echo esc_html( $when( (string) $a->decided_at ) ); ?><?php if ( $a->decided_by ) : ?><br><?php echo esc_html( Quest_Quests::name( (int) $a->decided_by ) ); ?><?php endif; ?></td>
					<td><?php echo $person( (int) $a->user_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><br><span style="color:#646970;"><?php echo $text( (string) $a->reason ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></span></td>
					<td style="overflow-wrap:anywhere;"><?php echo $text( (string) $a->body ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
					<td><strong><?php echo esc_html( Quest_Appeals::outcome( $a ) ); ?></strong><?php if ( '' !== (string) $a->note ) : ?><br><?php echo $text( (string) $a->note ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
