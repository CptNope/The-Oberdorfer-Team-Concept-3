<?php
/**
 * Page shell for /homes/ pages: the theme's header and footer template parts around our content.
 * The parts are rendered before wp_head() so their block styles are enqueued in time.
 */

defined( 'ABSPATH' ) || exit;

$ot_mls_r = ot_mls_route();
if ( 'listing' === $ot_mls_r ) {
	$ot_mls_main = ot_mls_render_listing( ot_mls_current() );
} else {
	$ot_mls_f    = ot_mls_filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
	$ot_mls_m    = ot_mls_head_meta();
	$ot_mls_main = '<section class="section--tight"><div class="container stack ot-stack-6">'
		. ot_breadcrumbs_html( array( array( 'Home', home_url( '/' ) ), array( 'Homes for sale', '' ) ) )
		. '<h1 class="display-m">' . esc_html( $ot_mls_m['title'] ) . '</h1>'
		. ot_mls_render_search( $ot_mls_f )
		. '</div></section>';
}
$ot_mls_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"div","area":"header"} /-->' );
$ot_mls_footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"div","area":"footer"} /-->' );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'ot-idx-page' ); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php
echo $ot_mls_header; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks
echo '<main id="main" class="wp-block-group">' . $ot_mls_main . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render.php
echo $ot_mls_footer; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks
?>
</div>
<?php wp_footer(); ?>
</body>
</html>
