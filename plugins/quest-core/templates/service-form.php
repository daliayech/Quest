<?php
/**
 * New service / edit service. /services/new/ and /services/{id}/edit/
 * A theme can override this file with quest/service-form.php.
 */

defined( 'ABSPATH' ) || exit;

$uid    = get_current_user_id();
$id     = 'new' === get_query_var( Quest_Services::QUERY_VAR ) ? 0 : absint( get_query_var( Quest_Services::QUERY_VAR ) );
$old    = Quest_Services::take_old( $uid );
$notice = Quest_Profiles::take_notice();
$tiers  = Quest_Services::tiers();
$saved  = $id ? (array) get_post_meta( $id, '_s_packages', true ) : array();
// Started from one of the creator's Solo quests (/services/new/?from_solo=ID).
$solo   = $id ? null : Quest_Services::solo_source( absint( $_GET['from_solo'] ?? 0 ), $uid ); // phpcs:ignore WordPress.Security.NonceVerification
$made   = $solo ? Quest_Services::made_from_solo( $solo->ID ) : 0;
$copy   = $solo ? array_map( 'intval', (array) ( $old['copy'] ?? wp_list_pluck( Quest_Solo::gallery( $solo->ID ), 'id' ) ) ) : array();

if ( $old ) {
	$v = array(
		'title' => $old['title'], 'text' => $old['text'], 'req' => $old['req'], 'specialty' => (int) $old['specialty'],
		'tools' => $old['tools'], 'live' => ! empty( $old['live'] ), 'pk' => array(),
	);
	foreach ( $old['pk'] as $tier => $p ) {
		$v['pk'][ $tier ] = array( 'on' => ! empty( $p['on'] ), 'name' => $p['name'], 'desc' => $p['desc'], 'price' => $p['price_raw'], 'days' => $p['days'] ?: '', 'revisions' => $p['revisions'] );
	}
} else {
	$post = $id ? get_post( $id ) : null;
	$v    = array(
		'title'     => $post ? $post->post_title : ( $solo ? Quest_Solo::title( $solo->ID ) : '' ),
		'text'      => $post ? $post->post_content : ( $solo ? (string) $solo->post_content : '' ),
		'req'       => $id ? (string) get_post_meta( $id, '_s_requirements', true ) : '',
		'specialty' => $id ? (int) get_post_meta( $id, '_s_specialty', true ) : ( $solo && Quest_Solo::specialty( $solo->ID ) ? (int) Quest_Solo::specialty( $solo->ID )->term_id : 0 ),
		'tools'     => $id ? implode( ', ', Quest_Services::tools( $id ) ) : ( $solo ? implode( ', ', Quest_Solo::tools( $solo->ID ) ) : '' ),
		'live'      => $post ? 'publish' === $post->post_status : true,
		'pk'        => array(),
	);
	$defaults = array( 'basic' => array( 3, 1 ), 'standard' => array( 5, 2 ), 'premium' => array( 7, 3 ) );
	foreach ( $tiers as $tier => $label ) {
		$p                 = $saved[ $tier ] ?? null;
		$v['pk'][ $tier ] = array(
			'on'        => (bool) $p || ( ! $id && 'basic' === $tier ),
			'name'      => $p['name'] ?? '',
			'desc'      => $p['desc'] ?? '',
			'price'     => $p ? rtrim( rtrim( number_format( $p['price'] / Quest_Finances::MINOR, 3, '.', '' ), '0' ), '.' ) : '',
			'days'      => $p['days'] ?? $defaults[ $tier ][0],
			'revisions' => $p['revisions'] ?? $defaults[ $tier ][1],
		);
	}
}
$gallery = $id ? Quest_Services::gallery( $id ) : array();

