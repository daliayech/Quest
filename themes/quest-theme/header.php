<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<script>
	/* Apply the saved theme and sound choice before the page paints (no white flash in dark mode). */
	( function () {
		try {
			var t = localStorage.getItem( 'quest-theme' );
			if ( t === 'dark' ) { // White by default; dark only when chosen.
				document.documentElement.setAttribute( 'data-theme', 'dark' );
			}
			if ( localStorage.getItem( 'quest-sound' ) === 'off' ) {
				document.documentElement.setAttribute( 'data-sound', 'off' );
			}
		} catch ( e ) {}
	}() );
	</script>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php // The Quest mark as reusable SVG: q-mark-q is the letter alone (home hologram), q-mark the full app icon (tutorial). ?>
<svg class="q-sprite" width="0" height="0" aria-hidden="true" focusable="false">
	<defs>
		<linearGradient id="q-mark-grad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1001f3"/><stop offset=".55" stop-color="#6f00b4"/><stop offset="1" stop-color="#9300a4"/></linearGradient>
		<symbol id="q-mark-q" viewBox="0 0 300 290">
			<g fill="none" stroke="currentColor" stroke-width="17" stroke-linecap="round"><path d="M245.2 190A108 108 0 1 0 175.1 245.8"/><path d="M250 271C222 256 192 246 184 222C176 198 200 180 222 188C244 196 266 216 284 236"/></g>
		</symbol>
		<symbol id="q-mark-frame" viewBox="0 0 300 290">
			<rect x="6" y="4" width="288" height="282" rx="62" fill="none" stroke="currentColor" stroke-width="5"/>
		</symbol>
		<symbol id="q-mark" viewBox="0 0 300 290">
			<rect x="6" y="4" width="288" height="282" rx="62" fill="url(#q-mark-grad)"/>
			<use href="#q-mark-q" color="#fff"/>
		</symbol>
	</defs>
