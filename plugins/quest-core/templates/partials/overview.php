<?php
/**
 * Overview window: active co-op quest, bio, this week's schedule and the latest review.
 *
 * Expects from profile-page.php: $member_id, $role, $bio, $is_owner, $sees_stats.
 *
 * Quests and reviews arrive in later steps. Until then their modules (or the
 * Quest Badges test tool's sample data) fill these filters:
 * - quest_profile_active_quests: list of arrays with title, company, team, size,
 *   xp, pay, days_left, steps (list of labels), done (steps finished), url.
 * - quest_profile_latest_review: array with from, text, scores (label => /20).
 */

defined( 'ABSPATH' ) || exit;

$sample_q = get_user_meta( $member_id, 'quest_sample_quests', true );
$sample_r = get_user_meta( $member_id, 'quest_sample_review', true );
$quests   = (array) apply_filters( 'quest_profile_active_quests', is_array( $sample_q ) ? $sample_q : array(), $member_id );
$review   = apply_filters( 'quest_profile_latest_review', is_array( $sample_r ) ? $sample_r : array(), $member_id );
$quest    = $quests ? (array) reset( $quests ) : null;
$week     = 'creator' === $role ? Quest_Availability::days( $member_id, Quest_Availability::today(), 7 ) : array();
$open     = count( array_filter( $week, fn( $s ) => 'available' === $s ) );
$day_word = array(
	'available'   => __( 'Open', 'quest-core' ),
	'off'         => __( 'Off', 'quest-core' ),
	'unavailable' => __( 'Unavailable', 'quest-core' ),
	'booked'      => __( 'Booked', 'quest-core' ),
);
?>
<div class="q-ov">

	<?php if ( 'company' !== $role ) : ?>
	<article class="q-panel q-ov__quest<?php echo $quest ? ' is-live' : ''; ?>">
		<p class="q-ov__label"><?php esc_html_e( 'Active co-op quest', 'quest-core' ); ?><?php if ( $quest && ! empty( $quest['state'] ) ) : ?> <span class="q-pill q-ov__state"><?php echo esc_html( (string) $quest['state'] ); ?></span><?php endif; ?></p>
		<?php if ( $quest ) :
			$steps = array_values( (array) ( $quest['steps'] ?? array() ) );
			$done  = min( count( $steps ), max( 0, (int) ( $quest['done'] ?? 0 ) ) );
			// Real quests say which steps are done (the company can mark them in any order).
			$flags = isset( $quest['step_done'] ) ? array_values( (array) $quest['step_done'] ) : array_map( fn( $i ) => $i < $done, array_keys( $steps ) );
			$now   = array_search( false, $flags, true );
			?>
			<h3 class="q-ov__title"><?php echo esc_html( (string) ( $quest['title'] ?? '' ) ); ?></h3>
			<p class="q-muted">
				<?php
				echo esc_html( implode( ' · ', array_filter( array(
					/* translators: %s: company name */
					! empty( $quest['company'] ) ? sprintf( __( 'Posted by %s', 'quest-core' ), $quest['company'] ) : '',
					/* translators: %d: number of creators */
					! empty( $quest['team'] ) ? sprintf( _n( 'team of %d', 'team of %d', (int) $quest['team'], 'quest-core' ), (int) $quest['team'] ) : '',
					(string) ( $quest['size'] ?? '' ),
				) ) ) );
				?>
			</p>
			<div class="q-ov__pills">
				<?php if ( ! empty( $quest['xp'] ) ) : ?>
					<span class="q-pill q-pill--amber q-num">+<?php echo esc_html( number_format_i18n( (int) $quest['xp'] ) ); ?> XP</span>
				<?php endif; ?>
				<?php if ( $is_owner && ! empty( $quest['pay'] ) ) : // Pay stays private, like Finances. ?>
					<span class="q-pill q-num"><?php echo esc_html( (string) $quest['pay'] ); ?></span>
				<?php endif; ?>
				<?php if ( isset( $quest['days_left'] ) ) : ?>
					<span class="q-pill"><?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day left', '%d days left', (int) $quest['days_left'], 'quest-core' ), (int) $quest['days_left'] ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $steps ) : ?>
				<ol class="q-steps">
					<?php foreach ( $steps as $i => $label ) :
						$state = ! empty( $flags[ $i ] ) ? 'done' : ( $i === $now ? 'now' : 'todo' );
						?>
						<li class="q-steps__item q-steps__item--<?php echo esc_attr( $state ); ?>">
							<i aria-hidden="true"><?php echo 'done' === $state ? '✓' : esc_html( number_format_i18n( $i + 1 ) ); ?></i>
							<span><?php echo esc_html( (string) $label ); ?><?php if ( 'done' === $state ) : ?><span class="screen-reader-text"> (<?php esc_html_e( 'done', 'quest-core' ); ?>)</span><?php elseif ( 'now' === $state ) : ?><span class="screen-reader-text"> (<?php esc_html_e( 'in progress', 'quest-core' ); ?>)</span><?php endif; ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<?php if ( ! empty( $quest['url'] ) ) : ?>
				<div class="q-ov__acts"><a class="q-btn" href="<?php echo esc_url( (string) $quest['url'] ); ?>"><?php esc_html_e( 'Open quest', 'quest-core' ); ?></a></div>
			<?php endif; ?>
			<?php if ( count( $quests ) > 1 ) : ?>
				<div class="q-ov__more">
					<p class="q-ov__label"><?php /* translators: %d: number of other quests */ echo esc_html( sprintf( _n( '%d more co-op quest', '%d more co-op quests', count( $quests ) - 1, 'quest-core' ), count( $quests ) - 1 ) ); ?></p>
					<ul>
						<?php foreach ( array_slice( $quests, 1 ) as $q ) : $q = (array) $q; ?>
							<li>
								<?php if ( ! empty( $q['url'] ) ) : ?><a href="<?php echo esc_url( (string) $q['url'] ); ?>"><?php echo esc_html( (string) ( $q['title'] ?? '' ) ); ?></a><?php else : ?><b><?php echo esc_html( (string) ( $q['title'] ?? '' ) ); ?></b><?php endif; ?>
								<span class="q-muted q-small"><?php echo esc_html( implode( ' · ', array_filter( array( (string) ( $q['company'] ?? '' ), (string) ( $q['state'] ?? '' ) ) ) ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<h3 class="q-ov__title"><?php esc_html_e( 'No active quest right now', 'quest-core' ); ?></h3>
			<p class="q-muted"><?php echo $is_owner ? esc_html__( 'When a company adds you to a co-op quest, its steps and reward show up here.', 'quest-core' ) : esc_html__( 'Co-op quests in progress show up here with their steps.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</article>
	<?php endif; ?>

	<div class="q-ov__side">
		<article class="q-panel">
			<h3 class="q-panel__title"><?php esc_html_e( 'Bio', 'quest-core' ); ?></h3>
			<?php if ( '' !== trim( $bio ) ) : ?>
				<div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( $bio ) ) ); ?></div>
			<?php elseif ( $is_owner ) : ?>
				<p class="q-muted"><?php esc_html_e( 'Add a short bio so companies know what you do best.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>"><?php esc_html_e( 'Write your bio', 'quest-core' ); ?></a></p>
			<?php else : ?>
				<p class="q-muted"><?php esc_html_e( 'No bio yet.', 'quest-core' ); ?></p>
			<?php endif; ?>
			<?php include QUEST_CORE_DIR . 'templates/partials/contact.php'; ?>
		</article>

		<?php if ( $week ) : ?>
		<article class="q-panel">
			<div class="q-ov__head">
				<h3 class="q-panel__title"><?php esc_html_e( 'This week', 'quest-core' ); ?></h3>
				<a class="q-muted q-small" href="#schedule"><?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day open', '%d days open', $open, 'quest-core' ), $open ) ); ?></a>
			</div>
			<ul class="q-week">
				<?php foreach ( $week as $date => $status ) :
					$ts = ( new DateTimeImmutable( $date . ' 12:00', wp_timezone() ) )->getTimestamp();
					?>
					<li class="q-week__day q-week__day--<?php echo esc_attr( $status ); ?>">
						<span><?php echo esc_html( wp_date( 'D', $ts ) ); ?></span>
						<b title="<?php echo esc_attr( wp_date( 'j M', $ts ) . ': ' . ( $day_word[ $status ] ?? $status ) ); ?>"><span class="screen-reader-text"><?php echo esc_html( $day_word[ $status ] ?? $status ); ?></span></b>
					</li>
				<?php endforeach; ?>
			</ul>
		</article>
		<?php endif; ?>
	</div>

	<article class="q-panel q-ov__review">
		<?php if ( ! empty( $review['text'] ) ) : ?>
			<div class="q-ov__quote">
				<p class="q-ov__label"><?php echo esc_html( empty( $review['from'] ) ? __( 'Latest review', 'quest-core' ) : sprintf( /* translators: %s: reviewer */ __( 'Latest review · %s', 'quest-core' ), $review['from'] ) ); ?></p>
				<blockquote class="q-quote">“<?php echo esc_html( (string) $review['text'] ); ?>”</blockquote>
			</div>
			<?php if ( ! empty( $review['scores'] ) && ( $sees_stats || $is_owner ) ) : ?>
				<dl class="q-scores">
					<?php foreach ( array_slice( (array) $review['scores'], 0, 3, true ) as $label => $score ) : ?>
						<div><dt><?php echo esc_html( (string) $label ); ?></dt><dd class="q-num" data-q-count="<?php echo esc_attr( (string) (int) $score ); ?>"><?php echo esc_html( number_format_i18n( (int) $score ) ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		<?php else : ?>
			<p class="q-ov__label"><?php esc_html_e( 'Latest review', 'quest-core' ); ?></p>
			<p class="q-muted"><?php echo 'company' === $role ? esc_html__( 'Creators rate companies after each co-op quest. The newest review shows here.', 'quest-core' ) : esc_html__( 'Companies review each co-op quest. The newest review shows here.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</article>

	<?php if ( 'creator' === $role ) :
		$solo_list = Quest_Solo::for_creator( $member_id, 60 );
		$solo_new  = array_slice( $solo_list, 0, 4 );
		$solo_old  = array_slice( $solo_list, 4 );
		$can_solo  = $is_owner && Quest_Solo::can_post( $member_id );
		?>
	<section class="q-panel q-ov__solo">
		<div class="q-ov__head">
			<h3 class="q-panel__title"><?php esc_html_e( 'Solo quests', 'quest-core' ); ?></h3>
			<?php if ( $solo_list ) : ?>
				<span class="q-muted q-small"><?php /* translators: %d: number of Solo quests */ echo esc_html( sprintf( _n( '%d Solo quest', '%d Solo quests', count( $solo_list ), 'quest-core' ), count( $solo_list ) ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( $can_solo ) : ?>
			<button type="button" class="q-sololaunch" data-q-open-solo>
				<span class="q-soloform__icon" aria-hidden="true">⚔</span>
				<span>
					<b><?php esc_html_e( 'Post a Solo quest', 'quest-core' ); ?></b>
					<span class="q-muted q-small"><?php esc_html_e( 'Show a piece of your own work. Other members score it out of 20.', 'quest-core' ); ?></span>
				</span>
			</button>
		<?php endif; ?>
		<?php if ( $solo_new ) : ?>
			<?php $solos = $solo_new; include __DIR__ . '/solo-grid.php'; ?>
			<?php if ( $solo_old ) : ?>
				<div class="q-ov__older" id="q-solo-older" hidden>
					<p class="q-ov__label"><?php esc_html_e( 'Older Solo quests', 'quest-core' ); ?></p>
					<?php $solos = $solo_old; include __DIR__ . '/solo-grid.php'; ?>
				</div>
				<button type="button" class="q-btn q-btn--ghost q-ov__olderbtn" aria-controls="q-solo-older" aria-expanded="false" data-q-toggle="q-solo-older"
					data-show="<?php /* translators: %d: number of older Solo quests */ echo esc_attr( sprintf( _n( 'Show %d older Solo quest', 'Show %d older Solo quests', count( $solo_old ), 'quest-core' ), count( $solo_old ) ) ); ?>"
					data-hide="<?php esc_attr_e( 'Hide older Solo quests', 'quest-core' ); ?>"><?php echo esc_html( sprintf( _n( 'Show %d older Solo quest', 'Show %d older Solo quests', count( $solo_old ), 'quest-core' ), count( $solo_old ) ) ); ?></button>
			<?php endif; ?>
		<?php elseif ( ! $can_solo ) : ?>
			<p class="q-muted"><?php esc_html_e( 'No Solo quests yet.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</section>
	<?php endif; ?>

</div>
