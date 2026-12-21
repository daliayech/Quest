<?php
/**
 * Leaderboards page: /leaderboards/ (Overall) and /leaderboards/{category}/.
 * The top 100 creators by rank points, then Overall rating (XP doesn't count).
 * A theme can override this file with quest/leaderboards.php.
 */

defined( 'ABSPATH' ) || exit;

$board   = Quest_Leaderboards::viewed();
$boards  = Quest_Leaderboards::boards();
$data    = Quest_Leaderboards::board( $board );
$rows    = $data['rows'];
$viewer  = get_current_user_id();
$is_me   = 'creator' === Quest_Accounts::role_of( $viewer );
$me      = $is_me ? Quest_Leaderboards::standing( $viewer, $board ) : null;
$badge   = 'overall' === $board ? 'lb_overall:0' : 'lb_' . $board . ':0';
$cards   = array();
foreach ( $rows as $row ) {
	$user = get_userdata( (int) $row['id'] );
	if ( $user ) {
		$cards[] = Quest_Members::card( $user ) + $row;
	}
}

get_header();
?>
<div class="q-lb">
	<header class="q-lb__head">
		<h1><?php esc_html_e( 'Leaderboards', 'quest-core' ); ?></h1>
		<p class="q-muted"><?php esc_html_e( 'The top 100 creators, ranked by rank points from their reviews, then by Overall rating. XP and levels don’t count. Number 1 of each board holds its badge and title for as long as they stay on top.', 'quest-core' ); ?></p>
		<nav class="q-lb__boards" aria-label="<?php esc_attr_e( 'Leaderboard', 'quest-core' ); ?>">
			<?php foreach ( $boards as $key => $label ) : ?>
				<a class="q-fchip<?php echo 'overall' === $key ? ' q-fchip--overall' : ''; ?>" href="<?php echo esc_url( Quest_Leaderboards::url( $key ) ); ?>"<?php echo $key === $board ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	</header>

	<?php if ( $me ) : ?>
		<p class="q-lb__me" role="status">
			<?php
			if ( $me['pos'] ) {
				/* translators: 1: position, 2: board name */
				echo esc_html( sprintf( __( 'You are number %1$s on the %2$s leaderboard.', 'quest-core' ), number_format_i18n( $me['pos'] ), $boards[ $board ] ) );
			} elseif ( $me['need'] ) {
				/* translators: %s: rank points */
				echo esc_html( sprintf( _n( 'You’re not in the top 100 yet: %s more rank point would get you in.', 'You’re not in the top 100 yet: %s more rank points would get you in.', $me['need'], 'quest-core' ), number_format_i18n( $me['need'] ) ) );
			} elseif ( 'overall' !== $board && ! in_array( Quest_Leaderboards::board_id( $board ), Quest_Leaderboards::categories_of( $viewer ), true ) ) {
				esc_html_e( 'You’re not on this board: add a specialty from this category to your profile to join it.', 'quest-core' );
			} else {
				esc_html_e( 'You’ll appear here after your first review.', 'quest-core' );
			}
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! $cards ) : ?>
		<section class="q-empty"><p><?php esc_html_e( 'No one is ranked on this board yet. Creators appear after their first review.', 'quest-core' ); ?></p></section>
	<?php else : ?>
		<ol class="q-lb__podium" aria-label="<?php esc_attr_e( 'Top 3', 'quest-core' ); ?>">
			<?php foreach ( array_slice( $cards, 0, 3 ) as $i => $m ) : ?>
				<li class="q-panel q-lb__pod q-lb__pod--<?php echo esc_attr( (string) ( $i + 1 ) ); ?><?php echo $m['id'] === $viewer ? ' is-me' : ''; ?>">
					<span class="q-lb__place" aria-label="<?php /* translators: %d: position */ echo esc_attr( sprintf( __( 'Number %d', 'quest-core' ), $i + 1 ) ); ?>"><?php echo esc_html( (string) ( $i + 1 ) ); ?></span>
					<a class="q-lb__pic q-dock__pic--<?php echo esc_attr( $m['border'] ); ?>" href="<?php echo esc_url( $m['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php if ( $m['avatar'] ) : ?><img src="<?php echo esc_url( $m['avatar'] ); ?>" alt="" width="84" height="84" loading="lazy"><?php else : ?><?php echo esc_html( $m['initial'] ); ?><?php endif; ?></a>
					<a class="q-lb__name" href="<?php echo esc_url( $m['url'] ); ?>"><?php echo esc_html( $m['name'] ); ?></a>
					<?php if ( $m['line'] ) : ?><span class="q-lb__line"><?php echo esc_html( $m['line'] ); ?></span><?php endif; ?>
					<span class="q-rankchip q-rankchip--<?php echo esc_attr( $m['border'] ); ?>"><?php echo esc_html( $m['rank'] ); ?></span>
					<span class="q-lb__nums"><b class="q-num"><?php echo esc_html( number_format_i18n( $m['points'] ) ); ?></b> <?php esc_html_e( 'rank points', 'quest-core' ); ?> · <b class="q-num"><?php echo esc_html( (string) $m['overall'] ); ?></b>/100</span>
					<?php if ( 0 === $i && $m['points'] > 0 ) : ?>
						<span class="q-lb__badge"><?php echo Quest_Badges::art( $badge, 44 ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from fixed art. ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>

		<?php if ( count( $cards ) > 3 ) : ?>
			<div class="q-panel q-lb__wrap">
				<table class="q-lb__table">
					<caption class="screen-reader-text"><?php /* translators: %s: board name */ echo esc_html( sprintf( __( '%s leaderboard, places 4 to 100', 'quest-core' ), $boards[ $board ] ) ); ?></caption>
					<thead>
						<tr>
							<th scope="col" class="q-lb__pos">#</th>
							<th scope="col"><?php esc_html_e( 'Creator', 'quest-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rank', 'quest-core' ); ?></th>
							<th scope="col" class="q-lb__n"><?php esc_html_e( 'Rank points', 'quest-core' ); ?></th>
							<th scope="col" class="q-lb__n"><?php esc_html_e( 'Overall', 'quest-core' ); ?></th>
							<th scope="col" class="q-lb__n"><?php esc_html_e( 'Reviews', 'quest-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $cards, 3, null, true ) as $i => $m ) : ?>
							<tr<?php echo $m['id'] === $viewer ? ' class="is-me"' : ''; ?>>
								<td class="q-lb__pos q-num"><?php echo esc_html( number_format_i18n( $i + 1 ) ); ?></td>
								<td>
									<a class="q-lb__who" href="<?php echo esc_url( $m['url'] ); ?>">
										<span class="q-lb__mini q-dock__pic--<?php echo esc_attr( $m['border'] ); ?>"><?php if ( $m['avatar'] ) : ?><img src="<?php echo esc_url( $m['avatar'] ); ?>" alt="" width="36" height="36" loading="lazy"><?php else : ?><?php echo esc_html( $m['initial'] ); ?><?php endif; ?></span>
										<span><b><?php echo esc_html( $m['name'] ); ?></b><?php if ( $m['line'] ) : ?><span class="q-lb__line"><?php echo esc_html( $m['line'] ); ?></span><?php endif; ?></span>
									</a>
								</td>
								<td><span class="q-rankchip q-rankchip--<?php echo esc_attr( $m['border'] ); ?>"><?php echo esc_html( $m['rank'] ); ?></span></td>
								<td class="q-lb__n q-num"><?php echo esc_html( number_format_i18n( $m['points'] ) ); ?></td>
								<td class="q-lb__n q-num"><?php echo esc_html( (string) $m['overall'] ); ?><span class="q-muted">/100</span></td>
								<td class="q-lb__n q-num"><?php echo esc_html( number_format_i18n( $m['reviews'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php if ( $data['total'] > Quest_Leaderboards::TOP ) : ?>
			<p class="q-muted q-lb__more"><?php /* translators: %s: number of ranked creators */ echo esc_html( sprintf( __( 'Showing the top 100 of %s ranked creators.', 'quest-core' ), number_format_i18n( $data['total'] ) ) ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
<?php
get_footer();
