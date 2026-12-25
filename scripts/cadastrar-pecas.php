<?php
/**
 * Cadastra peças em lote, com as fotos, a partir de uma lista em JSON.
 *
 * O que faz: envia cada foto para a biblioteca de mídia (uma vez só), cria a peça no mesmo formato da
 * tela Lorié > Produtos (categoria, fotos na ordem, cores com a foto de cada cor) e a deixa como
 * rascunho, a menos que a lista diga outra coisa. Rodar de novo atualiza as mesmas peças, sem duplicar.
 * Nome, preço, descrição e medidas já preenchidos pelo painel NÃO são apagados ao rodar de novo.
 *
 * Como rodar (na raiz do repositório, com o site do Local ligado):
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/cadastrar-pecas.php" "C:/caminho/pecas.json"
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/cadastrar-pecas.php" "C:/caminho/pecas.json" limpar
 * ("limpar" apaga só as peças e fotos que este script criou a partir dessa lista.)
 *
 * Formato da lista:
 *   { "pasta": "C:/caminho/das/fotos",
 *     "pecas": [ { "ref": "clutch-plumas",            identificador fixo da peça (não muda)
 *                  "nome": "Clutch de plumas",
 *                  "categoria": "Bolsas",
 *                  "status": "draft",                  draft (rascunho) ou publish
 *                  "preco": "",                        vazio = sem preço
 *                  "fotos": [ { "arquivo": "a.jpg", "alt": "texto que descreve a foto" } ],
 *                  "cores": [ { "nome": "Preto", "hex": "#1C1A19", "foto": "a.jpg" } ] } ] }
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "Rode pelo WP-CLI do site (veja o comentário no topo do arquivo).\n" );
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$lista_arquivo = $args[0] ?? '';
$limpar        = 'limpar' === ( $args[1] ?? '' );
$lista         = $lista_arquivo && is_readable( $lista_arquivo ) ? json_decode( file_get_contents( $lista_arquivo ), true ) : null;
if ( ! is_array( $lista ) || empty( $lista['pecas'] ) || empty( $lista['pasta'] ) ) {
	fwrite( STDERR, "Lista de peças não encontrada ou inválida: {$lista_arquivo}\n" );
	exit( 1 );
}
$pasta = rtrim( $lista['pasta'], '/\\' ) . '/';

/** Peça já criada por este script para a mesma referência. */
function lorie_lote_peca( $ref ) {
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_lorie_lote_ref', 'meta_value' => $ref ) );
	return $ids ? (int) $ids[0] : 0;
}

/** Envia a foto para a biblioteca (ou reaproveita a que já foi enviada com o mesmo conteúdo). */
function lorie_lote_foto( $caminho, $alt ) {
	if ( ! is_readable( $caminho ) ) {
		return 0;
	}
	$marca = md5_file( $caminho );
	$ja    = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_lorie_lote_foto', 'meta_value' => $marca ) );
	if ( $ja ) {
		update_post_meta( $ja[0], '_wp_attachment_image_alt', $alt );
		return (int) $ja[0];
	}
	$tmp = wp_tempnam( basename( $caminho ) );
	copy( $caminho, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $caminho ), 'tmp_name' => $tmp ), 0, $alt );
	if ( is_wp_error( $id ) ) {
		@unlink( $tmp ); // phpcs:ignore
		echo '  ERRO na foto ', basename( $caminho ), ': ', $id->get_error_message(), "\n";
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	update_post_meta( $id, '_lorie_lote_foto', $marca );
	return (int) $id;
}

if ( $limpar ) {
	$fotos = 0;
	foreach ( $lista['pecas'] as $d ) {
		$id = lorie_lote_peca( $d['ref'] );
		if ( ! $id ) {
			continue;
		}
		$p = wc_get_product( $id );
		foreach ( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) as $img ) {
			if ( $img && get_post_meta( $img, '_lorie_lote_foto', true ) ) {
				wp_delete_attachment( $img, true );
				$fotos++;
			}
		}
		$p->delete( true );
		echo 'Apagada: ', $d['nome'], "\n";
	}
	echo "Fotos apagadas: {$fotos}\n";
	return;
}

