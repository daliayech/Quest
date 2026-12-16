<?php
/**
 * Draws every badge as an SVG, so no image files are needed.
 *
 * Icons come from game-icons.net (CC BY 3.0, see assets/badge-icons.php). Each icon is
 * printed once per page as a <symbol> and every badge reuses it with <use>.
 *
 * Lower steps of a ladder share one design: the ladder's icon and colour, with a metal ring
 * that shows the tier (Iron, Bronze, Silver, Gold, Platinum, Diamond: the same order as the ranks)
 * and one gem per step. The top 3 steps of every ladder each get their own design:
 *   3rd from the top = Epic shield, 2nd = Legendary star, top step = Mythic crown.
 * Warning badges (a weak stat) are a red hazard triangle.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Badge_Art {

	private static int $uid = 0;
	private static ?array $icons = null;
	/** Icons used on this page, printed once in the footer. */
	private static array $used = array();
	private static bool $hooked = false;

	/** Metal of each lower tier: highlight, light, mid, dark. */
	const METALS = array(
		array( '#f1f4f8', '#a9b0ba', '#6a717c', '#2b3038' ), // Iron
		array( '#ffe3bf', '#e0a05a', '#9c5f24', '#4d2a0c' ), // Bronze
		array( '#ffffff', '#dfe5ee', '#9aa4b2', '#4a5463' ), // Silver
		array( '#fffbe0', '#ffd75a', '#d29a12', '#6e4a00' ), // Gold
		array( '#f2fffd', '#a8f0e6', '#4cbfb1', '#16594f' ), // Platinum
		array( '#ffffff', '#c9ecff', '#62b6ff', '#1d4f9e' ), // Diamond
	);

	const TIER_NAMES = array( 'Iron', 'Bronze', 'Silver', 'Gold', 'Platinum', 'Diamond' );

	/** Style of a step: 'tier' (lower step), 'epic', 'legendary', 'mythic' or 'warning'. */
	public static function style_for( int $step, int $steps ): string {
		$from_top = $steps - 1 - $step;
		return match ( true ) {
			0 === $from_top => 'mythic',
			1 === $from_top => 'legendary',
			2 === $from_top => 'epic',
			default         => 'tier',
		};
	}

	/** Human name of a step's style, e.g. "Gold tier" or "Mythic". */
	public static function style_label( int $step, int $steps ): string {
		$style = self::style_for( $step, $steps );
		if ( 'tier' === $style ) {
			/* translators: %s: metal name */
			return sprintf( __( '%s tier', 'quest-core' ), self::TIER_NAMES[ min( $step, 5 ) ] );
		}
		return array( 'epic' => __( 'Epic', 'quest-core' ), 'legendary' => __( 'Legendary', 'quest-core' ), 'mythic' => __( 'Mythic', 'quest-core' ) )[ $style ];
	}

	private static function icons(): array {
		if ( null === self::$icons ) {
			self::$icons = (array) require QUEST_CORE_DIR . 'assets/badge-icons.php';
		}
		return self::$icons;
	}

	/** The <symbol> sprite for every icon used so far. Printed in the footer. */
	public static function sprite(): string {
		if ( ! self::$used ) {
			return '';
		}
		$icons = self::icons();
		$out   = '<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>';
		foreach ( array_keys( self::$used ) as $key ) {
			$out .= '<symbol id="qi-' . esc_attr( $key ) . '" viewBox="0 0 512 512"><path d="' . esc_attr( $icons[ $key ] ) . '"/></symbol>';
		}
		self::$used = array();
		return $out . '</defs></svg>';
	}

	public static function print_sprite(): void {
		echo self::sprite(); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function use_icon( string $key ): string {
		$icons = self::icons();
		if ( ! isset( $icons[ $key ] ) ) {
			return '';
		}
		self::$used[ $key ] = true;
		if ( ! self::$hooked && function_exists( 'add_action' ) ) {
			self::$hooked = true;
			add_action( 'wp_footer', array( __CLASS__, 'print_sprite' ), 99 );
			add_action( 'admin_footer', array( __CLASS__, 'print_sprite' ), 99 );
		}
		return $key;
	}

	/**
	 * @param array $b    Badge: ladder (icon key), hue, step, steps, style (optional override), name.
	 * @param int   $size Pixel size.
	 */
	public static function svg( array $b, int $size = 64 ): string {
		$id    = 'qb' . ( ++self::$uid );
		$hue   = (int) ( $b['hue'] ?? 260 );
		$step  = (int) ( $b['step'] ?? 0 );
		$steps = max( 1, (int) ( $b['steps'] ?? 1 ) );
		$style = $b['style'] ?? self::style_for( $step, $steps );
		$icon  = self::use_icon( 'warning' === $style ? 'warning' : (string) ( $b['ladder'] ?? '' ) );

		[ $body, $box, $fill ] = match ( $style ) {
			'mythic'    => self::mythic( $id, $hue ),
			'legendary' => self::legendary( $id, $hue ),
			'epic'      => self::epic( $id, $hue ),
			'warning'   => self::warning( $id ),
			default     => self::tier( $id, $hue, $step ),
		};
		$glyph = '';
		if ( $icon ) {
			[ $x, $y, $w ] = $box;
			$glyph = '<use href="#qi-' . $icon . '" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $w . '" fill="' . $fill . '" filter="url(#' . $id . '-s)"/>';
		}
		$shadow = '<filter id="' . $id . '-s" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="1.2" stdDeviation="1" flood-color="#000" flood-opacity=".55"/></filter>';

		return sprintf(
			'<svg class="q-bart q-bart--%1$s" width="%2$d" height="%2$d" viewBox="0 0 100 100" role="img" aria-label="%3$s" xmlns="http://www.w3.org/2000/svg"><defs>%4$s</defs>%5$s%6$s</svg>',
			esc_attr( $style ),
			$size,
			esc_attr( (string) ( $b['name'] ?? '' ) ),
			$shadow,
			$body,
			$glyph
		);
	}

	private static function hsl( int $h, int $s, int $l ): string {
		return sprintf( 'hsl(%d %d%% %d%%)', ( $h % 360 + 360 ) % 360, $s, $l );
	}

	private static function lin( string $id, array $stops, string $dir = 'x1="0" y1="0" x2="0" y2="1"' ): string {
		$out = '<linearGradient id="' . $id . '" ' . $dir . '>';
		$n   = count( $stops ) - 1;
		foreach ( array_values( $stops ) as $i => $c ) {
			$out .= '<stop offset="' . ( $n ? round( $i / $n, 2 ) : 0 ) . '" stop-color="' . $c . '"/>';
		}
		return $out . '</linearGradient>';
	}

	/** Coloured disc in the middle: light at the top-left, deep at the edge. */
	private static function core( string $id, int $hue, int $sat = 70 ): string {
		return '<radialGradient id="' . $id . '-c" cx="38%" cy="30%" r="75%"><stop offset="0" stop-color="' . self::hsl( $hue, $sat, 58 ) . '"/><stop offset=".55" stop-color="' . self::hsl( $hue, $sat, 36 ) . '"/><stop offset="1" stop-color="' . self::hsl( $hue + 15, $sat, 16 ) . '"/></radialGradient>';
	}

	private static function icon_fill( string $id, string $top, string $bottom ): string {
		return self::lin( "$id-i", array( $top, $bottom ) );
	}

	/** Lower step: a coin-edged medal with a metal ring and one gem per step. */
	private static function tier( string $id, int $hue, int $step ): array {
		[ $hi, $light, $mid, $dark ] = self::METALS[ min( $step, 5 ) ];
		$ticks = '';
		for ( $i = 0; $i < 36; $i++ ) {
			$a      = M_PI * 2 * $i / 36;
			$ticks .= sprintf( '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>', 50 + 43 * cos( $a ), 50 + 43 * sin( $a ), 50 + 46.5 * cos( $a ), 50 + 46.5 * sin( $a ) );
		}
		$n    = $step + 1;
		$gems = '';
		for ( $i = 0; $i < $n; $i++ ) {
			$a     = M_PI / 2 + ( $i - ( $n - 1 ) / 2 ) * 0.2;
			$cx    = 50 + 40.5 * cos( $a );
			$cy    = 50 + 40.5 * sin( $a );
			$gems .= sprintf( '<path d="M%1$.1f %2$.1fl3 3-3 3-3-3z" fill="%3$s" stroke="%4$s" stroke-width=".8"/>', $cx, $cy - 3, $hi, $dark );
		}
		$body = '<defs>'
			. self::lin( "$id-m", array( $hi, $light, $mid, $dark, $mid ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::lin( "$id-b", array( $dark, $mid ) )
			. self::core( $id, $hue )
			. self::icon_fill( $id, '#ffffff', $light )
			. '</defs>'
			. '<ellipse cx="50" cy="95" rx="30" ry="3.5" fill="#000" opacity=".35"/>'
			. '<circle cx="50" cy="50" r="47" fill="url(#' . $id . '-m)" stroke="' . $dark . '" stroke-width="1.2"/>'
			. '<g stroke="' . $dark . '" stroke-width="1.1" opacity=".35">' . $ticks . '</g>'
			. '<circle cx="50" cy="50" r="37.5" fill="url(#' . $id . '-b)"/>'
			. '<circle cx="50" cy="50" r="35" fill="url(#' . $id . '-c)"/>'
			. '<path d="M20 44a30 30 0 0 1 60 0a34 26 0 0 0-60 0z" fill="#fff" opacity=".14"/>'
			. $gems;
		return array( $body, array( 29, 26, 42 ), 'url(#' . $id . '-i)' );
	}

	/** 3rd from the top: a bevelled shield with side gems and a banner. */
	private static function epic( string $id, int $hue ): array {
		$body = '<defs>'
			. self::lin( "$id-f", array( '#f4edff', '#b493ff', '#7a4cf0', '#3a1a8c' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::core( $id, $hue, 75 )
			. self::lin( "$id-r", array( '#8d62ff', '#4b22b8' ) )
			. self::icon_fill( $id, '#ffffff', '#e2d6ff' )
			. '</defs>'
			. '<ellipse cx="50" cy="96" rx="28" ry="3" fill="#000" opacity=".35"/>'
			. '<path d="M50 3 90 16v30c0 26-17 42-40 51C27 88 10 72 10 46V16z" fill="url(#' . $id . '-f)" stroke="#2a1066" stroke-width="1.2"/>'
			. '<path d="M50 10 83 21v25c0 21-14 35-33 43-19-8-33-22-33-43V21z" fill="#2a1066"/>'
			. '<path d="M50 13 80 23v23c0 19-12.5 32-30 39.5C32.5 78 20 65 20 46V23z" fill="url(#' . $id . '-c)"/>'
			. '<path d="M22 25 50 15.5 78 25v6L50 21.5 22 31z" fill="#fff" opacity=".18"/>'
			. '<path d="M10 30l-6 5 6 5zM90 30l6 5-6 5z" fill="#d9c8ff" stroke="#2a1066" stroke-width=".8"/>'
			. '<path d="M12 72h76l-5 8 5 8H12l5-8z" fill="url(#' . $id . '-r)" stroke="#e9dcff" stroke-width="1.2"/>'
			. '<path d="M44 80l6-4 6 4-6 4z" fill="#ffd75a" stroke="#6e4a00" stroke-width=".8"/>';
		return array( $body, array( 30, 23, 40 ), 'url(#' . $id . '-i)' );
	}

	/** 2nd from the top: a layered golden star burst around a jewelled medal. */
	private static function legendary( string $id, int $hue ): array {
		$burst = function ( float $outer, float $inner, int $points, float $turn ): string {
			$pts = array();
			for ( $i = 0; $i < $points * 2; $i++ ) {
				$r     = 0 === $i % 2 ? $outer : $inner;
				$a     = M_PI * $i / $points - M_PI / 2 + $turn;
				$pts[] = round( 50 + $r * cos( $a ), 1 ) . ',' . round( 50 + $r * sin( $a ), 1 );
			}
			return implode( ' ', $pts );
		};
		$studs = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$a      = M_PI * 2 * $i / 8 - M_PI / 2;
			$studs .= sprintf( '<circle cx="%.1f" cy="%.1f" r="1.6" fill="#fff6c9" stroke="#7a3d00" stroke-width=".6"/>', 50 + 32.5 * cos( $a ), 50 + 32.5 * sin( $a ) );
		}
		$body = '<defs>'
			. self::lin( "$id-f", array( '#fff7cc', '#ffc23d', '#e57a00', '#8a3300' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::lin( "$id-g", array( '#ffe7a3', '#c25e00' ) )
			. self::core( $id, $hue, 80 )
			. self::icon_fill( $id, '#ffffff', '#ffe9b0' )
			. '</defs>'
			. '<ellipse cx="50" cy="96" rx="26" ry="3" fill="#000" opacity=".35"/>'
			. '<polygon points="' . $burst( 46, 30, 8, M_PI / 8 ) . '" fill="url(#' . $id . '-g)" opacity=".8"/>'
			. '<polygon points="' . $burst( 49, 32, 8, 0 ) . '" fill="url(#' . $id . '-f)" stroke="#7a3300" stroke-width="1"/>'
			. '<circle cx="50" cy="50" r="35" fill="#7a3300"/>'
			. '<circle cx="50" cy="50" r="34" fill="url(#' . $id . '-f)"/>'
			. '<circle cx="50" cy="50" r="29.5" fill="#5a2400"/>'
			. '<circle cx="50" cy="50" r="28" fill="url(#' . $id . '-c)"/>'
			. '<path d="M26 44a24 24 0 0 1 48 0a28 20 0 0 0-48 0z" fill="#fff" opacity=".16"/>'
			. $studs;
		return array( $body, array( 31, 31, 38 ), 'url(#' . $id . '-i)' );
	}

	/** Top step: spinning rays, an iridescent ring, a jewelled crown and sparkles. */
	private static function mythic( string $id, int $hue ): array {
		$rays = '';
		for ( $i = 0; $i < 16; $i++ ) {
			$a     = M_PI * 2 * $i / 16;
			$w     = 0 === $i % 2 ? .13 : .07;
			$len   = 0 === $i % 2 ? 49 : 43;
			$rays .= sprintf(
				'<polygon points="%.1f,%.1f %.1f,%.1f %.1f,%.1f"/>',
				50 + 30 * cos( $a - $w ), 56 + 30 * sin( $a - $w ), 50 + $len * cos( $a ), 56 + $len * sin( $a ), 50 + 30 * cos( $a + $w ), 56 + 30 * sin( $a + $w )
			);
		}
		$spark = fn( float $x, float $y, float $r ) => sprintf( '<path d="M%1$.1f %2$.1fQ%1$.1f %3$.1f %4$.1f %3$.1fQ%1$.1f %3$.1f %1$.1f %5$.1fQ%1$.1f %3$.1f %6$.1f %3$.1fQ%1$.1f %3$.1f %1$.1f %2$.1fz" fill="#fff"/>', $x, $y - $r, $y, $x + $r, $y + $r, $x - $r );
		$body  = '<defs>'
			. self::lin( "$id-f", array( '#ff7ad9', '#a78bff', '#7cf3ff', '#9dffb0', '#ffe066', '#ff7ad9' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::core( $id, $hue, 85 )
			. self::lin( "$id-k", array( '#fffbe0', '#ffd75a', '#d29a12', '#7a5200' ) )
			. '<radialGradient id="' . $id . '-h"><stop offset="0" stop-color="#fff6c9" stop-opacity=".9"/><stop offset="1" stop-color="#fff6c9" stop-opacity="0"/></radialGradient>'
			. self::icon_fill( $id, '#ffffff', '#fff1c4' )
			. '</defs>'
			. '<circle cx="50" cy="56" r="46" fill="url(#' . $id . '-h)" opacity=".55"/>'
			. '<g class="q-bart__rays" fill="#fff3c4" opacity=".75">' . $rays . '</g>'
			. '<circle cx="50" cy="56" r="35" fill="#24104a"/>'
			. '<circle cx="50" cy="56" r="34" fill="url(#' . $id . '-f)"/>'
			. '<circle cx="50" cy="56" r="28.5" fill="#24104a"/>'
			. '<circle cx="50" cy="56" r="27.5" fill="url(#' . $id . '-c)"/>'
			. '<path d="M27 50a23 23 0 0 1 46 0a27 19 0 0 0-46 0z" fill="#fff" opacity=".16"/>'
			. '<path d="M27 31 31 9 41 21 50 3 59 21 69 9 73 31z" fill="url(#' . $id . '-k)" stroke="#5c3d00" stroke-width="1.3" stroke-linejoin="round"/>'
			. '<rect x="26" y="29" width="48" height="6" rx="2" fill="url(#' . $id . '-k)" stroke="#5c3d00" stroke-width="1.1"/>'
			. '<circle cx="50" cy="13" r="3" fill="#ff3d8b" stroke="#5c3d00" stroke-width=".8"/>'
			. '<circle cx="34.5" cy="19" r="2.2" fill="#3dd9ff" stroke="#5c3d00" stroke-width=".7"/><circle cx="65.5" cy="19" r="2.2" fill="#3dd9ff" stroke="#5c3d00" stroke-width=".7"/>'
			. '<circle cx="38" cy="32" r="1.6" fill="#7dff8a"/><circle cx="50" cy="32" r="1.8" fill="#ff3d8b"/><circle cx="62" cy="32" r="1.6" fill="#7dff8a"/>'
			. $spark( 12, 36, 4.5 ) . $spark( 88, 42, 3.5 ) . $spark( 84, 88, 4 );
		return array( $body, array( 33, 39, 34 ), 'url(#' . $id . '-i)' );
	}

	/** Weak stat: red hazard triangle. */
	private static function warning( string $id ): array {
		$body = '<defs>'
			. self::lin( "$id-f", array( '#ffb3ab', '#ef5350', '#b71c1c', '#5a0000' ) )
			. self::icon_fill( $id, '#ffd54f', '#ff8f00' )
			. '</defs>'
			. '<ellipse cx="50" cy="95" rx="34" ry="3" fill="#000" opacity=".35"/>'
			. '<path d="M50 5 96 88a4 4 0 0 1-3.5 6h-85A4 4 0 0 1 4 88z" fill="url(#' . $id . '-f)" stroke="#3b0000" stroke-width="1.5" stroke-linejoin="round"/>'
			. '<path d="M50 17 85 82H15z" fill="#2a0b0b"/>'
			. '<path d="M50 17 85 82H15z" fill="none" stroke="#ff8a80" stroke-width="1" opacity=".5"/>';
		return array( $body, array( 29, 36, 42 ), 'url(#' . $id . '-i)' );
	}
}
