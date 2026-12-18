<?php
/**
 * "Post a Solo quest" pop-up (creators, on their own profile). Opened by any
 * [data-q-open-solo] button: the profile header, the sticky tab bar, the Feed and the Quests tab.
 * It opens by itself when the form comes back with an error.
 *
 * Expects: $member_id.
 */

defined( 'ABSPATH' ) || exit;

$old    = Quest_Solo::take_old( $member_id );
$mine   = Quest_Profiles::specialties( $member_id )['specialties'];
$groups = Quest_Specialties::grouped();
$nonce  = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">';
$picked = (int) ( $old['specialty'] ?? 0 );
$in_mine = in_array( $picked, array_map( fn( $t ) => (int) $t->term_id, $mine ), true );
?>
<dialog class="q-dialog q-soloform" id="solo-form" aria-labelledby="q-solo-heading"<?php echo $old ? ' data-q-autopen' : ''; ?>>
	<div class="q-dialog__head">
		<span class="q-soloform__icon" aria-hidden="true">⚔</span>
		<span>
			<b id="q-solo-heading"><?php esc_html_e( 'Post a Solo quest', 'quest-core' ); ?></b>
			<span class="q-muted q-small"><?php esc_html_e( 'Show a piece of your own work. Other members score it out of 20.', 'quest-core' ); ?></span>
		</span>
		<button type="button" class="q-dialog__close" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>

	<form method="post" enctype="multipart/form-data" class="q-soloform__form" data-q-solo>
		<?php if ( ! empty( $old['error'] ) ) : ?>
			<p class="q-alert" role="alert"><?php echo esc_html( (string) $old['error'] ); ?> <?php esc_html_e( 'Images and videos need choosing again.', 'quest-core' ); ?></p>
		<?php endif; ?>
		<div class="q-field">
			<label class="q-field__label" for="q-solo-title"><?php esc_html_e( 'Title', 'quest-core' ); ?></label>
			<input id="q-solo-title" type="text" name="solo_title" maxlength="<?php echo esc_attr( (string) Quest_Solo::MAX_TITLE ); ?>" required value="<?php echo esc_attr( (string) ( $old['title'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Neon poster series for a music festival', 'quest-core' ); ?>">
		</div>

		<div class="q-row">
			<div class="q-field">
				<label class="q-field__label" for="q-solo-spec"><?php esc_html_e( 'Specialty', 'quest-core' ); ?></label>
				<select id="q-solo-spec" name="solo_specialty" required>
					<option value=""><?php esc_html_e( 'Pick the specialty this work shows', 'quest-core' ); ?></option>
					<?php if ( $mine ) : ?>
						<optgroup label="<?php esc_attr_e( 'Your specialties', 'quest-core' ); ?>">
							<?php foreach ( $mine as $term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"<?php selected( $picked, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
					<?php foreach ( $groups as $group ) : ?>
						<?php if ( $group['specialties'] ) : ?>
							<optgroup label="<?php echo esc_attr( $group['term']->name ); ?>">
								<?php foreach ( $group['specialties'] as $term ) : ?>
									<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"<?php echo $in_mine ? '' : selected( $picked, $term->term_id, false ); // phpcs:ignore WordPress.Security.EscapeOutput ?>><?php echo esc_html( $term->name ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="q-field">
				<label class="q-field__label" for="q-solo-tools"><?php esc_html_e( 'Tools used (optional)', 'quest-core' ); ?></label>
				<input id="q-solo-tools" type="text" name="solo_tools" value="<?php echo esc_attr( (string) ( $old['tools'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Figma, After Effects, Blender', 'quest-core' ); ?>">
				<span class="q-field__hint"><?php esc_html_e( 'Separate them with commas.', 'quest-core' ); ?></span>
			</div>
		</div>

		<div class="q-field">
			<label class="q-field__label" for="q-solo-text"><?php esc_html_e( 'About this work (optional)', 'quest-core' ); ?></label>
			<textarea id="q-solo-text" name="solo_text" rows="4" maxlength="<?php echo esc_attr( (string) Quest_Feed::MAX_CHARS ); ?>" placeholder="<?php esc_attr_e( 'The idea, the brief you set yourself, how you made it…', 'quest-core' ); ?>"><?php echo esc_textarea( (string) ( $old['text'] ?? '' ) ); ?></textarea>
		</div>

		<div class="q-row">
			<div class="q-field">
				<label class="q-field__label" for="q-solo-media"><?php esc_html_e( 'Images or a video', 'quest-core' ); ?></label>
				<input id="q-solo-media" type="file" name="solo_media[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm">
				<span class="q-field__hint"><?php /* translators: 1: number of images, 2: image MB, 3: video MB */ echo esc_html( sprintf( __( 'Up to %1$d images (%2$d MB each) or one video (%3$d MB). The first one is the cover.', 'quest-core' ), Quest_Solo::MAX_IMAGES, Quest_Feed::IMAGE_MB, Quest_Feed::VIDEO_MB ) ); ?></span>
			</div>
			<div class="q-field">
				<label class="q-field__label" for="q-solo-link"><?php esc_html_e( 'Link to the full piece (optional)', 'quest-core' ); ?></label>
				<input id="q-solo-link" type="text" inputmode="url" name="solo_link" value="<?php echo esc_attr( (string) ( $old['link'] ?? '' ) ); ?>" placeholder="https://behance.net/…">
			</div>
		</div>

		<div class="q-soloform__bar">
			<span class="q-muted q-small"><?php esc_html_e( 'Your Solo quest shows in the feed and in your Quests tab.', 'quest-core' ); ?></span>
			<?php echo $nonce( 'solo_post' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button type="submit" class="q-btn q-btn--amber"><?php esc_html_e( 'Post Solo quest', 'quest-core' ); ?></button>
		</div>
	</form>
</dialog>
