<?php
/**
 * Members page: /members/?q=name&type=creator|company|explorer
 * A theme can override this file with quest/members.php.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search.
$q     = mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ), 0, 60 );
$type  = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
$page  = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$types = Quest_Members::types();
$type  = isset( $types[ $type ] ) ? $type : '';
$found = Quest_Members::search( $q, $type, $page );
$pages = max( 1, (int) ceil( $found['total'] / Quest_Members::PER_PAGE ) );
// Boosted spots: creator profiles and company profiles that match this same search.
$b_kinds = array_values( array_intersect_key( array( 'creator' => 'profile', 'company' => 'company' ), '' === $type ? array( 'creator' => 1, 'company' => 1 ) : array( $type => 1 ) ) );
if ( $b_kinds && $found['users'] ) {
	$found['users'] = Quest_Boosts::fill(
		$b_kinds,
		$found['users'],
		fn( $u ) => array( 'company' === Quest_Accounts::role_of( $u->ID ) ? 'company' : 'profile', (int) $u->ID ),
		function ( array $ids, string $kind ) use ( $q ) {
			$out = array();
			foreach ( Quest_Members::search( $q, 'company' === $kind ? 'company' : 'creator', 1, count( $ids ), $ids )['users'] as $u ) {
				$out[ (int) $u->ID ] = $u;
			}
			return $out;
		},
		Quest_Boosts::slots( Quest_Members::PER_PAGE )
	);
}

get_header();
?>
<div class="q-members">
	<header class="q-members__head">
		<h1><?php esc_html_e( 'Members', 'quest-core' ); ?></h1>
		<form class="q-members__form" method="get" action="<?php echo esc_url( Quest_Members::url() ); ?>" role="search">
			<label class="screen-reader-text" for="q-members-q"><?php esc_html_e( 'Search members by name', 'quest-core' ); ?></label>
			<input id="q-members-q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search by name…', 'quest-core' ); ?>">
			<?php if ( $type ) : ?><input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>"><?php endif; ?>
			<button type="submit" class="q-btn"><?php esc_html_e( 'Search', 'quest-core' ); ?></button>
		</form>
		<nav class="q-members__filters" aria-label="<?php esc_attr_e( 'Account type', 'quest-core' ); ?>">
			<a class="q-fchip" href="<?php echo esc_url( Quest_Members::url( array( 'q' => $q ) ) ); ?>" aria-current="<?php echo '' === $type ? 'page' : 'false'; ?>"><?php esc_html_e( 'Everyone', 'quest-core' ); ?></a>
			<?php foreach ( $types as $key => $label ) : ?>
				<a class="q-fchip" href="<?php echo esc_url( Quest_Members::url( array( 'q' => $q, 'type' => $key ) ) ); ?>" aria-current="<?php echo $key === $type ? 'page' : 'false'; ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<p class="q-muted" role="status">
			<?php
			echo esc_html( '' === $q
				/* translators: %d: number of members */
				? sprintf( _n( '%d member, newest first', '%d members, newest first', $found['total'], 'quest-core' ), $found['total'] )
				/* translators: 1: number of members, 2: search text */
				: sprintf( _n( '%1$d member matches "%2$s"', '%1$d members match "%2$s"', $found['total'], 'quest-core' ), $found['total'], $q ) );
			?>
		</p>
	</header>

	<?php if ( ! $found['users'] ) : ?>
		<section class="q-empty"><p><?php esc_html_e( 'No members found. Check the spelling, or try part of the name.', 'quest-core' ); ?></p></section>
	<?php else : ?>
		<ul class="q-mcards">
			<?php foreach ( $found['users'] as $user ) : $m = Quest_Members::card( $user ); $b_kind = 'company' === $m['role'] ? 'company' : 'profile'; ?>
				<li>
					<a class="q-mcard<?php echo Quest_Boosts::placed( $b_kind, $m['id'] ) ? ' is-rec' : ''; ?>" href="<?php echo esc_url( Quest_Boosts::link( $m['url'], $b_kind, $m['id'] ) ); ?>">
						<span class="q-mcard__pic q-dock__pic--<?php echo esc_attr( $m['border'] ); ?>"><?php if ( $m['avatar'] ) : ?><img src="<?php echo esc_url( $m['avatar'] ); ?>" alt="" width="56" height="56" loading="lazy"><?php else : ?><?php echo esc_html( $m['initial'] ); ?><?php endif; ?></span>
						<span class="q-mcard__body">
							<b class="q-mcard__name"><?php echo esc_html( $m['name'] ); ?><?php echo $m['verified'] ? Quest_Companies::tick( $m['id'], 16 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></b>
							<?php if ( $m['line'] ) : ?><span class="q-mcard__line"><?php echo esc_html( $m['line'] ); ?></span><?php endif; ?>
							<span class="q-mcard__meta">
								<span class="q-mcard__type q-mcard__type--<?php echo esc_attr( $m['role'] ); ?>"><?php echo esc_html( $m['type'] ); ?></span>
								<?php if ( $m['level'] ) : ?><span class="q-num"><?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( (string) $m['level'] ); ?></span><?php endif; ?>
								<?php if ( $m['rank'] ) : ?><span><?php echo esc_html( $m['rank'] ); ?></span><?php endif; ?>
								<?php echo Quest_Boosts::label( $b_kind, $m['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $pages > 1 ) : ?>
			<nav class="q-fin__pager" aria-label="<?php esc_attr_e( 'Pages', 'quest-core' ); ?>">
				<?php if ( $page > 1 ) : ?><a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Members::url( array( 'q' => $q, 'type' => $type, 'pg' => $page - 1 ) ) ); ?>"><?php esc_html_e( 'Previous', 'quest-core' ); ?></a><?php endif; ?>
				<span class="q-muted"><?php /* translators: 1: page, 2: pages */ echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'quest-core' ), $page, $pages ) ); ?></span>
				<?php if ( $page < $pages ) : ?><a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Members::url( array( 'q' => $q, 'type' => $type, 'pg' => $page + 1 ) ) ); ?>"><?php esc_html_e( 'Next', 'quest-core' ); ?></a><?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
</div>
<?php
get_footer();
