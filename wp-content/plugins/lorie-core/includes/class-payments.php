<?php
/**
 * Configurações de pagamento controladas pela artesã (seção 5 da especificação).
 *
 * Três meios, cada um ligado ou desligado em Lorié › Pagamentos:
 *  - Mercado Pago (Checkout Pro): Pix e/ou cartão de crédito, com máximo de parcelas;
 *  - Pix direto pela chave da loja (confirmação manual no painel);
 *  - pagamento de teste por código (não cobra nada).
 * As credenciais do Mercado Pago ficam à parte (Lorie_MercadoPago) e nunca entram no histórico.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Payments {

	const OPTION = 'lorie_payment_settings';
	const LOG    = 'lorie_payment_log';

	public static function init() {
		add_action( 'admin_post_lorie_save_payments', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'test_hint' ) );
		add_filter( 'woocommerce_thankyou_order_received_text', array( __CLASS__, 'received_text' ), 10, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'sort_gateways' ), 20 );
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), array(
			'mp_enabled'          => false,
			'pix_enabled'         => true,
			'credit_card_enabled' => true,
			'max_installments'    => 3,
			'pix_direct_enabled'  => false,
			'pix_key_type'        => 'cpf',
			'pix_key'             => '',
			'pix_name'            => '',
			'pix_city'            => '',
			'test_mode'           => true,
			'test_code'           => 'COMPREAQUI',
			'show_hint'           => true,
		) );
	}

	/** Meios que a cliente realmente consegue usar agora (ligados E configurados). */
	public static function active_methods( $s = null ) {
		$s   = $s ? $s : self::get();
		$out = array();
		if ( $s['mp_enabled'] && ( $s['pix_enabled'] || $s['credit_card_enabled'] ) && Lorie_MercadoPago::has_credentials() ) {
			$out[] = 'mercadopago';
		}
		if ( $s['pix_direct_enabled'] && Lorie_Pix::normalize_key( $s['pix_key_type'], $s['pix_key'] ) && trim( $s['pix_name'] ) ) {
			$out[] = 'pix_direct';
		}
		if ( $s['test_mode'] ) {
			$out[] = 'test';
		}
		return $out;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_save_payments' );
		$post  = wp_unslash( $_POST );
		$old   = self::get();
		$types = Lorie_Pix::key_types();
		$new   = array(
			'mp_enabled'          => ! empty( $post['mp_enabled'] ),
			'pix_enabled'         => ! empty( $post['pix_enabled'] ),
			'credit_card_enabled' => ! empty( $post['credit_card_enabled'] ),
			'max_installments'    => max( 1, min( 12, absint( $post['max_installments'] ?? 1 ) ) ),
			'pix_direct_enabled'  => ! empty( $post['pix_direct_enabled'] ),
			'pix_key_type'        => isset( $types[ $post['pix_key_type'] ?? '' ] ) ? $post['pix_key_type'] : 'cpf',
			'pix_key'             => sanitize_text_field( $post['pix_key'] ?? '' ),
			'pix_name'            => sanitize_text_field( $post['pix_name'] ?? '' ),
			'pix_city'            => sanitize_text_field( $post['pix_city'] ?? '' ),
			'test_mode'           => ! empty( $post['test_mode'] ),
			'test_code'           => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $post['test_code'] ?? '' ) ),
			'show_hint'           => ! empty( $post['show_hint'] ),
		);
		if ( ! $new['test_code'] ) {
			$new['test_code'] = 'COMPREAQUI';
		}
		$back  = admin_url( 'admin.php?page=lorie-pagamentos' );
		$warn  = array();

		// Credenciais do Mercado Pago: gravadas à parte; aqui só chega o texto para o histórico.
		$cred = Lorie_MercadoPago::save_credentials( $post );
		if ( is_wp_error( $cred ) ) {
			$warn[] = 'mptoken';
			$cred   = '';
		}

		// Pix direto ligado sem chave válida ou sem nome não funcionaria: fica guardado, mas desligado.
		if ( $new['pix_direct_enabled'] && ( ! Lorie_Pix::normalize_key( $new['pix_key_type'], $new['pix_key'] ) || ! trim( $new['pix_name'] ) ) ) {
			$new['pix_direct_enabled'] = false;
			$warn[]                    = 'pixkey';
		}
		// Mercado Pago ligado precisa de Pix ou cartão.
		if ( $new['mp_enabled'] && ! $new['pix_enabled'] && ! $new['credit_card_enabled'] ) {
			wp_safe_redirect( add_query_arg( 'lorie_msg', 'mpnone', $back ) );
			exit;
		}
		// Regra: a loja não pode ficar sem nenhuma forma de pagamento funcionando.
		if ( ! self::active_methods( $new ) ) {
			wp_safe_redirect( add_query_arg( 'lorie_msg', 'none', $back ) );
			exit;
		}
		if ( $new['mp_enabled'] && ! Lorie_MercadoPago::has_credentials() ) {
			$warn[] = 'mpcred';
		}

		$changes = array();
		$labels  = array(
			'mp_enabled'          => 'Mercado Pago',
			'pix_enabled'         => 'Pix (Mercado Pago)',
			'credit_card_enabled' => 'Cartão de crédito',
			'max_installments'    => 'Máximo de parcelas',
			'pix_direct_enabled'  => 'Pix direto',
			'pix_key_type'        => 'Tipo da chave Pix',
			'pix_key'             => 'Chave Pix',
			'pix_name'            => 'Nome do recebedor do Pix',
			'pix_city'            => 'Cidade do recebedor do Pix',
			'test_mode'           => 'Pagamento de teste',
			'test_code'           => 'Código de teste',
			'show_hint'           => 'Dica do código no carrinho',
		);
		foreach ( $labels as $k => $label ) {
			if ( $old[ $k ] !== $new[ $k ] ) {
				$fmt       = fn( $v ) => is_bool( $v ) ? ( $v ? 'ativado' : 'desativado' ) : ( '' === (string) $v ? '(vazio)' : (string) $v );
				$changes[] = $label . ': ' . $fmt( $old[ $k ] ) . ' → ' . $fmt( $new[ $k ] );
			}
		}
		if ( $cred ) {
			$changes[] = $cred;
		}
		update_option( self::OPTION, $new );

		// Mantém o gateway de teste do WooCommerce sincronizado com a chave "Pagamento de teste".
		$gw            = get_option( 'woocommerce_lorie_test_settings', array() );
		$gw            = is_array( $gw ) ? $gw : array();
		$gw['enabled'] = $new['test_mode'] ? 'yes' : 'no';
		update_option( 'woocommerce_lorie_test_settings', $gw );

		if ( $changes ) {
			$log   = get_option( self::LOG, array() );
			$log   = is_array( $log ) ? $log : array();
			$user  = wp_get_current_user();
			array_unshift( $log, array( 't' => time(), 'user' => $user->display_name, 'changes' => $changes ) );
			update_option( self::LOG, array_slice( $log, 0, 100 ), false );
		}
		wp_safe_redirect( add_query_arg( array( 'lorie_msg' => 'saved', 'lorie_warn' => $warn ? implode( ',', $warn ) : false ), $back ) );
		exit;
	}

	/** Ordem no checkout: Mercado Pago, Pix direto e, por último, o código de teste. */
	public static function sort_gateways( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			return $gateways;
		}
		$first = array();
		foreach ( array( Lorie_MercadoPago::GATEWAY, Lorie_Pix::GATEWAY ) as $id ) {
			if ( isset( $gateways[ $id ] ) ) {
				$first[ $id ] = $gateways[ $id ];
				unset( $gateways[ $id ] );
			}
		}
		return $first + $gateways;
	}

	/** Pedido ainda sem pagamento: a frase do topo não pode dar a entender que está tudo concluído. */
	public static function received_text( $text, $order ) {
		if ( $order instanceof WC_Order && ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			return 'Seu pedido foi registrado. Falta só o pagamento.';
		}
		return $text;
	}

	public static function test_hint() {
		$s = self::get();
		// Com um meio de pagamento de verdade ligado, o código não é anunciado para as clientes.
		if ( $s['test_mode'] && $s['show_hint'] && array( 'test' ) === self::active_methods( $s ) ) {
			echo '<div class="lorie-alert lorie-alert--test"><strong>Loja em fase de testes:</strong> nenhum valor real é cobrado. No pagamento, use o código <code>' . esc_html( $s['test_code'] ) . '</code>.</div>';
		}
	}
}
