<?php
/**
 * An event's page in classic themes: the theme's header and footer around the event.
 *
 * @package SmappoEventManagement
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="site-main smappo-event-main">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</main>
<?php
get_footer();
