<?php
/**
 * Connected social accounts: a member signs in to YouTube, Instagram, TikTok or Twitch once, and Quest
 * reads their audience numbers from the platform every day. Those numbers need no screenshot and no
 * review. Quest_Audience mixes them with the numbers typed by hand (every other platform).
 *
 * The flow is OAuth: start() sends the member to the platform, which sends them back to
 * /connect/{platform}/ with a code, and finish() swaps the code for keys. The keys are saved encrypted.
 * Quest only asks to read, never to post.
 *
 * Each platform needs an app made by Quest in its developer console (wp-admin > Quest Audience >
 * Connections). Until its app is saved and switched on, a platform stays "typed by hand".
 *
 * YouTube's rules are the strictest (developers.google.com/youtube/terms/developer-policies):
 * - what isn't public on YouTube (watch time, countries, ages) may only be shown to the member, unless
 *   YouTube allows more: see youtube_full();
 * - its numbers may not be added to those of other platforms: see Quest_Audience::reach();
 * - numbers that can't be refreshed for 30 days are deleted, and so is everything on disconnect.
 *
 * User meta:
 * - quest_social_links       slug => { id, handle, access, refresh, expires, scopes, since, synced, failed, state, data }
 * - quest_social_next        when the next refresh is due (unix time), missing when nothing is connected
 * - quest_social_id_{slug}   scrambled platform id, so that one social account serves one Quest account
 * - quest_social_live        1 while connected numbers show on the profile
 *
 * @package Quest
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Social_Links {

	const META      = 'quest_social_links';
	const NEXT      = 'quest_social_next';
	const LIVE      = 'quest_social_live';
	const ID_PREFIX = 'quest_social_id_';
	const OPTION    = 'quest_social_apps'; // { base, youtube_full, apps: { slug: { id, secret, on } } }
	const HOOK      = 'quest_social_sync';
	const QUERY_VAR = 'quest_connect';

	const EVERY     = DAY_IN_SECONDS;       // between two refreshes
	const RETRY     = 6 * HOUR_IN_SECONDS;  // after a failure
	const KEEP      = 30 * DAY_IN_SECONDS;  // numbers that can't be refreshed are deleted after this
	const BY_HAND   = 10 * MINUTE_IN_SECONDS; // between two presses of "Update now"
	const RUN_TIME  = 40;                   // seconds one background run may take
	const PERIOD    = 30 * DAY_IN_SECONDS;  // average views and watch time
	const MAX_POSTS = 12;                   // Instagram needs one call per post
	const COINS_MIN = 100;                  // followers needed for the "audience verified" coins

	public static function init(): void {
		add_filter( 'query_vars', fn( $v ) => array_merge( $v, array( self::QUERY_VAR ) ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_action( 'template_redirect', array( __CLASS__, 'bounce' ), -40 ); // Before the visitors' gate: nobody is signed in on the test address.
		add_action( 'template_redirect', array( __CLASS__, 'finish' ), 3 );   // After every gate.
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'delete_user', array( __CLASS__, 'forget' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 11 );
		add_action( 'admin_post_quest_social_apps', array( __CLASS__, 'admin_save' ) );
		add_action( 'admin_post_quest_social_drop', array( __CLASS__, 'admin_drop' ) );
	}

	public static function install(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^connect/(youtube|instagram|tiktok|twitch)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/* ------------------------------------------------------------------ */
	/* Platforms and their apps                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * console: where Quest's app is made. must: permissions without which connecting is pointless.
	 * revoke: where a member can take the access back on the platform itself.
	 */
	public static function platforms(): array {
		return array(
			'youtube'   => array(
				'label'   => 'YouTube',
				'console' => 'https://console.cloud.google.com/apis/credentials',
				'scopes'  => array( 'https://www.googleapis.com/auth/youtube.readonly', 'https://www.googleapis.com/auth/yt-analytics.readonly' ),
				'must'    => array( 'https://www.googleapis.com/auth/youtube.readonly' ),
				'revoke'  => 'https://myaccount.google.com/connections',
				'gives'   => self::youtube_full()
					? __( 'Subscribers, average views, watch time, countries, ages and gender.', 'quest-core' )
					: __( 'Subscribers and average views show on your profile. Watch time, countries and ages show only to you.', 'quest-core' ),
			),
			'instagram' => array(
				'label'   => 'Instagram',
				'console' => 'https://developers.facebook.com/apps/',
				'scopes'  => array( 'instagram_business_basic', 'instagram_business_manage_insights' ),
				'must'    => array( 'instagram_business_basic' ),
				'revoke'  => 'https://www.instagram.com/accounts/manage_access/',
				'gives'   => __( 'Followers, average views, reel watch time, countries, ages and gender. Needs a Creator or Business account, and 100 followers for countries and ages.', 'quest-core' ),
			),
			'tiktok'    => array(
				'label'   => 'TikTok',
				'console' => 'https://developers.tiktok.com/apps/',
				'scopes'  => array( 'user.info.basic', 'user.info.profile', 'user.info.stats', 'video.list' ),
				'must'    => array( 'user.info.profile', 'user.info.stats' ),
				'revoke'  => 'https://www.tiktok.com/setting',
				'gives'   => __( 'Followers and average views. TikTok doesn’t share watch time, countries or ages.', 'quest-core' ),
			),
			'twitch'    => array(
				'label'   => 'Twitch',
				'console' => 'https://dev.twitch.tv/console/apps',
				'scopes'  => array(),
				'must'    => array(),
				'revoke'  => 'https://www.twitch.tv/settings/connections',
				'gives'   => __( 'Followers and average views of your past streams. Twitch doesn’t share countries or ages.', 'quest-core' ),
			),
		);
	}

	public static function label( string $slug ): string {
		return self::platforms()[ $slug ]['label'] ?? $slug;
	}

	private static function settings(): array {
		$s = get_option( self::OPTION, array() );
		return array_merge( array( 'base' => '', 'youtube_full' => false, 'apps' => array() ), is_array( $s ) ? $s : array() );
	}

	/** The app of a platform: { id, secret, on }, the secret still encrypted. */
	public static function app( string $slug ): array {
		return array_merge( array( 'id' => '', 'secret' => '', 'on' => false ), (array) ( self::settings()['apps'][ $slug ] ?? array() ) );
	}

	/** Can members connect this platform now? */
	public static function is_on( string $slug ): bool {
		$app = self::app( $slug );
		return $app['on'] && '' !== $app['id'] && '' !== Quest_Copilot_AI::decrypt( $app['secret'] );
	}

	/** May what YouTube keeps private show on profiles, and its subscribers count in the total? Only once YouTube agreed. */
	public static function youtube_full(): bool {
		return (bool) self::settings()['youtube_full'];
	}

	/** Address the platform sends members back to. It must be registered in the app, letter for letter. */
	public static function callback_url( string $slug ): string {
		$base = self::settings()['base'];
		$path = '/connect/' . $slug . '/';
		return '' !== $base ? $base . $path : home_url( $path );
	}

	/** On the test address, platforms treat Quest as a program on the member's own computer. */
	private static function on_localhost( string $url ): bool {
		return in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/** Every connection of a member, slug => link, keys included. */
	private static function all( int $user_id ): array {
		$links = get_user_meta( $user_id, self::META, true );
		return is_array( $links ) ? array_intersect_key( $links, self::platforms() ) : array();
	}

	/** The same without the keys, for pages. */
	public static function links( int $user_id ): array {
		return array_map( fn( $l ) => array_diff_key( $l, array( 'access' => 1, 'refresh' => 1 ) ), self::all( $user_id ) );
	}

	/** Connections that work, slug => link. */
	public static function working( int $user_id ): array {
		return array_filter( self::links( $user_id ), fn( $l ) => 'ok' === ( $l['state'] ?? '' ) );
	}

	/** What other people may see, slug => { handle, synced, followers, views, watch, countries, ages, gender }. */
	public static function shown( int $user_id ): array {
		$out = array();
		foreach ( self::working( $user_id ) as $slug => $l ) {
			$d = array_merge( self::blank(), (array) ( $l['data'] ?? array() ) );
			if ( 'youtube' === $slug && ! self::youtube_full() ) {
				$d = array_merge( $d, array( 'watch' => 0, 'countries' => array(), 'ages' => array(), 'gender' => array() ) );
			}
			if ( $d['followers'] || $d['views'] ) {
				$out[ $slug ] = array( 'handle' => (string) $l['handle'], 'synced' => (int) $l['synced'] ) + $d;
			}
		}
		return $out;
	}

	private static function blank(): array {
		return array( 'followers' => 0, 'views' => 0, 'watch' => 0, 'countries' => array(), 'ages' => array(), 'gender' => array() );
	}

	/** "TN" → "Tunisia", in the reader's language. */
	public static function country( string $code ): string {
		$name = class_exists( 'Locale' ) ? (string) Locale::getDisplayRegion( '-' . $code, determine_locale() ) : '';
		return '' !== $name ? $name : $code;
	}

	/* ------------------------------------------------------------------ */
	/* Connecting                                                          */
	/* ------------------------------------------------------------------ */

	/** "Connect": off to the platform. Returns the Edit profile tab when it can't. */
	public static function start( int $user_id ): string {
		$slug = sanitize_key( wp_unslash( $_POST['platform'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in Quest_Profiles::handle_forms().
		$p    = self::platforms()[ $slug ] ?? null;
		if ( ! $p || ! self::is_on( $slug ) || ! Quest_Audience::unlocked( $user_id ) ) {
			Quest_Profiles::notice( 'error', __( 'This platform can’t be connected right now. Type your numbers by hand instead.', 'quest-core' ) );
			return 'audience';
		}
		$state = wp_generate_password( 40, false );
		$back  = self::callback_url( $slug );
		$keep  = array( 'user' => $user_id, 'slug' => $slug, 'back' => $back, 'verifier' => '' );
		$args  = array(
			'client_id'     => self::app( $slug )['id'],
			'redirect_uri'  => $back,
			'response_type' => 'code',
			'scope'         => implode( ' ', $p['scopes'] ),
			'state'         => $state,
		);
		switch ( $slug ) {
			case 'youtube':
				$url  = 'https://accounts.google.com/o/oauth2/v2/auth';
				$args += array( 'access_type' => 'offline', 'prompt' => 'consent select_account' );
				break;
			case 'instagram':
				$url           = 'https://www.instagram.com/oauth/authorize';
				$args['scope'] = implode( ',', $p['scopes'] );
				break;
			case 'tiktok':
				$url                = 'https://www.tiktok.com/v2/auth/authorize/';
				$args['client_key'] = $args['client_id'];
				$args['scope']      = implode( ',', $p['scopes'] );
				unset( $args['client_id'] );
				if ( self::on_localhost( $back ) ) {
					$keep['verifier'] = wp_generate_password( 64, false );
					$args            += array( 'code_challenge' => hash( 'sha256', $keep['verifier'] ), 'code_challenge_method' => 'S256' ); // TikTok wants hex, not base64.
				}
				break;
			default:
				$url  = 'https://id.twitch.tv/oauth2/authorize';
				$args += array( 'force_verify' => 'true' );
		}
		set_transient( 'quest_social_' . hash( 'sha256', $state ), $keep, 15 * MINUTE_IN_SECONDS );
		nocache_headers();
		wp_redirect( $url . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- fixed addresses above.
		exit;
	}

	/** Back on the test address (localhost), where the member isn't signed in: carry on at the site's own address. */
	public static function bounce(): void {
		$slug = (string) get_query_var( self::QUERY_VAR );
		if ( ! isset( self::platforms()[ $slug ] ) ) {
			return;
		}
		$home = wp_parse_url( home_url( '/' ) );
		$host = $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		if ( strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ) === strtolower( $host ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		$args = array();
		foreach ( array( 'code', 'state', 'error' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args[ $k ] = wp_unslash( $_GET[ $k ] ); // phpcs:ignore WordPress.Security
			}
		}
		nocache_headers();
		wp_safe_redirect( home_url( '/connect/' . $slug . '/' ) . ( $args ? '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) : '' ) );
		exit;
	}

	/** Back from the platform. */
	public static function finish(): void {
		$slug = (string) get_query_var( self::QUERY_VAR );
		if ( ! isset( self::platforms()[ $slug ] ) || ! is_user_logged_in() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state is the nonce.
		$get   = fn( string $k ) => isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		$state = $get( 'state' );
		$code  = $get( 'code' );
		$error = $get( 'error' );
		// phpcs:enable
		$user_id = get_current_user_id();
		$key     = 'quest_social_' . hash( 'sha256', $state );
		$keep    = '' !== $state ? get_transient( $key ) : false;
		delete_transient( $key ); // Works once.
		$label = self::label( $slug );

		if ( ! is_array( $keep ) || $keep['user'] !== $user_id || $keep['slug'] !== $slug || ! self::is_on( $slug ) || ! Quest_Audience::unlocked( $user_id ) ) {
			/* translators: %s: platform */
			$fail = sprintf( __( 'The link to %s expired. Press Connect again.', 'quest-core' ), $label );
		} elseif ( '' !== $error || '' === $code ) {
			/* translators: %s: platform */
			$fail = sprintf( __( '%s wasn’t connected, because the access was refused. Nothing changed.', 'quest-core' ), $label );
		} else {
			$done = self::connect( $user_id, $slug, $code, $keep );
			$fail = is_wp_error( $done ) ? self::explain( $done, $label ) : '';
		}
		if ( '' !== $fail ) {
			Quest_Profiles::notice( 'error', $fail );
		} else {
			/* translators: %s: platform */
			Quest_Profiles::notice( 'success', sprintf( __( '%s is connected. Your numbers now update by themselves every day.', 'quest-core' ), $label ) );
		}
		nocache_headers();
		wp_safe_redirect( Quest_Profiles::edit_url( 'audience' ) );
		exit;
	}

	/** @return true|WP_Error */
	private static function connect( int $user_id, string $slug, string $code, array $keep ) {
		$keys = self::first_keys( $slug, $code, $keep );
		if ( is_wp_error( $keys ) ) {
			return $keys;
		}
		if ( array_diff( self::platforms()[ $slug ]['must'], $keys['scopes'] ) ) {
			self::revoke( $slug, $keys );
			return new WP_Error( 'scopes' );
		}
		$read = self::read( $slug, $keys );
		if ( is_wp_error( $read ) ) {
			self::revoke( $slug, $keys );
			return $read;
		}
		// One social account serves one Quest account, or its followers would count several times.
		$hash  = hash_hmac( 'sha256', $slug . '|' . $read['id'], wp_salt( 'auth' ) );
		$other = get_users( array( 'meta_key' => self::ID_PREFIX . $slug, 'meta_value' => $hash, 'exclude' => array( $user_id ), 'fields' => 'ID', 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $other ) {
			return new WP_Error( 'taken' ); // Not revoked: that would cut off the account that has it.
		}
		$links          = self::all( $user_id );
		$links[ $slug ] = array(
			'id'       => $read['id'],
			'handle'   => $read['handle'],
			'since'    => microtime( true ),
			'synced'   => time(),
			'failed'   => 0,
			'state'    => 'ok',
			'data'     => $read['data'],
			'extra_at' => $read['extra'] ? time() : 0,
		) + self::lock_keys( $keys );
		update_user_meta( $user_id, self::ID_PREFIX . $slug, $hash );
		self::store( $user_id, $links );
		return true;
	}

	/** Keys as they are saved. */
	private static function lock_keys( array $keys ): array {
		return array(
			'access'  => Quest_Copilot_AI::encrypt( $keys['access'] ),
			'refresh' => '' !== $keys['refresh'] ? Quest_Copilot_AI::encrypt( $keys['refresh'] ) : '',
			'expires' => $keys['expires'],
			'scopes'  => $keys['scopes'],
		);
	}

	private static function open_keys( array $link ): array {
		return array(
			'access'  => Quest_Copilot_AI::decrypt( (string) ( $link['access'] ?? '' ) ),
			'refresh' => Quest_Copilot_AI::decrypt( (string) ( $link['refresh'] ?? '' ) ),
			'expires' => (int) ( $link['expires'] ?? 0 ),
			'scopes'  => (array) ( $link['scopes'] ?? array() ),
		);
	}

	/** Save every link of a member, and what follows from them: next refresh, badge, Showcase filter, coins. */
	private static function store( int $user_id, array $links ): void {
		$links ? update_user_meta( $user_id, self::META, $links ) : delete_user_meta( $user_id, self::META );
		$next = 0;
		foreach ( $links as $l ) {
			if ( 'ok' === $l['state'] ) {
				$due  = $l['failed'] ? $l['failed'] + self::RETRY : $l['synced'] + self::EVERY;
				$next = $next ? min( $next, $due ) : $due;
			}
		}
		$next ? update_user_meta( $user_id, self::NEXT, $next ) : delete_user_meta( $user_id, self::NEXT );
		self::recount( $user_id );
	}

	public static function recount( int $user_id ): void {
		$shown = self::shown( $user_id );
		$shown ? update_user_meta( $user_id, self::LIVE, 1 ) : delete_user_meta( $user_id, self::LIVE );
		Quest_Audience::recount( $user_id );
		if ( $shown && max( array_column( $shown, 'followers' ) ) >= self::COINS_MIN ) {
			Quest_Coins::first_step( $user_id, 'audience' ); // Paid once only.
		}
	}

	/** "Disconnect" button. */
	public static function stop( int $user_id ): string {
		$slug = sanitize_key( wp_unslash( $_POST['platform'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in Quest_Profiles::handle_forms().
		if ( self::disconnect( $user_id, $slug ) ) {
			/* translators: %s: platform */
			Quest_Profiles::notice( 'success', sprintf( __( '%s is disconnected, and the numbers Quest read from it are deleted.', 'quest-core' ), self::label( $slug ) ) );
		}
		return 'audience';
	}

	/** Give the access back to the platform and delete everything read from it. */
	public static function disconnect( int $user_id, string $slug ): bool {
		$links = self::all( $user_id );
		if ( ! isset( $links[ $slug ] ) ) {
			return false;
		}
		self::revoke( $slug, self::open_keys( $links[ $slug ] ) );
		unset( $links[ $slug ] );
		delete_user_meta( $user_id, self::ID_PREFIX . $slug );
		self::store( $user_id, $links );
		return true;
	}

	/** Every connection at once: the member closes their account. */
	public static function forget( $user_id ): void {
		foreach ( array_keys( self::all( (int) $user_id ) ) as $slug ) {
			self::disconnect( (int) $user_id, $slug );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Refreshing                                                          */
	/* ------------------------------------------------------------------ */

	/** Every hour: the members whose numbers are a day old. */
	public static function run(): void {
		$stop = time() + self::RUN_TIME;
		$due  = get_users( array(
			'meta_key'     => self::NEXT, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'   => time(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => '<=',
			'meta_type'    => 'NUMERIC',
			'orderby'      => 'meta_value_num',
			'order'        => 'ASC',
			'fields'       => 'ID',
			'number'       => 50,
		) );
		foreach ( array_map( 'intval', $due ) as $uid ) {
			foreach ( self::working( $uid ) as $slug => $l ) {
				if ( time() >= $stop ) {
					return; // The rest next hour.
				}
				if ( ( $l['failed'] ? $l['failed'] + self::RETRY : $l['synced'] + self::EVERY ) <= time() ) {
					self::sync( $uid, $slug );
				}
			}
		}
	}

	/** "Update now" button. */
	public static function sync_now( int $user_id ): string {
		$slug = sanitize_key( wp_unslash( $_POST['platform'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in Quest_Profiles::handle_forms().
		$link = self::working( $user_id )[ $slug ] ?? null;
		if ( ! $link ) {
			return 'audience';
		}
		if ( max( $link['synced'], $link['failed'] ) > time() - self::BY_HAND ) {
			Quest_Profiles::notice( 'success', __( 'Your numbers were updated a few minutes ago. Try again a little later.', 'quest-core' ) );
			return 'audience';
		}
		$done = self::sync( $user_id, $slug );
		if ( is_wp_error( $done ) ) {
			Quest_Profiles::notice( 'error', self::explain( $done, self::label( $slug ) ) );
		} else {
			Quest_Profiles::notice( 'success', __( 'Your numbers are up to date.', 'quest-core' ) );
		}
		return 'audience';
	}

	/** Read one account again. @return true|WP_Error */
	public static function sync( int $user_id, string $slug ) {
		// Two refreshes at once would use the same refresh key twice, which TikTok answers by cutting the access.
		$lock = 'quest_social_lock_' . $user_id . '_' . $slug;
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'busy' );
		}
		set_transient( $lock, 1, 3 * MINUTE_IN_SECONDS );
		$done = self::sync_locked( $user_id, $slug );
		delete_transient( $lock );
		return $done;
	}

	private static function sync_locked( int $user_id, string $slug ) {
		$link = self::all( $user_id )[ $slug ] ?? null;
		if ( ! $link || 'ok' !== $link['state'] ) {
			return new WP_Error( 'gone' );
		}
		$keys  = self::open_keys( $link );
		$fresh = self::fresh_keys( $slug, $keys );
		if ( ! is_wp_error( $fresh ) && $fresh !== $keys ) {
			$link = array_merge( $link, self::lock_keys( $fresh ) );
			self::save_link( $user_id, $slug, $link ); // Right away: the old refresh key may no longer work.
		}
		$read = is_wp_error( $fresh ) ? $fresh : self::read( $slug, $fresh );
		if ( ! is_wp_error( $read ) && $read['id'] !== $link['id'] ) {
			$read = new WP_Error( 'auth' );
		}

		if ( ! is_wp_error( $read ) ) {
			$old = array_merge( self::blank(), $link['data'] );
			if ( $read['extra'] ) {
				$link['extra_at'] = time();
			} elseif ( (int) ( $link['extra_at'] ?? 0 ) > time() - self::KEEP ) {
				// Only the detailed numbers failed: keep the last ones for now.
				foreach ( array( 'watch', 'countries', 'ages', 'gender' ) as $k ) {
					$read['data'][ $k ] = $read['data'][ $k ] ?: $old[ $k ];
				}
			}
			$link = array_merge( $link, array( 'handle' => $read['handle'], 'data' => $read['data'], 'synced' => time(), 'failed' => 0 ) );
			self::save_link( $user_id, $slug, $link );
			return true;
		}

		if ( 'auth' === $read->get_error_code() || $link['synced'] < time() - self::KEEP ) {
			// The access was taken back or ran out: nothing read from the platform may stay.
			$ended = array_merge( $link, array( 'state' => 'ended', 'data' => self::blank(), 'access' => '', 'refresh' => '', 'failed' => time() ) );
			if ( self::save_link( $user_id, $slug, $ended ) ) {
				delete_user_meta( $user_id, self::ID_PREFIX . $slug );
				Quest_Notify::send( $user_id, 'social_ended', 0, 0, array( 'platform' => $slug ) );
			}
		} else {
			$link['failed'] = time();
			self::save_link( $user_id, $slug, $link );
		}
		return $read;
	}

	/** Save one link, unless the member disconnected it (or connected it again) while Quest was reading. */
	private static function save_link( int $user_id, string $slug, array $link ): bool {
		wp_cache_delete( $user_id, 'user_meta' );
		$links = self::all( $user_id );
		if ( ( $links[ $slug ]['since'] ?? null ) !== $link['since'] ) {
			return false;
		}
		$links[ $slug ] = $link;
		self::store( $user_id, $links );
		return true;
	}

	/** What went wrong, for the member. */
	private static function explain( WP_Error $e, string $label ): string {
		switch ( $e->get_error_code() ) {
			case 'scopes':
				/* translators: %s: platform */
				return sprintf( __( '%s wasn’t connected, because Quest needs every box ticked on its page to read your numbers. Press Connect again and leave them ticked.', 'quest-core' ), $label );
			case 'taken':
				/* translators: %s: platform */
				return sprintf( __( 'This %s account is already connected to another Quest account. Disconnect it there first.', 'quest-core' ), $label );
			case 'nochannel':
				return __( 'This Google account has no YouTube channel. Press Connect again and pick the account of your channel.', 'quest-core' );
			case 'auth':
				/* translators: %s: platform */
				return sprintf( __( '%s no longer lets Quest read your numbers. Connect it again.', 'quest-core' ), $label );
		}
		/* translators: %s: platform */
		return sprintf( __( '%s didn’t answer as expected. Try again in a few minutes.', 'quest-core' ), $label );
	}

	/* ------------------------------------------------------------------ */
	/* Keys                                                                */
	/* ------------------------------------------------------------------ */

	private static function secret( string $slug ): string {
		return Quest_Copilot_AI::decrypt( self::app( $slug )['secret'] );
	}

	/** Swap the code for keys. @return array{access:string,refresh:string,expires:int,scopes:string[]}|WP_Error */
	private static function first_keys( string $slug, string $code, array $keep ) {
		$body = array(
			'client_id'     => self::app( $slug )['id'],
			'client_secret' => self::secret( $slug ),
			'grant_type'    => 'authorization_code',
			'redirect_uri'  => $keep['back'],
			'code'          => $code,
		);
		if ( 'instagram' === $slug ) {
			$short = self::call( 'POST', 'https://api.instagram.com/oauth/access_token', array( 'body' => $body ) );
			if ( is_wp_error( $short ) ) {
				return $short;
			}
			$short = $short['data'][0] ?? $short;
			$long  = self::call( 'GET', 'https://graph.instagram.com/access_token?' . http_build_query( array(
				'grant_type'    => 'ig_exchange_token',
				'client_secret' => $body['client_secret'],
				'access_token'  => $short['access_token'] ?? '',
			) ) );
			return is_wp_error( $long ) ? $long : self::keys_from( $long, self::scope_list( $short['permissions'] ?? '' ) );
		}
		if ( 'tiktok' === $slug && '' !== $keep['verifier'] ) {
			$body['code_verifier'] = $keep['verifier'];
		}
		return self::token_call( $slug, $body );
	}

	/** Keys that still work: the same ones, or new ones when they run out soon. */
	private static function fresh_keys( string $slug, array $keys ) {
		if ( '' === $keys['access'] ) {
			return new WP_Error( 'auth' ); // The site's secret keys changed: what was saved can't be read any more.
		}
		if ( 'instagram' === $slug ) {
			// 60-day keys, renewed with themselves while they still work.
			if ( $keys['expires'] > time() + 30 * DAY_IN_SECONDS ) {
				return $keys;
			}
			$new = self::call( 'GET', 'https://graph.instagram.com/refresh_access_token?' . http_build_query( array( 'grant_type' => 'ig_refresh_token', 'access_token' => $keys['access'] ) ) );
			if ( is_wp_error( $new ) ) {
				return 'auth' !== $new->get_error_code() && $keys['expires'] > time() ? $keys : $new;
			}
			return self::keys_from( $new, $keys['scopes'] );
		}
		if ( $keys['expires'] > time() + 5 * MINUTE_IN_SECONDS ) {
			return $keys;
		}
		if ( '' === $keys['refresh'] ) {
			return new WP_Error( 'auth' );
		}
		$new = self::token_call( $slug, array(
			'client_id'     => self::app( $slug )['id'],
			'client_secret' => self::secret( $slug ),
			'grant_type'    => 'refresh_token',
			'refresh_token' => $keys['refresh'],
		) );
		if ( ! is_wp_error( $new ) ) {
			$new['refresh'] = $new['refresh'] ?: $keys['refresh']; // Google keeps the same one.
			$new['scopes']  = $new['scopes'] ?: $keys['scopes'];
		}
		return $new;
	}

	private static function token_call( string $slug, array $body ) {
		$url = array(
			'youtube' => 'https://oauth2.googleapis.com/token',
			'tiktok'  => 'https://open.tiktokapis.com/v2/oauth/token/',
			'twitch'  => 'https://id.twitch.tv/oauth2/token',
		)[ $slug ];
		if ( 'tiktok' === $slug ) {
			$body['client_key'] = $body['client_id'];
			unset( $body['client_id'] );
		}
		$res = self::call( 'POST', $url, array( 'body' => $body ), true );
		return is_wp_error( $res ) ? $res : self::keys_from( $res, self::scope_list( $res['scope'] ?? '' ) );
	}

	private static function keys_from( array $res, array $scopes ) {
		if ( empty( $res['access_token'] ) || ! is_string( $res['access_token'] ) ) {
			return new WP_Error( 'answer' );
		}
		return array(
			'access'  => $res['access_token'],
			'refresh' => (string) ( $res['refresh_token'] ?? '' ),
			'expires' => time() + max( 60, (int) ( $res['expires_in'] ?? HOUR_IN_SECONDS ) ),
			'scopes'  => $scopes,
		);
	}

	/** Platforms list permissions with commas, spaces or as an array. */
	private static function scope_list( $raw ): array {
		return array_values( array_filter( is_array( $raw ) ? array_map( 'strval', $raw ) : preg_split( '/[\s,]+/', (string) $raw ) ) );
	}

	/** Tell the platform that Quest no longer needs the access. Best effort: the keys are deleted either way. */
	private static function revoke( string $slug, array $keys ): void {
		$token = $keys['refresh'] ?: $keys['access'];
		if ( '' === $token ) {
			return;
		}
		$app = self::app( $slug );
		if ( 'youtube' === $slug ) {
			self::call( 'POST', 'https://oauth2.googleapis.com/revoke', array( 'body' => array( 'token' => $token ) ) );
		} elseif ( 'tiktok' === $slug ) {
			self::call( 'POST', 'https://open.tiktokapis.com/v2/oauth/revoke/', array( 'body' => array( 'client_key' => $app['id'], 'client_secret' => self::secret( $slug ), 'token' => $keys['access'] ) ) );
		} elseif ( 'twitch' === $slug ) {
			self::call( 'POST', 'https://id.twitch.tv/oauth2/revoke', array( 'body' => array( 'client_id' => $app['id'], 'token' => $keys['access'] ) ) );
		} // Instagram has no such address: the member removes Quest in their Instagram settings.
	}

	/* ------------------------------------------------------------------ */
	/* Reading each platform                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * One call to a platform. Error codes: "auth" when the member's access is over, "temp" for anything
	 * that may pass (busy, limits, or a mistake in Quest's own app, which must not cut members off).
	 *
	 * @return array|WP_Error
	 */
	private static function call( string $method, string $url, array $args = array(), bool $token = false ) {
		$res = wp_remote_request( $url, array( 'method' => $method, 'timeout' => 12, 'redirection' => 0 ) + $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'temp', $res->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$body   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$body   = is_array( $body ) ? $body : array();
		$error  = $body['error'] ?? null;
		$code   = is_array( $error ) ? (string) ( $error['code'] ?? '' ) : (string) $error;
		if ( $status < 400 && ( null === $error || '' === $code || 'ok' === $code ) ) {
			return $body;
		}
		$text = is_array( $error ) ? (string) ( $error['message'] ?? '' ) : (string) ( $body['error_description'] ?? $body['message'] ?? $code );
		if ( $token ) {
			$over = 'invalid_grant' === $code || 'Invalid refresh token' === ( $body['message'] ?? '' );
		} else {
			$over = 401 === $status || '190' === $code || 'access_token_invalid' === $code; // 190: Meta.
		}
		return new WP_Error( $over ? 'auth' : 'temp', $status . ' ' . mb_substr( $text, 0, 200 ) );
	}

	/** @return array{id:string,handle:string,data:array,extra:bool}|WP_Error extra: the detailed numbers could be read too. */
	private static function read( string $slug, array $keys ) {
		$read = call_user_func( array( __CLASS__, 'read_' . $slug ), $keys );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( '' === $read['id'] ) {
			return new WP_Error( 'answer' );
		}
		$read['handle'] = mb_substr( ltrim( sanitize_text_field( $read['handle'] ), '@' ), 0, 60 );
		$read['data']   = array_merge( self::blank(), $read['data'] );
		foreach ( array( 'followers', 'views', 'watch' ) as $k ) {
			$read['data'][ $k ] = max( 0, min( Quest_Audience::MAX_NUMBER, (int) $read['data'][ $k ] ) );
		}
		return $read;
	}

	private static function average( array $numbers ): int {
		return $numbers ? (int) round( array_sum( $numbers ) / count( $numbers ) ) : 0;
	}

	/** Amounts → whole percentages of their sum, biggest first; what rounds to 0 is left out. */
	private static function shares( array $amounts ): array {
		$sum = array_sum( $amounts );
		if ( $sum <= 0 ) {
			return array();
		}
		arsort( $amounts );
		return array_filter( array_map( fn( $n ) => (int) round( 100 * $n / $sum ), $amounts ) );
	}

	/** Country code => amount → [ { code, pct } ]. */
	private static function top_countries( array $amounts ): array {
		$out = array();
		foreach ( self::shares( $amounts ) as $code => $pct ) {
			if ( preg_match( '/^[A-Z]{2}$/', (string) $code ) && 'ZZ' !== $code && count( $out ) < Quest_Audience::MAX_COUNTRIES ) {
				$out[] = array( 'code' => $code, 'pct' => $pct );
			}
		}
		return $out;
	}

	/** Age group => amount → Quest's age bands, youngest first. */
	private static function age_shares( array $amounts ): array {
		$bands = array();
		foreach ( $amounts as $age => $n ) {
			$age           = str_replace( 'age', '', (string) $age );
			$age           = in_array( $age, array( '55-64', '65-', '65+' ), true ) ? '55+' : $age;
			$bands[ $age ] = ( $bands[ $age ] ?? 0 ) + $n;
		}
		$pct = self::shares( $bands );
		$out = array();
		foreach ( Quest_Audience::age_bands() as $band ) {
			if ( ! empty( $pct[ $band ] ) ) {
				$out[ $band ] = $pct[ $band ];
			}
		}
		return $out;
	}

	private static function gender_shares( array $amounts ): array {
		$names = array( 'female' => 'women', 'F' => 'women', 'male' => 'men', 'M' => 'men', 'user_specified' => 'other', 'U' => 'other' );
		$sum   = array();
		foreach ( $amounts as $k => $n ) {
			if ( isset( $names[ $k ] ) ) {
				$sum[ $names[ $k ] ] = ( $sum[ $names[ $k ] ] ?? 0 ) + $n;
			}
		}
		$pct = self::shares( $sum );
		return array_filter( array( 'women' => $pct['women'] ?? 0, 'men' => $pct['men'] ?? 0, 'other' => $pct['other'] ?? 0 ) );
	}

	private static function read_youtube( array $keys ) {
		$head = array( 'headers' => array( 'Authorization' => 'Bearer ' . $keys['access'] ) );
		$api  = 'https://www.googleapis.com/youtube/v3/';
		$ch   = self::call( 'GET', $api . 'channels?part=snippet,statistics,contentDetails&mine=true', $head );
		if ( is_wp_error( $ch ) ) {
			return $ch;
		}
		$ch = $ch['items'][0] ?? null;
		if ( ! $ch ) {
			return new WP_Error( 'nochannel' );
		}
		$data = array( 'followers' => empty( $ch['statistics']['hiddenSubscriberCount'] ) ? (int) ( $ch['statistics']['subscriberCount'] ?? 0 ) : 0 );

		// Average views of the public videos of the last 30 days.
		$ids  = array();
		$list = self::call( 'GET', $api . 'playlistItems?' . http_build_query( array( 'part' => 'contentDetails', 'maxResults' => 50, 'playlistId' => $ch['contentDetails']['relatedPlaylists']['uploads'] ?? '' ) ), $head );
		if ( ! is_wp_error( $list ) ) { // A channel without videos answers "not found".
			foreach ( $list['items'] ?? array() as $v ) {
				if ( strtotime( (string) ( $v['contentDetails']['videoPublishedAt'] ?? '' ) ) > time() - self::PERIOD ) {
					$ids[] = (string) $v['contentDetails']['videoId'];
				}
			}
		}
		if ( $ids ) {
			$videos = self::call( 'GET', $api . 'videos?' . http_build_query( array( 'part' => 'statistics,status', 'maxResults' => 50, 'id' => implode( ',', $ids ) ) ), $head );
			if ( is_wp_error( $videos ) ) {
				return $videos;
			}
			$public        = array_filter( $videos['items'] ?? array(), fn( $v ) => 'public' === ( $v['status']['privacyStatus'] ?? '' ) );
			$data['views'] = self::average( array_map( fn( $v ) => (int) ( $v['statistics']['viewCount'] ?? 0 ), $public ) );
		}

		// Watch time, countries, ages and gender: YouTube Analytics.
		$extra = in_array( 'https://www.googleapis.com/auth/yt-analytics.readonly', $keys['scopes'], true );
		if ( $extra ) {
			$report = fn( int $days, array $q ) => self::call( 'GET', 'https://youtubeanalytics.googleapis.com/v2/reports?' . http_build_query( array( 'ids' => 'channel==MINE', 'startDate' => gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d' ) ) + $q ), $head );
			$watch  = $report( 30, array( 'metrics' => 'averageViewDuration' ) );
			$where  = $report( 90, array( 'metrics' => 'views', 'dimensions' => 'country', 'sort' => '-views' ) );
			$who    = $report( 90, array( 'metrics' => 'viewerPercentage', 'dimensions' => 'ageGroup,gender' ) );
			$extra  = ! is_wp_error( $watch ) && ! is_wp_error( $where ) && ! is_wp_error( $who );
			if ( $extra ) {
				$ages   = array();
				$gender = array();
				foreach ( $who['rows'] ?? array() as [ $age, $g, $pct ] ) {
					$ages[ $age ] = ( $ages[ $age ] ?? 0 ) + $pct;
					$gender[ $g ] = ( $gender[ $g ] ?? 0 ) + $pct;
				}
				$data += array(
					'watch'     => (int) round( $watch['rows'][0][0] ?? 0 ),
					'countries' => self::top_countries( array_column( $where['rows'] ?? array(), 1, 0 ) ),
					'ages'      => self::age_shares( $ages ),
					'gender'    => self::gender_shares( $gender ),
				);
			}
		}
		return array( 'id' => (string) $ch['id'], 'handle' => (string) ( $ch['snippet']['customUrl'] ?? $ch['snippet']['title'] ?? '' ), 'data' => $data, 'extra' => $extra );
	}

	private static function read_instagram( array $keys ) {
		$get = fn( string $path, array $q ) => self::call( 'GET', 'https://graph.instagram.com/v25.0/' . $path . '?' . http_build_query( $q + array( 'access_token' => $keys['access'] ) ) );
		$me  = $get( 'me', array( 'fields' => 'user_id,username,followers_count' ) );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$me    = $me['data'][0] ?? $me;
		$id    = (string) ( $me['user_id'] ?? '' );
		$data  = array( 'followers' => (int) ( $me['followers_count'] ?? 0 ) );
		$extra = in_array( 'instagram_business_manage_insights', $keys['scopes'], true );
		if ( ! $extra || '' === $id ) {
			return array( 'id' => $id, 'handle' => (string) ( $me['username'] ?? '' ), 'data' => $data, 'extra' => false );
		}

		$posts = $get( 'me/media', array( 'fields' => 'id,timestamp,media_product_type', 'limit' => 25 ) );
		if ( is_wp_error( $posts ) ) {
			return $posts;
		}
		$posts = array_filter( $posts['data'] ?? array(), fn( $p ) => strtotime( (string) ( $p['timestamp'] ?? '' ) ) > time() - self::PERIOD );
		$views = array();
		$time  = 0;
		$plays = 0;
		foreach ( array_slice( $posts, 0, self::MAX_POSTS ) as $p ) {
			$reel = 'REELS' === ( $p['media_product_type'] ?? '' );
			$ins  = $get( $p['id'] . '/insights', array( 'metric' => $reel ? 'views,ig_reels_avg_watch_time' : 'views' ) );
			if ( is_wp_error( $ins ) ) {
				if ( 'auth' === $ins->get_error_code() ) {
					return $ins;
				}
				continue; // Posts from before the account was professional have no numbers.
			}
			$n       = array_map( fn( $m ) => (int) ( $m['values'][0]['value'] ?? $m['total_value']['value'] ?? 0 ), array_column( $ins['data'] ?? array(), null, 'name' ) );
			$views[] = $n['views'] ?? 0;
			if ( $reel && ! empty( $n['ig_reels_avg_watch_time'] ) && ! empty( $n['views'] ) ) {
				$time  += $n['views'] * $n['ig_reels_avg_watch_time'];
				$plays += $n['views'];
			}
		}
		$data['views'] = self::average( $views );
		$data['watch'] = $plays ? (int) round( $time / $plays / 1000 ) : 0; // Instagram counts in milliseconds.

		// Empty under 100 followers.
		$who = array();
		foreach ( array( 'country', 'age', 'gender' ) as $by ) {
			$ins = $get( $id . '/insights', array( 'metric' => 'follower_demographics', 'period' => 'lifetime', 'timeframe' => 'this_month', 'metric_type' => 'total_value', 'breakdown' => $by ) );
			if ( is_wp_error( $ins ) ) {
				$extra = false;
				continue;
			}
			$who[ $by ] = array();
			foreach ( $ins['data'][0]['total_value']['breakdowns'][0]['results'] ?? array() as $r ) {
				$dims                                = (array) ( $r['dimension_values'] ?? array() );
				$who[ $by ][ (string) end( $dims ) ] = (int) ( $r['value'] ?? 0 );
			}
		}
		$data += array(
			'countries' => self::top_countries( $who['country'] ?? array() ),
			'ages'      => self::age_shares( $who['age'] ?? array() ),
			'gender'    => self::gender_shares( $who['gender'] ?? array() ),
		);
		return array( 'id' => $id, 'handle' => (string) ( $me['username'] ?? '' ), 'data' => $data, 'extra' => $extra );
	}

	private static function read_tiktok( array $keys ) {
		$head = array( 'headers' => array( 'Authorization' => 'Bearer ' . $keys['access'], 'Content-Type' => 'application/json' ) );
		$me   = self::call( 'GET', 'https://open.tiktokapis.com/v2/user/info/?fields=open_id,username,follower_count', $head );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$me    = $me['data']['user'] ?? array();
		$views = array();
		if ( in_array( 'video.list', $keys['scopes'], true ) ) {
			$cursor = null;
			for ( $page = 0; $page < 3; $page++ ) { // Newest first, 20 at a time.
				$list = self::call( 'POST', 'https://open.tiktokapis.com/v2/video/list/?fields=id,create_time,view_count', $head + array( 'body' => wp_json_encode( array( 'max_count' => 20 ) + ( null !== $cursor ? array( 'cursor' => $cursor ) : array() ) ) ) );
				if ( is_wp_error( $list ) ) {
					return $list;
				}
				$recent = array_filter( $list['data']['videos'] ?? array(), fn( $v ) => (int) ( $v['create_time'] ?? 0 ) > time() - self::PERIOD );
				$views  = array_merge( $views, array_map( fn( $v ) => (int) ( $v['view_count'] ?? 0 ), array_values( $recent ) ) );
				$cursor = $list['data']['cursor'] ?? null;
				if ( ! $recent || empty( $list['data']['has_more'] ) || null === $cursor ) {
					break;
				}
			}
		}
		return array( 'id' => (string) ( $me['open_id'] ?? '' ), 'handle' => (string) ( $me['username'] ?? '' ), 'data' => array( 'followers' => (int) ( $me['follower_count'] ?? 0 ), 'views' => self::average( $views ) ), 'extra' => true );
	}

	private static function read_twitch( array $keys ) {
		$head = array( 'headers' => array( 'Authorization' => 'Bearer ' . $keys['access'], 'Client-Id' => self::app( 'twitch' )['id'] ) );
		$api  = 'https://api.twitch.tv/helix/';
		$me   = self::call( 'GET', $api . 'users', $head );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$me   = $me['data'][0] ?? array();
		$id   = (string) ( $me['id'] ?? '' );
		$fans = self::call( 'GET', $api . 'channels/followers?first=1&broadcaster_id=' . rawurlencode( $id ), $head );
		$vods = self::call( 'GET', $api . 'videos?type=archive&first=100&user_id=' . rawurlencode( $id ), $head );
		foreach ( array( $fans, $vods ) as $r ) {
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$vods = array_filter( $vods['data'] ?? array(), fn( $v ) => strtotime( (string) ( $v['created_at'] ?? '' ) ) > time() - self::PERIOD );
		return array( 'id' => $id, 'handle' => (string) ( $me['login'] ?? '' ), 'data' => array( 'followers' => (int) ( $fans['total'] ?? 0 ), 'views' => self::average( array_map( 'intval', array_column( $vods, 'view_count' ) ) ) ), 'extra' => true );
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin > Quest Audience > Connections                             */
	/* ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_submenu_page( 'quest-audience', __( 'Connections', 'quest-core' ), __( 'Connections', 'quest-core' ), 'manage_options', 'quest-connections', array( __CLASS__, 'admin_page' ) );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$done     = sanitize_key( wp_unslash( $_GET['done'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$members  = get_users( array( 'meta_key' => self::META, 'orderby' => 'ID', 'order' => 'DESC', 'number' => 200 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		include QUEST_CORE_DIR . 'templates/admin-connections.php';
	}

	public static function admin_save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_social_apps' ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$old  = self::settings();
		$new  = array( 'base' => '', 'youtube_full' => ! empty( $_POST['youtube_full'] ), 'apps' => array() );
		$done = 'saved';
		$base = trim( sanitize_text_field( wp_unslash( $_POST['base'] ?? '' ) ) );
		if ( '' !== $base ) {
			if ( preg_match( '#^(?:http://)?((?:localhost|127\.0\.0\.1):\d{2,5})/?$#i', $base, $m ) ) {
				$new['base'] = 'http://' . strtolower( $m[1] );
			} else {
				$done = 'bad_base';
			}
		}
		if ( ! Quest_Copilot_AI::can_encrypt() ) {
			$done = 'no_sodium';
		}
		foreach ( array_keys( self::platforms() ) as $slug ) {
			$in     = (array) ( $_POST['app'][ $slug ] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field below.
			$secret = trim( sanitize_text_field( wp_unslash( (string) ( $in['secret'] ?? '' ) ) ) );
			$app    = array( 'id' => trim( sanitize_text_field( wp_unslash( (string) ( $in['id'] ?? '' ) ) ) ), 'secret' => self::app( $slug )['secret'], 'on' => ! empty( $in['on'] ) );
			if ( '' !== $secret && Quest_Copilot_AI::can_encrypt() ) {
				$app['secret'] = Quest_Copilot_AI::encrypt( $secret ); // Left empty: the saved one stays.
			}
			if ( '' === $app['id'] ) {
				$app['secret'] = '';
			}
			if ( $app['on'] && ( '' === $app['id'] || '' === $app['secret'] ) ) {
				$app['on'] = false;
				$done      = 'saved' === $done ? 'missing' : $done;
			}
			$new['apps'][ $slug ] = $app;
		}
		update_option( self::OPTION, $new, false );
		if ( (bool) $old['youtube_full'] !== $new['youtube_full'] ) {
			foreach ( get_users( array( 'meta_key' => self::ID_PREFIX . 'youtube', 'fields' => 'ID' ) ) as $uid ) { // phpcs:ignore WordPress.DB.SlowDBQuery
				self::recount( (int) $uid );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=quest-connections&done=' . $done ) );
		exit;
	}

	/** Staff disconnect a member's account, e.g. one with bought followers. */
	public static function admin_drop(): void {
		$user_id = absint( $_POST['user_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_social_drop_' . $user_id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		self::disconnect( $user_id, sanitize_key( wp_unslash( $_POST['platform'] ?? '' ) ) );
		wp_safe_redirect( admin_url( 'admin.php?page=quest-connections&done=dropped' ) );
		exit;
	}
}
