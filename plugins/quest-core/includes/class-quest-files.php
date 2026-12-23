<?php
/**
 * Private files: work sent on quests, files in quest and order messages, and proof screenshots.
 *
 * These files stay normal WordPress attachments, but the file itself lives in a folder the web
 * server doesn't serve (next to the site folder, not inside it). Their address is /quest-file/{id}/,
 * which checks who is asking before it sends anything.
 *
 * Attachment meta _quest_private = {kind, of, old}:
 *   kind  work (objective files) | message | order | proof
 *   of    the quest, the order, or the member (proof) the file belongs to
 *   old   public copies still to delete, normally empty
 *
 * Who gets a file:
 *   work           the company, the team and admins: the file. Members who can see the quest: a preview only.
 *   message        the company, the team and admins
 *   order          the buyer, the seller and admins
 *   proof          the member and admins
 *
 * Moving the site: the private folder (see root()) has to move with it. Its place can be set with
 * the QUEST_PRIVATE_DIR constant in wp-config.php.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Files {

	const META    = '_quest_private';
	const PLACE   = 'quest_files_place';   // {name, up}: folder name, and how many folders above ABSPATH it sits
	const PENDING = 'quest_files_pending'; // files uploaded before 0.54.0 still have to be moved
	const LOCK    = 'quest_files_lock';
	const FAILED  = 'quest_files_failed';  // attachment ids that could not be moved
	const BATCH_SECONDS = 8;

	/** Types a browser may show in place. Everything else is always a download. */
	const INLINE = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'application/pdf' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( 'quest_file' ) ) );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
		add_filter( 'get_attached_file', array( __CLASS__, 'attached_file' ), 10, 2 );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'attachment_url' ), 10, 2 );
		add_filter( 'image_downsize', array( __CLASS__, 'image' ), 10, 3 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'srcset' ), 10, 5 );
		add_action( 'delete_attachment', array( __CLASS__, 'delete' ) );
		add_action( 'init', array( __CLASS__, 'move_old_files' ), 30 );
		add_action( 'quest_daily', array( __CLASS__, 'retry' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^quest-file/([0-9]+)/?$', 'index.php?quest_file=$matches[1]', 'top' );
	}

	public static function install(): void {
		self::rewrite();
		update_option( self::PENDING, 1 );
	}

	/* ------------------------------------------------------------------ */
	/* The folder                                                          */
	/* ------------------------------------------------------------------ */

	/** @return string[] folders private files can be in, best one first */
	private static function roots(): array {
		if ( defined( 'QUEST_PRIVATE_DIR' ) && QUEST_PRIVATE_DIR ) {
			$roots = array( wp_normalize_path( untrailingslashit( QUEST_PRIVATE_DIR ) ) );
		} else {
			$roots = array();
		}
		$place = get_option( self::PLACE );
		if ( ! is_array( $place ) || empty( $place['name'] ) ) {
			// add_option() keeps the first value when two requests get here together.
			add_option( self::PLACE, array( 'name' => 'quest-files-' . strtolower( wp_generate_password( 20, false ) ), 'up' => self::levels_up() ) );
			$place = (array) get_option( self::PLACE );
		}
		$top     = wp_normalize_path( untrailingslashit( ABSPATH ) );
		$roots[] = untrailingslashit( dirname( $top, max( 1, (int) $place['up'] ) ) ) . '/' . $place['name'];
		// Some hosts allow nothing outside the site folder: a folder nobody can guess, closed to the web on Apache.
		$roots[] = wp_normalize_path( wp_upload_dir( null, false )['basedir'] ) . '/quest-private/' . $place['name'];
		return $roots;
	}

	/** How many folders to go up from WordPress to leave what the web server serves. */
	private static function levels_up(): int {
		$site = realpath( ABSPATH );
		$web  = empty( $_SERVER['DOCUMENT_ROOT'] ) ? false : realpath( (string) $_SERVER['DOCUMENT_ROOT'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $site || ! $web ) {
			return 1;
		}
		$site = strtolower( untrailingslashit( wp_normalize_path( $site ) ) );
		$web  = strtolower( untrailingslashit( wp_normalize_path( $web ) ) );
		return str_starts_with( $site, $web . '/' ) ? 1 + substr_count( substr( $site, strlen( $web ) ), '/' ) : 1;
	}

	/** A folder for one attachment's files, created in the first place that can be written to. '' when none can. */
	private static function make_dir( int $id ): string {
		foreach ( self::roots() as $root ) {
			// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- hosts that forbid the first place are expected.
			if ( ! @is_dir( $root ) ) {
				if ( ! @mkdir( $root, 0755, true ) && ! @is_dir( $root ) ) {
					continue;
				}
				@file_put_contents( $root . '/index.php', "<?php\n// Silence.\n" );
				@file_put_contents( $root . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			}
			$dir = $root . '/' . $id;
			if ( ( @is_dir( $dir ) || @mkdir( $dir, 0755 ) || @is_dir( $dir ) ) && @is_writable( $dir ) ) {
				return $dir;
			}
			// phpcs:enable
		}
		return '';
	}

	/** Where an attachment's private files are, or ''. */
	private static function dir( int $id ): string {
		foreach ( self::roots() as $root ) {
			if ( @is_dir( $root . '/' . $id ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return $root . '/' . $id;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Making a file private                                               */
	/* ------------------------------------------------------------------ */

	/** @return array{kind: string, of: int, old?: string[]}|null */
	public static function info( int $id ): ?array {
		$info = $id ? get_post_meta( $id, self::META, true ) : null;
		return is_array( $info ) && ! empty( $info['kind'] ) ? $info : null;
	}

	/**
	 * Move an attachment out of the public uploads folder. Everything is copied and checked first,
	 * and the public copy goes last, so a file is never lost if something stops halfway.
	 *
	 * @return true|WP_Error
	 */
	public static function protect( int $id, string $kind, int $of ) {
		if ( self::info( $id ) ) {
			return self::drop_old( $id );
		}
		$fail = new WP_Error( 'quest_upload', __( 'The file could not be stored privately, so it was not kept. Please try again.', 'quest-core' ) );
		$main = (string) get_attached_file( $id );
		if ( ! $main || ! is_file( $main ) ) {
			return $fail;
		}
		$dir = self::make_dir( $id );
		if ( ! $dir ) {
			return $fail;
		}
		$old = array();
		foreach ( self::files_of( $id, $main ) as $file ) {
			$new = $dir . '/' . wp_basename( $file );
			if ( ! @copy( $file, $new ) || filesize( $new ) !== filesize( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				self::empty_dir( $dir );
				return $fail;
			}
			$old[] = $file;
		}
		update_post_meta( $id, self::META, array( 'kind' => $kind, 'of' => $of, 'old' => $old ) );
		update_post_meta( $id, '_wp_attached_file', 'quest-files/' . $id . '/' . wp_basename( $main ) );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) ); // Out of WordPress' public media list too.
		return self::drop_old( $id );
	}

	/** Protect fresh uploads. When one fails they are all deleted, so nothing stays public. */
	public static function protect_new( array $ids, string $kind, int $of ) {
		foreach ( $ids as $id ) {
			$done = self::protect( (int) $id, $kind, $of );
			if ( is_wp_error( $done ) ) {
				array_map( fn( $f ) => wp_delete_attachment( (int) $f, true ), $ids );
				return $done;
			}
		}
		return $ids;
	}

	/** Delete the public copies. A file that is in use (Windows) stays listed and is tried again. */
	private static function drop_old( int $id ) {
		$info = self::info( $id );
		if ( ! $info || empty( $info['old'] ) ) {
			return true;
		}
		$left = array();
		foreach ( $info['old'] as $file ) {
			if ( is_file( $file ) && ! @unlink( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				$left[] = $file;
			}
		}
		$info['old'] = $left;
		update_post_meta( $id, self::META, $info );
		return $left ? new WP_Error( 'quest_upload', __( 'The file could not be stored privately, so it was not kept. Please try again.', 'quest-core' ) ) : true;
	}

	/** The file, its smaller sizes and the untouched original of big pictures. */
	private static function files_of( int $id, string $main ): array {
		$meta  = wp_get_attachment_metadata( $id, true );
		$names = array( wp_basename( $main ) );
		if ( is_array( $meta ) ) {
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				$names[] = wp_basename( (string) ( $size['file'] ?? '' ) );
			}
			$names[] = wp_basename( (string) ( $meta['original_image'] ?? '' ) );
		}
		$paths = array_map( fn( $n ) => dirname( $main ) . '/' . $n, array_unique( array_filter( $names, 'strlen' ) ) );
		return array_values( array_filter( $paths, 'is_file' ) );
	}

	private static function empty_dir( string $dir ): void {
		// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		foreach ( (array) @scandir( $dir ) as $name ) {
			if ( is_string( $name ) && '.' !== $name && '..' !== $name ) {
				@unlink( $dir . '/' . $name );
			}
		}
		@rmdir( $dir );
		// phpcs:enable
	}

	public static function delete( int $id ): void {
		$info = self::info( $id );
		if ( ! $info ) {
			return;
		}
		foreach ( (array) ( $info['old'] ?? array() ) as $file ) {
			wp_delete_file( $file );
		}
		$dir = self::dir( $id );
		if ( $dir ) {
			self::empty_dir( $dir );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Files uploaded before private storage existed                       */
	/* ------------------------------------------------------------------ */

	/** Every file that has to be private: attachment id => array( kind, of ). */
	private static function wanted(): array {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_q_objectives', '_q_files', '_o_log')" ) as $row ) {
			$list = maybe_unserialize( $row->meta_value );
			foreach ( is_array( $list ) ? $list : array() as $item ) {
				if ( '_q_files' === $row->meta_key ) {
					$out[ (int) $item ] = array( 'work', (int) $row->post_id );
					continue;
				}
				foreach ( (array) ( is_array( $item ) ? ( $item['files'] ?? array() ) : array() ) as $f ) {
					$fid         = (int) ( is_array( $f ) ? ( $f['id'] ?? 0 ) : $f );
					$out[ $fid ] = array( '_o_log' === $row->meta_key ? 'order' : 'work', (int) $row->post_id );
				}
			}
		}
		foreach ( $wpdb->get_results( "SELECT m.meta_value AS file, c.comment_post_ID AS quest FROM {$wpdb->commentmeta} m JOIN {$wpdb->comments} c ON c.comment_ID = m.comment_id WHERE m.meta_key = '_q_file'" ) as $row ) {
			$out[ (int) $row->file ] = array( 'message', (int) $row->quest );
		}
		foreach ( $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'quest_audience_proofs'" ) as $row ) {
			foreach ( (array) maybe_unserialize( $row->meta_value ) as $fid ) {
				$out[ (int) $fid ] = array( 'proof', (int) $row->user_id );
			}
		}
		// phpcs:enable
		unset( $out[0] );
		return $out;
	}

	/** Runs after the update, a few seconds per page load, until every old file is private. */
	public static function move_old_files(): void {
		if ( ! get_option( self::PENDING ) ) {
			return;
		}
		$since = (int) get_option( self::LOCK );
		if ( $since && $since < time() - 10 * MINUTE_IN_SECONDS ) {
			delete_option( self::LOCK ); // The request that held it died.
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			return; // Another page load is doing it.
		}
		$stop   = microtime( true ) + self::BATCH_SECONDS;
		$failed = array();
		$done   = true;
		foreach ( self::wanted() as $id => list( $kind, $of ) ) {
			$info = self::info( $id );
			if ( $info && empty( $info['old'] ) ) {
				continue;
			}
			if ( microtime( true ) > $stop ) {
				$done = false;
				break;
			}
			if ( 'attachment' !== get_post_type( $id ) || ( ! $info && ! is_file( (string) get_attached_file( $id ) ) ) ) {
				continue; // Deleted long ago: nothing to protect.
			}
			if ( is_wp_error( self::protect( $id, $kind, $of ) ) ) {
				$failed[] = $id;
			}
		}
		if ( $done ) {
			update_option( self::PENDING, 0 ); // Kept as 0: a missing option costs a query on every page.
			$failed ? update_option( self::FAILED, $failed, false ) : delete_option( self::FAILED );
		}
		delete_option( self::LOCK );
	}

	/** Once a day, try again what could not be moved. */
	public static function retry(): void {
		if ( get_option( self::FAILED ) ) {
			update_option( self::PENDING, 1 );
			self::move_old_files();
		}
	}

	public static function admin_notice(): void {
		$failed = get_option( self::FAILED );
		if ( ! $failed || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf(
			/* translators: %d: number of files */
			_n( '%d quest file is still public because it could not be moved to the private folder. Quest tries again every day.', '%d quest files are still public because they could not be moved to the private folder. Quest tries again every day.', count( (array) $failed ), 'quest-core' ),
			count( (array) $failed )
		) ) . '</p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* WordPress finds the file and its address                            */
	/* ------------------------------------------------------------------ */

	public static function attached_file( $file, $id ) {
		if ( ! self::info( (int) $id ) ) {
			return $file;
		}
		$dir = self::dir( (int) $id );
		return $dir ? $dir . '/' . wp_basename( (string) $file ) : $file;
	}

	public static function url( int $id, string $size = '' ): string {
		$url = home_url( '/quest-file/' . $id . '/' );
		return $size ? add_query_arg( 'size', $size, $url ) : $url;
	}

	public static function attachment_url( $url, $id ) {
		return self::info( (int) $id ) ? self::url( (int) $id ) : $url;
	}

	/** Pictures: the size asked for, served by us. */
	public static function image( $out, $id, $size ) {
		if ( $out || ! self::info( (int) $id ) ) {
			return $out;
		}
		$meta = wp_get_attachment_metadata( (int) $id );
		$pic  = wp_attachment_is_image( (int) $id );
		if ( ! $pic && empty( $meta['sizes'] ) ) {
			return $out;
		}
		// PDFs can have a picture of their first page; there 'full' is one of the sizes.
		$fit  = $pic && 'full' === $size ? false : image_get_intermediate_size( (int) $id, $size );
		$name = '';
		foreach ( $fit ? (array) ( $meta['sizes'] ?? array() ) : array() as $key => $s ) {
			if ( ( $s['file'] ?? '' ) === ( $fit['file'] ?? '' ) ) {
				$name = (string) $key;
				break;
			}
		}
		if ( ! $name && ! $pic ) { // No size that fits: the page as big as it was made.
			$name = isset( $meta['sizes']['full'] ) ? 'full' : (string) array_key_last( $meta['sizes'] );
			$fit  = $meta['sizes'][ $name ];
		}
		return $name
			? array( self::url( (int) $id, $name ), (int) $fit['width'], (int) $fit['height'], true )
			: array( self::url( (int) $id ), (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), false );
	}

	public static function srcset( $sources, $size, $src, $meta, $id ) {
		return self::info( (int) $id ) ? array() : $sources;
	}

	/* ------------------------------------------------------------------ */
	/* Who may have it                                                     */
	/* ------------------------------------------------------------------ */

	/** 'full', 'preview' (look at it on the quest page, no download) or '' (nothing). */
	public static function access( int $id, int $uid ): string {
		$info = self::info( $id );
		if ( ! $info || ! $uid || Quest_Sanctions::is_suspended( $uid ) ) {
			return '';
		}
		if ( user_can( $uid, 'manage_options' ) ) {
			return 'full';
		}
		$of = (int) $info['of'];
		switch ( $info['kind'] ) {
			case 'work':
				if ( ! Quest_Quests::get( $of ) ) {
					return '';
				}
				if ( Quest_Quests::can_download( $of, $uid ) ) {
					return 'full';
				}
				return Quest_Quests::can_view( $of, $uid ) ? 'preview' : '';
			case 'message':
				return Quest_Quests::get( $of ) && Quest_Quests::is_participant( $of, $uid ) ? 'full' : '';
			case 'order':
				return Quest_Orders::is_party( $of, $uid ) ? 'full' : '';
			case 'proof':
				return $of === $uid ? 'full' : '';
		}
		return '';
	}

	/** Is the browser opening the address itself (typed, pasted or clicked), not showing it inside a page? */
	private static function opened_directly(): bool {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- only compared.
		$dest = (string) ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' );
		if ( '' !== $dest ) {
			return ! in_array( $dest, array( 'image', 'video', 'audio', 'empty' ), true ) || ! in_array( $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', array( 'same-origin', 'same-site' ), true );
		}
		return str_contains( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'text/html' ); // No Sec-Fetch on http:// sites.
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ */
	/* Sending it                                                          */
	/* ------------------------------------------------------------------ */

	public static function serve( WP $wp ): void {
		if ( empty( $wp->query_vars['quest_file'] ) ) {
			return;
		}
		$id     = absint( $wp->query_vars['quest_file'] );
		$uid    = get_current_user_id();
		$direct = self::opened_directly();
		$access = self::access( $id, $uid );
		$size   = sanitize_key( wp_unslash( $_GET['size'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $uid && $direct ) {
			nocache_headers();
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url( $id, $size ) ), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
		$file = '' !== $access ? (string) get_attached_file( $id ) : '';
		$mime = (string) get_post_mime_type( $id );
		$mime = $mime ?: (string) wp_check_filetype( wp_basename( $file ), Quest_Quests::any_mimes() )['type'];
		$show = in_array( $mime, self::INLINE, true ) || str_starts_with( $mime, 'audio/' );
		$meta = wp_get_attachment_metadata( $id );
		$fit  = is_array( $meta ) ? ( $meta['sizes'] ?? array() ) : array();

		if ( 'preview' === $access ) {
			if ( $direct || ! $show ) {
				self::refuse();
			}
			if ( str_starts_with( $mime, 'image/' ) && isset( $fit['large'] ) ) {
				$size = 'large'; // Never the full picture.
			} elseif ( 'application/pdf' === $mime ) {
				$size = isset( $fit['large'] ) ? 'large' : 'full'; // Only the picture of the first page.
				if ( empty( $fit[ $size ]['file'] ) || ! is_file( dirname( $file ) . '/' . wp_basename( (string) $fit[ $size ]['file'] ) ) ) {
					self::refuse();
				}
			}
		} elseif ( 'full' !== $access ) {
			self::refuse();
		}

		$name = wp_basename( $file );
		if ( $size && ! empty( $fit[ $size ]['file'] ) ) {
			$small = dirname( $file ) . '/' . wp_basename( (string) $fit[ $size ]['file'] );
			if ( is_file( $small ) ) {
				$file = $small;
				$name = wp_basename( $small );
				$mime = (string) ( $fit[ $size ]['mime-type'] ?? $mime );
			}
		}
		if ( ! $file || ! is_file( $file ) ) {
			self::refuse( 404 );
		}
		self::send( $file, $name, $show ? $mime : 'application/octet-stream', $show );
	}

	/** The same answer for "not yours" and "no such file", so addresses can't be probed. */
	private static function refuse( int $status = 403 ): void {
		nocache_headers();
		wp_die(
			esc_html__( 'This file is private. Only the people it was shared with can open it.', 'quest-core' ),
			esc_html__( 'Private file', 'quest-core' ),
			array( 'response' => $status, 'link_url' => esc_url( home_url( '/' ) ), 'link_text' => esc_html__( 'Back to Quest', 'quest-core' ) )
		);
	}

	/** Send a file, or the part a video player asks for. */
	private static function send( string $path, string $name, string $mime, bool $inline ): void {
		$size  = (int) filesize( $path );
		$mtime = (int) filemtime( $path );
		$etag  = '"' . md5( $path . $size . $mtime ) . '"';

		// Leftover output or compression would break the length and the ranges.
		@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore
		while ( ob_get_level() && @ob_end_clean() ) { // phpcs:ignore
			continue;
		}
		header_remove( 'Pragma' );
		header_remove( 'Expires' );
		header( 'Cache-Control: private, no-cache' ); // The browser may keep it, but asks us again every time.
		header( 'ETag: ' . $etag );
		header( 'Vary: Cookie' );
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( trim( (string) wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) ) === $etag ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			status_header( 304 );
			exit;
		}

		$from  = 0;
		$to    = $size - 1;
		$range = (string) wp_unslash( $_SERVER['HTTP_RANGE'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$if    = (string) wp_unslash( $_SERVER['HTTP_IF_RANGE'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$code  = 200;
		if ( $size && ( '' === $if || $if === $etag ) && preg_match( '/^bytes=(\d*)-(\d*)$/', $range, $m ) && '' !== $m[1] . $m[2] ) {
			if ( '' === $m[1] ) {
				$from = max( 0, $size - (int) $m[2] );
			} else {
				$from = (int) $m[1];
				$to   = '' === $m[2] ? $to : min( $to, (int) $m[2] );
			}
			if ( $from > $to ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			$code = 206;
			header( "Content-Range: bytes $from-$to/$size" );
		}
		status_header( $code );
		header( 'Content-Type: ' . $mime );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . ( $size ? $to - $from + 1 : 0 ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( array( '"', '\\' ), '', remove_accents( $name ) ) . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
		if ( 'HEAD' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) || ! $size ) {
			exit;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- the file itself, in small parts.
		$h = fopen( $path, 'rb' );
		if ( $h ) {
			fseek( $h, $from );
			$left = $to - $from + 1;
			while ( $left > 0 && ! feof( $h ) && ! connection_aborted() ) {
				$part = (string) fread( $h, min( 262144, $left ) );
				if ( '' === $part ) {
					break;
				}
				echo $part;
				flush();
				$left -= strlen( $part );
			}
			fclose( $h );
		}
		// phpcs:enable
		exit;
	}
}
