<?php
/**
 * Onboarding form, shown right after sign-up (and reusable to edit later).
 * Vars: $role, $user, $errors, $old, $groups, $saved.
 */
defined( 'ABSPATH' ) || exit;

// Values to show: what was just submitted (after an error), else what is saved.
$val = fn( string $key ) => $old[ $key ] ?? $saved[ $key ] ?? '';

$titles = array(
	'creator'  => __( 'Set up your creator profile', 'quest-core' ),
	'company'  => __( 'Tell creators about your company', 'quest-core' ),
	'explorer' => __( 'Almost done', 'quest-core' ),
);
?>
<form class="q-card q-onboarding" method="post" novalidate>
	<p class="q-eyebrow"><?php esc_html_e( 'Level 1 · Tutorial quest', 'quest-core' ); ?></p>
	<h2>
		<?php echo esc_html( $titles[ $role ] ?? __( 'Set up your profile', 'quest-core' ) ); ?>
	</h2>
	<?php /* translators: %s: member's display name */ ?>
	<p class="q-muted"><?php echo esc_html( sprintf( __( 'Welcome, %s! This takes about a minute.', 'quest-core' ), $user->display_name ) ); ?></p>

	<?php if ( 'creator' === $role ) : ?>

		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Main occupation', 'quest-core' ); ?></span>
			<select name="occupation" required>
				<option value=""><?php esc_html_e( 'Choose one…', 'quest-core' ); ?></option>
				<?php foreach ( $groups as $group ) : ?>
					<optgroup label="<?php echo esc_attr( $group['term']->name ); ?>">
						<?php foreach ( $group['occupations'] as $term ) : ?>
							<option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( (int) $val( 'occupation' ), $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<span class="q-field__hint"><?php esc_html_e( 'Shown under your name on your profile.', 'quest-core' ); ?></span>
			<?php $field = 'occupation'; include __DIR__ . '/_error.php'; ?>
		</label>

		<fieldset class="q-field q-specialties" data-max="<?php echo esc_attr( Quest_Specialties::MAX_PER_CREATOR ); ?>">
			<legend class="q-field__label">
				<?php esc_html_e( 'Specialties', 'quest-core' ); ?>
				<span class="q-counter"><span data-count>0</span> / <?php echo esc_html( Quest_Specialties::MAX_PER_CREATOR ); ?></span>
			</legend>
			<span class="q-field__hint"><?php esc_html_e( 'Pick everything you\'re good at, from any category. Companies find you by these.', 'quest-core' ); ?></span>
			<?php
			$chosen = array_map( 'intval', (array) ( $val( 'specialties' ) ?: array() ) );
			foreach ( $groups as $group ) :
				$terms   = array_merge( $group['specialties'], $group['occupations'] );
				$has_one = (bool) array_intersect( $chosen, wp_list_pluck( $terms, 'term_id' ) );
				?>
				<details class="q-group" <?php echo $has_one ? 'open' : ''; ?>>
					<summary><?php echo esc_html( $group['term']->name ); ?></summary>
					<div class="q-chips">
						<?php foreach ( $terms as $term ) : ?>
							<label class="q-chip">
								<input type="checkbox" name="specialties[]" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $chosen, true ) ); ?>>
								<span><?php echo esc_html( $term->name ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endforeach; ?>
			<?php $field = 'specialties'; include __DIR__ . '/_error.php'; ?>
		</fieldset>

		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'One-line headline (optional)', 'quest-core' ); ?></span>
			<input type="text" name="headline" maxlength="120" value="<?php echo esc_attr( $val( 'headline' ) ); ?>" placeholder="<?php esc_attr_e( 'Motion designer who makes brands move', 'quest-core' ); ?>">
		</label>

	<?php elseif ( 'company' === $role ) : ?>

		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Company name', 'quest-core' ); ?></span>
			<input type="text" name="company" value="<?php echo esc_attr( $val( 'company' ) ); ?>" required>
			<?php $field = 'company'; include __DIR__ . '/_error.php'; ?>
		</label>

		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Website (optional)', 'quest-core' ); ?></span>
			<input type="url" name="website" value="<?php echo esc_attr( $val( 'website' ) ); ?>" placeholder="https://">
		</label>

		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Industry (optional)', 'quest-core' ); ?></span>
			<input type="text" name="industry" value="<?php echo esc_attr( $val( 'industry' ) ); ?>" placeholder="<?php esc_attr_e( 'Fashion, food, tech, agency…', 'quest-core' ); ?>">
		</label>

		<fieldset class="q-field">
			<legend class="q-field__label"><?php esc_html_e( 'Company size', 'quest-core' ); ?></legend>
			<div class="q-chips">
				<?php foreach ( Quest_Accounts::company_sizes() as $key => $label ) : ?>
					<label class="q-chip">
						<input type="radio" name="size" value="<?php echo esc_attr( $key ); ?>" <?php checked( $val( 'size' ), $key ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php $field = 'size'; include __DIR__ . '/_error.php'; ?>
		</fieldset>

	<?php endif; ?>

	<fieldset class="q-field">
		<legend class="q-field__label"><?php esc_html_e( 'Languages you speak', 'quest-core' ); ?></legend>
		<div class="q-chips">
			<?php
			$langs = (array) ( $val( 'languages' ) ?: array() );
			foreach ( Quest_Accounts::languages() as $code => $label ) :
				?>
				<label class="q-chip">
					<input type="checkbox" name="languages[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $langs, true ) ); ?>>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php $field = 'languages'; include __DIR__ . '/_error.php'; ?>
	</fieldset>

	<div class="q-row">
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Country', 'quest-core' ); ?></span>
			<input type="text" name="country" value="<?php echo esc_attr( $val( 'country' ) ); ?>" autocomplete="country-name">
		</label>
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'City', 'quest-core' ); ?></span>
			<input type="text" name="city" value="<?php echo esc_attr( $val( 'city' ) ); ?>" autocomplete="address-level2">
		</label>
	</div>

	<?php wp_nonce_field( 'quest_onboarding', '_quest_nonce' ); ?>
	<input type="hidden" name="quest_action" value="onboarding">
	<button type="submit" class="q-btn q-btn--wide"><?php esc_html_e( 'Complete the tutorial quest', 'quest-core' ); ?></button>
</form>
