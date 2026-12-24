<?php
/**
 * Edit profile page. Vars: $user, $role, $notice.
 */
defined( 'ABSPATH' ) || exit;

$uid      = $user->ID;
$avatar   = Quest_Profiles::image_url( $uid, 'quest_avatar', 'thumbnail' );
$banner   = Quest_Profiles::image_url( $uid, 'quest_banner', 'medium_large' );
$links    = Quest_Profiles::links( $uid );
$cv_pdf   = Quest_Profiles::cv_pdf( $uid );
$hobbies  = Quest_Profiles::hobbies( $uid );
$diplomas = Quest_Profiles::diplomas( $uid );
$years    = Quest_Profiles::years_experience( $uid );
$layout   = Quest_Profiles::layout( $uid );
$accent   = Quest_Profiles::accent( $uid );
$items    = 'explorer' === $role ? array() : Quest_Portfolio::items( $uid );

$tabs = array( 'basics' => __( 'Basics', 'quest-core' ) );
if ( 'creator' === $role ) {
	$tabs['about'] = __( 'About', 'quest-core' );
}
if ( 'company' === $role ) {
	$tabs['company'] = __( 'Company', 'quest-core' ); // Details, "We hire for" and verification.
}
if ( 'explorer' !== $role ) {
	// Resume PDF (creators) + portfolio. Companies only have the portfolio part.
	$tabs['resume'] = 'company' === $role ? __( 'Portfolio', 'quest-core' ) : __( 'Resume', 'quest-core' );
}
$tabs['audience'] = __( 'Audience', 'quest-core' );
if ( class_exists( 'Quest_Copilot' ) && Quest_Copilot::can_use( $uid ) ) {
	$tabs['copilot'] = __( 'Co-pilot', 'quest-core' ); // built-in Quest AI or the member's own AI key
}
$tabs['look'] = __( 'Look', 'quest-core' );
$tabs['notifications'] = __( 'Notifications', 'quest-core' );
$tabs['account'] = __( 'Account', 'quest-core' );

