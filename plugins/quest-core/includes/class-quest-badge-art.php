<?php
/**
 * Draws every badge as an SVG, so no image files are needed.
 *
 * Lower steps of a ladder are round medals: the ladder's own icon and colour in the middle,
 * a metal ring that shows the tier (Iron, Bronze, Silver, Gold, Platinum, Diamond: the same order as the ranks) and one pip per step.
 * The top 3 steps of every ladder each get their own design:
 *   3rd from the top = Epic shield, 2nd = Legendary star, top step = Mythic crown.
 * Warning badges (a weak stat) are a red cracked triangle.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Badge_Art {

	private static int $uid = 0;

	/** Metal of each lower tier: light, mid, dark. */
	const METALS = array(
		array( '#c9ced6', '#6f7782', '#2f343b' ), // Iron
		array( '#f0c98e', '#a8783c', '#5c3d16' ), // Bronze
		array( '#ffffff', '#b9c2cf', '#5d6878' ), // Silver
		array( '#fff2b0', '#f5c542', '#8a6410' ), // Gold
		array( '#d9fff8', '#5fd3c4', '#1d6b63' ), // Platinum
		array( '#e6f7ff', '#7cc8ff', '#2a5fb0' ), // Diamond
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

	/**
	 * @param array $b  Badge: icon, hue, step, steps, style (optional override), name.
	 * @param int   $size Pixel size.
	 */
	public static function svg( array $b, int $size = 64 ): string {
		$id    = 'qb' . ( ++self::$uid );
		$hue   = (int) ( $b['hue'] ?? 260 );
		$step  = (int) ( $b['step'] ?? 0 );
		$steps = max( 1, (int) ( $b['steps'] ?? 1 ) );
		$style = $b['style'] ?? self::style_for( $step, $steps );
		$icon  = (string) ( $b['icon'] ?? '★' );

		$body = match ( $style ) {
			'mythic'    => self::mythic( $id, $hue ),
			'legendary' => self::legendary( $id, $hue ),
			'epic'      => self::epic( $id, $hue ),
			'warning'   => self::warning( $id ),
			default     => self::tier( $id, $hue, $step ),
		};
		$y     = 'warning' === $style ? 60 : ( 'mythic' === $style ? 56 : 50 );
		$fs    = 'warning' === $style ? 24 : ( 'tier' === $style ? 33 : 30 );
		$glyph = sprintf(
			'<text x="50" y="%d" text-anchor="middle" dominant-baseline="central" font-size="%d" font-family="\'Segoe UI Emoji\',\'Apple Color Emoji\',\'Noto Color Emoji\',sans-serif">%s</text>',
			$y,
			$fs,
			esc_html( $icon )
		);
		$extra = 'tier' === $style ? self::pips( $step, $hue ) : '';

		return sprintf(
			'<svg class="q-bart q-bart--%1$s" width="%2$d" height="%2$d" viewBox="0 0 100 100" role="img" aria-label="%3$s" xmlns="http://www.w3.org/2000/svg">%4$s%5$s%6$s</svg>',
			esc_attr( $style ),
			$size,
			esc_attr( (string) ( $b['name'] ?? '' ) ),
			$body,
			$glyph,
			$extra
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

	/** Lower step: round medal with a metal ring. */
	private static function tier( string $id, int $hue, int $step ): string {
		[ $hi, $mid, $lo ] = self::METALS[ min( $step, 5 ) ];
		return '<defs>'
			. self::lin( "$id-m", array( $hi, $mid, $lo ) )
			. self::lin( "$id-c", array( self::hsl( $hue, 70, 46 ), self::hsl( $hue, 75, 22 ) ) )
			. '</defs>'
			. '<circle cx="50" cy="50" r="46" fill="url(#' . $id . '-m)"/>'
			. '<circle cx="50" cy="50" r="38" fill="' . $lo . '"/>'
			. '<circle cx="50" cy="50" r="35" fill="url(#' . $id . '-c)"/>'
			. '<path d="M22 38a30 30 0 0 1 56 0" fill="none" stroke="#fff" stroke-opacity=".18" stroke-width="5" stroke-linecap="round"/>';
	}

	/** One small pip per step under the icon, so steps of the same metal still differ. */
	private static function pips( int $step, int $hue ): string {
		$n   = $step + 1;
		$gap = 7;
		$x0  = 50 - ( $n - 1 ) * $gap / 2;
		$out = '';
		for ( $i = 0; $i < $n; $i++ ) {
			$out .= '<circle cx="' . ( $x0 + $i * $gap ) . '" cy="81" r="2.6" fill="#fff" fill-opacity=".9"/>';
		}
		return $out;
	}

	/** 3rd from the top: a shield with a purple-tinted frame and a ribbon. */
	private static function epic( string $id, int $hue ): string {
		$shield = 'M50 4 88 17v30c0 24-16 40-38 49C28 87 12 71 12 47V17z';
		return '<defs>'
			. self::lin( "$id-f", array( '#e9dcff', '#9b6bff', '#3d1d8f' ) )
			. self::lin( "$id-c", array( self::hsl( $hue, 75, 50 ), self::hsl( $hue + 30, 80, 20 ) ) )
			. '</defs>'
			. '<path d="' . $shield . '" fill="url(#' . $id . '-f)"/>'
			. '<path d="M50 12 81 22.5v24c0 20-13 33-31 41-18-8-31-21-31-41v-24z" fill="url(#' . $id . '-c)"/>'
			. '<path d="M24 28 50 19 76 28" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="3" stroke-linecap="round"/>'
			. '<path d="M14 74h72l-6 9 6 9H14l6-9z" fill="#6b3fe0" stroke="#e9dcff" stroke-width="1.5"/>'
			. '<path d="M30 83h40" stroke="#e9dcff" stroke-width="2" stroke-linecap="round" stroke-dasharray="2 4"/>';
	}

	/** 2nd from the top: an eight-point star burst behind a gold-orange medal. */
	private static function legendary( string $id, int $hue ): string {
		$pts = array();
		for ( $i = 0; $i < 16; $i++ ) {
			$r     = 0 === $i % 2 ? 48 : 34;
			$a     = M_PI * 2 * $i / 16 - M_PI / 2;
			$pts[] = round( 50 + $r * cos( $a ), 1 ) . ',' . round( 50 + $r * sin( $a ), 1 );
		}
		return '<defs>'
			. self::lin( "$id-f", array( '#fff0b3', '#ffa31a', '#a34400' ) )
			. self::lin( "$id-c", array( self::hsl( $hue, 85, 52 ), self::hsl( $hue - 25, 80, 22 ) ) )
			. '</defs>'
			. '<polygon points="' . implode( ' ', $pts ) . '" fill="url(#' . $id . '-f)"/>'
			. '<circle cx="50" cy="50" r="31" fill="#7a3300"/>'
			. '<circle cx="50" cy="50" r="28" fill="url(#' . $id . '-c)"/>'
			. '<circle cx="50" cy="50" r="28" fill="none" stroke="#ffe08a" stroke-width="1.5" stroke-dasharray="3 3"/>';
	}

	/** Top step: rays, an iridescent ring and a crown. */
	private static function mythic( string $id, int $hue ): string {
		$rays = '';
		for ( $i = 0; $i < 12; $i++ ) {
			$a     = M_PI * 2 * $i / 12;
			$x1    = round( 50 + 30 * cos( $a - .12 ), 1 );
			$y1    = round( 56 + 30 * sin( $a - .12 ), 1 );
			$x2    = round( 50 + 48 * cos( $a ), 1 );
			$y2    = round( 56 + 48 * sin( $a ), 1 );
			$x3    = round( 50 + 30 * cos( $a + .12 ), 1 );
			$y3    = round( 56 + 30 * sin( $a + .12 ), 1 );
			$rays .= "<polygon points=\"$x1,$y1 $x2,$y2 $x3,$y3\" fill=\"#fff3c4\" fill-opacity=\".55\"/>";
		}
		return '<defs>'
			. self::lin( "$id-f", array( '#ff7ad9', '#7cf3ff', '#ffe066', '#ff7ad9' ), 'x1="0" y1="0" x2="1" y2="1"' )
			. self::lin( "$id-c", array( self::hsl( $hue, 90, 55 ), self::hsl( $hue + 50, 85, 22 ) ) )
			. self::lin( "$id-k", array( '#fff6c9', '#f5c542', '#9a6a00' ) )
			. '</defs>'
			. '<g class="q-bart__rays">' . $rays . '</g>'
			. '<circle cx="50" cy="56" r="34" fill="url(#' . $id . '-f)"/>'
			. '<circle cx="50" cy="56" r="28" fill="url(#' . $id . '-c)"/>'
			. '<path d="M28 30 33 8 43 20 50 4 57 20 67 8 72 30z" fill="url(#' . $id . '-k)" stroke="#7a5200" stroke-width="1.5" stroke-linejoin="round"/>'
			. '<circle cx="50" cy="13" r="2.6" fill="#ff4fa3"/><circle cx="36" cy="18" r="2" fill="#4fd8ff"/><circle cx="64" cy="18" r="2" fill="#4fd8ff"/>';
	}

	/** Weak stat: red cracked warning triangle. */
	private static function warning( string $id ): string {
		return '<defs>' . self::lin( "$id-f", array( '#ff8a80', '#e53935', '#7f0000' ) ) . '</defs>'
			. '<path d="M50 6 95 88H5z" fill="url(#' . $id . '-f)" stroke="#3b0000" stroke-width="2" stroke-linejoin="round"/>'
			. '<path d="M50 18 84 80H16z" fill="#2a0b0b"/>'
			. '<path d="M58 22 52 40 60 48 50 66" fill="none" stroke="#ff8a80" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
	}
}
