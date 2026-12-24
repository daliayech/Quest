<?php
/**
 * wp-admin → Quest Reports: what members flagged, past decisions, appeals, and accounts.
 * Vars: $view (open|closed|appeals|accounts), $rows, $closed (answered appeals), $total, $page, $notice, $member, $search, $found.
 */
defined( 'ABSPATH' ) || exit;

$kinds   = Quest_Reports::kinds();
$reasons = Quest_Reports::reasons();
$person  = function ( int $id ): string {
	$user = get_userdata( $id );
	return $user
		? '<a href="' . esc_url( Quest_Reports::admin_url( array( 'view' => 'accounts', 'member' => $id ) ) ) . '">' . esc_html( $user->display_name ) . '</a>'
		: esc_html__( 'Former member', 'quest-core' );
};
$when    = fn( string $utc ): string => wp_date( 'j M Y, H:i', (int) strtotime( $utc . ' UTC' ) );
$text    = fn( string $s ): string => nl2br( esc_html( $s ) );
$record  = function ( int $id ): string {
	$t = Quest_Sanctions::tally( $id );
	return sprintf(
		/* translators: 1: "2 warnings", 2: "1 suspension" */
		__( '%1$s, %2$s so far', 'quest-core' ),
		/* translators: %d: number of warnings */
		sprintf( _n( '%d warning', '%d warnings', $t['warning'], 'quest-core' ), $t['warning'] ),
		/* translators: %d: number of suspensions */
		sprintf( _n( '%d suspension', '%d suspensions', $t['suspension'], 'quest-core' ), $t['suspension'] )
	);
};
$work    = function ( int $id ): string {
	$w = Quest_Sanctions::open_work( $id );
	return array_sum( $w )
		/* translators: 1: number of quests, 2: number of orders */
		? sprintf( __( 'This member has paid work under way (Co-op quests: %1$d, orders: %2$d). A suspension stops them from delivering or approving it.', 'quest-core' ), $w['quests'], $w['orders'] )
		: '';
};
$options = function ( bool $none = true ): void {
	if ( $none ) {
		echo '<option value="">' . esc_html__( 'Nothing', 'quest-core' ) . '</option>';
	}
	echo '<option value="warn">' . esc_html__( 'Send a warning', 'quest-core' ) . '</option>';
	foreach ( Quest_Sanctions::lengths() as $days => $label ) {
		echo '<option value="' . (int) $days . '">' . esc_html( $label ) . '</option>';
	}
};
$tab     = function ( string $key, string $label ) use ( $view ): void {
	echo '<a class="nav-tab' . ( $key === $view ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Quest_Reports::admin_url( 'open' === $key ? array() : array( 'view' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
};
$appeals = Quest_Appeals::waiting();
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Reports', 'quest-core' ); ?></h1>

	<?php if ( is_array( $notice ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<?php $tab( 'open', __( 'Waiting', 'quest-core' ) ); ?>
		<?php $tab( 'closed', __( 'Decided', 'quest-core' ) ); ?>
		<?php $tab( 'appeals', __( 'Appeals', 'quest-core' ) . ( $appeals ? ' (' . number_format_i18n( count( $appeals ) ) . ')' : '' ) ); ?>
		<?php $tab( 'accounts', __( 'Accounts', 'quest-core' ) ); ?>
	</h2>

	<?php if ( 'open' === $view ) : ?>
		<p class="description" style="max-width:860px;"><?php esc_html_e( 'Things members flagged, the most reported first. The reported member sees your reason, but never who reported them. Everyone who reported it is told whether you acted.', 'quest-core' ); ?></p>
		<?php if ( ! $rows ) : ?><p><?php esc_html_e( 'No reports to decide right now.', 'quest-core' ); ?></p><?php endif; ?>

		<?php foreach ( $rows as $g ) :
			$kind    = (string) $g->kind;
			$object  = (int) $g->object_id;
			$subject = (int) $g->subject;
			$list    = array_filter( Quest_Reports::reports_on( $kind, $object ), fn( $r ) => (int) $r->id <= (int) $g->upto );
			$last    = end( $list );
			$copy    = $last ? json_decode( (string) $last->copy, true ) : array();
			$copy    = is_array( $copy ) ? $copy : array();
			if ( 'message' === $kind && $last ) {
				Quest_Read_Log::add( 'report', $object, $subject, (int) $last->reporter, 1 + count( (array) ( $copy['before'] ?? array() ) ) );
			}
			$now     = Quest_Reports::target( $kind, $object );
			$can     = Quest_Sanctions::can_sanction( $subject );
			$busy    = $can ? $work( $subject ) : '';
			$susp    = Quest_Sanctions::suspension( $subject );
			$fid     = 'qr-' . $kind . '-' . $object;
			?>
			<div class="card" style="max-width:860px;margin-top:16px;padding:12px 16px;">
				<h3 style="margin:.2em 0;">
					<?php echo esc_html( $kinds[ $kind ] ?? $kind ); ?> · <?php echo $person( $subject ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
					<span style="font-weight:400;color:#646970;"><?php /* translators: 1: number of reports, 2: time span */ echo esc_html( sprintf( _n( '%1$d report, %2$s ago', '%1$d reports, first one %2$s ago', (int) $g->n, 'quest-core' ), (int) $g->n, human_time_diff( (int) strtotime( $g->first_at . ' UTC' ) ) ) ); ?></span>
				</h3>
				<table class="widefat striped" style="margin:8px 0;">
					<tbody>
						<tr><th style="width:170px;"><?php esc_html_e( 'What was reported', 'quest-core' ); ?></th><td>
							<?php foreach ( (array) ( $copy['before'] ?? array() ) as $m ) : ?>
								<div style="color:#646970;"><strong><?php echo esc_html( Quest_Quests::name( (int) $m['sender'] ) ); ?>:</strong> <?php echo '' !== $m['body'] ? $text( (string) $m['body'] ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></div>
							<?php endforeach; ?>
							<?php if ( ! empty( $copy['before'] ) ) : ?><div style="border-left:3px solid #b32d2e;padding-left:8px;margin-top:6px;"><strong><?php echo esc_html( Quest_Quests::name( $subject ) ); ?>:</strong><?php else : ?><div><?php endif; ?>
								<?php echo $text( (string) ( $copy['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></div>
							<?php if ( ! empty( $copy['media'] ) && $now ) : ?>
								<?php if ( preg_match( '/\.(mp4|webm)$/i', $copy['media'] ) ) : ?>
									<video src="<?php echo esc_url( $copy['media'] ); ?>" controls preload="metadata" style="max-width:320px;max-height:240px;margin-top:8px;"></video>
								<?php else : ?>
									<a href="<?php echo esc_url( $copy['media'] ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $copy['media'] ); ?>" alt="" style="max-width:320px;max-height:240px;margin-top:8px;"></a>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( 'message' === $kind && Quest_Records::message_url( $object ) ) : ?>
								<p><a class="button" href="<?php echo esc_url( Quest_Records::message_url( $object ) ); ?>"><?php esc_html_e( 'Read the whole conversation', 'quest-core' ); ?></a></p>
							<?php endif; ?>
							<?php if ( ! $now ) : ?>
								<p><em><?php esc_html_e( 'It is no longer on the site. This is the copy saved with the report.', 'quest-core' ); ?></em></p>
							<?php elseif ( $now['text'] !== (string) ( $copy['text'] ?? '' ) ) : ?>
								<p><em><?php esc_html_e( 'Changed since. Now:', 'quest-core' ); ?></em><br><?php echo $text( $now['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></p>
							<?php endif; ?>
							<?php if ( $now && $now['url'] ) : ?><p><a href="<?php echo esc_url( $now['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it on the site', 'quest-core' ); ?></a></p><?php endif; ?>
						</td></tr>
						<tr><th><?php esc_html_e( 'Why', 'quest-core' ); ?></th><td>
							<?php foreach ( $list as $r ) :
								$bad = Quest_Reports::dismissed_by( (int) $r->reporter );
								?>
								<div style="margin-bottom:6px;"><strong><?php echo esc_html( $reasons[ $r->reason ] ?? $r->reason ); ?></strong> · <?php echo $person( (int) $r->reporter ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
									<?php if ( $bad ) : ?><span style="color:#646970;">(<?php /* translators: %d: number of reports */ echo esc_html( sprintf( _n( '%d earlier report found nothing wrong', '%d earlier reports found nothing wrong', $bad, 'quest-core' ), $bad ) ); ?>)</span><?php endif; ?>
									<?php if ( '' !== (string) $r->details ) : ?><br><?php echo $text( (string) $r->details ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><?php endif; ?></div>
							<?php endforeach; ?>
						</td></tr>
						<?php if ( $can ) : ?>
							<tr><th><?php esc_html_e( 'The member', 'quest-core' ); ?></th><td><?php echo esc_html( $record( $subject ) ); ?><?php if ( $susp ) : ?> · <strong><?php /* translators: %s: "until 3 January" */ echo esc_html( sprintf( __( 'suspended %s', 'quest-core' ), Quest_Sanctions::until_text( $susp ) ) ); ?></strong><?php endif; ?>
								<?php if ( '' !== $busy ) : ?><br><?php echo esc_html( $busy ); ?><?php endif; ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="quest_report_decide">
					<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
					<input type="hidden" name="object" value="<?php echo (int) $object; ?>">
					<input type="hidden" name="upto" value="<?php echo (int) $g->upto; ?>">
					<?php wp_nonce_field( 'quest_report_' . $kind . '_' . $object ); ?>
					<?php if ( $now && 'profile' !== $kind ) : ?>
						<p><label><input type="checkbox" name="remove" value="1" checked> <?php esc_html_e( 'Take it down', 'quest-core' ); ?></label></p>
					<?php endif; ?>
					<?php if ( $can ) : ?>
						<p><label for="<?php echo esc_attr( $fid ); ?>"><?php esc_html_e( 'And for the member:', 'quest-core' ); ?></label>
							<select name="account" id="<?php echo esc_attr( $fid ); ?>"><?php $options(); ?></select></p>
					<?php endif; ?>
					<p><label><?php esc_html_e( 'Your reason (the member sees it)', 'quest-core' ); ?><br>
						<textarea name="note" rows="2" maxlength="<?php echo (int) Quest_Sanctions::MAX_REASON; ?>" style="width:100%;"></textarea></label></p>
					<p style="display:flex;flex-wrap:wrap;gap:8px;">
						<button class="button button-primary" name="do" value="act"><?php esc_html_e( 'Take action', 'quest-core' ); ?></button>
						<button class="button" name="do" value="dismiss"><?php esc_html_e( 'Nothing wrong', 'quest-core' ); ?></button>
					</p>
				</form>
			</div>
		<?php endforeach; ?>

	<?php elseif ( 'closed' === $view ) : ?>
		<p class="description"><?php esc_html_e( 'Content you took down is kept for 30 days, and can be put back until then.', 'quest-core' ); ?></p>
		<table class="widefat striped" style="max-width:1200px;">
			<thead><tr>
				<th><?php esc_html_e( 'Decided', 'quest-core' ); ?></th><th><?php esc_html_e( 'What', 'quest-core' ); ?></th><th><?php esc_html_e( 'Report', 'quest-core' ); ?></th><th><?php esc_html_e( 'Decision', 'quest-core' ); ?></th><th></th>
			</tr></thead>
			<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="5"><?php esc_html_e( 'Nothing decided yet.', 'quest-core' ); ?></td></tr><?php endif; ?>
				<?php foreach ( $rows as $r ) :
					$copy = json_decode( (string) $r->copy, true );
					if ( 'message' === $r->kind ) {
						Quest_Read_Log::add( 'report', (int) $r->object_id, (int) $r->subject, (int) $r->reporter, 1 );
					}
					?>
					<tr>
						<td><?php echo esc_html( $when( (string) $r->decided_at ) ); ?><br><?php echo esc_html( Quest_Quests::name( (int) $r->decided_by ) ); ?></td>
						<td><?php echo esc_html( $kinds[ $r->kind ] ?? $r->kind ); ?> · <?php echo $person( (int) $r->subject ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><br><span style="color:#646970;"><?php echo esc_html( wp_trim_words( (string) ( $copy['text'] ?? '' ), 20 ) ); ?></span></td>
						<td><?php echo esc_html( $reasons[ $r->reason ] ?? $r->reason ); ?> · <?php echo $person( (int) $r->reporter ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
						<td><strong><?php echo esc_html( Quest_Reports::outcome( $r ) ); ?></strong><?php if ( '' !== (string) $r->note ) : ?><br><?php echo $text( (string) $r->note ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><?php endif; ?></td>
						<td><?php if ( $r->removed ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="quest_report_restore">
								<input type="hidden" name="report" value="<?php echo (int) $r->id; ?>">
								<?php wp_nonce_field( 'quest_report_restore_' . $r->id ); ?>
								<button class="button"><?php esc_html_e( 'Put it back', 'quest-core' ); ?></button>
							</form>
						<?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

	<?php elseif ( 'appeals' === $view ) : ?>
		<?php include QUEST_CORE_DIR . 'templates/admin-appeals.php'; ?>

	<?php else : ?>
		<p class="description" style="max-width:860px;"><?php esc_html_e( 'Find a member to see their record, or to warn or suspend them without a report. A suspended member can sign in but only sees your reason and a form to appeal, and others can’t find their profile, posts, services or open quests.', 'quest-core' ); ?></p>
		<form method="get" style="margin:12px 0;">
			<input type="hidden" name="page" value="quest-reports"><input type="hidden" name="view" value="accounts">
			<label class="screen-reader-text" for="qr-q"><?php esc_html_e( 'Name or email', 'quest-core' ); ?></label>
			<input type="search" id="qr-q" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name or email', 'quest-core' ); ?>">
			<button class="button"><?php esc_html_e( 'Find', 'quest-core' ); ?></button>
		</form>

		<?php if ( '' !== $search ) : ?>
			<ul>
				<?php if ( ! $found ) : ?><li><?php esc_html_e( 'Nobody found.', 'quest-core' ); ?></li><?php endif; ?>
				<?php foreach ( $found as $u ) : ?><li><?php echo $person( $u->ID ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?> · <?php echo esc_html( $u->user_email ); ?></li><?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( $member && get_userdata( $member ) ) :
			$susp = Quest_Sanctions::suspension( $member );
			$busy = $work( $member );
			$log  = Quest_Sanctions::history( $member );
			$what = array( 'warning' => __( 'Warning', 'quest-core' ), 'suspension' => __( 'Suspension', 'quest-core' ), 'lifted' => __( 'Suspension lifted', 'quest-core' ) );
			?>
			<div class="card" style="max-width:860px;padding:12px 16px;">
				<h2 style="margin:.2em 0;"><?php echo esc_html( Quest_Quests::name( $member ) ); ?> <a style="font-size:13px;font-weight:400;" href="<?php echo esc_url( Quest_Profiles::profile_url( $member ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See profile', 'quest-core' ); ?></a> · <a style="font-size:13px;font-weight:400;" href="<?php echo esc_url( Quest_Records::member_url( $member ) ); ?>"><?php esc_html_e( 'Full record', 'quest-core' ); ?></a></h2>
				<p><?php echo $susp ? '<strong>' . esc_html( ucfirst( sprintf( /* translators: %s: "until 3 January" */ __( 'suspended %s', 'quest-core' ), Quest_Sanctions::until_text( $susp ) ) ) ) . '</strong>' : esc_html__( 'Active account', 'quest-core' ); ?> · <?php echo esc_html( $record( $member ) ); ?></p>
				<?php if ( in_array( $member, array_map( fn( $a ) => (int) $a->user_id, $appeals ), true ) ) : ?><p><a href="<?php echo esc_url( Quest_Reports::admin_url( array( 'view' => 'appeals' ) ) ); ?>"><?php esc_html_e( 'This member appealed: read it and answer', 'quest-core' ); ?></a></p><?php endif; ?>
				<?php if ( '' !== $busy ) : ?><p><?php echo esc_html( $busy ); ?></p><?php endif; ?>
				<?php if ( $log ) : ?>
					<table class="widefat striped"><tbody>
						<?php foreach ( $log as $l ) : ?>
							<tr><td style="width:150px;"><?php echo esc_html( $when( (string) $l->created_at ) ); ?></td>
								<td><strong><?php echo esc_html( $what[ $l->kind ] ?? $l->kind ); ?></strong><?php if ( 'suspension' === $l->kind ) : ?> (<?php echo $l->days ? esc_html( sprintf( /* translators: %d: days */ _n( '%d day', '%d days', (int) $l->days, 'quest-core' ), (int) $l->days ) ) : esc_html__( 'until lifted', 'quest-core' ); ?>)<?php endif; ?> · <?php echo esc_html( Quest_Quests::name( (int) $l->by_user ) ); ?>
									<?php if ( '' !== (string) $l->reason ) : ?><br><?php echo $text( (string) $l->reason ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?><?php endif; ?></td></tr>
						<?php endforeach; ?>
					</tbody></table>
				<?php endif; ?>
				<?php if ( Quest_Sanctions::can_sanction( $member ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="quest_sanction">
						<input type="hidden" name="member" value="<?php echo (int) $member; ?>">
						<?php wp_nonce_field( 'quest_sanction_' . $member ); ?>
						<?php if ( $susp ) : ?>
							<p><button class="button button-primary" name="account" value="lift"><?php esc_html_e( 'Lift the suspension now', 'quest-core' ); ?></button></p>
						<?php else : ?>
							<p><label for="qr-account"><?php esc_html_e( 'Action', 'quest-core' ); ?></label> <select name="account" id="qr-account"><?php $options( false ); ?></select></p>
							<p><label><?php esc_html_e( 'Your reason (the member sees it)', 'quest-core' ); ?><br><textarea name="note" rows="2" required maxlength="<?php echo (int) Quest_Sanctions::MAX_REASON; ?>" style="width:100%;"></textarea></label></p>
							<p><button class="button button-primary"><?php esc_html_e( 'Confirm', 'quest-core' ); ?></button></p>
						<?php endif; ?>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Suspended now', 'quest-core' ); ?></h2>
		<table class="widefat striped" style="max-width:860px;"><tbody>
			<?php if ( ! Quest_Sanctions::active() ) : ?><tr><td><?php esc_html_e( 'No account is suspended.', 'quest-core' ); ?></td></tr><?php endif; ?>
			<?php foreach ( Quest_Sanctions::active() as $id => $s ) : ?>
				<tr><td><?php echo $person( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td><td><?php echo esc_html( Quest_Sanctions::until_text( $s ) ); ?></td><td><?php echo $text( (string) $s['reason'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td></tr>
			<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>

	<?php if ( $total > Quest_Reports::PER_PAGE ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php echo wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', Quest_Reports::admin_url( 'open' === $view ? array() : array( 'view' => $view ) ) ), 'format' => '', 'current' => $page, 'total' => (int) ceil( $total / Quest_Reports::PER_PAGE ) ) ) ); ?>
		</div></div>
	<?php endif; ?>
</div>
