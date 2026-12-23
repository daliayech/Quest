<?php
/**
 * Quest sheet: a company writes or edits a Co-op quest. /quests/new/ and /quests/{id}/edit/.
 */

defined( 'ABSPATH' ) || exit;

$uid     = get_current_user_id();
$post    = 'new' === get_query_var( 'quest_sheet' ) ? null : Quest_Quests::viewed(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$qid     = $post ? $post->ID : 0;
$old     = Quest_Quests::take_old( $uid );
$errors  = (array) ( $old['errors'] ?? array() );
$notice  = Quest_Profiles::take_notice();
$state   = $qid ? Quest_Quests::state( $qid ) : 'draft';
$verified = Quest_Companies::can_post_coop( $uid );
$groups  = Quest_Specialties::grouped();

// Creators who accepted must confirm any edit (Quest_Changes); a waiting proposal is edited in place.
$confirmers = $qid ? Quest_Changes::confirmers( $qid ) : array();
$proposal   = $qid ? Quest_Changes::pending( $qid ) : null;

// Values: what was just typed (after an error), else the waiting proposal, else the saved quest, else defaults.
$v = $old ?: ( $proposal ? $proposal['data'] : null ) ?: ( $qid ? array(
	'title'        => get_the_title( $qid ),
	'description'  => (string) $post->post_content,
	'deliverables' => (string) get_post_meta( $qid, '_q_deliverables', true ),
	'category'     => (int) get_post_meta( $qid, '_q_category', true ),
	'start'        => Quest_Quests::start( $qid ),
	'deadline'     => Quest_Quests::deadline( $qid ),
	'revisions'    => (int) get_post_meta( $qid, '_q_revisions', true ),
	'open'         => Quest_Quests::is_open( $qid ),
	'roles'        => array_values( Quest_Quests::roles( $qid ) ),
	'objectives'   => array_map( fn( $o ) => $o['label'], Quest_Quests::objectives( $qid ) ),
) : array(
	'title' => '', 'description' => '', 'deliverables' => '', 'category' => 0,
	'start' => '', 'deadline' => '', 'revisions' => 2, 'open' => true,
	'roles' => array(), 'objectives' => array(),
) );
$saved_roles = $qid ? Quest_Quests::roles( $qid ) : array();
$rows        = array_values( (array) $v['roles'] );
foreach ( (array) ( $v['remove'] ?? array() ) as $gone ) { // Roles ticked for removal still show, so they can be unticked.
	if ( isset( $saved_roles[ $gone ] ) && ! in_array( $gone, array_column( $rows, 'id' ), true ) ) {
		$rows[] = $saved_roles[ $gone ];
	}
}
$show_rows   = min( Quest_Quests::MAX_ROLES, max( 3, count( $rows ) + 1 ) );
$today       = Quest_Availability::today();

get_header();
?>
<div class="q-qsheet">
	<p class="q-solopage__crumb"><a href="<?php echo esc_url( $qid ? Quest_Quests::url( $qid ) : Quest_Quests::board_url() ); ?>"><?php echo esc_html( Quest_I18n::arrow( true ) ); ?> <?php echo $qid ? esc_html__( 'Back to the quest', 'quest-core' ) : esc_html__( 'Quest board', 'quest-core' ); ?></a></p>
	<h1><?php echo $qid ? esc_html__( 'Edit quest sheet', 'quest-core' ) : esc_html__( 'New Co-op quest', 'quest-core' ); ?></h1>
	<p class="q-muted"><?php esc_html_e( 'Describe the work, split it into roles with their pay, and list the objectives the team ticks off. You can save a draft and come back.', 'quest-core' ); ?></p>

	<?php if ( $errors ) : ?>
		<div class="q-alert" role="alert"><ul class="q-alert__list"><?php foreach ( $errors as $e ) : ?><li><?php echo esc_html( $e ); ?></li><?php endforeach; ?></ul></div>
	<?php elseif ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>
	<?php if ( ! $verified && 'draft' === $state ) : ?>
		<p class="q-aud-status q-aud-status--pending"><strong><?php esc_html_e( 'Drafts only for now.', 'quest-core' ); ?></strong> <?php esc_html_e( 'Only verified companies can publish Co-op quests.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url( 'company' ) ); ?>"><?php esc_html_e( 'Get verified', 'quest-core' ); ?></a></p>
	<?php endif; ?>

	<?php if ( $confirmers ) : ?>
		<p class="q-aud-status q-aud-status--pending"><strong><?php echo $proposal ? esc_html__( 'You are editing changes that are waiting for confirmation.', 'quest-core' ) : esc_html__( 'Creators already joined this quest.', 'quest-core' ); ?></strong>
			<?php /* translators: %s: creator names */ echo esc_html( sprintf( __( 'Any change you save is sent to %s to confirm. Nothing changes until they all do, and if one declines the quest stays as it was.', 'quest-core' ), implode( ', ', array_map( array( 'Quest_Quests', 'name' ), $confirmers ) ) ) ); ?></p>
	<?php endif; ?>

	<form method="post" class="q-card q-stack q-qsheet__form">
		<input type="hidden" name="quest_id" value="<?php echo (int) $qid; ?>">
		<?php wp_nonce_field( 'quest_coop_sheet', '_quest_nonce' ); ?>
		<input type="hidden" name="quest_action" value="coop_sheet">

		<h2 class="q-qsheet__step"><span>1</span> <?php esc_html_e( 'The quest', 'quest-core' ); ?></h2>
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Title', 'quest-core' ); ?></span>
			<input type="text" name="title" maxlength="120" required value="<?php echo esc_attr( (string) $v['title'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Ramadan promo video for our app', 'quest-core' ); ?>">
		</label>
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Category', 'quest-core' ); ?></span>
			<select name="category">
				<option value=""><?php esc_html_e( 'Choose one…', 'quest-core' ); ?></option>
				<?php foreach ( Quest_Quests::categories() as $cat ) : ?>
					<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php selected( (int) $v['category'], $cat->term_id ); ?>><?php echo esc_html( $cat->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Description', 'quest-core' ); ?></span>
			<textarea name="description" rows="6" maxlength="5000" placeholder="<?php esc_attr_e( 'What is it for, who is it for, what style you like, links to examples…', 'quest-core' ); ?>"><?php echo esc_textarea( (string) $v['description'] ); ?></textarea>
		</label>
		<label class="q-field">
			<span class="q-field__label"><?php esc_html_e( 'Deliverables', 'quest-core' ); ?></span>
			<textarea name="deliverables" rows="3" maxlength="2000" placeholder="<?php esc_attr_e( 'e.g. One 30-second video in 9:16 and 16:9, MP4, with subtitles', 'quest-core' ); ?>"><?php echo esc_textarea( (string) $v['deliverables'] ); ?></textarea>
		</label>

		<h2 class="q-qsheet__step"><span>2</span> <?php esc_html_e( 'Dates', 'quest-core' ); ?></h2>
		<div class="q-row">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Start', 'quest-core' ); ?></span>
				<input type="date" name="start" required min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( (string) $v['start'] ); ?>">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Deadline', 'quest-core' ); ?></span>
				<input type="date" name="deadline" required min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( (string) $v['deadline'] ); ?>">
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'Rounds of changes included', 'quest-core' ); ?></span>
				<input type="number" name="revisions" min="0" max="10" step="1" class="q-input--short" value="<?php echo esc_attr( (string) (int) $v['revisions'] ); ?>">
			</label>
		</div>
		<p class="q-field__hint"><?php esc_html_e( 'Creators who join have these days booked on their calendar.', 'quest-core' ); ?></p>

		<h2 class="q-qsheet__step"><span>3</span> <?php esc_html_e( 'Roles and pay', 'quest-core' ); ?></h2>
		<p class="q-field__hint"><?php esc_html_e( 'One row per creator you need. Each role has its own pay in TND. The total sets the quest size (Small, Medium, Large or Epic) and the XP.', 'quest-core' ); ?></p>
		<div class="q-roles-edit" data-q-roles>
			<div class="q-roles-edit__head" aria-hidden="true">
				<span><?php esc_html_e( 'Role', 'quest-core' ); ?></span><span><?php esc_html_e( 'Specialty', 'quest-core' ); ?></span><span><?php esc_html_e( 'Pay (TND)', 'quest-core' ); ?></span>
			</div>
			<?php for ( $i = 0; $i < $show_rows; $i++ ) :
				$r      = $rows[ $i ] ?? array();
				$rid    = (string) ( $r['id'] ?? '' );
				$locked = $rid && isset( $saved_roles[ $rid ] ) && 'open' !== $saved_roles[ $rid ]['status'] && ! ( $confirmers && 'accepted' === $saved_roles[ $rid ]['status'] );
				$taken  = $rid && isset( $saved_roles[ $rid ] ) && 'accepted' === $saved_roles[ $rid ]['status'] && $confirmers;
				$pay    = isset( $r['pay'] ) && (int) $r['pay'] > 0 ? rtrim( rtrim( number_format( (int) $r['pay'] / Quest_Finances::MINOR, 3, '.', '' ), '0' ), '.' ) : '';
				?>
				<div class="q-roles-edit__row<?php echo $locked ? ' is-locked' : ''; ?>">
					<input type="hidden" name="role_id[]" value="<?php echo esc_attr( $rid ); ?>">
					<label><span class="screen-reader-text"><?php esc_html_e( 'Role', 'quest-core' ); ?></span>
						<input type="text" name="role_title[]" maxlength="80" value="<?php echo esc_attr( (string) ( $r['title'] ?? '' ) ); ?>" placeholder="<?php echo 0 === $i ? esc_attr__( 'e.g. Video editor', 'quest-core' ) : ''; ?>"></label>
					<label><span class="screen-reader-text"><?php esc_html_e( 'Specialty', 'quest-core' ); ?></span>
						<select name="role_specialty[]"<?php echo $locked ? ' aria-disabled="true" tabindex="-1" class="is-locked"' : ''; ?>>
							<option value=""><?php esc_html_e( 'Any', 'quest-core' ); ?></option>
							<?php foreach ( $groups as $g ) : ?>
								<optgroup label="<?php echo esc_attr( $g['term']->name ); ?>">
									<?php foreach ( array_merge( $g['occupations'], $g['specialties'] ) as $t ) : ?>
										<option value="<?php echo esc_attr( (string) $t->term_id ); ?>" <?php selected( (int) ( $r['specialty'] ?? 0 ), $t->term_id ); ?>><?php echo esc_html( $t->name ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select></label>
					<label><span class="screen-reader-text"><?php esc_html_e( 'Pay (TND)', 'quest-core' ); ?></span>
						<input type="text" inputmode="decimal" name="role_pay[]" value="<?php echo esc_attr( $pay ); ?>" placeholder="0" <?php echo $locked ? 'readonly' : ''; ?> data-q-pay></label>
					<?php if ( $taken ) : ?>
						<span class="q-roles-edit__lock"><?php echo esc_html( sprintf( /* translators: %s: creator name */ __( '%s is on this role: changes need their OK', 'quest-core' ), Quest_Quests::name( (int) $saved_roles[ $rid ]['creator'] ) ) ); ?></span>
						<label class="q-check q-roles-edit__remove"><input type="checkbox" name="role_remove[]" value="<?php echo esc_attr( $rid ); ?>" <?php checked( in_array( $rid, (array) ( $v['remove'] ?? array() ), true ) ); ?>> <span><?php esc_html_e( 'Remove this role', 'quest-core' ); ?></span></label>
					<?php endif; ?>
					<?php if ( $locked ) : ?><span class="q-roles-edit__lock"><?php echo esc_html( sprintf( /* translators: %s: creator name */ __( 'Promised to %s', 'quest-core' ), Quest_Quests::name( (int) $saved_roles[ $rid ]['creator'] ) ) ); ?></span><?php endif; ?>
				</div>
			<?php endfor; ?>
			<p class="q-roles-edit__total"><?php esc_html_e( 'Total', 'quest-core' ); ?> <b class="q-num" data-q-total>—</b> <span class="q-muted" data-q-size></span></p>
			<script type="application/json" data-q-sizes><?php echo wp_json_encode( array_map( fn( $s ) => array( 'from' => $s['from'], 'label' => $s['label'], 'xp' => $s['xp'] ), array_values( Quest_Quests::sizes() ) ) ); ?></script>
		</div>
		<p class="q-field__hint"><?php esc_html_e( 'Leave a row empty to drop it. Save to get more rows (up to 10).', 'quest-core' ); ?></p>

		<h2 class="q-qsheet__step"><span>4</span> <?php esc_html_e( 'Objectives', 'quest-core' ); ?></h2>
		<p class="q-field__hint"><?php esc_html_e( 'Add them one by one, in the order the team works through them. The team ticks each one off as they go.', 'quest-core' ); ?></p>
		<div class="q-objlist" data-q-objlist data-max="<?php echo esc_attr( (string) Quest_Quests::MAX_OBJECTIVES ); ?>"
			data-up="<?php esc_attr_e( 'Move up', 'quest-core' ); ?>" data-down="<?php esc_attr_e( 'Move down', 'quest-core' ); ?>" data-remove="<?php esc_attr_e( 'Remove', 'quest-core' ); ?>" data-item="<?php esc_attr_e( 'Objective', 'quest-core' ); ?>">
			<ol class="q-objlist__items" data-q-objitems>
				<?php foreach ( (array) $v['objectives'] as $o ) : ?>
					<li class="q-objlist__item">
						<span class="q-objlist__n" aria-hidden="true"></span>
						<input type="text" name="objectives[]" maxlength="160" value="<?php echo esc_attr( (string) $o ); ?>" aria-label="<?php esc_attr_e( 'Objective', 'quest-core' ); ?>">
						<button type="button" class="q-objlist__btn" data-q-objup aria-label="<?php esc_attr_e( 'Move up', 'quest-core' ); ?>">↑</button>
						<button type="button" class="q-objlist__btn" data-q-objdown aria-label="<?php esc_attr_e( 'Move down', 'quest-core' ); ?>">↓</button>
						<button type="button" class="q-objlist__btn q-objlist__btn--del" data-q-objdel aria-label="<?php esc_attr_e( 'Remove', 'quest-core' ); ?>">×</button>
					</li>
				<?php endforeach; ?>
			</ol>
			<p class="q-objlist__empty q-muted q-small" data-q-objempty<?php echo $v['objectives'] ? ' hidden' : ''; ?>><?php esc_html_e( 'No objectives yet.', 'quest-core' ); ?></p>
			<div class="q-objlist__add">
				<label class="screen-reader-text" for="q-objnew"><?php esc_html_e( 'New objective', 'quest-core' ); ?></label>
				<input type="text" id="q-objnew" name="objectives[]" maxlength="160" data-q-objnew placeholder="<?php esc_attr_e( 'e.g. Script approved', 'quest-core' ); ?>">
				<button type="button" class="q-btn q-btn--ghost" data-q-objadd><span aria-hidden="true">+</span> <?php esc_html_e( 'Add objective', 'quest-core' ); ?></button>
			</div>
		</div>

		<h2 class="q-qsheet__step"><span>5</span> <?php esc_html_e( 'Who can see it', 'quest-core' ); ?></h2>
		<label class="q-check q-check--big">
			<input type="checkbox" name="open" value="1" <?php checked( (bool) $v['open'] ); ?>>
			<span><b><?php esc_html_e( 'Show on the quest board', 'quest-core' ); ?></b><br><span class="q-muted q-small"><?php esc_html_e( 'Every creator can see it. Untick to keep it invite-only: only the creators you invite see it.', 'quest-core' ); ?></span></span>
		</label>

		<div class="q-qsheet__acts">
			<?php if ( 'draft' === $state && ! $confirmers ) : ?>
				<button class="q-btn q-btn--ghost" type="submit" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save draft', 'quest-core' ); ?></button>
				<?php if ( $verified ) : ?>
					<button class="q-btn q-btn--amber" type="submit" name="then_publish" value="1" data-saving="<?php esc_attr_e( 'Publishing…', 'quest-core' ); ?>"><?php esc_html_e( 'Save and publish', 'quest-core' ); ?></button>
				<?php endif; ?>
			<?php elseif ( $confirmers ) : ?>
				<button class="q-btn q-btn--amber" type="submit" data-saving="<?php esc_attr_e( 'Sending…', 'quest-core' ); ?>"><?php esc_html_e( 'Send changes for confirmation', 'quest-core' ); ?></button>
			<?php else : ?>
				<button class="q-btn" type="submit" data-saving="<?php esc_attr_e( 'Saving…', 'quest-core' ); ?>"><?php esc_html_e( 'Save changes', 'quest-core' ); ?></button>
			<?php endif; ?>
		</div>
	</form>
</div>
<?php
get_footer();
