<?php
/**
 * The three Quest account types and what each may do.
 *
 * One role per account (decided in the spec): Creator, Company or Explorer.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Roles {

	const CREATOR  = 'quest_creator';
	const COMPANY  = 'quest_company';
	const EXPLORER = 'quest_explorer';

	/**
	 * Capabilities per role. Admins get all of them.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function capabilities(): array {
		$social = array(
			'read'              => true,
			'quest_follow'      => true,
			'quest_like'        => true,
			'quest_comment'     => true,
			'quest_save'        => true,
			'quest_review_solo' => true,
		);

		return array(
			self::CREATOR  => $social + array(
				'quest_upload'           => true, // our own profile uploads only, not the WordPress media library
				'quest_post'             => true,
				'quest_create_solo'      => true,
				'quest_join_coop'        => true,
				'quest_pitch'            => true,
				'quest_snipe'            => true,
				'quest_rate_company'     => true,
				'quest_view_stats'       => true,
				'quest_view_leaderboard' => true,
				'quest_earn_xp'          => true,
				'quest_buy_boost'        => true,
			),
			self::COMPANY  => $social + array(
				'quest_upload'           => true, // our own profile uploads only, not the WordPress media library
				'quest_post'             => true,
				'quest_create_coop'      => true,
				'quest_create_open'      => true,
				'quest_invite_creator'   => true,
				'quest_rate_creator'     => true,
				'quest_view_stats'       => true,
				'quest_view_leaderboard' => true,
				'quest_buy_boost'        => true,
			),
			// Explorers browse and engage; no stats, leaderboards or quests.
			// Their Solo reviews need a verified phone number (checked when reviews are built).
			self::EXPLORER => $social + array( 'quest_upload' => true ), // profile picture and banner
		);
	}

	public static function labels(): array {
		return array(
			self::CREATOR  => __( 'Creator', 'quest-core' ),
			self::COMPANY  => __( 'Company', 'quest-core' ),
			self::EXPLORER => __( 'Explorer', 'quest-core' ),
		);
	}

	public static function add_roles(): void {
		$labels = self::labels();
		$all    = array();

		foreach ( self::capabilities() as $role => $caps ) {
			remove_role( $role ); // Re-create so capability changes apply on update.
			add_role( $role, $labels[ $role ], $caps );
			$all = array_merge( $all, $caps );
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_keys( $all ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}
}
