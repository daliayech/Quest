<?php
/**
 * Showcase page: creators' finished work, by category, with filters and scores.
 * /showcase/, /showcase/{category}/, /showcase/{category}/{specialty}/
 * A theme can override this file with quest/showcase.php.
 */

defined( 'ABSPATH' ) || exit;

$v      = Quest_Showcase::viewed();
$cat    = $v['cat'];
$spec   = $v['spec'];
$f      = Quest_Showcase::filters();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
$page   = max( 1, absint( $_GET['pg'] ?? 1 ) );
$res    = Quest_Showcase::search( $cat, $spec, $f, $page );
$b_kind = 'work' === $f['show'] ? 'solo' : 'service';
if ( $res['posts'] ) { // 2 boosted spots a page, from items that pass the same filters.
	$res['posts'] = Quest_Boosts::fill(
		array( $b_kind ),
		$res['posts'],
		fn( $p ) => array( $b_kind, (int) $p->ID ),
		function ( array $ids ) use ( $cat, $spec, $f ) {
			$out = array();
			foreach ( Quest_Showcase::search( $cat, $spec, $f + array( 'ids' => $ids ) )['posts'] as $p ) {
				$out[ (int) $p->ID ] = $p;
			}
			return $out;
		},
		array( 3, 10 )
	);
}
$viewer = get_current_user_id();
$saved  = $viewer ? Quest_Feed::saved( $viewer ) : array();
$ranks  = Quest_Rewards::ranks();
$show   = $f['show'];
$work   = 'work' === $show;
$sorts  = Quest_Showcase::sorts( $show );
$tools  = array_values( array_unique( array_merge( $f['tools'], Quest_Showcase::popular_tools( $cat, $show ) ) ) );
$groups = Quest_Specialties::grouped();
$here   = fn( array $args = array() ) => Quest_Showcase::url( $cat, $spec, $args );
// Every filter in use, to carry into links (budget presets don't need their min and max).
$keep = $f;
if ( 'custom' !== $f['budget'] ) {
	unset( $keep['pmin'], $keep['pmax'] );
}
$in_show = array( 'show' => $show );

// Tiles: the categories on the main page; inside a category, its specialties.
$tiles = array();
if ( ! $cat ) {
	$counts = Quest_Showcase::counts( '_q_sc_cat', $show );
	foreach ( $groups as $g ) {
		$tiles[] = array( 'name' => $g['term']->name, 'url' => Quest_Showcase::url( $g['term'], null, $in_show ), 'n' => $counts[ $g['term']->term_id ] ?? 0, 'on' => false, 'icon' => $g['term']->name );
	}
} else {
	$counts = Quest_Showcase::counts( 'specialty', $show );
	foreach ( $groups as $g ) {
		if ( (int) $g['term']->term_id !== (int) $cat->term_id ) {
			continue;
		}
		foreach ( $g['specialties'] as $s ) {
			$on      = $spec && (int) $spec->term_id === (int) $s->term_id;
			$tiles[] = array( 'name' => $s->name, 'url' => $on ? Quest_Showcase::url( $cat, null, $in_show ) : Quest_Showcase::url( $cat, $s, $in_show ), 'n' => $counts[ $s->term_id ] ?? 0, 'on' => $on, 'icon' => $cat->name );
		}
	}
	// Specialties with work first, then A to Z.
	usort( $tiles, fn( $a, $b ) => ( $b['n'] > 0 ) <=> ( $a['n'] > 0 ) ?: strcasecmp( $a['name'], $b['name'] ) );
}

$title = $spec ? $spec->name : ( $cat ? $cat->name : __( 'Showcase', 'quest-core' ) );
if ( $work ) {
	$sub = $spec
		/* translators: %s: specialty */
		? sprintf( __( 'Finished %s work by Quest creators, scored by the community.', 'quest-core' ), $spec->name )
		: ( $cat
			/* translators: %s: category */
			? sprintf( __( 'Browse %s work by Quest creators. Pick a specialty to narrow it down.', 'quest-core' ), $cat->name )
			: __( 'Finished work by Quest creators, scored out of 100 by the community.', 'quest-core' ) );
} else {
	$sub = $spec
		/* translators: %s: specialty */
		? sprintf( __( '%s services from Quest creators, scored by the buyers who ordered them.', 'quest-core' ), $spec->name )
		: ( $cat
			/* translators: %s: category */
			? sprintf( __( 'Order %s services from Quest creators. Pick a specialty to narrow it down.', 'quest-core' ), $cat->name )
			: __( 'Order services from Quest creators, scored out of 100 by the buyers. Pay once, Quest holds the money until you accept the work.', 'quest-core' ) );
}

