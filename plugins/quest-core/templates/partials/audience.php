<?php
/**
 * Audience window: the member's verified audience kit.
 * Expects from profile-page.php: $member_id, $is_owner, $audience (verified copy or null).
 */
defined( 'ABSPATH' ) || exit;

$status    = Quest_Audience::status( $member_id );
$platforms = Quest_Audience::platforms();
$bars      = function ( array $rows ): void {
	echo '<ul class="q-aud-bars">';
	foreach ( $rows as $label => $pct ) {
		echo '<li><span class="q-aud-bars__label">' . esc_html( (string) $label ) . '</span><span class="q-aud-bars__track" aria-hidden="true"><i style="width:' . (int) $pct . '%"></i></span><span class="q-aud-bars__pct">' . (int) $pct . '%</span></li>';
	}
	echo '</ul>';
};
?>
<?php if ( $is_owner && 'pending' === $status ) : ?>
	<p class="q-aud-status q-aud-status--pending"><?php echo $audience ? esc_html__( 'Your new numbers are waiting for review. Everyone still sees the approved ones below.', 'quest-core' ) : esc_html__( 'Your audience is waiting for review. It shows here for everyone once it is approved.', 'quest-core' ); ?></p>
<?php elseif ( $is_owner && 'rejected' === $status ) : ?>
	<p class="q-aud-status q-aud-status--rejected"><?php esc_html_e( 'Your last numbers were not approved.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url( 'audience' ) ); ?>"><?php esc_html_e( 'See why and send again', 'quest-core' ); ?></a></p>
<?php endif; ?>

<?php if ( ! $audience && $is_owner && ! Quest_Audience::unlocked( $member_id ) ) : ?>
	<?php $uid = $member_id; $gate_back = 'profile'; $said_no = 'no' === Quest_Audience::social_answer( $member_id ); include QUEST_CORE_DIR . 'templates/partials/audience-gate.php'; ?>
	<?php return; ?>
<?php endif; ?>

<?php if ( ! $audience ) : ?>
	<?php if ( $is_owner && ! $status ) : ?>
		<div class="q-empty">
			<p><?php esc_html_e( 'Show companies how many people you reach. Add your followers, views, countries and ages, with screenshots, and Quest verifies them.', 'quest-core' ); ?></p>
			<a class="q-btn" href="<?php echo esc_url( Quest_Profiles::edit_url( 'audience' ) ); ?>"><?php esc_html_e( 'Add your audience', 'quest-core' ); ?></a>
		</div>
	<?php endif; ?>
	<?php return; ?>
<?php endif; ?>

<?php
$d     = $audience['data'];
$reach = Quest_Audience::reach( $audience );
$auto  = ! array_diff_key( $d['platforms'], $audience['linked'] ); // Every number comes from a connected account.
$day   = fn( int $t ) => wp_date( get_option( 'date_format' ), $t );
?>
<div class="q-aud">
	<div class="q-aud__head">
		<div class="q-aud__total">
			<span class="q-aud__num"><?php echo esc_html( Quest_Audience::short( $reach['total'] ) ); ?></span>
			<span class="q-aud__cap"><?php
				/* translators: %s: number of subscribers */
				echo $reach['youtube'] ? esc_html( sprintf( __( 'followers, plus %s YouTube subscribers', 'quest-core' ), Quest_Audience::short( $reach['youtube'] ) ) ) : esc_html__( 'people reached across all platforms', 'quest-core' );
			?></span>
		</div>
		<?php /* translators: %s: date */ ?>
		<span class="q-aud__tick" title="<?php echo esc_attr( $auto ? sprintf( __( 'Read from the connected accounts on %s', 'quest-core' ), $day( max( $audience['linked'] ) ) ) : sprintf( __( 'Checked by Quest on %s', 'quest-core' ), $day( $audience['at'] ) ) ); ?>">
			<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 1l2.6 2.3 3.5-.3.9 3.4 3 1.9-1.4 3.2 1.4 3.2-3 1.9-.9 3.4-3.5-.3L12 23l-2.6-2.3-3.5.3-.9-3.4-3-1.9L3.4 12 2 8.8l3-1.9.9-3.4 3.5.3z"/><path fill="#fff" d="M10.6 15.6l-3.2-3.2 1.4-1.4 1.8 1.8 4.6-4.6 1.4 1.4z"/></svg>
			<?php /* translators: %s: date */ ?>
			<?php echo esc_html( sprintf( __( 'Verified %s', 'quest-core' ), wp_date( 'M Y', $auto ? max( $audience['linked'] ) : $audience['at'] ) ) ); ?>
		</span>
	</div>

	<div class="q-aud__platforms">
		<?php foreach ( $d['platforms'] as $slug => $p ) : ?>
			<article class="q-panel q-aud-plat">
				<h3 class="q-aud-plat__name"><?php echo esc_html( $platforms[ $slug ] ?? $slug ); ?><?php if ( $p['handle'] ) : ?> <span class="q-muted q-small">@<?php echo esc_html( $p['handle'] ); ?></span><?php endif; ?></h3>
				<dl class="q-aud-plat__nums">
					<?php if ( $p['followers'] ) : ?><div><dt><?php esc_html_e( 'Followers', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Audience::short( $p['followers'] ) ); ?></dd></div><?php endif; ?>
					<?php if ( $p['views'] ) : ?><div><dt><?php esc_html_e( 'Avg views', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Audience::short( $p['views'] ) ); ?></dd></div><?php endif; ?>
					<?php if ( $p['watch'] ) : ?><div><dt><?php esc_html_e( 'Avg watch time', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Audience::watch( $p['watch'] ) ); ?></dd></div><?php endif; ?>
				</dl>
				<?php if ( isset( $audience['linked'][ $slug ] ) ) : ?>
					<?php /* translators: %s: date */ ?>
					<p class="q-aud-plat__live"><?php echo esc_html( sprintf( __( 'Connected, updated %s', 'quest-core' ), $day( $audience['linked'][ $slug ] ) ) ); ?></p>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>

	<?php if ( $d['countries'] || $d['ages'] || $d['gender'] ) : ?>
		<?php if ( '' !== $audience['source'] ) : ?>
			<?php /* translators: %s: platform */ ?>
			<p class="q-muted q-aud__source"><?php echo esc_html( sprintf( __( 'Countries, ages and gender: %s audience.', 'quest-core' ), $platforms[ $audience['source'] ] ) ); ?></p>
		<?php endif; ?>
		<div class="q-window__body--grid q-aud__split">
			<?php if ( $d['countries'] ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Top countries', 'quest-core' ); ?></h3>
					<?php $bars( array_column( $d['countries'], 'pct', 'name' ) ); ?>
				</section>
			<?php endif; ?>
			<?php if ( $d['ages'] ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Age ranges', 'quest-core' ); ?></h3>
					<?php $bars( $d['ages'] ); ?>
				</section>
			<?php endif; ?>
			<?php if ( $d['gender'] ) : ?>
				<section class="q-panel">
					<h3 class="q-panel__title"><?php esc_html_e( 'Gender', 'quest-core' ); ?></h3>
					<?php $bars( array_combine( array_map( fn( $k ) => Quest_Audience::genders()[ $k ], array_keys( $d['gender'] ) ), $d['gender'] ) ); ?>
				</section>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
