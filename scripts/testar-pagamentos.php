<?php
/**
 * Teste automático dos pagamentos (Pix direto e Mercado Pago) no site de testes do Local.
 *
 * O que faz: cria um produto e pedidos de teste, exercita as regras de pagamento e apaga tudo no fim.
 * O Mercado Pago é SIMULADO aqui dentro (nenhuma chamada sai para a internet, nada é cobrado e
 * nenhuma credencial verdadeira é usada). As configurações de pagamento do site são guardadas no
 * começo e devolvidas no fim, mesmo se um teste falhar.
 *
 * Como rodar (Git Bash, na pasta do repositório, com o site ligado no Local):
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/testar-pagamentos.php"
 *
 * Resultado: uma linha por verificação (OK / FALHOU) e o total no fim.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Lorie_MercadoPago' ) ) {
	echo "Rode pelo WP-CLI, com o plugin Lorié ativo.\n";
	return;
}

// O WP-CLI roda este arquivo dentro de uma função: as variáveis partilhadas precisam ser globais.
global $T, $MP;
$T = (object) array( 'ok' => 0, 'fail' => 0, 'orders' => array() );
function t_ok( $cond, $label ) {
	global $T;
	$cond ? $T->ok++ : $T->fail++;
	echo ( $cond ? '  OK      ' : '  FALHOU  ' ) . $label . "\n";
	return (bool) $cond;
}
function t_title( $t ) {
	echo "\n== {$t}\n";
}

/* ------------------------------------------------------------ Mercado Pago de mentira */

const T_TOKEN = 'APP_USR-token-de-mentira-para-teste';
$MP           = (object) array( 'orders' => array(), 'calls' => array(), 'keys' => array(), 'refund' => 'sync', 'down' => false, 'n' => 0 );

function t_json( $code, $data ) {
	return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	global $MP;
	$base = 'https://api.mercadopago.com';
	if ( 0 !== strpos( $url, $base ) ) {
		return new WP_Error( 'teste', 'Chamada externa bloqueada no teste: ' . $url );
	}
	$path   = substr( $url, strlen( $base ) );
	$method = $args['method'];
	$body   = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
	$key    = $args['headers']['X-Idempotency-Key'] ?? '';
	$MP->calls[] = array( 'm' => $method, 'p' => $path, 'b' => $body, 'k' => $key );
	if ( $MP->down ) {
		return new WP_Error( 'http', 'sem conexão' );
	}
	if ( 'Bearer ' . T_TOKEN !== ( $args['headers']['Authorization'] ?? '' ) ) {
		return t_json( 401, array( 'message' => 'invalid access token' ) );
	}
	if ( 'GET' === $method && '/users/me' === $path ) {
		return t_json( 200, array( 'id' => 1, 'nickname' => 'TESTUSER123' ) );
	}
	if ( 'GET' === $method && '/v1/payment_methods' === $path ) {
		$m = fn( $id, $type ) => array( 'id' => $id, 'payment_type_id' => $type, 'status' => 'active' );
		return t_json( 200, array( $m( 'pix', 'bank_transfer' ), $m( 'visa', 'credit_card' ), $m( 'master', 'credit_card' ), $m( 'debelo', 'debit_card' ), $m( 'bolbradesco', 'ticket' ), $m( 'account_money', 'account_money' ), $m( 'paypal', 'digital_wallet' ), $m( 'consumer_credits', 'digital_currency' ) ) );
	}
	if ( 'POST' === $method && '/v1/orders' === $path ) {
		if ( '' === $key ) {
			return t_json( 400, array( 'errors' => array( array( 'code' => 'empty_required_header', 'message' => 'X-Idempotency-Key ausente' ) ) ) );
		}
		if ( isset( $MP->keys[ $key ] ) ) {
			return t_json( 201, $MP->orders[ $MP->keys[ $key ] ] );
		}
		$sum = 0;
		foreach ( (array) ( $body['items'] ?? array() ) as $it ) {
			$sum += (int) round( (float) $it['unit_price'] * 100 ) * (int) $it['quantity'];
		}
		if ( ! is_string( $body['total_amount'] ?? null ) || $sum !== (int) round( (float) $body['total_amount'] * 100 ) || 'online' !== ( $body['type'] ?? '' ) || 'manual' !== ( $body['processing_mode'] ?? '' ) || empty( $body['payer']['email'] ) ) {
			return t_json( 400, array( 'errors' => array( array( 'code' => 'order_items_total_amount_mismatch', 'message' => 'corpo inválido' ) ) ) );
		}
		$id                = 'ORDTST' . strtoupper( substr( md5( $key ), 0, 20 ) ) . ( ++$MP->n );
		$MP->keys[ $key ]  = $id;
		$MP->orders[ $id ] = array(
			'id' => $id, 'type' => 'online', 'processing_mode' => 'manual', 'status' => 'created', 'status_detail' => 'created',
			'external_reference' => $body['external_reference'], 'total_amount' => $body['total_amount'], 'total_paid_amount' => '0.00',
			'currency' => 'BRL', 'checkout_url' => 'https://www.mercadopago.com.br/checkout/v1/redirect?order_id=' . $id,
			'config' => $body['config'] ?? array(), 'items' => $body['items'],
		);
		return t_json( 201, $MP->orders[ $id ] );
	}
	if ( preg_match( '#^/v1/orders/([A-Za-z0-9]+)(/cancel|/refund)?$#', $path, $m ) ) {
		$id = $m[1];
		if ( ! isset( $MP->orders[ $id ] ) ) {
			return t_json( 404, array( 'errors' => array( array( 'code' => 'order_not_found', 'message' => 'order não encontrada' ) ) ) );
		}
		$act = $m[2] ?? '';
		if ( 'GET' === $method && '' === $act ) {
			return t_json( 200, $MP->orders[ $id ] );
		}
		if ( 'POST' === $method && '/cancel' === $act ) {
			$MP->orders[ $id ]['status']        = 'canceled';
			$MP->orders[ $id ]['status_detail'] = 'canceled';
			return t_json( 200, $MP->orders[ $id ] );
		}
		if ( 'POST' === $method && '/refund' === $act ) {
			if ( '' === $key ) {
				return t_json( 400, array( 'errors' => array( array( 'code' => 'empty_required_header', 'message' => 'X-Idempotency-Key ausente' ) ) ) );
			}
			if ( 'error' === $MP->refund ) {
				return t_json( 400, array( 'errors' => array( array( 'code' => 'insufficient_balance', 'message' => 'saldo insuficiente na conta' ) ) ) );
			}
			if ( 'sync' === $MP->refund ) {
				$MP->orders[ $id ]['status']        = 'refunded';
				$MP->orders[ $id ]['status_detail'] = 'refunded';
			}
			return t_json( 201, array( 'id' => $id, 'status' => $MP->orders[ $id ]['status'], 'status_detail' => $MP->orders[ $id ]['status_detail'] ) );
		}
	}
	return t_json( 404, array( 'message' => 'rota desconhecida no teste' ) );
}, 10, 3 );

