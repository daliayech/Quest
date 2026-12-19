<?php
/**
 * A Co-op quest's objectives and the files sent on them, read-only.
 * Shown on profiles' Quests tab so anyone can see the work done. Expects $p (quest WP_Post).
 */

defined( 'ABSPATH' ) || exit;

$w_objs  = Quest_Quests::objectives( $p->ID );
$w_dl    = Quest_Quests::can_download( $p->ID, get_current_user_id() );
$w_files = array_sum( array_map( fn( $o ) => count( Quest_Quests::objective_files( $o ) ), $w_objs ) );
if ( ! $w_objs ) {
	return;
}
?>
<details class="q-qwork"<?php echo $w_files ? ' open' : ''; ?>>
	<summary>
		<?php esc_html_e( 'Objectives and work', 'quest-core' ); ?>
		<span class="q-muted q-small"><?php /* translators: %d: number of files */ echo esc_html( sprintf( _n( '%d file', '%d files', $w_files, 'quest-core' ), $w_files ) ); ?></span>
	</summary>
	<ol class="q-qobj">
		<?php foreach ( $w_objs as $wi => $wo ) :
			$wf = Quest_Quests::objective_files( $wo );
			?>
			<li class="q-qobj__item<?php echo $wo['done'] ? ' q-qobj__item--done is-done' : ''; ?>">
				<div class="q-qobj__row">
					<span class="q-qobj__box" aria-hidden="true"><?php echo $wo['done'] ? '✓' : esc_html( number_format_i18n( $wi + 1 ) ); ?></span>
					<span class="q-qobj__label"><?php echo esc_html( $wo['label'] ); ?><?php if ( $wo['done'] ) : ?><span class="screen-reader-text"> (<?php esc_html_e( 'done', 'quest-core' ); ?>)</span><?php endif; ?></span>
				</div>
				<?php if ( $wf ) : ?>
					<div class="q-qobj__files">
						<?php foreach ( $wf as $f ) {
							echo Quest_Quests::file_preview( (int) $f['id'], Quest_Quests::name( (int) $f['by'] ), '', $w_dl ); // phpcs:ignore WordPress.Security.EscapeOutput
						} ?>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</details>