get_header();
?>
<div class="q-svcform">
	<nav class="q-sc__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'quest-core' ); ?>">
		<a href="<?php echo esc_url( Quest_Orders::url( 0, array( 'side' => 'selling' ) ) ); ?>"><?php esc_html_e( 'My services', 'quest-core' ); ?></a>
		<span aria-hidden="true">/</span>
		<span><?php echo $id ? esc_html__( 'Edit service', 'quest-core' ) : esc_html__( 'New service', 'quest-core' ); ?></span>
	</nav>
	<header class="q-sc__head">
		<h1><?php echo $id ? esc_html__( 'Edit your service', 'quest-core' ) : esc_html__( 'Offer a service', 'quest-core' ); ?></h1>
		<p class="q-sc__sub"><?php esc_html_e( 'Say what you do, show your best work and set up to three packages. Buyers pay when they order; Quest holds the money until they accept your delivery.', 'quest-core' ); ?></p>
	</header>

	<?php if ( $solo ) : ?>
		<p class="q-svcform__from" role="status">
			<?php
			/* translators: %s: Solo quest title */
			echo esc_html( sprintf( __( 'Made from your Solo quest “%s”. We filled in its title, specialty, tools, description and images. Your Solo quest stays as it is.', 'quest-core' ), Quest_Solo::title( $solo->ID ) ) );
			?>
			<?php if ( $made ) : ?>
				<br><?php esc_html_e( 'You already made a service from it:', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Services::url( $made ) ); ?>"><?php echo esc_html( get_post_field( 'post_title', $made ) ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $old['errors'] ) ) : ?>
		<div class="q-alert" role="alert"><ul><?php foreach ( $old['errors'] as $e ) : ?><li><?php echo esc_html( $e ); ?></li><?php endforeach; ?></ul></div>
	<?php elseif ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<form method="post" enctype="multipart/form-data" class="q-svcform__form">
		<?php wp_nonce_field( 'quest_service_save', '_quest_nonce' ); ?>
		<input type="hidden" name="quest_action" value="service_save">
		<input type="hidden" name="service_id" value="<?php echo (int) $id; ?>">
		<?php if ( $solo ) : ?><input type="hidden" name="from_solo" value="<?php echo (int) $solo->ID; ?>"><?php endif; ?>

		<section class="q-panel q-svcform__sec">
			<h2 class="q-panel__title"><?php esc_html_e( 'Overview', 'quest-core' ); ?></h2>
			<label class="q-field"><span><?php esc_html_e( 'Title', 'quest-core' ); ?></span>
				<input type="text" name="s_title" maxlength="<?php echo (int) Quest_Services::MAX_TITLE; ?>" required value="<?php echo esc_attr( $v['title'] ); ?>" placeholder="<?php esc_attr_e( 'I will design a minimal logo for your brand', 'quest-core' ); ?>">
				<small class="q-muted"><?php esc_html_e( 'Start with “I will…”, like on the Showcase cards.', 'quest-core' ); ?></small></label>
			<label class="q-field"><span><?php esc_html_e( 'Specialty', 'quest-core' ); ?></span>
				<select name="s_specialty" required>
					<option value=""><?php esc_html_e( 'Pick one…', 'quest-core' ); ?></option>
					<?php foreach ( Quest_Specialties::grouped() as $g ) : ?>
						<optgroup label="<?php echo esc_attr( $g['term']->name ); ?>">
							<?php foreach ( $g['specialties'] as $s ) : ?><option value="<?php echo (int) $s->term_id; ?>" <?php selected( $v['specialty'], $s->term_id ); ?>><?php echo esc_html( $s->name ); ?></option><?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select></label>
			<label class="q-field"><span><?php esc_html_e( 'Tools you use', 'quest-core' ); ?> <span class="q-muted q-small"><?php esc_html_e( '(optional, separated by commas)', 'quest-core' ); ?></span></span>
				<input type="text" name="s_tools" value="<?php echo esc_attr( $v['tools'] ); ?>" placeholder="<?php esc_attr_e( 'Figma, Illustrator', 'quest-core' ); ?>"></label>
			<label class="q-field"><span><?php esc_html_e( 'Description', 'quest-core' ); ?></span>
				<textarea name="s_text" rows="7" maxlength="<?php echo (int) Quest_Services::MAX_TEXT; ?>" required placeholder="<?php esc_attr_e( 'What you do, how you work, what the buyer gets.', 'quest-core' ); ?>"><?php echo esc_textarea( $v['text'] ); ?></textarea></label>
		</section>

		<section class="q-panel q-svcform__sec">
			<h2 class="q-panel__title"><?php esc_html_e( 'Packages', 'quest-core' ); ?></h2>
			<p class="q-muted q-small"><?php esc_html_e( 'Basic is required. Tick Standard and Premium to offer them too. Prices are in TND.', 'quest-core' ); ?></p>
			<div class="q-svcform__pkgs">
				<?php foreach ( $tiers as $tier => $label ) :
					$p = $v['pk'][ $tier ];
					?>
					<fieldset class="q-svcform__pkg" data-q-pkg>
						<legend>
							<?php if ( 'basic' === $tier ) : ?>
								<b><?php echo esc_html( $label ); ?></b>
							<?php else : ?>
								<label class="q-svcform__on"><input type="checkbox" name="pk[<?php echo esc_attr( $tier ); ?>][on]" value="1" <?php checked( $p['on'] ); ?> data-q-pkg-on> <b><?php echo esc_html( $label ); ?></b></label>
							<?php endif; ?>
						</legend>
						<div class="q-svcform__pkgbody">
							<label class="q-field"><span><?php esc_html_e( 'Package name', 'quest-core' ); ?></span>
								<input type="text" name="pk[<?php echo esc_attr( $tier ); ?>][name]" maxlength="40" value="<?php echo esc_attr( $p['name'] ); ?>" placeholder="<?php echo esc_attr( $label ); ?>"></label>
							<label class="q-field"><span><?php esc_html_e( 'What the buyer gets', 'quest-core' ); ?></span>
								<textarea name="pk[<?php echo esc_attr( $tier ); ?>][desc]" rows="3" maxlength="300"><?php echo esc_textarea( $p['desc'] ); ?></textarea></label>
							<label class="q-field"><span><?php esc_html_e( 'Price (TND)', 'quest-core' ); ?></span>
								<input type="number" name="pk[<?php echo esc_attr( $tier ); ?>][price]" min="<?php echo (int) Quest_Services::MIN_PRICE; ?>" max="<?php echo (int) Quest_Services::MAX_PRICE; ?>" step="0.5" inputmode="decimal" value="<?php echo esc_attr( (string) $p['price'] ); ?>"></label>
							<label class="q-field"><span><?php esc_html_e( 'Delivery (days)', 'quest-core' ); ?></span>
								<input type="number" name="pk[<?php echo esc_attr( $tier ); ?>][days]" min="1" max="<?php echo (int) Quest_Services::MAX_DAYS; ?>" step="1" value="<?php echo esc_attr( (string) $p['days'] ); ?>"></label>
							<label class="q-field"><span><?php esc_html_e( 'Revisions', 'quest-core' ); ?></span>
								<select name="pk[<?php echo esc_attr( $tier ); ?>][revisions]">
									<?php for ( $r = 0; $r <= 10; $r++ ) : ?><option value="<?php echo (int) $r; ?>" <?php selected( (int) $p['revisions'], $r ); ?>><?php echo (int) $r; ?></option><?php endfor; ?>
									<option value="u" <?php selected( (int) $p['revisions'], -1 ); ?>><?php esc_html_e( 'Unlimited', 'quest-core' ); ?></option>
								</select></label>
						</div>
					</fieldset>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="q-panel q-svcform__sec">
			<h2 class="q-panel__title"><?php esc_html_e( 'Gallery', 'quest-core' ); ?></h2>
			<?php if ( $solo ) : ?>
				<p class="q-muted q-small"><?php esc_html_e( 'From your Solo quest. Untick any you don\'t want; the ticked ones are copied to the service.', 'quest-core' ); ?></p>
				<ul class="q-svcform__gallery" role="list">
					<?php foreach ( Quest_Solo::gallery( $solo->ID ) as $m ) : ?>
						<li>
							<?php if ( 'video' === $m['type'] ) : ?><video src="<?php echo esc_url( $m['url'] ); ?>#t=0.5" muted preload="metadata"></video><?php else : ?><img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $m['id'], 'medium' ) ?: $m['url'] ); ?>" alt=""><?php endif; ?>
							<label class="q-small"><input type="checkbox" name="s_copy[]" value="<?php echo (int) $m['id']; ?>" <?php checked( in_array( (int) $m['id'], $copy, true ) ); ?>> <?php esc_html_e( 'Use', 'quest-core' ); ?></label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $gallery ) : ?>
				<ul class="q-svcform__gallery" role="list">
					<?php foreach ( $gallery as $m ) : ?>
						<li>
							<?php if ( 'video' === $m['type'] ) : ?><video src="<?php echo esc_url( $m['full'] ); ?>#t=0.5" muted preload="metadata"></video><?php else : ?><img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $m['id'], 'medium' ) ?: $m['url'] ); ?>" alt=""><?php endif; ?>
							<label class="q-small"><input type="checkbox" name="s_remove[]" value="<?php echo (int) $m['id']; ?>"> <?php esc_html_e( 'Remove', 'quest-core' ); ?></label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<label class="q-field"><span><?php /* translators: %d: max files */ echo esc_html( sprintf( __( 'Add images or a video (up to %d in all)', 'quest-core' ), Quest_Services::MAX_IMAGES ) ); ?></span>
				<input type="file" name="s_media[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm"<?php echo ( $gallery || $solo ) ? '' : ' required'; ?>>
				<small class="q-muted"><?php /* translators: 1: image MB, 2: video MB */ echo esc_html( sprintf( __( 'Images up to %1$d MB, videos (MP4 or WebM) up to %2$d MB. The first one is the cover; a video always goes first.', 'quest-core' ), Quest_Feed::IMAGE_MB, Quest_Feed::VIDEO_MB ) ); ?></small></label>
		</section>

		<section class="q-panel q-svcform__sec">
			<h2 class="q-panel__title"><?php esc_html_e( 'What you need from the buyer', 'quest-core' ); ?></h2>
			<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'What you need from the buyer', 'quest-core' ); ?></span>
				<textarea name="s_requirements" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'For example: your brand name, colours you like, examples you love.', 'quest-core' ); ?>"><?php echo esc_textarea( $v['req'] ); ?></textarea>
				<small class="q-muted"><?php esc_html_e( 'Buyers see this when they pay, and answer it in their brief.', 'quest-core' ); ?></small></label>
		</section>

		<div class="q-svcform__foot">
			<label class="q-check"><input type="checkbox" name="s_live" value="1" <?php checked( $v['live'] ); ?>> <span><?php esc_html_e( 'Live on the Showcase (untick to save it paused)', 'quest-core' ); ?></span></label>
			<button class="q-btn" type="submit"><?php echo $id ? esc_html__( 'Save service', 'quest-core' ) : esc_html__( 'Publish service', 'quest-core' ); ?></button>
		</div>
	</form>
</div>
<?php
get_footer();
