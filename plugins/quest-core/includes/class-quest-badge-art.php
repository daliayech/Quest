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
 * Every badge is a flat hexagon in the ladder's colour with a white icon, as in the profile preview.
 * The rim shows the rarity: metal rims for lower steps (one pip per step), violet = Epic,
 * gold with studs = Legendary, iridescent with sparkles = Mythic. Warnings are red.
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
	public static function style_label( int $step, int $steps, string $style = '' ): string {
		$style = $style ?: self::style_for( $step, $steps );
		if ( 'tier' === $style ) {
			/* translators: %s: metal name */
			return sprintf( __( '%s tier', 'quest-core' ), array_values( Quest_Rewards::ranks() )[ min( $step, 5 ) ]['label'] ); // Iron to Diamond, as in the ranks.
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
		$icon  = self::use_icon( 'warning' === $style ? 'warning' : (string) ( $b['art'] ?? $b['ladder'] ?? '' ) );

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
			// The glyph's shadow is a dark copy nudged down, not an SVG filter: a page of badges
			// with a filter each was too heavy to redraw while scrolling (blank areas in Brave/Chrome).
			$glyph = '<use href="#qi-' . $icon . '" x="' . $x . '" y="' . ( $y + 1.2 ) . '" width="' . $w . '" height="' . $w . '" fill="#000" opacity=".4"/>'
				. '<use href="#qi-' . $icon . '" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $w . '" fill="' . $fill . '"/>';
		}
		$shadow = '';
		$locked = ! empty( $b['locked'] );
		if ( $locked ) {
			// Not earned yet: drawn in dim greys here instead of a CSS filter.
			$body  = self::grey( $body );
			$glyph = self::grey( $glyph );
		}

		$out = sprintf(
			'<svg class="q-bart q-bart--%1$s" width="%2$d" height="%2$d" viewBox="0 0 100 100" role="img" aria-label="%3$s" xmlns="http://www.w3.org/2000/svg"><defs>%4$s</defs>%5$s%6$s</svg>',
			esc_attr( $style ),
			$size,
			esc_attr( (string) ( $b['name'] ?? '' ) ),
			$shadow,
			$body,
			$glyph
		);
		return $locked ? str_replace( 'class="q-bart ', 'class="q-bart q-bart--locked ', $out ) : $out;
	}

	/** Turn every colour in an SVG fragment into a darkened grey (the "not earned" look). */
	private static function grey( string $svg ): string {
		$dim = fn( float $l ): int => (int) round( 20 + $l * 0.5 ); // 0-100 lightness → 20-70.
		$svg = preg_replace_callback(
			'/hsl\((\d+) (\d+)% (\d+)%\)/',
			fn( $m ) => sprintf( 'hsl(0 0%% %d%%)', $dim( (float) $m[3] ) ),
			$svg
		);
		return preg_replace_callback(
			'/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/',
			function ( $m ) use ( $dim ) {
				$hex = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
				[ $r, $g, $b ] = array_map( 'hexdec', str_split( $hex, 2 ) );
				$l = ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 2.55;
				return sprintf( 'hsl(0 0%% %d%%)', $dim( $l ) );
			},
			$svg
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

	/** Points of a pointy-top hexagon centred in the 100x100 box, scaled by $k (1 = full size). */
	private static function hex( float $k ): string {
		$pts = array( array( 50, 2 ), array( 92, 26 ), array( 92, 74 ), array( 50, 98 ), array( 8, 74 ), array( 8, 26 ) );
		return implode( ' ', array_map( fn( $p ) => round( 50 + ( $p[0] - 50 ) * $k, 1 ) . ',' . round( 50 + ( $p[1] - 50 ) * $k, 1 ), $pts ) );
	}

	/** The ladder's colour: a bright-to-deep diagonal gradient, like the profile preview. */
	private static function face( string $id, int $hue ): string {
		$h = ( $hue % 360 + 360 ) % 360;
		// Yellows turn olive when darkened, so they deepen towards amber instead.
		$deep = $h >= 30 && $h <= 75 ? self::hsl( $h - 14, 90, 34 ) : self::hsl( $h + 35, 82, 30 );
		return self::lin( "$id-c", array( self::hsl( $h, 88, 52 ), $deep ), 'x1="0" y1="0" x2="1" y2="1"' );
	}

	/**
	 * Shared body: rim hexagon, coloured face, a soft top sheen.
	 * @param string $rim  Fill of the rim (colour or url()).
	 * @param string $line Colour of the thin line just inside the rim.
	 */
	private static function hex_body( string $id, string $rim, string $line, float $inner = .84 ): string {
		return '<polygon points="' . self::hex( 1 ) . '" fill="' . $rim . '"/>'
			. '<polygon points="' . self::hex( $inner ) . '" fill="url(#' . $id . '-c)"/>'
			. '<polygon points="' . self::hex( $inner - .07 ) . '" fill="none" stroke="' . $line . '" stroke-width="1" opacity=".45"/>'
			. '<polygon points="50,' . round( 50 - 48 * $inner, 1 ) . ' ' . round( 50 + 42 * $inner, 1 ) . ',' . round( 50 - 24 * $inner, 1 ) . ' ' . round( 50 + 42 * $inner, 1 ) . ',50 ' . round( 50 - 42 * $inner, 1 ) . ',50 ' . round( 50 - 42 * $inner, 1 ) . ',' . round( 50 - 24 * $inner, 1 ) . '" fill="#fff" opacity=".08"/>';
	}

	/** Lower step: metal rim in the tier's colour, one pip per step along the bottom. */
	private static function tier( string $id, int $hue, int $step ): array {
		[ $hi, $light, $mid, $dark ] = self::METALS[ min( $step, 5 ) ];
		$n    = min( $step + 1, 6 ); // at most 6 pips so they always fit
		$pips = '';
		for ( $i = 0; $i < $n; $i++ ) {
			$pips .= sprintf( '<rect x="%.1f" y="79" width="4" height="4" transform="rotate(45 %.1f 81)" fill="%s"/>', 48 + ( $i - ( $n - 1 ) / 2 ) * 7, 50 + ( $i - ( $n - 1 ) / 2 ) * 7, $hi );
		}
		$body = '<defs>'
			. self::lin( "$id-m", array( $hi, $light, $mid, $dark ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::face( $id, $hue )
			. '</defs>'
			. self::hex_body( $id, 'url(#' . $id . '-m)', $hi )
			. $pips;
		return array( $body, array( 28, 25, 44 ), '#fff' );
	}

	/** 3rd from the top: violet rim with a second inner line. */
	private static function epic( string $id, int $hue ): array {
		$body = '<defs>'
			. self::lin( "$id-m", array( '#efe6ff', '#b493ff', '#7a4cf0', '#3a1a8c' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::face( $id, $hue )
			. '</defs>'
			. self::hex_body( $id, 'url(#' . $id . '-m)', '#e2d6ff', .82 )
			. '<polygon points="' . self::hex( .91 ) . '" fill="none" stroke="#2a1066" stroke-width="1.2"/>';
		return array( $body, array( 27, 27, 46 ), '#fff' );
	}

	/** 2nd from the top: gold rim with notches at the six points. */
	private static function legendary( string $id, int $hue ): array {
		$notches = '';
		foreach ( explode( ' ', self::hex( .91 ) ) as $pt ) {
			[ $x, $y ] = array_map( 'floatval', explode( ',', $pt ) );
			$notches  .= sprintf( '<circle cx="%.1f" cy="%.1f" r="2.2" fill="#fff6c9" stroke="#7a3d00" stroke-width=".7"/>', $x, $y );
		}
		$body = '<defs>'
			. self::lin( "$id-m", array( '#fff7cc', '#ffc23d', '#e57a00', '#8a3300' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::face( $id, $hue )
			. '</defs>'
			. self::hex_body( $id, 'url(#' . $id . '-m)', '#ffe9b0', .8 )
			. $notches;
		return array( $body, array( 27, 27, 46 ), '#fff' );
	}

	/** Top step: iridescent rim, a second iridescent line and three sparkles. */
	private static function mythic( string $id, int $hue ): array {
		$spark = fn( float $x, float $y, float $r ) => sprintf( '<path d="M%1$.1f %2$.1fQ%1$.1f %3$.1f %4$.1f %3$.1fQ%1$.1f %3$.1f %1$.1f %5$.1fQ%1$.1f %3$.1f %6$.1f %3$.1fQ%1$.1f %3$.1f %1$.1f %2$.1fz" fill="#fff"/>', $x, $y - $r, $y, $x + $r, $y + $r, $x - $r );
		$body  = '<defs>'
			. self::lin( "$id-m", array( '#ff7ad9', '#a78bff', '#7cf3ff', '#9dffb0', '#ffe066', '#ff7ad9' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::face( $id, $hue )
			. '</defs>'
			. self::hex_body( $id, 'url(#' . $id . '-m)', '#ffffff', .8 )
			. '<polygon points="' . self::hex( .72 ) . '" fill="none" stroke="url(#' . $id . '-m)" stroke-width="1.4"/>'
			. $spark( 74, 30, 4 ) . $spark( 27, 70, 3 ) . $spark( 70, 74, 2.5 );
		return array( $body, array( 28, 28, 44 ), '#fff' );
	}

	/** Weak stat: red hexagon with a dark face and an amber icon. */
	private static function warning( string $id ): array {
		$body = '<defs>'
			. self::lin( "$id-m", array( '#ffb3ab', '#ef5350', '#b71c1c', '#5a0000' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::lin( "$id-c", array( '#3a0d0d', '#1a0505' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. '</defs>'
			. self::hex_body( $id, 'url(#' . $id . '-m)', '#ff8a80' );
		return array( $body, array( 28, 28, 44 ), '#ffc23d' );
	}
}
