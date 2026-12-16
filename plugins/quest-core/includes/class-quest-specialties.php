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
		return array_values( $groups );
	}

	/** True if the term exists in the list and is of the given type. */
	public static function is_type( int $term_id, string $type ): bool {
		$term = get_term( $term_id, self::TAXONOMY );
		return $term instanceof WP_Term && $term->parent && get_term_meta( $term_id, 'quest_type', true ) === $type;
	}
}
