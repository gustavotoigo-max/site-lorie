<?php
/**
 * Forma de pagamento "Pix direto": a cliente paga pela chave da artesã e o pedido fica
 * aguardando até ela confirmar o recebimento no painel. Ligado e configurado em Lorié › Pagamentos.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Gateway_Pix extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = Lorie_Pix::GATEWAY;
		$this->method_title       = 'Lorié — Pix direto (chave da loja)';
		$this->method_description = 'A cliente paga por Pix direto na conta da loja, sem taxa. O pedido é confirmado pela artesã em Lorié › Encomendas. Ligue e configure em Lorié › Pagamentos.';
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->title              = 'Pix direto para a loja';
		$this->description        = 'Você recebe o QR Code e o código "copia e cola" na próxima tela. O pedido é confirmado assim que a artesã conferir o pagamento.';
		$this->enabled            = Lorie_Pix::is_ready() ? 'yes' : 'no';
	}

	public function is_available() {
		return Lorie_Pix::is_ready();
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$r     = Lorie_Pix::receiver();
		if ( ! $order || ! $r ) {
			wc_add_notice( 'O Pix direto não está disponível agora. Escolha outra forma de pagamento.', 'error' );
			return array( 'result' => 'failure' );
		}
		// Idempotência: reenviar o formulário não refaz nada num pedido já pago ou já aguardando.
		if ( ! $order->is_paid() && ! $order->has_status( 'on-hold' ) ) {
			$txid = 'LORIE' . $order->get_id();
			$order->update_meta_data( '_lorie_payment_label', 'Pix direto' );
			$order->update_meta_data( '_lorie_pix_code', Lorie_Pix::payload( $r['key'], $r['name'], $r['city'], $order->get_total(), $txid ) );
			$order->update_meta_data( '_lorie_pix_key', Lorie_Pix::display_key( $r['type'], $r['key'] ) );
			$order->update_meta_data( '_lorie_pix_name', $r['name'] );
			$order->save();
			// "Aguardando": reserva as peças e dispara o e-mail com as instruções do Pix.
			$order->update_status( 'on-hold', 'Aguardando o Pix da cliente.' );
			lorie_order_log( $order, 'Pedido criado com Pix direto; aguardando a artesã conferir o pagamento.', 0 );
		}
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
	}

	/**
	 * O site não movimenta a conta da artesã: a devolução é um Pix que ela mesma faz pelo app do banco.
	 * Aqui só fica registrado; a tela de reembolso avisa disso antes da confirmação.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			lorie_order_log( $order, 'Reembolso de Pix direto: a devolução é feita pela artesã no app do banco.' );
		}
		return true;
	}
}