Lorie_Colors::ensure_attributes();
$feitas = 0;
foreach ( $lista['pecas'] as $d ) {
	$id     = lorie_lote_peca( $d['ref'] );
	$nova   = ! $id;
	$cores  = array();
	$imagens = array();
	foreach ( $d['fotos'] as $f ) {
		$img = lorie_lote_foto( $pasta . $f['arquivo'], $f['alt'] ?? $d['nome'] );
		if ( $img ) {
			$imagens[ $f['arquivo'] ] = $img;
		}
	}
	$foto_da_cor = array();
	foreach ( $d['cores'] ?? array() as $c ) {
		$termo = get_term_by( 'name', $c['nome'], 'pa_cor' );
		$cid   = $termo ? (int) $termo->term_id : Lorie_Colors::ensure_color( $c['nome'], $c['hex'] ?? '' );
		if ( ! $cid ) {
			continue;
		}
		$cores[] = $cid;
		if ( ! empty( $c['foto'] ) && isset( $imagens[ $c['foto'] ] ) ) {
			$foto_da_cor[ $cid ] = $imagens[ $c['foto'] ];
		}
	}
	$variavel = (bool) $cores;
	$p        = $id ? wc_get_product( $id ) : ( $variavel ? new WC_Product_Variable() : new WC_Product_Simple() );
	if ( $id && $p->get_type() !== ( $variavel ? 'variable' : 'simple' ) ) {
		echo 'PULADA (o tipo da peça mudou no painel): ', $d['nome'], "\n";
		continue;
	}

	$preco = wc_format_decimal( $d['preco'] ?? '', 2 );
	if ( $nova ) {
		// Só na criação: depois disso, o que foi preenchido no painel é que vale.
		$p->set_name( $d['nome'] );
		$p->set_status( 'publish' === ( $d['status'] ?? 'draft' ) ? 'publish' : 'draft' );
		$p->update_meta_data( '_lorie_lote_ref', $d['ref'] );
		$p->update_meta_data( '_lorie_allow_custom', 'yes' );
		$cat = term_exists( $d['categoria'] ?? '', 'product_cat' );
		$p->set_category_ids( $cat ? array( (int) $cat['term_id'] ) : array() );
	} else {
		$preco = $variavel ? $p->get_meta( '_lorie_base_price' ) : $p->get_regular_price();
	}
	$ids = array_values( $imagens );
	$p->set_image_id( $ids[0] ?? 0 );
	$p->set_gallery_image_ids( array_slice( $ids, 1 ) );

	if ( ! $variavel ) {
		if ( $nova ) {
			$p->set_regular_price( $preco );
			$p->set_manage_stock( false );
			$p->set_stock_status( 'instock' );
		}
		$p->save();
	} else {
		$a = new WC_Product_Attribute();
		$a->set_id( wc_attribute_taxonomy_id_by_name( 'pa_cor' ) );
		$a->set_name( 'pa_cor' );
		$a->set_options( $cores );
		$a->set_visible( true );
		$a->set_variation( true );
		$p->set_attributes( array( $a ) );
		$p->set_stock_status( 'instock' );
		$p->set_manage_stock( false );
		if ( $nova ) {
			$p->update_meta_data( '_lorie_base_price', $preco );
			$p->update_meta_data( '_lorie_base_sale', '' );
		}
		$antes = $nova ? array() : array_map( 'intval', wc_get_product_terms( $p->get_id(), 'pa_cor', array( 'fields' => 'ids' ) ) );
		$p->save();
		sort( $antes );
		$agora = $cores;
		sort( $agora );
		if ( $nova || $antes !== $agora ) {
			Lorie_Products_Admin::sync_variations( $p, $cores, array(), $preco, $nova ? '' : $p->get_meta( '_lorie_base_sale' ), null, null, $foto_da_cor );
		} else {
			// Mesmas cores: mexe só na foto de cada cor, para não desfazer preço e estoque postos no painel.
			foreach ( $p->get_children() as $filha ) {
				$v   = wc_get_product( $filha );
				$cor = $v ? get_term_by( 'slug', $v->get_attributes()['pa_cor'] ?? '', 'pa_cor' ) : null;
				if ( $cor && isset( $foto_da_cor[ $cor->term_id ] ) ) {
					$v->set_image_id( $foto_da_cor[ $cor->term_id ] );
					$v->save();
				}
			}
		}
	}
	$feitas++;
	printf( "%s  #%d  %s  [%s]  fotos: %d  cores: %d\n", $nova ? 'Criada    ' : 'Atualizada', $p->get_id(), $p->get_name(), $p->get_status(), count( $ids ), count( $cores ) );
}
echo "Peças tratadas: {$feitas}\n";
