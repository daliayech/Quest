<?php
/**
 * Edit profile → Audience tab (every account type). Vars from profile-edit.php: $uid, $nonce.
 */
defined( 'ABSPATH' ) || exit;

if ( ! Quest_Audience::unlocked( $uid ) ) :
	$said_no = 'no' === Quest_Audience::social_answer( $uid );
	?>
	<!-- Audience (locked until they say they use social media) -->
	<section id="audience" class="q-card q-tabpanel" role="tabpanel">
		<?php include QUEST_CORE_DIR . 'templates/partials/audience-gate.php'; ?>
	</section>
	<?php
	return;
endif;

$aud      = Quest_Audience::data( $uid );
$status   = Quest_Audience::status( $uid );
$verified = Quest_Audience::approved( $uid );
$links    = Quest_Social_Links::working( $uid );
$proofs   = Quest_Audience::proofs( $uid );
$note     = (string) get_user_meta( $uid, 'quest_audience_note', true );
$n_input  = fn( string $name, int $value, string $label, int $max = 0 ) => '<input type="number" min="0"' . ( $max ? ' max="' . $max . '"' : '' ) . ' step="1" inputmode="numeric" name="' . esc_attr( $name ) . '" value="' . ( $value ? esc_attr( (string) $value ) : '' ) . '" aria-label="' . esc_attr( $label ) . '">';
?>
<!-- Audience -->
<section id="audience" class="q-card q-tabpanel" role="tabpanel">
	<h2><?php esc_html_e( 'Your audience', 'quest-core' ); ?></h2>
	<p class="q-muted"><?php esc_html_e( 'Show how many people follow you. Companies look at creators’ numbers when they pick who to hire, and brands show theirs to attract creators. Add your numbers and screenshots from each app’s analytics: Quest checks them, then they show on your profile with a Verified tick.', 'quest-core' ); ?></p>

	<?php if ( 'pending' === $status ) : ?>
		<p class="q-aud-status q-aud-status--pending" role="status"><strong><?php esc_html_e( 'Waiting for review.', 'quest-core' ); ?></strong> <?php echo $verified ? esc_html__( 'Your profile shows your last approved numbers until then.', 'quest-core' ) : esc_html__( 'Your audience shows on your profile once it is approved.', 'quest-core' ); ?></p>
	<?php elseif ( 'verified' === $status && $verified ) : ?>
		<?php /* translators: %s: date */ ?>
		<p class="q-aud-status q-aud-status--verified" role="status"><strong><?php esc_html_e( 'Verified.', 'quest-core' ); ?></strong> <?php echo esc_html( sprintf( __( 'Approved on %s. Changing a number sends it for review again.', 'quest-core' ), wp_date( get_option( 'date_format' ), $verified['at'] ) ) ); ?></p>
	<?php elseif ( 'rejected' === $status ) : ?>
		<p class="q-aud-status q-aud-status--rejected" role="status"><strong><?php esc_html_e( 'Not approved.', 'quest-core' ); ?></strong> <?php echo $note ? esc_html( $note ) : esc_html__( 'Check that your screenshots show the same numbers, then send again.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<?php include QUEST_CORE_DIR . 'templates/partials/social-links.php'; ?>

	<form method="post" enctype="multipart/form-data" data-main-form>
		<fieldset class="q-field">
			<legend class="q-field__label"><?php esc_html_e( 'Platforms', 'quest-core' ); ?></legend>
			<span class="q-field__hint"><?php esc_html_e( 'Fill in only the platforms you use. Average views and watch time are per post or video, over the last 30 days.', 'quest-core' ); ?></span>
			<div class="q-aud-table" role="table">
				<div class="q-aud-table__row q-aud-table__head" role="row">
					<span role="columnheader"><?php esc_html_e( 'Platform', 'quest-core' ); ?></span>
					<span role="columnheader"><?php esc_html_e( 'Username', 'quest-core' ); ?></span>
					<span role="columnheader"><?php esc_html_e( 'Followers', 'quest-core' ); ?></span>
					<span role="columnheader"><?php esc_html_e( 'Avg views', 'quest-core' ); ?></span>
					<span role="columnheader"><?php esc_html_e( 'Avg watch time (seconds)', 'quest-core' ); ?></span>
				</div>
				<?php foreach ( Quest_Audience::platforms() as $slug => $label ) :
					$p    = $aud['platforms'][ $slug ] ?? array( 'handle' => '', 'followers' => 0, 'views' => 0, 'watch' => 0 );
					$base = 'audience[platforms][' . $slug . ']';
					if ( isset( $links[ $slug ] ) ) :
						$l = $links[ $slug ];
						?>
						<div class="q-aud-table__row" role="row">
							<span class="q-aud-table__name" role="rowheader"><?php echo esc_html( $label ); ?></span>
							<span role="cell">@<?php echo esc_html( $l['handle'] ); ?></span>
							<span role="cell"><?php echo esc_html( number_format_i18n( $l['data']['followers'] ) ); ?></span>
							<span role="cell"><?php echo $l['data']['views'] ? esc_html( number_format_i18n( $l['data']['views'] ) ) : '—'; ?></span>
							<span role="cell"><?php echo $l['data']['watch'] ? esc_html( number_format_i18n( $l['data']['watch'] ) ) : '—'; ?></span>
						</div>
						<?php
						continue;
					endif;
					?>
					<div class="q-aud-table__row" role="row">
						<span class="q-aud-table__name" role="rowheader"><?php echo esc_html( $label ); ?></span>
						<span role="cell"><input type="text" maxlength="60" name="<?php echo esc_attr( $base ); ?>[handle]" value="<?php echo esc_attr( $p['handle'] ); ?>" placeholder="@" aria-label="<?php /* translators: %s: platform */ echo esc_attr( sprintf( __( '%s username', 'quest-core' ), $label ) ); ?>"></span>
						<?php /* translators: %s: platform */ ?>
						<span role="cell"><?php echo $n_input( $base . '[followers]', $p['followers'], sprintf( __( '%s followers', 'quest-core' ), $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<?php /* translators: %s: platform */ ?>
						<span role="cell"><?php echo $n_input( $base . '[views]', $p['views'], sprintf( __( '%s average views', 'quest-core' ), $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<?php /* translators: %s: platform */ ?>
						<span role="cell"><?php echo $n_input( $base . '[watch]', $p['watch'], sprintf( __( '%s average watch time in seconds', 'quest-core' ), $label ), 36000 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="q-aud-groups">
			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Top countries', 'quest-core' ); ?></legend>
				<?php for ( $i = 0; $i < Quest_Audience::MAX_COUNTRIES; $i++ ) :
					$c = $aud['countries'][ $i ] ?? array( 'name' => '', 'pct' => 0 );
					?>
					<div class="q-aud-pct">
						<?php /* translators: %d: position */ ?>
						<input type="text" maxlength="60" name="audience[countries][<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $c['name'] ); ?>" placeholder="<?php echo 0 === $i ? esc_attr__( 'e.g. Tunisia', 'quest-core' ) : ''; ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Country %d', 'quest-core' ), $i + 1 ) ); ?>">
						<?php /* translators: %d: position */ ?>
						<?php echo $n_input( 'audience[countries][' . $i . '][pct]', $c['pct'], sprintf( __( 'Country %d share in percent', 'quest-core' ), $i + 1 ), 100 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="q-aud-pct__unit">%</span>
					</div>
				<?php endfor; ?>
			</fieldset>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Age ranges', 'quest-core' ); ?></legend>
				<?php foreach ( Quest_Audience::age_bands() as $band ) : ?>
					<div class="q-aud-pct">
						<span class="q-aud-pct__label"><?php echo esc_html( $band ); ?></span>
						<?php /* translators: %s: age range */ ?>
						<?php echo $n_input( 'audience[ages][' . $band . ']', (int) ( $aud['ages'][ $band ] ?? 0 ), sprintf( __( 'Ages %s in percent', 'quest-core' ), $band ), 100 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="q-aud-pct__unit">%</span>
					</div>
				<?php endforeach; ?>
			</fieldset>

			<fieldset class="q-field">
				<legend class="q-field__label"><?php esc_html_e( 'Gender', 'quest-core' ); ?></legend>
				<?php foreach ( Quest_Audience::genders() as $key => $label ) : ?>
					<div class="q-aud-pct">
						<span class="q-aud-pct__label"><?php echo esc_html( $label ); ?></span>
						<?php /* translators: %s: gender */ ?>
						<?php echo $n_input( 'audience[gender][' . $key . ']', (int) ( $aud['gender'][ $key ] ?? 0 ), sprintf( __( '%s in percent', 'quest-core' ), $label ), 100 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="q-aud-pct__unit">%</span>
					</div>
				<?php endforeach; ?>
			</fieldset>
		</div>

		<fieldset class="q-field">
			<legend class="q-field__label"><?php esc_html_e( 'Proof screenshots', 'quest-core' ); ?></legend>
			<?php if ( $proofs ) : ?>
				<div class="q-aud-proofs">
					<?php foreach ( $proofs as $id ) : ?>
						<label class="q-aud-proof">
							<?php echo wp_get_attachment_image( $id, 'medium', false, array( 'class' => 'q-aud-proof__img', 'alt' => '' ) ); ?>
							<span class="q-check"><input type="checkbox" name="remove_proof[]" value="<?php echo (int) $id; ?>"> <span><?php esc_html_e( 'Remove', 'quest-core' ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( count( $proofs ) < Quest_Audience::MAX_PROOFS ) : ?>
				<input type="file" name="proofs[]" accept="image/jpeg,image/png,image/webp" multiple>
			<?php endif; ?>
			<?php /* translators: %d: maximum number of screenshots */ ?>
			<span class="q-field__hint"><?php echo esc_html( sprintf( __( 'Screenshots of each app’s analytics page showing your followers, views, countries and ages. Only Quest staff see them. Up to %d images, 5 MB each.', 'quest-core' ), Quest_Audience::MAX_PROOFS ) ); ?></span>
		</fieldset>

		<?php echo $nonce( 'profile_audience' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<button class="q-btn" type="submit" data-unsaved="<?php esc_attr_e( 'Unsaved changes: click to send', 'quest-core' ); ?>" data-saving="<?php esc_attr_e( 'Sending…', 'quest-core' ); ?>"><?php esc_html_e( 'Save and send for review', 'quest-core' ); ?></button>
	</form>
</section>
