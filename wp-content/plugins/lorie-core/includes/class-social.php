<?php
/**
 * Vender pelo Instagram (Meta):
 *  - Catálogo de produtos em XML, que o Gerenciador de Comércio do Meta lê sozinho para a artesã
 *    marcar as peças nas fotos e reels (Instagram Shopping);
 *  - Pixel do Meta, carregado só depois que a visitante aceita os cookies de divulgação (LGPD);
 *  - Código de verificação do domínio;
 *  - Página "Links" para o link da bio, com até 3 links extras escolhidos no painel.
 * Tudo é configurado em Lorié › Instagram. Nenhum segredo é guardado aqui: o ID do Pixel é público.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Social {

	const OPTION = 'lorie_social';
	const FEED   = 'lorie_catalogo';
	const CACHE  = 'lorie_catalog_xml';
	const PAGE   = 'lorie_links_page';

	public static function init() {
		add_action( 'admin_post_lorie_save_social', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_api_' . self::FEED, array( __CLASS__, 'feed' ) );
		add_action( 'wp_head', array( __CLASS__, 'head_tags' ), 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
		add_filter( 'lorie_marketing_cookies', array( __CLASS__, 'uses_marketing' ) );
		add_filter( 'lorie_added_to_cart_response', array( __CLASS__, 'added_data' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'ensure_page' ) );
		// Qualquer mudança em produto ou estoque refaz o catálogo na próxima leitura.
		foreach ( array( 'woocommerce_update_product', 'woocommerce_new_product', 'woocommerce_update_product_variation', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'wp_trash_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
		}
	}

	public static function get() {
		$o = get_option( self::OPTION, array() );
		$o = wp_parse_args( is_array( $o ) ? $o : array(), array( 'pixel_id' => '', 'domain_code' => '', 'links' => array() ) );
		$o['links'] = is_array( $o['links'] ) ? $o['links'] : array();
		return $o;
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_save_social' );
		$post = wp_unslash( $_POST );
		$warn = array();

		// ID do Pixel: só números (o Meta usa 15 ou 16 dígitos).
		$typed = trim( (string) ( $post['pixel_id'] ?? '' ) );
		$pixel = lorie_digits( $typed );
		if ( '' !== $typed && ( $pixel !== $typed || strlen( $pixel ) < 10 || strlen( $pixel ) > 20 ) ) {
			$pixel  = '';
			$warn[] = 'pixel';
		}
		// Verificação do domínio: aceita o código sozinho ou a linha <meta …> inteira copiada do Meta.
		$code = trim( (string) ( $post['domain_code'] ?? '' ) );
		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $code, $m ) ) {
			$code = $m[1];
		}
		$code = preg_replace( '/[^A-Za-z0-9]/', '', $code );

		$links = array();
		foreach ( (array) ( $post['link_label'] ?? array() ) as $i => $label ) {
			$label = mb_substr( sanitize_text_field( $label ), 0, 40 );
			$url   = esc_url_raw( trim( (string) ( $post['link_url'][ $i ] ?? '' ) ), array( 'http', 'https' ) );
			if ( $label && $url ) {
				$links[] = array( 'label' => $label, 'url' => $url );
			}
		}
		update_option( self::OPTION, array( 'pixel_id' => $pixel, 'domain_code' => $code, 'links' => array_slice( $links, 0, 3 ) ) );
		wp_safe_redirect( add_query_arg( array( 'lorie_msg' => 'saved', 'lorie_warn' => $warn ? implode( ',', $warn ) : false ), admin_url( 'admin.php?page=lorie-instagram' ) ) );
		exit;
	}

	/* ------------------------------------------------------------ Catálogo */

	public static function feed_url() {
		return WC()->api_request_url( self::FEED );
	}

	/** Identificador da peça no catálogo; o Pixel usa o mesmo, para o Meta ligar visita e produto. */
	public static function item_id( $product ) {
		return (string) $product->get_id();
	}

	private static function price( $product, $raw ) {
		return number_format( (float) wc_get_price_to_display( $product, array( 'price' => (float) $raw ) ), 2, '.', '' );
	}

	/** Foto no formato que o Meta aceita (JPEG ou PNG): prefere o arquivo original enviado pela artesã. */
	private static function image_url( $attachment_id ) {
		if ( ! $attachment_id ) {
			return '';
		}
		$url  = (string) wp_get_attachment_url( $attachment_id );
		$orig = function_exists( 'wp_get_original_image_url' ) ? (string) wp_get_original_image_url( $attachment_id ) : '';
		if ( $orig && preg_match( '/\.(jpe?g|png)$/i', $orig ) ) {
			return $orig;
		}
		if ( $url && ! preg_match( '/\.(jpe?g|png)$/i', $url ) ) {
			// Sem original: tenta um tamanho grande gerado em JPEG/PNG.
			$large = wp_get_attachment_image_src( $attachment_id, 'large' );
			if ( $large && preg_match( '/\.(jpe?g|png)$/i', $large[0] ) ) {
				return $large[0];
			}
		}
		return $url;
	}

	private static function text( $html, $max ) {
		$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		return mb_substr( $t, 0, $max );
	}

	/**
	 * Itens do catálogo e o que ficou de fora.
	 *
	 * @return array{items: array, skipped: array, odd_images: int}
	 */
	public static function catalog() {
		$items   = array();
		$skipped = array();
		$odd     = 0;
		$brand   = lorie_get( 'store_name', get_bloginfo( 'name' ) );
		$brand   = $brand ? $brand : get_bloginfo( 'name' );
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 500, 'orderby' => 'date', 'order' => 'DESC' ) ) as $product ) {
			if ( 'hidden' === $product->get_catalog_visibility() || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
				continue;
			}
			$units = array( $product );
			if ( $product->is_type( 'variable' ) ) {
				$units = array();
				foreach ( $product->get_children() as $vid ) {
					$v = wc_get_product( $vid );
					// Opção com "Vender" desligado fica privada e não entra.
					if ( $v && 'publish' === $v->get_status() ) {
						$units[] = $v;
					}
				}
			}
			$desc = self::text( $product->get_short_description() ? $product->get_short_description() : $product->get_description(), 5000 );
			$desc = $desc ? $desc : $product->get_name() . ' — feito à mão por ' . $brand . '.';
			$cats = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
			$more = array_filter( array_map( array( __CLASS__, 'image_url' ), array_slice( $product->get_gallery_image_ids(), 0, 5 ) ) );
			$count = 0;
			foreach ( $units as $u ) {
				$regular = $u->get_regular_price();
				$image   = self::image_url( $u->get_image_id() ? $u->get_image_id() : $product->get_image_id() );
				if ( '' === (string) $regular || (float) $regular <= 0 ) {
					continue;
				}
				if ( ! $image ) {
					continue;
				}
				if ( ! preg_match( '/\.(jpe?g|png)$/i', $image ) ) {
					$odd++;
				}
				$item = array(
					'id'           => self::item_id( $u ),
					'title'        => self::text( $product->get_name(), 150 ),
					'description'  => $desc,
					'link'         => $u->get_permalink(),
					'image'        => $image,
					'more'         => array_values( array_diff( $more, array( $image ) ) ),
					'availability' => $u->is_in_stock() ? 'in stock' : 'out of stock',
					'price'        => self::price( $u, $regular ),
					'sale'         => $u->is_on_sale() && (float) $u->get_price() < (float) $regular ? self::price( $u, $u->get_price() ) : '',
					'brand'        => $brand,
					'category'     => is_array( $cats ) && $cats ? $cats[0] : '',
					'material'     => self::text( $product->get_meta( '_lorie_material' ), 200 ),
					'group'        => '',
					'color'        => '',
					'size'         => '',
				);
				if ( $u->is_type( 'variation' ) ) {
					$item['group'] = self::item_id( $product );
					$item['color'] = self::text( $u->get_attribute( 'pa_cor' ), 100 );
					$item['size']  = self::text( $u->get_attribute( 'pa_tamanho' ), 100 );
				}
				$items[] = $item;
				$count++;
			}
			if ( ! $count ) {
				$skipped[] = array( 'name' => $product->get_name(), 'why' => $product->get_image_id() ? 'sem preço' : 'sem foto' );
			}
		}
		return array( 'items' => $items, 'skipped' => $skipped, 'odd_images' => $odd );
	}

	private static function x( $value ) {
		// Tira caracteres de controle que invalidam o XML.
		return htmlspecialchars( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	public static function xml() {
		$cur = get_woocommerce_currency();
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n"
			. '<title>' . self::x( get_bloginfo( 'name' ) ) . '</title><link>' . self::x( home_url( '/' ) ) . '</link><description>' . self::x( 'Catálogo de produtos' ) . "</description>\n";
		foreach ( self::catalog()['items'] as $i ) {
			$out .= '<item>';
			$out .= '<g:id>' . self::x( $i['id'] ) . '</g:id>';
			$out .= '<g:title>' . self::x( $i['title'] ) . '</g:title>';
			$out .= '<g:description>' . self::x( $i['description'] ) . '</g:description>';
			$out .= '<g:link>' . self::x( $i['link'] ) . '</g:link>';
			$out .= '<g:image_link>' . self::x( $i['image'] ) . '</g:image_link>';
			foreach ( $i['more'] as $m ) {
				$out .= '<g:additional_image_link>' . self::x( $m ) . '</g:additional_image_link>';
			}
			$out .= '<g:availability>' . $i['availability'] . '</g:availability>';
			$out .= '<g:condition>new</g:condition>';
			$out .= '<g:price>' . $i['price'] . ' ' . self::x( $cur ) . '</g:price>';
			if ( $i['sale'] ) {
				$out .= '<g:sale_price>' . $i['sale'] . ' ' . self::x( $cur ) . '</g:sale_price>';
			}
			$out .= '<g:brand>' . self::x( $i['brand'] ) . '</g:brand>';
			foreach ( array( 'group' => 'item_group_id', 'color' => 'color', 'size' => 'size', 'material' => 'material', 'category' => 'product_type' ) as $k => $tag ) {
				if ( '' !== $i[ $k ] ) {
					$out .= '<g:' . $tag . '>' . self::x( $i[ $k ] ) . '</g:' . $tag . '>';
				}
			}
			$out .= "</item>\n";
		}
		return $out . '</channel></rss>' . "\n";
	}

	/** Endereço público lido pelo Meta. Guardado por 15 minutos para não pesar no site. */
	public static function feed() {
		$xml = get_transient( self::CACHE );
		if ( ! is_string( $xml ) || '' === $xml ) {
			$xml = self::xml();
			set_transient( self::CACHE, $xml, 15 * MINUTE_IN_SECONDS );
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- XML montado e escapado em xml().
		exit;
	}

	/* ------------------------------------------------------------ Pixel do Meta */

	public static function pixel_id() {
		return (string) self::get()['pixel_id'];
	}

	public static function uses_marketing( $on = false ) {
		return $on || '' !== self::pixel_id();
	}

	/** Quem cuida da loja não é medido, para não misturar testes com visitas de clientes. */
	private static function tracks_visitor() {
		return '' !== self::pixel_id() && ! is_admin() && ! current_user_can( 'manage_woocommerce' );
	}

	public static function head_tags() {
		$code = self::get()['domain_code'];
		if ( $code ) {
			echo '<meta name="facebook-domain-verification" content="' . esc_attr( $code ) . '">' . "\n";
		}
	}

	public static function enqueue() {
		if ( ! self::tracks_visitor() ) {
			return;
		}
		wp_enqueue_script( 'lorie-pixel', LORIE_URL . 'assets/js/pixel.js', array(), LORIE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script( 'lorie-pixel', 'LORIE_PIXEL', array(
			'id'     => self::pixel_id(),
			'src'    => apply_filters( 'lorie_pixel_src', 'https://connect.facebook.net/en_US/fbevents.js' ),
			'events' => self::page_events(),
		) );
	}

	/** Eventos da página atual (além do PageView, que vai sempre). */
	public static function page_events() {
		$cur    = get_woocommerce_currency();
		$events = array();
		if ( function_exists( 'is_product' ) && is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p ) {
				$events[] = array(
					'name' => 'ViewContent',
					'data' => array(
						'content_ids'  => array( self::item_id( $p ) ),
						'content_type' => $p->is_type( 'variable' ) ? 'product_group' : 'product',
						'content_name' => $p->get_name(),
						'value'        => (float) wc_get_price_to_display( $p ),
						'currency'     => $cur,
					),
				);
			}
		} elseif ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			global $wp;
			$order = wc_get_order( absint( $wp->query_vars['order-received'] ?? 0 ) );
			$key   = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) ); // phpcs:ignore
			// Compra: pedido pago, ou Pix direto aguardando a conferência da artesã.
			if ( $order && hash_equals( $order->get_order_key(), $key ) && ( $order->is_paid() || ( class_exists( 'Lorie_Pix' ) && Lorie_Pix::awaiting( $order ) ) ) ) {
				$contents = array();
				foreach ( $order->get_items() as $it ) {
					$contents[] = array( 'id' => (string) ( $it->get_variation_id() ? $it->get_variation_id() : $it->get_product_id() ), 'quantity' => (int) $it->get_quantity() );
				}
				$events[] = array(
					'name' => 'Purchase',
					'id'   => 'lorie-order-' . $order->get_id(),
					'once' => 'lorie_px_order_' . $order->get_id(), // recarregar a página não conta a compra de novo
					'data' => array(
						'content_ids'  => wp_list_pluck( $contents, 'id' ),
						'contents'     => $contents,
						'content_type' => 'product',
						'num_items'    => (int) array_sum( wp_list_pluck( $contents, 'quantity' ) ),
						'value'        => (float) $order->get_total(),
						'currency'     => $order->get_currency(),
					),
				);
			}
		} elseif ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) && WC()->cart && ! WC()->cart->is_empty() ) {
			$ids = array();
			$n   = 0;
			foreach ( WC()->cart->get_cart() as $line ) {
				$ids[] = (string) ( ! empty( $line['variation_id'] ) ? $line['variation_id'] : $line['product_id'] );
				$n    += (int) $line['quantity'];
			}
			$events[] = array(
				'name' => 'InitiateCheckout',
				'data' => array( 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => $n, 'value' => (float) WC()->cart->get_total( 'edit' ), 'currency' => $cur ),
			);
		}
		return $events;
	}

	/** Dados do "adicionou ao carrinho", devolvidos junto com a resposta do carrinho do tema. */
	public static function added_data( $response, $product_id, $variation_id, $qty ) {
		if ( ! self::tracks_visitor() ) {
			return $response;
		}
		$p = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( $p ) {
			$response['pixel'] = array(
				'content_ids'  => array( self::item_id( $p ) ),
				'content_type' => 'product',
				'content_name' => $p->get_name(),
				'value'        => (float) wc_get_price_to_display( $p ) * max( 1, (int) $qty ),
				'currency'     => get_woocommerce_currency(),
			);
		}
		return $response;
	}

	/* ------------------------------------------------------------ Página "Links" (link da bio) */

	/** Cria a página uma única vez, quando o tema Lorié (que tem o modelo dela) está ativo. */
	public static function ensure_page() {
		$id = (int) get_option( self::PAGE );
		if ( $id && get_post( $id ) ) {
			return $id;
		}
		if ( ! current_user_can( 'manage_options' ) || ! locate_template( 'page-templates/link-bio.php' ) ) {
			return 0;
		}
		$found = get_posts( array( 'post_type' => 'page', 'name' => 'links', 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'numberposts' => 1 ) );
		$id    = $found ? (int) $found[0]->ID : (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'links', 'post_title' => 'Links' ) );
		if ( $id ) {
			// Página já existente com outro uso não é alterada: só recebe o modelo se estiver sem conteúdo.
			if ( ! $found || '' === trim( (string) $found[0]->post_content ) ) {
				update_post_meta( $id, '_wp_page_template', 'page-templates/link-bio.php' );
			}
			update_option( self::PAGE, $id );
		}
		return $id;
	}

	public static function links_url() {
		$id = (int) get_option( self::PAGE );
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}
}
