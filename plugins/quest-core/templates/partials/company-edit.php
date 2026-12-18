<?php
/**
 * Edit profile → Company tab: company details, "We hire for" and verification.
 * Expects from profile-edit.php: $uid, $nonce.
 */
defined( 'ABSPATH' ) || exit;

$c        = Quest_Companies::details( $uid );
$hire_ids = array_map( fn( $t ) => (int) $t->term_id, Quest_Companies::hires( $uid ) );
$groups   = Quest_Specialties::grouped();
$status   = Quest_Companies::status( $uid );
$verified = Quest_Companies::verified_copy( $uid );
$changed  = Quest_Companies::name_changed( $uid );
$note     = (string) get_user_meta( $uid, 'quest_company_note', true );
$reg      = (string) get_user_meta( $uid, 'quest_company_reg', true );
$doc      = Quest_Companies::doc( $uid );
?>
<!-- Company -->
<section id="company" class="q-card q-tabpanel" role="tabpanel">
	<h2><?php esc_html_e( 'Company details', 'quest-core' ); ?></h2>
	<p class="q-muted"><?php esc_html_e( 'Shown on your profile so creators know who they’d work with. Your name, logo and banner are in the Basics tab.', 'quest-core' ); ?></p>

	<form method="post" class="q-stack" data-main-form>
		<div class="q-row">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Industry', 'quest-core' ); ?></span>
				<input type="text" name="industry" maxlength="60" value="<?php echo esc_attr( $c['industry'] ); ?>" placeholder="<?php esc_attr_e( 'Fashion, food, tech, agency…', 'quest-core' ); ?>">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Website', 'quest-core' ); ?></span>
				<input type="text" inputmode="url" name="website" value="<?php echo esc_attr( $c['website'] ); ?>" placeholder="yourcompany.tn">
			</label>
		</div>

		<fieldset class="q-field">
			<legend class="q-field__label"><?php esc_html_e( 'Company size', 'quest-core' ); ?></legend>
			<div class="q-chips">
				<?php foreach ( Quest_Accounts::company_sizes() as $key => $label ) : ?>
					<label class="q-chip">
						<input type="radio" name="size" value="<?php echo esc_attr( $key ); ?>" <?php checked( $c['size'], $key ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="q-row">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'City', 'quest-core' ); ?></span>
				<input type="text" name="city" maxlength="60" value="<?php echo esc_attr( $c['city'] ); ?>" autocomplete="address-level2">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Country', 'quest-core' ); ?></span>
				<input type="text" name="country" maxlength="60" value="<?php echo esc_attr( $c['country'] ); ?>" autocomplete="country-name">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Founded (year)', 'quest-core' ); ?></span>
				<input type="number" name="founded" min="1800" max="<?php echo esc_attr( wp_date( 'Y' ) ); ?>" step="1" inputmode="numeric" class="q-input--short" value="<?php echo esc_attr( (string) ( $c['founded'] ?? '' ) ); ?>">
			</label>
		</div>

		<fieldset class="q-field q-specialties" data-max="<?php echo esc_attr( (string) Quest_Companies::MAX_HIRES ); ?>">
			<legend class="q-field__label">
				<?php esc_html_e( 'We hire for', 'quest-core' ); ?>
				<span class="q-counter"><span data-count><?php echo esc_html( (string) count( $hire_ids ) ); ?></span> / <?php echo esc_html( (string) Quest_Companies::MAX_HIRES ); ?></span>
			</legend>
			<span class="q-field__hint"><?php esc_html_e( 'The kinds of work you look for. Creators with these specialties will be suggested for your quests.', 'quest-core' ); ?></span>
			<?php foreach ( $groups as $group ) :
				$terms   = array_merge( $group['occupations'], $group['specialties'] );
				$has_one = (bool) array_intersect( $hire_ids, wp_list_pluck( $terms, 'term_id' ) );
				?>
				<details class="q-group" <?php echo $has_one ? 'open' : ''; ?>>
					<summary><?php echo esc_html( $group['term']->name ); ?></summary>
					<div class="q-chips">
						<?php foreach ( $terms as $term ) : ?>
							<label class="q-chip">
								<input type="checkbox" name="hires[]" value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $hire_ids, true ) ); ?>>
								<span><?php echo esc_html( $term->name ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</fieldset>

		<?php echo $nonce( 'company_details' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save company details', 'quest-core' ); ?></button>
	</form>

	<div class="q-edit__part" id="verify">
		<h2><?php esc_html_e( 'Verified company', 'quest-core' ); ?></h2>
		<p class="q-muted"><?php esc_html_e( 'Verified companies get a tick next to their name and can post paid Co-op quests. Send your registration number and a photo or PDF of your registration document. Only the Quest team sees them; they never appear on your profile.', 'quest-core' ); ?></p>

		<?php if ( $changed ) : ?>
			<p class="q-aud-status q-aud-status--pending" role="status"><strong><?php esc_html_e( 'Name changed.', 'quest-core' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %s: name that was approved */ __( 'You were verified as “%s”. Quest checks your new name before the tick comes back.', 'quest-core' ), $verified['name'] ) ); ?></p>
		<?php elseif ( 'pending' === $status ) : ?>
			<p class="q-aud-status q-aud-status--pending" role="status"><strong><?php esc_html_e( 'Waiting for review.', 'quest-core' ); ?></strong> <?php esc_html_e( 'Quest usually checks companies within 2 working days.', 'quest-core' ); ?></p>
		<?php elseif ( $verified && 'verified' === $status ) : ?>
			<p class="q-aud-status q-aud-status--verified" role="status"><strong><?php esc_html_e( 'Verified.', 'quest-core' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Approved on %s.', 'quest-core' ), wp_date( get_option( 'date_format' ), $verified['at'] ) ) ); ?></p>
		<?php elseif ( 'rejected' === $status ) : ?>
			<p class="q-aud-status q-aud-status--rejected" role="status"><strong><?php esc_html_e( 'Not approved.', 'quest-core' ); ?></strong> <?php echo $note ? esc_html( $note ) : esc_html__( 'Check that the name and number on the document match your profile, then send again.', 'quest-core' ); ?></p>
		<?php endif; ?>

		<?php if ( ! ( $verified && 'verified' === $status && ! $changed ) ) : ?>
		<form method="post" enctype="multipart/form-data" class="q-stack">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Registration number (matricule fiscal or RNE)', 'quest-core' ); ?></span>
				<input type="text" name="reg" maxlength="40" required value="<?php echo esc_attr( $reg ); ?>" placeholder="1234567/A/M/000" autocomplete="off" spellcheck="false">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php echo $doc ? esc_html__( 'Replace the document (optional)', 'quest-core' ) : esc_html__( 'Registration document', 'quest-core' ); ?></span>
				<input type="file" name="company_doc" accept="image/jpeg,image/png,image/webp,application/pdf" <?php echo $doc ? '' : 'required'; ?>>
				<span class="q-field__hint">
					<?php /* translators: %d: size in megabytes */ echo esc_html( sprintf( __( 'Photo or PDF, up to %d MB. The name on it must match your company name.', 'quest-core' ), Quest_Companies::DOC_MB ) ); ?>
					<?php if ( $doc ) : ?><?php echo esc_html( ' ' . sprintf( /* translators: %s: file name */ __( 'Already sent: %s', 'quest-core' ), $doc['name'] ) ); ?><?php endif; ?>
				</span>
			</label>
			<?php echo $nonce( 'company_verify' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn q-btn--amber" type="submit" data-saving="<?php esc_attr_e( 'Sending…', 'quest-core' ); ?>"><?php echo 'pending' === $status ? esc_html__( 'Send again', 'quest-core' ) : esc_html__( 'Send for verification', 'quest-core' ); ?></button>
		</form>
		<?php endif; ?>
	</div>
</section>
