<?php
/**
 * Specialties: the fixed, two-level list creators pick from.
 *
 * Stored as a hierarchical taxonomy attached to users:
 *   Category (parent term) → Occupations and Specialties (child terms).
 * Each child term has a "quest_type" meta: "occupation" or "specialty".
 * The admin can add, rename or remove terms under Users → Specialties.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Specialties {

	const TAXONOMY = 'quest_specialty';
	const MAX_PER_CREATOR = 10;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}

	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'user',
			array(
				'labels'            => array(
					'name'          => __( 'Specialties', 'quest-core' ),
					'singular_name' => __( 'Specialty', 'quest-core' ),
					'add_new_item'  => __( 'Add new specialty', 'quest-core' ),
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'read',
				),
			)
		);
	}

	/** Show the list under Users in the admin menu. */
	public static function admin_menu(): void {
		add_users_page(
			__( 'Specialties', 'quest-core' ),
			__( 'Specialties', 'quest-core' ),
			'manage_options',
			'edit-tags.php?taxonomy=' . self::TAXONOMY
		);
	}

	/**
	 * The starting list from the spec.
	 *
	 * @return array<string, array{occupations: string[], specialties: string[]}>
	 */
	public static function seed_data(): array {
		return array(
			'Design'                     => array(
				'occupations' => array( 'Graphic Designer', 'Brand Designer', 'Illustrator', 'Packaging Designer', 'Print Designer', 'Presentation Designer' ),
				'specialties' => array( 'Logo Design', 'Brand Identity', 'Social Media Graphics', 'Posters and Flyers', 'Infographics', 'Book and Magazine Layout', 'Character Design', 'Digital Painting', 'Typography', 'Merch Design' ),
			),
			'UI/UX and Product'          => array(
				'occupations' => array( 'UI Designer', 'UX Designer', 'Product Designer', 'UX Researcher' ),
				'specialties' => array( 'Web Design', 'Mobile App Design', 'Wireframing', 'Prototyping', 'Design Systems', 'User Research', 'Usability Testing', 'Figma' ),
			),
			'Video and Animation'        => array(
				'occupations' => array( 'Video Editor', 'Motion Designer', '2D Animator', '3D Artist', 'Videographer', 'Colorist' ),
				'specialties' => array( 'Short-form Editing', 'YouTube Editing', 'Ads and Commercials', 'Motion Graphics', 'Logo Animation', 'Color Grading', 'Sound Design', 'Subtitles', 'Explainer Videos', '3D Modeling', 'VFX' ),
			),
			'Photography'                => array(
				'occupations' => array( 'Photographer', 'Photo Retoucher' ),
				'specialties' => array( 'Product Photography', 'Portraits', 'Event Photography', 'Food Photography', 'Real Estate Photography', 'Photo Editing and Retouching' ),
			),
			'Web and Development'        => array(
				'occupations' => array( 'Web Developer', 'Front-end Developer', 'Back-end Developer', 'WordPress Developer', 'Shopify Developer', 'Mobile App Developer', 'Game Developer' ),
				'specialties' => array( 'Landing Pages', 'E-commerce', 'WordPress', 'Shopify', 'Webflow', 'Website Maintenance', 'Speed and SEO Setup', 'Web Apps' ),
			),
			'UGC and Influence'          => array(
				'occupations' => array( 'UGC Creator', 'Influencer', 'Streamer', 'Podcaster' ),
				'specialties' => array( 'UGC Video Ads', 'Product Reviews', 'Unboxing', 'Testimonials', 'Tutorials', 'Live Streaming', 'Brand Ambassador' ),
			),
			'Content and Writing'        => array(
				'occupations' => array( 'Copywriter', 'Content Writer', 'Scriptwriter', 'Translator' ),
				'specialties' => array( 'Ad Copy', 'Website Copy', 'Blog Articles', 'Video Scripts', 'Captions', 'Email Copy', 'Product Descriptions', 'Translation', 'Proofreading' ),
			),
			'Social Media and Community' => array(
				'occupations' => array( 'Social Media Manager', 'Community Manager', 'Content Strategist' ),
				'specialties' => array( 'Content Calendars', 'Account Growth', 'Community Moderation', 'Instagram', 'TikTok', 'LinkedIn', 'Facebook', 'YouTube' ),
			),
			'Marketing and Ads'          => array(
				'occupations' => array( 'Digital Marketer', 'Media Buyer', 'SEO Specialist', 'Email Marketer', 'Marketing Strategist' ),
				'specialties' => array( 'Meta Ads', 'Google Ads', 'TikTok Ads', 'SEO', 'Email Campaigns', 'Influencer Campaigns', 'Analytics and Reporting', 'Market Research' ),
			),
			'Audio and Music'            => array(
				'occupations' => array( 'Music Producer', 'Sound Designer', 'Voice Actor', 'Audio Engineer' ),
				'specialties' => array( 'Jingles', 'Mixing and Mastering', 'Podcast Editing', 'Voiceover', 'Sound Effects' ),
			),
			'Business and Strategy'      => array(
				'occupations' => array( 'Brand Strategist', 'Creative Director', 'Project Manager', 'Consultant' ),
				'specialties' => array( 'Brand Strategy', 'Campaign Planning', 'Pitch Decks', 'Business Plans', 'Creative Direction' ),
			),
		);
	}

	/**
	 * The same names once more, so they reach the translation files. The database keeps them in
	 * English and Quest_I18n::term() translates them on screen: add new seed names here too.
	 */
	public static function translatable(): array {
		return array(
			_x( 'Design', 'specialty', 'quest-core' ),
			_x( 'Graphic Designer', 'specialty', 'quest-core' ),
			_x( 'Brand Designer', 'specialty', 'quest-core' ),
			_x( 'Illustrator', 'specialty', 'quest-core' ),
			_x( 'Packaging Designer', 'specialty', 'quest-core' ),
			_x( 'Print Designer', 'specialty', 'quest-core' ),
			_x( 'Presentation Designer', 'specialty', 'quest-core' ),
			_x( 'Logo Design', 'specialty', 'quest-core' ),
			_x( 'Brand Identity', 'specialty', 'quest-core' ),
			_x( 'Social Media Graphics', 'specialty', 'quest-core' ),
			_x( 'Posters and Flyers', 'specialty', 'quest-core' ),
			_x( 'Infographics', 'specialty', 'quest-core' ),
			_x( 'Book and Magazine Layout', 'specialty', 'quest-core' ),
			_x( 'Character Design', 'specialty', 'quest-core' ),
			_x( 'Digital Painting', 'specialty', 'quest-core' ),
			_x( 'Typography', 'specialty', 'quest-core' ),
			_x( 'Merch Design', 'specialty', 'quest-core' ),
			_x( 'UI/UX and Product', 'specialty', 'quest-core' ),
			_x( 'UI Designer', 'specialty', 'quest-core' ),
			_x( 'UX Designer', 'specialty', 'quest-core' ),
			_x( 'Product Designer', 'specialty', 'quest-core' ),
			_x( 'UX Researcher', 'specialty', 'quest-core' ),
			_x( 'Web Design', 'specialty', 'quest-core' ),
			_x( 'Mobile App Design', 'specialty', 'quest-core' ),
			_x( 'Wireframing', 'specialty', 'quest-core' ),
			_x( 'Prototyping', 'specialty', 'quest-core' ),
			_x( 'Design Systems', 'specialty', 'quest-core' ),
			_x( 'User Research', 'specialty', 'quest-core' ),
			_x( 'Usability Testing', 'specialty', 'quest-core' ),
			_x( 'Figma', 'specialty', 'quest-core' ),
			_x( 'Video and Animation', 'specialty', 'quest-core' ),
			_x( 'Video Editor', 'specialty', 'quest-core' ),
			_x( 'Motion Designer', 'specialty', 'quest-core' ),
			_x( '2D Animator', 'specialty', 'quest-core' ),
			_x( '3D Artist', 'specialty', 'quest-core' ),
			_x( 'Videographer', 'specialty', 'quest-core' ),
			_x( 'Colorist', 'specialty', 'quest-core' ),
			_x( 'Short-form Editing', 'specialty', 'quest-core' ),
			_x( 'YouTube Editing', 'specialty', 'quest-core' ),
			_x( 'Ads and Commercials', 'specialty', 'quest-core' ),
			_x( 'Motion Graphics', 'specialty', 'quest-core' ),
			_x( 'Logo Animation', 'specialty', 'quest-core' ),
			_x( 'Color Grading', 'specialty', 'quest-core' ),
			_x( 'Sound Design', 'specialty', 'quest-core' ),
			_x( 'Subtitles', 'specialty', 'quest-core' ),
			_x( 'Explainer Videos', 'specialty', 'quest-core' ),
			_x( '3D Modeling', 'specialty', 'quest-core' ),
			_x( 'VFX', 'specialty', 'quest-core' ),
			_x( 'Photography', 'specialty', 'quest-core' ),
			_x( 'Photographer', 'specialty', 'quest-core' ),
			_x( 'Photo Retoucher', 'specialty', 'quest-core' ),
			_x( 'Product Photography', 'specialty', 'quest-core' ),
			_x( 'Portraits', 'specialty', 'quest-core' ),
			_x( 'Event Photography', 'specialty', 'quest-core' ),
			_x( 'Food Photography', 'specialty', 'quest-core' ),
			_x( 'Real Estate Photography', 'specialty', 'quest-core' ),
			_x( 'Photo Editing and Retouching', 'specialty', 'quest-core' ),
			_x( 'Web and Development', 'specialty', 'quest-core' ),
			_x( 'Web Developer', 'specialty', 'quest-core' ),
			_x( 'Front-end Developer', 'specialty', 'quest-core' ),
			_x( 'Back-end Developer', 'specialty', 'quest-core' ),
			_x( 'WordPress Developer', 'specialty', 'quest-core' ),
			_x( 'Shopify Developer', 'specialty', 'quest-core' ),
			_x( 'Mobile App Developer', 'specialty', 'quest-core' ),
			_x( 'Game Developer', 'specialty', 'quest-core' ),
			_x( 'Landing Pages', 'specialty', 'quest-core' ),
			_x( 'E-commerce', 'specialty', 'quest-core' ),
			_x( 'WordPress', 'specialty', 'quest-core' ),
			_x( 'Shopify', 'specialty', 'quest-core' ),
			_x( 'Webflow', 'specialty', 'quest-core' ),
			_x( 'Website Maintenance', 'specialty', 'quest-core' ),
			_x( 'Speed and SEO Setup', 'specialty', 'quest-core' ),
			_x( 'Web Apps', 'specialty', 'quest-core' ),
			_x( 'UGC and Influence', 'specialty', 'quest-core' ),
			_x( 'UGC Creator', 'specialty', 'quest-core' ),
			_x( 'Influencer', 'specialty', 'quest-core' ),
			_x( 'Streamer', 'specialty', 'quest-core' ),
			_x( 'Podcaster', 'specialty', 'quest-core' ),
			_x( 'UGC Video Ads', 'specialty', 'quest-core' ),
			_x( 'Product Reviews', 'specialty', 'quest-core' ),
			_x( 'Unboxing', 'specialty', 'quest-core' ),
			_x( 'Testimonials', 'specialty', 'quest-core' ),
			_x( 'Tutorials', 'specialty', 'quest-core' ),
			_x( 'Live Streaming', 'specialty', 'quest-core' ),
			_x( 'Brand Ambassador', 'specialty', 'quest-core' ),
			_x( 'Content and Writing', 'specialty', 'quest-core' ),
			_x( 'Copywriter', 'specialty', 'quest-core' ),
			_x( 'Content Writer', 'specialty', 'quest-core' ),
			_x( 'Scriptwriter', 'specialty', 'quest-core' ),
			_x( 'Translator', 'specialty', 'quest-core' ),
			_x( 'Ad Copy', 'specialty', 'quest-core' ),
			_x( 'Website Copy', 'specialty', 'quest-core' ),
			_x( 'Blog Articles', 'specialty', 'quest-core' ),
			_x( 'Video Scripts', 'specialty', 'quest-core' ),
			_x( 'Captions', 'specialty', 'quest-core' ),
			_x( 'Email Copy', 'specialty', 'quest-core' ),
			_x( 'Product Descriptions', 'specialty', 'quest-core' ),
			_x( 'Translation', 'specialty', 'quest-core' ),
			_x( 'Proofreading', 'specialty', 'quest-core' ),
			_x( 'Social Media and Community', 'specialty', 'quest-core' ),
			_x( 'Social Media Manager', 'specialty', 'quest-core' ),
			_x( 'Community Manager', 'specialty', 'quest-core' ),
			_x( 'Content Strategist', 'specialty', 'quest-core' ),
			_x( 'Content Calendars', 'specialty', 'quest-core' ),
			_x( 'Account Growth', 'specialty', 'quest-core' ),
			_x( 'Community Moderation', 'specialty', 'quest-core' ),
			_x( 'Instagram', 'specialty', 'quest-core' ),
			_x( 'TikTok', 'specialty', 'quest-core' ),
			_x( 'LinkedIn', 'specialty', 'quest-core' ),
			_x( 'Facebook', 'specialty', 'quest-core' ),
			_x( 'YouTube', 'specialty', 'quest-core' ),
			_x( 'Marketing and Ads', 'specialty', 'quest-core' ),
			_x( 'Digital Marketer', 'specialty', 'quest-core' ),
			_x( 'Media Buyer', 'specialty', 'quest-core' ),
			_x( 'SEO Specialist', 'specialty', 'quest-core' ),
			_x( 'Email Marketer', 'specialty', 'quest-core' ),
			_x( 'Marketing Strategist', 'specialty', 'quest-core' ),
			_x( 'Meta Ads', 'specialty', 'quest-core' ),
			_x( 'Google Ads', 'specialty', 'quest-core' ),
			_x( 'TikTok Ads', 'specialty', 'quest-core' ),
			_x( 'SEO', 'specialty', 'quest-core' ),
			_x( 'Email Campaigns', 'specialty', 'quest-core' ),
			_x( 'Influencer Campaigns', 'specialty', 'quest-core' ),
			_x( 'Analytics and Reporting', 'specialty', 'quest-core' ),
			_x( 'Market Research', 'specialty', 'quest-core' ),
			_x( 'Audio and Music', 'specialty', 'quest-core' ),
			_x( 'Music Producer', 'specialty', 'quest-core' ),
			_x( 'Sound Designer', 'specialty', 'quest-core' ),
			_x( 'Voice Actor', 'specialty', 'quest-core' ),
			_x( 'Audio Engineer', 'specialty', 'quest-core' ),
			_x( 'Jingles', 'specialty', 'quest-core' ),
			_x( 'Mixing and Mastering', 'specialty', 'quest-core' ),
			_x( 'Podcast Editing', 'specialty', 'quest-core' ),
			_x( 'Voiceover', 'specialty', 'quest-core' ),
			_x( 'Sound Effects', 'specialty', 'quest-core' ),
			_x( 'Business and Strategy', 'specialty', 'quest-core' ),
			_x( 'Brand Strategist', 'specialty', 'quest-core' ),
			_x( 'Creative Director', 'specialty', 'quest-core' ),
			_x( 'Project Manager', 'specialty', 'quest-core' ),
			_x( 'Consultant', 'specialty', 'quest-core' ),
			_x( 'Brand Strategy', 'specialty', 'quest-core' ),
			_x( 'Campaign Planning', 'specialty', 'quest-core' ),
			_x( 'Pitch Decks', 'specialty', 'quest-core' ),
			_x( 'Business Plans', 'specialty', 'quest-core' ),
			_x( 'Creative Direction', 'specialty', 'quest-core' ),
		);
	}

	/** A category or specialty by its name, in English or in the reader's language. */
	public static function find( string $name ): ?WP_Term {
		foreach ( self::grouped() as $g ) {
			foreach ( array_merge( array( $g['term'] ), $g['occupations'], $g['specialties'] ) as $term ) {
				if ( mb_strtolower( $term->name ) === mb_strtolower( $name ) ) {
					return $term;
				}
			}
		}
		$term = get_term_by( 'name', $name, self::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Add any missing terms from the seed list. Never deletes or renames,
	 * so the admin's own changes are kept.
	 */
	public static function seed(): void {
		self::register();

		foreach ( self::seed_data() as $category => $children ) {
			$parent_id = self::ensure_term( $category, 0, 'category' );
			if ( ! $parent_id ) {
				continue;
			}
			foreach ( $children['occupations'] as $name ) {
				self::ensure_term( $name, $parent_id, 'occupation' );
			}
			foreach ( $children['specialties'] as $name ) {
				self::ensure_term( $name, $parent_id, 'specialty' );
			}
		}
	}

	private static function ensure_term( string $name, int $parent, string $type ): int {
		$slug     = sanitize_title( ( $parent ? $type . '-' : '' ) . $name );
		$existing = get_term_by( 'slug', $slug, self::TAXONOMY );
		if ( $existing ) {
			return (int) $existing->term_id;
		}

		$result = wp_insert_term( $name, self::TAXONOMY, array( 'parent' => $parent, 'slug' => $slug ) );
		if ( is_wp_error( $result ) ) {
			return 0;
		}
		update_term_meta( $result['term_id'], 'quest_type', $type );
		return (int) $result['term_id'];
	}

	/**
	 * The list grouped by category, for forms.
	 *
	 * @return array<int, array{term: WP_Term, occupations: WP_Term[], specialties: WP_Term[]}>
	 */
	public static function grouped(): array {
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'orderby' => 'name' ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$groups = array();
		foreach ( $terms as $term ) {
			if ( 0 === (int) $term->parent ) {
				$groups[ $term->term_id ] = array( 'term' => $term, 'occupations' => array(), 'specialties' => array() );
			}
		}
		foreach ( $terms as $term ) {
			if ( isset( $groups[ $term->parent ] ) ) {
				$key = 'occupation' === get_term_meta( $term->term_id, 'quest_type', true ) ? 'occupations' : 'specialties';
				$groups[ $term->parent ][ $key ][] = $term;
			}
		}
		// The database sorts by the English names.
		if ( class_exists( 'Quest_I18n' ) && 'en' !== Quest_I18n::current() ) {
			$sort = class_exists( 'Collator' ) ? new Collator( determine_locale() ) : null;
			$by   = fn( WP_Term $a, WP_Term $b ): int => $sort ? (int) $sort->compare( $a->name, $b->name ) : strcoll( $a->name, $b->name );
			foreach ( $groups as &$group ) {
				usort( $group['occupations'], $by );
				usort( $group['specialties'], $by );
			}
			unset( $group );
			uasort( $groups, fn( array $a, array $b ): int => $by( $a['term'], $b['term'] ) );
		}
		return array_values( $groups );
	}

	/** True if the term exists in the list and is of the given type. */
	public static function is_type( int $term_id, string $type ): bool {
		$term = get_term( $term_id, self::TAXONOMY );
		return $term instanceof WP_Term && $term->parent && get_term_meta( $term_id, 'quest_type', true ) === $type;
	}
}
