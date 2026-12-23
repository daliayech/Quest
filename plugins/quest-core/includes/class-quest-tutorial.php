<?php
/**
 * Tutorial: a step-by-step pop-up that explains Quest.
 *
 * It opens by itself once, the first time a member is on the site after finishing onboarding
 * (user meta quest_tutorial_seen), and the "?" button in the top bar opens it again at any time.
 * The steps follow the account type: creator, company, Explorer, or a short tour for visitors.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Tutorial {

	const META = 'quest_tutorial_seen';

	public static function init(): void {
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
		add_action( 'wp_ajax_quest_tutorial_seen', array( __CLASS__, 'ajax_seen' ) );
	}

	/** Should the tutorial open by itself on this page? */
	public static function should_autoplay( int $user_id ): bool {
		if ( ! $user_id || is_admin() || get_user_meta( $user_id, self::META, true ) ) {
			return false;
		}
		$role = Quest_Accounts::role_of( $user_id );
		if ( '' === $role || ! Quest_Accounts::is_onboarded( $user_id ) ) {
			return false; // Admins, and members still on the Set up your profile page.
		}
		$welcome = (int) get_option( 'quest_page_welcome' );
		return ! ( $welcome && is_page( $welcome ) );
	}

	/** Saved when the tutorial opens by itself, so it never pops up twice. */
	public static function ajax_seen(): void {
		check_ajax_referer( 'quest_tutorial', 'nonce' );
		$user_id = get_current_user_id();
		if ( $user_id ) {
			update_user_meta( $user_id, self::META, time() );
		}
		wp_send_json_success();
	}

	/**
	 * The steps for one account type.
	 *
	 * @return array<int, array{icon:string, kicker:string, title:string, text:string, points:string[]}>
	 */
	public static function steps( string $role ): array {
		$welcome = array(
			'icon'   => 'logo',
			'kicker' => __( 'Welcome', 'quest-core' ),
			'title'  => __( 'Freelance work, played like a game', 'quest-core' ),
			'text'   => __( 'Quest is where creators and companies team up on real paid work. Every job is a quest: finish it well and you earn XP, climb the ranks and unlock badges and titles.', 'quest-core' ),
			'points' => array(
				__( 'Creators: designers, video editors, web and UI/UX makers, marketers, content and UGC creators.', 'quest-core' ),
				__( 'Companies post paid quests and pick the creators they want.', 'quest-core' ),
				__( 'Explorers browse, follow and review.', 'quest-core' ),
			),
		);
		$nav = array(
			'icon'   => 'compass',
			'kicker' => __( 'Finding your way', 'quest-core' ),
			'title'  => __( 'Everything is one click away', 'quest-core' ),
			'text'   => __( 'The bar on the left (at the bottom on phones) takes you anywhere. The top bar has search, messages, sounds, dark mode and your account menu.', 'quest-core' ),
			'points' => array(
				__( 'Home: what Quest is and how it works.', 'quest-core' ),
				__( 'Quests: the board of open quests, and the ones waiting for you.', 'quest-core' ),
				__( 'Showcase: creators\' services and finished work. Feed: everyone\'s posts.', 'quest-core' ),
				__( 'Lost? Press the ? button at the top to see this tour again.', 'quest-core' ),
			),
		);

		if ( 'creator' === $role ) {
			return array(
				$welcome,
				array(
					'icon'   => 'profile',
					'kicker' => __( 'Step 1', 'quest-core' ),
					'title'  => __( 'Make your profile yours', 'quest-core' ),
					'text'   => __( 'Your profile is your game card. Companies look at it before they hire you.', 'quest-core' ),
					'points' => array(
						__( 'Add a picture, a banner, your colours and your specialties.', 'quest-core' ),
						__( 'Fill your portfolio and your CV, and mark the days you can work in your calendar.', 'quest-core' ),
						__( 'UGC creators: add your audience kit (views, watch time, countries, ages).', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'quest',
					'kicker' => __( 'Step 2', 'quest-core' ),
					'title'  => __( 'Take on quests', 'quest-core' ),
					'text'   => __( 'There are two kinds of quests. Co-op quests always give far more XP.', 'quest-core' ),
					'points' => array(
						__( 'Co-op: paid work posted by a company. Get invited, pitch an idea or send a counter-offer.', 'quest-core' ),
						__( 'Open quests can be sniped: be first to grab one and earn bonus XP.', 'quest-core' ),
						__( 'Solo: post your own work. Other members score it and you earn a little XP.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'rank',
					'kicker' => __( 'Step 3', 'quest-core' ),
					'title'  => __( 'Level up and climb the ranks', 'quest-core' ),
					'text'   => __( 'After a Co-op quest, the company rates you on each skill. Good reviews give XP and rank points.', 'quest-core' ),
					'points' => array(
						__( 'Ranks go from Iron to Grandmaster, and your rank colours your profile border.', 'quest-core' ),
						__( '5 stars gives the most rank points; 1 or 2 stars takes some away.', 'quest-core' ),
						__( 'Milestones unlock badges and titles. Show 1 title and up to 5 badges.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'coin',
					'kicker' => __( 'Step 4', 'quest-core' ),
					'title'  => __( 'Sell your services and get paid', 'quest-core' ),
					'text'   => __( 'Put your services in the Showcase with priced packages, and companies can order them directly.', 'quest-core' ),
					'points' => array(
						__( 'Quest holds the company\'s payment safely and pays you once the work is approved.', 'quest-core' ),
						__( 'Follow every payment on your Finances page.', 'quest-core' ),
						__( 'You rate companies too, and neither side sees the other\'s review until both are in.', 'quest-core' ),
					),
				),
				$nav,
			);
		}

		if ( 'company' === $role ) {
			return array(
				$welcome,
				array(
					'icon'   => 'profile',
					'kicker' => __( 'Step 1', 'quest-core' ),
					'title'  => __( 'Set up your company page', 'quest-core' ),
					'text'   => __( 'Creators look at your page before they join your quests. A clear page brings better creators.', 'quest-core' ),
					'points' => array(
						__( 'Add your logo, banner, colours and what your company does.', 'quest-core' ),
						__( 'Your reviews from creators show here too: clear briefs and fair feedback pay off.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'quest',
					'kicker' => __( 'Step 2', 'quest-core' ),
					'title'  => __( 'Post Co-op quests', 'quest-core' ),
					'text'   => __( 'Only companies create Co-op quests. You set the pay and the details, then build your team.', 'quest-core' ),
					'points' => array(
						__( 'Add creators from recommendations, by name, or from the leaderboards.', 'quest-core' ),
						__( 'Creators can pitch ideas and send counter-offers, like a trade.', 'quest-core' ),
						__( 'Make a quest open and the first good creator can snipe it.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'rank',
					'kicker' => __( 'Step 3', 'quest-core' ),
					'title'  => __( 'Pay safely, then review', 'quest-core' ),
					'text'   => __( 'You pay Quest when the quest starts. We hold the money and pay the creators once you approve the work.', 'quest-core' ),
					'points' => array(
						__( 'Rate each creator on quality, communication, speed and more.', 'quest-core' ),
						__( 'Your stars change their XP and rank, so they matter.', 'quest-core' ),
						__( 'Creators rate you too, and neither side sees the other\'s review until both are in.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'coin',
					'kicker' => __( 'Step 4', 'quest-core' ),
					'title'  => __( 'Hire from the Showcase', 'quest-core' ),
					'text'   => __( 'Need something quick? Order a creator\'s ready-made service with a priced package.', 'quest-core' ),
					'points' => array(
						__( 'Filter by category, budget, delivery time, score and level.', 'quest-core' ),
						__( 'Track your orders and payments from your account menu and Finances page.', 'quest-core' ),
					),
				),
				$nav,
			);
		}

		if ( 'explorer' === $role ) {
			return array(
				$welcome,
				array(
					'icon'   => 'compass',
					'kicker' => __( 'Step 1', 'quest-core' ),
					'title'  => __( 'Explore the work', 'quest-core' ),
					'text'   => __( 'As an Explorer you see what creators make and what companies are looking for.', 'quest-core' ),
					'points' => array(
						__( 'Browse the Quests board, the Showcase and the Feed.', 'quest-core' ),
						__( 'Open any profile to see its rank, badges and portfolio.', 'quest-core' ),
					),
				),
				array(
					'icon'   => 'rank',
					'kicker' => __( 'Step 2', 'quest-core' ),
					'title'  => __( 'Cheer creators on', 'quest-core' ),
					'text'   => __( 'Follow, like, comment, share and save the work you love.', 'quest-core' ),
					'points' => array(
						__( 'Review Solo quests: each review gives the creator 1 XP.', 'quest-core' ),
					),
				),
				$nav,
			);
		}

		// Visitors who are not signed in.
		return array(
			$welcome,
			array(
				'icon'   => 'quest',
				'kicker' => __( 'How it works', 'quest-core' ),
				'title'  => __( 'Quests, XP and ranks', 'quest-core' ),
				'text'   => __( 'Companies post paid Co-op quests and build a team of creators. When the work is done they pay and rate each creator, and the reviews turn into XP and rank points.', 'quest-core' ),
				'points' => array(
					__( 'Creators also post Solo quests: their own work, scored by the community.', 'quest-core' ),
					__( 'Ranks go from Iron to Grandmaster. Milestones unlock badges and titles.', 'quest-core' ),
					__( 'Quest holds every payment and pays creators once the work is approved.', 'quest-core' ),
				),
			),
			array(
				'icon'   => 'profile',
				'kicker' => __( 'Join', 'quest-core' ),
				'title'  => __( 'Pick your side', 'quest-core' ),
				'text'   => __( 'Each account is a Creator, a Company or an Explorer. It is free to join.', 'quest-core' ),
				'points' => array(
					__( 'Press the ? button at the top any time to see this tour again.', 'quest-core' ),
				),
			),
		);
	}

	/** Small line icons for the steps (fixed SVG paths). */
	public static function icon( string $name ): string {
		$paths = array(
			'profile' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
			'quest'   => '<path d="M14.5 17.5 3 6V3h3l11.5 11.5"/><path d="m13 19 6-6M16 16l4 4M19 21l2-2"/><path d="M14.5 6.5 18 3h3v3l-3.5 3.5"/><path d="m5 14 4 4M7 17l-3 3M3 19l2 2"/>',
			'rank'    => '<path d="M12 2l3 6 6 .9-4.5 4.3 1 6.3L12 16.6 6.5 19.5l1-6.3L3 8.9 9 8z"/>',
			'coin'    => '<circle cx="12" cy="12" r="9"/><path d="M15 9.5c-.5-1-1.6-1.5-3-1.5-1.8 0-3 .9-3 2.1 0 2.9 6 1.4 6 4.3 0 1.2-1.3 2.1-3 2.1-1.5 0-2.6-.6-3.1-1.6M12 6v2M12 16v2"/>',
			'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[ $name ] . '</svg>';
	}

	public static function render(): void {
		if ( is_admin() ) {
			return;
		}
		$user_id = get_current_user_id();
		$role    = $user_id ? Quest_Accounts::role_of( $user_id ) : '';
		$steps   = self::steps( '' !== $role ? $role : 'visitor' );
		$auto    = self::should_autoplay( $user_id );
		include QUEST_CORE_DIR . 'templates/partials/tutorial.php';
	}
}
