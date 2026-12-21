<?php
/**
 * Level-up hologram, shown once on the first page a member opens after gaining a level
 * (any page: Quest_XP::render_fx includes it in the footer). The theme's fx.js plays it.
 *
 * Remembers the last level the member saw in user meta quest_seen_level.
 * Add ?levelup=1 to any address to replay it (testing).
 *
 * Expects: $member_id, $role, $is_owner, $level.
 */

defined( 'ABSPATH' ) || exit;

if ( ! $is_owner || 'explorer' === $role ) {
	return;
}

$seen = get_user_meta( $member_id, 'quest_seen_level', true );
$from = 0;
if ( '' === $seen ) {
	update_user_meta( $member_id, 'quest_seen_level', $level ); // First visit: nothing to celebrate yet.
} elseif ( (int) $seen !== $level ) {
	$from = (int) $seen < $level ? (int) $seen : 0;
	update_user_meta( $member_id, 'quest_seen_level', $level );
}
if ( ! $from && isset( $_GET['levelup'] ) && $level > 1 ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only replay switch.
	$from = $level - 1;
}
if ( ! $from ) {
	return;
}

// Level badges earned on the way up (the "Level reached" ladder).
$unlocked = array();
$ladder   = Quest_Badges::ladders()['level'] ?? null;
if ( $ladder && ( 'all' === $ladder['role'] || $ladder['role'] === $role ) ) {
	foreach ( $ladder['steps'] as $i => $step ) {
		if ( $step['min'] > $from && $step['min'] <= $level ) {
			$unlocked[] = 'level:' . $i;
		}
	}
}
$xp = Quest_Rewards::progress( $member_id );
$GLOBALS['quest_levelup_shown'] = true;
?>
<div class="q-levelup" data-q-levelup data-from="<?php echo esc_attr( (string) $from ); ?>" data-to="<?php echo esc_attr( (string) $level ); ?>" hidden>
	<div class="q-levelup__card" role="dialog" aria-modal="true" aria-labelledby="q-levelup-title" tabindex="-1">
		<span class="q-levelup__rays" aria-hidden="true"></span>
		<p class="q-levelup__kicker" id="q-levelup-title" data-q-levelup-kicker><?php esc_html_e( 'Level up', 'quest-core' ); ?></p>
		<div class="q-levelup__num" aria-hidden="true">
			<span class="q-levelup__ring"></span>
			<b class="q-num" data-q-levelup-num><?php echo esc_html( number_format_i18n( $level ) ); ?></b>
		</div>
		<p class="q-levelup__line">
			<?php /* translators: 1: old level, 2: new level */ printf( esc_html__( 'Level %1$s → %2$s', 'quest-core' ), '<span class="q-num">' . esc_html( number_format_i18n( $from ) ) . '</span>', '<strong class="q-num">' . esc_html( number_format_i18n( $level ) ) . '</strong>' ); ?>
		</p>
		<?php if ( $unlocked ) : ?>
			<div class="q-levelup__unlocks">
				<p class="q-levelup__sub"><?php esc_html_e( 'Unlocked', 'quest-core' ); ?></p>
				<ul>
					<?php foreach ( $unlocked as $bid ) :
						$b = Quest_Badges::badge( $bid );
						if ( ! $b ) {
							continue;
						}
						?>
						<li><?php echo Quest_Badges::art( $bid, 44 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><b><?php echo esc_html( $b['name'] ); ?></b><small><?php esc_html_e( 'Title and badge', 'quest-core' ); ?></small></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<p class="q-levelup__next"><?php /* translators: 1: XP needed, 2: next level */ printf( esc_html__( '%1$s XP to level %2$s', 'quest-core' ), '<span class="q-num">' . esc_html( number_format_i18n( $xp['need'] ) ) . '</span>', esc_html( number_format_i18n( $level + 1 ) ) ); ?></p>
		<div class="q-levelup__acts">
			<?php if ( $unlocked ) : ?>
				<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>" data-q-levelup-close><?php esc_html_e( 'Show it off', 'quest-core' ); ?></a>
			<?php endif; ?>
			<button type="button" class="q-btn q-btn--amber" data-q-levelup-close><?php esc_html_e( 'Keep going', 'quest-core' ); ?></button>
		</div>
	</div>
</div>
