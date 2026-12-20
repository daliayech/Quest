<?php
/**
 * Home page: the 3D logo hologram and everything Quest does and stands for.
 *
 * Motion (assets/js/home.js): a WebGL light beam under the hologram, the logo tilts toward the pointer
 * (lerp) and turns as you scroll (map), letters split in, sections beam in when they reach the screen
 * (viewport detection), numbers count up (easing) and "How a quest works" sticks while its steps scroll by.
 * Everything reads the same without JavaScript or with reduced motion.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$q_in     = is_user_logged_in();
$q_me     = get_current_user_id();
$q_role   = ( $q_in && class_exists( 'Quest_Accounts' ) ) ? Quest_Accounts::role_of( $q_me ) : '';
$q_board  = class_exists( 'Quest_Quests' ) ? Quest_Quests::board_url() : home_url( '/' );
$q_show   = class_exists( 'Quest_Showcase' ) ? Quest_Showcase::url() : '';
$q_feed   = ( $q_in && class_exists( 'Quest_Feed' ) ) ? Quest_Feed::community_url() : '';
$q_sizes  = class_exists( 'Quest_Quests' ) ? Quest_Quests::sizes() : array();
$q_snipe  = class_exists( 'Quest_Trades' ) ? Quest_Trades::snipe_bonus() : 25;
$q_ranks  = class_exists( 'Quest_Rewards' ) ? Quest_Rewards::ranks() : array();
$q_points = class_exists( 'Quest_Rewards' ) ? Quest_Rewards::RANK_POINTS : array();
$q_layers = 18; // Depth slices of the hologram, back to front.
?>
<?php if ( $q_in && isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<p class="q-toast" role="status"><?php esc_html_e( 'Tutorial quest complete! Your profile is set up.', 'quest-theme' ); ?></p>
<?php endif; ?>

<div class="q-home" data-q-home>
	<div class="q-home__prog" aria-hidden="true"><span></span></div>

	<!-- Hero: the hologram and the one-line pitch -->
	<section class="q-home__hero" aria-labelledby="q-home-title">
		<div class="q-home__intro">
			<p class="q-home__eyebrow" data-q-decode><?php esc_html_e( 'Freelance · Social · Game', 'quest-theme' ); ?></p>
			<h1 class="q-home__title" id="q-home-title" data-q-split><?php esc_html_e( 'Freelance work, played like a game.', 'quest-theme' ); ?></h1>
			<p class="q-home__lead"><?php esc_html_e( 'Quest is where creators and companies team up on real, paid projects. Every job is a quest. Do great work and you earn XP, climb from Iron to Grandmaster and unlock badges that prove what you can do.', 'quest-theme' ); ?></p>
			<div class="q-home__cta">
				<?php if ( $q_in ) : ?>
					<a class="q-btn" href="<?php echo esc_url( $q_board ); ?>"><?php esc_html_e( 'Open the quest board', 'quest-theme' ); ?></a>
					<button type="button" class="q-btn q-btn--ghost" data-q-tutorial-open aria-controls="q-tutorial"><?php esc_html_e( 'Take the tour', 'quest-theme' ); ?></button>
				<?php else : ?>
					<a class="q-btn" href="<?php echo esc_url( home_url( '/join/' ) ); ?>"><?php esc_html_e( 'Join Quest, it\'s free', 'quest-theme' ); ?></a>
					<a class="q-btn q-btn--ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-theme' ); ?></a>
				<?php endif; ?>
			</div>
			<ul class="q-home__chips">
				<li><?php esc_html_e( 'Paid Co-op quests', 'quest-theme' ); ?></li>
				<li><?php esc_html_e( 'XP, ranks and badges', 'quest-theme' ); ?></li>
				<li><?php esc_html_e( 'Payments held safely', 'quest-theme' ); ?></li>
			</ul>
		</div>

		<div class="q-holo" data-q-holo aria-hidden="true">
			<canvas class="q-holo__beam" data-q-holo-beam></canvas>
			<div class="q-holo__floor"></div>
			<div class="q-holo__stage">
				<div class="q-holo__obj" data-q-holo-obj>
					<?php for ( $q_i = 0; $q_i < $q_layers; $q_i++ ) :
						$q_t = $q_i / ( $q_layers - 1 ); // 0 = back, 1 = front
						?>
						<svg class="q-holo__layer<?php echo ( $q_layers - 1 === $q_i ) ? ' q-holo__layer--front' : ''; ?>" viewBox="0 0 300 290" style="--t:<?php echo esc_attr( number_format( $q_t, 3, '.', '' ) ); ?>;--z:<?php echo esc_attr( (string) round( ( $q_t - 0.5 ) * 44, 1 ) ); ?>px"><use href="#q-mark-q"/></svg>
					<?php endfor; ?>
					<svg class="q-holo__frame q-holo__frame--back" viewBox="0 0 300 290"><use href="#q-mark-frame"/></svg>
					<svg class="q-holo__frame q-holo__frame--front" viewBox="0 0 300 290"><use href="#q-mark-frame"/></svg>
					<span class="q-holo__orbit q-holo__orbit--a"></span>
					<span class="q-holo__orbit q-holo__orbit--b"></span>
				</div>
			</div>
			<div class="q-holo__base"><span></span><span></span><span></span></div>
			<div class="q-holo__scan"></div>
			<div class="q-holo__hud">
				<span><?php esc_html_e( 'Quest // holo-ID', 'quest-theme' ); ?></span>
				<span class="q-holo__live"><?php esc_html_e( 'Live', 'quest-theme' ); ?></span>
			</div>
		</div>
	</section>

	<!-- What Quest stands for -->
	<section class="q-home__sec" aria-labelledby="q-home-values" data-q-reveal>
		<header class="q-home__head">
			<p class="q-home__kicker"><?php esc_html_e( 'What Quest stands for', 'quest-theme' ); ?></p>
			<h2 id="q-home-values" data-q-split><?php esc_html_e( 'Creation, competition and fair play', 'quest-theme' ); ?></h2>
			<p><?php esc_html_e( 'Followers can be bought. A track record can\'t. On Quest your rank comes from reviews of real, paid work, and every payment is protected for both sides.', 'quest-theme' ); ?></p>
		</header>
		<div class="q-home__grid q-home__grid--4">
			<article class="q-panel q-home__card">
				<span class="q-home__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3 6 6 .9-4.5 4.3 1 6.3L12 16.6 6.5 19.5l1-6.3L3 8.9 9 8z"/></svg></span>
				<h3><?php esc_html_e( 'Skill over followers', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Ranks, levels and badges come from how well you work, not from how loud you are.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__card">
				<span class="q-home__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg></span>
				<h3><?php esc_html_e( 'Pay held safely', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Companies pay Quest when a quest starts. We hold the money and pay creators once the work is approved.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__card">
				<span class="q-home__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg></span>
				<h3><?php esc_html_e( 'Reviews both ways', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Companies rate creators and creators rate companies. Neither side sees the other\'s review until both are in.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__card">
				<span class="q-home__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l4-1L19 8a2.1 2.1 0 0 0-3-3L5 16z"/><path d="M14 7l3 3"/></svg></span>
				<h3><?php esc_html_e( 'Made for creators', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Design, video, web, UI/UX, marketing, content and UGC: one place to work, show off and grow.', 'quest-theme' ); ?></p>
			</article>
		</div>
	</section>

	<!-- The three account types -->
	<section class="q-home__sec" aria-labelledby="q-home-sides" data-q-reveal>
		<header class="q-home__head">
			<p class="q-home__kicker"><?php esc_html_e( 'Three ways to play', 'quest-theme' ); ?></p>
			<h2 id="q-home-sides" data-q-split><?php esc_html_e( 'Pick your side', 'quest-theme' ); ?></h2>
			<p><?php esc_html_e( 'Each account is one type, never two, so everyone knows who they are dealing with.', 'quest-theme' ); ?></p>
		</header>
		<div class="q-home__grid q-home__grid--3">
			<article class="q-panel q-home__side q-home__side--creator">
				<p class="q-home__tag"><?php esc_html_e( 'Creator', 'quest-theme' ); ?></p>
				<h3><?php esc_html_e( 'Do the work you love and level up', 'quest-theme' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Join Co-op quests, pitch ideas and send counter-offers', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Post Solo quests to show your own work', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Sell services with priced packages in the Showcase', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Portfolio, CV, availability calendar and audience kit', 'quest-theme' ); ?></li>
				</ul>
			</article>
			<article class="q-panel q-home__side q-home__side--company">
				<p class="q-home__tag"><?php esc_html_e( 'Company', 'quest-theme' ); ?></p>
				<h3><?php esc_html_e( 'Build the right team for every project', 'quest-theme' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Post Co-op quests with your pay and your brief', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Add creators from recommendations, by name or from leaderboards', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'See ranks, ratings and audience stats before you hire', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Order ready-made services from the Showcase', 'quest-theme' ); ?></li>
				</ul>
			</article>
			<article class="q-panel q-home__side q-home__side--explorer">
				<p class="q-home__tag"><?php esc_html_e( 'Explorer', 'quest-theme' ); ?></p>
				<h3><?php esc_html_e( 'Follow the best work as it happens', 'quest-theme' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Browse quests, the Showcase and the Feed', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Follow, like, comment, share and save', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Review Solo quests and give creators XP', 'quest-theme' ); ?></li>
				</ul>
			</article>
		</div>
	</section>

	<!-- How a Co-op quest works: the left column sticks while the steps scroll by -->
	<section class="q-home__sec q-home__how" aria-labelledby="q-home-how" data-q-how>
		<div class="q-home__how-pin">
			<p class="q-home__kicker"><?php esc_html_e( 'How a Co-op quest works', 'quest-theme' ); ?></p>
			<h2 id="q-home-how"><?php esc_html_e( 'From brief to level-up', 'quest-theme' ); ?></h2>
			<div class="q-home__how-num" aria-hidden="true"><span data-q-how-num>01</span><small>/05</small></div>
			<div class="q-home__how-bar" aria-hidden="true"><span></span></div>
		</div>
		<ol class="q-home__steps">
			<li class="q-panel q-home__step" data-q-how-step>
				<h3><?php esc_html_e( 'The company posts a quest', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Only companies create Co-op quests. They set the pay, the brief, the roles they need and the deadline.', 'quest-theme' ); ?></p>
			</li>
			<li class="q-panel q-home__step" data-q-how-step>
				<h3><?php esc_html_e( 'A team comes together', 'quest-theme' ); ?></h3>
				<p><?php echo esc_html( sprintf( /* translators: %d: snipe XP bonus in percent */ __( 'The company adds creators from recommendations, by name or from the leaderboards. Creators can pitch their own ideas, and open quests can be sniped by the first good creator for %d%% more XP.', 'quest-theme' ), $q_snipe ) ); ?></p>
			</li>
			<li class="q-panel q-home__step" data-q-how-step>
				<h3><?php esc_html_e( 'Trade until it\'s fair', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Like a trade window in a game: both sides send offers and counter-offers until they agree on the deal.', 'quest-theme' ); ?></p>
			</li>
			<li class="q-panel q-home__step" data-q-how-step>
				<h3><?php esc_html_e( 'Pay is locked in, work begins', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'The company pays Quest through Konnect. We hold the money while the team works, so creators know the pay is there.', 'quest-theme' ); ?></p>
			</li>
			<li class="q-panel q-home__step" data-q-how-step>
				<h3><?php esc_html_e( 'Review, get paid, level up', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'The company approves the work and rates each creator on quality, communication, speed, creativity, adaptability and professionalism. Creators get paid, earn XP and rank points, and rate the company back.', 'quest-theme' ); ?></p>
			</li>
		</ol>
	</section>

	<!-- Co-op and Solo -->
	<section class="q-home__sec" aria-labelledby="q-home-kinds" data-q-reveal>
		<header class="q-home__head">
			<p class="q-home__kicker"><?php esc_html_e( 'Two kinds of quests', 'quest-theme' ); ?></p>
			<h2 id="q-home-kinds" data-q-split><?php esc_html_e( 'Team up, or go solo', 'quest-theme' ); ?></h2>
		</header>
		<div class="q-home__grid q-home__grid--2">
			<article class="q-panel q-home__kind q-home__kind--coop">
				<h3><?php esc_html_e( 'Co-op quests', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Paid projects from companies. The bigger the quest, the bigger the reward, and Co-op always gives far more XP than Solo.', 'quest-theme' ); ?></p>
				<?php if ( $q_sizes ) : ?>
					<ul class="q-home__sizes">
						<?php foreach ( $q_sizes as $q_size ) : ?>
							<li><span><?php echo esc_html( $q_size['label'] ); ?></span><b><span data-q-count="<?php echo (int) $q_size['xp']; ?>"><?php echo esc_html( number_format_i18n( (int) $q_size['xp'] ) ); ?></span> <?php esc_html_e( 'XP base', 'quest-theme' ); ?></b></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</article>
			<article class="q-panel q-home__kind q-home__kind--solo">
				<h3><?php esc_html_e( 'Solo quests', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Your own work, posted for everyone to see. Other creators and companies score it out of 20, Explorers can review it too, and you earn a smaller amount of XP.', 'quest-theme' ); ?></p>
				<ul class="q-home__list">
					<li><?php esc_html_e( 'Show your style before anyone hires you', 'quest-theme' ); ?></li>
					<li><?php esc_html_e( 'Likes, comments, shares and saves count toward badges', 'quest-theme' ); ?></li>
				</ul>
			</article>
		</div>
	</section>

	<!-- Progression: ranks, levels, badges -->
	<section class="q-home__sec" aria-labelledby="q-home-ranks" data-q-reveal>
		<header class="q-home__head">
			<p class="q-home__kicker"><?php esc_html_e( 'Progression', 'quest-theme' ); ?></p>
			<h2 id="q-home-ranks" data-q-split><?php esc_html_e( 'Climb from Iron to Grandmaster', 'quest-theme' ); ?></h2>
			<p><?php esc_html_e( 'Every review moves your rank points. Your rank colours your profile border for everyone to see, and you can be promoted or demoted.', 'quest-theme' ); ?></p>
		</header>
		<?php if ( $q_ranks ) : ?>
			<ol class="q-home__ranks">
				<?php foreach ( $q_ranks as $q_key => $q_rank ) : ?>
					<li class="q-home__rank q-home__rank--<?php echo esc_attr( $q_key ); ?>">
						<span class="q-home__gem" aria-hidden="true"></span>
						<b><?php echo esc_html( $q_rank['label'] ); ?></b>
						<small><?php echo esc_html( sprintf( /* translators: %s: rank points */ __( '%s pts', 'quest-theme' ), number_format_i18n( (int) $q_rank['min'] ) ) ); ?></small>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<div class="q-home__grid q-home__grid--3">
			<article class="q-panel q-home__card">
				<h3><?php esc_html_e( 'Stars move your rank', 'quest-theme' ); ?></h3>
				<?php if ( $q_points ) : ?>
					<ul class="q-home__stars">
						<?php foreach ( array_reverse( $q_points, true ) as $q_star => $q_pts ) : ?>
							<li><span class="q-home__starrow" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of stars */ _n( '%d star', '%d stars', $q_star, 'quest-theme' ), $q_star ) ); ?>"><?php echo esc_html( str_repeat( '★', $q_star ) ); ?></span><b class="<?php echo $q_pts > 0 ? 'is-up' : ( $q_pts < 0 ? 'is-down' : '' ); ?>"><?php echo esc_html( ( $q_pts > 0 ? '+' : '' ) . number_format_i18n( $q_pts ) ); ?></b></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</article>
			<article class="q-panel q-home__card">
				<h3><?php esc_html_e( 'Levels that feel earned', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'XP fills your level bar. Each level takes a little more than the last, so high levels really mean something.', 'quest-theme' ); ?></p>
				<div class="q-home__xp" aria-hidden="true"><span></span></div>
			</article>
			<article class="q-panel q-home__card">
				<h3><?php esc_html_e( 'Badges and titles', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Milestones unlock a badge and a title together, like "Mr 5 Stars". Show one title and up to five badges next to your level. Averages that drop take their badge with them, so stay sharp.', 'quest-theme' ); ?></p>
			</article>
		</div>
	</section>

	<!-- Everything else the platform does -->
	<section class="q-home__sec" aria-labelledby="q-home-all" data-q-reveal>
		<header class="q-home__head">
			<p class="q-home__kicker"><?php esc_html_e( 'Everything in one place', 'quest-theme' ); ?></p>
			<h2 id="q-home-all" data-q-split><?php esc_html_e( 'Work, show off, connect', 'quest-theme' ); ?></h2>
		</header>
		<div class="q-home__grid q-home__grid--3 q-home__feats">
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'Profiles you can style', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Choose your layout and colours, add a banner or banner video, and show your rank, level, badges and stats.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'Portfolio and CV', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Images, videos and live websites in your portfolio, plus a CV people can read right on your profile.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'Availability calendar', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'A public calendar shows the days you can work, so companies plan around you.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'UGC audience kit', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'UGC creators show their views, watch time, countries and ages in a verified media kit.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3>
					<?php if ( $q_show ) : ?><a href="<?php echo esc_url( $q_show ); ?>"><?php esc_html_e( 'The Showcase', 'quest-theme' ); ?></a><?php else : ?><?php esc_html_e( 'The Showcase', 'quest-theme' ); ?><?php endif; ?>
				</h3>
				<p><?php esc_html_e( 'Creators list their services with priced packages, and companies order them directly.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3>
					<?php if ( $q_feed ) : ?><a href="<?php echo esc_url( $q_feed ); ?>"><?php esc_html_e( 'Feed and messages', 'quest-theme' ); ?></a><?php else : ?><?php esc_html_e( 'Feed and messages', 'quest-theme' ); ?><?php endif; ?>
				</h3>
				<p><?php esc_html_e( 'Post updates, like, comment, share and save, follow anyone, and chat in private.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'Search that finds talent', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Search quests and members, and filter by specialty, rank, rating, budget and delivery time.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'Finances', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Every payment in and out, with charts per month and a running total.', 'quest-theme' ); ?></p>
			</article>
			<article class="q-panel q-home__feat">
				<h3><?php esc_html_e( 'English, French and Arabic', 'quest-theme' ); ?></h3>
				<p><?php esc_html_e( 'Built for three languages, with full right-to-left layout for Arabic.', 'quest-theme' ); ?></p>
			</article>
		</div>
	</section>

	<!-- Last call -->
	<section class="q-home__end" aria-labelledby="q-home-end" data-q-reveal>
		<svg class="q-home__endmark" viewBox="0 0 300 290" aria-hidden="true"><use href="#q-mark-q"/></svg>
		<h2 id="q-home-end" data-q-split><?php esc_html_e( 'Your next quest starts here', 'quest-theme' ); ?></h2>
		<p><?php esc_html_e( 'Make a profile, pick a quest and start levelling up.', 'quest-theme' ); ?></p>
		<div class="q-home__cta">
			<?php if ( $q_in ) : ?>
				<a class="q-btn" href="<?php echo esc_url( $q_board ); ?>"><?php esc_html_e( 'Find a quest', 'quest-theme' ); ?></a>
				<?php if ( 'creator' === $q_role && $q_show ) : ?>
					<a class="q-btn q-btn--ghost" href="<?php echo esc_url( $q_show ); ?>"><?php esc_html_e( 'Visit the Showcase', 'quest-theme' ); ?></a>
				<?php endif; ?>
			<?php else : ?>
				<a class="q-btn" href="<?php echo esc_url( home_url( '/join/' ) ); ?>"><?php esc_html_e( 'Create your account', 'quest-theme' ); ?></a>
			<?php endif; ?>
		</div>
	</section>
</div>
<?php
get_footer();
