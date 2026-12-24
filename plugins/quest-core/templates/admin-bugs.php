<?php
/**
 * wp-admin → Quest Bugs. Vars: $view ('open'|'fixed'), $page, $counts, $rows.
 */
defined( 'ABSPATH' ) || exit;

$q_tabs = array(
	'open'  => _x( 'To fix', 'bug', 'quest-core' ),
	'fixed' => _x( 'Fixed', 'bug', 'quest-core' ),
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Bugs', 'quest-core' ); ?></h1>
	<p style="font-size:14px;"><?php esc_html_e( 'Sent with the bug button at the top of every page.', 'quest-core' ); ?></p>
	<nav class="nav-tab-wrapper" style="margin-bottom:16px;">
		<?php foreach ( $q_tabs as $q_key => $q_label ) : ?>
			<a class="nav-tab<?php echo $q_key === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Bugs::admin_url( 'open' === $q_key ? array() : array( 'view' => $q_key ) ) ); ?>"<?php echo $q_key === $view ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $q_label . ' (' . number_format_i18n( $counts[ $q_key ] ) . ')' ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $rows ) : ?>
		<p style="font-size:14px;"><?php echo 'open' === $view ? esc_html__( 'No bugs to fix.', 'quest-core' ) : esc_html__( 'No bug is marked as fixed yet.', 'quest-core' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $rows as $b ) : ?>
		<div class="card" style="max-width:900px;margin:0 0 12px;padding:14px 18px;">
			<p style="margin:0 0 10px;font-size:14px;overflow-wrap:anywhere;"><?php echo nl2br( esc_html( $b->body ) ); ?></p>
			<p style="margin:0 0 4px;"><b><?php echo esc_html( Quest_Quests::name( (int) $b->user_id ) ); ?></b> · <?php
				/* translators: %s: how long ago, e.g. "2 hours" */
				echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $b->created_at . ' UTC' ) ) ) );
				if ( '' !== $b->page ) :
					?> · <a href="<?php echo esc_url( $b->page ); ?>" dir="ltr" style="overflow-wrap:anywhere;"><?php echo esc_html( $b->page ); ?></a><?php
				endif;
			?></p>
			<p class="description" dir="ltr" style="margin:0 0 12px;overflow-wrap:anywhere;"><?php echo esc_html( implode( ' · ', array_filter( array( $b->screen, $b->lang, 'v' . $b->version, $b->browser ) ) ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="quest_bug_status">
				<input type="hidden" name="bug" value="<?php echo (int) $b->id; ?>">
				<input type="hidden" name="to" value="<?php echo 'open' === $view ? 'fixed' : 'open'; ?>">
				<?php wp_nonce_field( 'quest_bug_' . (int) $b->id ); ?>
				<button class="button<?php echo 'open' === $view ? ' button-primary' : ''; ?>"><?php echo 'open' === $view ? esc_html__( 'Mark as fixed', 'quest-core' ) : esc_html__( 'Not fixed: open it again', 'quest-core' ); ?></button>
			</form>
		</div>
	<?php endforeach; ?>
	<?php
	echo wp_kses_post( (string) paginate_links( array(
		'base'    => add_query_arg( 'paged', '%#%', Quest_Bugs::admin_url( 'open' === $view ? array() : array( 'view' => $view ) ) ),
		'format'  => '',
		'current' => $page,
		'total'   => (int) ceil( $counts[ $view ] / Quest_Bugs::PER_PAGE ),
	) ) );
	?>
</div>
