<?php
/**
 * Coins and missions: /coins/
 * Wallet, today's missions and streak, weekly missions, first steps, test coin packs,
 * boosts with their results, and the coin history.
 */

defined( 'ABSPATH' ) || exit;

$uid     = get_current_user_id();
$role    = Quest_Accounts::role_of( $uid );
$wallet  = Quest_Coins::wallet( $uid );
$notice  = Quest_Profiles::take_notice();
$frozen  = Quest_Coins::frozen( $uid );
$day     = Quest_Coins::day_state( $uid );
$week    = Quest_Coins::week_state( $uid );
$streak  = Quest_Coins::streak( $uid );
$m_all   = Quest_Coins::missions( $role );
$w_all   = Quest_Coins::weekly_missions( $role );
$explore = 'explorer' === $role;
$share   = $explore ? Quest_Coins::get( 'explorer_pct' ) : 100;
$coin    = fn( int $n ) => (int) ceil( $n * $share / 100 );
$young   = ! Quest_Coins::old_enough( $uid );

global $wpdb;
$t       = Quest_Finances::table();
$history = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND coins <> 0 AND status = 'completed' AND ( is_sample = 0 OR method = 'test' ) ORDER BY created_at DESC, id DESC LIMIT 15", $uid ) ); // phpcs:ignore WordPress.DB
$history = Quest_I18n::replay_rows( $history ?: array(), 'description' );

// What this member can boost: their profile, newest Solo quests, services and open quests.
$items = array();
if ( 'creator' === $role ) {
	$items[] = array( 'profile', $uid );
	foreach ( get_posts( array( 'post_type' => Quest_Feed::POST_TYPE, 'author' => $uid, 'posts_per_page' => 4, 'meta_key' => '_quest_kind', 'meta_value' => 'solo', 'fields' => 'ids' ) ) as $pid ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		$items[] = array( 'solo', (int) $pid );
	}
	foreach ( get_posts( array( 'post_type' => Quest_Services::POST_TYPE, 'author' => $uid, 'posts_per_page' => 4, 'post_status' => 'publish', 'fields' => 'ids' ) ) as $pid ) {
		$items[] = array( 'service', (int) $pid );
	}
} elseif ( 'company' === $role ) {
	$items[] = array( 'company', $uid );
	foreach ( Quest_Quests::for_member( $uid, array( 'recruiting' ) ) as $qp ) {
		if ( Quest_Quests::is_open( $qp->ID ) ) {
			$items[] = array( 'quest', (int) $qp->ID );
		}
	}
}
$boosts = Quest_Boosts::history( $uid, 12 );
$kinds  = Quest_Boosts::kinds();

