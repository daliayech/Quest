<?php
/**
 * Site languages: English, French and Arabic (right to left).
 *
 * Which language a page is in, first match wins:
 *   1. ?lang=fr in the address (the language menu uses this, and it is remembered);
 *   2. a member's own saved choice (WordPress' "locale" user setting, so wp-admin follows it too);
 *   3. a visitor's earlier choice (cookie);
 *   4. the browser's language, when it is one of the three;
 *   5. the site language in Settings → General, else English.
 *
 * Translations live in languages/ (.po = the text to edit, .l10n.php = what WordPress reads).
 *
 * History lines, transactions and coin notes are saved as finished sentences, in the language of
 * whoever caused them. replay() turns them back into the reader's language when they are shown.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_I18n {

	const COOKIE = 'quest_lang';
	const PARAM  = 'lang';
	const LANGS  = array(
		'en' => array( 'locale' => 'en_US', 'name' => 'English' ),
		'fr' => array( 'locale' => 'fr_FR', 'name' => 'Français' ),
		'ar' => array( 'locale' => 'ar', 'name' => 'العربية' ),
	);

	/** Month and day names, used only while WordPress' own language pack isn't installed. */
	const DATES = array(
		'fr_FR' => array(
			'months' => array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' ),
			'short'  => array( 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc' ),
			'days'   => array( 'dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi' ),
			'dshort' => array( 'dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam' ),
			'dinit'  => array( 'D', 'L', 'M', 'M', 'J', 'V', 'S' ),
			'number' => array( 'thousands_sep' => "\u{00A0}", 'decimal_point' => ',' ),
		),
		'ar'    => array(
			'months' => array( 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' ),
			'short'  => array( 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' ),
			'days'   => array( 'الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت' ),
			'dshort' => array( 'أحد', 'إثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت' ),
			'dinit'  => array( 'ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س' ),
			'number' => array( 'thousands_sep' => ',', 'decimal_point' => '.' ),
		),
	);

	/** Called while plugins load, before WordPress reads any translation. */
	public static function init(): void {
		add_filter( 'locale', array( __CLASS__, 'filter_locale' ), 5 );
		add_filter( 'determine_locale', array( __CLASS__, 'filter_locale' ), 5 ); // 5: a deliberate switch_to_locale() still wins.
		add_action( 'setup_theme', array( __CLASS__, 'remember' ) );
		add_action( 'setup_theme', array( __CLASS__, 'allow_switching' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'patch_dates' ), 0 );
		add_action( 'change_locale', array( __CLASS__, 'patch_dates' ) ); // Emails are written in their reader's language.
		add_action( 'user_register', array( __CLASS__, 'on_register' ) );
		add_action( 'send_headers', array( __CLASS__, 'headers' ) );
		add_action( 'wp_head', array( __CLASS__, 'alternates' ), 2 );
		add_action( 'quest_daily', array( __CLASS__, 'install_packs' ) );
		add_action( 'quest_language_packs', array( __CLASS__, 'install_packs' ) );
		add_filter( 'option_date_format', array( __CLASS__, 'date_format' ) );
		add_filter( 'option_time_format', array( __CLASS__, 'time_format' ) );
		add_filter( 'get_' . Quest_Specialties::TAXONOMY, array( __CLASS__, 'term' ) );
		add_filter( 'the_title', array( __CLASS__, 'page_title' ), 10, 2 );
		add_filter( 'single_post_title', array( __CLASS__, 'page_title' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* Which language                                                      */
	/* ------------------------------------------------------------------ */

	/** The language of this page: en, fr or ar. */
	public static function current(): string {
		return self::from_locale( determine_locale() ) ?: 'en';
	}

	private static function from_locale( string $locale ): string {
		$lang = strtolower( substr( $locale, 0, 2 ) );
		return isset( self::LANGS[ $lang ] ) ? $lang : '';
	}

	private static function asked(): string {
		$lang = isset( $_GET[ self::PARAM ] ) && is_string( $_GET[ self::PARAM ] ) ? sanitize_key( $_GET[ self::PARAM ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only picks a language.
		return isset( self::LANGS[ $lang ] ) ? $lang : '';
	}

	/** Best of our languages for the browser's Accept-Language header, or ''. */
	public static function from_browser( string $header ): string {
		$best = '';
		$top  = 0.0;
		foreach ( explode( ',', $header ) as $part ) {
			$bits = explode( ';', trim( $part ) );
			$lang = self::from_locale( trim( $bits[0] ) );
			$q    = isset( $bits[1] ) && preg_match( '/q=([0-9.]+)/', $bits[1], $m ) ? (float) $m[1] : 1.0;
			if ( '' !== $lang && $q > $top ) {
				$best = $lang;
				$top  = $q;
			}
		}
		return $best;
	}

	/** @param string $locale what WordPress would use on its own */
	public static function filter_locale( $locale ): string {
		$locale = (string) $locale;
		if ( wp_installing() || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return $locale;
		}
		static $busy = false;
		if ( $busy || ! function_exists( 'wp_get_current_user' ) ) {
			return $locale;
		}
		$asked = self::asked();
		if ( '' !== $asked ) {
			return self::LANGS[ $asked ]['locale'];
		}
		// Reading the signed-in member can itself ask for the locale, hence the guard.
		$busy = true;
		$uid  = did_action( 'plugins_loaded' ) || doing_action( 'plugins_loaded' ) ? get_current_user_id() : 0;
		$own  = $uid ? (string) get_user_meta( $uid, 'locale', true ) : '';
		$busy = false;
		if ( '' !== $own ) {
			return $own;
		}
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( $_COOKIE[ self::COOKIE ] ) : '';
		$lang   = isset( self::LANGS[ $cookie ] ) ? $cookie : self::from_browser( (string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- matched against a fixed list.
		return '' !== $lang ? self::LANGS[ $lang ]['locale'] : $locale;
	}

	/** Keep a choice made with ?lang=. Members go back to the clean address; visitors stay on it. */
	public static function remember(): void {
		$lang = self::asked();
		if ( '' === $lang || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || wp_doing_ajax() || headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, $lang, array(
			'expires'  => time() + YEAR_IN_SECONDS,
			'path'     => COOKIEPATH ?: '/',
			'domain'   => COOKIE_DOMAIN ?: '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
		$uid = get_current_user_id();
		if ( $uid ) {
			update_user_meta( $uid, 'locale', self::LANGS[ $lang ]['locale'] );
			wp_safe_redirect( remove_query_arg( self::PARAM ) );
			exit;
		}
	}

	/** New accounts start in the language they signed up in. */
	public static function on_register( int $user_id ): void {
		if ( ! is_user_logged_in() && ! get_user_meta( $user_id, 'locale', true ) ) {
			update_user_meta( $user_id, 'locale', self::LANGS[ self::current() ]['locale'] );
		}
	}

	/** This page in another language. */
	public static function url( string $lang ): string {
		return add_query_arg( self::PARAM, $lang, remove_query_arg( self::PARAM ) );
	}

	/** Links to the three languages, each written in its own language. */
	public static function menu( string $class = 'q-langs' ): string {
		$now = self::current();
		$out = '<ul class="' . esc_attr( $class ) . '">';
		foreach ( self::LANGS as $lang => $l ) {
			$out .= '<li><a href="' . esc_url( self::url( $lang ) ) . '" lang="' . esc_attr( $lang ) . '" dir="' . ( 'ar' === $lang ? 'rtl' : 'ltr' ) . '" rel="nofollow"' . ( $lang === $now ? ' aria-current="true"' : '' ) . '>' . esc_html( $l['name'] ) . '</a></li>';
		}
		return $out . '</ul>';
	}

	/** One address serves three languages, so caches must keep them apart. */
	public static function headers(): void {
		if ( ! is_admin() ) {
			header( 'Vary: Cookie, Accept-Language', false );
		}
	}

	/** Tell search engines about the three versions of a public page. */
	public static function alternates(): void {
		if ( is_user_logged_in() || is_404() ) {
			return;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- escaped below.
		$root = wp_parse_url( home_url() );
		$base = ( $root['scheme'] ?? 'https' ) . '://' . ( $root['host'] ?? '' ) . ( isset( $root['port'] ) ? ':' . $root['port'] : '' ) . $path;
		foreach ( array_keys( self::LANGS ) as $lang ) {
			echo '<link rel="alternate" hreflang="' . esc_attr( $lang ) . '" href="' . esc_url( add_query_arg( self::PARAM, $lang, $base ) ) . '">' . "\n";
		}
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $base ) . '">' . "\n";
	}

	/** "→" (from this to that) or "←" (go back), turned round when the page reads right to left. */
	public static function arrow( bool $back = false ): string {
		return $back === is_rtl() ? '→' : '←';
	}

	/* ------------------------------------------------------------------ */
	/* WordPress' own words, dates and numbers                             */
	/* ------------------------------------------------------------------ */

	/** Fetch WordPress' French and Arabic packs (login errors, wp-admin, dates) if they are missing. */
	public static function install_packs(): void {
		$missing = array_diff( array( 'fr_FR', 'ar' ), get_available_languages() );
		if ( ! $missing || ! wp_is_file_mod_allowed( 'download_language_pack' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( ! wp_can_install_language_pack() ) {
			return;
		}
		foreach ( $missing as $locale ) {
			wp_download_language_pack( $locale );
		}
	}

	/**
	 * Emails switch to their reader's language, which WordPress only allows for languages whose
	 * pack it has. It makes that list once, between these two hooks: add ours, pack or not.
	 */
	public static function allow_switching(): void {
		$add = fn( $langs ) => array_unique( array_merge( (array) $langs, array( 'fr_FR', 'ar' ) ) );
		add_filter( 'get_available_languages', $add );
		add_action( 'after_setup_theme', fn() => remove_filter( 'get_available_languages', $add ), 0 );
	}

	/** Without those packs: still write right to left, and use local month and day names. */
	public static function patch_dates(): void {
		global $wp_locale;
		$locale = determine_locale();
		if ( ! $wp_locale instanceof WP_Locale || ! isset( self::DATES[ $locale ] ) ) {
			return;
		}
		if ( 'ar' === $locale ) {
			$wp_locale->text_direction = 'rtl';
		}
		if ( 'January' !== $wp_locale->get_month( 1 ) ) {
			return; // The real pack is there.
		}
		$d = self::DATES[ $locale ];
		foreach ( array_values( $wp_locale->month ) as $i => $old ) {
			$key                                          = zeroise( $i + 1, 2 );
			$wp_locale->month[ $key ]                     = $d['months'][ $i ];
			$wp_locale->month_genitive[ $key ]            = $d['months'][ $i ];
			$wp_locale->month_abbrev[ $d['months'][ $i ] ] = $d['short'][ $i ];
		}
		foreach ( $d['days'] as $i => $name ) {
			$wp_locale->weekday[ $i ]           = $name;
			$wp_locale->weekday_abbrev[ $name ]  = $d['dshort'][ $i ];
			$wp_locale->weekday_initial[ $name ] = $d['dinit'][ $i ];
		}
		$wp_locale->number_format = $d['number'];
	}

	/** "December 23, 2026" order only suits English. A format the admin chose is left alone. */
	public static function date_format( $format ) {
		return 'F j, Y' === $format && ! self::on_settings() && 'en' !== self::current() ? 'j F Y' : $format;
	}

	public static function time_format( $format ) {
		return 'g:i a' === $format && ! self::on_settings() && 'en' !== self::current() ? 'H:i' : $format;
	}

	private static function on_settings(): bool {
		return is_admin() && in_array( $GLOBALS['pagenow'] ?? '', array( 'options-general.php', 'options.php' ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Names saved in the database                                         */
	/* ------------------------------------------------------------------ */

	/** Specialties are stored in English; show them in the reader's language. Not on the screen where admins rename them. */
	public static function term( $term ) {
		if ( ! $term instanceof WP_Term || 'en' === self::current() ) {
			return $term;
		}
		$screen = isset( $_REQUEST['taxonomy'] ) ? sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( is_admin() && Quest_Specialties::TAXONOMY === $screen ) {
			return $term;
		}
		$term->name = self::term_name( $term->name );
		return $term;
	}

	/** Names the admin added have no translation and stay as typed. */
	public static function term_name( string $name ): string {
		$name = wp_specialchars_decode( $name );
		return translate_with_gettext_context( $name, 'specialty', 'quest-core' ); // phpcs:ignore WordPress.WP.I18n -- names listed in Quest_Specialties::translatable().
	}

	/** The Join, Log in and Set up pages were created with English titles. */
	public static function page_title( $title, $post = 0 ) {
		$id = $post instanceof WP_Post ? $post->ID : (int) $post;
		if ( ! $id || is_admin() ) {
			return $title;
		}
		foreach ( Quest_Accounts::pages() as $option => $page ) {
			if ( (int) get_option( $option ) === $id ) {
				return $page[1];
			}
		}
		return $title;
	}

	/* ------------------------------------------------------------------ */
	/* Saved sentences                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Every sentence Quest saves (history, transactions, coins, XP), as written in the code.
	 * true = its %s parts can hold Quest's own words (a badge, a rank, a mission), so translate those too.
	 * Add new ones here when a module saves a new kind of line.
	 */
	const SAVED = array(
		// Quest history.
		'Quest sheet created.' => false, 'Quest sheet edited.' => false,
		'Published on the quest board. Recruiting.' => false, 'Published. Recruiting by invite.' => false,
		'Invited %1$s as %2$s.' => false, '%1$s left the role %2$s.' => false, '%1$s was taken off the role %2$s.' => false,
		'Role removed: %1$s. %2$s left the quest.' => false, 'Added the role %1$s (%2$s).' => false,
		'Back to recruiting until the role is filled. The money stays held.' => false,
		'Funded: %s held by Quest (test payment).' => false, 'Work started.' => false,
		'Objective done: "%s".' => false, 'Objective reopened: "%s".' => false,
		'Sent %1$d file for "%2$s".' => false, 'Took back the file %1$s from "%2$s".' => false,
		'%s sent the final delivery for review.' => false, 'Changes asked. Back in progress.' => false,
		'Delivery approved. Quest completed.' => false, 'Quest cancelled: %s' => false, 'Quest cancelled.' => false,
		'Reason for the dispute: %s' => false, '%s opened a dispute. The Quest team will look at it.' => false,
		'Dispute closed by the Quest team: work continues.' => false,
		'Dispute closed by the Quest team: quest completed.' => false,
		'Dispute closed by the Quest team: quest cancelled and refunded.' => false,
		'Review sent for %s.' => false, '%s rated the company.' => false,
		// Changes to the sheet.
		'Updated the proposed changes. The team has to confirm them again.' => false,
		'Proposed changes to the quest sheet. They apply once the team confirms.' => false,
		'Everyone confirmed: the changes to the quest sheet now apply.' => false,
		'Confirmed the proposed changes.' => false, 'Withdrew the proposed changes.' => false,
		'Declined the proposed changes. The sheet stays as it was.' => false,
		'Declined the proposed changes: %s. The sheet stays as it was.' => false,
		'The description was rewritten.' => false, 'The deliverables changed.' => false,
		'The quest will be shown on the quest board.' => false, 'The quest will be invite-only.' => false,
		'New role: %1$s, %2$s' => false, 'Role removed: %1$s. %2$s would leave the quest.' => false,
		'Open role removed: %s' => false, 'New objective: %s' => false, 'Objective removed: %s' => false,
		'The objectives were put in a new order.' => false, '%1$s: %2$s → %3$s' => true,
		'Pay for %s' => false, 'Specialty for %s' => false,
		// Trades, snipes and pitches.
		'%1$s countered for %2$s: %3$s.' => false, 'Deal: %1$s joins as %2$s for %3$s.' => false,
		'The deadline moved to %s, as agreed in the deal.' => false, '%1$s declined the role %2$s.' => false,
		'The offer to %1$s for %2$s was withdrawn.' => false, '%1$s sniped the role %2$s.' => false,
		'Snipe by %1$s: %2$s.' => true, 'Snipe confirmed: counter-offer to %1$s for %2$s: %3$s.' => false,
		'Snipe accepted: %1$s joins as %2$s for %3$s.' => false,
		'The offer to %1$s for %2$s expired after 7 days. The role is open again.' => false,
		'%1$s pitched this project to %2$s.' => false,
		'Pitch accepted. The project is now a Co-op quest, recruiting by invite.' => false,
		'Pitch accepted. The company finishes the quest sheet, then publishes it.' => false,
		'The company declined the pitch.' => false, 'The creator withdrew the pitch.' => false,
		'The pitch expired after 7 days without an answer.' => false,
		// Orders.
		'Order started: %s package.' => false,
		'Paid %s (test payment). Quest holds the money until the order is complete.' => false,
		'Delivery accepted. Order complete.' => false, 'No answer for %d days, so the delivery was accepted.' => false,
		'Order cancelled: %s' => false, 'Order cancelled.' => false,
		'Order cancelled: the buyer changed their mind.' => false,
		'Problem solved and closed. The order goes on.' => false,
		'Problem decided by the Quest team: the work goes on. Reason: %s' => false,
		'Problem decided by the Quest team: the order is complete and the creator is paid. Reason: %s' => false,
		'Problem decided by the Quest team: the order is cancelled and the buyer refunded. Reason: %s' => false,
		// Money.
		'Co-op quest: %s (test payment)' => false, 'Co-op quest: %s (test)' => false, 'Refund, lower total pay: %s (test)' => false, 'Refund, cancelled quest: %s (test)' => false,
		'Service order: %s (test payment)' => false, 'Service order: %s (test)' => false, 'Refund, cancelled order: %s (test)' => false,
		'Order reopened after a problem: %s (test)' => false,
		// Coins and boosts.
		'%1$s pack: %2$s coins (test purchase, no money taken)' => true, 'Reached level %d' => false,
		'Promoted to %s for the first time' => true, 'Co-op quest completed: %s' => false,
		'Taken back: the order “%s” was refunded after a problem' => false,
		'Taken back: the quest “%s” was refunded after a dispute' => false, 'Order completed: %s' => false,
		'Taken back: a post you shared was deleted within a day' => false,
		'Number %1$d on the %2$s leaderboard for the first time' => true, 'Posted a Solo quest (first of the day)' => false,
		'Badge unlocked: %s' => true, 'First step: %s' => true, 'Daily mission: %s' => true, 'Weekly mission: %s' => true,
		'All daily missions done' => false, 'Login streak: day %1$d of 7 (%2$d day in a row)' => false,
		'Snipe confirmed: %s' => false, 'Review received on your Solo quest: %s' => false,
		'Invited friend finished a first quest: %s' => false, 'Added by Quest: %s' => true, 'Taken back by Quest: %s' => true,
		'Boost cancelled before it started: “%s”' => false, 'Boost refund: “%1$s” reached %2$s of %3$s views' => false,
		'%1$s boost: %2$s (%3$d day)' => true,
		// XP.
		'Review removed: the XP is kept, its rank points are reversed.' => false,
	);

	/** A saved line, in the reader's language. Anything not recognised comes back untouched. */
	public static function replay( string $text ): string {
		static $memo = array();
		if ( '' === $text ) {
			return $text;
		}
		return $memo[ $text ] ??= implode( "\n", array_map( array( __CLASS__, 'replay_line' ), explode( "\n", $text ) ) );
	}

	/** For quest messages: only the first line can be a sentence Quest wrote ("Sent 2 files for…"). */
	public static function replay_first( string $text ): string {
		$lines    = explode( "\n", $text, 2 );
		$lines[0] = self::match_line( $lines[0] ) ?? $lines[0];
		return implode( "\n", $lines );
	}

	/** The same for a list of rows; $field is the property (or key) holding the sentence. */
	public static function replay_rows( array $rows, string $field ): array {
		foreach ( $rows as $i => $row ) {
			if ( is_object( $row ) && isset( $row->$field ) ) {
				$row->$field = self::replay( (string) $row->$field );
			} elseif ( is_array( $row ) && isset( $row[ $field ] ) ) {
				$rows[ $i ][ $field ] = self::replay( (string) $row[ $field ] );
			}
		}
		return $rows;
	}

	private static function replay_line( string $line ): string {
		$found = self::match_line( $line );
		if ( null !== $found ) {
			return $found;
		}
		// "Lina B.: Sent 2 files…" (a name in front), or a fixed sentence followed by an admin's note.
		$at = strpos( $line, ': ' );
		if ( $at ) {
			$rest = self::match_line( substr( $line, $at + 2 ) );
			if ( null !== $rest ) {
				return substr( $line, 0, $at + 2 ) . $rest;
			}
		}
		foreach ( self::SAVED as $id => $words ) {
			if ( 0 !== strpos( $id, 'Dispute closed' ) ) {
				continue;
			}
			foreach ( array_keys( self::LANGS ) as $lang ) {
				$start = self::lookup( $lang, $id ) ?? $id;
				if ( str_starts_with( $line, $start . ' ' ) ) {
					return translate( $id, 'quest-core' ) . substr( $line, strlen( $start ) ); // phpcs:ignore WordPress.WP.I18n
				}
			}
		}
		return $line;
	}

	private static function match_line( string $line ): ?string {
		$now = self::current();
		foreach ( self::patterns() as list( $id, $lang, $regex, $order ) ) {
			if ( ! preg_match( $regex, $line, $m ) ) {
				continue;
			}
			if ( $lang === $now ) {
				return $line;
			}
			$args = array();
			foreach ( $order as $i => $n ) {
				$args[ $n ] = self::SAVED[ $id ] || 'Former member' === $m[ $i + 1 ] ? self::word( $m[ $i + 1 ] ) : $m[ $i + 1 ];
			}
			ksort( $args );
			return self::fill( $id, $args );
		}
		return null;
	}

	/** The sentence in the reader's language, with its parts put back. */
	private static function fill( string $id, array $args ): string {
		$plural = self::plurals()[ $id ] ?? null;
		if ( $plural ) {
			$n    = (int) preg_replace( '/\D/', '', (string) ( $args[ $plural[1] ] ?? '1' ) );
			$text = _n( $id, $plural[0], $n, 'quest-core' ); // phpcs:ignore WordPress.WP.I18n
		} else {
			$text = translate( $id, 'quest-core' ); // phpcs:ignore WordPress.WP.I18n
		}
		return vsprintf( str_replace( array( '$d', '%d' ), array( '$s', '%s' ), $text ), $args );
	}

	/** Saved sentences with a plural: the plural text, and which part is the number. */
	private static function plurals(): array {
		return array(
			'Sent %1$d file for "%2$s".'                       => array( 'Sent %1$d files for "%2$s".', 1 ),
			'Login streak: day %1$d of 7 (%2$d day in a row)' => array( 'Login streak: day %1$d of 7 (%2$d days in a row)', 2 ),
			'%1$s boost: %2$s (%3$d day)'                      => array( '%1$s boost: %2$s (%3$d days)', 3 ),
		);
	}

	/** Each saved sentence as a pattern, in every language, the most specific first. */
	private static function patterns(): array {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$list = array();
		foreach ( array_keys( self::SAVED ) as $id ) {
			$plural = self::plurals()[ $id ][0] ?? '';
			foreach ( array_keys( self::LANGS ) as $lang ) {
				$forms = array_filter( array( $id, $plural ) );
				if ( 'en' !== $lang ) {
					$found = self::lookup( $lang, '' !== $plural ? $id . "\0" . $plural : $id );
					$forms = null === $found ? array() : array_unique( explode( "\0", $found ) );
				}
				foreach ( $forms as $form ) {
					$order = array();
					$parts = preg_split( '/(%(?:\d+\$)?[sd])/', $form, -1, PREG_SPLIT_DELIM_CAPTURE );
					$regex = '';
					$size  = 0;
					foreach ( $parts as $i => $part ) {
						if ( $i % 2 ) {
							$order[] = preg_match( '/%(\d+)\$/', $part, $m ) ? (int) $m[1] : count( $order ) + 1;
							$regex  .= str_ends_with( $part, 'd' ) ? '(\d+)' : '(.+?)';
						} else {
							$regex .= preg_quote( $part, '/' );
							$size  += strlen( $part );
						}
					}
					// A number written out in words ("two files") leaves its own part out: skip that form.
					if ( count( $order ) === preg_match_all( '/%(?:\d+\$)?[sd]/', $id ) ) {
						$list[] = array( $id, $lang, '/^' . $regex . '$/u', $order, $size );
					}
				}
			}
		}
		usort( $list, fn( $a, $b ) => $b[4] <=> $a[4] );
		return $list;
	}

	/** One of Quest's own words (a badge, rank, mission, package…), whichever language it was saved in. */
	private static function word( string $text ): string {
		static $back = null;
		if ( null === $back ) {
			$back = array();
			foreach ( array( 'fr', 'ar' ) as $lang ) {
				foreach ( self::catalog( $lang ) as $key => $value ) {
					if ( ! str_contains( $key, "\0" ) && ! str_contains( $key, '%' ) ) {
						$back[ $value ] ??= $key;
					}
				}
			}
		}
		$en = self::catalog( 'fr' );
		foreach ( array( $text, "badge title\4" . $text, "specialty\4" . $text, "coin pack\4" . $text ) as $key ) {
			if ( isset( $en[ $key ] ) ) {
				return self::say( $key );
			}
		}
		if ( isset( $back[ $text ] ) ) {
			return self::say( $back[ $text ] );
		}
		// The leaderboard titles are built from a category: "Video Champion".
		foreach ( array_keys( self::LANGS ) as $lang ) {
			list( $before, $after ) = explode( '%s', self::lookup( $lang, '%s Champion' ) ?? '%s Champion' );
			$name = substr( $text, strlen( $before ), max( 0, strlen( $text ) - strlen( $before . $after ) ) );
			if ( '' !== $name && $text === $before . $name . $after ) {
				/* translators: %s: category name. A title, e.g. "Video Champion". */
				return sprintf( __( '%s Champion', 'quest-core' ), self::word( $name ) );
			}
		}
		return self::match_line( $text ) ?? $text;
	}

	private static function say( string $key ): string {
		$bits = explode( "\4", $key, 2 );
		return isset( $bits[1] )
			? translate_with_gettext_context( $bits[1], $bits[0], 'quest-core' ) // phpcs:ignore WordPress.WP.I18n
			: translate( $key, 'quest-core' ); // phpcs:ignore WordPress.WP.I18n
	}

	private static function lookup( string $lang, string $key ): ?string {
		return self::catalog( $lang )[ $key ] ?? null;
	}

	/** All of a language's translations, read once from the file WordPress uses. */
	private static function catalog( string $lang ): array {
		static $all = array();
		if ( ! isset( $all[ $lang ] ) ) {
			$file         = QUEST_CORE_DIR . 'languages/quest-core-' . self::LANGS[ $lang ]['locale'] . '.l10n.php';
			$data         = 'en' !== $lang && is_readable( $file ) ? include $file : array();
			$all[ $lang ] = (array) ( $data['messages'] ?? array() );
		}
		return $all[ $lang ];
	}
}
