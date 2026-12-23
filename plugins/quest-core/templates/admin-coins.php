<?php
/**
 * wp-admin > Quest Coins: every coin and boost number, plus a member's coin history,
 * with tools to add coins, take coins back (with a reason the member sees) and freeze a wallet.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookups.
$member_q = sanitize_text_field( wp_unslash( $_GET['find'] ?? '' ) );
$member   = absint( $_GET['member'] ?? 0 );
// phpcs:enable
if ( ! $member && '' !== $member_q ) {
	$u      = get_user_by( 'login', $member_q ) ?: get_user_by( 'email', $member_q ) ?: get_user_by( 'slug', sanitize_title( $member_q ) );
	$member = $u ? (int) $u->ID : 0;
}
$fields = Quest_Coins::fields();
$groups = Quest_Coins::groups();
$saved  = get_option( Quest_Coins::OPTION, array() );
$post   = admin_url( 'admin-post.php' );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Coins', 'quest-core' ); ?></h1>
	<?php if ( ! empty( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Saved.', 'quest-core' ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'A member\'s wallet', 'quest-core' ); ?></h2>
	<form method="get">
		<input type="hidden" name="page" value="quest-coins">
		<input type="search" name="find" value="<?php echo esc_attr( $member_q ); ?>" placeholder="<?php esc_attr_e( 'Username, email or profile name', 'quest-core' ); ?>" class="regular-text">
		<?php submit_button( __( 'Find', 'quest-core' ), 'secondary', '', false ); ?>
	</form>
	<?php if ( $member && get_userdata( $member ) ) :
		$w      = Quest_Coins::wallet( $member );
		$frozen = Quest_Coins::frozen( $member );
		global $wpdb;
		$t    = Quest_Finances::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND coins <> 0 AND ( is_sample = 0 OR method = 'test' ) ORDER BY id DESC LIMIT 50", $member ) ); // phpcs:ignore WordPress.DB
		$rows = Quest_I18n::replay_rows( $rows ?: array(), 'description' );
		?>
		<div class="card" style="max-width:none">
			<h3><a href="<?php echo esc_url( Quest_Profiles::profile_url( $member ) ); ?>"><?php echo esc_html( get_userdata( $member )->display_name ); ?></a>
				· <?php /* translators: 1: balance, 2: earned, 3: bought */ echo esc_html( sprintf( __( '%1$s coins (%2$s earned, %3$s bought)', 'quest-core' ), number_format_i18n( $w['balance'] ), number_format_i18n( $w['earned'] ), number_format_i18n( $w['bought'] ) ) ); ?>
				<?php if ( $frozen ) : ?> · <strong style="color:#b32d2e"><?php esc_html_e( 'Frozen', 'quest-core' ); ?></strong><?php endif; ?></h3>
			<form method="post" action="<?php echo esc_url( $post ); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
				<input type="hidden" name="action" value="quest_coins_admin">
				<input type="hidden" name="user" value="<?php echo esc_attr( (string) $member ); ?>">
				<?php wp_nonce_field( 'quest_coins_admin' ); ?>
				<label><?php esc_html_e( 'Coins', 'quest-core' ); ?> <input type="number" name="coins" min="1" step="1" style="width:90px"></label>
				<label><?php esc_html_e( 'Reason (the member sees it in Finances)', 'quest-core' ); ?> <input type="text" name="reason" class="regular-text" maxlength="160"></label>
				<button class="button" name="do" value="give"><?php esc_html_e( 'Add coins', 'quest-core' ); ?></button>
				<button class="button" name="do" value="take"><?php esc_html_e( 'Take coins back', 'quest-core' ); ?></button>
				<?php if ( $frozen ) : ?>
					<button class="button" name="do" value="unfreeze"><?php esc_html_e( 'Unfreeze wallet', 'quest-core' ); ?></button>
				<?php else : ?>
					<button class="button" name="do" value="freeze"><?php esc_html_e( 'Freeze wallet', 'quest-core' ); ?></button>
				<?php endif; ?>
			</form>
			<table class="widefat striped" style="margin-top:12px">
				<thead><tr><th><?php esc_html_e( 'Date', 'quest-core' ); ?></th><th><?php esc_html_e( 'What', 'quest-core' ); ?></th><th><?php esc_html_e( 'Kind', 'quest-core' ); ?></th><th><?php esc_html_e( 'Coins', 'quest-core' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr><td><?php echo esc_html( Quest_Finances::date( $r->created_at ) ); ?></td><td><?php echo esc_html( $r->description ); ?></td><td><?php echo esc_html( ( Quest_Finances::types()[ $r->type ]['label'] ?? $r->type ) . ( $r->method ? ' · ' . $r->method : '' ) ); ?></td><td><?php echo esc_html( ( $r->coins > 0 ? '+' : '' ) . number_format_i18n( (int) $r->coins ) ); ?></td></tr>
					<?php endforeach; ?>
					<?php if ( ! $rows ) : ?><tr><td colspan="4"><?php esc_html_e( 'No coin movements yet.', 'quest-core' ); ?></td></tr><?php endif; ?>
				</tbody>
			</table>
		</div>
	<?php elseif ( '' !== $member_q ) : ?>
		<p><?php esc_html_e( 'No member found.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Possible like rings', 'quest-core' ); ?></h2>
	<p class="description"><?php /* translators: 1: percent, 2: interactions */ echo esc_html( sprintf( __( 'Checked once a day. A member is listed when, over the last 14 days, at least %1$d%% of their likes, comments, scores and follows (and at least %2$d of them) went to one or two accounts that do the same back. Listed members get no streak or mission coins. Work coins are not touched. The flag lifts by itself when the pattern stops; “Looks fine” keeps paying them.', 'quest-core' ), Quest_Coins::get( 'ring_share' ), Quest_Coins::get( 'ring_min' ) ) ); ?></p>
	<?php $rings = Quest_Coin_Guard::flagged(); ?>
	<table class="widefat striped" style="max-width:900px">
		<thead><tr><th><?php esc_html_e( 'Member', 'quest-core' ); ?></th><th><?php esc_html_e( 'Mostly with', 'quest-core' ); ?></th><th><?php esc_html_e( 'Same network or device', 'quest-core' ); ?></th><th><?php esc_html_e( 'Flagged', 'quest-core' ); ?></th><th></th></tr></thead>
		<tbody>
			<?php foreach ( $rings as $rid => $r ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'quest-coins', 'member' => $rid ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( get_the_author_meta( 'display_name', $rid ) ); ?></a></td>
					<td><?php echo esc_html( implode( ', ', array_map( fn( $o ) => get_the_author_meta( 'display_name', (int) $o ), (array) $r['with'] ) ) ); ?></td>
					<td><?php echo esc_html( array_filter( (array) $r['with'], fn( $o ) => Quest_Coin_Guard::same( $rid, (int) $o ) ) ? __( 'Yes', 'quest-core' ) : __( 'No', 'quest-core' ) ); ?></td>
					<td><?php echo esc_html( Quest_Finances::date( (string) $r['at'] ) ); ?><?php if ( ! empty( $r['cleared'] ) ) : ?> · <em><?php esc_html_e( 'cleared, paying again', 'quest-core' ); ?></em><?php endif; ?></td>
					<td><?php if ( empty( $r['cleared'] ) ) : ?>
						<form method="post" action="<?php echo esc_url( $post ); ?>">
							<input type="hidden" name="action" value="quest_coins_admin">
							<input type="hidden" name="do" value="clear_ring">
							<input type="hidden" name="user" value="<?php echo esc_attr( (string) $rid ); ?>">
							<?php wp_nonce_field( 'quest_coins_admin' ); ?>
							<button class="button button-small"><?php esc_html_e( 'Looks fine', 'quest-core' ); ?></button>
						</form>
					<?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $rings ) : ?><tr><td colspan="5"><?php esc_html_e( 'Nobody is flagged.', 'quest-core' ); ?></td></tr><?php endif; ?>
		</tbody>
	</table>

	<form method="post" action="<?php echo esc_url( $post ); ?>">
		<input type="hidden" name="action" value="quest_coins_admin">
		<input type="hidden" name="do" value="settings">
		<?php wp_nonce_field( 'quest_coins_admin' ); ?>
		<?php foreach ( $groups as $g => $title ) : ?>
			<h2><?php echo esc_html( $title ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $f ) :
					if ( $f[2] !== $g ) {
						continue;
					}
					?>
					<tr><th scope="row"><label for="qc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
						<td><input id="qc-<?php echo esc_attr( $key ); ?>" type="number" min="0" step="1" name="f[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) Quest_Coins::get( $key ) ); ?>" class="small-text">
							<?php if ( isset( $saved[ $key ] ) && (int) $saved[ $key ] !== $f[1] ) : ?><span class="description"><?php /* translators: %d: default */ echo esc_html( sprintf( __( 'Starting value: %d', 'quest-core' ), $f[1] ) ); ?></span><?php endif; ?></td></tr>
				<?php endforeach; ?>
			</table>
		<?php endforeach; ?>
		<h2><?php esc_html_e( 'Boosts', 'quest-core' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( Quest_Boosts::field_labels() as $key => $label ) : ?>
				<tr><th scope="row"><label for="qb-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input id="qb-<?php echo esc_attr( $key ); ?>" type="number" min="0" step="1" name="b[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) Quest_Boosts::get( $key ) ); ?>" class="small-text"></td></tr>
			<?php endforeach; ?>
		</table>
		<?php submit_button(); ?>
	</form>
</div>