</svg>
<header class="q-header">
	<?php
	// The logo icon is the "Q", so the word next to it drops its first Q and the two read as one word: Q + UEST.
	$q_name = get_bloginfo( 'name' );
	$q_word = ( 0 === stripos( $q_name, 'q' ) ) ? mb_substr( $q_name, 1 ) : $q_name;
	?>
	<a class="q-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $q_name ); ?>"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/img/quest-logo.png' ); ?>" alt="" width="38" height="37"><span aria-hidden="true"><?php echo esc_html( $q_word ); ?></span></a>
	<?php
	wp_nav_menu( array(
		'theme_location' => 'primary',
		'container'      => 'nav',
		'container_class'=> 'q-nav',
		'fallback_cb'    => false,
	) );
	?>
	<?php if ( class_exists( 'Quest_Members' ) && is_user_logged_in() ) : // Search results are for accounts only. ?>
		<form class="q-search" method="get" action="<?php echo esc_url( Quest_Members::url() ); ?>" role="search" data-q-search data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-all="<?php esc_attr_e( 'See all results', 'quest-theme' ); ?>" data-none="<?php esc_attr_e( 'Nothing found', 'quest-theme' ); ?>" data-quests-label="<?php esc_attr_e( 'Quests', 'quest-theme' ); ?>" data-members-label="<?php esc_attr_e( 'Members', 'quest-theme' ); ?>" data-all-quests="<?php esc_attr_e( 'See all quests', 'quest-theme' ); ?>">
			<label class="screen-reader-text" for="q-search-input"><?php esc_html_e( 'Search quests and members', 'quest-theme' ); ?></label>
			<svg class="q-search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
			<input id="q-search-input" type="search" name="q" autocomplete="off" placeholder="<?php esc_attr_e( 'Search quests and members…', 'quest-theme' ); ?>" role="combobox" aria-expanded="false" aria-controls="q-search-list" aria-autocomplete="list">
			<ul class="q-search__list" id="q-search-list" role="listbox" hidden></ul>
		</form>
	<?php endif; ?>
	<div class="q-account">
		<?php if ( class_exists( 'Quest_Tutorial' ) ) : // Opens the tutorial pop-up again (it also opens by itself after the first sign-in). ?>
			<button type="button" class="q-ibtn q-ibtn--help" data-q-tutorial-open aria-controls="q-tutorial" aria-label="<?php esc_attr_e( 'How Quest works (tutorial)', 'quest-theme' ); ?>" title="<?php esc_attr_e( 'How Quest works', 'quest-theme' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4.1"/><path d="M12 17.6h.01"/></svg>
			</button>
		<?php endif; ?>
		<button type="button" class="q-ibtn" data-sound-toggle aria-pressed="true" aria-label="<?php esc_attr_e( 'Sounds on or off', 'quest-theme' ); ?>">
			<svg class="q-ico-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10v4h4l5 4V6L8 10z"/><path d="M16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12"/></svg>
			<svg class="q-ico-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10v4h4l5 4V6L8 10z"/><path d="M17 9l5 6M22 9l-5 6"/></svg>
		</button>
		<button type="button" class="q-ibtn" data-theme-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Dark mode', 'quest-theme' ); ?>">
			<svg class="q-ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>
			<svg class="q-ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5"/></svg>
		</button>
		<?php if ( is_user_logged_in() && class_exists( 'Quest_Copilot' ) && Quest_Copilot::can_use( get_current_user_id() ) ) : // The AI co-pilot: the plugin's copilot.js opens its panel under the top bar. ?>
			<a class="q-ibtn q-ibtn--cop" href="#q-copilot-panel" aria-label="<?php esc_attr_e( 'AI co-pilot', 'quest-theme' ); ?>" title="<?php esc_attr_e( 'Co-pilot', 'quest-theme' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>
			</a>
		<?php endif; ?>
		<?php if ( is_user_logged_in() && class_exists( 'Quest_Coins' ) && Quest_Coins::has_wallet( get_current_user_id() ) ) : // 0.58.0: coin counter; opens today's missions.
			$q_cuid   = get_current_user_id();
			$q_coins  = Quest_Coins::balance( $q_cuid );
			$q_day    = Quest_Coins::day_state( $q_cuid );
			$q_ms     = Quest_Coins::missions( Quest_Accounts::role_of( $q_cuid ) );
			$q_toasts = Quest_Coins::take_toasts( $q_cuid );
			$q_left   = count( array_diff( $q_day['missions'], $q_day['done'] ) );
			?>
			<details class="q-coinmenu" data-q-coinmenu>
				<summary class="q-coinchip" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: coins */ __( '%s coins. Open missions', 'quest-theme' ), number_format_i18n( $q_coins ) ) ); ?>">
					<span class="q-coin" aria-hidden="true"></span><b class="q-num"><?php echo esc_html( number_format_i18n( $q_coins ) ); ?></b>
					<?php if ( $q_left ) : ?><span class="q-coinchip__dot" aria-hidden="true"></span><?php endif; ?>
				</summary>
				<div class="q-coinmenu__panel">
					<p class="q-coinmenu__bal"><span class="q-coin q-coin--big" aria-hidden="true"></span><b class="q-num"><?php echo esc_html( number_format_i18n( $q_coins ) ); ?></b> <?php esc_html_e( 'coins', 'quest-theme' ); ?></p>
					<p class="q-coinmenu__h"><?php esc_html_e( 'Today\'s missions', 'quest-theme' ); ?></p>
					<ul class="q-missions q-missions--mini">
						<?php foreach ( $q_day['missions'] as $q_mk ) :
							if ( ! isset( $q_ms[ $q_mk ] ) ) {
								continue;
							}
							$q_m    = $q_ms[ $q_mk ];
							$q_done = in_array( $q_mk, $q_day['done'], true );
							$q_have = $q_done ? $q_m['target'] : min( $q_m['target'], count( (array) ( $q_day['progress'][ $q_mk ] ?? array() ) ) );
							?>
							<li class="q-mission<?php echo $q_done ? ' is-done' : ''; ?>">
								<span class="q-mission__top"><span><?php echo esc_html( $q_m['label'] ); ?></span><b class="q-num">+<?php echo esc_html( (string) Quest_Coins::share( $q_cuid, $q_m['coins'] ) ); ?></b></span>
								<span class="q-mission__bar" aria-hidden="true"><i style="inline-size:<?php echo esc_attr( (string) round( 100 * $q_have / max( 1, $q_m['target'] ) ) ); ?>%"></i></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="q-coinmenu__links"><a href="<?php echo esc_url( Quest_Coins::url() ); ?>"><?php esc_html_e( 'Coins, missions and boosts', 'quest-theme' ); ?></a> · <a href="<?php echo esc_url( Quest_Coins::url() . '#packs' ); ?>"><?php esc_html_e( 'Get coins', 'quest-theme' ); ?></a></p>
				</div>
			</details>
			<?php if ( $q_toasts ) : ?>
				<div class="q-cointoasts" role="status" data-q-cointoasts>
					<?php foreach ( $q_toasts as $q_t ) : ?>
						<p class="q-cointoast"><span class="q-coin" aria-hidden="true"></span><b class="q-num">+<?php echo esc_html( number_format_i18n( (int) $q_t['c'] ) ); ?></b> <span><?php echo esc_html( (string) $q_t['w'] ); ?></span></p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( is_user_logged_in() && class_exists( 'Quest_Notify' ) && '' !== Quest_Accounts::role_of( get_current_user_id() ) ) : // The bell: deals, quest updates, orders, reviews, followers. ?>
			<?php $q_alerts = Quest_Notify::unread( get_current_user_id() ); ?>
			<button type="button" class="q-ibtn q-ibtn--bell" data-q-notif-toggle aria-controls="q-notif-panel" aria-expanded="false" aria-label="<?php esc_attr_e( 'Notifications', 'quest-theme' ); ?>" title="<?php esc_attr_e( 'Notifications', 'quest-theme' ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15z"/><path d="M10 21h4"/></svg>
				<span class="q-count q-ibtn__count" data-q-notif-unread<?php echo $q_alerts ? '' : ' hidden'; ?>><?php echo esc_html( $q_alerts > 99 ? '99+' : (string) $q_alerts ); ?></span>
			</button>
		<?php endif; ?>
		<?php if ( is_user_logged_in() ) :
			$q_me = get_current_user_id();
			?>
			<?php if ( class_exists( 'Quest_Bugs' ) ) : // Opens the "Report a bug" pop-up. ?>
				<button type="button" class="q-ibtn q-ibtn--bug" data-q-bug-open aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'Report a bug', 'quest-theme' ); ?>" title="<?php esc_attr_e( 'Report a bug', 'quest-theme' ); ?>">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 11a5 5 0 0 1 10 0v4a5 5 0 0 1-10 0z"/><path d="M9 7a3 3 0 0 1 6 0M8 3l1.5 2M16 3l-1.5 2M12 11v9M7 13H3M21 13h-4M7.3 9.5 4 7.5M16.7 9.5 20 7.5M7.5 17 4 19.5M16.5 17l3.5 2.5"/></svg>
				</button>
			<?php endif; ?>
			<?php if ( class_exists( 'Quest_Profiles' ) ) : // Name and picture open your profile; the arrow opens the menu. ?>
				<a class="q-account__me" href="<?php echo esc_url( Quest_Profiles::profile_url( $q_me ) ); ?>">
					<?php echo get_avatar( $q_me, 32 ); ?>
					<span><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
				</a>
			<?php endif; ?>
			<details class="q-menu" data-q-menu>
				<summary class="q-menu__toggle" aria-label="<?php esc_attr_e( 'Account menu', 'quest-theme' ); ?>">
					<svg class="q-menu__caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
				</summary>
				<ul class="q-menu__list">
					<?php if ( class_exists( 'Quest_Profiles' ) ) : ?>
						<li><a href="<?php echo esc_url( Quest_Profiles::profile_url( $q_me ) ); ?>"><?php esc_html_e( 'My profile', 'quest-theme' ); ?></a></li>
					<?php endif; ?>
					<?php if ( class_exists( 'Quest_Profiles' ) ) : ?>
						<li><a href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>"><?php esc_html_e( 'Edit profile', 'quest-theme' ); ?></a></li>
					<?php endif; ?>
					<?php if ( class_exists( 'Quest_Orders' ) && '' !== Quest_Accounts::role_of( $q_me ) ) :
						$q_orders = Quest_Orders::waiting_count( $q_me );
						?>
						<?php if ( class_exists( 'Quest_Coins' ) ) : ?><li><a href="<?php echo esc_url( Quest_Coins::url() ); ?>"><?php esc_html_e( 'Coins and boosts', 'quest-theme' ); ?></a></li><?php endif; ?>
						<li><a href="<?php echo esc_url( Quest_Orders::url() ); ?>"><?php esc_html_e( 'Orders', 'quest-theme' ); ?><?php if ( $q_orders ) : ?> <span class="q-count"><?php echo esc_html( number_format_i18n( $q_orders ) ); ?><span class="screen-reader-text"> <?php esc_html_e( 'waiting for you', 'quest-theme' ); ?></span></span><?php endif; ?></a></li>
					<?php endif; ?>
					<?php if ( class_exists( 'Quest_I18n' ) ) : ?>
						<li class="q-menu__langs"><span><?php esc_html_e( 'Language', 'quest-theme' ); ?></span><?php echo Quest_I18n::menu(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></li>
					<?php endif; ?>
					<li><a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-theme' ); ?></a></li>
				</ul>
			</details>
		<?php else : ?>
			<?php if ( class_exists( 'Quest_I18n' ) ) : // Members find this in their account menu. ?>
				<details class="q-menu q-menu--lang" data-q-menu>
					<summary class="q-ibtn" aria-label="<?php esc_attr_e( 'Language', 'quest-theme' ); ?>" title="<?php esc_attr_e( 'Language', 'quest-theme' ); ?>">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c3 3 4 6 4 9.5s-1 6.5-4 9.5c-3-3-4-6-4-9.5s1-6.5 4-9.5z"/></svg>
					</summary>
					<?php echo Quest_I18n::menu( 'q-menu__list' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
				</details>
			<?php endif; ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-theme' ); ?></a>
			<a class="q-btn" href="<?php echo esc_url( home_url( '/join/' ) ); ?>"><?php esc_html_e( 'Join', 'quest-theme' ); ?></a>
		<?php endif; ?>
	</div>
</header>
<?php
// Left icon rail: Quests (every open quest on the board), the Showcase (creators' work) and the Feed (everyone's posts).
$q_rail = array();
// Home sits at the top: what Quest is and how it works.
$q_rail['home'] = array(
	'url'   => home_url( '/' ),
	'label' => __( 'Home', 'quest-theme' ),
	'count' => 0,
	'on'    => function_exists( 'quest_is_home' ) ? quest_is_home() : is_front_page(),
	'icon'  => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9v12h5v-6h4v6h5V9"/>',
);
if ( class_exists( 'Quest_Quests' ) ) {
	$q_rail['quests'] = array(
		'url'   => Quest_Quests::board_url(),
		'label' => __( 'Quests', 'quest-theme' ),
		'count' => is_user_logged_in() ? Quest_Quests::waiting_count( get_current_user_id() ) : 0,
		'on'    => (bool) get_query_var( 'quest_board' ) || (bool) get_query_var( 'quest_view' ),
		'icon'  => '<path d="M14.5 17.5 3 6V3h3l11.5 11.5"/><path d="m13 19 6-6M16 16l4 4M19 21l2-2"/><path d="M14.5 6.5 18 3h3v3l-3.5 3.5"/><path d="m5 14 4 4M7 17l-3 3M3 19l2 2"/>',
	);
}
if ( class_exists( 'Quest_Showcase' ) ) { // Right under Quests: creators' finished work, by category.
	$q_rail['showcase'] = array(
		'url'   => Quest_Showcase::url(),
		'label' => __( 'Showcase', 'quest-theme' ),
		'count' => 0,
		'on'    => (bool) get_query_var( Quest_Showcase::QUERY_VAR ),
		'icon'  => '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><path d="M17 13.5l1.1 2.3 2.4.3-1.8 1.7.5 2.4-2.2-1.2-2.2 1.2.5-2.4-1.8-1.7 2.4-.3z"/>',
	);
}
if ( is_user_logged_in() && class_exists( 'Quest_Leaderboards' ) ) { // The top 100 creators, overall and per category.
	$q_rail['leaderboards'] = array(
		'url'   => Quest_Leaderboards::url(),
		'label' => __( 'Leaders', 'quest-theme' ), // "Leaderboards" is too wide for the rail; the page says it in full.
		'title' => __( 'Leaderboards', 'quest-theme' ),
		'count' => 0,
		'on'    => (bool) get_query_var( Quest_Leaderboards::QUERY_VAR ),
		'icon'  => '<path d="M8 21h8M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4v1a3 3 0 0 0 3 3M17 6h3v1a3 3 0 0 1-3 3"/>',
	);
}
if ( is_user_logged_in() && class_exists( 'Quest_Feed' ) ) {
	$q_rail['feed'] = array(
		'url'   => Quest_Feed::community_url(),
		'label' => __( 'Feed', 'quest-theme' ),
		'count' => 0,
		'on'    => (bool) get_query_var( Quest_Feed::PAGE_VAR ),
		'icon'  => '<rect x="3" y="3" width="18" height="7" rx="1"/><rect x="3" y="14" width="18" height="7" rx="1"/><path d="M7 6.5h6M7 17.5h10"/>',
	);
}
if ( is_user_logged_in() && class_exists( 'Quest_Messages' ) && '' !== Quest_Accounts::role_of( get_current_user_id() ) ) {
	$q_rail['messages'] = array(
		'url'    => '#q-msgr-panel',
		'label'  => __( 'Messages', 'quest-theme' ),
		'count'  => Quest_Messages::unread_total( get_current_user_id() ),
		'on'     => false,
		'button' => 'msgr',
		'icon'   => '<path d="M21 12a8.5 8.5 0 0 1-12.4 7.6L3 21l1.5-5.2A8.5 8.5 0 1 1 21 12z"/><path d="M8 12h.01M12 12h.01M16 12h.01"/>',
	);
}
if ( is_user_logged_in() && class_exists( 'Quest_Finances' ) && '' !== Quest_Accounts::role_of( get_current_user_id() ) ) {
	$q_rail['finances'] = array(
		'url'   => Quest_Finances::url(),
		'label' => __( 'Finances', 'quest-theme' ),
		'count' => 0,
		'on'    => (bool) get_query_var( Quest_Finances::QUERY_VAR ),
		'icon'  => '<rect x="2.5" y="6" width="19" height="13" rx="1.5"/><path d="M2.5 10h19"/><path d="M16 14.5h2.5"/><path d="M6 6V4.5h12V6"/>',
	);
}
?>
<?php if ( $q_rail && is_user_logged_in() ) : // Visitors with no account get no rail: they start from the home page. ?>
<nav class="q-rail" aria-label="<?php esc_attr_e( 'Main', 'quest-theme' ); ?>">
	<?php foreach ( $q_rail as $q_key => $q_item ) : ?>
		<?php if ( ! empty( $q_item['button'] ) ) : ?>
		<button type="button" class="q-rail__item<?php echo $q_item['on'] ? ' is-on' : ''; ?>" data-q-<?php echo esc_attr( $q_item['button'] ); ?>-toggle aria-controls="q-<?php echo esc_attr( $q_item['button'] ); ?>-panel" aria-expanded="false">
		<?php else : ?>
		<a class="q-rail__item<?php echo $q_item['on'] ? ' is-on' : ''; ?>" href="<?php echo esc_url( $q_item['url'] ); ?>"<?php echo $q_item['on'] ? ' aria-current="page"' : ''; ?><?php echo ! empty( $q_item['title'] ) ? ' title="' . esc_attr( $q_item['title'] ) . '"' : ''; ?>>
		<?php endif; ?>
			<span class="q-rail__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $q_item['icon']; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG paths. ?></svg></span>
			<?php // The number sits outside the icon: the icon's cut corners would cut it off too. ?>
			<?php if ( ! empty( $q_item['button'] ) ) : ?><span class="q-count q-rail__count" data-q-<?php echo esc_attr( $q_item['button'] ); ?>-unread<?php echo $q_item['count'] ? '' : ' hidden'; ?>><?php echo esc_html( $q_item['count'] > 99 ? '99+' : (string) $q_item['count'] ); ?></span><span class="screen-reader-text"> <?php esc_html_e( '(unread count)', 'quest-theme' ); ?></span>
			<?php elseif ( $q_item['count'] ) : ?><span class="q-count q-rail__count" title="<?php esc_attr_e( 'Waiting for you', 'quest-theme' ); ?>"><?php echo esc_html( number_format_i18n( $q_item['count'] ) ); ?><span class="screen-reader-text"> <?php esc_html_e( 'waiting for you', 'quest-theme' ); ?></span></span><?php endif; ?>
			<span class="q-rail__label"><?php echo esc_html( $q_item['label'] ); ?></span>
		<?php echo empty( $q_item['button'] ) ? '</a>' : '</button>'; ?>
	<?php endforeach; ?>
</nav>
<?php endif; ?>
<main class="q-main">
