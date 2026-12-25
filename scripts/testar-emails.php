<?php
/**
 * Teste automático do fluxo de e-mails da loja no site de testes do Local.
 *
 * O que faz: cria uma cliente, uma peça e pedidos de teste, passa cada pedido pelas etapas
 * (aguardando Pix, pago, produção, enviado, entregue, recusado, cancelado, reembolso, lembrete) e
 * confere qual e-mail sairia em cada uma, para quem, e o que ele traz. Nenhum e-mail é enviado de
 * verdade: tudo é capturado antes de sair. No fim apaga o que criou e devolve as configurações.
 *
 * Como rodar (Git Bash, na pasta do repositório, com o site ligado no Local):
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/testar-emails.php"
 *
 * Resultado: uma linha por verificação (OK / FALHOU) e o total no fim.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Lorie_Emails' ) ) {
	echo "Rode pelo WP-CLI, com o plugin Lorié ativo.\n";
	return;
}

// O WP-CLI roda este arquivo dentro de uma função: as variáveis partilhadas precisam ser globais.
global $T;
$T = (object) array( 'ok' => 0, 'fail' => 0, 'mails' => array() );
function t_ok( $cond, $label ) {
	global $T;
	$cond ? $T->ok++ : $T->fail++;
	echo ( $cond ? '  OK      ' : '  FALHOU  ' ) . $label . "\n";
	return (bool) $cond;
}
function t_title( $t ) {
	echo "\n== {$t}\n";
}
/** Devolve e esvazia os e-mails capturados desde a última chamada. */
function t_mails() {
	global $T;
	$m        = $T->mails;
	$T->mails = array();
	return $m;
}
/** E-mails capturados para um endereço. */
function t_to( $mails, $to ) {
	return array_values( array_filter( $mails, fn( $m ) => in_array( $to, (array) $m['to'], true ) ) );
}
function t_has( $mail, $text ) {
	return $mail && false !== strpos( html_entity_decode( $mail['message'], ENT_QUOTES, 'UTF-8' ), $text );
}
function t_order( $product, $gateway, $title, $pickup = false ) {
	global $t_orders;
	$order = wc_create_order();
	$order->add_product( $product, 1 );
	$order->set_address( array( 'first_name' => 'Marina', 'last_name' => 'Teste', 'email' => T_CLIENT, 'address_1' => 'Rua das Flores', 'city' => 'Curitiba', 'state' => 'PR', 'postcode' => '80010-000', 'country' => 'BR' ), 'billing' );
	$ship = new WC_Order_Item_Shipping();
	$ship->set_method_id( $pickup ? 'local_pickup' : 'flat_rate' );
	$ship->set_method_title( $pickup ? 'Retirar com a artesã' : 'Envio pelos Correios' );
	$ship->set_total( $pickup ? 0 : 25 );
	$order->add_item( $ship );
	$order->set_payment_method( $gateway );
	$order->set_payment_method_title( $title );
	$order->calculate_totals();
	$order->save();
	$t_orders[] = $order->get_id();
	return $order;
}
/** Chama uma ação do painel como o navegador faria; devolve para onde redireciona (ou "DIE:…"). */
function t_call( $callable, $nonce, $post = array(), $get = array() ) {
	$_POST                = $post;
	$_GET                 = $get;
	$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
	$_POST['_wpnonce']    = $_REQUEST['_wpnonce'];
	$stop                 = function ( $location ) {
		throw new Exception( $location );
	};
	$die                  = fn() => function ( $message ) {
		throw new Exception( 'DIE:' . ( is_string( $message ) ? $message : '' ) );
	};
	add_filter( 'wp_redirect', $stop, 0 );
	add_filter( 'wp_die_handler', $die );
	try {
		call_user_func( $callable );
		$out = '';
	} catch ( Exception $e ) {
		$out = $e->getMessage();
	}
	remove_filter( 'wp_redirect', $stop, 0 );
	remove_filter( 'wp_die_handler', $die );
	$_POST = array();
	$_GET  = array();
	return $out;
}

const T_CLIENT = 'cliente-teste-emails@example.com';
// Os avisos para a loja vão para o "E-mail de contato" de Lorié › Configurações.
$store = Lorie_Emails::store_recipient( get_option( 'admin_email' ) );

// Nenhum e-mail sai durante o teste: cada um é guardado para conferência.
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	global $T;
	$T->mails[] = $atts;
	return true;
}, 10, 2 );
add_filter( 'pre_http_request', fn() => new WP_Error( 'teste', 'Chamada externa bloqueada no teste.' ) );