get_header();
?>
<div class="q-coins">
	<header class="q-coins__head">
		<div>
			<h1><?php esc_html_e( 'Coins and missions', 'quest-core' ); ?></h1>
			<p class="q-muted"><?php esc_html_e( 'Earn coins from your work and by being active, then spend them on boosts that show your work as “Recommended”.', 'quest-core' ); ?></p>
		</div>
		<div class="q-panel q-coins__wallet">
			<span class="q-coins__big"><span class="q-coin q-coin--big" aria-hidden="true"></span><b class="q-num" data-q-count="<?php echo esc_attr( (string) $wallet['balance'] ); ?>"><?php echo esc_html( number_format_i18n( $wallet['balance'] ) ); ?></b> <span><?php esc_html_e( 'coins', 'quest-core' ); ?></span></span>
			<span class="q-small q-muted"><?php /* translators: 1: earned coins, 2: bought coins */ echo esc_html( sprintf( __( '%1$s earned · %2$s bought. Earned coins are spent first.', 'quest-core' ), number_format_i18n( $wallet['earned'] ), number_format_i18n( $wallet['bought'] ) ) ); ?></span>
			<a class="q-small" href="<?php echo esc_url( Quest_Finances::url( array( 'type' => 'coins_earned' ) ) ); ?>"><?php esc_html_e( 'Full history in Finances', 'quest-core' ); ?></a>
		</div>
	</header>

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>
	<?php if ( $frozen ) : ?>
		<p class="q-alert"><?php esc_html_e( 'Your wallet is frozen by Quest: you can\'t earn, buy or spend coins for now. Contact support to find out why.', 'quest-core' ); ?></p>
	<?php endif; ?>
	<?php if ( $young ) : ?>
		<p class="q-coins__note"><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Streak and mission coins start once your account is %d days old. First steps and work coins already count.', 'quest-core' ), Quest_Coins::get( 'min_age' ) ) ); ?></p>
	<?php endif; ?>

	<div class="q-coins__grid">
		<section class="q-panel q-coins__missions" aria-labelledby="q-coins-today">
			<h2 id="q-coins-today"><?php esc_html_e( 'Today', 'quest-core' ); ?></h2>
			<ol class="q-streak" aria-label="<?php esc_attr_e( 'Login streak', 'quest-core' ); ?>">
				<?php for ( $i = 1; $i <= 7; $i++ ) :
					$state = $i < $streak['step'] || ( $i === $streak['step'] && $streak['today'] ) ? 'done' : ( $i === $streak['step'] + ( $streak['today'] ? 1 : 0 ) || ( ! $streak['step'] && 1 === $i ) ? 'next' : '' );
					?>
					<li class="q-streak__day<?php echo $state ? ' is-' . esc_attr( $state ) : ''; ?><?php echo 7 === $i ? ' q-streak__day--chest' : ''; ?>">
						<span class="q-streak__n"><?php /* translators: %d: day */ echo esc_html( sprintf( __( 'Day %d', 'quest-core' ), $i ) ); ?></span>
						<b class="q-num">+<?php echo esc_html( (string) $coin( Quest_Coins::get( 'streak' . $i ) ) ); ?></b>
					</li>
				<?php endfor; ?>
			</ol>
			<p class="q-small q-muted"><?php /* translators: %d: days in a row */ echo esc_html( $streak['n'] ? sprintf( _n( 'You\'ve opened Quest %d day in a row. Missing a day starts again at day 1.', 'You\'ve opened Quest %d days in a row. Missing a day starts again at day 1.', $streak['n'], 'quest-core' ), $streak['n'] ) : __( 'Open Quest on days in a row to climb the streak. Day 7 is the weekly chest.', 'quest-core' ) ); ?></p>

			<h3><?php esc_html_e( 'Daily missions', 'quest-core' ); ?></h3>
			<ul class="q-missions">
				<?php foreach ( $day['missions'] as $mk ) :
					if ( ! isset( $m_all[ $mk ] ) ) {
						continue;
					}
					$m    = $m_all[ $mk ];
					$have = min( $m['target'], count( (array) ( $day['progress'][ $mk ] ?? array() ) ) );
					$done = in_array( $mk, $day['done'], true );
					?>
					<li class="q-mission<?php echo $done ? ' is-done' : ''; ?>">
						<span class="q-mission__top"><span><?php echo esc_html( $m['label'] ); ?></span><b class="q-num">+<?php echo esc_html( (string) $coin( $m['coins'] ) ); ?></b></span>
						<span class="q-mission__bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $m['target'] ); ?>" aria-valuenow="<?php echo esc_attr( (string) ( $done ? $m['target'] : $have ) ); ?>" aria-label="<?php echo esc_attr( $m['label'] ); ?>"><i style="inline-size:<?php echo esc_attr( (string) round( 100 * ( $done ? 1 : $have / $m['target'] ) ) ); ?>%"></i></span>
						<span class="q-small q-muted"><?php echo esc_html( $done ? __( 'Done', 'quest-core' ) : sprintf( '%d / %d', $have, $m['target'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
				<li class="q-mission q-mission--bonus<?php echo $day['bonus'] ? ' is-done' : ''; ?>">
					<span class="q-mission__top"><span><?php esc_html_e( 'All 3 done', 'quest-core' ); ?></span><b class="q-num">+<?php echo esc_html( (string) $coin( Quest_Coins::get( 'all_done' ) ) ); ?></b></span>
				</li>
			</ul>
			<p class="q-small q-muted"><?php /* translators: 1: coins today, 2: daily cap, 3: coins this week, 4: weekly cap */ echo esc_html( sprintf( __( 'Free coins: %1$d of %2$d today, %3$d of %4$d this week. Liking, commenting on or scoring the same member counts once a day. New missions every day.', 'quest-core' ), (int) $day['earned'], Quest_Coins::get( 'cap_day' ), (int) $week['earned'], Quest_Coins::get( 'cap_week' ) ) ); ?><?php if ( $explore ) : ?> <?php /* translators: %d: percent */ echo esc_html( sprintf( __( 'Explorers get %d%% of streak and mission coins.', 'quest-core' ), $share ) ); ?><?php endif; ?></p>
		</section>

		<section class="q-panel q-coins__week" aria-labelledby="q-coins-week">
			<h2 id="q-coins-week"><?php esc_html_e( 'This week', 'quest-core' ); ?></h2>
			<ul class="q-missions">
				<?php foreach ( $week['missions'] as $mk ) :
					if ( ! isset( $w_all[ $mk ] ) ) {
						continue;
					}
					$m    = $w_all[ $mk ];
					$have = min( $m['target'], count( (array) ( $week['progress'][ $mk ] ?? array() ) ) );
					$done = in_array( $mk, $week['done'], true );
					?>
					<li class="q-mission<?php echo $done ? ' is-done' : ''; ?>">
						<span class="q-mission__top"><span><?php echo esc_html( $m['label'] ); ?></span><b class="q-num">+<?php echo esc_html( (string) $coin( $m['coins'] ) ); ?></b></span>
						<span class="q-mission__bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $m['target'] ); ?>" aria-valuenow="<?php echo esc_attr( (string) ( $done ? $m['target'] : $have ) ); ?>" aria-label="<?php echo esc_attr( $m['label'] ); ?>"><i style="inline-size:<?php echo esc_attr( (string) round( 100 * ( $done ? 1 : $have / $m['target'] ) ) ); ?>%"></i></span>
						<span class="q-small q-muted"><?php echo esc_html( $done ? __( 'Done', 'quest-core' ) : sprintf( '%d / %d', $have, $m['target'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="q-small q-muted"><?php esc_html_e( 'Two new weekly missions every Monday.', 'quest-core' ); ?></p>

			<h3><?php esc_html_e( 'First steps', 'quest-core' ); ?></h3>
			<ul class="q-firsts">
				<?php foreach ( Quest_Coins::first_steps( $role ) as $fk => $fs ) :
					$got = Quest_Coins::paid( $uid, 'first:' . $fk );
					?>
					<li class="<?php echo $got ? 'is-done' : ''; ?>"><span class="q-firsts__tick" aria-hidden="true"><?php echo $got ? '✓' : ''; ?></span><span><?php echo esc_html( $fs['label'] ); ?><?php if ( $got ) : ?><span class="screen-reader-text"> <?php esc_html_e( '(done)', 'quest-core' ); ?></span><?php endif; ?></span><b class="q-num">+<?php echo esc_html( number_format_i18n( $fs['coins'] ) ); ?></b></li>
				<?php endforeach; ?>
			</ul>

			<?php
			$ref_max  = Quest_Coins::get( 'ref_max' );
			$ref_paid = Quest_Coin_Guard::rewarded( $uid );
			$ref_all  = count( Quest_Coin_Guard::friends( $uid ) );
			?>
			<div class="q-invite">
				<h3><?php esc_html_e( 'Invite a friend', 'quest-core' ); ?></h3>
				<p class="q-small"><?php /* translators: 1: coins, 2: most friends */ echo esc_html( sprintf( __( 'Send your link to a friend. When they join and finish their first Co-op quest or service order, you get %1$s coins (for up to %2$d friends).', 'quest-core' ), number_format_i18n( Quest_Coins::get( 'ref_coins' ) ), $ref_max ) ); ?></p>
				<div class="q-invite__row">
					<input type="text" class="q-input" readonly value="<?php echo esc_attr( Quest_Coin_Guard::invite_url( $uid ) ); ?>" id="q-invite-link" aria-label="<?php esc_attr_e( 'Your invite link', 'quest-core' ); ?>">
					<button type="button" class="q-btn q-btn--small" data-q-copy="q-invite-link" data-q-copied="<?php esc_attr_e( 'Copied', 'quest-core' ); ?>"><?php esc_html_e( 'Copy', 'quest-core' ); ?></button>
				</div>
				<p class="q-small q-muted"><?php /* translators: 1: friends joined, 2: friends rewarded, 3: most */ echo esc_html( sprintf( __( '%1$d joined with your link · %2$d of %3$d rewarded. Accounts made on your own network or device don\'t count.', 'quest-core' ), $ref_all, $ref_paid, $ref_max ) ); ?></p>
			</div>
		</section>
	</div>

	<?php if ( $items || $boosts ) : ?>
		<section class="q-panel q-coins__boosts" id="boosts" aria-labelledby="q-coins-boosts">
			<h2 id="q-coins-boosts"><?php esc_html_e( 'Boosts', 'quest-core' ); ?></h2>
			<p class="q-muted q-small"><?php esc_html_e( 'A boost shows your item with a “Recommended” label in a few reserved spots, only to people whose search it matches. It is shown evenly over its days, at most 3 times a day to the same person.', 'quest-core' ); ?></p>
			<?php if ( $items ) : ?>
				<ul class="q-boostable">
					<?php foreach ( $items as $it ) :
						[ $bk, $bo ] = $it;
						?>
						<li>
							<span class="q-boostkind"><?php echo esc_html( $kinds[ $bk ]['label'] ); ?></span>
							<a href="<?php echo esc_url( Quest_Boosts::item_url( $bk, $bo ) ); ?>"><?php echo esc_html( Quest_Boosts::title( $bk, $bo ) ); ?></a>
							<?php echo Quest_Boosts::button( $bk, $bo ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $boosts ) : ?>
				<h3><?php esc_html_e( 'Results', 'quest-core' ); ?></h3>
				<div class="q-fin__tablewrap">
					<table class="q-fin__table q-boostres">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Boost', 'quest-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'When', 'quest-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Views', 'quest-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Clicks', 'quest-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Coins', 'quest-core' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $boosts as $b ) :
								$soon = 'active' === $b->status && strtotime( $b->starts_at . ' UTC' ) > time();
								$live = ! $soon && 'active' === $b->status && strtotime( $b->ends_at . ' UTC' ) > time();
								$pct  = $b->target ? min( 100, (int) round( 100 * $b->views / $b->target ) ) : 0;
								?>
								<tr>
									<td><span class="q-boostkind"><?php echo esc_html( $kinds[ $b->kind ]['label'] ?? $b->kind ); ?></span> <a href="<?php echo esc_url( Quest_Boosts::item_url( $b->kind, (int) $b->object_id ) ); ?>"><?php echo esc_html( Quest_Boosts::title( $b->kind, (int) $b->object_id ) ); ?></a>
										<?php if ( $live ) : ?><span class="q-rec q-rec--live"><?php esc_html_e( 'Running', 'quest-core' ); ?></span><?php elseif ( $soon ) : ?><span class="q-rec q-rec--soon"><?php esc_html_e( 'Scheduled', 'quest-core' ); ?></span><?php elseif ( 'cancelled' === $b->status ) : ?><span class="q-small q-muted"><?php esc_html_e( 'Cancelled', 'quest-core' ); ?></span><?php endif; ?></td>
									<td class="q-small"><?php echo esc_html( wp_date( $soon ? get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) : get_option( 'date_format' ), strtotime( $b->starts_at . ' UTC' ) ) ); ?> · <?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day', '%d days', (int) $b->days, 'quest-core' ), (int) $b->days ) ); ?></td>
									<td><span class="q-num"><?php echo esc_html( number_format_i18n( (int) $b->views ) ); ?></span> <span class="q-small q-muted">/ <?php echo esc_html( number_format_i18n( (int) $b->target ) ); ?></span>
										<span class="q-mission__bar q-boostres__bar" aria-hidden="true"><i style="inline-size:<?php echo esc_attr( (string) $pct ); ?>%"></i></span></td>
									<td class="q-num"><?php echo esc_html( number_format_i18n( (int) $b->clicks ) ); ?></td>
									<td class="q-num">−<?php echo esc_html( number_format_i18n( (int) $b->coins ) ); ?><?php if ( $b->refund ) : ?> <span class="q-small q-fin__in">+<?php echo esc_html( number_format_i18n( (int) $b->refund ) ); ?> <?php esc_html_e( 'refunded', 'quest-core' ); ?></span><?php endif; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section class="q-coins__packs" id="packs" aria-labelledby="q-coins-packs">
		<h2 id="q-coins-packs"><?php esc_html_e( 'Get coins', 'quest-core' ); ?></h2>
		<p class="q-coins__note"><?php esc_html_e( 'Test mode: real payments aren\'t switched on yet. “Add” puts the coins in your wallet and writes a test row in Finances. No money is taken.', 'quest-core' ); ?></p>
		<ul class="q-packs">
			<?php foreach ( Quest_Coins::packs() as $pi => $p ) : ?>
				<li class="q-panel q-pack<?php echo 3 === $pi ? ' q-pack--pick' : ''; ?>">
					<?php if ( 3 === $pi ) : ?><span class="q-pack__flag"><?php esc_html_e( 'Most picked', 'quest-core' ); ?></span><?php endif; ?>
					<span class="q-pack__name"><?php echo esc_html( $p['name'] ); ?></span>
					<b class="q-pack__coins q-num"><span class="q-coin" aria-hidden="true"></span><?php echo esc_html( number_format_i18n( $p['coins'] ) ); ?></b>
					<span class="q-pack__bonus"><?php echo $p['bonus'] > 0 ? esc_html( sprintf( /* translators: %d: percent */ __( '+%d%% bonus', 'quest-core' ), $p['bonus'] ) ) : '&nbsp;'; ?></span>
					<span class="q-pack__price q-num"><?php echo esc_html( Quest_Finances::money( $p['tnd'] * Quest_Finances::MINOR ) ); ?></span>
					<form method="post" action="<?php echo esc_url( Quest_Coins::url() ); ?>">
						<input type="hidden" name="quest_coins_form" value="1">
						<input type="hidden" name="do" value="buy">
						<input type="hidden" name="pack" value="<?php echo esc_attr( (string) $pi ); ?>">
						<?php wp_nonce_field( 'quest_coins', 'quest_coins_nonce' ); ?>
						<button type="submit" class="q-btn<?php echo 3 === $pi ? '' : ' q-btn--ghost'; ?>" <?php disabled( $frozen ); ?>><?php esc_html_e( 'Add (test)', 'quest-core' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="q-small q-muted"><?php esc_html_e( 'Coins never expire. They can\'t be turned back into money or sent to another member.', 'quest-core' ); ?></p>
		<?php if ( class_exists( 'Quest_Copilot' ) && Quest_Copilot::can_use( $uid ) ) :
			$cp = Quest_Copilot::settings();
			?>
			<div class="q-panel q-coins__cop">
				<span><b><?php esc_html_e( 'Co-pilot messages', 'quest-core' ); ?></b> · <?php /* translators: 1: messages, 2: coins */ echo esc_html( sprintf( __( '%1$d extra messages for %2$d coins', 'quest-core' ), (int) $cp['pack_msgs'], Quest_Coins::get( 'copilot_coins' ) ) ); ?></span>
				<form method="post" action="<?php echo esc_url( Quest_Coins::url() ); ?>">
					<input type="hidden" name="quest_coins_form" value="1">
					<input type="hidden" name="do" value="copilot">
					<?php wp_nonce_field( 'quest_coins', 'quest_coins_nonce' ); ?>
					<button type="submit" class="q-btn q-btn--ghost q-btn--small" <?php disabled( $frozen || $wallet['balance'] < Quest_Coins::get( 'copilot_coins' ) ); ?>><?php esc_html_e( 'Get messages', 'quest-core' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
	</section>

	<div class="q-coins__grid">
		<section class="q-panel" aria-labelledby="q-coins-work">
			<h2 id="q-coins-work"><?php esc_html_e( 'Coins from work', 'quest-core' ); ?></h2>
			<ul class="q-earnlist">
				<?php if ( 'creator' === $role ) : ?>
					<li><span><?php esc_html_e( 'Co-op quest completed', 'quest-core' ); ?></span><b><?php /* translators: 1: TND, 2: least, 3: most */ echo esc_html( sprintf( __( '1 per %1$d TND of your pay (%2$d to %3$d)', 'quest-core' ), Quest_Coins::get( 'coop_per' ), Quest_Coins::get( 'coop_min' ), Quest_Coins::get( 'coop_max' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Co-op review of 16/20 or more', 'quest-core' ); ?></span><b><?php /* translators: 1: bonus, 2: perfect bonus */ echo esc_html( sprintf( __( '+%1$d (+%2$d for 20/20)', 'quest-core' ), Quest_Coins::get( 'coop_good' ), Quest_Coins::get( 'coop_perfect' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Snipe confirmed', 'quest-core' ); ?></span><b>+<?php echo esc_html( (string) Quest_Coins::get( 'snipe' ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Service order completed', 'quest-core' ); ?></span><b><?php /* translators: 1: TND, 2: least, 3: most */ echo esc_html( sprintf( __( '1 per %1$d TND (%2$d to %3$d)', 'quest-core' ), Quest_Coins::get( 'seller_per' ), Quest_Coins::get( 'seller_min' ), Quest_Coins::get( 'seller_max' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Solo quest posted (first of the day)', 'quest-core' ); ?></span><b>+<?php echo esc_html( (string) Quest_Coins::get( 'solo_post' ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Review received on a Solo quest', 'quest-core' ); ?></span><b><?php /* translators: 1: coins, 2: most */ echo esc_html( sprintf( __( '+%1$d each, up to %2$d per Solo quest', 'quest-core' ), Quest_Coins::get( 'solo_review' ), Quest_Coins::get( 'solo_rev_max' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Rank promotion (once per rank)', 'quest-core' ); ?></span><b><?php /* translators: 1: Bronze coins, 2: Grandmaster coins */ echo esc_html( sprintf( __( '%1$d (Bronze) to %2$s (Grandmaster)', 'quest-core' ), Quest_Coins::get( 'rank_bronze' ), number_format_i18n( Quest_Coins::get( 'rank_grandmaster' ) ) ) ); ?></b></li>
					<li><span><?php /* translators: %s: number of creators */ echo esc_html( sprintf( __( 'Leaderboard podium (first time, each board with at least %s ranked creators)', 'quest-core' ), number_format_i18n( Quest_Coins::get( 'lb_min' ) ) ) ); ?></span><b><?php /* translators: 1: first, 2: second, 3: third */ echo esc_html( sprintf( __( 'Number 1: %1$s · 2: %2$s · 3: %3$s', 'quest-core' ), number_format_i18n( Quest_Coins::get( 'lb1' ) ), number_format_i18n( Quest_Coins::get( 'lb2' ) ), number_format_i18n( Quest_Coins::get( 'lb3' ) ) ) ); ?></b></li>
				<?php elseif ( 'company' === $role ) : ?>
					<li><span><?php esc_html_e( 'Co-op quest completed', 'quest-core' ); ?></span><b><?php /* translators: 1: TND, 2: least, 3: most */ echo esc_html( sprintf( __( '1 per %1$d TND spent (%2$d to %3$d)', 'quest-core' ), Quest_Coins::get( 'company_per' ), Quest_Coins::get( 'company_min' ), Quest_Coins::get( 'company_max' ) ) ); ?></b></li>
				<?php endif; ?>
				<?php if ( 'explorer' !== $role ) : ?>
					<li><span><?php esc_html_e( 'Service order you bought, completed', 'quest-core' ); ?></span><b><?php /* translators: 1: TND, 2: most */ echo esc_html( sprintf( __( '1 per %1$d TND (up to %2$d)', 'quest-core' ), Quest_Coins::get( 'buyer_per' ), Quest_Coins::get( 'buyer_max' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Level up', 'quest-core' ); ?></span><b><?php /* translators: 1: coins, 2: levels */ echo esc_html( sprintf( __( '+%1$d every %2$d levels', 'quest-core' ), Quest_Coins::get( 'level_coins' ), Quest_Coins::get( 'level_every' ) ) ); ?></b></li>
					<li><span><?php esc_html_e( 'Badge unlocked (once each)', 'quest-core' ); ?></span><b><?php /* translators: 1: coins, 2: unique coins */ echo esc_html( sprintf( __( '+%1$d, or +%2$d for a unique top-3 badge', 'quest-core' ), Quest_Coins::get( 'badge' ), Quest_Coins::get( 'badge_unique' ) ) ); ?></b></li>
				<?php endif; ?>
			</ul>
		</section>

		<section class="q-panel" aria-labelledby="q-coins-hist">
			<h2 id="q-coins-hist"><?php esc_html_e( 'Latest coins', 'quest-core' ); ?></h2>
			<?php if ( ! $history ) : ?>
				<p class="q-muted"><?php esc_html_e( 'No coins yet. Finish a mission or add a test pack to start.', 'quest-core' ); ?></p>
			<?php else : ?>
				<ul class="q-coinlog">
					<?php foreach ( $history as $h ) : ?>
						<li><span><?php echo esc_html( $h->description ); ?><span class="q-small q-muted"> · <?php echo esc_html( Quest_Finances::date( $h->created_at ) ); ?></span></span>
							<b class="q-num <?php echo $h->coins > 0 ? 'q-fin__in' : 'q-fin__out'; ?>"><?php echo esc_html( ( $h->coins > 0 ? '+' : '−' ) . number_format_i18n( abs( (int) $h->coins ) ) ); ?></b></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>
</div>
<?php
get_footer();
