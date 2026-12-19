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
	<?php if ( class_exists( 'Quest_Members' ) ) : ?>
		<form class="q-search" method="get" action="<?php echo esc_url( Quest_Members::url() ); ?>" role="search" data-q-search data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-all="<?php esc_attr_e( 'See all results', 'quest-theme' ); ?>" data-none="<?php esc_attr_e( 'Nothing found', 'quest-theme' ); ?>" data-quests-label="<?php esc_attr_e( 'Quests', 'quest-theme' ); ?>" data-members-label="<?php esc_attr_e( 'Members', 'quest-theme' ); ?>" data-all-quests="<?php esc_attr_e( 'See all quests', 'quest-theme' ); ?>">
			<label class="screen-reader-text" for="q-search-input"><?php esc_html_e( 'Search quests and members', 'quest-theme' ); ?></label>
			<svg class="q-search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
			<input id="q-search-input" type="search" name="q" autocomplete="off" placeholder="<?php esc_attr_e( 'Search quests and members…', 'quest-theme' ); ?>" role="combobox" aria-expanded="false" aria-controls="q-search-list" aria-autocomplete="list">
			<ul class="q-search__list" id="q-search-list" role="listbox" hidden></ul>
		</form>
	<?php endif; ?>
	<div class="q-account">
		<button type="button" class="q-ibtn" data-sound-toggle aria-pressed="true" aria-label="<?php esc_attr_e( 'Sounds on or off', 'quest-theme' ); ?>">
			<svg class="q-ico-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10v4h4l5 4V6L8 10z"/><path d="M16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12"/></svg>
			<svg class="q-ico-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10v4h4l5 4V6L8 10z"/><path d="M17 9l5 6M22 9l-5 6"/></svg>
		</button>
		<button type="button" class="q-ibtn" data-theme-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Dark mode', 'quest-theme' ); ?>">
			<svg class="q-ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>
			<svg class="q-ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5"/></svg>
		</button>
		<?php if ( class_exists( 'Quest_Quests' ) ) :
			$q_wait = is_user_logged_in() ? Quest_Quests::waiting_count( get_current_user_id() ) : 0;
			?>
			<a class="q-account__link q-questlink" href="<?php echo esc_url( Quest_Quests::board_url() ); ?>"><?php esc_html_e( 'Quests', 'quest-theme' ); ?><?php if ( $q_wait ) : ?> <span class="q-count" title="<?php esc_attr_e( 'Quests waiting for you', 'quest-theme' ); ?>"><?php echo esc_html( number_format_i18n( $q_wait ) ); ?><span class="screen-reader-text"> <?php esc_html_e( 'waiting for you', 'quest-theme' ); ?></span></span><?php endif; ?></a>
		<?php endif; ?>
		<?php if ( is_user_logged_in() && class_exists( 'Quest_Feed' ) ) : ?>
			<a class="q-account__link" href="<?php echo esc_url( Quest_Feed::community_url() ); ?>"><?php esc_html_e( 'Feed', 'quest-theme' ); ?></a>
		<?php endif; ?>
		<?php if ( is_user_logged_in() ) : ?>
			<?php if ( class_exists( 'Quest_Profiles' ) ) : ?>
				<a class="q-account__me" href="<?php echo esc_url( Quest_Profiles::profile_url( get_current_user_id() ) ); ?>">
					<?php echo get_avatar( get_current_user_id(), 32 ); ?>
					<span><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( class_exists( 'Quest_Finances' ) && '' !== Quest_Accounts::role_of( get_current_user_id() ) ) : ?>
				<a class="q-account__link" href="<?php echo esc_url( Quest_Finances::url() ); ?>"><?php esc_html_e( 'Finances', 'quest-theme' ); ?></a>
			<?php endif; ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-theme' ); ?></a>
		<?php else : ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-theme' ); ?></a>
			<a class="q-btn" href="<?php echo esc_url( home_url( '/join/' ) ); ?>"><?php esc_html_e( 'Join', 'quest-theme' ); ?></a>
		<?php endif; ?>
	</div>
</header>
<main class="q-main">
