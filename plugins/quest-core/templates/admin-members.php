<?php
/**
 * wp-admin → Quest Members: accounts, their records, and every conversation.
 * Vars: $view ('' | quests | talks | talk | reads), $type, $when_q, $part, $tab, $search, $page, $member, $user, $id, $a, $b, $at, $who.
 */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput -- $person, $lines, $table and $value return escaped HTML.
$person = array( 'Quest_Records', 'person' );
$when   = array( 'Quest_Records', 'when' );
$text   = fn( string $s ): string => nl2br( make_clickable( esc_html( $s ) ) );
$types  = array( 'creator' => __( 'Creator', 'quest-core' ), 'company' => __( 'Company', 'quest-core' ), 'explorer' => __( 'Explorer', 'quest-core' ) );
$pager  = function ( string $base, int $now, int $pages ): void {
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', $base ), 'format' => '', 'current' => $now, 'total' => $pages ) ) ) . '</div></div>';
	}
};
/** @param string[] $head  @param array<int, string[]> $rows cells hold safe HTML */
$table  = function ( array $head, array $rows, string $empty ): void {
	echo '<table class="widefat striped" style="max-width:1200px;margin-bottom:20px;"><thead><tr>';
	foreach ( $head as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="' . count( $head ) . '">' . esc_html( $empty ) . '</td></tr>';
	}
	foreach ( $rows as $r ) {
		echo '<tr><td style="overflow-wrap:anywhere;">' . implode( '</td><td style="overflow-wrap:anywhere;">', $r ) . '</td></tr>';
	}
	echo '</tbody></table>';
};
$talks  = function ( string $type, array $res ) use ( $table, $when ): void {
	$rows = array();
	foreach ( $res['items'] as $t ) {
		$rows[] = array(
			$t['title'],
			esc_html( wp_html_excerpt( $t['last'], 160, '…' ) ),
			esc_html( number_format_i18n( $t['n'] ) ),
			esc_html( $when( $t['at'] ) ),
			'<a class="button" href="' . esc_url( $t['url'] ) . '">' . esc_html__( 'Read', 'quest-core' ) . '</a>',
		);
	}
	$table( array( 'chat' === $type ? __( 'Between', 'quest-core' ) : _x( 'About', 'subject', 'quest-core' ), __( 'Latest', 'quest-core' ), __( 'Messages', 'quest-core' ), __( 'When', 'quest-core' ), '' ), $rows, __( 'No messages.', 'quest-core' ) );
};
$lines  = function ( array $list, int $mark = 0 ) use ( $person, $when, $text ): void {
	echo '<div style="max-width:860px;background:#fff;border:1px solid #c3c4c7;margin:12px 0;">';
	if ( ! $list ) {
		echo '<p style="padding:0 16px;">' . esc_html__( 'No messages.', 'quest-core' ) . '</p>';
	}
	foreach ( $list as $l ) {
		$on = $mark && $l['id'] === $mark;
		echo '<div' . ( $l['id'] ? ' id="m' . (int) $l['id'] . '"' : '' ) . ' style="padding:10px 16px;border-bottom:1px solid #f0f0f1;scroll-margin-top:60px;' . ( $on ? 'background:#fcf0f1;box-shadow:inset 3px 0 #b32d2e;' : '' ) . '">';
		echo '<div style="display:flex;justify-content:space-between;gap:12px;"><span>' . ( $l['by'] ? '<strong>' . $person( $l['by'] ) . '</strong>' : '' ) . ( '' !== $l['tag'] ? ' <em style="color:#646970;">' . esc_html( $l['tag'] ) . '</em>' : '' ) . '</span><span style="color:#646970;white-space:nowrap;">' . esc_html( $when( $l['at'] ) ) . '</span></div>';
		echo '<div style="overflow-wrap:anywhere;' . ( $l['by'] || '' !== $l['tag'] ? '' : 'color:#646970;' ) . '">' . $text( trim( $l['text'] ) ) . '</div>';
		foreach ( $l['files'] as $f ) {
			echo '<div>📎 ' . Quest_Records::file( $f ) . '</div>';
		}
		echo '</div>';
	}
	echo '</div>';
};
$search_box = function ( array $hidden, string $label, string $value, ?callable $more = null ): void {
	echo '<form method="get" style="display:flex;flex-wrap:wrap;gap:8px;margin:14px 0;"><input type="hidden" name="page" value="' . esc_attr( Quest_Records::PAGE ) . '">';
	foreach ( $hidden as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	echo '<label class="screen-reader-text" for="qm-q">' . esc_html( $label ) . '</label><input type="search" id="qm-q" name="q" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $label ) . '" style="min-width:260px;">';
	if ( $more ) {
		$more();
	}
	echo '<button class="button">' . esc_html__( 'Find', 'quest-core' ) . '</button></form>';
};
$types_row = function ( string $now, array $args ): void {
	echo '<ul class="subsubsub" style="float:none;">';
	$n = 0;
	foreach ( Quest_Records::talk_types() as $k => $label ) {
		echo '<li>' . ( $n++ ? ' | ' : '' ) . '<a href="' . esc_url( Quest_Records::url( array( 'type' => $k ) + $args ) ) . '"' . ( $k === $now ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
	}
	echo '</ul>';
};
$reads = function ( array $items ) use ( $table ): void {
	$table( Quest_Read_Log::head(), array_map( array( 'Quest_Read_Log', 'cells' ), $items ), __( 'Nobody has read any messages yet.', 'quest-core' ) );
};
$page_1 = max( 1, $page );
$per    = Quest_Records::PER_PAGE;
$on_quests = 'quests' === $view || ( 'talk' === $view && 'quest' === $type );
?>
<div class="wrap">
	<h1><?php echo $user ? esc_html( $user->display_name ) : esc_html__( 'Quest Members', 'quest-core' ); ?></h1>

	<?php if ( ! $user ) : ?>
		<h2 class="nav-tab-wrapper">
			<a class="nav-tab<?php echo '' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Records::url() ); ?>"><?php esc_html_e( 'Members', 'quest-core' ); ?></a>
			<a class="nav-tab<?php echo $on_quests ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Records::url( array( 'view' => 'quests' ) ) ); ?>"><?php esc_html_e( 'All quests', 'quest-core' ); ?></a>
			<a class="nav-tab<?php echo '' !== $view && 'reads' !== $view && ! $on_quests ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Records::url( array( 'view' => 'talks' ) ) ); ?>"><?php esc_html_e( 'All messages', 'quest-core' ); ?></a>
			<a class="nav-tab<?php echo 'reads' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Read_Log::url() ); ?>"><?php esc_html_e( 'Reading log', 'quest-core' ); ?></a>
			<a class="nav-tab" href="<?php echo esc_url( admin_url( 'admin.php?page=quest-finances' ) ); ?>"><?php esc_html_e( 'All transactions', 'quest-core' ); ?></a>
		</h2>
	<?php endif; ?>

	<?php
	/* ---------------------------------------------------------------- One conversation */
	if ( 'talk' === $view ) :
		if ( 'chat' === $type ) :
			$chat = Quest_Records::chat_lines( $a, $b, $page, $at );
			if ( $chat['lines'] ) {
				Quest_Read_Log::add( 'chat', 0, min( $a, $b ), max( $a, $b ), count( $chat['lines'] ), $chat['lines'] );
			}
			?>
			<h2><?php echo $person( $a ) . ' · ' . $person( $b ); ?></h2>
			<p class="description"><?php /* translators: %s: number */ echo esc_html( sprintf( _n( '%s message, oldest first.', '%s messages, oldest first.', $chat['total'], 'quest-core' ), number_format_i18n( $chat['total'] ) ) ); ?> <?php esc_html_e( 'Reading here doesn’t mark anything as seen.', 'quest-core' ); ?></p>
			<?php
			$base = Quest_Records::url( array( 'view' => 'talk', 'type' => 'chat', 'a' => $a, 'b' => $b ) );
			$pager( $base, $chat['page'], $chat['pages'] );
			$lines( $chat['lines'], $at );
			$pager( $base, $chat['page'], $chat['pages'] );
		elseif ( 'quest' === $type && Quest_Quests::POST_TYPE === get_post_type( $id ) ) :
			$day   = fn( string $ymd ): string => $ymd ? wp_date( 'j M Y', (int) strtotime( $ymd . ' 12:00' ) ) : '—';
			$gone  = 'trash' === get_post_status( $id );
			$roles = array( 'open' => __( 'open', 'quest-core' ), 'invited' => __( 'invited', 'quest-core' ), 'accepted' => __( 'on the team', 'quest-core' ) );
			$team  = array_map( fn( $r ) => '<strong>' . esc_html( $r['title'] ) . '</strong> · ' . esc_html( Quest_Finances::money( (int) $r['pay'] ) ) . ' · ' . ( $r['creator'] ? $person( (int) $r['creator'] ) . ' (' . esc_html( $roles[ $r['status'] ] ?? $r['status'] ) . ')' : esc_html__( 'open', 'quest-core' ) ), Quest_Quests::roles( $id ) );
			$goals = array_map( function ( $o ) {
				$files = implode( ', ', array_map( fn( $f ) => Quest_Records::file( (int) $f['id'] ), Quest_Quests::objective_files( $o ) ) );
				return ( ! empty( $o['done'] ) ? '✓ ' : '○ ' ) . esc_html( $o['label'] ) . ( $files ? '<br>📎 ' . $files : '' );
			}, Quest_Quests::objectives( $id ) );
			$facts = array(
				__( 'Status', 'quest-core' )     => '<strong>' . esc_html( Quest_Records::quest_state( $id ) ) . '</strong>',
				__( 'Company', 'quest-core' )    => $person( Quest_Quests::company( $id ) ),
				__( 'Budget', 'quest-core' )     => esc_html( Quest_Finances::money( Quest_Quests::budget( $id ) ) ),
				__( 'Dates', 'quest-core' )      => esc_html( $day( Quest_Quests::start( $id ) ) . ' ' . Quest_I18n::arrow() . ' ' . $day( Quest_Quests::deadline( $id ) ) ),
				__( 'Created', 'quest-core' )    => esc_html( $when( (string) get_post_field( 'post_date_gmt', $id ) ) ),
				__( 'Team', 'quest-core' )       => implode( '<br>', $team ) ?: '—',
				__( 'Objectives', 'quest-core' ) => implode( '<br>', $goals ) ?: '—',
			);
			?>
			<h2>#<?php echo (int) $id; ?> · <?php echo esc_html( get_post_field( 'post_title', $id ) ); ?></h2>
			<table class="widefat striped" style="max-width:860px;margin:12px 0;"><tbody>
				<?php foreach ( $facts as $k => $v ) : ?><tr><th style="width:160px;"><?php echo esc_html( $k ); ?></th><td style="overflow-wrap:anywhere;"><?php echo $v; ?></td></tr><?php endforeach; ?>
			</tbody></table>
			<p><?php if ( ! $gone ) : ?><a class="button" href="<?php echo esc_url( Quest_Quests::url( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open quest page', 'quest-core' ); ?></a>
				<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $id, 'url' ) ); ?>"><?php 'disputed' === Quest_Quests::state( $id ) ? esc_html_e( 'Decide the dispute', 'quest-core' ) : esc_html_e( 'Edit in wp-admin', 'quest-core' ); ?></a><?php endif; ?></p>
			<h2 class="nav-tab-wrapper" style="max-width:860px;">
				<?php foreach ( Quest_Records::quest_parts() as $k => $label ) : ?><a class="nav-tab<?php echo $k === $part ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Records::quest_url( $id, $k ) ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
			</h2>
			<?php
			if ( ( 'talk' === $part || 'all' === $part ) && ! Quest_Quests::is_participant( $id, get_current_user_id() ) ) {
				$read = Quest_Records::quest_lines( $id, 'talk' );
				Quest_Read_Log::add( 'quest', $id, Quest_Quests::company( $id ), 0, count( $read ), $read );
			}
			$lines( Quest_Records::quest_lines( $id, $part ) );
		elseif ( 'order' === $type && Quest_Orders::POST_TYPE === get_post_type( $id ) ) :
			?>
			<h2><a href="<?php echo esc_url( Quest_Orders::url( $id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) get_post_meta( $id, '_o_title', true ) ); ?></a></h2>
			<p><?php echo esc_html( Quest_Orders::states()[ Quest_Orders::state( $id ) ] ?? '' ); ?> · <?php echo esc_html( Quest_Finances::money( (int) Quest_Orders::pkg( $id )['price'] ) ); ?> · <?php esc_html_e( 'Buyer:', 'quest-core' ); ?> <?php echo $person( Quest_Orders::buyer( $id ) ); ?> · <?php esc_html_e( 'Creator:', 'quest-core' ); ?> <?php echo $person( Quest_Orders::seller( $id ) ); ?></p>
			<?php
			$read = Quest_Records::order_lines( $id );
			Quest_Read_Log::add( 'order', $id, Quest_Orders::buyer( $id ), Quest_Orders::seller( $id ), count( $read ), $read );
			$lines( $read );
		else :
			echo '<p>' . esc_html__( 'This conversation doesn’t exist.', 'quest-core' ) . '</p>';
		endif;

	/* ---------------------------------------------------------------- All quests */
	elseif ( 'quests' === $view ) :
		$search_box( array( 'view' => 'quests' ), __( 'Title, number, company or creator', 'quest-core' ), $search, function () use ( $when_q ) {
			$groups = array( '' => __( 'All quests', 'quest-core' ), 'current' => __( 'Current', 'quest-core' ), 'past' => __( 'Past', 'quest-core' ) );
			$one    = Quest_Quests::states() + array( 'deleted' => __( 'Deleted', 'quest-core' ) );
			$opt    = fn( string $k, string $label ): string => '<option value="' . esc_attr( $k ) . '"' . selected( $when_q, $k, false ) . '>' . esc_html( $label ) . '</option>';
			echo '<label class="screen-reader-text" for="qm-when">' . esc_html__( 'Which quests', 'quest-core' ) . '</label><select name="when" id="qm-when">';
			foreach ( $groups as $k => $label ) {
				echo $opt( $k, $label );
			}
			echo '<optgroup label="' . esc_attr__( 'By status', 'quest-core' ) . '">';
			foreach ( $one as $k => $label ) {
				echo $opt( $k, $label );
			}
			echo '</optgroup></select>';
		} );
		$res  = Quest_Records::quests( $when_q, $search, $page_1 );
		$rows = array();
		foreach ( $res['ids'] as $q ) {
			$team   = array_unique( array_filter( array_map( fn( $r ) => 'accepted' === $r['status'] ? (int) $r['creator'] : 0, Quest_Quests::roles( $q ) ) ) );
			$rows[] = array(
				'<a href="' . esc_url( Quest_Records::quest_url( $q ) ) . '"><strong>' . esc_html( get_post_field( 'post_title', $q ) ?: '#' . $q ) . '</strong></a>',
				$person( Quest_Quests::company( $q ) ),
				implode( ', ', array_map( $person, $team ) ) ?: '—',
				esc_html( Quest_Finances::money( Quest_Quests::budget( $q ) ) ),
				esc_html( Quest_Records::quest_state( $q ) ),
				esc_html( $when( (string) get_post_field( 'post_date_gmt', $q ) ) ),
				'<a class="button" href="' . esc_url( Quest_Records::quest_url( $q ) ) . '">' . esc_html__( 'Conversation', 'quest-core' ) . '</a> <a class="button" href="' . esc_url( Quest_Records::quest_url( $q, 'log' ) ) . '">' . esc_html__( 'History', 'quest-core' ) . '</a>',
			);
		}
		echo '<p>' . esc_html( sprintf( /* translators: %s: number */ _n( '%s quest', '%s quests', $res['total'], 'quest-core' ), number_format_i18n( $res['total'] ) ) ) . '</p>';
		$table( array( __( 'Quest', 'quest-core' ), __( 'Company', 'quest-core' ), __( 'Team', 'quest-core' ), __( 'Budget', 'quest-core' ), __( 'Status', 'quest-core' ), __( 'Created', 'quest-core' ), '' ), $rows, __( 'No quests.', 'quest-core' ) );
		$pager( Quest_Records::url( array_filter( array( 'view' => 'quests', 'when' => $when_q, 'q' => rawurlencode( $search ) ) ) ), $page_1, (int) ceil( $res['total'] / $per ) );

	/* ---------------------------------------------------------------- All conversations */
	elseif ( 'talks' === $view ) :
		$types_row( $type, array_filter( array( 'view' => 'talks', 'q' => rawurlencode( $search ) ) ) );
		$search_box( array( 'view' => 'talks', 'type' => $type ), __( 'Words in the messages', 'quest-core' ), $search );
		$res = Quest_Records::talks( $type, 0, $search, $page_1 );
		if ( $res['items'] || '' !== $search ) {
			Quest_Read_Log::add( 'list_' . $type, 0, 0, 0, count( $res['items'] ), array(), $search );
		}
		$talks( $type, $res );
		$pager( Quest_Records::url( array_filter( array( 'view' => 'talks', 'type' => $type, 'q' => rawurlencode( $search ) ) ) ), $page_1, (int) ceil( $res['total'] / $per ) );

	/* ---------------------------------------------------------------- Reading log */
	elseif ( 'reads' === $view ) :
		$kind   = isset( Quest_Read_Log::kinds()[ $type ] ) ? $type : '';
		$admins = Quest_Read_Log::admins();
		echo '<p class="description" style="max-width:860px;margin-top:12px;">' . esc_html( sprintf( /* translators: %d: years */ __( 'Every time an admin is shown members’ messages, here, in Quest Reports or on an order’s page, it is written down. The log keeps who, when and which conversation, not the messages. Nobody can edit it here, and each line stays for %d years.', 'quest-core' ), (int) round( Quest_Read_Log::KEEP_DAYS / 365 ) ) ) . '</p>';
		$search_box( array( 'view' => 'reads' ), __( 'Member’s name or email', 'quest-core' ), $search, function () use ( $kind, $who, $admins ) {
			echo '<label class="screen-reader-text" for="qm-who">' . esc_html__( 'Admin', 'quest-core' ) . '</label><select name="who" id="qm-who"><option value="">' . esc_html__( 'All admins', 'quest-core' ) . '</option>';
			foreach ( $admins as $k => $label ) {
				echo '<option value="' . (int) $k . '"' . selected( $who, $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><label class="screen-reader-text" for="qm-kind">' . esc_html__( 'What they read', 'quest-core' ) . '</label><select name="type" id="qm-kind"><option value="">' . esc_html__( 'All messages', 'quest-core' ) . '</option>';
			foreach ( Quest_Read_Log::kinds() as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $kind, $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		} );
		$res = Quest_Read_Log::rows( $who, $kind, '' !== $search ? Quest_Records::find( $search ) : null, $page_1 );
		$reads( $res['items'] );
		$pager( Quest_Read_Log::url( array_filter( array( 'who' => $who, 'type' => $kind, 'q' => rawurlencode( $search ) ) ) ), $page_1, (int) ceil( $res['total'] / Quest_Read_Log::PER_PAGE ) );

	/* ---------------------------------------------------------------- One member */
	elseif ( $user ) :
		$role = Quest_Accounts::role_of( $member );
		$susp = Quest_Sanctions::suspension( $member );
		?>
		<p><a href="<?php echo esc_url( Quest_Records::url() ); ?>"><?php echo esc_html( Quest_I18n::arrow( true ) ); ?> <?php esc_html_e( 'All members', 'quest-core' ); ?></a></p>
		<h2 class="nav-tab-wrapper">
			<?php foreach ( Quest_Records::tabs() as $k => $label ) : ?>
				<a class="nav-tab<?php echo $k === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Records::member_url( $member, $k ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</h2>
		<?php
		if ( '' === $tab ) :
			$wallet = Quest_Coins::wallet( $member );
			$money  = Quest_Finances::totals( $member );
			$tally  = Quest_Sanctions::tally( $member );
			$tel    = (string) get_user_meta( $member, 'quest_contact_phone', true );
			$mail   = (string) get_user_meta( $member, 'quest_contact_email', true );
			$seen   = strtok( (string) get_user_meta( $member, 'quest_seen_day', true ), '|' ); // The rest is scrambled ids.
			$by     = (int) get_user_meta( $member, Quest_Coin_Guard::BY, true );
			$leaves = Quest_Closing::is_closing( $member );
			$gone   = Quest_Closing::is_closed( $member );
			$state  = $susp ? '<strong>' . esc_html( ucfirst( sprintf( /* translators: %s: "until 3 January" */ __( 'suspended %s', 'quest-core' ), Quest_Sanctions::until_text( $susp ) ) ) ) . '</strong>' : ( $gone || $leaves ? '' : esc_html__( 'Active', 'quest-core' ) );
			if ( $gone ) {
				/* translators: %s: date */
				$state = '<strong>' . esc_html( sprintf( __( 'Closed, deleted on %s', 'quest-core' ), wp_date( 'j M Y', (int) get_user_meta( $member, Quest_Closing::CLOSED, true ) ) ) ) . '</strong>';
				$kept  = array_filter( (array) get_user_meta( $member, Quest_Closing::KEPT, true ) );
				if ( $kept ) {
					$state .= '<br>' . esc_html( __( 'Kept for the payment records:', 'quest-core' ) . ' ' . implode( ' · ', $kept ) );
				}
			} elseif ( $leaves ) {
				/* translators: %s: date */
				$state .= ( $susp ? '<br>' : '' ) . '<strong>' . esc_html( sprintf( __( 'Closing, deleted on %s', 'quest-core' ), Quest_Closing::date( $member ) ) ) . '</strong>';
				$why    = Quest_Closing::held( $member );
				$state .= '' !== $why ? '<br>' . esc_html( $why ) : '';
			}
			$told = get_transient( 'quest_close_notice_' . get_current_user_id() );
			delete_transient( 'quest_close_notice_' . get_current_user_id() );
			$facts  = array(
				__( 'Account type', 'quest-core' )   => esc_html( $types[ $role ] ?? ( $gone ? __( 'Former member', 'quest-core' ) : __( 'Staff', 'quest-core' ) ) ),
				__( 'Status', 'quest-core' )         => $state,
				__( 'Sign-in email', 'quest-core' )  => esc_html( $user->user_email ) . ( Quest_Confirm::is_pending( $member ) ? ' <strong>(' . esc_html__( 'not confirmed', 'quest-core' ) . ')</strong>' : '' ),
				__( 'Contact on profile', 'quest-core' ) => esc_html( implode( ' · ', array_filter( array( $tel, $mail ) ) ) ?: '—' ),
				__( 'Joined', 'quest-core' )         => esc_html( $when( $user->user_registered ) ),
				__( 'Last active', 'quest-core' )    => esc_html( $seen ?: '—' ),
				__( 'Invited by', 'quest-core' )     => $by ? $person( $by ) : '—',
				__( 'Level', 'quest-core' )          => esc_html( number_format_i18n( Quest_Profiles::level( $member ) ) . ' (' . number_format_i18n( Quest_Rewards::xp( $member ) ) . ' XP)' ),
				__( 'Coins', 'quest-core' )          => esc_html( number_format_i18n( $wallet['balance'] ) ),
				__( 'Earned from quests', 'quest-core' ) => esc_html( Quest_Finances::money( $money['net_earned'] ) ),
				__( 'Still to be paid out', 'quest-core' ) => esc_html( Quest_Finances::money( $money['waiting'] ) ),
				__( 'Spent', 'quest-core' )          => esc_html( Quest_Finances::money( $money['spent_total'] ) ),
				__( 'Record', 'quest-core' ) => esc_html( sprintf( /* translators: 1: number of warnings, 2: number of suspensions */ __( 'Warnings: %1$d, suspensions: %2$d', 'quest-core' ), $tally['warning'], $tally['suspension'] ) ),
			);
			?>
			<?php if ( is_array( $told ) ) : ?><div class="notice notice-<?php echo esc_attr( $told[0] ); ?>"><p><?php echo esc_html( $told[1] ); ?></p></div><?php endif; ?>
			<table class="widefat striped" style="max-width:860px;margin:16px 0;"><tbody>
				<?php foreach ( $facts as $k => $v ) : ?><tr><th style="width:220px;"><?php echo esc_html( $k ); ?></th><td><?php echo $v; ?></td></tr><?php endforeach; ?>
			</tbody></table>
			<p>
				<a class="button" href="<?php echo esc_url( Quest_Profiles::profile_url( $member ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See profile', 'quest-core' ); ?></a>
				<?php if ( Quest_Sanctions::can_sanction( $member ) ) : ?><a class="button" href="<?php echo esc_url( Quest_Reports::admin_url( array( 'view' => 'accounts', 'member' => $member ) ) ); ?>"><?php esc_html_e( 'Warn or suspend', 'quest-core' ); ?></a><?php endif; ?>
			</p>
			<?php if ( Quest_Sanctions::can_sanction( $member ) ) :
				$open = $leaves ? array() : Quest_Closing::blockers( $member );
				?>
				<h2><?php esc_html_e( 'Close the account', 'quest-core' ); ?></h2>
				<?php if ( $open ) : ?>
					<p><?php esc_html_e( 'It can’t be closed yet. These have to be finished or cancelled first:', 'quest-core' ); ?></p>
					<ul style="list-style:disc;padding-inline-start:20px;"><?php foreach ( $open as $o ) : ?><li><a href="<?php echo esc_url( $o['url'] ); ?>"><?php echo esc_html( $o['text'] ); ?></a> · <?php echo esc_html( $o['state'] ); ?></li><?php endforeach; ?></ul>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="quest_close_member">
						<input type="hidden" name="member" value="<?php echo esc_attr( (string) $member ); ?>">
						<?php wp_nonce_field( 'quest_close_member_' . $member ); ?>
						<?php if ( $leaves ) : ?>
							<button class="button" name="keep" value="1"><?php esc_html_e( 'Keep this account open', 'quest-core' ); ?></button>
						<?php else : ?>
							<p class="description"><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Only when the member asked for it, for example by email. They can change their mind for %d days, then it is deleted for good.', 'quest-core' ), Quest_Closing::UNDO_DAYS ) ); ?></p>
							<button class="button" onclick="return confirm(this.dataset.ask);" data-ask="<?php esc_attr_e( 'Close this account? The member gets an email.', 'quest-core' ); ?>"><?php esc_html_e( 'Close this account', 'quest-core' ); ?></button>
						<?php endif; ?>
					</form>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( Quest_Confirm::is_pending( $member ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="quest_confirm_member">
					<input type="hidden" name="member" value="<?php echo esc_attr( (string) $member ); ?>">
					<?php wp_nonce_field( 'quest_confirm_member_' . $member ); ?>
					<button class="button"><?php esc_html_e( 'Mark the email as confirmed', 'quest-core' ); ?></button>
				</form>
			<?php endif; ?>
			<?php

		elseif ( 'talks' === $tab ) :
			$type = isset( Quest_Records::talk_types()[ $type ] ) ? $type : 'chat';
			$types_row( $type, array_filter( array( 'member' => $member, 'tab' => 'talks', 'q' => rawurlencode( $search ) ) ) );
			$search_box( array( 'member' => $member, 'tab' => 'talks', 'type' => $type ), __( 'Words in the messages', 'quest-core' ), $search );
			$res = Quest_Records::talks( $type, $member, $search, $page_1 );
			if ( $res['items'] || '' !== $search ) {
				Quest_Read_Log::add( 'list_' . $type, 0, $member, 0, count( $res['items'] ), array(), $search );
			}
			$talks( $type, $res );
			$pager( Quest_Records::url( array_filter( array( 'member' => $member, 'tab' => 'talks', 'type' => $type, 'q' => rawurlencode( $search ) ) ) ), $page_1, (int) ceil( $res['total'] / $per ) );

		elseif ( 'money' === $tab ) :
			$all   = array( 'period' => 'all' );
			$total = Quest_Finances::count( $member, $all );
			$rows  = array();
			foreach ( Quest_Finances::rows( $member, $all, $per, ( $page_1 - 1 ) * $per ) as $r ) {
				$rows[] = array(
					esc_html( $when( $r->created_at ) ),
					esc_html( Quest_Finances::types()[ $r->type ]['label'] ?? $r->type ),
					esc_html( $r->description ) . ( $r->reference ? '<br><small>' . esc_html( $r->reference ) . '</small>' : '' ) . ( $r->is_sample ? ' <small>(' . esc_html__( 'sample', 'quest-core' ) . ')</small>' : '' ),
					$r->counterparty_id ? $person( (int) $r->counterparty_id ) : '—',
					esc_html( Quest_Finances::statuses()[ $r->status ] ?? $r->status ),
					(int) $r->amount ? esc_html( Quest_Finances::money( (int) $r->amount, true ) ) : '—',
					(int) $r->coins ? esc_html( Quest_Finances::coins( (int) $r->coins, true ) ) : '—',
				);
			}
			echo '<p>' . esc_html( sprintf( /* translators: %s: number */ _n( '%s transaction', '%s transactions', $total, 'quest-core' ), number_format_i18n( $total ) ) ) . '</p>';
			$table( array( __( 'Date', 'quest-core' ), __( 'Type', 'quest-core' ), __( 'Details', 'quest-core' ), __( 'With', 'quest-core' ), __( 'Status', 'quest-core' ), __( 'Amount', 'quest-core' ), __( 'Coins', 'quest-core' ) ), $rows, __( 'No transactions yet.', 'quest-core' ) );
			$pager( Quest_Records::member_url( $member, 'money' ), $page_1, (int) ceil( $total / $per ) );

			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Boosts::table(), array( 'user_id' ), $member ) as $r ) {
				$rows[] = array( esc_html( Quest_Boosts::title( $r->kind, (int) $r->object_id ) ), esc_html( $when( $r->starts_at ) . ' ' . Quest_I18n::arrow() . ' ' . $when( $r->ends_at ) ), esc_html( Quest_Finances::coins( (int) $r->coins ) ), esc_html( number_format_i18n( (int) $r->views ) . ' / ' . number_format_i18n( (int) $r->clicks ) ), esc_html( Quest_Records::label( $r->status ) ) );
			}
			echo '<h2>' . esc_html__( 'Boosts', 'quest-core' ) . '</h2>';
			$table( array( __( 'What', 'quest-core' ), __( 'When', 'quest-core' ), __( 'Coins', 'quest-core' ), __( 'Views / clicks', 'quest-core' ), __( 'Status', 'quest-core' ) ), $rows, __( 'No boosts.', 'quest-core' ) );

		elseif ( 'work' === $tab ) :
			$rows = array();
			foreach ( Quest_Records::quests_of( $member ) as $p ) {
				$mine = Quest_Quests::role_of( $p->ID, $member );
				$rows[] = array(
					'<a href="' . esc_url( Quest_Quests::url( $p->ID ) ) . '" target="_blank" rel="noopener">' . esc_html( $p->post_title ) . '</a>',
					$person( Quest_Quests::company( $p->ID ) ),
					$mine ? esc_html( $mine['title'] . ' · ' . Quest_Finances::money( (int) $mine['pay'] ) ) : '—',
					esc_html( Quest_Records::quest_state( $p->ID ) ),
					'<a class="button" href="' . esc_url( Quest_Records::quest_url( $p->ID ) ) . '">' . esc_html__( 'Conversation and history', 'quest-core' ) . '</a>',
				);
			}
			echo '<h2>' . esc_html__( 'Co-op quests', 'quest-core' ) . '</h2>';
			$table( array( __( 'Quest', 'quest-core' ), __( 'Company', 'quest-core' ), __( 'Their role', 'quest-core' ), __( 'Status', 'quest-core' ), '' ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_Records::orders_of( $member ) as $p ) {
				$rows[] = array(
					'<a href="' . esc_url( Quest_Orders::url( $p->ID ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) get_post_meta( $p->ID, '_o_title', true ) ) . '</a>',
					$person( Quest_Orders::buyer( $p->ID ) ),
					$person( Quest_Orders::seller( $p->ID ) ),
					esc_html( Quest_Finances::money( (int) Quest_Orders::pkg( $p->ID )['price'] ) ),
					esc_html( Quest_Orders::states()[ Quest_Orders::state( $p->ID ) ] ?? '' ),
					'<a class="button" href="' . esc_url( Quest_Records::url( array( 'view' => 'talk', 'type' => 'order', 'id' => $p->ID ) ) ) . '">' . esc_html__( 'Messages and events', 'quest-core' ) . '</a>',
				);
			}
			echo '<h2>' . esc_html__( 'Orders', 'quest-core' ) . '</h2>';
			$table( array( __( 'Service', 'quest-core' ), __( 'Buyer', 'quest-core' ), __( 'Creator', 'quest-core' ), __( 'Price', 'quest-core' ), __( 'Status', 'quest-core' ), '' ), $rows, __( 'None.', 'quest-core' ) );

			$live = array( 'publish' => __( 'Live', 'quest-core' ), 'draft' => __( 'Paused', 'quest-core' ), 'trash' => __( 'Deleted (kept 30 days)', 'quest-core' ) );
			foreach ( array( Quest_Services::POST_TYPE => __( 'Services', 'quest-core' ), Quest_Feed::POST_TYPE => __( 'Posts and Solo quests', 'quest-core' ) ) as $pt => $label ) {
				$rows = array();
				foreach ( Quest_Records::posts_of( $member, $pt ) as $p ) {
					$solo = 'solo' === get_post_meta( $p->ID, '_quest_kind', true );
					$name = $solo ? (string) get_post_meta( $p->ID, '_q_title', true ) : ( Quest_Services::POST_TYPE === $pt ? $p->post_title : wp_strip_all_tags( $p->post_content ) );
					$name = esc_html( wp_html_excerpt( $name, 200, '…' ) ?: '#' . $p->ID );
					$link = 'trash' === $p->post_status ? '' : ( Quest_Services::POST_TYPE === $pt ? Quest_Services::url( $p->ID ) : ( $solo ? Quest_Solo::url( $p->ID ) : '' ) );
					$rows[] = array( ( $solo ? '<strong>' . esc_html__( 'Solo quest', 'quest-core' ) . '</strong> · ' : ( Quest_Shares::is_share( $p->ID ) ? '<strong>' . esc_html__( 'Shared post', 'quest-core' ) . '</strong> · ' : '' ) ) . ( $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . $name . '</a>' : $name ), esc_html( $live[ $p->post_status ] ?? $p->post_status ), esc_html( $when( $p->post_date_gmt ) ) );
				}
				echo '<h2>' . esc_html( $label ) . '</h2>';
				$table( array( __( 'What', 'quest-core' ), __( 'Status', 'quest-core' ), __( 'When', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );
			}

			$rows = array();
			foreach ( Quest_Records::comments_of( $member ) as $c ) {
				$rows[] = array( $text( $c->comment_content ), $person( (int) get_post_field( 'post_author', (int) $c->comment_post_ID ) ), esc_html( $when( $c->comment_date_gmt ) ) );
			}
			echo '<h2>' . esc_html__( 'Comments', 'quest-core' ) . '</h2>';
			$table( array( __( 'Comment', 'quest-core' ), __( 'On a post by', 'quest-core' ), __( 'When', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );

		elseif ( 'history' === $tab ) :
			$what = array( 'warning' => __( 'Warning', 'quest-core' ), 'suspension' => __( 'Suspension', 'quest-core' ), 'lifted' => __( 'Suspension lifted', 'quest-core' ) );
			$rows = array();
			foreach ( Quest_Sanctions::history( $member ) as $l ) {
				$rows[] = array( esc_html( $when( $l->created_at ) ), esc_html( $what[ $l->kind ] ?? $l->kind ), $text( (string) $l->reason ), $person( (int) $l->by_user ) );
			}
			echo '<h2>' . esc_html__( 'Warnings and suspensions', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'What', 'quest-core' ), __( 'Reason', 'quest-core' ), __( 'By', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Appeals::table(), array( 'user_id' ), $member ) as $r ) {
				$rows[] = array( esc_html( $when( $r->created_at ) ), $text( (string) $r->body ), esc_html( Quest_Appeals::outcome( $r ) ) . ( $r->note ? '<br>' . $text( $r->note ) : '' ), $r->decided_by ? $person( (int) $r->decided_by ) : '' );
			}
			echo '<h2>' . esc_html__( 'Appeals', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'Their appeal', 'quest-core' ), __( 'Decision', 'quest-core' ), __( 'By', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Reports::table(), array( 'subject', 'reporter' ), $member ) as $r ) {
				$rows[] = array( esc_html( $when( $r->created_at ) ), $person( (int) $r->reporter ), $person( (int) $r->subject ), esc_html( ( Quest_Reports::kinds()[ $r->kind ] ?? $r->kind ) . ' · ' . ( Quest_Reports::reasons()[ $r->reason ] ?? $r->reason ) ) . ( $r->details ? '<br>' . $text( $r->details ) : '' ), 'open' === $r->status ? esc_html__( 'Waiting', 'quest-core' ) : esc_html( Quest_Reports::outcome( $r ) ) );
			}
			echo '<h2>' . esc_html__( 'Reports by or about them', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'Reported by', 'quest-core' ), _x( 'About', 'subject', 'quest-core' ), __( 'Why', 'quest-core' ), __( 'Decision', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Disputes::table(), array( 'subject', 'writer' ), $member ) as $r ) {
				$rows[] = array( esc_html( $when( $r->created_at ) ), $person( (int) $r->subject ), $person( (int) $r->writer ), $text( (string) $r->reason ), esc_html( Quest_Records::label( $r->status ) ) . ( $r->note ? '<br>' . $text( $r->note ) : '' ) );
			}
			echo '<h2>' . esc_html__( 'Review disputes', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'Disputed by', 'quest-core' ), __( 'Review by', 'quest-core' ), __( 'Why', 'quest-core' ), __( 'Decision', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_XP::history( $member, 200 ) as $r ) {
				$rows[] = array( esc_html( $when( $r->created_at ) ), esc_html( Quest_XP::source_label( $r->source ) ), esc_html( '+' . number_format_i18n( (int) $r->xp ) ) );
			}
			echo '<h2>' . esc_html__( 'XP', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'From', 'quest-core' ), 'XP' ), $rows, __( 'None.', 'quest-core' ) );

			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Notify::table(), array( 'user_id' ), $member, 100 ) as $r ) {
				$n = Quest_Notify::shape( (array) $r );
				if ( $n ) {
					$rows[] = array( esc_html( $n['date'] ), esc_html( $n['text'] ), $n['unread'] ? esc_html__( 'Not read', 'quest-core' ) : esc_html__( 'Read', 'quest-core' ) );
				}
			}
			echo '<h2>' . esc_html__( 'Latest notifications', 'quest-core' ) . '</h2>';
			$table( array( __( 'When', 'quest-core' ), __( 'Notification', 'quest-core' ), '' ), $rows, __( 'None.', 'quest-core' ) );

			$res = Quest_Read_Log::rows( 0, '', array( $member ), 1 );
			echo '<h2>' . esc_html__( 'Admins who read their messages', 'quest-core' ) . '</h2>';
			$reads( $res['items'] );
			echo $res['total'] > count( $res['items'] ) ? '<p><a class="button" href="' . esc_url( Quest_Read_Log::url( array( 'q' => rawurlencode( $user->user_email ) ) ) ) . '">' . esc_html__( 'See all', 'quest-core' ) . '</a></p>' : '';

		elseif ( 'copilot' === $tab ) :
			echo '<p class="description">' . esc_html( sprintf( /* translators: %d: days */ __( 'What they asked the co-pilot and what it answered. Quest keeps it for %d days.', 'quest-core' ), Quest_Copilot::KEEP_DAYS ) ) . '</p>';
			$read = Quest_Records::copilot_lines( $member );
			if ( $read ) {
				Quest_Read_Log::add( 'copilot', 0, $member, 0, count( $read ), $read );
			}
			$lines( $read );

		else :
			?>
			<p class="description" style="max-width:860px;margin:12px 0;"><?php esc_html_e( 'Everything saved on the account, except the password (nobody can read it), the member’s own co-pilot key and the scrambled codes of the devices they use.', 'quest-core' ); ?></p>
			<?php
			$rows = array();
			foreach ( Quest_Records::saved_data( $member ) as $k => $v ) {
				$rows[] = array( '<strong>' . esc_html( Quest_Records::label( $k ) ) . '</strong>', Quest_Records::value( $k, $v, $member ) );
			}
			$table( array( __( 'What', 'quest-core' ), __( 'Saved value', 'quest-core' ) ), $rows, __( 'Nothing saved yet.', 'quest-core' ) );
			$rows = array();
			foreach ( Quest_Records::table_rows( Quest_Availability::table(), array( 'user_id' ), $member ) as $r ) {
				$rows[] = array( esc_html( $r->start_date . ' ' . Quest_I18n::arrow() . ' ' . $r->end_date ), esc_html( Quest_Records::label( $r->status ) ), $text( (string) $r->note ) );
			}
			echo '<h2>' . esc_html__( 'Calendar', 'quest-core' ) . '</h2>';
			$table( array( __( 'Days', 'quest-core' ), __( 'Status', 'quest-core' ), __( 'Note', 'quest-core' ) ), $rows, __( 'None.', 'quest-core' ) );
		endif;

	elseif ( $member ) :
		echo '<p>' . esc_html__( 'This account no longer exists.', 'quest-core' ) . '</p>';

	/* ---------------------------------------------------------------- All members */
	else :
		$search_box( array(), __( 'Name or email', 'quest-core' ), $search, function () use ( $type, $types ) {
			echo '<label class="screen-reader-text" for="qm-type">' . esc_html__( 'Account type', 'quest-core' ) . '</label><select name="type" id="qm-type"><option value="">' . esc_html__( 'All types', 'quest-core' ) . '</option>';
			foreach ( $types as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		} );
		$res  = Quest_Records::members( $search, $type, $page_1 );
		$rows = array();
		foreach ( $res['items'] as $u ) {
			$rows[] = array(
				'<strong>' . $person( $u->ID ) . '</strong>',
				esc_html( $u->user_email ) . ( Quest_Confirm::is_pending( $u->ID ) ? '<br><small>' . esc_html__( 'not confirmed', 'quest-core' ) . '</small>' : '' ),
				esc_html( $types[ Quest_Accounts::role_of( $u->ID ) ] ?? '' ),
				esc_html( $when( $u->user_registered ) ),
				esc_html( number_format_i18n( Quest_Profiles::level( $u->ID ) ) ),
				esc_html( number_format_i18n( Quest_Coins::balance( $u->ID ) ) ),
				Quest_Closing::is_closing( $u->ID ) ? '<strong>' . esc_html_x( 'Closing', 'account state', 'quest-core' ) . '</strong>' : ( Quest_Sanctions::is_suspended( $u->ID ) ? '<strong>' . esc_html__( 'Suspended', 'quest-core' ) . '</strong>' : esc_html__( 'Active', 'quest-core' ) ),
			);
		}
		echo '<p>' . esc_html( sprintf( /* translators: %s: number */ _n( '%s member', '%s members', $res['total'], 'quest-core' ), number_format_i18n( $res['total'] ) ) ) . '</p>';
		$table( array( __( 'Name', 'quest-core' ), __( 'Email', 'quest-core' ), __( 'Type', 'quest-core' ), __( 'Joined', 'quest-core' ), __( 'Level', 'quest-core' ), __( 'Coins', 'quest-core' ), __( 'Status', 'quest-core' ) ), $rows, __( 'Nobody found.', 'quest-core' ) );
		$pager( Quest_Records::url( array_filter( array( 'q' => rawurlencode( $search ), 'type' => $type ) ) ), $page_1, (int) ceil( $res['total'] / $per ) );
	endif;
	// phpcs:enable
	?>
</div>
