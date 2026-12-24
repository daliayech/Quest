<?php
/**
 * A Co-op quest's page: /quests/{id}/. Sheet, team, objectives, messages and the next step.
 */

defined( 'ABSPATH' ) || exit;

$post     = Quest_Quests::viewed(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$qid      = $post->ID;
$uid      = get_current_user_id();
Quest_Changes::maybe_apply( $qid ); // A creator who had to confirm may have left the team.
$company  = Quest_Quests::company( $qid );
$co_name  = Quest_Quests::name( $company );
$state    = Quest_Quests::state( $qid );
$states   = Quest_Quests::states();
$is_co    = Quest_Quests::is_company( $qid, $uid );
$mine     = Quest_Quests::role_of( $qid, $uid );
$on_team  = Quest_Quests::on_team( $qid, $uid );
$is_part  = Quest_Quests::is_participant( $qid, $uid );
$roles    = Quest_Quests::roles( $qid );
$objs     = Quest_Quests::objectives( $qid );
$budget   = Quest_Quests::budget( $qid );
$sizes    = Quest_Quests::sizes();
$size     = Quest_Quests::size( $budget );
$cat      = Quest_Quests::category( $qid );
$days     = Quest_Quests::days_left( $qid );
$notice   = $uid ? Quest_Profiles::take_notice() : array();
$deliv    = (string) get_post_meta( $qid, '_q_deliverables', true );
$revs     = (int) get_post_meta( $qid, '_q_revisions', true );
$changes  = (int) get_post_meta( $qid, '_q_changes', true );
$done_n   = count( array_filter( $objs, fn( $o ) => $o['done'] ) );
$path     = Quest_Quests::path();
$at       = array_search( $state, $path, true );
$nonce    = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="quest_id" value="' . (int) $qid . '">';
$date     = fn( string $ymd ) => $ymd ? wp_date( 'j M Y', ( new DateTimeImmutable( $ymd . ' 12:00', wp_timezone() ) )->getTimestamp() ) : '—';
$pic      = function ( int $id, int $size = 36 ): string {
	$img = Quest_Profiles::image_url( $id, 'quest_avatar', 'thumbnail' );
	return $img ? '<img src="' . esc_url( $img ) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">' : esc_html( mb_strtoupper( mb_substr( Quest_Quests::name( $id ), 0, 1 ) ) );
};
$spec_name = function ( int $term_id ): string {
	$t = $term_id ? get_term( $term_id, Quest_Specialties::TAXONOMY ) : null;
	return $t instanceof WP_Term ? $t->name : '';
};

// Open roles this creator can snipe (open quest, recruiting, not on it, no open snipe).
$pitchable = array();
if ( $uid && 'recruiting' === $state && ! $is_co ) {
	foreach ( $roles as $p_rid => $p_role ) {
		if ( '' === Quest_Trades::cannot_pitch( $qid, (string) $p_rid, $uid ) ) {
			$pitchable[ $p_rid ] = $p_role;
		}
	}
}

get_header();
?>
<div class="q-qpage q-qpage--<?php echo esc_attr( $state ); ?>">

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<header class="q-qpage__head">
		<p class="q-solopage__crumb"><a href="<?php echo esc_url( $is_part ? Quest_Profiles::profile_url( $uid ) . '#quests' : Quest_Quests::board_url() ); ?>"><?php echo esc_html( Quest_I18n::arrow( true ) ); ?> <?php echo $is_part ? esc_html__( 'My quests', 'quest-core' ) : esc_html__( 'Quest board', 'quest-core' ); ?></a></p>
		<p class="q-qpage__chips">
			<span class="q-qstate q-qstate--<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $states[ $state ] ); ?></span>
			<span class="q-post__kind"><?php esc_html_e( 'Co-op quest', 'quest-core' ); ?></span>
			<?php if ( ! Quest_Quests::is_open( $qid ) ) : ?><span class="q-tag q-tag--quiet"><?php esc_html_e( 'Invite only', 'quest-core' ); ?></span><?php endif; ?>
			<?php echo Quest_Boosts::label( 'quest', $qid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( $is_co && 'recruiting' === $state && Quest_Quests::is_open( $qid ) ) : ?><?php echo Quest_Boosts::button( 'quest', $qid ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php endif; ?>
		</p>
		<h1 class="q-qpage__title"><?php echo esc_html( get_the_title( $post ) ); ?></h1>
		<p class="q-qpage__by">
			<a class="q-post__pic" href="<?php echo esc_url( Quest_Profiles::profile_url( $company ) ); ?>" aria-hidden="true" tabindex="-1"><?php echo $pic( $company ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
			<a href="<?php echo esc_url( Quest_Profiles::profile_url( $company ) ); ?>"><b><?php echo esc_html( $co_name ); ?></b></a><?php echo Quest_Companies::tick( $company, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</p>
		<dl class="q-qfacts">
			<div><dt><?php esc_html_e( 'Size', 'quest-core' ); ?></dt><dd><?php echo esc_html( $sizes[ $size ]['label'] ); ?> <span class="q-pill q-pill--amber q-num">+<?php echo esc_html( number_format_i18n( $sizes[ $size ]['xp'] ) ); ?> XP</span></dd></div>
			<div><dt><?php echo $mine ? esc_html__( 'Your pay', 'quest-core' ) : esc_html__( 'Budget', 'quest-core' ); ?></dt><dd class="q-num"><?php echo esc_html( Quest_Finances::money( $mine ? (int) $mine['pay'] : $budget ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Dates', 'quest-core' ); ?></dt><dd><?php echo esc_html( $date( Quest_Quests::start( $qid ) ) . ' ' . Quest_I18n::arrow() . ' ' . $date( Quest_Quests::deadline( $qid ) ) ); ?></dd></div>
			<?php if ( null !== $days && ! in_array( $state, array( 'completed', 'cancelled' ), true ) ) : ?>
				<div><dt><?php esc_html_e( 'Time left', 'quest-core' ); ?></dt><dd class="<?php echo $days < 0 ? 'q-late' : ''; ?>"><?php echo $days < 0 ? esc_html( sprintf( /* translators: %d: days */ _n( '%d day late', '%d days late', -$days, 'quest-core' ), -$days ) ) : esc_html( sprintf( /* translators: %d: days */ _n( '%d day', '%d days', $days, 'quest-core' ), $days ) ); ?></dd></div>
			<?php endif; ?>
			<?php if ( $cat ) : ?><div><dt><?php esc_html_e( 'Category', 'quest-core' ); ?></dt><dd><?php echo esc_html( $cat->name ); ?></dd></div><?php endif; ?>
			<div><dt><?php esc_html_e( 'Changes', 'quest-core' ); ?></dt><dd><?php /* translators: 1: used, 2: included */ echo esc_html( sprintf( __( '%1$d of %2$d rounds used', 'quest-core' ), $changes, $revs ) ); ?></dd></div>
		</dl>

		<?php if ( false !== $at ) : ?>
			<ol class="q-qpath" aria-label="<?php esc_attr_e( 'Quest progress', 'quest-core' ); ?>">
				<?php foreach ( $path as $i => $step ) : ?>
					<li class="q-qpath__step<?php echo $i < $at ? ' is-done' : ( $i === $at ? ' is-now' : '' ); ?>"<?php echo $i === $at ? ' aria-current="step"' : ''; ?>><span><?php echo esc_html( $states[ $step ] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</header>

	<!-- Next step: one clear action for whoever is looking. -->
	<?php
	ob_start();
	if ( $is_co && 'pitch' === $state ) {
		$pitcher = Quest_Pitches::creator_of( $qid );
		echo '<h2>' . esc_html( sprintf( /* translators: %s: creator */ __( '%s pitched you a project', 'quest-core' ), Quest_Quests::name( $pitcher ) ) ) . '</h2>';
		echo '<p>' . esc_html__( 'Read the idea below and their samples. Accept their price to turn it into a Co-op quest with them on the team, counter it, or decline.', 'quest-core' ) . '</p>';
		echo '<div class="q-qnext__acts"><a class="q-btn q-btn--amber" href="#trades">' . esc_html( Quest_Trades::waiting( $qid, $uid ) ? __( 'Answer the pitch', 'quest-core' ) : __( 'See the trade', 'quest-core' ) ) . '</a></div>';
	} elseif ( $is_co ) {
		if ( 'draft' === $state ) {
			$missing = Quest_Quests::missing_for_publish( $qid );
			echo '<h2>' . esc_html__( 'Draft: only you can see it', 'quest-core' ) . '</h2>';
			if ( $missing ) {
				echo '<ul class="q-qnext__list">';
				foreach ( $missing as $m ) {
					echo '<li>' . esc_html( $m ) . '</li>';
				}
				echo '</ul>';
			}
			echo '<div class="q-qnext__acts"><a class="q-btn q-btn--ghost" href="' . esc_url( Quest_Quests::url( $qid, 'edit' ) ) . '">' . esc_html__( 'Edit sheet', 'quest-core' ) . '</a>';
			if ( Quest_Companies::can_post_coop( $uid ) ) {
				echo '<form method="post">' . $nonce( 'coop_publish' ) . '<button class="q-btn q-btn--amber" type="submit"' . ( $missing ? ' disabled' : '' ) . '>' . esc_html__( 'Publish', 'quest-core' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<a class="q-btn q-btn--amber" href="' . esc_url( Quest_Profiles::edit_url( 'company' ) ) . '">' . esc_html__( 'Get verified to publish', 'quest-core' ) . '</a>';
			}
			echo '</div>';
		} elseif ( 'recruiting' === $state ) {
			if ( Quest_Quests::ready_to_fund( $qid ) && Quest_Changes::pending( $qid ) ) {
				echo '<h2>' . esc_html__( 'Your team is ready', 'quest-core' ) . '</h2><p>' . esc_html__( 'Your proposed changes are still waiting for the team. Wait for them to confirm, or withdraw the changes, before you fund.', 'quest-core' ) . '</p>';
			} elseif ( Quest_Quests::ready_to_fund( $qid ) ) {
				echo '<h2>' . esc_html__( 'Your team is ready', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: amount */ __( 'Fund the quest: Quest holds %s until you approve the work. Payments arrive with Konnect; for now this is a test payment.', 'quest-core' ), Quest_Finances::money( $budget ) ) ) . '</p>';
				echo '<div class="q-qnext__acts"><form method="post">' . $nonce( 'coop_fund' ) . '<button class="q-btn q-btn--amber" type="submit">' . esc_html__( 'Fund the quest (test)', 'quest-core' ) . '</button></form><a class="q-btn q-btn--ghost" href="' . esc_url( Quest_Quests::url( $qid, 'edit' ) ) . '">' . esc_html__( 'Edit sheet', 'quest-core' ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				$tr_wait = Quest_Trades::waiting( $qid, $uid );
				echo '<h2>' . esc_html__( 'Recruiting', 'quest-core' ) . '</h2><p>' . esc_html( $tr_wait
					/* translators: %d: trades */
					? sprintf( _n( '%d trade is waiting for your answer. When every role is filled, you can fund the quest.', '%d trades are waiting for your answer. When every role is filled, you can fund the quest.', $tr_wait, 'quest-core' ), $tr_wait )
					: __( 'Invite a creator for each role in the Team box, or wait for snipes if the quest is open. When every role is filled, you can fund the quest.', 'quest-core' ) ) . '</p>';
				echo '<div class="q-qnext__acts">' . ( $tr_wait ? '<a class="q-btn q-btn--amber" href="#trades">' . esc_html__( 'Answer trades', 'quest-core' ) . '</a>' : '' ) . '<a class="q-btn" href="#team">' . esc_html__( 'Invite creators', 'quest-core' ) . '</a><a class="q-btn q-btn--ghost" href="' . esc_url( Quest_Quests::url( $qid, 'edit' ) ) . '">' . esc_html__( 'Edit sheet', 'quest-core' ) . '</a></div>';
			}
		} elseif ( 'funded' === $state ) {
			echo '<h2>' . esc_html__( 'Funded', 'quest-core' ) . '</h2><p>' . esc_html__( 'The money is held. Start the work when the team is ready.', 'quest-core' ) . '</p>';
			echo '<div class="q-qnext__acts"><form method="post">' . $nonce( 'coop_kickoff' ) . '<button class="q-btn q-btn--amber" type="submit">' . esc_html__( 'Start the work', 'quest-core' ) . '</button></form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'active' === $state ) {
			echo '<h2>' . esc_html__( 'Work in progress', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: 1: done, 2: total */ __( '%1$d of %2$d objectives done. The team sends the final delivery here when it is ready.', 'quest-core' ), $done_n, count( $objs ) ) ) . '</p>';
		} elseif ( 'review' === $state ) {
			echo '<h2>' . esc_html__( 'Delivery waiting for your review', 'quest-core' ) . '</h2><p>' . esc_html__( 'Check the delivery in the messages. Approve it to complete the quest, or ask for changes.', 'quest-core' ) . '</p>';
			echo '<div class="q-qnext__acts"><form method="post">' . $nonce( 'coop_approve' ) . '<button class="q-btn q-btn--amber" type="submit">' . esc_html__( 'Approve and complete', 'quest-core' ) . '</button></form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<form method="post" class="q-qnext__form">' . $nonce( 'coop_changes' ) . '<label class="q-field"><span class="q-field__label">' . esc_html( $changes >= $revs ? __( 'Ask for changes (the included rounds are used up: agree it with the team first)', 'quest-core' ) : __( 'Or ask for changes', 'quest-core' ) ) . '</span><textarea name="text" rows="2" required placeholder="' . esc_attr__( 'What needs to change?', 'quest-core' ) . '"></textarea></label><button class="q-btn q-btn--ghost" type="submit">' . esc_html__( 'Ask for changes', 'quest-core' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	} elseif ( $mine && 'invited' === $mine['status'] && in_array( $state, Quest_Trades::TRADE_STATES, true ) ) {
		$tr_cur    = Quest_Trades::current( $mine );
		$tr_origin = (string) ( $mine['origin'] ?? '' );
		$tr_heads  = array(
			/* translators: 1: company, 2: role */
			'snipe'   => __( '%1$s confirmed your snipe for %2$s', 'quest-core' ),
			/* translators: 1: company, 2: role */
			'pitch'   => __( '%1$s confirmed your snipe for %2$s', 'quest-core' ),
			/* translators: 1: company, 2: role */
			'project' => __( 'Your project pitch to %1$s (you as %2$s)', 'quest-core' ),
		);
		/* translators: 1: company, 2: role */
		echo '<h2>' . esc_html( sprintf( $tr_heads[ $tr_origin ] ?? __( '%1$s invited you as %2$s', 'quest-core' ), $co_name, $mine['title'] ) ) . '</h2>';
		echo '<p>' . esc_html( sprintf( /* translators: 1: pay, 2: start, 3: deadline */ __( 'Offer on the table: %1$s. Dates: %2$s to %3$s. Accept it, counter with your own price or date, or decline.', 'quest-core' ), Quest_Finances::money( (int) $tr_cur['pay'] ), $date( Quest_Quests::start( $qid ) ), $date( (string) ( $tr_cur['due'] ?: Quest_Quests::deadline( $qid ) ) ) ) ) . '</p>';
		echo '<div class="q-qnext__acts"><a class="q-btn q-btn--amber" href="#trades">' . esc_html( 'creator' === Quest_Trades::turn( $mine ) ? __( 'Answer the offer', 'quest-core' ) : __( 'See the trade', 'quest-core' ) ) . '</a></div>';
	} elseif ( $on_team ) {
		if ( 'active' === $state ) {
			echo '<h2>' . esc_html__( 'Send the final delivery', 'quest-core' ) . '</h2><p>' . esc_html__( 'When the work is ready, send it here. The company reviews it and approves or asks for changes.', 'quest-core' ) . '</p>';
			echo '<form method="post" enctype="multipart/form-data" class="q-qnext__form">' . $nonce( 'coop_submit' ) . '<label class="q-field"><span class="q-field__label">' . esc_html__( 'Note', 'quest-core' ) . '</span><textarea name="text" rows="2" placeholder="' . esc_attr__( 'What you are delivering, links, anything the company should know', 'quest-core' ) . '"></textarea></label><label class="q-field"><span class="q-field__label">' . esc_html__( 'File (optional, up to 50 MB)', 'quest-core' ) . '</span><input type="file" name="file" accept="image/*,video/mp4,video/webm,application/pdf,application/zip"></label><button class="q-btn q-btn--amber" type="submit" data-saving="' . esc_attr__( 'Sending…', 'quest-core' ) . '">' . esc_html__( 'Send for review', 'quest-core' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'review' === $state ) {
			echo '<h2>' . esc_html__( 'Delivery sent', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: company */ __( 'Waiting for %s to review it.', 'quest-core' ), $co_name ) ) . '</p>';
		} elseif ( 'draft' === $state ) {
			echo '<h2>' . esc_html__( 'Pitch accepted', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: company */ __( 'You are on the team. %s is finishing the quest sheet and will publish it.', 'quest-core' ), $co_name ) ) . '</p>';
		} elseif ( in_array( $state, array( 'recruiting', 'funded' ), true ) ) {
			echo '<h2>' . esc_html__( 'You are on the team', 'quest-core' ) . '</h2><p>' . esc_html__( 'Work starts once every role is filled and the company funds the quest. Say hello in the messages.', 'quest-core' ) . '</p>';
		}
	} elseif ( 'recruiting' === $state && 'creator' === Quest_Accounts::role_of( $uid ) ) {
		$own_pitch = Quest_Trades::pitch_of( $qid, $uid );
		$lost      = $own_pitch ? null : Quest_Trades::last_closed_snipe( $qid, $uid );
		if ( $own_pitch ) {
			echo '<h2>' . esc_html__( 'Snipe sent', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: company */ __( 'Waiting for %s to confirm you, counter or decline. Other creators may snipe the same role.', 'quest-core' ), $co_name ) ) . '</p>';
			echo '<div class="q-qnext__acts"><a class="q-btn q-btn--ghost" href="#trades">' . esc_html__( 'See your snipe', 'quest-core' ) . '</a></div>';
		} elseif ( $pitchable ) {
			if ( $lost ) {
				$lost_text = array(
					'taken'    => __( 'The role you sniped went to another creator.', 'quest-core' ),
					'declined' => __( 'The company declined your last snipe.', 'quest-core' ),
					'expired'  => __( 'Your last snipe expired without an answer.', 'quest-core' ),
				);
				echo '<p class="q-qnext__lost">' . esc_html( $lost_text[ $lost['status'] ] . ' ' . __( 'You can snipe another open role.', 'quest-core' ) ) . '</p>';
			}
			echo '<h2>' . esc_html__( 'Open quest: snipe a role', 'quest-core' ) . '</h2><p>' . esc_html( sprintf( /* translators: %d: bonus percent */ __( 'Claim a role with a short message, your price and up to 3 of your Solo quests. The company confirms one sniper per role. A won snipe earns %d%% more XP at the end.', 'quest-core' ), Quest_Trades::snipe_bonus() ) ) . '</p>';
			echo '<div class="q-qnext__acts"><button type="button" class="q-btn q-btn--amber" data-q-open="q-pitch">' . esc_html__( 'Snipe a role', 'quest-core' ) . '</button></div>';
		} elseif ( $lost && 'taken' === $lost['status'] ) {
			echo '<h2>' . esc_html__( 'Role taken', 'quest-core' ) . '</h2><p>' . esc_html__( 'The role you sniped went to another creator. Keep an eye on the quest board for the next one.', 'quest-core' ) . '</p>';
		} else {
			echo '<h2>' . esc_html__( 'Interested?', 'quest-core' ) . '</h2><p>' . esc_html( Quest_Quests::is_open( $qid ) ? __( 'Every role has a creator for now. Keep your calendar and specialties up to date so companies find you.', 'quest-core' ) : __( 'This quest is invite only. Keep your calendar and specialties up to date so companies find you.', 'quest-core' ) ) . '</p>';
		}
	}
	if ( 'completed' === $state && $is_part ) {
		$rv_todo = $is_co
			? count( Quest_Coop_Reviews::to_review( $qid ) )
			: (int) ( $on_team && Quest_Coop_Reviews::to_rate( $qid, $uid ) );
		echo '<h2>' . esc_html__( 'Quest completed', 'quest-core' ) . '</h2><p>' . esc_html( $rv_todo
			? ( $is_co ? __( 'Well played. Now review each creator: a score out of 20 per stat and a short assessment. This sets their XP and rank.', 'quest-core' ) : __( 'Well played. Rate the company to see its review of you and the XP you earned.', 'quest-core' ) )
			: __( 'Well played. Your reviews are sent. Payouts arrive with Konnect.', 'quest-core' ) ) . '</p>';
		if ( $rv_todo ) {
			echo '<div class="q-qnext__acts"><a class="q-btn q-btn--amber" href="#reviews">' . esc_html( $is_co ? __( 'Review the team', 'quest-core' ) : __( 'Rate the company', 'quest-core' ) ) . '</a></div>';
		}
	} elseif ( 'disputed' === $state && $is_part ) {
		echo '<h2>' . esc_html__( 'In dispute', 'quest-core' ) . '</h2><p>' . esc_html__( 'The Quest team is looking at this quest and will contact you.', 'quest-core' ) . '</p>';
	} elseif ( 'cancelled' === $state ) {
		echo '<h2>' . esc_html__( 'This quest was cancelled', 'quest-core' ) . '</h2>';
	}
	$next = trim( (string) ob_get_clean() );
	?>
	<?php if ( '' !== $next ) : ?>
		<section class="q-panel q-qnext" aria-label="<?php esc_attr_e( 'Next step', 'quest-core' ); ?>"><?php echo $next; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></section>
	<?php endif; ?>

	<?php include QUEST_CORE_DIR . 'templates/partials/quest-changes.php'; ?>

	<?php if ( in_array( $state, Quest_Trades::TRADE_STATES, true ) && $uid ) {
		include QUEST_CORE_DIR . 'templates/partials/quest-trades.php';
	} ?>

	<div class="q-qpage__grid">
		<div class="q-qpage__main">
			<section class="q-panel">
				<h2 class="q-panel__title"><?php esc_html_e( 'About the quest', 'quest-core' ); ?></h2>
				<div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( (string) $post->post_content ) ) ); ?></div>
				<?php if ( $deliv ) : ?>
					<h3 class="q-qpage__sub"><?php esc_html_e( 'Deliverables', 'quest-core' ); ?></h3>
					<div class="q-bio"><?php echo wp_kses_post( wpautop( esc_html( $deliv ) ) ); ?></div>
				<?php endif; ?>
			</section>

			<section class="q-panel" id="objectives">
				<div class="q-ov__head">
					<h2 class="q-panel__title"><?php esc_html_e( 'Objectives', 'quest-core' ); ?></h2>
					<span class="q-muted q-num"><?php echo esc_html( $done_n . '/' . count( $objs ) ); ?></span>
				</div>
				<?php
				$active  = 'active' === $state;
				$now_i   = null;
				foreach ( $objs as $i => $o ) {
					if ( ! $o['done'] ) {
						$now_i = $i;
						break;
					}
				}
				?>
				<?php if ( $active && $on_team ) : ?>
					<p class="q-muted q-small q-qpage__note"><?php esc_html_e( 'Send your files on each objective. The company checks them and marks the objective done.', 'quest-core' ); ?></p>
				<?php elseif ( $active && $is_co ) : ?>
					<p class="q-muted q-small q-qpage__note"><?php esc_html_e( 'Check what the team sends on each objective, then mark it done to move on.', 'quest-core' ); ?></p>
				<?php elseif ( in_array( $state, array( 'recruiting', 'funded' ), true ) && ( $on_team || $is_co ) ) : ?>
					<p class="q-muted q-small q-qpage__note q-qobj__wait"><?php echo $is_co ? esc_html__( 'Once you fund the quest and click “Start the work”, the team can send files of any type (PDF, Word, video, images and more) on each objective.', 'quest-core' ) : esc_html__( 'Once the company starts the work, you can send files of any type (PDF, Word, video, images and more) on each objective here.', 'quest-core' ); ?></p>
				<?php endif; ?>
				<ol class="q-qobj">
					<?php foreach ( $objs as $i => $o ) :
						$files  = Quest_Quests::objective_files( $o );
						$status = $o['done'] ? 'done' : ( $files ? 'sent' : ( $i === $now_i ? 'now' : 'todo' ) );
						$chip   = array(
							'done' => __( 'Done', 'quest-core' ),
							'sent' => __( 'Waiting for the company', 'quest-core' ),
							'now'  => __( 'Up next', 'quest-core' ),
							'todo' => '',
						)[ $status ];
						?>
						<li class="q-qobj__item q-qobj__item--<?php echo esc_attr( $status ); ?><?php echo $o['done'] ? ' is-done' : ''; ?>" id="objective-<?php echo (int) $i; ?>">
							<div class="q-qobj__row">
								<span class="q-qobj__box" aria-hidden="true"><?php echo $o['done'] ? '✓' : esc_html( number_format_i18n( $i + 1 ) ); ?></span>
								<span class="q-qobj__label"><?php echo esc_html( $o['label'] ); ?></span>
								<?php if ( $chip && 'draft' !== $state ) : ?><span class="q-qobj__chip"><?php echo esc_html( $chip ); ?></span><?php endif; ?>
								<?php if ( $active && $is_co ) : ?>
									<form method="post" class="q-qobj__mark"><?php echo $nonce( 'coop_objective' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><input type="hidden" name="index" value="<?php echo (int) $i; ?>">
										<?php if ( $o['done'] ) : ?>
											<button class="q-linkbtn q-small" type="submit" name="do" value="reopen"><?php esc_html_e( 'Reopen', 'quest-core' ); ?></button>
										<?php else : ?>
											<button class="q-btn q-btn--amber q-btn--small" type="submit" name="do" value="done"><?php esc_html_e( 'Mark done', 'quest-core' ); ?></button>
										<?php endif; ?>
									</form>
								<?php endif; ?>
							</div>
							<?php if ( $files ) : // Public: anyone can see the work done. ?>
								<div class="q-qobj__files">
									<?php foreach ( $files as $f ) :
										$fid    = (int) $f['id'];
										$remove = '';
										if ( $active && ! $o['done'] && (int) $f['by'] === $uid ) {
											$remove = '<form method="post" data-confirm="' . esc_attr__( 'Remove this file?', 'quest-core' ) . '">' . $nonce( 'coop_objective' ) . '<input type="hidden" name="index" value="' . (int) $i . '"><input type="hidden" name="file" value="' . $fid . '"><button class="q-linkbtn q-small" type="submit" name="do" value="unsend">' . esc_html__( 'Remove', 'quest-core' ) . '</button></form>';
										}
										echo Quest_Quests::file_preview( $fid, Quest_Quests::name( (int) $f['by'] ), $remove, Quest_Quests::can_download( $qid, $uid ) ); // phpcs:ignore WordPress.Security.EscapeOutput
									endforeach; ?>
								</div>
							<?php endif; ?>
							<?php if ( $active && $on_team && ! $o['done'] && count( $files ) < Quest_Quests::MAX_OBJECTIVE_FILES ) : ?>
								<details class="q-qobj__send"<?php echo $i === $now_i && ! $files ? ' open' : ''; ?>>
									<summary><?php echo $files ? esc_html__( '+ Send more files', 'quest-core' ) : esc_html__( '+ Send files for this objective', 'quest-core' ); ?></summary>
									<form method="post" enctype="multipart/form-data" class="q-qobj__form">
										<?php echo $nonce( 'coop_objective' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
										<input type="hidden" name="index" value="<?php echo (int) $i; ?>">
										<label class="q-field"><span class="q-field__label"><?php /* translators: 1: files at once, 2: MB */ echo esc_html( sprintf( __( 'Files of any type: PDF, Word, Excel, video, images, design files, ZIP… (up to %1$d at a time, %2$d MB each)', 'quest-core' ), Quest_Quests::MAX_UPLOAD_AT_ONCE, Quest_Quests::MAX_FILES_MB ) ); ?></span>
											<input type="file" name="files[]" multiple required></label>
										<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Note (optional)', 'quest-core' ); ?></span><input type="text" name="text" maxlength="2000"></label>
										<button class="q-btn q-btn--amber" type="submit" name="do" value="send"><?php esc_html_e( 'Send files', 'quest-core' ); ?></button>
									</form>
								</details>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>

			<?php if ( 'completed' === $state && ( $is_co || $on_team ) ) {
				include QUEST_CORE_DIR . 'templates/partials/quest-reviews.php';
			} ?>

			<?php if ( $is_part && 'draft' !== $state ) :
				$msgs = Quest_Quests::messages( $qid );
				?>
				<section class="q-panel" id="messages">
					<h2 class="q-panel__title"><?php esc_html_e( 'Messages', 'quest-core' ); ?></h2>
					<p class="q-muted q-small q-qpage__note"><?php esc_html_e( 'Only the company, the team and the Quest team see these.', 'quest-core' ); ?></p>
					<?php if ( $msgs ) : ?>
						<ol class="q-qmsgs">
							<?php foreach ( $msgs as $m ) :
								$by   = (int) $m->user_id;
								$file = (int) get_comment_meta( $m->comment_ID, '_q_file', true );
								$dlv  = (bool) get_comment_meta( $m->comment_ID, '_q_delivery', true );
								?>
								<li class="q-qmsg<?php echo $by === $uid ? ' is-mine' : ''; ?><?php echo $dlv ? ' is-delivery' : ''; ?>" id="msg-<?php echo (int) $m->comment_ID; ?>">
									<span class="q-post__pic" aria-hidden="true"><?php echo $pic( $by, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
									<div class="q-qmsg__body">
										<p class="q-qmsg__meta"><b><?php echo esc_html( Quest_Quests::name( $by ) ); ?></b><?php echo $by === $company ? ' · ' . esc_html__( 'Company', 'quest-core' ) : ''; ?> · <time datetime="<?php echo esc_attr( mysql2date( 'c', $m->comment_date_gmt ) ); ?>"><?php echo esc_html( wp_date( 'j M, H:i', strtotime( $m->comment_date_gmt . ' UTC' ) ) ); ?></time><?php if ( $dlv ) : ?> <span class="q-pill q-pill--amber"><?php esc_html_e( 'Final delivery', 'quest-core' ); ?></span><?php endif; ?></p>
										<div class="q-qmsg__text"><?php echo wp_kses_post( wpautop( make_clickable( esc_html( Quest_I18n::replay_first( (string) $m->comment_content ) ) ) ) ); ?></div>
										<?php if ( $file && wp_get_attachment_url( $file ) ) : ?>
											<?php echo Quest_Quests::file_preview( $file ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
										<?php endif; ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php else : ?>
						<p class="q-muted"><?php esc_html_e( 'No messages yet. Say hello and share the details here.', 'quest-core' ); ?></p>
					<?php endif; ?>
					<?php if ( 'cancelled' !== $state ) : ?>
						<form method="post" enctype="multipart/form-data" class="q-qmsgform">
							<?php echo $nonce( 'coop_message' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'Message', 'quest-core' ); ?></span><textarea name="text" rows="2" maxlength="4000" placeholder="<?php esc_attr_e( 'Write a message…', 'quest-core' ); ?>"></textarea></label>
							<div class="q-qmsgform__row">
								<label class="q-small"><span class="screen-reader-text"><?php esc_html_e( 'Attach a file', 'quest-core' ); ?></span><input type="file" name="file" accept="image/*,video/mp4,video/webm,application/pdf,application/zip"></label>
								<button class="q-btn" type="submit" data-saving="<?php esc_attr_e( 'Sending…', 'quest-core' ); ?>"><?php esc_html_e( 'Send', 'quest-core' ); ?></button>
							</div>
						</form>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( $is_part ) : $log = array_reverse( Quest_Quests::log( $qid ) ); ?>
				<details class="q-panel q-qtimeline">
					<summary class="q-panel__title"><?php esc_html_e( 'Timeline', 'quest-core' ); ?> <span class="q-muted q-small"><?php echo esc_html( (string) count( $log ) ); ?></span></summary>
					<ol>
						<?php foreach ( $log as $row ) : ?>
							<li><time class="q-muted q-small"><?php echo esc_html( wp_date( 'j M, H:i', strtotime( $row['at'] . ' UTC' ) ) ); ?></time> <?php echo esc_html( $row['text'] ); ?></li>
						<?php endforeach; ?>
					</ol>
				</details>
			<?php endif; ?>
		</div>

		<aside class="q-qpage__side">
			<section class="q-panel" id="team">
				<h2 class="q-panel__title"><?php esc_html_e( 'Team', 'quest-core' ); ?></h2>
				<ul class="q-qroles">
					<?php foreach ( $roles as $rid => $r ) :
						$cid  = (int) $r['creator'];
						$show = $cid && ( 'accepted' === $r['status'] || $is_co || $cid === $uid );
						?>
						<li class="q-qrole q-qrole--<?php echo esc_attr( $r['status'] ); ?>">
							<div class="q-qrole__top">
								<b><?php echo esc_html( $r['title'] ); ?></b>
								<span class="q-num"><?php echo esc_html( Quest_Finances::money( (int) $r['pay'] ) ); ?></span>
							</div>
							<?php if ( $spec_name( (int) $r['specialty'] ) ) : ?><span class="q-muted q-small"><?php echo esc_html( $spec_name( (int) $r['specialty'] ) ); ?></span><?php endif; ?>
							<?php if ( $show ) : ?>
								<a class="q-qrole__who" href="<?php echo esc_url( Quest_Profiles::profile_url( $cid ) ); ?>">
									<span class="q-post__pic q-dock__pic--<?php echo esc_attr( Quest_Profiles::border( $cid ) ); ?>" aria-hidden="true"><?php echo $pic( $cid, 28 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
									<span><?php echo esc_html( Quest_Quests::name( $cid ) ); ?></span>
									<span class="q-qrole__status<?php echo ( 'invited' === $r['status'] && Quest_Trades::turn( $r ) === ( $is_co ? 'company' : 'creator' ) ) ? ' q-qrole__status--you' : ''; ?>"><?php
									if ( 'accepted' === $r['status'] ) {
										esc_html_e( 'On the team', 'quest-core' );
									} elseif ( Quest_Trades::turn( $r ) === ( $is_co ? 'company' : 'creator' ) ) {
										echo '<a href="#trades">' . esc_html( Quest_Trades::counters_used( $r, 'company' ) + Quest_Trades::counters_used( $r, 'creator' ) ? __( 'Counter-offer: your move', 'quest-core' ) : __( 'Offer: your move', 'quest-core' ) ) . '</a>';
									} else {
										esc_html_e( 'Offer sent', 'quest-core' );
									}
								?></span>
								</a>
								<?php if ( in_array( $state, array( 'recruiting', 'funded' ), true ) && ( $is_co || $cid === $uid ) && 'invited' !== $r['status'] ) : ?>
									<form method="post" data-confirm="<?php echo esc_attr( $is_co ? __( 'Free this role?', 'quest-core' ) : __( 'Leave this quest?', 'quest-core' ) ); ?>"><?php echo $nonce( 'coop_unassign' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><input type="hidden" name="role" value="<?php echo esc_attr( $rid ); ?>">
										<button class="q-linkbtn q-small" type="submit"><?php echo $is_co ? ( 'invited' === $r['status'] ? esc_html__( 'Withdraw invite', 'quest-core' ) : esc_html__( 'Remove from role', 'quest-core' ) ) : esc_html__( 'Leave the quest', 'quest-core' ); ?></button></form>
								<?php endif; ?>
							<?php else : ?>
								<span class="q-qrole__open"><?php esc_html_e( 'Open role', 'quest-core' ); ?></span>
								<?php $role_pitches = $is_co && 'recruiting' === $state ? count( Quest_Trades::open_pitches( $qid, (string) $rid ) ) : 0; ?>
								<?php if ( $role_pitches ) : ?>
									<a class="q-qrole__pitches" href="#trades"><?php echo esc_html( sprintf( /* translators: %d: pitches */ _n( '%d snipe waiting', '%d snipes waiting', $role_pitches, 'quest-core' ), $role_pitches ) ); ?></a>
								<?php endif; ?>
								<?php if ( isset( $pitchable[ $rid ] ) ) : ?>
									<button type="button" class="q-btn q-btn--ghost q-btn--small" data-q-open="q-pitch" data-q-pitch-role="<?php echo esc_attr( $rid ); ?>"><?php esc_html_e( 'Snipe this role', 'quest-core' ); ?></button>
								<?php endif; ?>
								<?php if ( $is_co && 'recruiting' === $state ) : ?>
									<button type="button" class="q-qadd" data-q-finder="<?php echo esc_attr( $rid ); ?>" data-role-title="<?php echo esc_attr( $r['title'] ); ?>" data-role-spec="<?php echo esc_attr( (string) (int) $r['specialty'] ); ?>">
										<span class="q-qadd__plus" aria-hidden="true">+</span>
										<span><?php esc_html_e( 'Add a creator', 'quest-core' ); ?><small><?php esc_html_e( 'Search by name, specialty, level or stats', 'quest-core' ); ?></small></span>
									</button>
								<?php endif; ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $is_co && in_array( $state, array( 'draft', 'recruiting' ), true ) && count( $roles ) < Quest_Quests::MAX_ROLES ) : ?>
					<button type="button" class="q-qadd q-qadd--role" data-q-open="q-addrole">
						<span class="q-qadd__plus" aria-hidden="true">+</span>
						<span><?php esc_html_e( 'Add another creator', 'quest-core' ); ?><small><?php esc_html_e( 'Adds a new role with its own pay', 'quest-core' ); ?></small></span>
					</button>
				<?php endif; ?>
			</section>

			<?php if ( $is_co && in_array( $state, array( 'draft', 'recruiting', 'funded' ), true ) ) : ?>
				<details class="q-panel q-qdanger">
					<summary><?php esc_html_e( 'Cancel the quest', 'quest-core' ); ?></summary>
					<form method="post" data-confirm="<?php esc_attr_e( 'Cancel this quest for everyone? This can’t be undone.', 'quest-core' ); ?>">
						<?php echo $nonce( 'coop_cancel' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<p class="q-muted q-small"><?php echo get_post_meta( $qid, '_q_paid', true ) ? esc_html__( 'Work hasn’t started, so you can cancel. The held money is refunded.', 'quest-core' ) : esc_html__( 'Work hasn’t started, so you can cancel.', 'quest-core' ); ?></p>
						<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Reason (the team sees it)', 'quest-core' ); ?></span><input type="text" name="text" maxlength="500"></label>
						<button class="q-btn q-btn--ghost q-btn--danger" type="submit"><?php esc_html_e( 'Cancel quest', 'quest-core' ); ?></button>
					</form>
				</details>
			<?php elseif ( ( $is_co || $on_team ) && in_array( $state, array( 'active', 'review' ), true ) ) : ?>
				<details class="q-panel q-qdanger">
					<summary><?php esc_html_e( 'Something wrong?', 'quest-core' ); ?></summary>
					<form method="post" data-confirm="<?php esc_attr_e( 'Open a dispute? The quest pauses until the Quest team decides.', 'quest-core' ); ?>">
						<?php echo $nonce( 'coop_dispute' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<p class="q-muted q-small"><?php esc_html_e( 'Work has started, so the quest can’t be cancelled. Try the messages first. If you can’t agree, the Quest team decides.', 'quest-core' ); ?></p>
						<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'What is the problem?', 'quest-core' ); ?></span><textarea name="text" rows="3" required minlength="10"></textarea></label>
						<button class="q-btn q-btn--ghost q-btn--danger" type="submit"><?php esc_html_e( 'Open a dispute', 'quest-core' ); ?></button>
					</form>
				</details>
			<?php endif; ?>
		</aside>
	</div>
<?php if ( $is_co && 'recruiting' === $state ) :
	$groups   = Quest_Specialties::grouped();
	$c_stats  = Quest_Rewards::stat_keys( 'creator' );
	?>
	<dialog class="q-dialog q-finder" id="q-finder" aria-labelledby="q-finder-title"
		data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-quest="<?php echo (int) $qid; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_finder_' . $qid ) ); ?>"
		data-none="<?php esc_attr_e( 'No creator matches. Try fewer filters.', 'quest-core' ); ?>" data-loading="<?php esc_attr_e( 'Searching…', 'quest-core' ); ?>"
		data-free="<?php esc_attr_e( 'Free on the quest dates', 'quest-core' ); ?>" data-busy="<?php esc_attr_e( 'Busy on some quest days', 'quest-core' ); ?>"
		data-on="<?php esc_attr_e( 'Already on this quest', 'quest-core' ); ?>" data-invite="<?php esc_attr_e( 'Invite', 'quest-core' ); ?>" data-view="<?php esc_attr_e( 'Profile', 'quest-core' ); ?>"
		data-coop="<?php esc_attr_e( 'Co-op quests', 'quest-core' ); ?>" data-count="<?php esc_attr_e( '%d creators found', 'quest-core' ); ?>">
		<div class="q-dialog__head">
			<h2 id="q-finder-title"><?php esc_html_e( 'Add a creator', 'quest-core' ); ?> <span class="q-muted" data-q-finder-role></span></h2>
			<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
		</div>
		<form class="q-finder__filters" data-q-finder-form>
			<label class="q-field q-finder__q"><span class="q-field__label"><?php esc_html_e( 'Name', 'quest-core' ); ?></span>
				<input type="search" name="q" placeholder="<?php esc_attr_e( 'Type a creator’s name…', 'quest-core' ); ?>" autocomplete="off"></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Category', 'quest-core' ); ?></span>
				<select name="category"><option value=""><?php esc_html_e( 'Any', 'quest-core' ); ?></option>
					<?php foreach ( $groups as $g ) : ?><option value="<?php echo esc_attr( (string) $g['term']->term_id ); ?>"><?php echo esc_html( $g['term']->name ); ?></option><?php endforeach; ?>
				</select></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Specialty', 'quest-core' ); ?></span>
				<select name="specialty"><option value=""><?php esc_html_e( 'Any', 'quest-core' ); ?></option>
					<?php foreach ( $groups as $g ) : ?><optgroup label="<?php echo esc_attr( $g['term']->name ); ?>"><?php foreach ( array_merge( $g['occupations'], $g['specialties'] ) as $t ) : ?><option value="<?php echo esc_attr( (string) $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
				</select></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Level from', 'quest-core' ); ?></span>
				<input type="number" name="level" min="1" max="200" inputmode="numeric" placeholder="1"></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Overall from (/100)', 'quest-core' ); ?></span>
				<input type="number" name="overall" min="0" max="100" inputmode="numeric" placeholder="0"></label>
			<div class="q-field q-finder__stat"><span class="q-field__label"><?php esc_html_e( 'Stat at least (/20)', 'quest-core' ); ?></span>
				<span class="q-finder__pair">
					<select name="stat" aria-label="<?php esc_attr_e( 'Stat', 'quest-core' ); ?>"><option value=""><?php esc_html_e( 'Any stat', 'quest-core' ); ?></option><?php foreach ( $c_stats as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
					<input type="number" name="stat_min" min="0" max="20" inputmode="numeric" placeholder="16" aria-label="<?php esc_attr_e( 'Minimum score', 'quest-core' ); ?>">
				</span></div>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Sort by', 'quest-core' ); ?></span>
				<select name="sort"><?php foreach ( Quest_Quests::finder_sorts() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label class="q-check q-finder__free"><input type="checkbox" name="free" value="1"> <span><?php esc_html_e( 'Only creators free on the quest dates', 'quest-core' ); ?></span></label>
		</form>
		<p class="q-muted q-small q-finder__status" role="status" data-q-finder-status></p>
		<ul class="q-finder__list" data-q-finder-list></ul>
		<form method="post" hidden data-q-finder-invite>
			<?php echo $nonce( 'coop_invite' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<input type="hidden" name="role" value="">
			<input type="hidden" name="creator_id" value="">
		</form>
	</dialog>
<?php endif; ?>

<?php if ( $pitchable ) :
	$my_solos = Quest_Solo::for_creator( $uid, 30 );
	?>
	<dialog class="q-dialog q-pitch" id="q-pitch" aria-labelledby="q-pitch-title">
		<div class="q-dialog__head">
			<h2 id="q-pitch-title"><?php esc_html_e( 'Snipe a role', 'quest-core' ); ?></h2>
			<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
		</div>
		<p class="q-muted"><?php echo esc_html( sprintf( /* translators: 1: company, 2: days */ __( '%1$s sees your price, your message and your samples, and confirms one sniper per role within %2$d days.', 'quest-core' ), $co_name, Quest_Trades::EXPIRE_DAYS ) ); ?></p>
		<form method="post" class="q-stack">
			<?php echo $nonce( 'trade_pitch' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Role', 'quest-core' ); ?></span>
				<select name="role" required data-q-pitch-select>
					<?php foreach ( $pitchable as $p_rid => $p_role ) : ?>
						<option value="<?php echo esc_attr( $p_rid ); ?>" data-pay="<?php echo esc_attr( rtrim( rtrim( number_format( (int) $p_role['pay'] / 1000, 3, '.', '' ), '0' ), '.' ) ); ?>"><?php echo esc_html( $p_role['title'] . ' · ' . Quest_Finances::money( (int) $p_role['pay'] ) ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<div class="q-trade__form">
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Your price (TND)', 'quest-core' ); ?></span><input type="text" name="pay" inputmode="decimal" required class="q-input--short" data-q-pitch-pay value="<?php $first = reset( $pitchable ); echo esc_attr( rtrim( rtrim( number_format( (int) $first['pay'] / 1000, 3, '.', '' ), '0' ), '.' ) ); ?>"></label>
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Delivery date (optional)', 'quest-core' ); ?></span><input type="date" name="due" min="<?php echo esc_attr( Quest_Availability::today() ); ?>"></label>
			</div>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Why you?', 'quest-core' ); ?></span><textarea name="note" rows="4" required minlength="10" maxlength="<?php echo (int) Quest_Trades::MAX_NOTE; ?>" placeholder="<?php esc_attr_e( 'Your idea for this role, similar work you did, how you would approach it', 'quest-core' ); ?>"></textarea></label>
			<fieldset class="q-field q-pitch__solos">
				<legend class="q-field__label"><?php echo esc_html( sprintf( /* translators: %d: max samples */ __( 'Samples: up to %d of your Solo quests', 'quest-core' ), Quest_Trades::MAX_SAMPLES ) ); ?></legend>
				<?php if ( $my_solos ) : ?>
					<div class="q-pitch__grid" data-q-pitch-solos data-max="<?php echo (int) Quest_Trades::MAX_SAMPLES; ?>">
						<?php foreach ( $my_solos as $s ) :
							$thumb = get_post_thumbnail_id( $s ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $s ), 'medium' ) : '';
							?>
							<label class="q-pitch__solo">
								<input type="checkbox" name="solos[]" value="<?php echo (int) $s->ID; ?>">
								<?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" width="120" height="80"><?php else : ?><span class="q-pitch__blank" aria-hidden="true">◆</span><?php endif; ?>
								<span><?php echo esc_html( Quest_Solo::title( $s->ID ) ?: __( 'Solo quest', 'quest-core' ) ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="q-muted q-small"><?php esc_html_e( 'You have no Solo quests yet. Posting one gives companies something to look at.', 'quest-core' ); ?></p>
				<?php endif; ?>
			</fieldset>
			<button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Send snipe', 'quest-core' ); ?></button>
		</form>
	</dialog>
<?php endif; ?>

<?php if ( $is_co && in_array( $state, array( 'draft', 'recruiting' ), true ) ) : ?>
	<dialog class="q-dialog q-addrole" id="q-addrole" aria-labelledby="q-addrole-title">
		<div class="q-dialog__head">
			<h2 id="q-addrole-title"><?php esc_html_e( 'Add another creator', 'quest-core' ); ?></h2>
			<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
		</div>
		<p class="q-muted"><?php esc_html_e( 'Each creator on a quest has a role and their own pay. Add the role, then use its + box to find the creator.', 'quest-core' ); ?></p>
		<form method="post" class="q-stack">
			<?php echo $nonce( 'coop_add_role' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Role', 'quest-core' ); ?></span><input type="text" name="title" maxlength="80" required placeholder="<?php esc_attr_e( 'e.g. Photographer', 'quest-core' ); ?>"></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Specialty', 'quest-core' ); ?></span>
				<select name="specialty"><option value=""><?php esc_html_e( 'Any', 'quest-core' ); ?></option>
					<?php foreach ( Quest_Specialties::grouped() as $g ) : ?><optgroup label="<?php echo esc_attr( $g['term']->name ); ?>"><?php foreach ( array_merge( $g['occupations'], $g['specialties'] ) as $t ) : ?><option value="<?php echo esc_attr( (string) $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
				</select></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Pay (TND)', 'quest-core' ); ?></span><input type="text" name="pay" inputmode="decimal" required placeholder="0" class="q-input--short"></label>
			<button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Add role', 'quest-core' ); ?></button>
		</form>
	</dialog>
<?php endif; ?>
</div>
<?php
get_footer();
