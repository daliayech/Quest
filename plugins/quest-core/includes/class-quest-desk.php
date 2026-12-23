<?php
/**
 * wp-admin › Quest Dashboard: everything waiting on an admin, in one place.
 *
 * Each queue says how many things wait, since when, and links to the page where they are decided.
 * Other modules add theirs with the 'quest_desk_queues' filter.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Desk {

	const SHOW = 5; // items listed per queue

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}

	/** Members whose request (company or audience) waits for a check. */
	private static function members_waiting( string $what ): array {
		$out = array();
		foreach ( get_users( array( 'meta_key' => "quest_{$what}_status", 'meta_value' => 'pending', 'number' => 100 ) ) as $u ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$out[] = array( 'text' => $u->display_name, 'at' => (int) get_user_meta( $u->ID, "quest_{$what}_sent", true ), 'url' => '' );
		}
		return $out;
	}

	/** Co-op quests in dispute: staff decide on the quest's edit page. */
	private static function quest_disputes(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => Quest_Quests::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 100, 'meta_key' => '_q_state', 'meta_value' => 'disputed' ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$d     = (array) get_post_meta( $p->ID, '_q_dispute', true );
			$out[] = array( 'text' => $p->post_title, 'at' => (int) strtotime( ( $d['at'] ?? $p->post_modified_gmt ) . ' UTC' ), 'url' => (string) get_edit_post_link( $p->ID, 'url' ) );
		}
		return $out;
	}

	private static function review_disputes(): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . Quest_Disputes::table() . " WHERE status = 'open' ORDER BY id ASC LIMIT 100" ) as $d ) { // phpcs:ignore WordPress.DB
			/* translators: 1: member who disputes, 2: reviewer */
			$out[] = array( 'text' => sprintf( __( '%1$s disputes a review by %2$s', 'quest-core' ), Quest_Quests::name( (int) $d->subject ), Quest_Quests::name( (int) $d->writer ) ), 'at' => (int) strtotime( $d->created_at . ' UTC' ), 'url' => '' );
		}
		return $out;
	}

	private static function reports(): array {
		$out = array();
		foreach ( Quest_Reports::waiting( 100 ) as $r ) {
			$out[] = array(
				/* translators: 1: Post, Profile…, 2: member, 3: number of reports */
				'text' => sprintf( _n( '%1$s by %2$s, %3$d report', '%1$s by %2$s, %3$d reports', (int) $r->n, 'quest-core' ), Quest_Reports::kinds()[ $r->kind ] ?? $r->kind, Quest_Quests::name( (int) $r->subject ), (int) $r->n ),
				'at'   => (int) strtotime( $r->first_at . ' UTC' ),
				'url'  => '',
			);
		}
		return $out;
	}

	private static function rings(): array {
		$out = array();
		foreach ( Quest_Coin_Guard::flagged() as $id => $r ) {
			if ( empty( $r['cleared'] ) ) {
				$out[] = array( 'text' => Quest_Quests::name( $id ), 'at' => (int) strtotime( $r['at'] . ' UTC' ), 'url' => '' );
			}
		}
		return $out;
	}

	/** @return array<string, array{label:string, help:string, url:string, items:array}> */
	public static function queues(): array {
		$page = fn( string $slug ): string => admin_url( 'admin.php?page=' . $slug );
		return (array) apply_filters( 'quest_desk_queues', array(
			'reports'   => array(
				'label' => __( 'Reports', 'quest-core' ),
				'help'  => __( 'Posts, comments, services, profiles and messages members flagged.', 'quest-core' ),
				'url'   => $page( 'quest-reports' ),
				'items' => self::reports(),
			),
			'quests'    => array(
				'label' => __( 'Co-op quests in dispute', 'quest-core' ),
				'help'  => __( 'Work is stopped until you decide. Open the quest, then use the Quest state box on the right.', 'quest-core' ),
				'url'   => admin_url( 'edit.php?post_type=' . Quest_Quests::POST_TYPE ),
				'items' => self::quest_disputes(),
			),
			'reviews'   => array(
				'label' => __( 'Disputed reviews', 'quest-core' ),
				'help'  => __( 'Reviews members say are unfair.', 'quest-core' ),
				'url'   => $page( 'quest-disputes' ),
				'items' => self::review_disputes(),
			),
			'companies' => array(
				'label' => __( 'Companies to verify', 'quest-core' ),
				'help'  => __( 'They can’t post Co-op quests until you approve them.', 'quest-core' ),
				'url'   => $page( 'quest-companies' ),
				'items' => self::members_waiting( 'company' ),
			),
			'audience'  => array(
				'label' => __( 'Audience numbers to check', 'quest-core' ),
				'help'  => __( 'Compare the numbers with the screenshots.', 'quest-core' ),
				'url'   => $page( 'quest-audience' ),
				'items' => self::members_waiting( 'audience' ),
			),
			'rings'     => array(
				'label' => __( 'Possible like rings', 'quest-core' ),
				'help'  => __( 'Their mission coins are stopped. Check if the accounts are real.', 'quest-core' ),
				'url'   => $page( 'quest-coins' ),
				'items' => self::rings(),
			),
		) );
	}

	public static function admin_menu(): void {
		$n = current_user_can( 'manage_options' ) ? array_sum( array_map( fn( $q ) => count( $q['items'] ), self::queues() ) ) : 0;
		$title = __( 'Quest Dashboard', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' );
		add_menu_page( __( 'Quest Dashboard', 'quest-core' ), $title, 'manage_options', 'quest-dashboard', array( __CLASS__, 'admin_page' ), 'dashicons-yes-alt', 3 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$queues = self::queues();
		foreach ( $queues as $k => $q ) {
			usort( $queues[ $k ]['items'], fn( $a, $b ) => $a['at'] <=> $b['at'] ); // Longest wait first.
		}
		$total     = array_sum( array_map( fn( $q ) => count( $q['items'] ), $queues ) );
		$suspended = Quest_Sanctions::active();
		include QUEST_CORE_DIR . 'templates/admin-dashboard.php';
	}
}
