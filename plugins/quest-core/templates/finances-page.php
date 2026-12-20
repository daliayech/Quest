<?php
/**
 * The signed-in member's private Finances page: /finances/ (side rail). Served by Quest_Finances::guard().
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="q-finpage">
	<header class="q-finpage__head">
		<h1><?php esc_html_e( 'Finances', 'quest-core' ); ?></h1>
	</header>
	<?php include QUEST_CORE_DIR . 'templates/partials/finances.php'; ?>
</div>
<?php
get_footer();