/** A "cliente" paga a order no Mercado Pago de mentira. */
function t_pay( $mp_id, $type = 'credit_card', $installments = 1, $amount = null ) {
	global $MP;
	$o                      = &$MP->orders[ $mp_id ];
	$amount                 = null === $amount ? $o['total_amount'] : $amount;
	$o['status']            = 'processed';
	$o['status_detail']     = 'accredited';
	$o['total_paid_amount'] = $amount;
	$o['transactions']      = array( 'payments' => array( array( 'id' => 'PAY' . substr( $mp_id, 3 ), 'amount' => $amount, 'paid_amount' => $amount, 'status' => 'processed', 'payment_method' => array( 'id' => 'credit_card' === $type ? 'visa' : 'pix', 'type' => $type, 'installments' => $installments ) ) ) );
}
function t_calls( $method, $suffix ) {
	global $MP;
	return array_values( array_filter( $MP->calls, fn( $c ) => $c['m'] === $method && substr( $c['p'], -strlen( $suffix ) ) === $suffix ) );
}

/* ------------------------------------------------------------ Apoio */

add_filter( 'pre_wp_mail', '__return_true' ); // nenhum e-mail de verdade durante o teste

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins ? $admins[0]->ID : 0 );

$backup = array();
foreach ( array( Lorie_Payments::OPTION, Lorie_Payments::LOG, Lorie_MercadoPago::CRED, 'woocommerce_lorie_test_settings' ) as $opt ) {
	$backup[ $opt ] = get_option( $opt, null );
}
delete_transient( 'lorie_mp_types' );

