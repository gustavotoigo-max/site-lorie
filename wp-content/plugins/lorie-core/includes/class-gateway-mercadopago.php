<?php
/**
 * Forma de pagamento "Mercado Pago" no checkout: a cliente é levada à página do Mercado Pago
 * (Checkout Pro), paga com Pix ou cartão de crédito e volta para a loja.
 * Tudo é ligado/desligado em Lorié › Pagamentos; a lógica fica em Lorie_MercadoPago.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Gateway_MercadoPago extends WC_Payment_Gateway {

	public function __construct() {
		$s                        = Lorie_Payments::get();
		$this->id                 = Lorie_MercadoPago::GATEWAY;
		$this->method_title       = 'Lorié — Mercado Pago (Pix e cartão)';
		$this->method_description = 'Checkout Pro do Mercado Pago. Configure em Lorié › Pagamentos.';
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->enabled            = Lorie_MercadoPago::is_ready() ? 'yes' : 'no';

		$n = max( 1, (int) $s['max_installments'] );
		if ( $s['pix_enabled'] && $s['credit_card_enabled'] ) {
			$this->title = 'Pix ou cartão de crédito';
		} elseif ( $s['pix_enabled'] ) {
			$this->title = 'Pix';
		} else {
			$this->title = 'Cartão de crédito';
		}
		$this->description = 'Você paga com segurança na página do Mercado Pago e volta para a loja em seguida.'
			. ( $s['credit_card_enabled'] && $n > 1 ? ' Cartão em até ' . $n . 'x.' : '' );
	}

	public function is_available() {
		return Lorie_MercadoPago::is_ready();
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		// Idempotência: pedido já pago só mostra a página de confirmação.
		if ( $order->is_paid() ) {
			return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
		}
		$url = Lorie_MercadoPago::checkout_url( $order );
		if ( is_wp_error( $url ) ) {
			wc_add_notice( 'Não foi possível abrir o pagamento agora. Tente de novo em instantes ou escolha outra forma de pagamento.', 'error' );
			return array( 'result' => 'failure' );
		}
		// O carrinho só é esvaziado quando a cliente volta para a página do pedido.
		return array( 'result' => 'success', 'redirect' => $url );
	}

	/** O reembolso é pedido ao Mercado Pago; o pedido só fica "reembolsado" quando ele confirmar. */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'lorie_mp', 'Pedido não encontrado.' );
		}
		return Lorie_MercadoPago::refund( $order, null === $amount ? $order->get_total() : $amount );
	}
}