$nonce = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">';
?>
<div class="q-edit">
	<div class="q-edit__head">
		<h1><?php esc_html_e( 'Edit profile', 'quest-core' ); ?></h1>
		<div class="q-edit__actions">
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Profiles::profile_url( $uid ) ); ?>"><?php esc_html_e( 'View my profile', 'quest-core' ); ?></a>
			<button type="button" class="q-btn q-edit__save" data-edit-save hidden
				data-label="<?php esc_attr_e( 'Save', 'quest-core' ); ?>"
				data-unsaved="<?php esc_attr_e( 'Save changes', 'quest-core' ); ?>"
				data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save', 'quest-core' ); ?></button>
		</div>
	</div>

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<nav class="q-tabs" role="tablist">
		<?php foreach ( $tabs as $key => $label ) : ?>
			<a class="q-tabs__tab" href="#<?php echo esc_attr( $key ); ?>" role="tab" data-tab="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<!-- Basics -->
	<section id="basics" class="q-card q-tabpanel" role="tabpanel">
		<form method="post" enctype="multipart/form-data" data-main-form>
			<div class="q-row">
				<div class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Profile photo', 'quest-core' ); ?></span>
					<?php if ( $avatar ) : ?>
						<img class="q-thumb q-thumb--round" src="<?php echo esc_url( $avatar ); ?>" alt="">
						<label class="q-check"><input type="checkbox" name="remove_avatar" value="1"> <span><?php esc_html_e( 'Remove photo', 'quest-core' ); ?></span></label>
					<?php endif; ?>
					<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
					<span class="q-field__hint"><?php esc_html_e( 'Square works best. Up to 5 MB.', 'quest-core' ); ?></span>
				</div>
				<div class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Banner', 'quest-core' ); ?></span>
					<?php if ( $banner ) : ?>
						<img class="q-thumb q-thumb--wide" src="<?php echo esc_url( $banner ); ?>" alt="">
						<label class="q-check"><input type="checkbox" name="remove_banner" value="1"> <span><?php esc_html_e( 'Remove banner', 'quest-core' ); ?></span></label>
					<?php endif; ?>
					<input type="file" name="banner" accept="image/jpeg,image/png,image/webp,image/gif">
					<span class="q-field__hint"><?php esc_html_e( 'Wide image, about 1500 × 400. Up to 5 MB.', 'quest-core' ); ?></span>
				</div>
				<div class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Banner video (optional)', 'quest-core' ); ?></span>
					<?php $bvideo = Quest_Profiles::banner_video( $uid ); ?>
					<?php if ( $bvideo ) : ?>
						<video class="q-thumb q-thumb--wide" src="<?php echo esc_url( $bvideo ); ?>" muted loop playsinline autoplay preload="metadata"></video>
						<label class="q-check"><input type="checkbox" name="remove_banner_video" value="1"> <span><?php esc_html_e( 'Remove video', 'quest-core' ); ?></span></label>
					<?php endif; ?>
					<input type="file" name="banner_video" accept="video/mp4,video/webm">
					<span class="q-field__hint"><?php esc_html_e( 'A short clip that loops behind your name, with no sound. MP4 or WebM, up to 20 MB. Your banner image shows while it loads.', 'quest-core' ); ?></span>
				</div>
			</div>

			<label class="q-field">
				<span class="q-field__label"><?php echo 'company' === $role ? esc_html__( 'Company name', 'quest-core' ) : esc_html__( 'Name', 'quest-core' ); ?></span>
				<input type="text" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" required>
			</label>

			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Headline', 'quest-core' ); ?></span>
				<input type="text" name="headline" maxlength="120" value="<?php echo esc_attr( (string) get_user_meta( $uid, 'quest_headline', true ) ); ?>">
			</label>

			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'About', 'quest-core' ); ?></span>
				<textarea name="bio" rows="5" maxlength="1500"><?php echo esc_textarea( (string) get_user_meta( $uid, 'description', true ) ); ?></textarea>
			</label>

			<?php if ( in_array( $role, array( 'creator', 'company' ), true ) ) : $contact = Quest_Profiles::contact( $uid ); ?>
				<fieldset class="q-field">
					<legend class="q-field__label"><?php esc_html_e( 'Contact (optional)', 'quest-core' ); ?></legend>
					<div class="q-contact-edit">
						<label class="q-field">
							<span class="q-field__label"><?php esc_html_e( 'Phone number', 'quest-core' ); ?></span>
							<input type="tel" name="contact_phone" maxlength="25" autocomplete="tel" placeholder="+216 22 123 456" value="<?php echo esc_attr( $contact['phone'] ); ?>">
						</label>
						<label class="q-field">
							<span class="q-field__label"><?php esc_html_e( 'Email', 'quest-core' ); ?></span>
							<input type="email" name="contact_email" maxlength="100" autocomplete="email" value="<?php echo esc_attr( $contact['email'] ); ?>">
						</label>
					</div>
					<span class="q-field__hint"><?php esc_html_e( 'Shown with your bio to people signed in to Quest, never to visitors without an account. The email can be different from the one you sign in with. Leave a box empty to hide it.', 'quest-core' ); ?></span>
				</fieldset>
			<?php endif; ?>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Social media (optional)', 'quest-core' ); ?></legend>
				<span class="q-field__hint"><?php esc_html_e( 'Paste the link to your profile, or just your @name. Shown with your bio. Leave a box empty to hide it.', 'quest-core' ); ?></span>
				<?php $q_socials = Quest_Socials::get( $uid ); ?>
				<div class="q-social-edit">
					<?php foreach ( Quest_Socials::platforms() as $slug => $p ) : ?>
						<label class="q-social-edit__row">
							<span class="q-social-edit__icon q-social--<?php echo esc_attr( $slug ); ?>"><?php echo Quest_Socials::icon( $slug, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<span class="screen-reader-text"><?php echo esc_html( $p[0] ); ?></span>
							<input type="text" name="social_<?php echo esc_attr( $slug ); ?>" maxlength="200" autocomplete="off" spellcheck="false" dir="ltr" placeholder="<?php echo esc_attr( $p[0] . ': @name' ); ?>" value="<?php echo esc_attr( $q_socials[ $slug ] ?? '' ); ?>">
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Websites (optional, up to 6)', 'quest-core' ); ?></legend>
				<span class="q-field__hint"><?php esc_html_e( 'Your site, shop, portfolio… Give each one a short name. Shown with your bio.', 'quest-core' ); ?></span>
				<?php for ( $i = 0; $i < 6; $i++ ) : ?>
					<div class="q-row q-row--tight">
						<input type="text" name="link_label[]" maxlength="40" placeholder="<?php esc_attr_e( 'Name, e.g. My shop', 'quest-core' ); ?>" value="<?php echo esc_attr( $links[ $i ]['label'] ?? '' ); ?>">
						<input type="url" name="link_url[]" placeholder="https://" value="<?php echo esc_attr( $links[ $i ]['url'] ?? '' ); ?>">
					</div>
				<?php endfor; ?>
			</fieldset>

			<p class="q-muted q-small">
				<?php esc_html_e( 'Occupation, specialties, languages and location:', 'quest-core' ); ?>
				<a href="<?php echo esc_url( Quest_Accounts::url( 'welcome' ) ); ?>"><?php esc_html_e( 'edit them here', 'quest-core' ); ?></a>
			</p>

			<?php echo $nonce( 'profile_basics' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save basics', 'quest-core' ); ?></button>
		</form>
	</section>

	<?php if ( isset( $tabs['about'] ) ) : ?>
	<!-- About -->
	<section id="about" class="q-card q-tabpanel" role="tabpanel">
		<form method="post" data-main-form>
			<div class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Specialties', 'quest-core' ); ?></span>
				<?php $skills = Quest_Profiles::specialties( $uid ); ?>
				<?php if ( $skills['occupation'] || $skills['specialties'] ) : ?>
					<div class="q-tags">
						<?php if ( $skills['occupation'] ) : ?><span class="q-tag q-tag--strong"><?php echo esc_html( $skills['occupation']->name ); ?></span><?php endif; ?>
						<?php foreach ( $skills['specialties'] as $term ) : ?><span class="q-tag"><?php echo esc_html( $term->name ); ?></span><?php endforeach; ?>
					</div>
				<?php endif; ?>
				<a class="q-small" href="<?php echo esc_url( Quest_Accounts::url( 'welcome' ) ); ?>"><?php esc_html_e( 'Change occupation and specialties', 'quest-core' ); ?></a>
			</div>

			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Years of experience', 'quest-core' ); ?></span>
				<input type="number" name="years_experience" min="0" max="60" step="1" inputmode="numeric" value="<?php echo null === $years ? '' : esc_attr( (string) $years ); ?>" class="q-input--short">
			</label>

			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Hobbies', 'quest-core' ); ?></span>
				<input type="text" name="hobbies" value="<?php echo esc_attr( implode( ', ', $hobbies ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Photography, Football, Gaming', 'quest-core' ); ?>">
				<?php /* translators: %d: maximum number of hobbies */ ?>
				<span class="q-field__hint"><?php echo esc_html( sprintf( __( 'Separate them with commas. Up to %d.', 'quest-core' ), Quest_Profiles::MAX_HOBBIES ) ); ?></span>
			</label>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Diplomas and certificates', 'quest-core' ); ?></legend>
				<?php
				$show = min( Quest_Profiles::MAX_DIPLOMAS, count( $diplomas ) + 2 );
				for ( $i = 0; $i < $show; $i++ ) :
					$row = $diplomas[ $i ] ?? array();
					$n   = 'diplomas[' . $i . ']';
					?>
					<div class="q-row q-row--diploma">
						<input type="text" name="<?php echo esc_attr( $n ); ?>[title]" maxlength="120" placeholder="<?php esc_attr_e( 'Diploma, e.g. Bachelor in Graphic Design', 'quest-core' ); ?>" value="<?php echo esc_attr( $row['title'] ?? '' ); ?>">
						<input type="text" name="<?php echo esc_attr( $n ); ?>[school]" maxlength="120" placeholder="<?php esc_attr_e( 'School or organisation', 'quest-core' ); ?>" value="<?php echo esc_attr( $row['school'] ?? '' ); ?>">
						<input type="number" name="<?php echo esc_attr( $n ); ?>[year]" min="1950" max="<?php echo esc_attr( (string) ( (int) wp_date( 'Y' ) + 6 ) ); ?>" placeholder="<?php esc_attr_e( 'Year', 'quest-core' ); ?>" value="<?php echo esc_attr( $row['year'] ?? '' ); ?>">
					</div>
				<?php endfor; ?>
				<span class="q-field__hint"><?php esc_html_e( 'Leave the first box empty to remove a row. Save to get more empty rows.', 'quest-core' ); ?></span>
			</fieldset>

			<?php echo $nonce( 'profile_about' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save about', 'quest-core' ); ?></button>
		</form>
	</section>
	<?php endif; ?>

	<?php if ( isset( $tabs['company'] ) ) : ?>
	<?php include QUEST_CORE_DIR . 'templates/partials/company-edit.php'; ?>
	<?php endif; ?>

	<?php if ( isset( $tabs['resume'] ) ) : ?>
	<!-- CV -->
	<section id="resume" class="q-card q-tabpanel" role="tabpanel">
		<?php if ( 'creator' === $role ) : ?>
		<h2><?php esc_html_e( 'Your resume', 'quest-core' ); ?></h2>
		<p class="q-muted"><?php esc_html_e( 'Upload your resume as a PDF. Quest reads it and shows it as a full page in the Resume tab of your profile, so clients can read it without downloading anything.', 'quest-core' ); ?></p>

		<?php if ( $cv_pdf ) : ?>
			<div class="q-cvfile">
				<span class="q-cvfile__icon" aria-hidden="true">PDF</span>
				<span class="q-cvfile__name"><?php echo esc_html( wp_basename( (string) get_attached_file( $cv_pdf ) ) ); ?></span>
				<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Profiles::cv_url( $uid ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See full page', 'quest-core' ); ?></a>
			</div>
		<?php endif; ?>

		<form method="post" enctype="multipart/form-data" class="q-stack">
			<label class="q-field">
				<span class="q-field__label"><?php echo $cv_pdf ? esc_html__( 'Replace with a new PDF', 'quest-core' ) : esc_html__( 'Choose your resume (PDF)', 'quest-core' ); ?></span>
				<input type="file" name="cv_pdf" accept="application/pdf" required>
				<span class="q-field__hint"><?php esc_html_e( 'PDF only, up to 10 MB.', 'quest-core' ); ?></span>
			</label>
			<?php echo $nonce( 'profile_cv' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to upload', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Uploading…', 'quest-core' ); ?>"><?php esc_html_e( 'Upload resume', 'quest-core' ); ?></button>
		</form>

		<?php if ( $cv_pdf ) : ?>
			<form method="post" class="q-stack">
				<input type="hidden" name="remove_cv_pdf" value="1">
				<?php echo $nonce( 'profile_cv' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<button class="q-btn q-btn--ghost q-btn--danger" type="submit"><?php esc_html_e( 'Remove resume', 'quest-core' ); ?></button>
			</form>
		<?php endif; ?>
		<?php endif; ?>

		<!-- Portfolio (was its own tab) -->
		<div class="q-edit__part">
		<h2><?php esc_html_e( 'Your portfolio website', 'quest-core' ); ?></h2>
		<p class="q-muted"><?php esc_html_e( 'Already have a portfolio site? Add it and visitors can scroll through it right on your profile, or click to open it.', 'quest-core' ); ?></p>
		<form method="post" class="q-row q-row--site">
			<input type="url" name="site" placeholder="https://yourportfolio.com" value="<?php echo esc_attr( (string) get_user_meta( $uid, 'quest_portfolio_site', true ) ); ?>" aria-label="<?php esc_attr_e( 'Portfolio website address', 'quest-core' ); ?>">
			<?php echo $nonce( 'portfolio_site' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Checking the website…', 'quest-core' ); ?>"><?php esc_html_e( 'Save website', 'quest-core' ); ?></button>
		</form>
		<p class="q-field__hint"><?php esc_html_e( 'Leave it empty and save to remove it.', 'quest-core' ); ?></p>

		<h2><?php esc_html_e( 'Add a piece', 'quest-core' ); ?></h2>
		<form method="post" enctype="multipart/form-data">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Title', 'quest-core' ); ?></span>
				<input type="text" name="title" maxlength="120" required>
			</label>
			<div class="q-row">
				<label class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Image', 'quest-core' ); ?></span>
					<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
					<span class="q-field__hint"><?php esc_html_e( 'Up to 8 MB.', 'quest-core' ); ?></span>
				</label>
				<label class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Or a video link', 'quest-core' ); ?></span>
					<input type="url" name="video" placeholder="<?php esc_attr_e( 'YouTube, Vimeo, TikTok…', 'quest-core' ); ?>">
				</label>
			</div>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Description (optional)', 'quest-core' ); ?></span>
				<textarea name="text" rows="3" maxlength="1000"></textarea>
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Website or project link (optional)', 'quest-core' ); ?></span>
				<input type="url" name="link" placeholder="https://">
				<span class="q-field__hint"><?php esc_html_e( 'With no image or video, Quest shows this website as the piece.', 'quest-core' ); ?></span>
			</label>
			<label class="q-check"><input type="checkbox" name="outside" value="1" checked> <span><?php esc_html_e( 'Done outside Quest', 'quest-core' ); ?></span></label>
			<?php echo $nonce( 'portfolio_add' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Add to portfolio', 'quest-core' ); ?></button>
		</form>

		<?php if ( $items ) : ?>
			<h2><?php esc_html_e( 'Your pieces', 'quest-core' ); ?></h2>
			<ul class="q-list">
				<?php foreach ( $items as $item ) : ?>
					<li class="q-list__row">
						<?php echo get_the_post_thumbnail( $item, 'thumbnail', array( 'class' => 'q-thumb' ) ); ?>
						<span><?php echo esc_html( get_the_title( $item ) ); ?></span>
						<form method="post" class="q-list__action">
							<input type="hidden" name="id" value="<?php echo esc_attr( $item->ID ); ?>">
							<?php echo $nonce( 'portfolio_delete' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<button class="q-btn q-btn--ghost q-btn--small" type="submit"><?php esc_html_e( 'Remove', 'quest-core' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		</div>
	</section>

	<?php endif; ?>

	<?php if ( isset( $tabs['audience'] ) ) : ?>
	<?php include QUEST_CORE_DIR . 'templates/partials/audience-edit.php'; ?>
	<?php endif; ?>

	<?php if ( isset( $tabs['copilot'] ) ) : ?>
	<!-- Co-pilot -->
	<section id="copilot" class="q-card q-tabpanel" role="tabpanel">
		<?php Quest_Copilot::render_settings( $uid ); ?>
	</section>
	<?php endif; ?>

	<!-- Look -->
	<section id="look" class="q-card q-tabpanel" role="tabpanel">
		<form method="post" data-main-form>
			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Layout', 'quest-core' ); ?></legend>
				<div class="q-layouts">
					<?php
					$names = array(
						'classic'  => array( __( 'Classic', 'quest-core' ), __( 'Info on the side, work in the middle.', 'quest-core' ) ),
						'showcase' => array( __( 'Showcase', 'quest-core' ), __( 'Big banner, your work takes the full width.', 'quest-core' ) ),
						'minimal'  => array( __( 'Minimal', 'quest-core' ), __( 'One clean centred column.', 'quest-core' ) ),
					);
					foreach ( $names as $key => list( $label, $hint ) ) :
						?>
						<label class="q-layout q-layout--<?php echo esc_attr( $key ); ?>">
							<input type="radio" name="layout" value="<?php echo esc_attr( $key ); ?>" <?php checked( $layout, $key ); ?>>
							<span class="q-layout__preview" aria-hidden="true"><i></i><i></i><i></i></span>
							<span class="q-choice__title"><?php echo esc_html( $label ); ?></span>
							<span class="q-choice__hint"><?php echo esc_html( $hint ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Accent colour', 'quest-core' ); ?></legend>
				<div class="q-swatches">
					<?php foreach ( Quest_Profiles::SWATCHES as $swatch ) : ?>
						<label class="q-swatch" style="--c: <?php echo esc_attr( $swatch ); ?>">
							<input type="radio" name="accent" value="<?php echo esc_attr( $swatch ); ?>" <?php checked( strtolower( $accent ), $swatch ); ?>>
							<span></span>
						</label>
					<?php endforeach; ?>
					<label class="q-swatch q-swatch--custom">
						<input type="radio" name="accent" value="custom" <?php checked( ! in_array( strtolower( $accent ), Quest_Profiles::SWATCHES, true ) ); ?> data-accent-custom-radio>
						<input type="color" name="accent_custom" value="<?php echo esc_attr( $accent ); ?>" data-accent-custom>
						<span class="q-small"><?php esc_html_e( 'Any colour', 'quest-core' ); ?></span>
					</label>
				</div>
			</fieldset>
			<p class="q-muted q-small"><?php esc_html_e( 'More layouts and effects unlock as you level up.', 'quest-core' ); ?></p>
			<?php echo $nonce( 'profile_look' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save look', 'quest-core' ); ?></button>
		</form>
	</section>

	<!-- Notifications -->
	<section id="notifications" class="q-card q-tabpanel" role="tabpanel">
		<form method="post" data-main-form>
			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Alerts and emails', 'quest-core' ); ?></legend>
				<p class="q-muted q-small"><?php esc_html_e( 'Pick what shows under the bell, and what we also email you when you haven’t read it on Quest within 10 minutes. You get at most one email per hour.', 'quest-core' ); ?></p>
				<?php
				$q_off  = Quest_Notify::off_groups( $uid );
				$q_moff = Quest_Mail::off_groups( $uid );
				?>
				<div class="q-notif-prefs">
					<?php
					$q_rows = Quest_Notify::groups( $role );
					if ( 'creator' === $role ) {
						$q_rows['reminders'] = array( __( 'Reminders', 'quest-core' ), __( 'Now and then, when you haven’t visited for a week: quests that are ready for you.', 'quest-core' ) );
					}
					$q_rows['messages'] = array( __( 'Private messages', 'quest-core' ), __( 'They always show on Messages. The email says who wrote, never what.', 'quest-core' ) );
					$q_rows['account']  = array( __( 'Your account', 'quest-core' ), __( 'Decisions by the Quest team, like company verification, disputes and warnings. They always show under the bell.', 'quest-core' ) );
					foreach ( $q_rows as $key => list( $label, $hint ) ) :
						?>
						<div class="q-notif-prefs__row" role="group" aria-labelledby="q-np-<?php echo esc_attr( $key ); ?>">
							<div><b id="q-np-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></b><span class="q-field__hint"><?php echo esc_html( $hint ); ?></span></div>
							<?php if ( isset( Quest_Notify::groups()[ $key ] ) ) : ?>
								<label class="q-check"><input type="checkbox" name="notify_on[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! in_array( $key, $q_off, true ) ); ?>> <span><?php echo esc_html_x( 'Bell', 'notification setting', 'quest-core' ); ?></span></label>
							<?php endif; ?>
							<label class="q-check q-notif-prefs__mail"><input type="checkbox" name="mail_on[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! in_array( $key, $q_moff, true ) ); ?>> <span><?php echo esc_html_x( 'Email', 'notification setting', 'quest-core' ); ?></span></label>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="q-muted q-small"><?php
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Emails go to %s. A group switched off under the bell is not emailed either.', 'quest-core' ), wp_get_current_user()->user_email ) );
				?></p>
			</fieldset>
			<?php echo $nonce( 'notify_prefs' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to save', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save notifications', 'quest-core' ); ?></button>
		</form>
	</section>

	<!-- Account -->
	<section id="account" class="q-card q-tabpanel" role="tabpanel">
		<h2><?php esc_html_e( 'Close my account', 'quest-core' ); ?></h2>
		<?php
		$q_open  = Quest_Closing::blockers( $uid );
		$q_coins = Quest_Coins::has_wallet( $uid ) ? Quest_Coins::balance( $uid ) : 0;
		if ( $q_open ) :
			?>
			<p><?php esc_html_e( 'You still have open work. Finish or cancel it first, then come back here.', 'quest-core' ); ?></p>
			<ul class="q-closing__open">
				<?php foreach ( $q_open as $b ) : ?>
					<li><a href="<?php echo esc_url( $b['url'] ); ?>"><?php echo esc_html( $b['text'] ); ?></a> <span class="q-pill"><?php echo esc_html( $b['state'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Your profile disappears from Quest right away. You then have %d days to change your mind: sign in and everything comes back. After that we delete it for good.', 'quest-core' ), Quest_Closing::UNDO_DAYS ) ); ?></p>
			<div class="q-closing__cols">
				<div>
					<h3><?php esc_html_e( 'We delete', 'quest-core' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Your profile, photos, resume and settings', 'quest-core' ); ?></li>
						<li><?php esc_html_e( 'Your posts, Solo quests, services and portfolio', 'quest-core' ); ?></li>
						<li><?php esc_html_e( 'Your XP, badges, coins and co-pilot chat', 'quest-core' ); ?></li>
					</ul>
				</div>
				<div>
					<h3><?php esc_html_e( 'We keep, under the name “Former member”', 'quest-core' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Messages, comments, reviews and work you sent to others', 'quest-core' ); ?></li>
						<li><?php esc_html_e( 'Finished quests and orders', 'quest-core' ); ?></li>
						<li><?php esc_html_e( 'Payments, for 10 years, as the law asks', 'quest-core' ); ?></li>
					</ul>
				</div>
			</div>
			<?php if ( $q_coins ) : ?>
				<p class="q-alert"><?php /* translators: %s: number of coins */ echo esc_html( sprintf( _n( 'You have %s coin, and it is lost when the account is deleted.', 'You have %s coins, and they are lost when the account is deleted.', $q_coins, 'quest-core' ), number_format_i18n( $q_coins ) ) ); ?> <a href="<?php echo esc_url( Quest_Legal::url( 'refunds' ) ); ?>"><?php esc_html_e( 'Which coins can be refunded', 'quest-core' ); ?></a></p>
			<?php endif; ?>
			<p class="q-muted q-small"><?php esc_html_e( 'Offers, snipes, pitches and unpaid orders that are waiting are closed now, even if you come back.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Legal::url( 'privacy' ) ); ?>"><?php esc_html_e( 'Privacy policy', 'quest-core' ); ?></a></p>
			<form method="post" class="q-closing__form">
				<label class="q-field">
					<span class="q-field__label"><?php esc_html_e( 'Your password', 'quest-core' ); ?></span>
					<input type="password" name="password" autocomplete="current-password" required>
				</label>
				<label class="q-check"><input type="checkbox" name="sure" value="1" required> <span><?php esc_html_e( 'I want to close my account.', 'quest-core' ); ?></span></label>
				<?php echo $nonce( 'account_close' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<button class="q-btn q-btn--danger" type="submit"><?php esc_html_e( 'Close my account', 'quest-core' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
</div>