/** Envia o formulário de Lorié › Pagamentos e devolve o endereço para onde a tela iria. */
function t_save( $fields ) {
	$_POST                = $fields;
	$_POST['_wpnonce']    = wp_create_nonce( 'lorie_save_payments' );
	$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
	$stop                 = function ( $location ) {
		throw new Exception( $location );
	};
	add_filter( 'wp_redirect', $stop, 0 ); // antes do aviso do próprio WP-CLI
	try {
		Lorie_Payments::save();
		$to = '(sem redirecionamento)';
	} catch ( Exception $e ) {
		$to = $e->getMessage();
	}
	remove_filter( 'wp_redirect', $stop, 0 );
	$_POST = array();
	return $to;
}
/** Chama um botão do painel (AJAX) e devolve a resposta. */
function t_ajax( $callback, $fields ) {
	$_POST             = $fields;
	$_REQUEST['nonce'] = wp_create_nonce( 'lorie_admin' );
	$_POST['nonce']    = $_REQUEST['nonce'];
	add_filter( 'wp_doing_ajax', '__return_true' );
	$die = fn() => function () {
		throw new Exception( 'fim' );
	};
	add_filter( 'wp_die_ajax_handler', $die );
	ob_start();
	try {
		call_user_func( $callback );
	} catch ( Exception $e ) { // phpcs:ignore
	}
	$out = ob_get_clean();
	remove_filter( 'wp_die_ajax_handler', $die );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST = array();
	return json_decode( $out, true );
}
function t_order( $product, $qty, $method ) {
	global $T;
	$o = wc_create_order();
	$o->add_product( $product, $qty );
	$o->set_address( array( 'first_name' => 'Cliente', 'last_name' => 'de Teste', 'email' => 'cliente.teste@example.com', 'phone' => '11999990000', 'address_1' => 'Rua Um, 1', 'city' => 'São Paulo', 'state' => 'SP', 'postcode' => '01001-000', 'country' => 'BR' ), 'billing' );
	$ship = new WC_Order_Item_Shipping();
	$ship->set_method_title( 'Correios' );
	$ship->set_total( '18.37' );
	$o->add_item( $ship );
	$o->calculate_totals();
	$o->set_payment_method( $method );
	$o->save();
	$T->orders[] = $o->get_id();
	return $o;
}
function t_gateway( $id ) {
	$all = WC()->payment_gateways()->payment_gateways();
	return $all[ $id ] ?? null;
}
function t_history( $order_id, $needle ) {
	$h = wc_get_order( $order_id )->get_meta( '_lorie_history' );
	return count( array_filter( is_array( $h ) ? $h : array(), fn( $r ) => false !== strpos( (string) ( $r['msg'] ?? ( $r['message'] ?? wp_json_encode( $r ) ) ), $needle ) ) );
}
/** Lê o "copia e cola" campo a campo (id + tamanho + valor). */
function t_tlv( $code ) {
	$out = array();
	for ( $i = 0; $i < strlen( $code ); ) {
		$id         = substr( $code, $i, 2 );
		$len        = (int) substr( $code, $i + 2, 2 );
		$out[ $id ] = substr( $code, $i + 4, $len );
		$i         += 4 + $len;
	}
	return $out;
}

$product = new WC_Product_Simple();
$product->set_name( 'Peça de teste de pagamento' );
$product->set_status( 'private' );
$product->set_regular_price( '100.00' );
$product->set_manage_stock( true );
$product->set_stock_quantity( 5 );
$product->save();
// O formulário sempre envia todos os campos; caixa desmarcada = campo ausente.
$base = array( 'test_mode' => 1, 'test_code' => 'COMPREAQUI', 'show_hint' => 1, 'max_installments' => 3, 'pix_enabled' => 1, 'credit_card_enabled' => 1, 'pix_key_type' => 'cpf' );
$pix  = array( 'pix_direct_enabled' => 1, 'pix_key' => '529.982.247-25', 'pix_name' => 'Maria Artesã', 'pix_city' => 'Curitiba' );
$all  = array_merge( $base, $pix, array( 'mp_enabled' => 1 ) );

