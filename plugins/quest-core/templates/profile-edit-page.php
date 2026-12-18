<?php
/**
 * Full page for /profile/edit. A theme can override with quest/profile-edit.php.
 */
defined( 'ABSPATH' ) || exit;

get_header();
echo Quest_Profiles::render_edit(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template.
get_footer();
