<?php
/**
 * Teste automático do "Vender pelo Instagram" (catálogo do Meta, Pixel, aviso de cookies e página
 * de link da bio) no site de testes do Local.
 *
 * O que faz: cria um produto e pedidos de teste, confere o catálogo, as regras da tela
 * Lorié › Instagram e o que o Pixel enviaria em cada página, e apaga tudo no fim. Usa um ID de
 * Pixel de mentira e nunca chama o Meta: só lê páginas do próprio site local. As configurações do
 * site são guardadas no começo e devolvidas no fim, mesmo se um teste falhar.
 *
 * Como rodar (Git Bash, na pasta do repositório, com o site ligado no Local):
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/testar-instagram.php"
 *
 * Resultado: uma linha por verificação (OK / FALHOU) e o total no fim.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Lorie_Social' ) ) {
	echo "Rode pelo WP-CLI, com o plugin Lorié ativo.\n";
	return;
}

// O WP-CLI roda este arquivo dentro de uma função: as variáveis partilhadas precisam ser globais.
global $T;
$T = (object) array( 'ok' => 0, 'fail' => 0 );
function t_ok( $cond, $label ) {
	global $T;
	$cond ? $T->ok++ : $T->fail++;
	echo ( $cond ? '  OK      ' : '  FALHOU  ' ) . $label . "\n";
	return (bool) $cond;
}
function t_title( $t ) {
	echo "\n== {$t}\n";
}
/** Envia a tela Lorié › Instagram como o navegador faria; devolve o endereço para onde ela redireciona. */
function t_save( $fields ) {
	$_POST                = $fields;
	$_POST['_wpnonce']    = wp_create_nonce( 'lorie_save_social' );
	$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
	$stop                 = function ( $location ) {
		throw new Exception( $location );
	};
	$die                  = fn() => function ( $message ) {
		throw new Exception( 'DIE:' . ( is_string( $message ) ? $message : '' ) );
	};
	add_filter( 'wp_redirect', $stop, 0 ); // antes do aviso do próprio WP-CLI
	add_filter( 'wp_die_handler', $die );
	try {
		Lorie_Social::save();
		$out = '';
	} catch ( Exception $e ) {
		$out = $e->getMessage();
	}
	remove_filter( 'wp_redirect', $stop, 0 );
	remove_filter( 'wp_die_handler', $die );
	$_POST = array();
	return $out;
}
/** Faz de conta que a visitante está numa página do site. */
function t_goto( $query, $order_id = 0, $key = '' ) {
	global $wp, $wp_query, $wp_the_query;
	$wp_query     = new WP_Query( $query );
	$wp_the_query = $wp_query;
	unset( $wp->query_vars['order-received'], $_GET['key'] );
	if ( $order_id ) {
		$wp->query_vars['order-received'] = $order_id;
		$_GET['key']                      = $key;
	}
}
function t_item( $catalog, $id ) {
	foreach ( $catalog['items'] as $i ) {
		if ( (string) $id === $i['id'] ) {
			return $i;
		}
	}
	return null;
}
/** Lê uma página do próprio site local, como visitante. */
function t_page( $url ) {
	$r = wp_remote_get( $url, array( 'timeout' => 30, 'sslverify' => false, 'cookies' => array() ) );
	return is_wp_error( $r ) ? null : array( 'code' => wp_remote_retrieve_response_code( $r ), 'body' => wp_remote_retrieve_body( $r ), 'type' => wp_remote_retrieve_header( $r, 'content-type' ) );
}

const T_PIXEL = '123456789012345';
add_filter( 'pre_wp_mail', '__return_true' ); // nenhum e-mail sai durante o teste
// Nenhuma chamada sai do computador: só o próprio site local pode ser lido.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	return wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? $pre : new WP_Error( 'teste', 'Chamada externa bloqueada no teste: ' . $url );
}, 10, 3 );

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$admin  = $admins ? $admins[0]->ID : 0;
$backup = get_option( Lorie_Social::OPTION, null );
$orders = array();
$private_variation = null;
$product = new WC_Product_Simple();
$product->set_name( 'Peça de teste do catálogo' );
$product->set_status( 'publish' );
$product->set_regular_price( '100' );
$product->set_short_description( 'Descrição <strong>de teste</strong> & com “aspas”.' );
$product->save();

