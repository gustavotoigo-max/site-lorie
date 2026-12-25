<?php
/**
 * Página "Em breve": o que o visitante vê enquanto a loja está fechada ao público
 * (WooCommerce › Configurações › Visibilidade do site › Em breve).
 *
 * É uma página inteira, sem menu nem rodapé da loja, para ninguém chegar a páginas que ainda
 * não estão prontas. Quem administra a loja continua vendo o site normal depois de entrar.
 */

defined( 'ABSPATH' ) || exit;

$lorie_handle = ltrim( (string) lorie_opt( 'instagram_handle' ), '@' );
// O @ de exemplo que vem na instalação não é o perfil da loja: o link só aparece depois de trocado.
$lorie_insta = $lorie_handle && 'lorie.croche' !== $lorie_handle && function_exists( 'lorie_instagram_url' ) ? lorie_instagram_url() : '';
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'soon-page' ); ?>>
<?php wp_body_open(); ?>
<main class="soon" id="main">
	<div class="soon__box">
		<img class="soon__logo" src="<?php echo esc_url( lorie_img( 'logo-stack.webp' ) ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?> — <?php echo esc_attr( get_bloginfo( 'description' ) ); ?>" width="700" height="604" fetchpriority="high">
		<span class="eyebrow soon__eyebrow">Em breve</span>
		<h1 class="soon__title">Nossa loja está quase pronta</h1>
		<p class="soon__text">Peças de crochê feitas à mão, uma a uma. Deixe seu e-mail e avisamos assim que abrirmos.</p>
		<form class="newsletter__form soon__form" data-newsletter>
			<label class="screen-reader-text" for="soon-email">Seu e-mail</label>
			<input id="soon-email" type="email" name="email" required placeholder="Seu melhor e-mail" autocomplete="email">
			<button class="btn btn--primary" type="submit">Quero ser avisada</button>
			<p class="newsletter__msg" aria-live="polite"></p>
		</form>
		<?php if ( $lorie_insta ) : ?>
			<a class="soon__insta" href="<?php echo esc_url( $lorie_insta ); ?>" target="_blank" rel="noopener"><?php echo lorie_icon( 'instagram', 18 ); // phpcs:ignore ?> Acompanhe no Instagram @<?php echo esc_html( $lorie_handle ); ?></a>
		<?php endif; ?>
	</div>
	<p class="soon__foot">&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
</main>
<?php wp_footer(); ?>
</body>
</html>
