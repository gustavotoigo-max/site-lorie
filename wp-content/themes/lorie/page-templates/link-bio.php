<?php
/**
 * Template Name: Links (link da bio do Instagram)
 *
 * Página leve para colocar na bio do Instagram: botões grandes para o que a visitante mais procura
 * e as peças mais novas logo abaixo. Os links extras são escolhidos em Lorié › Instagram.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'body_class', function ( $classes ) {
	$classes[] = 'is-linkbio';
	return $classes;
} );
get_header();

$wc     = class_exists( 'WooCommerce' );
$shop   = $wc ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
$extra  = class_exists( 'Lorie_Social' ) ? Lorie_Social::get()['links'] : array();
$about  = get_page_by_path( 'quem-somos' );
$handle = ltrim( (string) lorie_opt( 'instagram_handle' ), '@' );
$new    = $wc ? wc_get_products( array( 'status' => 'publish', 'limit' => 6, 'orderby' => 'date', 'order' => 'DESC', 'visibility' => 'catalog' ) ) : array();
$host   = wp_parse_url( home_url(), PHP_URL_HOST );
?>
<main id="main" class="site-main site-main--page linkbio">
	<div class="linkbio__inner">
		<header class="linkbio__head">
			<img class="linkbio__logo" src="<?php echo esc_url( lorie_img( 'logo-circle.webp' ) ); ?>" alt="" width="96" height="96" fetchpriority="high">
			<h1 class="linkbio__title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
			<p class="linkbio__tag"><?php echo esc_html( lorie_opt( 'tagline', get_bloginfo( 'description' ) ) ); ?></p>
		</header>

		<nav class="linkbio__links" aria-label="Atalhos">
			<?php foreach ( $extra as $link ) : ?>
				<?php $out = wp_parse_url( $link['url'], PHP_URL_HOST ) !== $host; ?>
				<a class="linkbio__btn linkbio__btn--featured" href="<?php echo esc_url( $link['url'] ); ?>" <?php echo $out ? 'target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $link['label'] ); ?></a>
			<?php endforeach; ?>
			<a class="linkbio__btn<?php echo $extra ? '' : ' linkbio__btn--featured'; ?>" href="<?php echo esc_url( $shop ); ?>"><?php echo lorie_icon( 'bag', 20 ); // phpcs:ignore ?> Ver o catálogo</a>
			<a class="linkbio__btn" href="<?php echo esc_url( lorie_wa( 'Olá! Vim pelo Instagram e quero encomendar uma peça personalizada.' ) ); ?>" target="_blank" rel="noopener"><?php echo lorie_icon( 'sparkle', 20 ); // phpcs:ignore ?> Encomendar peça personalizada</a>
			<a class="linkbio__btn" href="<?php echo esc_url( lorie_wa( 'Olá! Vim pelo Instagram.' ) ); ?>" target="_blank" rel="noopener"><?php echo lorie_icon( 'whatsapp', 20 ); // phpcs:ignore ?> Falar no WhatsApp</a>
			<?php if ( $about && 'publish' === $about->post_status ) : ?>
				<a class="linkbio__btn" href="<?php echo esc_url( get_permalink( $about ) ); ?>"><?php echo lorie_icon( 'heart', 20 ); // phpcs:ignore ?> Quem faz as peças</a>
			<?php endif; ?>
		</nav>

		<?php if ( $new ) : ?>
			<section class="linkbio__new" aria-labelledby="linkbio-new">
				<h2 id="linkbio-new" class="linkbio__h2">Acabaram de chegar</h2>
				<ul class="products linkbio__products">
					<?php
					foreach ( $new as $p ) {
						lorie_product_card( $p, 'li' );
					}
					?>
				</ul>
				<p class="linkbio__more"><a class="btn btn--ghost" href="<?php echo esc_url( $shop ); ?>">Ver todas as peças</a></p>
			</section>
		<?php endif; ?>

		<?php if ( $handle ) : ?>
			<p class="linkbio__insta"><a href="<?php echo esc_url( 'https://www.instagram.com/' . $handle . '/' ); ?>" target="_blank" rel="noopener"><?php echo lorie_icon( 'instagram', 18 ); // phpcs:ignore ?> @<?php echo esc_html( $handle ); ?></a></p>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
