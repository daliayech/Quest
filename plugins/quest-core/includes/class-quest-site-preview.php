<?php
/**
 * Website previews for portfolios.
 *
 * Quest visits the address once (from the server), reads its title, description and
 * share picture, and checks whether the site allows being shown inside other pages.
 * Sites that allow it are shown live in a browser-style window; the others
 * (Behance, Instagram and many big platforms block this) get a preview card.
 * The result is cached for a week.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Site_Preview {

	const CACHE_DAYS = 7;

	/** Clean, safe http(s) address, or ''. */
	public static function clean_url( string $url ): string {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		return wp_http_validate_url( $url ) ? $url : '';
	}

	/** @return array{url:string, host:string, title:string, description:string, image:string, icon:string, embeddable:bool} */
	public static function get( string $url, bool $refresh = false ): array {
		$url = self::clean_url( $url );
		if ( '' === $url ) {
			return array();
		}
		$key = 'quest_site_' . md5( $url );
		$hit = $refresh ? false : get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$data = self::fetch( $url );
		set_transient( $key, $data, ( $data['ok'] ? self::CACHE_DAYS : 1 ) * DAY_IN_SECONDS );
		return $data;
	}

	private static function fetch( string $url ): array {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$data = array(
			'ok'          => false,
			'url'         => $url,
			'host'        => preg_replace( '/^www\./', '', $host ),
			'title'       => '',
			'description' => '',
			'image'       => '',
			'icon'        => 'https://' . $host . '/favicon.ico',
			'embeddable'  => false,
		);

		// wp_safe_remote_get refuses local and private network addresses.
		$response = wp_safe_remote_get( $url, array(
			'timeout'             => 6,
			'redirection'         => 4,
			'limit_response_size' => 600 * KB_IN_BYTES,
			'user-agent'          => 'Mozilla/5.0 (compatible; QuestPreview/1.0)',
			'headers'             => array( 'Accept' => 'text/html' ),
		) );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 400 ) {
			return $data;
		}
		$data['ok'] = true;
		$data['embeddable'] = self::allows_framing( $response );

		$html = (string) wp_remote_retrieve_body( $response );
		$meta = function ( array $names ) use ( $html ): string {
			foreach ( $names as $name ) {
				$quoted = preg_quote( $name, '/' );
				if ( preg_match( '/<meta[^>]+(?:property|name)=["\']' . $quoted . '["\'][^>]*content=["\']([^"\']*)["\']/i', $html, $m )
					|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . $quoted . '["\']/i', $html, $m ) ) {
					return trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				}
			}
			return '';
		};
		$title = $meta( array( 'og:title', 'twitter:title' ) );
		if ( '' === $title && preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		$data['title']       = mb_substr( sanitize_text_field( $title ), 0, 140 );
		$data['description'] = mb_substr( sanitize_text_field( $meta( array( 'og:description', 'twitter:description', 'description' ) ) ), 0, 300 );
		$image               = $meta( array( 'og:image', 'og:image:url', 'twitter:image' ) );
		$data['image']       = $image ? self::clean_url( WP_Http::make_absolute_url( $image, $url ) ) : '';
		if ( preg_match( '/<link[^>]+rel=["\'][^"\']*icon[^"\']*["\'][^>]*href=["\']([^"\']+)["\']/i', $html, $m ) ) {
			$icon = self::clean_url( WP_Http::make_absolute_url( html_entity_decode( $m[1] ), $url ) );
			$data['icon'] = $icon ?: $data['icon'];
		}
		return $data;
	}

	/** True when neither X-Frame-Options nor a CSP frame-ancestors rule blocks showing the site here. */
	private static function allows_framing( $response ): bool {
		$xfo = strtolower( (string) wp_remote_retrieve_header( $response, 'x-frame-options' ) );
		if ( '' !== $xfo && ( str_contains( $xfo, 'deny' ) || str_contains( $xfo, 'sameorigin' ) ) ) {
			return false;
		}
		$csp  = (array) wp_remote_retrieve_header( $response, 'content-security-policy' );
		$ours = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( $csp as $policy ) {
			if ( ! preg_match( '/frame-ancestors([^;]*)/i', (string) $policy, $m ) ) {
				continue;
			}
			$ok = false;
			foreach ( preg_split( '/\s+/', strtolower( trim( $m[1] ) ) ) as $source ) {
				$host = (string) ( wp_parse_url( str_contains( $source, '://' ) ? $source : 'https://' . $source, PHP_URL_HOST ) ?? '' );
				if ( '*' === $source || $host === $ours || ( str_starts_with( $host, '*.' ) && str_ends_with( $ours, substr( $host, 1 ) ) ) ) {
					$ok = true; // exact host or a matching *.domain wildcard
					break;
				}
			}
			if ( ! $ok ) {
				return false;
			}
		}
		return true;
	}
}
