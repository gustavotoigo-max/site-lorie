<?php
/**
 * Desempenho: cada página carrega só o que usa.
 * Detalhes e medições em docs/09-desempenho.md.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Endereço e versão de um arquivo de assets/.
 * Usa a versão minificada (.min) quando ela existe; a versão é a data de modificação,
 * então o navegador só baixa de novo quando o arquivo muda.
 *
 * @return array{0:string,1:string} [ url, versão ]
 */
function lorie_asset( $rel ) {
	$use = $rel;
	if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
		$min = preg_replace( '/(?<!\.min)\.(css|js)$/', '.min.$1', $rel );
		if ( $min !== $rel && is_readable( LORIE_THEME_DIR . '/assets/' . $min ) ) {
			$use = $min;
		}
	}
	$file = LORIE_THEME_DIR . '/assets/' . $use;
	return array( LORIE_THEME_URI . '/assets/' . $use, is_readable( $file ) ? (string) filemtime( $file ) : LORIE_THEME_VERSION );
}

/** A página atual é do fluxo de compra (carrinho, checkout, conta)? Essas páginas nunca vão para o cache. */
function lorie_is_checkout_flow() {
	return function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );
}

/** A página usa o slider (Swiper) logo ao abrir? Nas demais ele só é baixado se a compra rápida for aberta. */
function lorie_needs_swiper() {
	return is_front_page() || ( function_exists( 'is_product' ) && is_product() );
}

// Emojis antigos do WordPress (script + estilos em todas as páginas): os navegadores atuais não precisam.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
add_filter( 'emoji_svg_url', '__return_false' );

// Etiquetas do <head> que a loja não usa.
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );
remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );

add_action( 'wp_enqueue_scripts', function () {
	// jQuery sem a camada de compatibilidade antiga e com "defer": é baixado em paralelo e não trava
	// a primeira pintura. O WordPress só aplica o defer se todos os scripts que dependem do jQuery
	// também forem "defer"; se algum não for, ele volta sozinho ao carregamento normal.
	// No fluxo de compra fica como o WooCommerce espera, por segurança com módulos de pagamento.
	if ( ! lorie_is_checkout_flow() && ! is_customize_preview() ) {
		$scripts = wp_scripts();
		if ( isset( $scripts->registered['jquery'] ) ) {
			$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
		}
		foreach ( array( 'jquery-core', 'underscore', 'wp-util' ) as $h ) {
			$scripts->add_data( $h, 'strategy', 'defer' );
		}
	}
}, 1 );

add_action( 'wp_enqueue_scripts', function () {
	// Rastreio de origem do pedido do WooCommerce: 2 scripts em todas as páginas e cookies de rastreamento.
	// Sem o Pixel do Meta ligado (Lorié › Instagram), a loja declara usar só cookies essenciais, então fica desligado.
	wp_dequeue_script( 'wc-order-attribution' );
	wp_dequeue_script( 'sourcebuster-js' );

	// Estilos do editor de blocos: só em páginas de texto que realmente usam blocos.
	$uses_blocks = is_singular() && ! is_front_page() && ! lorie_is_checkout_flow()
		&& ! ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) && has_blocks();
	if ( ! $uses_blocks ) {
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles', 'core-block-supports', 'wc-blocks-style', 'wc-blocks-vendors-style' ) as $h ) {
			wp_dequeue_style( $h );
		}
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
		remove_action( 'wp_footer', 'wp_enqueue_stored_styles', 1 );
		remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
	}
}, 100 );

// Fotos enviadas pela loja: os tamanhos gerados saem em WebP (bem mais leve que JPG), se o servidor suportar.
add_filter( 'image_editor_output_format', function ( $formats ) {
	$formats['image/jpeg'] = 'image/webp';
	return $formats;
} );
add_filter( 'wp_editor_set_quality', function ( $quality, $mime ) {
	return 'image/webp' === $mime ? 80 : $quality;
}, 10, 2 );

// Dados que o site baixa só quando a compra rápida é aberta (slider e script de variações).
add_filter( 'lorie_js_data', function ( $data ) {
	list( $sw_js, $sw_v )   = lorie_asset( 'vendor/swiper-lorie.min.js' );
	list( $sw_css, $sw_cv ) = lorie_asset( 'vendor/swiper-lorie.min.css' );
	$data['lazy'] = array(
		'swiperJs'  => add_query_arg( 'ver', $sw_v, $sw_js ),
		'swiperCss' => add_query_arg( 'ver', $sw_cv, $sw_css ),
	);
	if ( class_exists( 'WooCommerce' ) ) {
		$min                    = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		$data['lazy']['variation'] = array(
			includes_url( 'js/underscore.min.js' ),
			includes_url( 'js/wp-util' . $min . '.js' ),
			add_query_arg( 'ver', WC_VERSION, WC()->plugin_url() . '/assets/js/frontend/add-to-cart-variation' . $min . '.js' ),
		);
		$data['lazy']['variationParams'] = array(
			'wc_ajax_url'                      => WC_AJAX::get_endpoint( '%%endpoint%%' ),
			'i18n_no_matching_variations_text' => 'Nenhuma peça com essa combinação. Escolha outra.',
			'i18n_make_a_selection_text'       => 'Escolha a cor e o tamanho antes de adicionar.',
			'i18n_unavailable_text'            => 'Essa combinação não está disponível. Escolha outra.',
			'i18n_reset_alert_text'            => 'Sua escolha foi desfeita. Escolha a cor e o tamanho antes de adicionar.',
		);
	}
	return $data;
} );

/** Modelos que o script de variações do WooCommerce usa; vão junto com o HTML da compra rápida. */
function lorie_variation_templates() {
	if ( ! function_exists( 'wc_get_template' ) ) {
		return '';
	}
	ob_start();
	wc_get_template( 'single-product/add-to-cart/variation.php' );
	return ob_get_clean();
}
