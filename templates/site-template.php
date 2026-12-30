<?php
/**
 * Studio Sentry site template (1.9.0): header, title band, page content, footer.
 * Used for pages set to "Studio Sentry site template" on sites whose theme does not draw
 * the Studio Sentry header and footer itself (see Sentry_Pages).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'sentry-site-template' ); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#sentry-main">Skip to content</a>
<?php echo shortcode_exists( 'sentry_header' ) ? do_shortcode( '[sentry_header]' ) : ''; ?>
<main id="sentry-main" class="sentry-st-main">
<?php while ( have_posts() ) : the_post(); ?>
    <article id="post-<?php the_ID(); ?>" <?php post_class( 'sentry-st-page' ); ?>>
        <header class="sentry-st-head"><div class="sentry-st-wrap"><h1 class="sentry-st-title"><?php the_title(); ?></h1></div></header>
        <div class="sentry-st-wrap sentry-st-content"><?php the_content(); ?></div>
    </article>
<?php endwhile; ?>
</main>
<?php echo shortcode_exists( 'sentry_footer' ) ? do_shortcode( '[sentry_footer]' ) : ''; ?>
<?php wp_footer(); ?>
</body>
</html>