global $t_orders;
$t_orders = array();
$admins   = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$admin    = $admins ? $admins[0]->ID : 0;
$backup   = array(
	'emails' => get_option( Lorie_Emails::OPTION, null ),
	'news'   => get_option( Lorie_Leads::OPTION, null ),
);
$customer = 0;
$product  = new WC_Product_Simple();

try {
	wp_set_current_user( $admin );
	$product->set_name( 'Peça de teste dos e-mails' );
	$product->set_regular_price( '120' );
	$product->set_status( 'publish' );
	$product->save();
	delete_option( Lorie_Emails::OPTION );
	$stale = get_user_by( 'email', T_CLIENT );
	if ( $stale ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $stale->ID );
	}
	t_mails();

	t_title( 'Modelo visual' );
	t_ok( false !== strpos( wp_normalize_path( wc_locate_template( 'emails/email-header.php' ) ), 'lorie-core/templates/emails/email-header.php' ), 'cabeçalho dos e-mails do WooCommerce é o da marca' );
	t_ok( false !== strpos( wp_normalize_path( wc_locate_template( 'emails/email-footer.php' ) ), 'lorie-core/templates/emails/' ) && false !== strpos( wp_normalize_path( wc_locate_template( 'emails/email-styles.php' ) ), 'lorie-core/templates/emails/' ), 'rodapé e estilos também' );
	t_ok( false === strpos( wp_normalize_path( wc_locate_template( 'emails/customer-note.php' ) ), 'lorie-core' ), 'os outros modelos continuam os do WooCommerce' );
	$off = true;
	foreach ( WC()->mailer()->get_emails() as $e ) {
		if ( in_array( $e->id, Lorie_Emails::REPLACED, true ) && $e->is_enabled() ) {
			$off = false;
		}
	}
	t_ok( $off, 'e-mails do WooCommerce substituídos pelo fluxo estão desligados (nada chega em dobro)' );
	$all_ok = true;
	foreach ( array_keys( Lorie_Emails::flow() ) as $key ) {
		$html = Lorie_Emails::sample_html( $key );
		if ( ! $html || false === strpos( $html, 'logo-wordmark.png' ) || false === strpos( $html, 'max-width:600px' ) && false === strpos( $html, 'max-width: 600px' ) ) {
			$all_ok = false;
			echo "          (sem prévia válida: {$key})\n";
		}
	}
	t_ok( $all_ok, 'todos os ' . count( Lorie_Emails::flow() ) . ' e-mails do fluxo têm prévia com logo e largura de 600 px' );
	$html = Lorie_Emails::sample_html( 'pago' );
	t_ok( false !== strpos( $html, 'Personalização' ) && false !== strpos( $html, 'Resumo do pedido' ) && false !== strpos( $html, 'Total' ), 'prévia do "pago" traz resumo, personalização e total' );
	t_ok( 1 === substr_count( $html, '<h1' ) && false === strpos( $html, 'Warning' ) && false === strpos( $html, 'Notice' ), 'um título só e nenhum aviso de erro no HTML' );

	t_title( 'Cadastro e acesso' );
	$customer = wc_create_new_customer( T_CLIENT, '', wp_generate_password( 32 ), array( 'first_name' => 'Marina' ) );
	$m        = t_mails();
	$mine     = t_to( $m, T_CLIENT );
	t_ok( ! is_wp_error( $customer ) && 1 === count( $mine ), 'cadastro novo → exatamente 1 e-mail para a cliente' );
	t_ok( $mine && false !== strpos( $mine[0]['subject'], 'cadastro' ) && t_has( $mine[0], 'Oi, Marina!' ) && t_has( $mine[0], 'Sem senha para decorar' ), 'boas-vindas com o nome dela e a explicação do acesso sem senha' );
	$hdr = $mine ? implode( "\n", (array) $mine[0]['headers'] ) : '';
	t_ok( false !== stripos( $hdr, 'Reply-To:' ) && false !== strpos( $hdr, $store ), 'respostas vão para o e-mail de contato da loja' );
	Lorie_Emails::dispatch( 'link_acesso', array( 'user' => get_userdata( $customer ), 'link' => home_url( '/?lorie_magic=abc&u=1' ) ) );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'lorie_magic=abc' ) && t_has( $mine[0], 'Entrar na minha conta' ) && t_has( $mine[0], '20 minutos' ), 'link de acesso com botão, link e validade' );
	update_option( Lorie_Emails::OPTION, array( 'boas_vindas' => 'no', 'link_acesso' => 'no' ), false );
	t_ok( ! Lorie_Emails::enabled( 'boas_vindas' ) && Lorie_Emails::enabled( 'link_acesso' ), 'boas-vindas pode ser desligado; o link de acesso nunca' );
	delete_option( Lorie_Emails::OPTION );

	t_title( 'Lista de novidades' );
	$list                            = Lorie_Leads::all();
	$list['novidades@example.com']   = array( 'email' => 'novidades@example.com', 'date' => current_time( 'mysql' ) );
	update_option( Lorie_Leads::OPTION, $list, false );
	do_action( 'lorie_newsletter_subscribed', 'novidades@example.com' );
	$mine = t_to( t_mails(), 'novidades@example.com' );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'lorie_sair=' ) && t_has( $mine[0], 'Sair da lista' ), 'inscrição → e-mail com o link para sair da lista' );
	$token = '';
	if ( $mine && preg_match( '/lorie_sair=([a-z0-9]+)/', html_entity_decode( $mine[0]['message'] ), $mm ) ) {
		$token = $mm[1];
	}
	t_ok( 'novidades@example.com' === Lorie_Leads::email_by_token( $token ), 'o link identifica a pessoa por um código, sem o e-mail no endereço' );
	t_ok( '' === Lorie_Leads::email_by_token( 'abc' ) && '' === Lorie_Leads::email_by_token( str_repeat( 'x', 32 ) ), 'código curto ou errado não encontra ninguém' );
	Lorie_Leads::remove( 'novidades@example.com' );
	t_ok( ! isset( Lorie_Leads::all()['novidades@example.com'] ) && '' === Lorie_Leads::email_by_token( $token ), 'sair da lista remove o e-mail' );

	t_title( 'Pedido com Pix direto: do pedido à entrega' );
	$order = t_order( $product, Lorie_Pix::GATEWAY, 'Pix' );
	$order->update_meta_data( '_lorie_pix_code', '00020126CODIGOPIXDETESTE6304ABCD' );
	$order->save();
	t_mails();
	$order->update_status( 'on-hold' );
	$m    = t_mails();
	$mine = t_to( $m, T_CLIENT );
	t_ok( 1 === count( $mine ) && false !== strpos( $mine[0]['subject'], 'Falta só o Pix' ), 'aguardando Pix → 1 e-mail "Falta só o Pix"' );
	t_ok( $mine && t_has( $mine[0], '00020126CODIGOPIXDETESTE6304ABCD' ) && t_has( $mine[0], 'Pix copia e cola' ) && t_has( $mine[0], '145,00' ), 'traz o código copia e cola e o valor (120 + 25 de frete)' );
	t_ok( $mine && t_has( $mine[0], 'Peça de teste dos e-mails' ) && t_has( $mine[0], 'Envio pelos Correios' ) && t_has( $mine[0], 'Rua das Flores' ), 'resumo com a peça, o frete e o endereço' );
	$shop = t_to( $m, $store );
	t_ok( 1 === count( $shop ) && false !== strpos( $shop[0]['subject'], 'aguardando o Pix' ), 'a loja recebe 1 aviso de pedido novo no e-mail de contato' );
	t_ok( $shop && t_has( $shop[0], 'Marina Teste' ) && t_has( $shop[0], 'confirme o pagamento no painel' ) && t_has( $shop[0], 'Abrir o pedido no painel' ) && t_has( $shop[0], T_CLIENT ), 'o aviso diz quem comprou, o que fazer e leva o botão para o painel' );
	t_ok( $shop && t_has( $shop[0], 'Aviso interno da loja' ) && ! t_has( $shop[0], 'Pix copia e cola' ), 'o aviso da loja tem rodapé próprio e não leva o código do Pix' );

	$order->payment_complete();
	$m    = t_mails();
	$mine = t_to( $m, T_CLIENT );
	t_ok( 1 === count( $mine ) && false !== strpos( $mine[0]['subject'], 'Pagamento confirmado' ) && t_has( $mine[0], 'Acompanhar meu pedido' ), 'pagamento confirmado → 1 e-mail com botão de acompanhar' );
	t_ok( $mine && ! t_has( $mine[0], 'Pix copia e cola' ), 'depois de pago, o código do Pix não aparece mais' );
	t_ok( 0 === count( t_to( $m, $store ) ), 'a loja não recebe um segundo aviso do mesmo pedido' );

	$order = wc_get_order( $order->get_id() );
	$order->update_status( 'lorie-production' );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'entrou em produção' ), 'em produção → 1 e-mail' );
	$order->update_status( 'processing' );
	$order->update_status( 'lorie-production' );
	t_ok( 0 === count( t_to( t_mails(), T_CLIENT ) ), 'voltar de etapa e avançar de novo não repete e-mail' );
	$order->update_status( 'lorie-ready' );
	t_ok( 0 === count( t_to( t_mails(), T_CLIENT ) ), 'pronto para envio (pelos Correios) → nenhum e-mail' );
	$order->update_meta_data( '_lorie_tracking', 'AA123456789BR' );
	$order->save();
	$order->update_status( 'lorie-shipped' );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'AA123456789BR' ) && t_has( $mine[0], 'rastreamento.correios.com.br' ), 'enviado → 1 e-mail com o código e o link de rastreio' );
	$order->update_status( 'completed' );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Avaliar minha peça' ) && t_has( $mine[0], '#reviews' ), 'entregue → 1 e-mail com o convite para avaliar' );

	t_title( 'Retirada com a artesã' );
	$pick = t_order( $product, 'lorie_test', 'Teste', true );
	$pick->payment_complete();
	$pick = wc_get_order( $pick->get_id() );
	$pick->update_status( 'lorie-production' );
	t_mails();
	$pick->update_status( 'lorie-ready' );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && false !== strpos( $mine[0]['subject'], 'pronto para retirada' ) && t_has( $mine[0], 'retirada com a artesã' ), 'pronto + retirada → e-mail "pronto para retirada"' );

	t_title( 'Mercado Pago: lembrete, recusa e cancelamento' );
	$mp = t_order( $product, Lorie_MercadoPago::GATEWAY, 'Cartão de crédito' );
	t_mails();
	Lorie_Emails::schedule_reminder( $mp );
	$has = function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( Lorie_Emails::REMINDER, array( (int) $mp->get_id() ), 'lorie' );
	t_ok( $has, 'o lembrete fica agendado ao criar o pedido' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( Lorie_Emails::REMINDER, array( (int) $mp->get_id() ), 'lorie' );
	}
	Lorie_Emails::reminder( $mp->get_id() );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Concluir pagamento' ) && t_has( $mine[0], 'pay_for_order' ), 'pedido sem pagamento → lembrete com o botão de pagar' );
	Lorie_Emails::reminder( $mp->get_id() );
	t_ok( 0 === count( t_to( t_mails(), T_CLIENT ) ), 'o lembrete sai uma vez só' );
	$mp = wc_get_order( $mp->get_id() );
	$mp->update_status( 'on-hold' );
	t_ok( 0 === count( t_to( t_mails(), T_CLIENT ) ), 'Mercado Pago "em espera" (conferência interna) não avisa a cliente' );
	$mp->update_status( 'failed' );
	$m    = t_mails();
	$mine = t_to( $m, T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Tentar de novo' ) && t_has( $mine[0], 'pay_for_order' ), 'pagamento recusado → e-mail com o botão de tentar de novo' );
	$shop = t_to( $m, $store );
	t_ok( 1 === count( $shop ) && false !== strpos( $shop[0]['subject'], 'Pagamento recusado' ) && t_has( $shop[0], 'tentar de novo' ), 'a loja é avisada do pagamento recusado' );
	$mp->update_status( 'cancelled' );
	$m    = t_mails();
	$mine = t_to( $m, T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Nada foi cobrado' ), 'cancelado sem pagamento → e-mail dizendo que nada foi cobrado' );
	t_ok( 0 === count( t_to( $m, $store ) ), 'pedido cancelado sem ter sido pago não vira aviso para a loja' );

	$paid = t_order( $product, 'lorie_test', 'Teste' );
	$paid->payment_complete();
	$shop = t_to( t_mails(), $store );
	t_ok( 1 === count( $shop ) && false !== strpos( $shop[0]['subject'], 'Novo pedido pago' ) && t_has( $shop[0], 'já foi aprovado' ), 'pedido pago na hora → aviso "Novo pedido pago" para a loja' );
	Lorie_Emails::reminder( $paid->get_id() );
	t_ok( 0 === count( t_to( t_mails(), T_CLIENT ) ), 'pedido pago não recebe lembrete' );

	t_title( 'Reembolso' );
	$paid = wc_get_order( $paid->get_id() );
	wc_create_refund( array( 'order_id' => $paid->get_id(), 'amount' => 45, 'reason' => 'teste' ) );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Reembolso parcial feito' ) && t_has( $mine[0], '45,00' ), 'reembolso parcial → e-mail com o valor devolvido' );
	wc_create_refund( array( 'order_id' => $paid->get_id(), 'amount' => 100, 'reason' => 'teste' ) );
	$mine = t_to( t_mails(), T_CLIENT );
	t_ok( 1 === count( $mine ) && t_has( $mine[0], 'Reembolso' ) && 'refunded' === wc_get_order( $paid->get_id() )->get_status(), 'reembolso do restante → pedido reembolsado e 1 e-mail' );

	$gone = t_order( $product, 'lorie_test', 'Teste' );
	$gone->payment_complete();
	t_mails();
	$gone = wc_get_order( $gone->get_id() );
	$gone->update_status( 'cancelled' );
	$m    = t_mails();
	$shop = t_to( $m, $store );
	t_ok( 1 === count( $shop ) && t_has( $shop[0], 'já tinha sido pago' ), 'pedido pago cancelado → a loja é lembrada de devolver o valor' );
	$mine = t_to( $m, T_CLIENT );
	t_ok( 1 === count( $mine ) && ! t_has( $mine[0], 'Nada foi cobrado' ), 'e a cliente recebe o cancelamento sem o "nada foi cobrado"' );

	t_title( 'Liga e desliga no painel' );
	wp_set_current_user( 0 );
	$r = t_call( array( 'Lorie_Emails', 'save' ), 'lorie_save_emails', array( 'on' => array() ) );
	t_ok( 0 === strpos( $r, 'DIE:' ), 'quem não é da loja não consegue salvar' );
	$r = t_call( array( 'Lorie_Emails', 'test' ), 'lorie_email_test', array(), array( 'key' => 'pago' ) );
	t_ok( 0 === strpos( $r, 'DIE:' ) && 0 === count( t_mails() ), 'nem enviar e-mail de teste' );
	wp_set_current_user( $admin );
	$on = array();
	foreach ( array_keys( Lorie_Emails::flow() ) as $key ) {
		if ( ! in_array( $key, array( 'pago', 'loja_novo' ), true ) ) {
			$on[ $key ] = '1';
		}
	}
	$r = t_call( array( 'Lorie_Emails', 'save' ), 'lorie_save_emails', array( 'on' => $on, 'from_name' => get_option( 'woocommerce_email_from_name' ), 'from_address' => '' ) );
	t_ok( false !== strpos( $r, 'lorie_msg=saved' ) && ! Lorie_Emails::enabled( 'pago' ) && Lorie_Emails::enabled( 'enviado' ) && Lorie_Emails::enabled( 'link_acesso' ), 'salvar desliga só o que foi desmarcado' );
	$quiet = t_order( $product, 'lorie_test', 'Teste' );
	t_mails();
	$quiet->payment_complete();
	$m = t_mails();
	t_ok( 0 === count( t_to( $m, T_CLIENT ) ) && 0 === count( t_to( $m, $store ) ), '"pago" e "novo pedido" desligados → nenhum e-mail sai' );
	delete_option( Lorie_Emails::OPTION );
	$r    = t_call( array( 'Lorie_Emails', 'test' ), 'lorie_email_test', array(), array( 'key' => 'enviado' ) );
	$m    = t_mails();
	$mine = t_to( $m, get_userdata( $admin )->user_email );
	t_ok( false !== strpos( $r, 'lorie_msg=mailtest' ) && 1 === count( $m ) && 1 === count( $mine ) && 0 === strpos( $mine[0]['subject'], '[Teste]' ), 'enviar teste → 1 e-mail marcado [Teste], só para quem está no painel' );
} catch ( Throwable $e ) {
	t_ok( false, 'ERRO inesperado: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ', linha ' . $e->getLine() . ')' );
} finally {
	wp_set_current_user( $admin );
	foreach ( $t_orders as $id ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Lorie_Emails::REMINDER, array( (int) $id ), 'lorie' );
		}
		$order = wc_get_order( $id );
		if ( $order ) {
			foreach ( $order->get_refunds() as $refund ) {
				$refund->delete( true );
			}
			$order->delete( true );
		}
	}
	if ( $customer && ! is_wp_error( $customer ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $customer );
	}
	$product->delete( true );
	foreach ( array( 'emails' => Lorie_Emails::OPTION, 'news' => Lorie_Leads::OPTION ) as $k => $option ) {
		null === $backup[ $k ] ? delete_option( $option ) : update_option( $option, $backup[ $k ] );
	}
}

echo "\n" . ( $T->fail ? "RESULTADO: {$T->fail} FALHA(S), {$T->ok} OK\n" : "RESULTADO: tudo certo ({$T->ok} verificações)\n" );
