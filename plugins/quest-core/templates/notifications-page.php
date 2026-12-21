<?php
/**
 * The signed-in member's notifications: /notifications/ (?unread=1, ?pg=2). Served by Quest_Notify::page().
 * Vars: $list {items, total}, $paged, $unread, $notice.
 */

defined( 'ABSPATH' ) || exit;

$pages = max( 1, (int) ceil( $list['total'] / Quest_Notify::PER_PAGE ) );
$base  = $unread ? array( 'unread' => 1 ) : array();
$count = Quest_Notify::unread( get_current_user_id() );
get_header();
?>
<div class="q-notifpage">
	<header class="q-notifpage__head">
		<h1><?php esc_html_e( 'Notifications', 'quest-core' ); ?></h1>
		<div class="q-notifpage__tools">
			<nav class="q-members__filters" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>">
				<a class="q-fchip" href="<?php echo esc_url( Quest_Notify::url() ); ?>"<?php echo $unread ? '' : ' aria-current="page"'; ?>><?php esc_html_e( 'All', 'quest-core' ); ?></a>
				<a class="q-fchip" href="<?php echo esc_url( Quest_Notify::url( array( 'unread' => 1 ) ) ); ?>"<?php echo $unread ? ' aria-current="page"' : ''; ?>>
					<?php
					/* translators: %s: number of unread notifications */
					echo esc_html( sprintf( __( 'Unread (%s)', 'quest-core' ), number_format_i18n( $count ) ) );
					?>
				</a>
			</nav>
			<?php if ( $count ) : ?>
				<form method="post">
					<?php wp_nonce_field( 'quest_notify_read_all', '_quest_nonce' ); ?>
					<input type="hidden" name="quest_action" value="notify_read_all">
					<button class="q-btn q-btn--ghost q-btn--small" type="submit"><?php esc_html_e( 'Mark all as read', 'quest-core' ); ?></button>
				</form>
			<?php endif; ?>
			<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Profiles::edit_url( 'notifications' ) ); ?>"><?php esc_html_e( 'Settings', 'quest-core' ); ?></a>
		</div>
	</header>

	<?php if ( ! $list['items'] ) : ?>
		<p class="q-panel q-notifpage__empty"><?php echo esc_html( $unread ? __( 'You have read everything.', 'quest-core' ) : __( 'No notifications yet. Deals, quest updates, orders and reviews will show up here.', 'quest-core' ) ); ?></p>
	<?php else : ?>
		<ul class="q-panel q-notif__list q-notifpage__list">
			<?php foreach ( $list['items'] as $n ) : ?>
				<li>
					<a class="q-notif__item<?php echo $n['unread'] ? ' is-unread' : ''; ?>" href="<?php echo esc_url( $n['url'] ); ?>">
						<span class="q-msgr__pic" style="--s:44px">
							<?php if ( $n['avatar'] ) : ?><img src="<?php echo esc_url( $n['avatar'] ); ?>" alt="" width="44" height="44"><?php else : ?><?php echo esc_html( $n['initial'] ); ?><?php endif; ?>
						</span>
						<span class="q-notif__text">
							<span><?php echo esc_html( $n['text'] ); ?></span>
							<time class="q-notif__ago" title="<?php echo esc_attr( $n['date'] ); ?>"><?php echo esc_html( $n['ago'] ); ?></time>
						</span>
						<?php if ( $n['unread'] ) : ?><span class="q-notif__dot"><span class="screen-reader-text"><?php esc_html_e( 'Unread', 'quest-core' ); ?></span></span><?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $pages > 1 ) : ?>
		<nav class="q-pager" aria-label="<?php esc_attr_e( 'Pages', 'quest-core' ); ?>">
			<?php if ( $paged > 1 ) : ?><a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Notify::url( $base + array( 'pg' => $paged - 1 ) ) ); ?>"><?php esc_html_e( 'Newer', 'quest-core' ); ?></a><?php endif; ?>
			<span class="q-muted"><?php /* translators: 1: page, 2: pages */ echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'quest-core' ), $paged, $pages ) ); ?></span>
			<?php if ( $paged < $pages ) : ?><a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Notify::url( $base + array( 'pg' => $paged + 1 ) ) ); ?>"><?php esc_html_e( 'Older', 'quest-core' ); ?></a><?php endif; ?>
		</nav>
	<?php endif; ?>
</div>
<?php
get_footer();
