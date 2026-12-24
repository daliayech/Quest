<?php
/**
 * Legal pages: /legal/terms/, /legal/privacy/ and /legal/refunds/, open to everyone.
 *
 * The texts are in legal/{page}-{en,fr,ar}.md, a small subset of Markdown (## headings, - lists,
 * | tables, **bold**, [text](page) links). {company}, {address}… are filled in from wp-admin →
 * Quest Legal. When a text changes in a way that matters, change UPDATED too.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Legal {

	const QUERY_VAR = 'quest_legal';
	const OPTION    = 'quest_legal';
	const AGREED    = 'quest_agreed'; // user meta: { version: UPDATED at the time, at: UTC time }
	const UPDATED   = '2026-12-24';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'page' ), -25 ); // Before every gate: visitors and suspended members can read these.
		add_action( 'quest_account_created', array( __CLASS__, 'remember_agreement' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_legal', array( __CLASS__, 'save' ) );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^legal/(terms|privacy|refunds)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/** @return array<string, string> page => title */
	public static function pages(): array {
		return array(
			'terms'   => __( 'Terms of use', 'quest-core' ),
			'privacy' => __( 'Privacy policy', 'quest-core' ),
			'refunds' => __( 'Payments and refunds', 'quest-core' ),
		);
	}

	public static function url( string $page ): string {
		return home_url( '/legal/' . $page . '/' );
	}

	/* ------------------------------------------------------------------ */
	/* Company details                                                     */
	/* ------------------------------------------------------------------ */

	/** What the texts need to know. @return array<string, string> key => label */
	public static function fields(): array {
		return array(
			'company'       => __( 'Company name', 'quest-core' ),
			'form'          => __( 'Legal form', 'quest-core' ),
			'number'        => __( 'Registration number', 'quest-core' ),
			'address'       => __( 'Address', 'quest-core' ),
			'city'          => __( 'City of the courts', 'quest-core' ),
			'email'         => __( 'Contact email', 'quest-core' ),
			'phone'         => __( 'Phone', 'quest-core' ),
			'privacy_email' => __( 'Email for privacy requests', 'quest-core' ),
			'inpdp'         => __( 'INPDP declaration number', 'quest-core' ),
			'host'          => __( 'Hosting company and country', 'quest-core' ),
			'mailer'        => __( 'Email service and country', 'quest-core' ),
			'countries'     => __( 'Countries outside Tunisia that receive data', 'quest-core' ),
		);
	}

	/** @return array<string, string> */
	public static function details(): array {
		$saved = (array) get_option( self::OPTION, array() );
		return array_map( 'strval', array_intersect_key( $saved, self::fields() ) ) + array_fill_keys( array_keys( self::fields() ), '' );
	}

	/** Labels of the details still missing. @return string[] */
	public static function missing(): array {
		return array_values( array_intersect_key( self::fields(), array_filter( self::details(), fn( $v ) => '' === $v ) ) );
	}

	/** Drafts carry a note, and search engines are asked to skip them. */
	public static function is_final(): bool {
		return ! empty( ( (array) get_option( self::OPTION, array() ) )['final'] ) && ! self::missing();
	}

	/* ------------------------------------------------------------------ */
	/* Pages                                                               */
	/* ------------------------------------------------------------------ */

	public static function page(): void {
		$page = (string) get_query_var( self::QUERY_VAR );
		if ( ! isset( self::pages()[ $page ] ) ) {
			return;
		}
		$title = self::pages()[ $page ];
		$html  = self::html( $page );
		add_filter( 'pre_get_document_title', fn() => $title . ' · Quest' );
		add_filter( 'body_class', fn( $c ) => array_merge( $c, array( 'q-legalpage' ) ) );
		if ( ! self::is_final() ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		status_header( 200 );
		include QUEST_CORE_DIR . 'templates/legal-page.php';
		exit;
	}

	private static function html( string $page ): string {
		$file = QUEST_CORE_DIR . 'legal/' . $page . '-' . Quest_I18n::current() . '.md';
		if ( ! is_readable( $file ) ) {
			$file = QUEST_CORE_DIR . 'legal/' . $page . '-en.md';
		}
		$lines = array_map( 'trim', explode( "\n", (string) file_get_contents( $file ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return self::blocks( array_values( array_filter( $lines, 'strlen' ) ) );
	}

	/** Headings, lists, tables and paragraphs, in order. */
	private static function blocks( array $lines ): string {
		$html = '';
		while ( $lines ) {
			$mark = substr( $lines[0], 0, 2 );
			if ( '##' === $mark ) {
				$html .= '<h2>' . self::inline( substr( array_shift( $lines ), 3 ) ) . '</h2>';
				continue;
			}
			if ( '- ' !== $mark && '| ' !== $mark ) {
				$html .= '<p>' . self::inline( array_shift( $lines ) ) . '</p>';
				continue;
			}
			$same = array();
			while ( $lines && str_starts_with( $lines[0], $mark ) ) {
				$same[] = array_shift( $lines );
			}
			$html .= '- ' === $mark
				? '<ul>' . implode( '', array_map( fn( $l ) => '<li>' . self::inline( substr( $l, 2 ) ) . '</li>', $same ) ) . '</ul>'
				: self::table( $same );
		}
		return $html;
	}

	private static function table( array $lines ): string {
		$rows = array_map( fn( $l ) => array_map( 'trim', explode( '|', trim( $l, '| ' ) ) ), $lines );
		$head = array_map( fn( $c ) => self::inline( $c ), array_shift( $rows ) );
		$html = '<table><thead><tr>' . implode( '', array_map( fn( $c ) => '<th scope="col">' . $c . '</th>', $head ) ) . '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $row as $i => $cell ) { // On phones each cell shows its column's name.
				$html .= '<td data-label="' . esc_attr( wp_strip_all_tags( $head[ $i ] ?? '' ) ) . '">' . self::inline( $cell ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	private static function inline( string $text ): string {
		$text = esc_html( $text );
		$text = (string) preg_replace( '/\*\*(.+?)\*\*/u', '<b>$1</b>', $text );
		$text = (string) preg_replace_callback( '/\[([^\]]+)\]\((terms|privacy|refunds)\)/u', fn( $m ) => '<a href="' . esc_url( self::url( $m[2] ) ) . '">' . $m[1] . '</a>', $text );
		$text = (string) preg_replace_callback( '#\[([^\]]+)\]\((https://[^)\s]+)\)#u', fn( $m ) => '<a href="' . esc_url( $m[2] ) . '" target="_blank" rel="noopener">' . $m[1] . '</a>', $text );
		$have = self::details();
		$name = self::fields();
		return (string) preg_replace_callback( '/\{([a-z_]+)\}/', function ( $m ) use ( $have, $name ) {
			$value = $have[ $m[1] ] ?? '';
			if ( '' === $value ) {
				return '<mark>[' . esc_html( $name[ $m[1] ] ?? $m[1] ) . ']</mark>';
			}
			return is_email( $value ) ? '<a href="mailto:' . esc_attr( $value ) . '"><bdi>' . esc_html( $value ) . '</bdi></a>' : '<bdi>' . esc_html( $value ) . '</bdi>';
		}, $text );
	}

	/* ------------------------------------------------------------------ */
	/* Joining                                                             */
	/* ------------------------------------------------------------------ */

	/** Proof of what a new member accepted, and when. */
	public static function remember_agreement( int $user_id ): void {
		update_user_meta( $user_id, self::AGREED, array( 'version' => self::UPDATED, 'at' => current_time( 'mysql', true ) ) );
	}

	/** The sentence beside the tick box on the Join form. */
	public static function consent(): string {
		$link = fn( string $page ) => '<a href="' . esc_url( self::url( $page ) ) . '" target="_blank" rel="noopener">';
		return sprintf(
			/* translators: 1: opening link to the terms, 2: opening link to the privacy policy, 3: closing link */
			esc_html__( 'I am 18 or older, and I accept the %1$sterms of use%3$s and the %2$sprivacy policy%3$s.', 'quest-core' ),
			$link( 'terms' ),
			$link( 'privacy' ),
			'</a>'
		);
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin → Quest Legal                                              */
	/* ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Legal', 'quest-core' ), __( 'Quest Legal', 'quest-core' ), 'manage_options', 'quest-legal', array( __CLASS__, 'admin_page' ), 'dashicons-media-text', 63 );
	}

	public static function admin_page(): void {
		if ( current_user_can( 'manage_options' ) ) {
			include QUEST_CORE_DIR . 'templates/admin-legal.php';
		}
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'quest_legal' );
		$data = array();
		$done = 'saved';
		foreach ( array_keys( self::fields() ) as $key ) {
			$value = mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ), 0, 200 );
			if ( '' !== $value && str_contains( $key, 'email' ) && ! is_email( $value ) ) {
				$value = self::details()[ $key ];
				$done  = 'bad';
			}
			$data[ $key ] = $value;
		}
		$data['final'] = ! empty( $_POST['final'] ) ? 1 : 0;
		if ( $data['final'] && in_array( '', $data, true ) ) {
			$data['final'] = 0;
			$done          = 'bad' === $done ? $done : 'missing';
		}
		update_option( self::OPTION, $data );
		wp_safe_redirect( admin_url( 'admin.php?page=quest-legal&done=' . $done ) );
		exit;
	}
}
