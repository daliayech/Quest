<?php
/**
 * Audience kit: a member's audience numbers (per platform, countries, ages,
 * gender) plus proof screenshots. Quest staff check the screenshots in wp-admin
 * and approve or reject. Only the approved copy is shown on the profile, and its
 * total audience feeds the "Verified UGC audience" badge ladder.
 *
 * YouTube, Instagram, TikTok and Twitch can be connected instead (Quest_Social_Links): their
 * numbers come from the platform, skip the review and replace the typed ones. verified() mixes both.
 *
 * User meta:
 * - quest_audience           the member's current numbers (array, see clean()).
 * - quest_has_social       yes / no: answer to "Do you have social media?"; yes unlocks the form.
 * - quest_audience_proofs    attachment ids of the proof screenshots.
 * - quest_audience_status    '' (nothing sent), pending, verified or rejected.
 * - quest_audience_note      reason given by staff when rejected.
 * - quest_audience_sent      time the latest version was sent for review.
 * - quest_audience_verified  the approved copy: data + time, shown publicly.
 *
 * @package Quest
 */

defined( 'ABSPATH' ) || exit;

class Quest_Audience {

	const MAX_PROOFS    = 6;
	const MAX_COUNTRIES = 5;
	const MAX_NUMBER    = 2000000000;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_audience_review', array( __CLASS__, 'admin_review' ) );
	}

	/** Platforms a member can fill in, slug => label. */
	public static function platforms(): array {
		return array(
			'instagram' => 'Instagram',
			'tiktok'    => 'TikTok',
			'youtube'   => 'YouTube',
			'facebook'  => 'Facebook',
			'snapchat'  => 'Snapchat',
			'x'         => 'X',
			'twitch'    => 'Twitch',
			'linkedin'  => 'LinkedIn',
		);
	}

	public static function age_bands(): array {
		return array( '13-17', '18-24', '25-34', '35-44', '45-54', '55+' );
	}

	public static function genders(): array {
		return array(
			'women' => __( 'Women', 'quest-core' ),
			'men'   => __( 'Men', 'quest-core' ),
			'other' => __( 'Other', 'quest-core' ),
		);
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

	/** The member's current numbers (what they last saved). */
	public static function data( int $user_id ): array {
		return self::clean( (array) get_user_meta( $user_id, 'quest_audience', true ) );
	}

	/** The numbers typed by hand that staff approved: array with data and at, or null. */
	public static function approved( int $user_id ): ?array {
		$v = get_user_meta( $user_id, 'quest_audience_verified', true );
		return is_array( $v ) && ! empty( $v['data'] ) ? array( 'data' => self::clean( (array) $v['data'] ), 'at' => (int) ( $v['at'] ?? 0 ) ) : null;
	}

	/**
	 * What the profile shows: the approved numbers, with those of connected accounts on top.
	 * linked: slug => time of the last update. source: the platform the countries, ages and gender
	 * come from ('' when typed by hand). They can't be mixed, so the biggest account that has them wins.
	 *
	 * @return array{data:array,at:int,linked:array<string,int>,source:string}|null
	 */
	public static function verified( int $user_id ): ?array {
		$typed = self::approved( $user_id );
		$shown = Quest_Social_Links::shown( $user_id );
		if ( ! $shown ) {
			return $typed ? $typed + array( 'linked' => array(), 'source' => '' ) : null;
		}
		$data   = $typed['data'] ?? self::clean( array() );
		$source = '';
		$most   = -1;
		foreach ( $shown as $slug => $s ) {
			$data['platforms'][ $slug ] = array_intersect_key( $s, array( 'handle' => 1, 'followers' => 1, 'views' => 1, 'watch' => 1 ) );
			if ( ( $s['countries'] || $s['ages'] || $s['gender'] ) && $s['followers'] > $most ) {
				$source = $slug;
				$most   = $s['followers'];
			}
		}
		$data['platforms'] = array_replace( array_intersect_key( self::platforms(), $data['platforms'] ), $data['platforms'] ); // Usual order.
		if ( '' !== $source ) {
			$data['countries'] = array_map( fn( $c ) => array( 'name' => Quest_Social_Links::country( $c['code'] ), 'pct' => $c['pct'] ), $shown[ $source ]['countries'] );
			$data['ages']      = $shown[ $source ]['ages'];
			$data['gender']    = $shown[ $source ]['gender'];
		}
		$linked = array_map( fn( $s ) => $s['synced'], $shown );
		return array( 'data' => $data, 'at' => $typed['at'] ?? max( $linked ), 'linked' => $linked, 'source' => $source );
	}

	/**
	 * Followers in all. YouTube doesn't allow the numbers it gives to be added to those of other
	 * platforms, so a connected YouTube account is counted apart until it agrees.
	 *
	 * @return array{total:int,youtube:int} youtube: subscribers that are not in the total.
	 */
	public static function reach( array $verified ): array {
		$total = self::total( $verified['data'] );
		$yt    = isset( $verified['linked']['youtube'] ) && ! Quest_Social_Links::youtube_full() ? (int) $verified['data']['platforms']['youtube']['followers'] : 0;
		return $total === $yt ? array( 'total' => $total, 'youtube' => 0 ) : array( 'total' => $total - $yt, 'youtube' => $yt );
	}

	/** The number behind the "Verified UGC audience" badges. */
	public static function recount( int $user_id ): void {
		$v = self::verified( $user_id );
		Quest_Badges::set_count( $user_id, 'ugc_audience', $v ? max( self::reach( $v ) ) : 0 );
	}

	public static function status( int $user_id ): string {
		$s = (string) get_user_meta( $user_id, 'quest_audience_status', true );
		return isset( self::statuses()[ $s ] ) ? $s : '';
	}

	public static function proofs( int $user_id ): array {
		$ids = array_map( 'intval', (array) get_user_meta( $user_id, 'quest_audience_proofs', true ) );
		return array_values( array_filter( $ids, fn( $id ) => $id && 'attachment' === get_post_type( $id ) ) );
	}

	/** Total audience: followers on every platform added up. */
	public static function total( array $data ): int {
		return (int) array_sum( array_column( $data['platforms'] ?? array(), 'followers' ) );
	}

	/** Short number for display: 12.4K, 1.2M. */
	public static function short( int $n ): string {
		if ( $n >= 1000000 ) {
			return rtrim( rtrim( number_format_i18n( $n / 1000000, 1 ), '0' ), '.,' ) . 'M';
		}
		if ( $n >= 10000 ) {
			return rtrim( rtrim( number_format_i18n( $n / 1000, 1 ), '0' ), '.,' ) . 'K';
		}
		return number_format_i18n( $n );
	}

	/** Watch time in seconds as "45 s" or "1 min 20 s". */
	public static function watch( int $seconds ): string {
		if ( $seconds < 60 ) {
			/* translators: %d: seconds */
			return sprintf( __( '%d s', 'quest-core' ), $seconds );
		}
		$s = $seconds % 60;
		/* translators: 1: minutes, 2: seconds */
		return $s ? sprintf( __( '%1$d min %2$d s', 'quest-core' ), intdiv( $seconds, 60 ), $s ) : sprintf( __( '%d min', 'quest-core' ), intdiv( $seconds, 60 ) ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
	}

	/**
	 * Keep only known keys and sane numbers.
	 * Shape: platforms => slug => [handle, followers, views, watch], countries => [[name, pct]],
	 * ages => band => pct, gender => key => pct.
	 */
	public static function clean( array $raw ): array {
		$out = array( 'platforms' => array(), 'countries' => array(), 'ages' => array(), 'gender' => array() );
		$num = fn( $v, $max = self::MAX_NUMBER ) => max( 0, min( $max, (int) preg_replace( '/[^0-9]/', '', (string) $v ) ) );

		foreach ( self::platforms() as $slug => $label ) {
			$p = (array) ( $raw['platforms'][ $slug ] ?? array() );
			$row = array(
				'handle'    => mb_substr( ltrim( sanitize_text_field( (string) ( $p['handle'] ?? '' ) ), '@' ), 0, 60 ),
				'followers' => $num( $p['followers'] ?? 0 ),
				'views'     => $num( $p['views'] ?? 0 ),
				'watch'     => $num( $p['watch'] ?? 0, 36000 ),
			);
			if ( $row['followers'] || $row['views'] ) {
				$out['platforms'][ $slug ] = $row;
			}
		}
		foreach ( array_slice( (array) ( $raw['countries'] ?? array() ), 0, self::MAX_COUNTRIES ) as $c ) {
			$name = mb_substr( sanitize_text_field( (string) ( $c['name'] ?? '' ) ), 0, 60 );
			$pct  = $num( $c['pct'] ?? 0, 100 );
			if ( '' !== $name && $pct ) {
				$out['countries'][] = array( 'name' => $name, 'pct' => $pct );
			}
		}
		foreach ( self::age_bands() as $band ) {
			$pct = $num( $raw['ages'][ $band ] ?? 0, 100 );
			if ( $pct ) {
				$out['ages'][ $band ] = $pct;
			}
		}
		foreach ( array_keys( self::genders() ) as $g ) {
			$pct = $num( $raw['gender'][ $g ] ?? 0, 100 );
			if ( $pct ) {
				$out['gender'][ $g ] = $pct;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Saving (Edit profile → Audience)                                    */
	/* ------------------------------------------------------------------ */

	/** Every account type can have an audience; the form unlocks once they say they use social media. */
	public static function unlocked( int $user_id ): bool {
		return 'yes' === get_user_meta( $user_id, 'quest_has_social', true );
	}

	/** '' (not asked yet), yes or no. */
	public static function social_answer( int $user_id ): string {
		$a = (string) get_user_meta( $user_id, 'quest_has_social', true );
		return in_array( $a, array( 'yes', 'no' ), true ) ? $a : '';
	}

	/** Answer to "Do you have social media?". Returns the Edit profile tab to go back to. */
	public static function save_gate( int $user_id ): string {
		$answer = sanitize_key( wp_unslash( $_POST['has_social'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in Quest_Profiles::handle_forms().
		if ( in_array( $answer, array( 'yes', 'no' ), true ) ) {
			update_user_meta( $user_id, 'quest_has_social', $answer );
			if ( 'yes' === $answer ) {
				Quest_Profiles::notice( 'success', __( 'Audience unlocked. Add your numbers and screenshots below.', 'quest-core' ) );
				return 'audience';
			}
		}
		// "No" asked from the profile page goes back there.
		return 'profile' === sanitize_key( wp_unslash( $_POST['back'] ?? '' ) ) ? 'profile:audience' : 'audience'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/** Handle the Audience form. Returns the Edit profile tab to go back to. */
	public static function save( int $user_id ): string {
		$tab = 'audience';
		if ( ! self::unlocked( $user_id ) ) {
			return $tab;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in Quest_Profiles::handle_forms().
		$raw    = (array) wp_unslash( $_POST['audience'] ?? array() );
		$before = self::data( $user_id );
		// Connected platforms have no fields: keep what was typed before, it comes back on disconnect.
		$linked = Quest_Social_Links::working( $user_id );
		foreach ( array_keys( $linked ) as $slug ) {
			$raw['platforms']          = (array) ( $raw['platforms'] ?? array() );
			$raw['platforms'][ $slug ] = $before['platforms'][ $slug ] ?? array();
		}
		$data = self::clean( $raw );

		$errors = array();
		if ( array_sum( $data['ages'] ) > 100 || array_sum( $data['gender'] ) > 100 || array_sum( array_column( $data['countries'], 'pct' ) ) > 100 ) {
			$errors[] = __( 'Percentages in one group can add up to 100 at most.', 'quest-core' );
		}

		// Remove ticked screenshots, then add new ones.
		$proofs = self::proofs( $user_id );
		$remove = array_map( 'intval', (array) ( $_POST['remove_proof'] ?? array() ) );
		foreach ( array_intersect( $proofs, $remove ) as $id ) {
			if ( (int) get_post_field( 'post_author', $id ) === $user_id ) {
				wp_delete_attachment( $id, true );
			}
		}
		$proofs = array_values( array_diff( $proofs, $remove ) );

		$files = $_FILES['proofs'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$added = 0;
		if ( is_array( $files ) && is_array( $files['name'] ?? null ) ) {
			foreach ( array_keys( $files['name'] ) as $i ) {
				if ( empty( $files['name'][ $i ] ) ) {
					continue;
				}
				if ( count( $proofs ) >= self::MAX_PROOFS ) {
					/* translators: %d: maximum number of screenshots */
					$errors[] = sprintf( __( 'You can keep up to %d screenshots. Remove one to add another.', 'quest-core' ), self::MAX_PROOFS );
					break;
				}
				// Quest_Profiles::upload() reads one field, so give each file its own.
				$_FILES['quest_proof'] = array(
					'name'     => $files['name'][ $i ],
					'type'     => $files['type'][ $i ] ?? '',
					'tmp_name' => $files['tmp_name'][ $i ] ?? '',
					'error'    => $files['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
					'size'     => $files['size'][ $i ] ?? 0,
				);
				$id = Quest_Profiles::upload( 'quest_proof', array( 'image/jpeg', 'image/png', 'image/webp' ) );
				if ( $id && ! is_wp_error( $id ) ) {
					$kept = Quest_Files::protect_new( array( $id ), 'proof', $user_id );
					$id   = is_wp_error( $kept ) ? $kept : $id;
				}
				if ( is_wp_error( $id ) ) {
					$errors[] = $id->get_error_message();
				} elseif ( $id ) {
					$proofs[] = (int) $id;
					$added++;
				}
			}
			unset( $_FILES['quest_proof'] );
		}
		// phpcs:enable
		update_user_meta( $user_id, 'quest_audience_proofs', $proofs );

		update_user_meta( $user_id, 'quest_audience', $data );

		if ( ! $data['platforms'] && ! ( $linked && ( $data['countries'] || $data['ages'] || $data['gender'] ) ) ) {
			// Nothing to show: drop out of the review queue. A verified copy stays until staff remove it.
			if ( 'pending' === self::status( $user_id ) ) {
				delete_user_meta( $user_id, 'quest_audience_status' );
			}
			self::notice( $errors, $linked
				? __( 'Saved. Your connected accounts need no review.', 'quest-core' )
				: __( 'Saved. Add at least one platform to send your audience for review.', 'quest-core' ) );
			return $tab;
		}
		if ( ! $proofs ) {
			$errors[] = __( 'Add at least one screenshot from your app’s analytics so we can check your numbers.', 'quest-core' );
			self::notice( $errors, '' );
			return $tab;
		}

		$verified = self::approved( $user_id );
		$same     = $verified && $verified['data'] === $data && ! $added;
		if ( $same ) {
			update_user_meta( $user_id, 'quest_audience_status', 'verified' );
			self::notice( $errors, __( 'Saved. Nothing changed since your last approval.', 'quest-core' ) );
		} elseif ( $before !== $data || $added || 'pending' !== self::status( $user_id ) ) {
			update_user_meta( $user_id, 'quest_audience_status', 'pending' );
			update_user_meta( $user_id, 'quest_audience_sent', time() );
			delete_user_meta( $user_id, 'quest_audience_note' );
			self::notice( $errors, $verified
				? __( 'Sent for review. Your profile keeps showing the approved numbers until the new ones are checked.', 'quest-core' )
				: __( 'Sent for review. Your audience shows on your profile once Quest checks the screenshots.', 'quest-core' ) );
		} else {
			self::notice( $errors, __( 'Saved. Still waiting for review.', 'quest-core' ) );
		}
		return $tab;
	}

	private static function notice( array $errors, string $success ): void {
		if ( $errors ) {
			Quest_Profiles::notice( 'error', implode( ' ', array_unique( $errors ) ) . ( $success ? ' ' . $success : '' ) );
		} elseif ( $success ) {
			Quest_Profiles::notice( 'success', $success );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Review (staff)                                                      */
	/* ------------------------------------------------------------------ */

	/** Approve the member's current numbers. */
	public static function approve( int $user_id ): void {
		$data = self::data( $user_id );
		update_user_meta( $user_id, 'quest_audience_verified', array( 'data' => $data, 'at' => time() ) );
		update_user_meta( $user_id, 'quest_audience_status', 'verified' );
		delete_user_meta( $user_id, 'quest_audience_note' );
		self::recount( $user_id );
		Quest_Notify::send( $user_id, 'audience_verified', 0, 0 );
	}

	/** Turn the current version down. A verified copy stays unless $unverify. */
	public static function reject( int $user_id, string $note, bool $unverify = false ): void {
		update_user_meta( $user_id, 'quest_audience_status', 'rejected' );
		update_user_meta( $user_id, 'quest_audience_note', mb_substr( $note, 0, 500 ) );
		Quest_Notify::send( $user_id, 'audience_rejected', 0, 0, array( 'note' => mb_substr( $note, 0, 300 ) ) );
		if ( $unverify ) {
			delete_user_meta( $user_id, 'quest_audience_verified' );
			self::recount( $user_id ); // Connected accounts still count.
		}
	}

	public static function pending_count(): int {
		return count( get_users( array( 'meta_key' => 'quest_audience_status', 'meta_value' => 'pending', 'fields' => 'ID', 'number' => 100 ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	public static function admin_menu(): void {
		$n     = self::pending_count();
		$title = __( 'Quest Audience', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		add_menu_page( __( 'Quest Audience', 'quest-core' ), $title, 'manage_options', 'quest-audience', array( __CLASS__, 'admin_page' ), 'dashicons-groups', 60 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$view  = sanitize_key( wp_unslash( $_GET['view'] ?? 'pending' ) );
		$view  = isset( self::statuses()[ $view ] ) ? $view : 'pending';
		$done  = sanitize_key( wp_unslash( $_GET['done'] ?? '' ) );
		// phpcs:enable
		$users = get_users(
			array(
				'meta_key'   => 'quest_audience_status', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => $view, // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'     => 100,
			)
		);
		usort( $users, fn( $a, $b ) => (int) get_user_meta( $a->ID, 'quest_audience_sent', true ) <=> (int) get_user_meta( $b->ID, 'quest_audience_sent', true ) );
		include QUEST_CORE_DIR . 'templates/admin-audience.php';
	}

	public static function admin_review(): void {
		$user_id = absint( $_POST['user_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_audience_review_' . $user_id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$decision = sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) );
		$note     = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( $user_id && '' !== Quest_Accounts::role_of( $user_id ) ) {
			if ( 'approve' === $decision ) {
				self::approve( $user_id );
			} elseif ( in_array( $decision, array( 'reject', 'unverify' ), true ) ) {
				self::reject( $user_id, $note, 'unverify' === $decision );
			}
		}
		$back = sanitize_key( wp_unslash( $_POST['view'] ?? 'pending' ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'quest-audience', 'view' => $back, 'done' => $decision ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