// The filter fields, printed in the bar's dropdowns and again in the All filters panel.
$field = function ( string $group, string $p ) use ( $f, $ranks, $tools ) {
	if ( 'budget' === $group ) : ?>
		<fieldset class="q-sc__fs" data-q-sc-budget><legend><?php esc_html_e( 'Budget', 'quest-core' ); ?></legend>
			<label class="q-sc__opt"><input type="radio" name="budget" value="" <?php checked( '', $f['budget'] ); ?>> <span><?php esc_html_e( 'Any budget', 'quest-core' ); ?></span></label>
			<?php foreach ( Quest_Showcase::budgets() as $key => $b ) : ?>
				<label class="q-sc__opt"><input type="radio" name="budget" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $f['budget'] ); ?>> <span><?php echo esc_html( $b[2] ); ?></span></label>
			<?php endforeach; ?>
			<label class="q-sc__opt"><input type="radio" name="budget" value="custom" <?php checked( 'custom', $f['budget'] ); ?>> <span><?php esc_html_e( 'Custom', 'quest-core' ); ?></span></label>
			<span class="q-sc__range">
				<label><span class="screen-reader-text"><?php esc_html_e( 'Minimum price in TND', 'quest-core' ); ?></span><input type="number" name="pmin" min="0" step="1" inputmode="numeric" placeholder="<?php esc_attr_e( 'Min TND', 'quest-core' ); ?>" value="<?php echo 'custom' === $f['budget'] && $f['pmin'] ? (int) $f['pmin'] : ''; ?>" data-q-sc-custom></label>
				<span aria-hidden="true">–</span>
				<label><span class="screen-reader-text"><?php esc_html_e( 'Maximum price in TND', 'quest-core' ); ?></span><input type="number" name="pmax" min="0" step="1" inputmode="numeric" placeholder="<?php esc_attr_e( 'Max TND', 'quest-core' ); ?>" value="<?php echo 'custom' === $f['budget'] && $f['pmax'] ? (int) $f['pmax'] : ''; ?>" data-q-sc-custom></label>
			</span>
		</fieldset>
	<?php elseif ( 'delivery' === $group ) : ?>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Delivery time', 'quest-core' ); ?></legend>
			<?php foreach ( Quest_Showcase::delivery_steps() as $d => $label ) : ?>
				<label class="q-sc__opt"><input type="radio" name="days" value="<?php echo (int) $d; ?>" <?php checked( $d, $f['days'] ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
			<?php endforeach; ?>
			<label class="q-sc__opt"><input type="radio" name="days" value="" <?php checked( 0, $f['days'] ); ?>> <span><?php esc_html_e( 'Anytime', 'quest-core' ); ?></span></label>
		</fieldset>
	<?php elseif ( 'score' === $group ) : ?>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Overall score', 'quest-core' ); ?></legend>
			<label class="q-sc__opt"><input type="radio" name="score" value="" <?php checked( 0, $f['score'] ); ?>> <span><?php esc_html_e( 'Any score', 'quest-core' ); ?></span></label>
			<?php foreach ( Quest_Showcase::score_steps() as $min => $label ) : ?>
				<label class="q-sc__opt"><input type="radio" name="score" value="<?php echo (int) $min; ?>" <?php checked( $min, $f['score'] ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
	<?php elseif ( 'creator' === $group ) : ?>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Rank', 'quest-core' ); ?></legend>
			<div class="q-sc__ranks">
				<?php foreach ( $ranks as $key => $r ) : ?>
					<label class="q-sc__opt"><input type="checkbox" name="rank[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $f['rank'], true ) ); ?>> <span class="q-rankchip q-rankchip--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $r['label'] ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Creator level', 'quest-core' ); ?></legend>
			<label class="q-sc__opt"><input type="radio" name="lv" value="" <?php checked( 0, $f['lv'] ); ?>> <span><?php esc_html_e( 'Any level', 'quest-core' ); ?></span></label>
			<?php foreach ( Quest_Showcase::level_steps() as $lv ) : ?>
				<label class="q-sc__opt"><input type="radio" name="lv" value="<?php echo (int) $lv; ?>" <?php checked( $lv, $f['lv'] ); ?>> <span><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'Level %d and up', 'quest-core' ), $lv ) ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
	<?php elseif ( 'tools' === $group ) : ?>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Tools used', 'quest-core' ); ?></legend>
			<?php if ( $tools ) : ?>
				<div class="q-sc__tools">
					<?php foreach ( $tools as $t ) : ?>
						<label class="q-sc__opt"><input type="checkbox" name="tools[]" value="<?php echo esc_attr( $t ); ?>" <?php checked( in_array( $t, $f['tools'], true ) ); ?>> <span><?php echo esc_html( $t ); ?></span></label>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="q-muted q-small"><?php esc_html_e( 'No tools listed on this work yet.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</fieldset>
	<?php elseif ( 'toggles' === $group ) : ?>
		<fieldset class="q-sc__fs"><legend><?php esc_html_e( 'Show only', 'quest-core' ); ?></legend>
			<?php foreach ( Quest_Showcase::toggles() as $key => $label ) : ?>
				<label class="q-sc__opt"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( 1, $f[ $key ] ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
	<?php endif;
};

// Active filters as removable chips.
$chips = array();
if ( '' !== $f['q'] ) {
	/* translators: %s: search words */
	$chips[] = array( sprintf( __( '“%s”', 'quest-core' ), $f['q'] ), array( 'q' => '' ) );
}
if ( $f['budget'] ) {
	$chips[] = array(
		isset( Quest_Showcase::budgets()[ $f['budget'] ] ) ? Quest_Showcase::budgets()[ $f['budget'] ][2]
			/* translators: 1: min, 2: max */
			: sprintf( __( '%1$s – %2$s TND', 'quest-core' ), $f['pmin'] ? number_format_i18n( $f['pmin'] ) : '0', $f['pmax'] ? number_format_i18n( $f['pmax'] ) : '∞' ),
		array( 'budget' => '', 'pmin' => 0, 'pmax' => 0 ),
	);
}
if ( $f['days'] ) {
	$chips[] = array( Quest_Showcase::delivery_steps()[ $f['days'] ], array( 'days' => 0 ) );
}
if ( $f['score'] ) {
	/* translators: %d: minimum score */
	$chips[] = array( sprintf( __( 'Score %d+', 'quest-core' ), $f['score'] ), array( 'score' => 0 ) );
}
foreach ( $f['rank'] as $r ) {
	$chips[] = array( $ranks[ $r ]['label'], array( 'rank' => array_values( array_diff( $f['rank'], array( $r ) ) ) ) );
}
if ( $f['lv'] ) {
	/* translators: %d: level */
	$chips[] = array( sprintf( __( 'Level %d+', 'quest-core' ), $f['lv'] ), array( 'lv' => 0 ) );
}
foreach ( $f['tools'] as $t ) {
	$chips[] = array( $t, array( 'tools' => array_values( array_diff( $f['tools'], array( $t ) ) ) ) );
}
foreach ( Quest_Showcase::toggles() as $key => $label ) {
	if ( $f[ $key ] ) {
		$chips[] = array( $label, array( $key => 0 ) );
	}
}

$n_score   = $f['score'] ? 1 : 0;
$n_budget  = $f['budget'] ? 1 : 0;
$n_days    = $f['days'] ? 1 : 0;
$n_creator = count( $f['rank'] ) + ( $f['lv'] ? 1 : 0 );
$n_tools   = count( $f['tools'] );
$n_all     = count( $chips );

get_header();
?>
<div class="q-sc" data-q-sc>
	<nav class="q-sc__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'quest-core' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php esc_attr_e( 'Home', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/></svg></a>
		<span aria-hidden="true">/</span>
		<?php if ( $cat ) : ?>
			<a href="<?php echo esc_url( Quest_Showcase::url( null, null, $in_show ) ); ?>"><?php esc_html_e( 'Showcase', 'quest-core' ); ?></a>
			<?php if ( $spec ) : ?>
				<span aria-hidden="true">/</span>
				<a href="<?php echo esc_url( Quest_Showcase::url( $cat, null, $in_show ) ); ?>"><?php echo esc_html( $cat->name ); ?></a>
			<?php endif; ?>
		<?php else : ?>
			<span><?php esc_html_e( 'Showcase', 'quest-core' ); ?></span>
		<?php endif; ?>
	</nav>

	<header class="q-sc__head">
		<h1><?php echo esc_html( $title ); ?></h1>
		<p class="q-sc__sub"><?php echo esc_html( $sub ); ?>
			<?php if ( $work && Quest_Solo::can_post( $viewer ) ) : ?>
				<span class="q-sc__subsep" aria-hidden="true"></span><a class="q-sc__how" href="<?php echo esc_url( Quest_Profiles::profile_url( $viewer ) . '#post-solo' ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'Show your own work', 'quest-core' ); ?></a>
			<?php elseif ( ! $work && Quest_Services::can_sell( $viewer ) ) : ?>
				<span class="q-sc__subsep" aria-hidden="true"></span><a class="q-sc__how" href="<?php echo esc_url( Quest_Services::new_url() ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'Offer a service', 'quest-core' ); ?></a>
			<?php endif; ?>
		</p>
		<nav class="q-sc__shows" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>">
			<?php foreach ( Quest_Showcase::shows() as $key => $label ) : ?>
				<a href="<?php echo esc_url( Quest_Showcase::url( $cat, $spec, array( 'show' => $key ) ) ); ?>"<?php echo $key === $show ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	</header>

	<?php if ( $tiles ) : ?>
		<div class="q-sc__tilewrap" data-q-sc-scroller>
			<button type="button" class="q-sc__scroll q-sc__scroll--prev" data-dir="-1" aria-label="<?php esc_attr_e( 'Scroll back', 'quest-core' ); ?>" hidden>‹</button>
			<ul class="q-sc__tiles<?php echo $cat ? ' q-sc__tiles--pills' : ''; ?>" role="list">
				<?php foreach ( $tiles as $t ) : ?>
					<li><a class="q-sc__tile<?php echo $t['on'] ? ' is-on' : ''; ?>" href="<?php echo esc_url( $t['url'] ); ?>"<?php echo $t['on'] ? ' aria-current="page"' : ''; ?>>
						<span class="q-sc__tileicon"><?php echo Quest_Showcase::icon( $t['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG. ?></span>
						<span class="q-sc__tiletext"><b><?php echo esc_html( $t['name'] ); ?></b>
							<?php if ( ! $cat ) : ?><span class="q-muted q-small"><?php echo esc_html( $work
								/* translators: %s: number of pieces */
								? sprintf( _n( '%s piece', '%s pieces', $t['n'], 'quest-core' ), number_format_i18n( $t['n'] ) )
								/* translators: %s: number of services */
								: sprintf( _n( '%s service', '%s services', $t['n'], 'quest-core' ), number_format_i18n( $t['n'] ) ) ); ?></span><?php endif; ?>
						</span>
					</a></li>
				<?php endforeach; ?>
			</ul>
			<button type="button" class="q-sc__scroll q-sc__scroll--next" data-dir="1" aria-label="<?php esc_attr_e( 'Scroll forward', 'quest-core' ); ?>" hidden>›</button>
		</div>
	<?php endif; ?>

	<form class="q-sc__bar" method="get" action="<?php echo esc_url( Quest_Showcase::url( $cat, $spec ) ); ?>" data-q-sc-form>
		<?php if ( $f['sort'] ) : ?><input type="hidden" name="sort" value="<?php echo esc_attr( $f['sort'] ); ?>"><?php endif; ?>
		<?php if ( $work ) : ?><input type="hidden" name="show" value="work"><?php endif; ?>
		<?php if ( '' !== $f['q'] ) : ?><input type="hidden" name="q" value="<?php echo esc_attr( $f['q'] ); ?>"><?php endif; ?>
		<button type="button" class="q-sc__btn" data-q-sc-all aria-haspopup="dialog" aria-controls="q-sc-all">
			<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></svg>
			<?php esc_html_e( 'All filters', 'quest-core' ); ?><?php if ( $n_all ) : ?> <span class="q-sc__n q-num"><?php echo (int) $n_all; ?></span><?php endif; ?>
		</button>
		<?php
		$drops = $work ? array() : array(
			'budget'   => array( __( 'Budget', 'quest-core' ), $n_budget ),
			'delivery' => array( __( 'Delivery time', 'quest-core' ), $n_days ),
		);
		$drops += array(
			'score'   => array( __( 'Score', 'quest-core' ), $n_score ),
			'creator' => array( __( 'Creator details', 'quest-core' ), $n_creator ),
			'tools'   => array( __( 'Tools', 'quest-core' ), $n_tools ),
		);
		foreach ( $drops as $key => $d ) :
			?>
			<details class="q-sc__drop" data-q-sc-drop>
				<summary class="q-sc__btn<?php echo $d[1] ? ' is-set' : ''; ?>"><?php echo esc_html( $d[0] ); ?><?php if ( $d[1] ) : ?> <span class="q-sc__n q-num"><?php echo (int) $d[1]; ?></span><?php endif; ?>
					<svg class="q-sc__caret" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
				<div class="q-sc__panel">
					<?php $field( $key, 'bar' ); ?>
					<div class="q-sc__panelfoot">
						<button type="button" class="q-sc__clear" data-q-sc-clear><?php esc_html_e( 'Clear all', 'quest-core' ); ?></button>
						<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Apply', 'quest-core' ); ?></button>
					</div>
				</div>
			</details>
		<?php endforeach; ?>
		<span class="q-sc__sep" aria-hidden="true"></span>
		<?php foreach ( Quest_Showcase::toggles() as $key => $label ) : ?>
			<label class="q-sc__toggle"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( 1, $f[ $key ] ); ?> data-q-sc-auto> <span><?php echo esc_html( $label ); ?></span></label>
		<?php endforeach; ?>
		<noscript><button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Filter', 'quest-core' ); ?></button></noscript>
	</form>

	<?php if ( $chips ) : ?>
		<ul class="q-sc__chips" role="list" aria-label="<?php esc_attr_e( 'Filters in use', 'quest-core' ); ?>">
			<?php foreach ( $chips as $c ) : ?>
				<li><a class="q-sc__chip" href="<?php echo esc_url( $here( array_merge( $keep, $c[1] ) ) ); ?>"><?php echo esc_html( $c[0] ); ?> <span aria-hidden="true">×</span><span class="screen-reader-text"><?php esc_html_e( '(remove)', 'quest-core' ); ?></span></a></li>
			<?php endforeach; ?>
			<li><a class="q-sc__clearall" href="<?php echo esc_url( $here( array( 'sort' => $f['sort'], 'show' => $show ) ) ); ?>"><?php esc_html_e( 'Clear all', 'quest-core' ); ?></a></li>
		</ul>
	<?php endif; ?>

	<div class="q-sc__meta">
		<p class="q-muted" role="status"><?php /* translators: %s: number of results */ echo esc_html( sprintf( _n( '%s result', '%s results', $res['total'], 'quest-core' ), number_format_i18n( $res['total'] ) ) ); ?></p>
		<details class="q-sc__drop q-sc__sort" data-q-sc-drop>
			<summary><span class="q-muted"><?php esc_html_e( 'Sort by:', 'quest-core' ); ?></span> <b><?php echo esc_html( $sorts[ $f['sort'] ?: 'best' ] ); ?></b>
				<svg class="q-sc__caret" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
			<ul class="q-sc__panel q-sc__sortlist" role="list">
				<?php foreach ( $sorts as $key => $label ) :
					$on = ( $f['sort'] ?: 'best' ) === $key;
					?>
					<li><a href="<?php echo esc_url( $here( array_merge( $keep, array( 'sort' => 'best' === $key ? '' : $key ) ) ) ); ?>"<?php echo $on ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</details>
	</div>

	<?php if ( $res['posts'] ) : ?>
		<ul class="q-sc__grid" role="list" data-q-feed data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_feed_react' ) ); ?>">
			<?php foreach ( $res['posts'] as $p ) :
				$pid     = $p->ID;
				$author  = (int) $p->post_author;
				$url     = Quest_Boosts::link( $work ? Quest_Solo::url( $pid ) : Quest_Services::url( $pid ), $b_kind, $pid );
				$media   = $work ? Quest_Solo::gallery( $pid ) : Quest_Services::gallery( $pid );
				$score   = $work ? Quest_Solo::score( $pid ) : Quest_Services::score( $pid );
				$s_spec  = $work ? Quest_Solo::specialty( $pid ) : Quest_Services::specialty( $pid );
				$likes   = $work ? count( Quest_Feed::likes( $pid ) ) : 0;
				$border  = Quest_Profiles::border( $author );
				$level   = Quest_Rewards::level_from_xp( Quest_Rewards::xp( $author ) );
				$is_top  = null !== $score['overall'] && $score['overall'] >= Quest_Showcase::TOP_SCORE && $score['count'] >= Quest_Showcase::TOP_MIN;
				$p_title = $work ? Quest_Solo::title( $pid ) : get_the_title( $p );
				?>
				<li class="q-sccard<?php echo Quest_Boosts::placed( $b_kind, $pid ) ? ' is-rec' : ''; ?>">
					<div class="q-sccard__media" data-q-carousel>
						<a class="q-sccard__track" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
							<?php if ( ! $media ) : ?>
								<span class="q-sccard__slide q-sccard__none"><?php echo Quest_Showcase::icon( $s_spec ? (string) get_term( $s_spec->parent )->name : '', 44 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG. ?></span>
							<?php endif; ?>
							<?php foreach ( $media as $i => $m ) : ?>
								<span class="q-sccard__slide">
									<?php if ( 'video' === $m['type'] ) : ?>
										<video src="<?php echo esc_url( $m['url'] ); ?>#t=0.5" muted playsinline preload="metadata"></video>
									<?php else : ?>
										<img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $m['id'], 'medium_large' ) ?: $m['url'] ); ?>" alt="" loading="<?php echo $i ? 'lazy' : 'eager'; ?>" decoding="async">
									<?php endif; ?>
								</span>
							<?php endforeach; ?>
						</a>
						<?php if ( $media && 'video' === $media[0]['type'] ) : ?>
							<span class="q-sccard__play" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></span>
						<?php endif; ?>
						<?php if ( count( $media ) > 1 ) : ?>
							<button type="button" class="q-sccard__nav q-sccard__nav--prev" data-step="-1" aria-label="<?php esc_attr_e( 'Previous image', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
							<button type="button" class="q-sccard__nav q-sccard__nav--next" data-step="1" aria-label="<?php esc_attr_e( 'Next image', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>
							<span class="q-sccard__dots" aria-hidden="true"><?php echo str_repeat( '<i></i>', min( 6, count( $media ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<?php endif; ?>
						<?php if ( $viewer && $viewer !== $author ) : ?>
							<button type="button" class="q-sccard__save" aria-pressed="<?php echo in_array( $pid, $saved, true ) ? 'true' : 'false'; ?>" data-q-react="save" data-id="<?php echo (int) $pid; ?>" title="<?php esc_attr_e( 'Save', 'quest-core' ); ?>">
								<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
								<span class="screen-reader-text"><?php /* translators: %s: work title */ echo esc_html( sprintf( __( 'Save %s', 'quest-core' ), $p_title ) ); ?></span>
							</button>
						<?php elseif ( ! $viewer ) : ?>
							<a class="q-sccard__save" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( $here( $keep ) ), Quest_Accounts::url( 'login' ) ) ); ?>" title="<?php esc_attr_e( 'Log in to save', 'quest-core' ); ?>">
								<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
								<span class="screen-reader-text"><?php esc_html_e( 'Log in to save', 'quest-core' ); ?></span>
							</a>
						<?php endif; ?>
					</div>
					<div class="q-sccard__by">
						<a class="q-sccard__who" href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) ); ?>">
							<span class="q-sccard__ava q-sccard__ava--<?php echo esc_attr( $border ); ?>"><?php echo get_avatar( $author, 28 ); ?></span>
							<span class="q-sccard__name"><?php echo esc_html( get_the_author_meta( 'display_name', $author ) ); ?></span>
						</a>
						<span class="q-sccard__badges">
							<?php echo Quest_Boosts::label( $b_kind, $pid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<?php if ( $is_top ) : ?>
								<span class="q-sccard__top"><?php esc_html_e( 'Top rated', 'quest-core' ); ?> <span aria-hidden="true">◆◆◆</span></span>
							<?php else : ?>
								<span class="q-rankchip q-rankchip--<?php echo esc_attr( $border ); ?>"><?php echo esc_html( Quest_Profiles::border_label( $border ) ); ?></span>
							<?php endif; ?>
							<span class="q-sccard__lv q-num" title="<?php esc_attr_e( 'Creator level', 'quest-core' ); ?>"><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'LV %d', 'quest-core' ), $level ) ); ?></span>
						</span>
					</div>
					<a class="q-sccard__title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $p_title ); ?></a>
					<div class="q-sccard__rate">
						<?php if ( null !== $score['overall'] ) : ?>
							<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 2.5l2.9 6 6.6.8-4.9 4.6 1.3 6.6L12 17.2l-5.9 3.3 1.3-6.6L2.5 9.3l6.6-.8z" fill="currentColor"/></svg>
							<b class="q-num"><?php echo (int) $score['overall']; ?></b><span class="q-muted q-small">/100</span>
							<span class="q-muted">(<?php echo esc_html( number_format_i18n( $score['count'] ) ); ?>)</span>
							<span class="screen-reader-text"><?php /* translators: 1: score, 2: number of reviews */ echo esc_html( sprintf( _n( 'Overall score %1$d out of 100 from %2$d review', 'Overall score %1$d out of 100 from %2$d reviews', $score['count'], 'quest-core' ), $score['overall'], $score['count'] ) ); ?></span>
						<?php else : ?>
							<span class="q-sccard__new"><?php esc_html_e( 'New', 'quest-core' ); ?></span> <span class="q-muted q-small"><?php esc_html_e( 'No reviews yet', 'quest-core' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="q-sccard__foot">
						<?php if ( ! $work ) : ?>
							<span class="q-sccard__spec"><?php echo esc_html( Quest_Services::days_label( Quest_Services::fastest( $pid ) ) ); ?></span>
							<a class="q-sccard__price" href="<?php echo esc_url( $url ); ?>"><span><?php esc_html_e( 'From', 'quest-core' ); ?></span> <b class="q-num"><?php echo esc_html( Quest_Services::price( Quest_Services::from_price( $pid ) ) ); ?></b></a>
						<?php else : ?>
						<?php if ( $s_spec ) : ?><span class="q-sccard__spec"><?php echo esc_html( $s_spec->name ); ?></span><?php endif; ?>
						<span class="q-sccard__likes q-muted" title="<?php esc_attr_e( 'Likes', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="currentColor"/></svg> <span class="q-num"><?php echo esc_html( number_format_i18n( $likes ) ); ?></span><span class="screen-reader-text"> <?php esc_html_e( 'likes', 'quest-core' ); ?></span></span>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( $res['pages'] > 1 ) :
			$last  = $res['pages'];
			$shown = array_unique( array_filter( array( 1, $page - 1, $page, $page + 1, $last ), fn( $n ) => $n >= 1 && $n <= $last ) );
			sort( $shown );
			?>
			<nav class="q-sc__pager" aria-label="<?php esc_attr_e( 'Pages', 'quest-core' ); ?>">
				<?php if ( $page > 1 ) : ?><a class="q-sc__pg" href="<?php echo esc_url( $here( $keep + array( 'pg' => $page - 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous page', 'quest-core' ); ?>">‹</a><?php endif; ?>
				<?php
				$prev = 0;
				foreach ( $shown as $n ) :
					if ( $n - $prev > 1 ) :
						?><span class="q-sc__gap" aria-hidden="true">…</span><?php
					endif;
					$prev = $n;
					?>
					<a class="q-sc__pg q-num" href="<?php echo esc_url( $here( $keep + array( 'pg' => $n > 1 ? $n : 0 ) ) ); ?>"<?php echo $n === $page ? ' aria-current="page"' : ''; ?>><?php echo (int) $n; ?></a>
				<?php endforeach; ?>
				<?php if ( $page < $last ) : ?><a class="q-sc__pg" href="<?php echo esc_url( $here( $keep + array( 'pg' => $page + 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next page', 'quest-core' ); ?>">›</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php else : ?>
		<div class="q-panel q-empty">
			<p><b><?php echo Quest_Showcase::narrowed( $f ) ? ( $work ? esc_html__( 'No work matches these filters.', 'quest-core' ) : esc_html__( 'No service matches these filters.', 'quest-core' ) ) : ( $work ? esc_html__( 'No work here yet.', 'quest-core' ) : esc_html__( 'No services here yet.', 'quest-core' ) ); ?></b></p>
			<p class="q-muted"><?php echo Quest_Showcase::narrowed( $f ) ? esc_html__( 'Try removing a filter or two.', 'quest-core' ) : ( $work ? esc_html__( 'Creators add work here by posting a Solo quest with this specialty.', 'quest-core' ) : esc_html__( 'Creators add services here from Orders, under “My services”.', 'quest-core' ) ); ?></p>
			<?php if ( Quest_Showcase::narrowed( $f ) ) : ?><a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( $here( array( 'sort' => $f['sort'], 'show' => $show ) ) ); ?>"><?php esc_html_e( 'Clear all filters', 'quest-core' ); ?></a><?php endif; ?>
		</div>
	<?php endif; ?>

	<dialog class="q-sc__all" id="q-sc-all" aria-labelledby="q-sc-all-title">
		<form method="get" action="<?php echo esc_url( Quest_Showcase::url( $cat, $spec ) ); ?>">
			<header class="q-sc__allhead">
				<h2 id="q-sc-all-title"><?php esc_html_e( 'All filters', 'quest-core' ); ?></h2>
				<button type="button" class="q-ibtn" data-q-sc-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
			</header>
			<div class="q-sc__allbody">
				<?php if ( $f['sort'] ) : ?><input type="hidden" name="sort" value="<?php echo esc_attr( $f['sort'] ); ?>"><?php endif; ?>
				<?php if ( $work ) : ?><input type="hidden" name="show" value="work"><?php endif; ?>
				<label class="q-field"><span><?php echo $work ? esc_html__( 'Search the work', 'quest-core' ) : esc_html__( 'Search services', 'quest-core' ); ?></span>
					<input type="search" name="q" value="<?php echo esc_attr( $f['q'] ); ?>" placeholder="<?php esc_attr_e( 'Title or description…', 'quest-core' ); ?>"></label>
				<?php if ( ! $cat ) : ?>
					<p class="q-small q-muted"><?php esc_html_e( 'Pick a category from the tiles to see its specialties.', 'quest-core' ); ?></p>
				<?php endif; ?>
				<?php
				foreach ( $work ? array( 'toggles', 'score', 'creator', 'tools' ) : array( 'toggles', 'budget', 'delivery', 'score', 'creator', 'tools' ) as $g ) {
					$field( $g, 'all' );
				}
				?>
			</div>
			<footer class="q-sc__allfoot">
				<button type="button" class="q-sc__clear" data-q-sc-clear><?php esc_html_e( 'Clear all', 'quest-core' ); ?></button>
				<button type="submit" class="q-btn"><?php esc_html_e( 'Show results', 'quest-core' ); ?></button>
			</footer>
		</form>
	</dialog>
</div>
<?php
get_footer();
