<?php
/**
 * Company Overview window: open quests, bio, "We hire for", hiring record and client rating.
 *
 * Expects from profile-page.php: $member_id, $role, $bio, $is_owner, $sees_stats.
 * Open quests come from the Co-op module through the quest_company_open_quests filter.
 */

defined( 'ABSPATH' ) || exit;

$open_q   = Quest_Companies::open_quests( $member_id );
$hires    = Quest_Companies::hires( $member_id );
$record   = Quest_Companies::record( $member_id );
$c_stats  = Quest_Rewards::stats( $member_id, 'company' );
$c_all    = Quest_Rewards::overall( $c_stats );
$verified = Quest_Companies::is_verified( $member_id );
$c_status = Quest_Companies::status( $member_id );
?>
<div class="q-ov q-ov--company">

	<article class="q-panel q-ov__quest<?php echo $open_q ? ' is-live' : ''; ?>">
		<div class="q-ov__head">
			<p class="q-ov__label"><?php esc_html_e( 'Open quests', 'quest-core' ); ?></p>
			<?php if ( $open_q ) : ?><span class="q-pill q-num"><?php echo esc_html( number_format_i18n( count( $open_q ) ) ); ?></span><?php endif; ?>
		</div>
		<?php if ( $open_q ) : ?>
			<ul class="q-openq">
				<?php foreach ( array_slice( $open_q, 0, 4 ) as $q ) : ?>
					<li class="q-openq__item">
						<a class="q-openq__title" href="<?php echo esc_url( (string) ( $q['url'] ?? '#' ) ); ?>"><?php echo esc_html( (string) ( $q['title'] ?? '' ) ); ?></a>
						<span class="q-muted q-small">
							<?php
							echo esc_html( implode( ' · ', array_filter( array(
								(string) ( $q['size'] ?? '' ),
								/* translators: %d: number of creators */
								! empty( $q['team'] ) ? sprintf( _n( '%d creator', '%d creators', (int) $q['team'], 'quest-core' ), (int) $q['team'] ) : '',
								(string) ( $q['pay'] ?? '' ),
								/* translators: %d: days */
								isset( $q['days_left'] ) ? sprintf( _n( '%d day left', '%d days left', (int) $q['days_left'], 'quest-core' ), (int) $q['days_left'] ) : '',
							) ) ) );
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<h3 class="q-ov__title"><?php esc_html_e( 'No open quests right now', 'quest-core' ); ?></h3>
			<p class="q-muted">
				<?php
				if ( ! $is_owner ) {
					esc_html_e( 'Co-op quests this company posts show up here, so you can ask to join.', 'quest-core' );
				} elseif ( $verified ) {
					esc_html_e( 'Co-op quests you post show up here for creators to see. Posting arrives with the Co-op quests step.', 'quest-core' );
				} else {
					esc_html_e( 'Only verified companies can post paid Co-op quests.', 'quest-core' );
				}
				?>
			</p>
			<?php if ( $is_owner && ! $verified ) : ?>
				<div class="q-ov__acts">
					<a class="q-btn q-btn--amber" href="<?php echo esc_url( Quest_Profiles::edit_url( 'company' ) ); ?>"><?php echo 'pending' === $c_status ? esc_html__( 'Verification pending', 'quest-core' ) : esc_html__( 'Get verified', 'quest-core' ); ?></a>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</article>

	<div class="q-ov__side">
		<article class="q-panel">
			<h3 class="q-panel__title"><?php esc_html_e( 'About us', 'quest-core' ); ?></h3>
			<?php if ( '' !== trim( $bio ) ) : ?>
				<div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( wp_trim_words( $bio, 60 ) ) ) ); ?></div>
			<?php elseif ( $is_owner ) : ?>
				<p class="q-muted"><?php esc_html_e( 'Tell creators who you are and what you make.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>"><?php esc_html_e( 'Write it', 'quest-core' ); ?></a></p>
			<?php else : ?>
				<p class="q-muted"><?php esc_html_e( 'No description yet.', 'quest-core' ); ?></p>
			<?php endif; ?>
			<?php include QUEST_CORE_DIR . 'templates/partials/contact.php'; ?>
		</article>

		<article class="q-panel">
			<h3 class="q-panel__title"><?php esc_html_e( 'We hire for', 'quest-core' ); ?></h3>
			<?php if ( $hires ) : ?>
				<div class="q-tags">
					<?php foreach ( $hires as $term ) : ?><span class="q-tag"><?php echo esc_html( $term->name ); ?></span><?php endforeach; ?>
				</div>
			<?php elseif ( $is_owner ) : ?>
				<p class="q-muted"><?php esc_html_e( 'Pick the kinds of work you look for so the right creators find you.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url( 'company' ) ); ?>"><?php esc_html_e( 'Choose specialties', 'quest-core' ); ?></a></p>
			<?php else : ?>
				<p class="q-muted"><?php esc_html_e( 'Not set yet.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</article>
	</div>

	<article class="q-panel q-ov__wide">
		<h3 class="q-panel__title"><?php esc_html_e( 'Hiring record', 'quest-core' ); ?></h3>
		<dl class="q-hire">
			<?php foreach ( $record as $label => $value ) : ?>
				<div class="q-hire__item">
					<dt><?php echo esc_html( $label ); ?></dt>
					<dd class="q-num" data-q-count="<?php echo esc_attr( (string) (int) $value ); ?>"><?php echo esc_html( number_format_i18n( (int) $value ) ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</article>

	<?php if ( $sees_stats || $is_owner ) : ?>
	<article class="q-panel q-ov__wide q-ratings">
		<div class="q-ratings__head">
			<h3 class="q-panel__title"><?php esc_html_e( 'Client rating', 'quest-core' ); ?></h3>
			<div class="q-overall<?php echo null === $c_all ? ' is-empty' : ''; ?>">
				<span class="q-overall__label"><?php esc_html_e( 'Overall', 'quest-core' ); ?></span>
				<strong class="q-overall__value"><?php echo null === $c_all ? '—' : esc_html( (string) $c_all ); ?></strong><span class="q-overall__max">/100</span>
			</div>
		</div>
		<ul class="q-statbars" data-q-fill>
			<?php foreach ( $c_stats as $stat ) : ?>
				<li>
					<span class="q-statbars__label"><?php echo esc_html( $stat['label'] ); ?></span>
					<span class="q-statbars__bar"><span style="inline-size: <?php echo esc_attr( (string) ( $stat['avg'] / Quest_Rewards::STAT_MAX * 100 ) ); ?>%"></span></span>
					<span class="q-statbars__value"><?php echo $stat['count'] ? esc_html( number_format_i18n( $stat['avg'], 1 ) ) . '<small>/20</small>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( null === $c_all ) : ?>
			<p class="q-muted q-small"><?php esc_html_e( 'After each Co-op quest, creators score the company out of 20 on each of these. Scores appear after the first one.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</article>
	<?php endif; ?>

</div>