try {
	/* ------------------------------------------------------------ Catálogo */
	t_title( 'Catálogo para o Instagram' );
	$with_photo = wc_get_products( array( 'status' => 'publish', 'limit' => 50 ) );
	$photo      = 0;
	$variable   = null;
	foreach ( $with_photo as $p ) {
		$photo    = $photo ? $photo : (int) $p->get_image_id();
		$variable = ! $variable && $p->is_type( 'variable' ) && count( $p->get_children() ) > 1 ? $p : $variable;
	}
	$c    = Lorie_Social::catalog();
	$miss = 0;
	$ids  = array();
	foreach ( $c['items'] as $i ) {
		foreach ( array( 'id', 'title', 'description', 'link', 'image', 'availability', 'price', 'brand' ) as $k ) {
			$miss += '' === (string) $i[ $k ] ? 1 : 0;
		}
		$ids[] = $i['id'];
	}
	t_ok( count( $c['items'] ) > 0 && 0 === $miss, 'todos os itens têm identificador, nome, descrição, link, foto, estoque, preço e marca (' . count( $c['items'] ) . ' itens)' );
	t_ok( count( $ids ) === count( array_unique( $ids ) ), 'nenhum identificador repetido' );
	t_ok( ! t_item( $c, $product->get_id() ) && in_array( array( 'name' => $product->get_name(), 'why' => 'sem foto' ), $c['skipped'], true ), 'peça sem foto fica de fora e aparece no aviso do painel' );

	if ( t_ok( $photo > 0, 'há uma foto de produto no site para usar no teste' ) ) {
		$product->set_image_id( $photo );
		$product->save();
		$i = t_item( Lorie_Social::catalog(), $product->get_id() );
		t_ok( $i && '100.00' === $i['price'] && '' === $i['sale'] && 'in stock' === $i['availability'] && '' === $i['group'], 'peça simples com foto entra com preço 100.00 e "em estoque"' );
		t_ok( $i && 'Descrição de teste & com “aspas”.' === $i['description'], 'descrição vai sem marcações de formatação' );
		t_ok( $i && (bool) preg_match( '/\.(jpe?g|png)$/i', $i['image'] ), 'foto vai em JPG ou PNG (formato aceito pelo Meta)' );

		$product->set_sale_price( '80' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 0 );
		$product->save();
		$i = t_item( Lorie_Social::catalog(), $product->get_id() );
		t_ok( $i && '100.00' === $i['price'] && '80.00' === $i['sale'], 'promoção: preço cheio 100.00 e preço promocional 80.00' );
		t_ok( $i && 'out of stock' === $i['availability'], 'peça esgotada vai como "sem estoque"' );

		set_transient( Lorie_Social::CACHE, 'velho', 600 );
		$product->set_stock_quantity( 4 );
		$product->save();
		t_ok( false === get_transient( Lorie_Social::CACHE ), 'salvar um produto faz o catálogo ser refeito' );

		$xml = simplexml_load_string( Lorie_Social::xml() );
		$n   = $xml ? count( $xml->channel->item ) : -1;
		t_ok( $xml && count( Lorie_Social::catalog()['items'] ) === $n, 'o arquivo do catálogo é um XML válido com todos os itens' );
		$found = null;
		if ( $xml ) {
			foreach ( $xml->channel->item as $node ) {
				$g = $node->children( 'http://base.google.com/ns/1.0' );
				if ( (string) $product->get_id() === (string) $g->id ) {
					$found = $g;
				}
			}
		}
		t_ok( $found && '100.00 BRL' === (string) $found->price && '80.00 BRL' === (string) $found->sale_price && 'new' === (string) $found->condition && 'in stock' === (string) $found->availability, 'no XML: preço "100.00 BRL", promoção "80.00 BRL", novo, em estoque' );

		$product->set_catalog_visibility( 'hidden' );
		$product->save();
		t_ok( ! t_item( Lorie_Social::catalog(), $product->get_id() ), 'peça oculta do catálogo da loja não vai para o Instagram' );
		$product->set_catalog_visibility( 'visible' );
		$product->set_sale_price( '' );
		$product->save();
	}

	if ( t_ok( (bool) $variable, 'há uma peça com cores/tamanhos para usar no teste' ) ) {
		$kids = $variable->get_children();
		$c    = Lorie_Social::catalog();
		$all  = true;
		foreach ( $kids as $kid ) {
			$v = wc_get_product( $kid );
			if ( 'publish' !== $v->get_status() ) {
				continue;
			}
			$i   = t_item( $c, $kid );
			$all = $all && $i && (string) $variable->get_id() === $i['group'] && ( '' !== $i['color'] || '' !== $i['size'] );
		}
		t_ok( $all, 'cada cor/tamanho é um item, agrupado pela peça e com cor ou tamanho preenchido' );
		t_ok( ! t_item( $c, $variable->get_id() ), 'a peça "mãe" não entra sozinha (só as opções)' );
		$private_variation = wc_get_product( $kids[0] );
		$was               = $private_variation->get_status();
		$private_variation->set_status( 'private' );
		$private_variation->save();
		t_ok( ! t_item( Lorie_Social::catalog(), $kids[0] ), 'opção com "Vender" desligado fica de fora' );
		$private_variation->set_status( $was );
		$private_variation->save();
		$private_variation = null;
	}

	$page = t_page( Lorie_Social::feed_url() );
	if ( t_ok( null !== $page, 'o site local respondeu ao pedido do catálogo' ) ) {
		t_ok( 200 === $page['code'] && false !== strpos( (string) $page['type'], 'xml' ) && false !== simplexml_load_string( $page['body'] ), 'o endereço do catálogo abre sem login e devolve XML' );
	}

	/* ------------------------------------------------------------ Tela Lorié › Instagram */
	t_title( 'Tela Lorié › Instagram' );
	wp_set_current_user( 0 );
	$r = t_save( array( 'pixel_id' => T_PIXEL ) );
	t_ok( 0 === strpos( $r, 'DIE:' ) && '' === Lorie_Social::pixel_id() || ( $backup && Lorie_Social::pixel_id() === ( $backup['pixel_id'] ?? '' ) ), 'quem não é da loja não consegue salvar' );
	wp_set_current_user( $admin );

	$r = t_save( array( 'pixel_id' => 'abc-123', 'domain_code' => '', 'link_label' => array(), 'link_url' => array() ) );
	t_ok( '' === Lorie_Social::pixel_id() && false !== strpos( $r, 'lorie_warn=pixel' ), 'ID do Pixel com letras é recusado, com aviso' );
	$r = t_save( array( 'pixel_id' => ' ' . T_PIXEL . ' ' ) );
	t_ok( T_PIXEL === Lorie_Social::pixel_id() && false === strpos( $r, 'lorie_warn' ) && false !== strpos( $r, 'page=lorie-instagram' ), 'ID do Pixel só com números é aceito' );
	t_save( array( 'pixel_id' => T_PIXEL, 'domain_code' => '<meta name="facebook-domain-verification" content="abc123XYZ" />' ) );
	t_ok( 'abc123XYZ' === Lorie_Social::get()['domain_code'], 'verificação do domínio: aceita a linha <meta …> inteira e guarda só o código' );
	t_save( array( 'pixel_id' => T_PIXEL, 'domain_code' => 'abc"><script>x</script>' ) );
	t_ok( ! preg_match( '/[^A-Za-z0-9]/', Lorie_Social::get()['domain_code'] ), 'verificação do domínio: só letras e números são guardados' );
	t_save( array(
		'pixel_id'    => T_PIXEL,
		'domain_code' => 'abc123XYZ',
		'link_label'  => array( 'Feira de sábado', 'Sem endereço', 'Perigoso', 'Reel novo', 'Coleção', 'Sobrando' ),
		'link_url'    => array( 'https://example.com/feira', '', 'javascript:alert(1)', 'https://example.com/reel', home_url( '/catalogo/' ), 'https://example.com/4' ),
	) );
	$links = Lorie_Social::get()['links'];
	t_ok( 3 === count( $links ) && 'Feira de sábado' === $links[0]['label'] && 'https://example.com/reel' === $links[1]['url'], 'links extras: guarda até 3, descarta os sem endereço e os que não são http/https' );

	/* ------------------------------------------------------------ Pixel: o que seria enviado */
	t_title( 'Pixel do Meta' );
	wp_set_current_user( 0 );
	wc_load_cart();
	WC()->cart->empty_cart();

	t_goto( array( 'post_type' => 'product', 'p' => $product->get_id() ) );
	$e = Lorie_Social::page_events();
	t_ok( 1 === count( $e ) && 'ViewContent' === $e[0]['name'] && array( (string) $product->get_id() ) === $e[0]['data']['content_ids'] && 'product' === $e[0]['data']['content_type'] && 100.0 === $e[0]['data']['value'] && 'BRL' === $e[0]['data']['currency'], 'página da peça: "viu o produto" com o mesmo identificador do catálogo, valor e moeda' );
	if ( $variable ) {
		t_goto( array( 'post_type' => 'product', 'p' => $variable->get_id() ) );
		$e = Lorie_Social::page_events();
		t_ok( 1 === count( $e ) && 'product_group' === $e[0]['data']['content_type'] && array( (string) $variable->get_id() ) === $e[0]['data']['content_ids'], 'peça com cores/tamanhos: enviada como grupo (combina com o agrupamento do catálogo)' );
	}
	t_goto( array( 'page_id' => (int) get_option( 'page_on_front' ) ) );
	t_ok( array() === Lorie_Social::page_events(), 'página comum: só a visita, sem evento de produto' );

	$r = Lorie_Social::added_data( array( 'message' => 'x' ), $product->get_id(), 0, 2 );
	t_ok( isset( $r['pixel'] ) && array( (string) $product->get_id() ) === $r['pixel']['content_ids'] && 200.0 === $r['pixel']['value'], 'adicionar ao carrinho: 2 unidades de 100 = valor 200' );
	if ( $variable ) {
		$kid = $variable->get_children()[0];
		$r   = Lorie_Social::added_data( array(), $variable->get_id(), $kid, 1 );
		t_ok( isset( $r['pixel'] ) && array( (string) $kid ) === $r['pixel']['content_ids'], 'adicionar peça com cor/tamanho: identifica a opção escolhida' );
	}
	wp_set_current_user( $admin );
	t_ok( ! isset( Lorie_Social::added_data( array(), $product->get_id(), 0, 1 )['pixel'] ), 'quem cuida da loja não é medido' );
	wp_set_current_user( 0 );

	$checkout = (int) wc_get_page_id( 'checkout' );
	t_goto( array( 'page_id' => $checkout ) );
	// Fora do navegador o WooCommerce não reconhece sozinho a página de finalização.
	add_filter( 'woocommerce_is_checkout', '__return_true' );
	t_ok( array() === Lorie_Social::page_events(), 'finalização com carrinho vazio: nada é enviado' );
	WC()->cart->add_to_cart( $product->get_id(), 2 );
	WC()->cart->calculate_totals();
	$e = Lorie_Social::page_events();
	t_ok( 1 === count( $e ) && 'InitiateCheckout' === $e[0]['name'] && 2 === $e[0]['data']['num_items'] && array( (string) $product->get_id() ) === $e[0]['data']['content_ids'] && $e[0]['data']['value'] >= 200, 'finalização: "começou a compra" com as peças e o valor do carrinho' );
	WC()->cart->empty_cart();
	remove_filter( 'woocommerce_is_checkout', '__return_true' );

	$make = function ( $method, $status ) use ( $product, &$orders ) {
		$o = wc_create_order();
		$o->add_product( $product, 2 );
		$o->set_address( array( 'first_name' => 'Cliente', 'last_name' => 'de Teste', 'email' => 'cliente.teste@example.com' ), 'billing' );
		$o->set_payment_method( $method );
		$o->calculate_totals();
		$o->set_status( $status );
		$o->save();
		$orders[] = $o->get_id();
		return $o;
	};
	$paid = $make( 'lorie_test', 'processing' );
	t_goto( array( 'page_id' => $checkout ), $paid->get_id(), $paid->get_order_key() );
	$e = Lorie_Social::page_events();
	t_ok( 1 === count( $e ) && 'Purchase' === $e[0]['name'] && (float) $paid->get_total() === $e[0]['data']['value'] && 2 === $e[0]['data']['num_items'] && 'lorie-order-' . $paid->get_id() === $e[0]['id'] && ! empty( $e[0]['once'] ), 'pedido pago: "compra" com valor, peças e marca para não contar duas vezes' );
	t_goto( array( 'page_id' => $checkout ), $paid->get_id(), 'chave-errada' );
	t_ok( array() === Lorie_Social::page_events(), 'endereço do pedido com chave errada: nenhuma compra é enviada' );
	$pending = $make( 'lorie_mercadopago', 'pending' );
	t_goto( array( 'page_id' => $checkout ), $pending->get_id(), $pending->get_order_key() );
	t_ok( array() === Lorie_Social::page_events(), 'pedido ainda não pago (Mercado Pago pendente): não conta como compra' );
	$pix = $make( 'lorie_pix', 'on-hold' );
	t_goto( array( 'page_id' => $checkout ), $pix->get_id(), $pix->get_order_key() );
	$e = Lorie_Social::page_events();
	t_ok( 1 === count( $e ) && 'Purchase' === $e[0]['name'], 'Pix direto aguardando conferência: conta como compra' );
	t_goto( array( 'page_id' => (int) get_option( 'page_on_front' ) ) );

	/* ------------------------------------------------------------ Páginas do site */
	t_title( 'Aviso de cookies e página de links (lendo o site local)' );
	wp_set_current_user( $admin );
	$links_id = Lorie_Social::ensure_page();
	wp_set_current_user( 0 );
	t_ok( $links_id > 0 && 'page-templates/link-bio.php' === get_post_meta( $links_id, '_wp_page_template', true ) && '' !== Lorie_Social::links_url(), 'a página "Links" existe e usa o modelo do link da bio' );

	$home = t_page( home_url( '/' ) );
	if ( t_ok( $home && 200 === $home['code'], 'o site local respondeu' ) ) {
		$b = $home['body'];
		t_ok( false !== strpos( $b, 'data-cookie-mkt' ) && false !== strpos( $b, 'data-cookie-no' ) && false !== strpos( $b, 'data-cookie-open' ), 'com Pixel: o aviso oferece "Aceitar" e "Só os essenciais", e o rodapé tem "Preferências de cookies"' );
		t_ok( false !== strpos( $b, 'assets/js/pixel.js' ) && false !== strpos( $b, '"id":"' . T_PIXEL . '"' ), 'com Pixel: o site carrega o seu próprio arquivo do Pixel com o ID configurado' );
		t_ok( ! preg_match( '/<script[^>]+src=["\'][^"\']*(facebook\.net|facebook\.com)/i', $b ) && ! preg_match( '/<(img|iframe)[^>]+facebook\.com\/tr/i', $b ), 'com Pixel: nada do Meta vem embutido na página (só é buscado depois do "Aceitar")' );
		t_ok( false !== strpos( $b, '<meta name="facebook-domain-verification" content="abc123XYZ">' ), 'o código de verificação do domínio aparece na página' );
	}
	$bio = t_page( Lorie_Social::links_url() );
	if ( t_ok( $bio && 200 === $bio['code'], 'a página de links abre' ) ) {
		$b = $bio['body'];
		t_ok( false !== strpos( $b, 'linkbio__btn' ) && false !== strpos( $b, 'Ver o catálogo' ) && false !== strpos( $b, 'wa.me' ) || false !== strpos( $b, 'api.whatsapp.com' ), 'página de links: botões de catálogo e WhatsApp' );
		t_ok( false !== strpos( $b, 'Feira de sábado' ) && false !== strpos( $b, 'https://example.com/feira' ) && false === strpos( $b, 'Perigoso' ), 'página de links: mostra os links extras salvos no painel' );
		t_ok( false !== strpos( $b, 'product-card' ), 'página de links: mostra as peças mais novas' );
	}

	wp_set_current_user( $admin );
	t_save( array( 'pixel_id' => '', 'domain_code' => '' ) );
	wp_set_current_user( 0 );
	t_ok( '' === Lorie_Social::pixel_id(), 'deixar o ID em branco desliga o Pixel' );
	$home = t_page( home_url( '/?sem-pixel=1' ) );
	if ( t_ok( $home && 200 === $home['code'], 'o site local respondeu (Pixel desligado)' ) ) {
		$b = $home['body'];
		t_ok( false === strpos( $b, 'pixel.js' ) && false === strpos( $b, 'LORIE_PIXEL' ) && false === strpos( $b, 'facebook' ), 'sem Pixel: nenhum código do Meta na página' );
		t_ok( false === strpos( $b, 'data-cookie-mkt' ) && false !== strpos( $b, 'data-cookie-ok>Entendi' ), 'sem Pixel: o aviso de cookies continua simples ("Entendi")' );
	}
} catch ( Throwable $e ) {
	t_ok( false, 'ERRO inesperado: ' . $e->getMessage() . ' (linha ' . $e->getLine() . ')' );
} finally {
	wp_set_current_user( $admin );
	if ( $private_variation ) {
		$private_variation->set_status( 'publish' );
		$private_variation->save();
	}
	foreach ( $orders as $id ) {
		$order = wc_get_order( $id );
		if ( $order ) {
			$order->delete( true );
		}
	}
	if ( WC()->cart ) {
		WC()->cart->empty_cart();
	}
	$product->delete( true );
	null === $backup ? delete_option( Lorie_Social::OPTION ) : update_option( Lorie_Social::OPTION, $backup );
	Lorie_Social::flush();
}

echo "\n" . ( $T->fail ? "RESULTADO: {$T->fail} FALHA(S), {$T->ok} OK\n" : "RESULTADO: tudo certo ({$T->ok} verificações)\n" );
