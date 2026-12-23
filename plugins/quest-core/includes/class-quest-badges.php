<?php
/**
 * Badges and titles.
 *
 * Every milestone of a ladder gives a badge and a title with the same name.
 * - "Up-only" ladders (counts that never go down) are kept forever.
 * - "Current" ladders (averages, ranks) are lost, title and badge, when the value drops
 *   below the milestone, and come back when it is reached again.
 * - Warning badges appear when a stat's average falls below 10/20 (after 5 reviews)
 *   and clear when it climbs back to 12/20. They always show and can't be hidden.
 * A member showcases 1 title (under the name) and up to 5 badges (next to the level).
 *
 * Counters live in user meta "quest_count_{key}". Later steps (quests, posts, follows…)
 * raise them with Quest_Badges::bump() or Quest_Badges::set_max().
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Badges {

	const SHOWCASE_MAX   = 5;
	const WARN_BELOW     = 10.0;
	const WARN_CLEAR     = 12.0;
	const WARN_MIN       = 5;
	const STAT_MIN_COUNT = 3;

	public static function init(): void {
		add_action( 'quest_rank_changed', array( __CLASS__, 'on_rank_changed' ), 10, 4 );
		add_action( 'quest_daily', array( __CLASS__, 'daily' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_badges_sample', array( __CLASS__, 'admin_sample' ) );
	}

	public static function install(): void {
		if ( ! wp_next_scheduled( 'quest_daily' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 00:05' ), 'daily', 'quest_daily' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Catalog                                                             */
	/* ------------------------------------------------------------------ */

	/** Group headings, in the order the Stats tab shows them. */
	public static function groups(): array {
		return array(
			'coop'    => __( 'Co-op work', 'quest-core' ),
			'ratings' => __( 'Ratings', 'quest-core' ),
			'ranks'   => __( 'Ranks and levels', 'quest-core' ),
			'social'  => __( 'Solo quests and social', 'quest-core' ),
			'company' => __( 'Company', 'quest-core' ),
			'leaderboards' => __( 'Leaderboards', 'quest-core' ),
			'special' => __( 'Special', 'quest-core' ),
		);
	}

	/**
	 * Every ladder. Each step is array( threshold, name ). "how" has %s for the threshold,
	 * or "reqs" gives a requirement line per step.
	 */
	public static function ladders(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		// The leaderboard badges need the category list; don't keep a list made before it exists.
		$keep = taxonomy_exists( Quest_Specialties::TAXONOMY );
		$c = 'creator';
		$l = array();

		// Co-op work.
		$l['coop']        = array( $c, 'coop', '🗡️', __( 'Co-op quests completed', 'quest-core' ), 'meta:coop_done', false, __( 'Complete %s Co-op quests', 'quest-core' ), array( 1 => 'Rookie', 5 => 'Hired Hand', 10 => 'Mercenary', 25 => 'Contractor', 50 => 'Specialist', 100 => 'Centurion', 250 => 'Elite Agent', 500 => 'Warlord', 1000 => 'Living Legend' ) );
		$l['perfect']     = array( $c, 'coop', '🏵️', __( 'Perfect quests', 'quest-core' ), 'meta:perfect_quests', false, __( '%s Co-op quests with every stat at 20/20', 'quest-core' ), array( 1 => 'Spotless', 5 => 'Immaculate', 10 => 'Perfectionist', 25 => 'The Untouchable', 50 => 'Flawless' ) );
		$l['streak90']    = array( $c, 'coop', '🔥', __( 'Perfect streak', 'quest-core' ), 'meta:best_streak90', false, __( '%s Co-op quests in a row with Overall 90/100 or more', 'quest-core' ), array( 3 => 'Hot Hand', 5 => 'On Fire', 10 => 'Unstoppable', 20 => 'Godlike' ) );
		$l['five_star']   = array( $c, 'coop', '🌟', __( 'Every quest 5 stars', 'quest-core' ), 'overall:95', true, __( 'Keep Overall at 95/100 or more over %s Co-op quests', 'quest-core' ), array( 5 => 'Five Star', 10 => 'Mr 5 Stars', 25 => 'Star Collector', 50 => 'Constellation' ) );
		$l['on_time']     = array( $c, 'coop', '⏰', __( 'On-time deliveries', 'quest-core' ), 'meta:on_time', false, __( 'Deliver %s Co-op quests by the deadline', 'quest-core' ), array( 5 => 'Punctual', 10 => 'Reliable', 25 => 'Clockwork', 50 => 'Timekeeper', 100 => 'Swiss Watch' ) );
		$l['early']       = array( $c, 'coop', '🐦', __( 'Early deliveries', 'quest-core' ), 'meta:early', false, __( 'Deliver %s quests at least 1 day early', 'quest-core' ), array( 3 => 'Early Bird', 10 => 'Ahead of Time', 25 => 'Time Bender', 50 => 'Time Traveler' ) );
		$l['repeat']      = array( $c, 'coop', '🔁', __( 'Repeat clients', 'quest-core' ), 'meta:repeat_clients', false, __( '%s companies hire you again', 'quest-core' ), array( 1 => 'Welcome Back', 3 => 'Trusted', 5 => 'Go-To', 10 => 'Right Hand' ) );
		$l['companies']   = array( $c, 'coop', '🤝', __( 'Companies worked with', 'quest-core' ), 'meta:companies', false, __( 'Complete quests with %s different companies', 'quest-core' ), array( 5 => 'Networker', 10 => 'Diplomat', 25 => 'Ambassador', 50 => 'Guild Favorite' ) );
		$l['snipes']      = array( $c, 'coop', '🎯', __( 'Snipes won', 'quest-core' ), 'meta:snipes', false, __( 'Win %s open quest roles with a snipe', 'quest-core' ), array( 1 => 'Lucky Shot', 5 => 'Sharpshooter', 10 => 'Marksman', 25 => 'Hawkeye', 50 => 'Deadeye' ) );
		$l['deals']       = array( $c, 'coop', '💱', __( 'Deals after a counter-offer', 'quest-core' ), 'meta:deals', false, __( 'Close %s deals after a counter-offer', 'quest-core' ), array( 1 => 'Haggler', 5 => 'Negotiator', 10 => 'Dealmaker', 25 => 'Wolf of Quest Street' ) );
		$l['pitches']     = array( $c, 'coop', '💡', __( 'Pitches accepted', 'quest-core' ), 'meta:pitches', false, __( '%s of your pitches become quests', 'quest-core' ), array( 1 => 'Idea Spark', 3 => 'Visionary', 10 => 'Mastermind', 25 => 'Think Tank' ) );
		$l['big']         = array( $c, 'coop', '🐉', __( 'Big quests', 'quest-core' ), 'meta:big_quests', false, __( 'Complete %s Large or Epic Co-op quests', 'quest-core' ), array( 1 => 'Giant Slayer', 5 => 'Dragon Slayer', 10 => 'Titan' ) );
		$l['versatility'] = array( $c, 'coop', '🧰', __( 'Versatility', 'quest-core' ), 'meta:specialties_used', false, __( 'Complete quests in %s different specialties', 'quest-core' ), array( 3 => 'Multi-talent', 5 => 'Jack of All Trades', 8 => 'Swiss Army Knife', 12 => 'Renaissance' ) );

		// Ratings: stat titles (Good / Great / Perfect) and stat mastery.
		$stat_icons = array(
			'creator' => array( 'quality' => '✨', 'communication' => '💬', 'speed' => '⚡', 'creativity' => '🎨', 'adaptability' => '🦎', 'professionalism' => '🎖️' ),
			'company' => array( 'clear_brief' => '📋', 'communication' => '📞', 'fair_feedback' => '⚖️', 'deadlines' => '📆' ),
		);
		$stat_names = array(
			'creator' => array(
				'quality'         => array( 'Clean Cut', 'Polished', 'Mr Clean' ),
				'communication'   => array( 'Communicator', 'Smooth Talker', 'Telepathic' ),
				'speed'           => array( 'Fast', 'Lightning', 'Speed Demon' ),
				'creativity'      => array( 'Creative', 'Artist', 'Picasso' ),
				'adaptability'    => array( 'Adaptable', 'Shapeshifter', 'Tardigrade' ),
				'professionalism' => array( 'Professional', 'Disciplined', 'Sergeant' ),
			),
			'company' => array(
				'clear_brief'   => array( 'Clear Brief', 'Crystal Clear', 'Blueprint' ),
				'communication' => array( 'Responsive', 'Open Line', 'Always There' ),
				'fair_feedback' => array( 'Fair Player', 'Just', 'Golden Scale' ),
				'deadlines'     => array( 'Realistic', 'Planner', 'Time Lord' ),
			),
		);
		$mastery_icons = array( 'quality' => '🔍', 'communication' => '📣', 'speed' => '🏎️', 'creativity' => '🖌️', 'adaptability' => '🧩', 'professionalism' => '💼' );
		foreach ( $stat_names as $role => $stats ) {
			$labels = Quest_Rewards::stat_keys( $role );
			foreach ( $stats as $key => $names ) {
				/* translators: %s: stat name */
				$l[ 'stat_' . $role . '_' . $key ] = array( $role, 'ratings', $stat_icons[ $role ][ $key ], sprintf( __( '%s average', 'quest-core' ), $labels[ $key ] ), 'stat:' . $key, true, '', array( 16 => $names[0], 18 => $names[1], 20 => $names[2] ), array(
					/* translators: %s: stat name */
					sprintf( __( 'Average 16/20 or more in %s', 'quest-core' ), $labels[ $key ] ),
					/* translators: %s: stat name */
					sprintf( __( 'Average 18/20 or more in %s', 'quest-core' ), $labels[ $key ] ),
					/* translators: %s: stat name */
					sprintf( __( 'A perfect 20/20 average in %s', 'quest-core' ), $labels[ $key ] ),
				) );
				if ( 'creator' === $role ) {
					$name = $labels[ $key ];
					/* translators: %s: stat name */
					$l[ 'mastery_' . $key ] = array( $c, 'ratings', $mastery_icons[ $key ], sprintf( __( '%s mastery', 'quest-core' ), $name ), 'mastery:' . $key, true, sprintf( __( 'Average 18/20 or more in %s over %%s reviews', 'quest-core' ), $name ), array( 5 => "$name Adept", 15 => "$name Expert", 30 => "$name Master" ) ); // phpcs:ignore WordPress.WP.I18n
				}
			}
		}

		// Ranks and levels.
		$ranks = Quest_Rewards::ranks();
		$reqs  = array();
		foreach ( array_slice( $ranks, 1 ) as $r ) {
			/* translators: %s: rank */
			$reqs[] = sprintf( __( 'Reach %s rank', 'quest-core' ), $r['label'] );
		}
		$l['rank']        = array( $c, 'ranks', '🏆', __( 'Rank reached', 'quest-core' ), 'rank', true, '', array( 1 => 'Bronze Climber', 2 => 'Silver Knight', 3 => 'Golden', 4 => 'Platinum Elite', 5 => 'Diamond Mind', 6 => 'The Master', 7 => 'Grandmaster' ), $reqs );
		$l['held_diamond'] = array( $c, 'ranks', '💠', __( 'Diamond held', 'quest-core' ), 'weeks:days_diamond', false, __( '%s weeks at Diamond or above', 'quest-core' ), array( 4 => 'Diamond Hands', 12 => 'Shining', 26 => 'Unbreakable', 52 => 'Eternal Diamond' ) );
		$l['held_master']  = array( $c, 'ranks', '🔱', __( 'Master held', 'quest-core' ), 'weeks:days_master', false, __( '%s weeks at Master or above', 'quest-core' ), array( 4 => 'Seated Master', 12 => 'Master’s Throne', 26 => 'Old Master', 52 => 'Eternal Master' ) );
		$l['held_gm']      = array( $c, 'ranks', '👑', __( 'Grandmaster held', 'quest-core' ), 'weeks:days_grandmaster', false, __( '%s weeks at Grandmaster', 'quest-core' ), array( 4 => 'The Crown', 12 => 'Reigning', 26 => 'Dynasty', 52 => 'Immortal' ) );
		$l['comeback']     = array( $c, 'ranks', '🪃', __( 'Comeback', 'quest-core' ), 'meta:comebacks', false, __( 'Get promoted again after a demotion %s times', 'quest-core' ), array( 1 => 'Comeback Kid', 3 => 'Phoenix', 5 => 'Resilient', 10 => 'Never Say Die' ) );
		$l['level']        = array( $c, 'ranks', '🪜', __( 'Level reached', 'quest-core' ), 'level', false, __( 'Reach level %s', 'quest-core' ), array( 5 => 'Novice', 10 => 'Adept', 20 => 'Seasoned', 30 => 'Expert', 40 => 'Elite', 50 => 'Ascended', 75 => 'Mythic', 100 => 'Transcendent' ) );
		$l['xp']           = array( $c, 'ranks', '🔋', __( 'Total XP', 'quest-core' ), 'xp', false, __( 'Earn %s XP', 'quest-core' ), array( 10000 => 'Grinder', 50000 => 'XP Hunter', 100000 => 'XP Hoarder', 500000 => 'Overflowing' ) );

		// Solo quests and social.
		$l['solo']      = array( $c, 'social', '📜', __( 'Solo quests posted', 'quest-core' ), 'meta:solo_posts', false, __( 'Post %s Solo quests', 'quest-core' ), array( 1 => 'First Post', 10 => 'Content Maker', 25 => 'Storyteller', 50 => 'Prolific', 100 => 'Machine' ) );
		$l['likes']     = array( $c, 'social', '❤️', __( 'Likes received', 'quest-core' ), 'meta:likes', false, __( 'Get %s likes in total', 'quest-core' ), array( 50 => 'Liked', 100 => 'Popular', 250 => 'Crowd Pleaser', 500 => 'Fan Favourite', 1000 => 'Icon', 5000 => 'Superstar' ) );
		$l['best_post'] = array( $c, 'social', '🚀', __( 'Most liked post', 'quest-core' ), 'meta:best_post_likes', false, __( 'Get %s likes on one Solo post', 'quest-core' ), array( 25 => 'Hit', 100 => 'Trending', 500 => 'Viral', 1000 => 'Masterpiece' ) );
		$l['comments']  = array( $c, 'social', '🗨️', __( 'Comments received', 'quest-core' ), 'meta:comments', false, __( 'Get %s comments on your posts', 'quest-core' ), array( 25 => 'Conversation Starter', 100 => 'Talk of the Town', 500 => 'Debate Club', 1000 => 'Town Square' ) );
		$l['saves']     = array( $c, 'social', '🔖', __( 'Saves received', 'quest-core' ), 'meta:saves', false, __( 'Your posts saved %s times', 'quest-core' ), array( 10 => 'Bookmarked', 50 => 'Reference', 250 => 'Must-Save', 1000 => 'Treasure' ) );
		$l['shares']    = array( $c, 'social', '📤', __( 'Shares received', 'quest-core' ), 'meta:shares', false, __( 'Your posts shared %s times', 'quest-core' ), array( 10 => 'Spreading', 50 => 'Word of Mouth', 250 => 'Echo', 1000 => 'Wildfire' ) );
		$l['solo_rev']  = array( $c, 'social', '📝', __( 'Solo reviews received', 'quest-core' ), 'meta:solo_reviews', false, __( 'Get %s reviews on your Solo quests', 'quest-core' ), array( 10 => 'Reviewed', 50 => 'Critiqued', 100 => 'Acclaimed', 250 => 'Celebrated' ) );
		$l['followers'] = array( $c, 'social', '👥', __( 'Followers', 'quest-core' ), 'meta:followers', false, __( 'Reach %s followers', 'quest-core' ), array( 10 => 'Noticed', 50 => 'Rising', 100 => 'Known', 500 => 'Star', 1000 => 'Celebrity', 5000 => 'Legend of Quest' ) );
		$l['given']     = array( $c, 'social', '🧐', __( 'Reviews given', 'quest-core' ), 'meta:reviews_given', false, __( 'Write %s fair reviews on others’ Solo quests', 'quest-core' ), array( 10 => 'Critic', 50 => 'Mentor', 100 => 'Judge', 250 => 'Sage' ) );
		$l['active']    = array( $c, 'social', '📅', __( 'Active streak', 'quest-core' ), 'meta:best_active_streak', false, __( 'Be active %s days in a row', 'quest-core' ), array( 7 => 'Week Warrior', 30 => 'Habit Builder', 100 => 'Unbroken', 365 => 'Year of Fire' ) );
		$l['ugc']       = array( $c, 'social', '📱', __( 'Verified UGC audience', 'quest-core' ), 'meta:ugc_audience', true, __( 'Verified audience of %s', 'quest-core' ), array( 10000 => 'Micro Creator', 50000 => 'Crowd Mover', 100000 => 'Influencer', 500000 => 'Megaphone', 1000000 => 'Million Club' ) );
		$l['age']       = array( $c, 'social', '🎂', __( 'Time on Quest', 'quest-core' ), 'years', false, __( '%s years on Quest', 'quest-core' ), array( 1 => 'One Year In', 2 => 'Loyal', 3 => 'Old Guard', 5 => 'Elder' ) );

		// Companies.
		$k = 'company';
		$l['c_posted']  = array( $k, 'company', '📯', __( 'Co-op quests posted', 'quest-core' ), 'meta:coop_posted', false, __( 'Post %s Co-op quests', 'quest-core' ), array( 1 => 'Quest Giver', 10 => 'Patron', 25 => 'Guild Board', 50 => 'Quest Hub', 100 => 'Grand Guild' ) );
		$l['c_done']    = array( $k, 'company', '🏢', __( 'Co-op quests completed', 'quest-core' ), 'meta:coop_done', false, __( 'Finish and pay %s Co-op quests', 'quest-core' ), array( 1 => 'First Deal', 10 => 'Proven Client', 25 => 'Trusted Client', 50 => 'Powerhouse', 100 => 'Empire' ) );
		$l['c_hired']   = array( $k, 'company', '🧲', __( 'Creators hired', 'quest-core' ), 'meta:creators_hired', false, __( 'Work with %s different creators', 'quest-core' ), array( 5 => 'Recruiter', 25 => 'Talent Scout', 50 => 'Team Builder', 100 => 'Army Builder' ) );
		$l['c_fair']    = array( $k, 'company', '🛡️', __( 'Fair client', 'quest-core' ), 'overall:90', true, __( 'Keep Overall at 90/100 or more from creators over %s quests', 'quest-core' ), array( 5 => 'Fair Client', 15 => 'Dream Client', 30 => 'Creator’s Choice' ) );
		$l['c_fast']    = array( $k, 'company', '✅', __( 'Fast approval', 'quest-core' ), 'meta:fast_approvals', false, __( 'Approve work within 48 hours %s times', 'quest-core' ), array( 5 => 'Quick Approver', 25 => 'Swift Hand', 50 => 'Instant Pay' ) );
		$l['c_repeat']  = array( $k, 'company', '🏠', __( 'Repeat hiring', 'quest-core' ), 'meta:repeat_hires', false, __( 'Hire %s creators 3 times or more', 'quest-core' ), array( 1 => 'Loyal Client', 5 => 'Family', 10 => 'House of Talent' ) );
		$l['c_open']    = array( $k, 'company', '🪧', __( 'Open quests', 'quest-core' ), 'meta:open_quests', false, __( 'Post %s open quests for sniping', 'quest-core' ), array( 1 => 'Bounty Poster', 10 => 'Bounty Board', 25 => 'Bounty Lord' ) );

		// Special one-time badges.
		$a = 'all';
		$l['sp_founding'] = array( $a, 'special', '🌱', __( 'Early Adopter', 'quest-core' ), 'early', false, '', array( 1 => 'Founding Member' ), array( __( 'Joined before the public launch', 'quest-core' ) ) );
		$l['sp_beta']     = array( $a, 'special', '🏛️', __( 'Beta tester', 'quest-core' ), 'flag:beta', false, '', array( 1 => 'Pillar' ), array( __( 'Took part in the beta', 'quest-core' ) ) );
		$l['sp_first']    = array( $c, 'special', '🥾', __( 'First Co-op quest', 'quest-core' ), 'meta:coop_done', false, '', array( 1 => 'Trailblazer' ), array( __( 'Complete your first Co-op quest', 'quest-core' ) ) );
		$l['sp_snipe']    = array( $c, 'special', '🔭', __( 'First snipe', 'quest-core' ), 'meta:snipes', false, '', array( 1 => 'AWP' ), array( __( 'Win your first snipe', 'quest-core' ) ) );
		$l['sp_perfect']  = array( $c, 'special', '💯', __( 'First perfect quest', 'quest-core' ), 'meta:perfect_quests', false, '', array( 1 => 'Mr Perfect' ), array( __( 'Score 20/20 in every stat on a Co-op quest', 'quest-core' ) ) );
		$l['sp_top10']    = array( $c, 'special', '🔟', __( 'Monthly top 10', 'quest-core' ), 'flag:top_ten', false, '', array( 1 => 'Top Ten' ), array( __( 'Finish a month in the top 10 of a leaderboard', 'quest-core' ) ) );
		$l['sp_number1']  = array( $c, 'special', '🪨', __( 'Specialty number 1', 'quest-core' ), 'flag:specialty_first', false, '', array( 1 => 'Rock Solid' ), array( __( 'Number 1 in a specialty leaderboard for a month', 'quest-core' ) ) );
		$l['sp_firstgm']  = array( $c, 'special', '🐲', __( 'First Grandmaster', 'quest-core' ), 'flag:first_gm', false, '', array( 1 => 'First of Legends' ), array( __( 'First Grandmaster in a specialty', 'quest-core' ) ) );
		$l['sp_guild']    = array( $k, 'special', '🏰', __( 'First Co-op quest posted', 'quest-core' ), 'meta:coop_posted', false, '', array( 1 => 'Guild Founder' ), array( __( 'Post your first Co-op quest', 'quest-core' ) ) );

		// Leaderboards (Quest_Leaderboards): number 1 overall, and number 1 in each main category.
		// Held only while the member is number 1 (the flags follow the boards), so they drop like ranks.
		// The 10th field sets the art: its own icon and a fixed rarity (overall Mythic, categories Legendary).
		$l['lb_overall'] = array( $c, 'leaderboards', '👑', __( 'Overall number 1', 'quest-core' ), 'flag:lb1_overall', true, '', array( 1 => 'The Paragon' ), array( __( 'Be number 1 on the Overall leaderboard', 'quest-core' ) ), array( 'art' => 'lb_overall', 'style' => 'mythic', 'hue' => 275 ) );
		if ( $keep && class_exists( 'Quest_Leaderboards' ) ) {
			foreach ( Quest_Leaderboards::categories() as $cat ) {
				$l[ 'lb_c' . $cat->term_id ] = array(
					$c, 'leaderboards', '🏆',
					/* translators: %s: category name */
					sprintf( __( '%s number 1', 'quest-core' ), $cat->name ),
					'flag:lb1_' . $cat->term_id, true, '',
					/* translators: %s: category name. A title, e.g. "Video Champion". */
					array( 1 => sprintf( __( '%s Champion', 'quest-core' ), $cat->name ) ),
					/* translators: %s: category name */
					array( sprintf( __( 'Be number 1 on the %s leaderboard', 'quest-core' ), $cat->name ) ),
					array( 'art' => 'lb_category', 'style' => 'legendary' ),
				);
			}
		}

		// Turn the compact rows into named arrays, with a colour of their own (golden angle spread).
		$cache = array();
		$i     = 0;
		foreach ( $l as $key => $row ) {
			$steps = array();
			foreach ( $row[7] as $min => $name ) {
				$steps[] = array( 'min' => $min, 'name' => $name );
			}
			$cache[ $key ] = array(
				'key'   => $key,
				'role'  => $row[0],
				'group' => $row[1],
				'icon'  => $row[2],
				'label' => $row[3],
				'src'   => $row[4],
				'drops' => $row[5],
				'how'   => $row[6],
				'steps' => $steps,
				'reqs'  => $row[8] ?? array(),
				'hue'   => (int) ( $row[9]['hue'] ?? round( fmod( 200 + $i * 137.508, 360 ) ) ),
				'art'   => $row[9]['art'] ?? $key,
				'style' => $row[9]['style'] ?? '',
			);
			$i++;
		}
		$all = $cache;
		if ( ! $keep ) {
			$cache = null;
		}
		return $all;
	}

	/** Ladders that apply to a role. */
	public static function ladders_for( string $role ): array {
		return array_filter( self::ladders(), fn( $l ) => 'all' === $l['role'] || $l['role'] === $role );
	}

	/** One badge (a step of a ladder) by its id "ladder:step". */
	public static function badge( string $id ): ?array {
		[ $key, $step ] = array_pad( explode( ':', $id, 2 ), 2, '0' );
		$ladder = self::ladders()[ $key ] ?? null;
		$step   = (int) $step;
		if ( ! $ladder || ! isset( $ladder['steps'][ $step ] ) ) {
			return null;
		}
		$n = count( $ladder['steps'] );
		return array(
			'id'     => $id,
			'ladder' => $key,
			'art'    => $ladder['art'],
			'name'   => $ladder['steps'][ $step ]['name'],
			'icon'   => $ladder['icon'],
			'hue'    => $ladder['hue'],
			'step'   => $step,
			'steps'  => $n,
			'drops'  => $ladder['drops'],
			'req'    => self::requirement( $ladder, $step ),
			'rarity' => Quest_Badge_Art::style_label( $step, $n, $ladder['style'] ),
			// Rarer first: Mythic 3, Legendary 2, Epic 1, tiers below by step.
			'weight' => ( $ladder['style'] ? array( 'mythic' => 3, 'legendary' => 2, 'epic' => 1 )[ $ladder['style'] ] ?? 0 : 3 - min( 3, $n - 1 - $step ) ) * 100 + $step,
		) + ( $ladder['style'] ? array( 'style' => $ladder['style'] ) : array() );
	}

	public static function requirement( array $ladder, int $step ): string {
		if ( ! empty( $ladder['reqs'][ $step ] ) ) {
			return $ladder['reqs'][ $step ];
		}
		return sprintf( $ladder['how'], number_format_i18n( $ladder['steps'][ $step ]['min'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Values and earning                                                  */
	/* ------------------------------------------------------------------ */

	public static function count( int $user_id, string $key ): int {
		return max( 0, (int) get_user_meta( $user_id, 'quest_count_' . $key, true ) );
	}

	/** Add to a counter, e.g. bump( $id, 'likes' ). */
	public static function bump( int $user_id, string $key, int $by = 1 ): int {
		$value = Quest_XP::for_member( $user_id, function () use ( $user_id, $key, $by ) {
			$value = self::count( $user_id, $key ) + $by;
			update_user_meta( $user_id, 'quest_count_' . $key, max( 0, $value ) );
			return $value;
		} );
		unset( self::$held_memo[ $user_id ] );
		return $value;
	}

	/** Keep the best value seen, e.g. the longest streak. */
	public static function set_max( int $user_id, string $key, int $value ): void {
		if ( $value > self::count( $user_id, $key ) ) {
			update_user_meta( $user_id, 'quest_count_' . $key, $value );
			unset( self::$held_memo[ $user_id ] );
		}
	}

	/** Set a counter to an exact value that can go down, e.g. a verified audience. */
	public static function set_count( int $user_id, string $key, int $value ): void {
		update_user_meta( $user_id, 'quest_count_' . $key, max( 0, $value ) );
		unset( self::$held_memo[ $user_id ] );
	}

	/** One-time flags such as beta tester: flag( $id, 'beta' ). */
	public static function flag( int $user_id, string $key, bool $on = true ): void {
		$on ? update_user_meta( $user_id, 'quest_flag_' . $key, 1 ) : delete_user_meta( $user_id, 'quest_flag_' . $key );
		unset( self::$held_memo[ $user_id ] );
	}

	/** The number a ladder's thresholds are compared with. */
	public static function value( int $user_id, array $ladder, string $role ): float {
		[ $type, $arg ] = array_pad( explode( ':', $ladder['src'], 2 ), 2, '' );
		switch ( $type ) {
			case 'meta':
				return self::count( $user_id, $arg );
			case 'weeks':
				return intdiv( self::count( $user_id, $arg ), 7 );
			case 'flag':
				return (int) (bool) get_user_meta( $user_id, 'quest_flag_' . $arg, true );
			case 'level':
				return Quest_Rewards::level_from_xp( Quest_Rewards::xp( $user_id ) );
			case 'xp':
				return Quest_Rewards::xp( $user_id );
			case 'rank':
				return (int) array_search( Quest_Rewards::rank( $user_id ), array_keys( Quest_Rewards::ranks() ), true );
			case 'years':
				$user = get_userdata( $user_id );
				return $user ? floor( ( time() - strtotime( $user->user_registered ) ) / YEAR_IN_SECONDS ) : 0;
			case 'early':
				$user = get_userdata( $user_id );
				return $user && strtotime( $user->user_registered ) < strtotime( (string) get_option( 'quest_launch_date', '2027-06-01' ) ) ? 1 : 0;
			case 'stat':
				$s = Quest_Rewards::stats( $user_id, $role )[ $arg ] ?? null;
				return $s && $s['count'] >= self::STAT_MIN_COUNT ? $s['avg'] : 0;
			case 'mastery':
				$s = Quest_Rewards::stats( $user_id, $role )[ $arg ] ?? null;
				return $s && $s['avg'] >= 18 ? $s['count'] : 0;
			case 'overall':
				$overall = Quest_Rewards::overall( Quest_Rewards::stats( $user_id, $role ) );
				return null !== $overall && $overall >= (int) $arg ? self::count( $user_id, 'coop_done' ) : 0;
		}
		return 0;
	}

	/**
	 * Badge ids a member holds right now, rarest first.
	 * Up-only counters never go down, so their badges stay; "current" ladders follow the value.
	 */
	/** @var array<int, string[]> held() results for this request; cleared when counters change. */
	private static $held_memo = array();

	/** Drop the remembered badge list, so held() looks again (coins check after changes). */
	public static function forget( int $user_id ): void {
		unset( self::$held_memo[ $user_id ] );
	}

	public static function held( int $user_id ): array {
		$memo = &self::$held_memo;
		if ( isset( $memo[ $user_id ] ) ) {
			return $memo[ $user_id ];
		}
		$role = Quest_Accounts::role_of( $user_id );
		if ( ! in_array( $role, array( 'creator', 'company' ), true ) ) {
			return $memo[ $user_id ] = array();
		}
		$out = array();
		foreach ( self::ladders_for( $role ) as $key => $ladder ) {
			$value = self::value( $user_id, $ladder, $role );
			foreach ( $ladder['steps'] as $i => $step ) {
				if ( $value >= $step['min'] ) {
					$out[] = "$key:$i";
				}
			}
		}
		usort( $out, fn( $a, $b ) => self::badge( $b )['weight'] <=> self::badge( $a )['weight'] );
		return $memo[ $user_id ] = $out;
	}

	/* ------------------------------------------------------------------ */
	/* Warning badges                                                      */
	/* ------------------------------------------------------------------ */

	public static function warning_names( string $role ): array {
		return 'company' === $role
			? array( 'clear_brief' => 'Vague Briefs', 'communication' => 'Ghosting', 'fair_feedback' => 'Harsh Critic', 'deadlines' => 'Rush Job' )
			: array( 'quality' => 'Needs Polish', 'communication' => 'Hard to Reach', 'speed' => 'Slowpoke', 'creativity' => 'Needs Inspiration', 'adaptability' => 'Rigid', 'professionalism' => 'Unreliable' );
	}

	/**
	 * Weak stats right now: appear below 10/20 (after 5 reviews), clear at 12/20.
	 * The gap is remembered so the badge doesn't flicker on and off.
	 * @return array<string, array{name:string, stat:string, avg:float, icon:string}>
	 */
	public static function warnings( int $user_id ): array {
		$role = Quest_Accounts::role_of( $user_id );
		if ( ! in_array( $role, array( 'creator', 'company' ), true ) ) {
			return array();
		}
		$flags   = get_user_meta( $user_id, 'quest_warnings', true );
		$flags   = is_array( $flags ) ? $flags : array();
		$before  = $flags;
		$names   = self::warning_names( $role );
		$out     = array();
		foreach ( Quest_Rewards::stats( $user_id, $role ) as $key => $s ) {
			if ( ! isset( $names[ $key ] ) ) {
				continue;
			}
			$on = ! empty( $flags[ $key ] );
			if ( $on && ( $s['avg'] >= self::WARN_CLEAR || $s['count'] < self::WARN_MIN ) ) {
				$on = false;
			} elseif ( ! $on && $s['count'] >= self::WARN_MIN && $s['avg'] < self::WARN_BELOW ) {
				$on = true;
			}
			if ( $on ) {
				$flags[ $key ] = 1;
				$out[ $key ]   = array( 'name' => $names[ $key ], 'stat' => $s['label'], 'avg' => $s['avg'], 'icon' => '⚠️' );
			} else {
				unset( $flags[ $key ] );
			}
		}
		if ( $flags !== $before ) {
			update_user_meta( $user_id, 'quest_warnings', $flags );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Showcase                                                            */
	/* ------------------------------------------------------------------ */

	/** Badges shown next to the level: the member's picks that they still hold, else their rarest. */
	public static function showcase_badges( int $user_id ): array {
		$held   = self::held( $user_id );
		$picked = get_user_meta( $user_id, 'quest_showcase_badges', true );
		if ( is_array( $picked ) && $picked ) {
			$still = array_values( array_intersect( $picked, $held ) );
			if ( $still ) {
				return array_slice( $still, 0, self::SHOWCASE_MAX );
			}
		}
		return array_slice( $held, 0, self::SHOWCASE_MAX );
	}

	/** Badge id of the showcased title, or '' when none is held. */
	public static function showcase_title_id( int $user_id ): string {
		$held   = self::held( $user_id );
		$picked = (string) get_user_meta( $user_id, 'quest_showcase_title', true );
		if ( $picked && in_array( $picked, $held, true ) ) {
			return $picked;
		}
		return $held[0] ?? '';
	}

	/** The title under the name. */
	public static function display_title( int $user_id ): string {
		$role = Quest_Accounts::role_of( $user_id );
		if ( 'explorer' === $role ) {
			return __( 'Explorer', 'quest-core' );
		}
		$id = self::showcase_title_id( $user_id );
		if ( $id ) {
			return self::badge( $id )['name'];
		}
		return 'company' === $role ? __( 'New Guild', 'quest-core' ) : __( 'Newcomer', 'quest-core' );
	}

	/**
	 * Hover card for a title, the same card the badges use (main.js shows [data-tip-name] on .q-btip and .q-ttip).
	 * Returns attributes to put on the element that shows the title; add the class q-ttip to it.
	 * $id is the badge id the title comes from, '' for the default titles (Newcomer, New Guild, Explorer).
	 */
	public static function title_tip( string $id, string $role = '' ): string {
		$b = $id ? self::badge( $id ) : null;
		if ( $b ) {
			$ladder = self::ladders()[ $b['ladder'] ] ?? array();
			/* translators: %s: what the member did to earn the title */
			$how = rtrim( sprintf( __( 'Earned by: %s', 'quest-core' ), $b['req'] ), '.' ) . '. '
				. ( $b['drops']
					? __( 'Lost if this stops being true, and won back when it is true again.', 'quest-core' )
					/* translators: %s: badge ladder name */
					: sprintf( __( 'Kept for good. Comes with a badge from the “%s” set.', 'quest-core' ), $ladder['label'] ?? '' ) );
			/* translators: %s: rarity, e.g. Gold tier or Mythic */
			$kind = sprintf( __( '%s title', 'quest-core' ), $b['rarity'] );
			$name = $b['name'];
		} elseif ( 'explorer' === $role ) {
			$name = __( 'Explorer', 'quest-core' );
			$kind = __( 'Account type', 'quest-core' );
			$how  = __( 'Explorers browse Quest, follow people and review Solo quests. They don’t earn titles.', 'quest-core' );
		} else {
			$name = 'company' === $role ? __( 'New Guild', 'quest-core' ) : __( 'Newcomer', 'quest-core' );
			$kind = __( 'Starting title', 'quest-core' );
			$how  = __( 'Every new account starts with this title. Each badge earned unlocks a title of the same name to show here instead.', 'quest-core' );
		}
		return sprintf(
			' tabindex="0" data-tip-name="%1$s" data-tip-kind="%2$s" data-tip="%3$s" aria-label="%4$s"',
			esc_attr( $name ),
			esc_attr( $kind ),
			esc_attr( $how ),
			esc_attr( $name . ' (' . $kind . '). ' . $how )
		);
	}

	/**
	 * Colour tier of a title, from how hard its step is: iron, bronze, silver, gold, platinum, diamond,
	 * then epic, legendary, mythic for the top 3 steps of a ladder. Default titles are 'plain'.
	 */
	public static function title_tier( string $id ): string {
		$b = $id ? self::badge( $id ) : null;
		if ( ! $b ) {
			return 'plain';
		}
		$style = $b['style'] ?? Quest_Badge_Art::style_for( (int) $b['step'], (int) $b['steps'] );
		return 'tier' === $style ? strtolower( Quest_Badge_Art::TIER_NAMES[ min( (int) $b['step'], 5 ) ] ) : $style;
	}

	/** Save the picker: 1 title and up to 5 badges, only from what the member holds. */
	public static function save_showcase( int $user_id, string $title, array $badges ): void {
		$held   = self::held( $user_id );
		$title  = in_array( $title, $held, true ) ? $title : '';
		$badges = array_slice( array_values( array_intersect( array_unique( $badges ), $held ) ), 0, self::SHOWCASE_MAX );
		$title ? update_user_meta( $user_id, 'quest_showcase_title', $title ) : delete_user_meta( $user_id, 'quest_showcase_title' );
		$badges ? update_user_meta( $user_id, 'quest_showcase_badges', $badges ) : delete_user_meta( $user_id, 'quest_showcase_badges' );
	}

	/** SVG for a badge id at a size. */
	public static function art( string $id, int $size = 64, ?bool $earned = true ): string {
		$b = self::badge( $id );
		if ( ! $b ) {
			return '';
		}
		/* translators: %s: what the member did to earn the badge */
		$how = sprintf( $earned ? __( 'Earned by: %s', 'quest-core' ) : __( 'To earn: %s', 'quest-core' ), $b['req'] );
		return self::tip( Quest_Badge_Art::svg( false === $earned ? $b + array( 'locked' => true ) : $b, $size ), $b['name'], $how, $b['rarity'] );
	}

	public static function warning_art( array $w, int $size = 64 ): string {
		/* translators: 1: stat, 2: average */
		$why = isset( $w['avg'] )
			? sprintf( __( 'Shows because the %1$s average is %2$s/20. It goes away at 12/20.', 'quest-core' ), $w['stat'] ?? '', number_format_i18n( (float) $w['avg'], 1 ) )
			/* translators: %s: stat name */
			: sprintf( __( 'Shows because the %s average is low. It goes away when it improves.', 'quest-core' ), $w['stat'] ?? '' );
		return self::tip( Quest_Badge_Art::svg( array( 'icon' => '⚠️', 'style' => 'warning', 'name' => $w['name'] ), $size ), $w['name'], $why, __( 'Warning', 'quest-core' ) );
	}

	/** Wraps badge art so hovering or focusing it shows its name and how it is earned (see main.js). */
	private static function tip( string $svg, string $name, string $how, string $kind ): string {
		return sprintf(
			'<span class="q-btip" tabindex="0" role="img" aria-label="%5$s" data-tip-name="%1$s" data-tip="%2$s" data-tip-kind="%3$s">%4$s</span>',
			esc_attr( $name ),
			esc_attr( $how ),
			esc_attr( $kind ),
			$svg,
			esc_attr( $name . ' (' . $kind . '). ' . $how )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Rank-based counters                                                 */
	/* ------------------------------------------------------------------ */

	/** A promotion after a demotion counts as a comeback. */
	public static function on_rank_changed( int $user_id, string $old, string $new, int $move ): void {
		if ( $move < 0 ) {
			update_user_meta( $user_id, 'quest_was_demoted', 1 );
		} elseif ( $move > 0 && get_user_meta( $user_id, 'quest_was_demoted', true ) ) {
			delete_user_meta( $user_id, 'quest_was_demoted' );
			self::bump( $user_id, 'comebacks' );
		}
	}

	/** Once a day: count days spent at Diamond, Master and Grandmaster or above. */
	public static function daily(): void {
		$ranks = Quest_Rewards::ranks();
		$users = get_users(
			array(
				'role'       => 'creator',
				'fields'     => 'ID',
				'meta_query' => array( array( 'key' => 'quest_rank_points', 'value' => $ranks['diamond']['min'], 'compare' => '>=', 'type' => 'NUMERIC' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $users as $id ) {
			$points = Quest_Rewards::rank_points( (int) $id );
			self::bump( (int) $id, 'days_diamond' );
			if ( $points >= $ranks['master']['min'] ) {
				self::bump( (int) $id, 'days_master' );
			}
			if ( $points >= $ranks['grandmaster']['min'] ) {
				self::bump( (int) $id, 'days_grandmaster' );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Admin: gallery of every badge + sample progress for testing         */
	/* ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Badges', 'quest-core' ), __( 'Quest Badges', 'quest-core' ), 'manage_options', 'quest-badges', array( __CLASS__, 'admin_page' ), 'dashicons-awards', 59 );
	}

	/** Counters the sample tool fills in. */
	private static function sample_counts(): array {
		return array(
			'coop_done' => 60, 'perfect_quests' => 12, 'best_streak90' => 6, 'on_time' => 30, 'early' => 11, 'repeat_clients' => 4,
			'companies' => 12, 'snipes' => 7, 'deals' => 5, 'pitches' => 3, 'big_quests' => 5, 'specialties_used' => 5, 'comebacks' => 1,
			'days_diamond' => 100, 'days_master' => 30, 'days_grandmaster' => 0, 'solo_posts' => 26, 'likes' => 1200, 'best_post_likes' => 140,
			'comments' => 130, 'saves' => 60, 'shares' => 12, 'solo_reviews' => 55, 'followers' => 120, 'reviews_given' => 14, 'best_active_streak' => 35,
			'coop_posted' => 12, 'creators_hired' => 26, 'fast_approvals' => 6, 'repeat_hires' => 1, 'open_quests' => 2,
		);
	}

	public static function admin_sample(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quest-core' ) );
		}
		check_admin_referer( 'quest_badges_sample' );
		$user_id = absint( $_POST['user_id'] ?? 0 );
		$reset   = ! empty( $_POST['reset'] );
		$max     = ! empty( $_POST['max'] );
		if ( $user_id && ! $reset && ! in_array( Quest_Accounts::role_of( $user_id ), array( 'creator', 'company' ), true ) ) {
			// Test accounts such as the site admin get the Creator role added (their admin role stays).
			$user = get_userdata( $user_id );
			if ( $user ) {
				$user->add_role( Quest_Roles::CREATOR );
				update_user_meta( $user_id, Quest_Accounts::META_ONBOARDED, 1 );
			}
		}
		if ( $user_id ) {
			$old_level = Quest_Profiles::level( $user_id );
			foreach ( array_keys( self::sample_counts() ) as $k ) {
				delete_user_meta( $user_id, 'quest_count_' . $k );
			}
			foreach ( self::ladders() as $ladder ) {
				[ $type, $arg ] = array_pad( explode( ':', $ladder['src'], 2 ), 2, '' );
				if ( in_array( $type, array( 'meta', 'weeks' ), true ) ) {
					delete_user_meta( $user_id, 'quest_count_' . $arg );
				} elseif ( 'flag' === $type ) {
					delete_user_meta( $user_id, 'quest_flag_' . $arg );
				}
			}
			foreach ( array( 'quest_xp', 'quest_rank_points', 'quest_stats', 'quest_warnings', 'quest_showcase_title', 'quest_showcase_badges', 'quest_flag_beta', 'quest_sample_quests', 'quest_sample_review', 'quest_sample_manage', 'quest_sample_feed' ) as $k ) {
				delete_user_meta( $user_id, $k );
			}
			if ( $max ) {
				self::max_out( $user_id );
			} elseif ( ! $reset ) {
				foreach ( self::sample_counts() as $k => $v ) {
					update_user_meta( $user_id, 'quest_count_' . $k, $v );
				}
				$role  = Quest_Accounts::role_of( $user_id );
				$stats = array();
				$demo  = 'company' === $role
					? array( 'clear_brief' => 19.2, 'communication' => 16.5, 'fair_feedback' => 20, 'deadlines' => 9.1 )
					: array( 'quality' => 20, 'communication' => 18.4, 'speed' => 8.6, 'creativity' => 16.9, 'adaptability' => 17.5, 'professionalism' => 19.1 );
				foreach ( $demo as $k => $avg ) {
					$stats[ $k ] = array( 'avg' => $avg, 'count' => 20 );
				}
				update_user_meta( $user_id, 'quest_stats', $stats );
				update_user_meta( $user_id, 'quest_xp', 125000 );
				update_user_meta( $user_id, 'quest_rank_points', 2000 );
				update_user_meta( $user_id, 'quest_flag_beta', 1 );
			}
			if ( ! $reset ) {
				self::sample_overview( $user_id );
				// The owner sees the level-up window on their next profile visit.
				update_user_meta( $user_id, 'quest_seen_level', min( $old_level, max( 1, Quest_Profiles::level( $user_id ) - 1 ) ) );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=quest-badges&done=' . ( $reset ? 'reset' : ( $max ? 'max' : 'sample' ) ) ) );
		exit;
	}

	/**
	 * Test tool: a sample active quest and latest review for the profile Overview,
	 * until the quest and review modules fill the real ones.
	 */
	private static function sample_overview( int $user_id ): void {
		if ( 'creator' === Quest_Accounts::role_of( $user_id ) ) {
			update_user_meta(
				$user_id,
				'quest_sample_quests',
				array(
					array(
						'title'     => 'Launch video for a fintech app',
						'company'   => 'Medina Pay',
						'team'      => 3,
						'size'      => 'Large quest',
						'xp'        => 1850,
						'pay'       => '2,400 TND',
						'days_left' => 6,
						'steps'     => array( 'Brief and moodboard', 'Script and storyboard', 'Animatic', 'Final animation', 'Sound and delivery' ),
						'done'      => 3,
					),
				)
			);
			$review = array(
				'from'   => 'Carthage Kicks',
				'text'   => 'Delivered six UGC clips two days early and the second round of edits took an hour. We are booking them again for the spring drop.',
				'scores' => array( 'Quality' => 19, 'Speed' => 20, 'Communication' => 18 ),
			);
		} else {
			$review = array(
				'from'   => 'Lina B.',
				'text'   => 'Clear brief from day one, quick answers and fair feedback on every round. Paid on time.',
				'scores' => array( 'Clear brief' => 19, 'Communication' => 18, 'Fair feedback' => 20 ),
			);
		}
		update_user_meta( $user_id, 'quest_sample_review', $review );

		// Manage tab: quests at different stages, deadlines relative to today.
		$day = fn( int $n ) => wp_date( 'Y-m-d', time() + $n * DAY_IN_SECONDS );
		$company = 'company' === Quest_Accounts::role_of( $user_id );
		update_user_meta(
			$user_id,
			'quest_sample_manage',
			array(
				array( 'title' => 'Launch video for a fintech app', 'with' => $company ? 'Team of 3 creators' : 'Medina Pay', 'kind' => 'coop', 'status' => 'active', 'due' => $day( 6 ), 'xp' => 1850, 'pay' => '2,400 TND', 'objectives' => array( array( 'Brief and moodboard', true ), array( 'Script and storyboard', true ), array( 'Animatic', true ), array( 'Final animation', false ), array( 'Sound and delivery', false ) ) ),
				array( 'title' => 'Ramadan UGC set, 4 clips', 'with' => $company ? 'Team of 2 creators' : 'Carthage Kicks', 'kind' => 'coop', 'status' => 'active', 'due' => $day( 2 ), 'xp' => 900, 'pay' => '850 TND', 'objectives' => array( array( 'Product received', true ), array( 'Shoot 4 clips', false ), array( 'Edit and captions', false ) ) ),
				array( 'title' => 'App onboarding illustrations', 'with' => $company ? 'Invited: 1 creator' : 'Souk Digital', 'kind' => 'coop', 'status' => 'invited', 'due' => $day( 14 ), 'xp' => 1500, 'pay' => '1,200 TND', 'objectives' => array( array( 'Accept the offer', false ), array( 'Sketches', false ), array( 'Final set of 6', false ) ) ),
				array( 'title' => 'Logo reveal for a podcast', 'with' => $company ? 'Team of 1 creator' : 'Bled Talks', 'kind' => 'coop', 'status' => 'review', 'due' => $day( -1 ), 'xp' => 600, 'pay' => '400 TND', 'objectives' => array( array( 'Concept', true ), array( 'Animation', true ), array( 'Delivery', true ) ) ),
				array( 'title' => 'Neon type experiments', 'with' => '', 'kind' => 'solo', 'status' => 'done', 'due' => $day( -9 ), 'xp' => 120, 'objectives' => array( array( 'Post the piece', true ), array( 'Collect reviews', true ) ) ),
			)
		);
	}

	/**
	 * Test tool: push every ladder of the member's role to its top step.
	 * Account age ("Time on Quest") can't be faked, it follows the real sign-up date.
	 */
	private static function max_out( int $user_id ): void {
		$role  = Quest_Accounts::role_of( $user_id );
		$xp    = 0;
		$level = 1;
		$rank  = 0;
		$reviews = 50;
		foreach ( self::ladders_for( $role ) as $ladder ) {
			$top = max( array_map( fn( $s ) => (float) $s['min'], $ladder['steps'] ) );
			[ $type, $arg ] = array_pad( explode( ':', $ladder['src'], 2 ), 2, '' );
			switch ( $type ) {
				case 'meta':
					update_user_meta( $user_id, 'quest_count_' . $arg, max( (int) $top, self::count( $user_id, $arg ) ) );
					break;
				case 'weeks':
					update_user_meta( $user_id, 'quest_count_' . $arg, (int) $top * 7 );
					break;
				case 'flag':
					update_user_meta( $user_id, 'quest_flag_' . $arg, 1 );
					break;
				case 'xp':
					$xp = max( $xp, (int) $top );
					break;
				case 'level':
					$level = max( $level, (int) $top );
					break;
				case 'rank':
					$rank = max( $rank, (int) $top );
					break;
				case 'mastery':
					$reviews = max( $reviews, (int) $top );
					break;
				case 'overall':
					update_user_meta( $user_id, 'quest_count_coop_done', max( (int) $top, self::count( $user_id, 'coop_done' ) ) );
					break;
			}
		}
		$keys  = 'company' === $role
			? array( 'clear_brief', 'communication', 'fair_feedback', 'deadlines' )
			: array( 'quality', 'communication', 'speed', 'creativity', 'adaptability', 'professionalism' );
		$stats = array();
		foreach ( $keys as $k ) {
			$stats[ $k ] = array( 'avg' => 20, 'count' => $reviews );
		}
		update_user_meta( $user_id, 'quest_stats', $stats );
		update_user_meta( $user_id, 'quest_xp', max( $xp, Quest_Rewards::xp_for_level( $level ) ) );
		$ranks = array_values( Quest_Rewards::ranks() );
		update_user_meta( $user_id, 'quest_rank_points', (int) ( $ranks[ min( $rank, count( $ranks ) - 1 ) ]['min'] ?? 0 ) + 100 );
	}

	public static function admin_page(): void {
		$users = get_users( array( 'number' => 300, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Quest Badges', 'quest-core' ); ?></h1>
			<?php if ( isset( $_GET['done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><?php echo 'reset' === $_GET['done'] ? esc_html__( 'Progress reset.', 'quest-core' ) : ( 'max' === $_GET['done'] ? esc_html__( 'Everything unlocked. Open that member’s profile to see it (a level-up window plays once).', 'quest-core' ) : esc_html__( 'Sample progress added, with a sample active quest and review on the Overview tab. Open that member’s profile (a level-up window plays once).', 'quest-core' ) ); // phpcs:ignore ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:1em 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
				<input type="hidden" name="action" value="quest_badges_sample">
				<?php wp_nonce_field( 'quest_badges_sample' ); ?>
				<strong><?php esc_html_e( 'Test tool:', 'quest-core' ); ?></strong>
				<select name="user_id">
					<?php foreach ( $users as $u ) : ?>
						<option value="<?php echo esc_attr( (string) $u->ID ); ?>"><?php $r = Quest_Accounts::role_of( (int) $u->ID ); echo esc_html( $u->display_name . ' (' . ( in_array( $r, array( 'creator', 'company' ), true ) ? $r : __( 'no Quest profile yet, will become a creator', 'quest-core' ) ) . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button button-primary"><?php esc_html_e( 'Give sample progress', 'quest-core' ); ?></button>
				<button class="button" name="max" value="1"><?php esc_html_e( 'Unlock everything', 'quest-core' ); ?></button>
				<button class="button" name="reset" value="1"><?php esc_html_e( 'Reset progress', 'quest-core' ); ?></button>
			</form>
			<?php self::gallery(); ?>
		</div>
		<?php
	}

	/** Every badge, grouped: used by the admin page. */
	public static function gallery(): void {
		echo '<style>.qg-l{display:flex;gap:18px;flex-wrap:wrap;margin:6px 0 18px}.qg-b{width:110px;text-align:center;font-size:12px}.qg-b strong{display:block;margin-top:2px}.qg-b span{color:#777;font-size:11px}.qg-h{margin:14px 0 2px;font-size:14px}</style>';
		foreach ( self::groups() as $g => $label ) {
			echo '<h2>' . esc_html( $label ) . '</h2>';
			foreach ( self::ladders() as $key => $ladder ) {
				if ( $ladder['group'] !== $g ) {
					continue;
				}
				echo '<h3 class="qg-h">' . esc_html( $ladder['label'] ) . ' <span style="color:#888;font-weight:400">(' . esc_html( $ladder['drops'] ? __( 'can drop', 'quest-core' ) : __( 'kept forever', 'quest-core' ) ) . ')</span></h3><div class="qg-l">';
				foreach ( $ladder['steps'] as $i => $step ) {
					$b = self::badge( "$key:$i" );
					echo '<div class="qg-b">' . Quest_Badge_Art::svg( $b, 84 ) . '<strong>' . esc_html( $b['name'] ) . '</strong><span>' . esc_html( $b['rarity'] . ' · ' . $b['req'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</div>';
			}
		}
		echo '<h2>' . esc_html__( 'Warning badges', 'quest-core' ) . '</h2><div class="qg-l">';
		foreach ( array( 'creator', 'company' ) as $role ) {
			foreach ( self::warning_names( $role ) as $key => $name ) {
				echo '<div class="qg-b">' . self::warning_art( array( 'name' => $name, 'stat' => Quest_Rewards::stat_keys( $role )[ $key ], 'avg' => 9.0 ), 84 ) . '<strong>' . esc_html( $name ) . '</strong><span>' . esc_html( Quest_Rewards::stat_keys( $role )[ $key ] . ' below 10/20' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</div><p style="color:#777">' . esc_html__( 'Badge icons by game-icons.net (CC BY 3.0).', 'quest-core' ) . '</p>';
	}
}