try {
	/* ============================================================ Pix: código copia e cola */
	t_title( 'Pix direto: código copia e cola' );
	t_ok( '1D3D' === Lorie_Pix::crc16( '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***6304' ), 'CRC confere com o exemplo do manual do Banco Central (1D3D)' );
	$code = Lorie_Pix::payload( '52998224725', 'Lúcia Conceição & Filhas Ateliê de Crochê', 'São José dos Campos', 118.37, 'LORIE123' );
	$tlv  = t_tlv( $code );
	t_ok( '01' === $tlv['00'] && 'BR' === $tlv['58'] && '986' === $tlv['53'] && '118.37' === $tlv['54'], 'campos fixos, moeda e valor (118.37)' );
	t_ok( 'br.gov.bcb.pix' === t_tlv( $tlv['26'] )['00'] && '52998224725' === t_tlv( $tlv['26'] )['01'], 'chave dentro do campo 26' );
	t_ok( 'LUCIA CONCEICAO FILHAS AT' === $tlv['59'] && 'SAO JOSE DOS CA' === $tlv['60'], 'nome (25) e cidade (15) sem acentos: ' . $tlv['59'] . ' / ' . $tlv['60'] );
	t_ok( 'LORIE123' === t_tlv( $tlv['62'] )['05'], 'identificador do pedido (LORIE123)' );
	t_ok( substr( $code, -4 ) === Lorie_Pix::crc16( substr( $code, 0, -4 ) ), 'CRC do código gerado confere' );
	t_ok( '52998224725' === Lorie_Pix::normalize_key( 'cpf', '529.982.247-25' ) && '' === Lorie_Pix::normalize_key( 'cpf', '111.111.111-11' ), 'CPF válido aceito, CPF inválido recusado' );
	t_ok( '+5511999990000' === Lorie_Pix::normalize_key( 'phone', '(11) 99999-0000' ) && '+5511999990000' === Lorie_Pix::normalize_key( 'phone', '+55 11 99999-0000' ), 'celular vira +55…' );
	t_ok( 'loja@example.com' === Lorie_Pix::normalize_key( 'email', ' Loja@Example.com ' ) && '' === Lorie_Pix::normalize_key( 'random', 'abc' ), 'e-mail em minúsculas; chave aleatória inválida recusada' );

	/* ============================================================ Tela de configurações */
	t_title( 'Lorié › Pagamentos: salvar' );
	update_option( Lorie_Payments::OPTION, array( 'test_mode' => true ) );
	delete_option( Lorie_MercadoPago::CRED );
	delete_option( Lorie_Payments::LOG );

	$to = t_save( array( 'test_code' => 'X' ) );
	t_ok( false !== strpos( $to, 'lorie_msg=none' ) && Lorie_Payments::get()['test_mode'], 'desligar tudo é recusado e nada muda' );

	$to = t_save( array_merge( $base, array( 'pix_direct_enabled' => 1, 'pix_key' => '111.111.111-11', 'pix_name' => 'Maria' ) ) );
	t_ok( false !== strpos( $to, 'pixkey' ) && ! Lorie_Payments::get()['pix_direct_enabled'], 'Pix direto com chave inválida fica desligado e avisa' );

	$to = t_save( array( 'pix_direct_enabled' => 1, 'pix_key_type' => 'cpf', 'pix_key' => '111', 'pix_name' => 'Maria', 'max_installments' => 3 ) );
	t_ok( false !== strpos( $to, 'lorie_msg=none' ), 'só Pix direto com chave inválida = nenhuma forma de pagamento: recusado' );

	$to = t_save( array_merge( $base, $pix ) );
	t_ok( false !== strpos( $to, 'lorie_msg=saved' ) && Lorie_Pix::is_ready(), 'Pix direto com chave válida fica ativo' );
	t_ok( in_array( 'pix_direct', Lorie_Payments::active_methods(), true ) && t_gateway( 'lorie_pix' ) && t_gateway( 'lorie_pix' )->is_available(), 'forma de pagamento "Pix direto" disponível no checkout' );

	$to = t_save( array_merge( $all, array( 'mp_access_token' => 'APP_USR-errado' ) ) );
	t_ok( false !== strpos( $to, 'mptoken' ) && ! Lorie_MercadoPago::has_credentials(), 'Access Token recusado pelo Mercado Pago não é salvo' );

	$to = t_save( array( 'mp_enabled' => 1, 'mp_access_token' => T_TOKEN, 'max_installments' => 3, 'test_mode' => 1 ) );
	t_ok( false !== strpos( $to, 'lorie_msg=mpnone' ), 'Mercado Pago sem Pix e sem cartão é recusado' );

	$to = t_save( array_merge( $all, array( 'mp_access_token' => T_TOKEN, 'mp_webhook_secret' => 'segredo-de-teste' ) ) );
	t_ok( false !== strpos( $to, 'lorie_msg=saved' ) && Lorie_MercadoPago::is_ready() && 'TESTUSER123' === Lorie_MercadoPago::account(), 'Mercado Pago conectado (conta TESTUSER123) e ativo' );
	$log = wp_json_encode( get_option( Lorie_Payments::LOG ), JSON_UNESCAPED_UNICODE );
	t_ok( false === strpos( $log, T_TOKEN ) && false === strpos( $log, 'segredo-de-teste' ) && false !== strpos( $log, 'Credenciais do Mercado Pago' ), 'histórico registra a troca de credenciais sem mostrar os segredos' );
	t_ok( false !== strpos( $log, 'Pix direto: desativado → ativado' ) || false !== strpos( $log, 'Pix direto: ativado' ), 'histórico registra quem ligou/desligou cada meio' );

	$to = t_save( $all );
	t_ok( Lorie_MercadoPago::has_credentials() && Lorie_MercadoPago::is_ready(), 'salvar com os campos de credencial em branco mantém as credenciais' );

	ob_start();
	Lorie_Admin::page_payments();
	$html = ob_get_clean();
	t_ok( false === strpos( $html, T_TOKEN ) && false === strpos( $html, 'segredo-de-teste' ), 'a tela não devolve o Access Token nem a assinatura para o navegador' );
	t_ok( false !== strpos( $html, 'wc-api/lorie_mp' ) && false !== strpos( $html, 'TESTUSER123' ), 'a tela mostra o endereço dos avisos e a conta conectada' );

	ob_start();
	Lorie_Payments::test_hint();
	t_ok( '' === ob_get_clean(), 'dica do código de teste some do carrinho quando há pagamento de verdade ligado' );

	/* ============================================================ Pix direto: pedido completo */
	t_title( 'Pix direto: do pedido à confirmação' );
	$o   = t_order( $product, 2, 'lorie_pix' );
	$res = t_gateway( 'lorie_pix' )->process_payment( $o->get_id() );
	$o   = wc_get_order( $o->get_id() );
	t_ok( 'success' === $res['result'] && $o->has_status( 'on-hold' ) && ! $o->is_paid(), 'pedido fica "aguardando" e NÃO pago' );
	$tlv = t_tlv( $o->get_meta( '_lorie_pix_code' ) );
	t_ok( '218.37' === $tlv['54'] && 'LORIE' . $o->get_id() === t_tlv( $tlv['62'] )['05'] && 'MARIA ARTESA' === $tlv['59'], 'código do pedido com o total (218.37), o número do pedido e o nome' );
	t_ok( 3 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), 'peças reservadas no estoque (5 → 3)' );
	t_gateway( 'lorie_pix' )->process_payment( $o->get_id() );
	t_ok( 1 === t_history( $o->get_id(), 'Pedido criado com Pix direto' ), 'reenviar o formulário não repete nada' );
	ob_start();
	Lorie_Pix::thankyou( $o->get_id() );
	$html = ob_get_clean();
	t_ok( false !== strpos( $html, 'data-lorie-pix="' . esc_attr( $o->get_meta( '_lorie_pix_code' ) ) . '"' ) && false !== strpos( $html, '529.982.247-25' ), 'página do pedido mostra QR Code, copia e cola e a chave' );
	ob_start();
	Lorie_Orders::thankyou_whatsapp( $o->get_id() );
	t_ok( '' === ob_get_clean(), 'mensagem "obrigada pela compra" só depois do pagamento' );
	t_ok( in_array( $o->get_id(), array_map( fn( $x ) => $x->get_id(), Lorie_Pix::awaiting_orders() ), true ), 'pedido aparece em "Aguardando Pix" no painel' );
	ob_start();
	Lorie_Board::awaiting_pix();
	$html = ob_get_clean();
	t_ok( false !== strpos( $html, 'data-order="' . $o->get_id() . '"' ) && false !== strpos( $html, 'Recebi o Pix' ), 'painel mostra os botões do pedido' );

	$r = t_ajax( array( 'Lorie_Pix', 'ajax_action' ), array( 'order_id' => $o->get_id(), 'do' => 'confirm' ) );
	$o = wc_get_order( $o->get_id() );
	t_ok( ! empty( $r['success'] ) && $o->is_paid() && 'approved' === lorie_pay_status( $o ), '"Recebi o Pix" marca o pedido como pago (' . $o->get_status() . ')' );
	$r = t_ajax( array( 'Lorie_Pix', 'ajax_action' ), array( 'order_id' => $o->get_id(), 'do' => 'cancel' ) );
	$o = wc_get_order( $o->get_id() );
	t_ok( ! empty( $r['success'] ) && $o->is_paid() && 1 === t_history( $o->get_id(), 'Pix direto conferido' ), 'segundo clique não cancela nem confirma de novo' );
	ob_start();
	Lorie_Pix::thankyou( $o->get_id() );
	t_ok( '' === ob_get_clean(), 'depois de pago, o quadro do Pix some da página do pedido' );
	$msg = Lorie_Refunds::refund( $o->get_id(), 'teste', true );
	$o   = wc_get_order( $o->get_id() );
	t_ok( ! is_wp_error( $msg ) && 'refunded' === lorie_pay_status( $o ) && 1 === t_history( $o->get_id(), 'devolução é feita pela artesã' ), 'reembolso de Pix direto: registrado, com aviso de devolução manual' );

	$o2 = t_order( $product, 1, 'lorie_pix' );
	t_gateway( 'lorie_pix' )->process_payment( $o2->get_id() );
	$before = (int) wc_get_product( $product->get_id() )->get_stock_quantity();
	$r      = t_ajax( array( 'Lorie_Pix', 'ajax_action' ), array( 'order_id' => $o2->get_id(), 'do' => 'cancel' ) );
	$o2     = wc_get_order( $o2->get_id() );
	t_ok( ! empty( $r['success'] ) && $o2->has_status( 'cancelled' ) && $before + 1 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), '"Não recebi" cancela e devolve a peça ao estoque' );
	wp_set_current_user( 0 );
	$r = t_ajax( array( 'Lorie_Pix', 'ajax_action' ), array( 'order_id' => $o2->get_id(), 'do' => 'confirm' ) );
	t_ok( empty( $r['success'] ), 'quem não é da loja não consegue confirmar um Pix' );
	wp_set_current_user( $admins ? $admins[0]->ID : 0 );

	/* ============================================================ Mercado Pago: criar checkout */
	t_title( 'Mercado Pago: abrir o checkout' );
	$gw = t_gateway( 'lorie_mercadopago' );
	t_ok( $gw && $gw->is_available() && 'Pix ou cartão de crédito' === $gw->get_title(), 'forma de pagamento disponível: "' . ( $gw ? $gw->get_title() : '' ) . '"' );
	$o          = t_order( $product, 2, 'lorie_mercadopago' );
	$MP->calls  = array();
	$res        = $gw->process_payment( $o->get_id() );
	$o          = wc_get_order( $o->get_id() );
	$post       = t_calls( 'POST', '/v1/orders' );
	$body       = $post ? $post[0]['b'] : array();
	$mp_id      = $o->get_meta( '_lorie_mp_order_id' );
	t_ok( 'success' === $res['result'] && 0 === strpos( $res['redirect'], 'https://www.mercadopago.com.br/checkout/' ) && $o->has_status( 'pending' ), 'cliente é levada ao Mercado Pago; pedido continua "aguardando pagamento"' );
	t_ok( 1 === count( $post ) && '' !== $post[0]['k'] && '218.37' === $body['total_amount'] && 'lorie-' . $o->get_id() === $body['external_reference'], 'checkout criado com o total (218.37), a referência do pedido e chave de idempotência' );
	t_ok( 2 === count( $body['items'] ) && 'Frete' === $body['items'][1]['title'] && '18.37' === $body['items'][1]['unit_price'], 'itens + frete somam o total' );
	$na = $body['config']['payment_method']['not_allowed_types'];
	t_ok( ! in_array( 'bank_transfer', $na, true ) && ! in_array( 'credit_card', $na, true ) && ! array_diff( array( 'ticket', 'debit_card', 'account_money', 'wallet', 'digital_currency', 'prepaid_card' ), $na ) && ! in_array( 'digital_wallet', $na, true ), 'Pix e crédito liberados; boleto, débito, saldo, carteiras e crédito sem cartão excluídos' );
	t_ok( 3 === $body['config']['payment_method']['max_installments'] && 'approved' === $body['config']['online']['auto_return'] && false !== strpos( $body['config']['online']['success_url'], 'lorie_mp=ok' ), 'máximo de 3 parcelas e endereços de retorno' );
	t_ok( false === strpos( wp_json_encode( $body ), T_TOKEN ), 'o Access Token não vai dentro do corpo do checkout' );

	$MP->calls = array();
	$res2      = $gw->process_payment( $o->get_id() );
	t_ok( $res2['redirect'] === $res['redirect'] && ! t_calls( 'POST', '/v1/orders' ), 'clicar de novo reaproveita o mesmo checkout' );

	t_save( array_diff_key( $all, array( 'credit_card_enabled' => 1 ) ) );
	$MP->calls = array();
	$gw        = t_gateway( 'lorie_mercadopago' );
	$res3      = ( new Lorie_Gateway_MercadoPago() )->process_payment( $o->get_id() );
	$post      = t_calls( 'POST', '/v1/orders' );
	$o         = wc_get_order( $o->get_id() );
	t_ok( 1 === count( $post ) && in_array( 'credit_card', $post[0]['b']['config']['payment_method']['not_allowed_types'], true ) && ! isset( $post[0]['b']['config']['payment_method']['max_installments'] ), 'artesã desligou o cartão: o novo checkout já sai sem cartão' );
	t_ok( 'canceled' === $MP->orders[ $mp_id ]['status'] && $mp_id !== $o->get_meta( '_lorie_mp_order_id' ) && 'Pix' === ( new Lorie_Gateway_MercadoPago() )->get_title(), 'checkout antigo (com as regras velhas) foi cancelado' );
	t_save( array_merge( $all, array( 'max_installments' => 6 ) ) );
	t_ok( 6 === Lorie_MercadoPago::payment_method_config()['max_installments'], 'mudar as parcelas vale para o próximo checkout' );

	$MP->down = true;
	$o4       = t_order( $product, 1, 'lorie_mercadopago' );
	wc_clear_notices();
	$res4     = ( new Lorie_Gateway_MercadoPago() )->process_payment( $o4->get_id() );
	$MP->down = false;
	t_ok( 'failure' === $res4['result'] && wc_get_order( $o4->get_id() )->has_status( 'pending' ), 'Mercado Pago fora do ar: a cliente vê um aviso e o pedido não é marcado como pago' );
	if ( function_exists( 'wc_clear_notices' ) && WC()->session ) {
		wc_clear_notices();
	}

	/* ============================================================ Mercado Pago: confirmação */
	t_title( 'Mercado Pago: confirmação do pagamento' );
	$mp_id = $o->get_meta( '_lorie_mp_order_id' );
	$sec   = 'segredo-de-teste';
	$sig   = fn( $id, $rid, $ts ) => 'ts=' . $ts . ',v1=' . hash_hmac( 'sha256', 'id:' . strtolower( $id ) . ';request-id:' . $rid . ';ts:' . $ts . ';', $sec );
	t_ok( Lorie_MercadoPago::valid_signature( $sig( $mp_id, 'req-1', '1742505638683' ), 'req-1', $mp_id, $sec ), 'assinatura correta é aceita (id em minúsculas no cálculo)' );
	t_ok( ! Lorie_MercadoPago::valid_signature( $sig( $mp_id, 'req-1', '1742505638683' ), 'req-2', $mp_id, $sec ) && ! Lorie_MercadoPago::valid_signature( 'ts=1,v1=abc', 'req-1', $mp_id, $sec ) && ! Lorie_MercadoPago::valid_signature( '', '', $mp_id, $sec ), 'assinatura errada, de outro pedido ou ausente é recusada' );

	$r = Lorie_MercadoPago::handle_webhook( array( 'data_id' => $mp_id, 'type' => 'order' ), array( 'data' => array( 'status' => 'processed' ) ), 'ts=1,v1=falsa', 'req-9' );
	t_ok( 401 === $r[0] && ! wc_get_order( $o->get_id() )->is_paid(), 'aviso com assinatura falsa: recusado (401) e nada muda' );

	$r = Lorie_MercadoPago::handle_webhook( array( 'data_id' => $mp_id, 'type' => 'order' ), array( 'action' => 'order.processed', 'data' => array( 'id' => $mp_id, 'status' => 'processed', 'total_paid_amount' => '218.37' ) ), $sig( $mp_id, 'req-2', '1700000000' ), 'req-2' );
	t_ok( 200 === $r[0] && ! wc_get_order( $o->get_id() )->is_paid(), 'aviso "pago" autêntico, mas o Mercado Pago diz que NÃO foi pago: pedido continua sem pagamento' );

	t_pay( $mp_id, 'bank_transfer', 1, '100.00' );
	Lorie_MercadoPago::handle_webhook( array( 'data_id' => $mp_id, 'type' => 'order' ), array(), $sig( $mp_id, 'req-3', '1700000001' ), 'req-3' );
	$o = wc_get_order( $o->get_id() );
	t_ok( ! $o->is_paid() && $o->has_status( 'on-hold' ) && 1 === t_history( $o->get_id(), 'diferente do total' ), 'valor pago menor que o total: não vira pago e fica um alerta para a artesã' );

	t_pay( $mp_id, 'bank_transfer', 1 );
	$r = Lorie_MercadoPago::handle_webhook( array( 'data_id' => $mp_id, 'type' => 'order' ), array(), $sig( $mp_id, 'req-4', '1700000002' ), 'req-4' );
	$o = wc_get_order( $o->get_id() );
	t_ok( 200 === $r[0] && $o->is_paid() && 'approved' === lorie_pay_status( $o ) && 'Pix' === $o->get_meta( '_lorie_payment_label' ) && $mp_id === $o->get_transaction_id(), 'pagamento conferido na API: pedido pago por Pix (' . $o->get_status() . ')' );
	Lorie_MercadoPago::handle_webhook( array( 'data_id' => $mp_id, 'type' => 'order' ), array(), $sig( $mp_id, 'req-5', '1700000003' ), 'req-5' );
	Lorie_MercadoPago::sync( wc_get_order( $o->get_id() ), 'teste' );
	t_ok( 1 === t_history( $o->get_id(), 'Pagamento confirmado pelo Mercado Pago' ), 'aviso repetido + retorno da cliente não confirmam duas vezes' );
	ob_start();
	Lorie_MercadoPago::thankyou( $o->get_id() );
	t_ok( '' === ob_get_clean(), 'pedido pago não mostra aviso de "aguardando pagamento"' );

	$r = Lorie_MercadoPago::handle_webhook( array( 'data_id' => 'ORDINEXISTENTE1', 'type' => 'order' ), array(), $sig( 'ORDINEXISTENTE1', 'r', '1' ), 'r' );
	t_ok( 200 === $r[0], 'aviso de uma order desconhecida é ignorado sem erro' );
	$r = Lorie_MercadoPago::handle_webhook( array( 'data_id' => '123', 'type' => 'payment' ), array(), $sig( '123', 'r', '1' ), 'r' );
	t_ok( 200 === $r[0] && 'ignorado' === $r[1], 'aviso de outro tipo é ignorado' );

	// Cartão em 3x, confirmado pelo retorno da cliente (sem aviso), e referência trocada.
	t_save( $all );
	$o5 = t_order( $product, 1, 'lorie_mercadopago' );
	( new Lorie_Gateway_MercadoPago() )->process_payment( $o5->get_id() );
	$o5  = wc_get_order( $o5->get_id() );
	$id5 = $o5->get_meta( '_lorie_mp_order_id' );
	ob_start();
	Lorie_MercadoPago::thankyou( $o5->get_id() );
	$html = ob_get_clean();
	t_ok( false !== strpos( $html, 'Pagamento ainda não concluído' ) && false !== strpos( $html, 'Pagar agora' ), 'página do pedido sem pagamento avisa e oferece "Pagar agora"' );
	t_pay( $id5, 'credit_card', 3 );
	$MP->orders[ $id5 ]['external_reference'] = 'lorie-999999';
	Lorie_MercadoPago::sync( $o5, 'teste' );
	t_ok( ! wc_get_order( $o5->get_id() )->is_paid(), 'order de outro pedido (referência não confere) não paga este' );
	$MP->orders[ $id5 ]['external_reference'] = 'lorie-' . $o5->get_id();
	Lorie_MercadoPago::sync( $o5, 'retorno da cliente' );
	$o5 = wc_get_order( $o5->get_id() );
	t_ok( $o5->is_paid() && 'Cartão de crédito em 3x' === $o5->get_meta( '_lorie_payment_label' ), 'retorno da cliente confirma pela API: "' . $o5->get_meta( '_lorie_payment_label' ) . '"' );

	/* ============================================================ Mercado Pago: reembolso */
	t_title( 'Mercado Pago: reembolso pelo painel' );
	$msg = Lorie_Refunds::refund( $o5->get_id(), 'teste', false );
	t_ok( is_wp_error( $msg ) && ! t_calls( 'POST', '/refund' ), 'sem a confirmação explícita nada é enviado' );

	$MP->refund = 'error';
	$msg        = Lorie_Refunds::refund( $o5->get_id(), 'teste', true );
	$o5         = wc_get_order( $o5->get_id() );
	t_ok( is_wp_error( $msg ) && 'refund_failed' === lorie_pay_status( $o5 ) && 0.0 === (float) $o5->get_total_refunded(), 'Mercado Pago recusa (saldo): fica "reembolso falhou", sem registrar devolução' );

	$MP->refund = 'async';
	$MP->calls  = array();
	$msg        = Lorie_Refunds::refund( $o5->get_id(), 'teste', true );
	$o5         = wc_get_order( $o5->get_id() );
	$calls      = t_calls( 'POST', '/refund' );
	t_ok( ! is_wp_error( $msg ) && 1 === count( $calls ) && '' !== $calls[0]['k'] && null === $calls[0]['b'] && 'refunding' === lorie_pay_status( $o5 ), 'nova tentativa enviada (total, com chave de idempotência): fica "em processamento" até o Mercado Pago confirmar' );
	$msg = Lorie_Refunds::refund( $o5->get_id(), 'teste', true );
	t_ok( is_wp_error( $msg ) && 1 === count( t_calls( 'POST', '/refund' ) ), 'segundo clique não gera outro reembolso' );
	$MP->orders[ $id5 ]['status']        = 'refunded';
	$MP->orders[ $id5 ]['status_detail'] = 'refunded';
	Lorie_MercadoPago::handle_webhook( array( 'data_id' => $id5, 'type' => 'order' ), array(), $sig( $id5, 'req-7', '1700000004' ), 'req-7' );
	$o5 = wc_get_order( $o5->get_id() );
	t_ok( 'refunded' === lorie_pay_status( $o5 ) && 1 === t_history( $o5->get_id(), 'Reembolso confirmado pelo Mercado Pago' ), 'só vira "reembolsado" quando o Mercado Pago confirma' );

	$MP->refund = 'sync';
	$msg        = Lorie_Refunds::refund( $o->get_id(), 'teste', true );
	$o          = wc_get_order( $o->get_id() );
	t_ok( ! is_wp_error( $msg ) && 'refunded' === lorie_pay_status( $o ) && abs( (float) $o->get_total_refunded() - 218.37 ) < 0.001, 'reembolso confirmado na hora pelo Mercado Pago: "reembolsado"' );

	/* ============================================================ Cancelamento */
	t_title( 'Mercado Pago: pedido cancelado' );
	$o6 = t_order( $product, 1, 'lorie_mercadopago' );
	( new Lorie_Gateway_MercadoPago() )->process_payment( $o6->get_id() );
	$o6  = wc_get_order( $o6->get_id() );
	$id6 = $o6->get_meta( '_lorie_mp_order_id' );
	$o6->update_status( 'cancelled' );
	t_ok( 'canceled' === $MP->orders[ $id6 ]['status'], 'cancelar o pedido na loja cancela o checkout aberto no Mercado Pago' );
} catch ( Throwable $e ) {
	t_ok( false, 'ERRO no teste: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
} finally {
	/* ------------------------------------------------------------ Limpeza */
	foreach ( $T->orders as $id ) {
		$order = wc_get_order( $id );
		if ( $order ) {
			foreach ( $order->get_refunds() as $refund ) {
				$refund->delete( true );
			}
			$order->delete( true );
		}
		delete_option( 'lorie_mp_lock_' . $id );
		delete_option( 'lorie_refund_lock_' . $id );
		delete_transient( 'lorie_mp_seen_' . $id );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( 1, 2, 3, 4 ) as $round ) {
				as_unschedule_all_actions( Lorie_MercadoPago::RECHECK, array( (int) $id, $round ), 'lorie' );
			}
		}
	}
	$product->delete( true );
	foreach ( $backup as $opt => $value ) {
		null === $value ? delete_option( $opt ) : update_option( $opt, $value );
	}
	delete_transient( 'lorie_mp_types' );
}

echo "\n" . ( $T->fail ? "RESULTADO: {$T->fail} FALHA(S), {$T->ok} OK\n" : "RESULTADO: tudo certo ({$T->ok} verificações)\n" );
