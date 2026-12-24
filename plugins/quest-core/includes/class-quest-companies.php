<?php
/**
 * Company profiles: company details, "We hire for" specialties and company
 * verification (registration number + document, checked by Quest staff in
 * wp-admin → Quest Companies).
 *
 * Only verified companies can post paid Co-op quests (see can_post_coop()).
 *
 * User meta:
 * - quest_company_name / _website / _industry / _size   set at sign-up, edited here.
 * - quest_company_founded     year the company was founded.
 * - quest_company_hires       specialty term ids the company hires for.
 * - quest_company_reg         registration number (matricule fiscal or RNE), staff only.
 * - quest_company_doc         private document: array file, mime, name. Never public.
 * - quest_company_status      '' (nothing sent), pending, verified or rejected.
 * - quest_company_note        reason given by staff when rejected.
 * - quest_company_sent        time the latest request was sent.
 * - quest_company_verified    the approved copy: array at, name, reg. The tick shows
 *                             only while the company name still matches it.
 *
 * @package Quest
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Companies {

	const MAX_HIRES = 10;
	const DOC_MB    = 8;
	const PRIVATE   = 'quest-private';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_company_review', array( __CLASS__, 'admin_review' ) );
		add_action( 'admin_post_quest_company_doc', array( __CLASS__, 'admin_doc' ) );
		add_action( 'profile_update', array( __CLASS__, 'name_watch' ) );
	}

	/** A verified company that changes its name goes back in the review queue; the tick hides meanwhile. */
	public static function name_watch( int $user_id ): void {
		if ( self::name_changed( $user_id ) && 'pending' !== self::status( $user_id ) ) {
			update_user_meta( $user_id, 'quest_company_status', 'pending' );
			update_user_meta( $user_id, 'quest_company_sent', time() );
		}
	}

	public static function statuses(): array {
		return array(
			'pending'  => __( 'Waiting for review', 'quest-core' ),
			'verified' => __( 'Verified', 'quest-core' ),
			'rejected' => __( 'Not approved', 'quest-core' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_company( int $user_id ): bool {
		return 'company' === Quest_Accounts::role_of( $user_id );
	}

	/** @return array{website:string, industry:string, size:string, size_label:string, founded:?int, city:string, country:string} */
	public static function details( int $user_id ): array {
		$size    = (string) get_user_meta( $user_id, 'quest_company_size', true );
		$founded = (int) get_user_meta( $user_id, 'quest_company_founded', true );
		return array(
			'website'    => (string) get_user_meta( $user_id, 'quest_company_website', true ),
			'industry'   => (string) get_user_meta( $user_id, 'quest_company_industry', true ),
			'size'       => $size,
			'size_label' => Quest_Accounts::company_sizes()[ $size ] ?? '',
			'founded'    => $founded > 0 ? $founded : null,
			'city'       => (string) get_user_meta( $user_id, 'quest_city', true ),
			'country'    => (string) get_user_meta( $user_id, 'quest_country', true ),
		);
	}

	/** Specialties the company hires for. @return WP_Term[] */
	public static function hires( int $user_id ): array {
		$terms = array();
		foreach ( array_map( 'intval', (array) get_user_meta( $user_id, 'quest_company_hires', true ) ) as $id ) {
			$term = $id ? get_term( $id, Quest_Specialties::TAXONOMY ) : null;
			if ( $term instanceof WP_Term ) {
				$terms[] = $term;
			}
		}
		return $terms;
	}

	public static function status( int $user_id ): string {
		$s = (string) get_user_meta( $user_id, 'quest_company_status', true );
		return isset( self::statuses()[ $s ] ) ? $s : '';
	}

	/** The approved copy (at, name, reg) or null. */
	public static function verified_copy( int $user_id ): ?array {
		$v = get_user_meta( $user_id, 'quest_company_verified', true );
		return is_array( $v ) && ! empty( $v['at'] ) ? array( 'at' => (int) $v['at'], 'name' => (string) ( $v['name'] ?? '' ), 'reg' => (string) ( $v['reg'] ?? '' ) ) : null;
	}

	/** True when staff approved this company and its name hasn't changed since. */
	public static function is_verified( int $user_id ): bool {
		$v = self::verified_copy( $user_id );
		if ( ! $v || ! self::is_company( $user_id ) ) {
			return false;
		}
		$user = get_userdata( $user_id );
		return $user && self::same_name( $v['name'], $user->display_name );
	}

	/** The company changed its name after approval: the tick is hidden until staff check again. */
	public static function name_changed( int $user_id ): bool {
		$v    = self::verified_copy( $user_id );
		$user = get_userdata( $user_id );
		return $v && $user && ! self::same_name( $v['name'], $user->display_name );
	}

	private static function same_name( string $a, string $b ): bool {
		return mb_strtolower( trim( $a ) ) === mb_strtolower( trim( $b ) );
	}

	/** Only verified companies can post paid Co-op quests. */
	public static function can_post_coop( int $user_id ): bool {
		return (bool) apply_filters( 'quest_company_can_post_coop', self::is_verified( $user_id ), $user_id );
	}

	/** @return array{file:string, mime:string, name:string}|null */
	public static function doc( int $user_id ): ?array {
		$d = get_user_meta( $user_id, 'quest_company_doc', true );
		if ( ! is_array( $d ) || empty( $d['file'] ) ) {
			return null;
		}
		$path = self::private_dir() . '/' . basename( (string) $d['file'] );
		return is_file( $path ) ? array( 'file' => basename( (string) $d['file'] ), 'mime' => (string) ( $d['mime'] ?? '' ), 'name' => (string) ( $d['name'] ?? '' ) ) : null;
	}

	/** The account is gone: so is its private document. */
	public static function delete_doc( int $user_id ): void {
		$doc = self::doc( $user_id );
		if ( $doc ) {
			wp_delete_file( self::private_dir() . '/' . $doc['file'] );
		}
		delete_user_meta( $user_id, 'quest_company_doc' );
	}

	/** Hiring record shown on the company Overview. label => number. */
	public static function record( int $user_id ): array {
		$get = fn( string $k ) => (int) get_user_meta( $user_id, 'quest_count_' . $k, true );
		return array(
			__( 'Quests posted', 'quest-core' )    => $get( 'coop_posted' ),
			__( 'Quests completed', 'quest-core' ) => $get( 'coop_done' ),
			__( 'Creators hired', 'quest-core' )   => $get( 'creators_hired' ),
			__( 'Repeat hires', 'quest-core' )     => $get( 'repeat_hires' ),
		);
	}

	/**
	 * Open Co-op quests for the company Overview. Filled by the Co-op module:
	 * list of arrays with title, url, size, pay, days_left, team.
	 */
	public static function open_quests( int $user_id ): array {
		return array_values( array_filter( (array) apply_filters( 'quest_company_open_quests', array(), $user_id ), 'is_array' ) );
	}

	/** Verified tick next to a company's name. Empty string when not verified. */
	public static function tick( int $user_id, int $size = 20 ): string {
		if ( ! self::is_verified( $user_id ) ) {
			return '';
		}
		$v     = self::verified_copy( $user_id );
		/* translators: %s: date */
		$title = sprintf( __( 'Verified company · checked by Quest on %s', 'quest-core' ), wp_date( get_option( 'date_format' ), $v['at'] ) );
		return '<span class="q-ctick" title="' . esc_attr( $title ) . '"><svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" aria-hidden="true"><path fill="currentColor" d="M12 1l2.6 2.3 3.5-.3.9 3.4 3 1.9-1.4 3.2 1.4 3.2-3 1.9-.9 3.4-3.5-.3L12 23l-2.6-2.3-3.5.3-.9-3.4-3-1.9L3.4 12 2 8.8l3-1.9.9-3.4 3.5.3z"/><path class="q-ctick__mark" d="M10.6 15.6l-3.2-3.2 1.4-1.4 1.8 1.8 4.6-4.6 1.4 1.4z"/></svg><span class="screen-reader-text">' . esc_html__( 'Verified company', 'quest-core' ) . '</span></span>';
	}

	/* ------------------------------------------------------------------ */
	/* Forms (Edit profile → Company)                                      */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		$actions = array( 'company_details' => 'save_details', 'company_verify' => 'send_verification' );
		if ( ! isset( $actions[ $action ] ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$user_id = get_current_user_id();
		if ( ! self::is_company( $user_id ) ) {
			return;
		}
		call_user_func( array( __CLASS__, $actions[ $action ] ), $user_id );
		wp_safe_redirect( Quest_Profiles::edit_url( 'company' ) );
		exit;
	}

	private static function save_details( int $user_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle_forms().
		$errors   = array();
		$website  = trim( sanitize_text_field( wp_unslash( $_POST['website'] ?? '' ) ) );
		if ( '' !== $website && ! preg_match( '#^https?://#i', $website ) ) {
			$website = 'https://' . $website;
		}
		$website  = esc_url_raw( $website );
		$industry = mb_substr( sanitize_text_field( wp_unslash( $_POST['industry'] ?? '' ) ), 0, 60 );
		$size     = sanitize_key( wp_unslash( $_POST['size'] ?? '' ) );
		$city     = mb_substr( sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) ), 0, 60 );
		$country  = mb_substr( sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ), 0, 60 );
		$founded  = trim( sanitize_text_field( wp_unslash( $_POST['founded'] ?? '' ) ) );
		$hires    = array_values( array_unique( array_filter(
			array_map( 'absint', (array) wp_unslash( $_POST['hires'] ?? array() ) ),
			fn( $id ) => Quest_Specialties::is_type( $id, 'specialty' ) || Quest_Specialties::is_type( $id, 'occupation' )
		) ) );
		// phpcs:enable

		if ( isset( Quest_Accounts::company_sizes()[ $size ] ) ) {
			update_user_meta( $user_id, 'quest_company_size', $size );
		}
		if ( '' === $founded ) {
			delete_user_meta( $user_id, 'quest_company_founded' );
		} elseif ( ctype_digit( $founded ) && (int) $founded >= 1800 && (int) $founded <= (int) wp_date( 'Y' ) ) {
			update_user_meta( $user_id, 'quest_company_founded', (int) $founded );
		} else {
			/* translators: %d: current year */
			$errors[] = sprintf( __( 'Founded must be a year between 1800 and %d.', 'quest-core' ), (int) wp_date( 'Y' ) );
		}
		if ( count( $hires ) > self::MAX_HIRES ) {
			/* translators: %d: maximum number of specialties */
			$errors[] = sprintf( __( 'Pick up to %d specialties you hire for. The first ones were kept.', 'quest-core' ), self::MAX_HIRES );
			$hires    = array_slice( $hires, 0, self::MAX_HIRES );
		}

		update_user_meta( $user_id, 'quest_company_website', $website );
		update_user_meta( $user_id, 'quest_company_industry', $industry );
		update_user_meta( $user_id, 'quest_city', $city );
		update_user_meta( $user_id, 'quest_country', $country );
		update_user_meta( $user_id, 'quest_company_hires', $hires );

		$errors
			? Quest_Profiles::notice( 'error', implode( ' ', $errors ) . ' ' . __( 'Everything else was saved.', 'quest-core' ) )
			: Quest_Profiles::notice( 'success', __( 'Company details saved.', 'quest-core' ) );
	}

	private static function send_verification( int $user_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle_forms().
		$reg = strtoupper( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( wp_unslash( $_POST['reg'] ?? '' ) ) ) ) );
		// phpcs:enable
		if ( ! preg_match( '#^[A-Z0-9][A-Z0-9 ./-]{4,39}$#', $reg ) ) {
			Quest_Profiles::notice( 'error', __( 'Enter your registration number (matricule fiscal or RNE), using letters, numbers, spaces, / . or -.', 'quest-core' ) );
			return;
		}

		$upload = self::store_doc( $user_id, 'company_doc' );
		if ( is_wp_error( $upload ) ) {
			Quest_Profiles::notice( 'error', $upload->get_error_message() );
			return;
		}
		if ( ! $upload && ! self::doc( $user_id ) ) {
			Quest_Profiles::notice( 'error', __( 'Add a photo or PDF of your registration document.', 'quest-core' ) );
			return;
		}

		update_user_meta( $user_id, 'quest_company_reg', $reg );
		update_user_meta( $user_id, 'quest_company_status', 'pending' );
		update_user_meta( $user_id, 'quest_company_sent', time() );
		delete_user_meta( $user_id, 'quest_company_note' );
		Quest_Profiles::notice( 'success', __( 'Sent. Quest checks your company, usually within 2 working days. You can keep using your profile meanwhile.', 'quest-core' ) );
	}

	/** Folder for private files: random names, no directory listing, denied to the web where the server reads .htaccess. */
	private static function private_dir(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . self::PRIVATE;
	}

	/** Save the uploaded document outside the media library. Returns true, false (no file) or WP_Error. */
	private static function store_doc( int $user_id, string $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle_forms().
		if ( empty( $_FILES[ $field ]['name'] ) ) {
			return false;
		}
		$file = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// phpcs:enable
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'quest_doc', __( 'The upload didn’t work. Please try again.', 'quest-core' ) );
		}
		if ( (int) $file['size'] > self::DOC_MB * MB_IN_BYTES ) {
			/* translators: %d: size in megabytes */
			return new WP_Error( 'quest_doc', sprintf( __( 'Files can be up to %d MB.', 'quest-core' ), self::DOC_MB ) );
		}
		$allowed = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf' );
		$check   = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( (string) $file['name'] ), $allowed );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new WP_Error( 'quest_doc', __( 'Use a JPG, PNG, WebP or PDF file.', 'quest-core' ) );
		}

		$dir = self::private_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'quest_doc', __( 'The upload didn’t work. Please try again.', 'quest-core' ) );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$name = 'c' . $user_id . '-' . wp_generate_password( 32, false, false ) . '.' . $check['ext'];
		if ( ! move_uploaded_file( $file['tmp_name'], $dir . '/' . $name ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions
			return new WP_Error( 'quest_doc', __( 'The upload didn’t work. Please try again.', 'quest-core' ) );
		}
		$old = self::doc( $user_id );
		if ( $old ) {
			wp_delete_file( $dir . '/' . $old['file'] );
		}
		update_user_meta( $user_id, 'quest_company_doc', array( 'file' => $name, 'mime' => $check['type'], 'name' => mb_substr( sanitize_file_name( (string) $file['name'] ), 0, 120 ) ) );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Review (staff)                                                      */
	/* ------------------------------------------------------------------ */

	public static function approve( int $user_id ): void {
		$user = get_userdata( $user_id );
		update_user_meta( $user_id, 'quest_company_verified', array( 'at' => time(), 'name' => $user ? $user->display_name : '', 'reg' => (string) get_user_meta( $user_id, 'quest_company_reg', true ) ) );
		update_user_meta( $user_id, 'quest_company_status', 'verified' );
		delete_user_meta( $user_id, 'quest_company_note' );
		Quest_Notify::send( $user_id, 'company_verified', 0, 0 );
	}

	/** Turn the request down. A verified company stays verified unless $unverify. */
	public static function reject( int $user_id, string $note, bool $unverify = false ): void {
		update_user_meta( $user_id, 'quest_company_status', 'rejected' );
		update_user_meta( $user_id, 'quest_company_note', mb_substr( $note, 0, 500 ) );
		Quest_Notify::send( $user_id, 'company_rejected', 0, 0, array( 'note' => mb_substr( $note, 0, 300 ) ) );
		if ( $unverify ) {
			delete_user_meta( $user_id, 'quest_company_verified' );
		}
	}

	public static function pending_count(): int {
		return count( get_users( array( 'meta_key' => 'quest_company_status', 'meta_value' => 'pending', 'fields' => 'ID', 'number' => 100 ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	public static function admin_menu(): void {
		$n     = self::pending_count();
		$title = __( 'Quest Companies', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		add_menu_page( __( 'Quest Companies', 'quest-core' ), $title, 'manage_options', 'quest-companies', array( __CLASS__, 'admin_page' ), 'dashicons-building', 61 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$view = sanitize_key( wp_unslash( $_GET['view'] ?? 'pending' ) );
		$view = isset( self::statuses()[ $view ] ) ? $view : 'pending';
		$done = sanitize_key( wp_unslash( $_GET['done'] ?? '' ) );
		// phpcs:enable
		$users = get_users(
			array(
				'meta_key'   => 'quest_company_status', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => $view, // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'     => 100,
			)
		);
		usort( $users, fn( $a, $b ) => (int) get_user_meta( $a->ID, 'quest_company_sent', true ) <=> (int) get_user_meta( $b->ID, 'quest_company_sent', true ) );
		include QUEST_CORE_DIR . 'templates/admin-companies.php';
	}

	public static function doc_url( int $user_id ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'quest_company_doc', 'user_id' => $user_id ), admin_url( 'admin-post.php' ) ), 'quest_company_doc_' . $user_id );
	}

	/** Staff open the private document through WordPress, never by a public link. */
	public static function admin_doc(): void {
		$user_id = absint( $_GET['user_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_company_doc_' . $user_id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$doc = self::doc( $user_id );
		if ( ! $doc ) {
			wp_die( esc_html__( 'No document.', 'quest-core' ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( $doc['mime'] ?: 'application/octet-stream' ) );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $doc['name'] ?: $doc['file'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . (string) filesize( self::private_dir() . '/' . $doc['file'] ) );
		readfile( self::private_dir() . '/' . $doc['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function admin_review(): void {
		$user_id = absint( $_POST['user_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_company_review_' . $user_id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$decision = sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) );
		$note     = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( $user_id && self::is_company( $user_id ) ) {
			if ( 'approve' === $decision ) {
				self::approve( $user_id );
			} elseif ( in_array( $decision, array( 'reject', 'unverify' ), true ) ) {
				self::reject( $user_id, $note, 'unverify' === $decision );
			}
		}
		$back = sanitize_key( wp_unslash( $_POST['view'] ?? 'pending' ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'quest-companies', 'view' => $back, 'done' => $decision ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
