<?php
/**
 * Mercado Pago — Checkout Pro pela API de Orders (/v1/orders), a recomendada pelo Mercado Pago
 * para integrações novas. Nenhum dado de cartão passa pelo site: a cliente paga na página do
 * Mercado Pago e volta.
 *
 * Regras que este arquivo garante (docs/especificacao-pagamentos.md):
 *  - os meios aceitos e o máximo de parcelas são enviados pelo servidor a cada novo checkout;
 *  - o pedido só vira "pago" depois de CONSULTAR a order na API (nunca pelo retorno do navegador
 *    nem pelo conteúdo do aviso recebido);
 *  - avisos repetidos, retorno + aviso ao mesmo tempo e cliques repetidos não duplicam nada;
 *  - o Access Token e a assinatura secreta ficam só no servidor e nunca vão para o navegador.
 *
 * Campos e endereços conferidos na documentação oficial em 24/12/2026
 * (https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-orders).
 */

defined( 'ABSPATH' ) || exit;

class Lorie_MercadoPago {

	const GATEWAY = 'lorie_mercadopago';
	const API     = 'https://api.mercadopago.com';
	const CRED    = 'lorie_mp_credentials';
	const RECHECK = 'lorie_mp_recheck';

	public static function init() {
		add_action( 'woocommerce_api_lorie_mp', array( __CLASS__, 'webhook' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_return' ), 5 );
		add_action( 'woocommerce_thankyou_' . self::GATEWAY, array( __CLASS__, 'thankyou' ), 1 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'thankyou' ), 1 );
		add_action( self::RECHECK, array( __CLASS__, 'recheck' ), 10, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'on_cancelled' ) );
	}

	/* ------------------------------------------------------------ Credenciais */

	private static function stored() {
		$c = get_option( self::CRED, array() );
		return is_array( $c ) ? $c : array();
	}

	/** O wp-config.php tem prioridade sobre o que foi colado no painel. */
	public static function access_token() {
		if ( defined( 'LORIE_MP_ACCESS_TOKEN' ) && LORIE_MP_ACCESS_TOKEN ) {
			return (string) LORIE_MP_ACCESS_TOKEN;
		}
		return (string) ( self::stored()['access_token'] ?? '' );
	}

	public static function webhook_secret() {
		if ( defined( 'LORIE_MP_WEBHOOK_SECRET' ) && LORIE_MP_WEBHOOK_SECRET ) {
			return (string) LORIE_MP_WEBHOOK_SECRET;
		}
		return (string) ( self::stored()['webhook_secret'] ?? '' );
	}

	public static function has_credentials() {
		return '' !== self::access_token();
	}

	/** Nome da conta conectada (gravado quando o Access Token foi conferido). */
	public static function account() {
		return (string) ( self::stored()['account'] ?? '' );
	}

	/** Só o final do segredo, para a artesã reconhecer qual está salvo sem ele aparecer na tela. */
	public static function tail( $secret ) {
		return $secret ? '••••' . substr( $secret, -4 ) : '';
	}

	public static function webhook_url() {
		return WC()->api_request_url( 'lorie_mp' );
	}

	/** Ligado no painel, com credenciais e com Pix ou cartão: pronto para aparecer no checkout. */
	public static function is_ready() {
		$s = Lorie_Payments::get();
		return ! empty( $s['mp_enabled'] ) && ( $s['pix_enabled'] || $s['credit_card_enabled'] ) && self::has_credentials();
	}

	/**
	 * Grava as credenciais vindas de Lorié › Pagamentos. Campo em branco mantém o que já está salvo.
	 * Devolve o texto para o histórico (sem nenhum segredo), '' se nada mudou, ou WP_Error se o
	 * Mercado Pago recusou o Access Token.
	 */
	public static function save_credentials( $post ) {
		$c     = self::stored();
		$notes = array();
		if ( ! empty( $post['mp_clear'] ) ) {
			if ( $c ) {
				delete_option( self::CRED );
				delete_transient( 'lorie_mp_types' );
				return 'Credenciais do Mercado Pago: apagadas';
			}
			return '';
		}
		$token  = trim( (string) ( $post['mp_access_token'] ?? '' ) );
		$secret = trim( (string) ( $post['mp_webhook_secret'] ?? '' ) );
		if ( '' !== $token && ! defined( 'LORIE_MP_ACCESS_TOKEN' ) && $token !== ( $c['access_token'] ?? '' ) ) {
			$me = self::request( 'GET', '/users/me', null, null, $token );
			if ( is_wp_error( $me ) && in_array( (int) $me->get_error_data(), array( 400, 401, 403 ), true ) ) {
				return $me;
			}
			$c['access_token'] = $token;
			$c['account']      = is_wp_error( $me ) ? '' : sanitize_text_field( (string) ( $me['nickname'] ?? ( $me['email'] ?? '' ) ) );
			delete_transient( 'lorie_mp_types' );
			$notes[] = 'Access Token atualizado';
		}
		if ( '' !== $secret && ! defined( 'LORIE_MP_WEBHOOK_SECRET' ) && $secret !== ( $c['webhook_secret'] ?? '' ) ) {
			$c['webhook_secret'] = $secret;
			$notes[]             = 'assinatura secreta atualizada';
		}
		if ( ! $notes ) {
			return '';
		}
		update_option( self::CRED, $c );
		return 'Credenciais do Mercado Pago: ' . implode( ', ', $notes );
	}

	/* ------------------------------------------------------------ Chamadas à API */

	/**
	 * @return array|WP_Error Corpo da resposta decodificado; WP_Error traz o código HTTP em get_error_data().
	 */
	public static function request( $method, $path, $body = null, $idempotency = null, $token = null ) {
		$token = null === $token ? self::access_token() : $token;
		if ( '' === $token ) {
			return new WP_Error( 'lorie_mp', 'Mercado Pago sem credenciais.', 0 );
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
		);
		if ( $idempotency ) {
			$headers['X-Idempotency-Key'] = $idempotency;
		}
		$args = array( 'method' => $method, 'headers' => $headers, 'timeout' => 20 );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'lorie_mp', 'Não foi possível falar com o Mercado Pago (' . $res->get_error_message() . ').', 0 );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data = is_array( $data ) ? $data : array();
		if ( $code < 200 || $code >= 300 ) {
			$err = isset( $data['errors'][0] ) && is_array( $data['errors'][0] ) ? $data['errors'][0] : array();
			$msg = '';
			foreach ( array( $err['message'] ?? '', $err['code'] ?? '', $data['message'] ?? '', $data['errorKey'] ?? '', $data['error'] ?? '' ) as $m ) {
				if ( is_string( $m ) && '' !== $m ) {
					$msg = $m;
					break;
				}
			}
			if ( ! empty( $err['details'] ) ) {
				$msg .= ' (' . ( is_array( $err['details'] ) ? implode( '; ', array_map( 'strval', $err['details'] ) ) : $err['details'] ) . ')';
			}
			return new WP_Error( 'lorie_mp', sanitize_text_field( $msg ? $msg : 'erro ' . $code ), $code );
		}
		return $data;
	}

	/** Registro técnico (WooCommerce › Status › Logs › lorie-mercadopago), sem dados pessoais nem segredos. */
	private static function debug( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info( $message, array( 'source' => 'lorie-mercadopago' ) );
		}
	}

	/* ------------------------------------------------------------ Meios aceitos */

	/** Tipos de pagamento que a conta conectada oferece (consulta guardada por 12 h). */
	public static function account_types() {
		$cached = get_transient( 'lorie_mp_types' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$list  = self::request( 'GET', '/v1/payment_methods' );
		$types = array();
		$ids   = array();
		if ( ! is_wp_error( $list ) ) {
			foreach ( $list as $m ) {
				if ( is_array( $m ) && ! empty( $m['payment_type_id'] ) && 'active' === ( $m['status'] ?? 'active' ) ) {
					$types[] = (string) $m['payment_type_id'];
					$ids[]   = (string) ( $m['id'] ?? '' );
				}
			}
		}
		$out = array( 'types' => array_values( array_unique( $types ) ), 'ids' => array_values( array_unique( $ids ) ), 'ok' => ! is_wp_error( $list ) );
		set_transient( 'lorie_mp_types', $out, $out['ok'] ? 12 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** A conta do Mercado Pago tem Pix para oferecer? (null = não deu para consultar) */
	public static function account_has_pix() {
		$a = self::account_types();
		return $a['ok'] ? in_array( 'pix', $a['ids'], true ) : null;
	}

	/**
	 * Configuração de meios de pagamento enviada em cada novo checkout: só entram o Pix e/ou o cartão
	 * de crédito que a artesã deixou ligados; todo o resto (boleto, débito, saldo em conta etc.) é excluído.
	 */
	public static function payment_method_config() {
		$s       = Lorie_Payments::get();
		$allowed = array();
		if ( $s['pix_enabled'] ) {
			$allowed[] = 'bank_transfer'; // Pix
		}
		if ( $s['credit_card_enabled'] ) {
			$allowed[] = 'credit_card';
		}
		$types    = self::account_types()['types'];
		$types    = array_unique( array_merge( $types, array( 'credit_card', 'debit_card', 'ticket', 'bank_transfer', 'prepaid_card', 'account_money' ) ) );
		$excluded = array();
		foreach ( $types as $t ) {
			if ( ! in_array( $t, $allowed, true ) ) {
				// Na API de Orders as carteiras digitais se excluem com "wallet".
				$excluded[] = 'digital_wallet' === $t ? 'wallet' : $t;
			}
		}
		$cfg = array( 'not_allowed_types' => array_values( array_unique( $excluded ) ) );
		if ( $s['credit_card_enabled'] ) {
			$cfg['max_installments'] = max( 1, (int) $s['max_installments'] );
		}
		return $cfg;
	}

	/* ------------------------------------------------------------ Criar o checkout */

	private static function money( $v ) {
		return number_format( (float) $v, 2, '.', '' );
	}

	private static function cents( $v ) {
		return (int) round( (float) $v * 100 );
	}

	/** Itens no formato da order; se os centavos não fecharem com o total, vai um item único com o total. */
	private static function items( $order ) {
		$items = array();
		$sum   = 0;
		foreach ( $order->get_items() as $it ) {
			$qty = max( 1, (int) $it->get_quantity() );
			$uni = round( ( (float) $it->get_total() + (float) $it->get_total_tax() ) / $qty, 2 );
			if ( $uni <= 0 ) {
				continue;
			}
			$items[] = array( 'title' => mb_substr( wp_strip_all_tags( $it->get_name() ), 0, 120 ), 'quantity' => $qty, 'unit_price' => self::money( $uni ) );
			$sum    += self::cents( $uni ) * $qty;
		}
		$ship = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
		if ( $ship > 0 ) {
			$items[] = array( 'title' => 'Frete', 'quantity' => 1, 'unit_price' => self::money( $ship ) );
			$sum    += self::cents( $ship );
		}
		if ( ! $items || $sum !== self::cents( $order->get_total() ) ) {
			$items = array( array( 'title' => 'Pedido #' . $order->get_order_number() . ' — ' . get_bloginfo( 'name' ), 'quantity' => 1, 'unit_price' => self::money( $order->get_total() ) ) );
		}
		return $items;
	}

	public static function external_reference( $order ) {
		return 'lorie-' . $order->get_id();
	}

	/** Corpo do POST /v1/orders. */
	public static function order_body( $order, $with_urls = true ) {
		$received = $order->get_checkout_order_received_url();
		$body     = array(
			'type'               => 'online',
			'processing_mode'    => 'manual',
			'total_amount'       => self::money( $order->get_total() ),
			'external_reference' => self::external_reference( $order ),
			'description'        => 'Pedido #' . $order->get_order_number() . ' — ' . get_bloginfo( 'name' ),
			'payer'              => array_filter( array(
				'email'      => $order->get_billing_email(),
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
			) ),
			'items'              => self::items( $order ),
			'config'             => array( 'payment_method' => self::payment_method_config() ),
		);
		if ( $with_urls ) {
			$body['config']['online'] = array(
				'success_url' => add_query_arg( 'lorie_mp', 'ok', $received ),
				'pending_url' => add_query_arg( 'lorie_mp', 'wait', $received ),
				'failure_url' => add_query_arg( 'lorie_mp', 'fail', $received ),
				'auto_return' => 'approved',
			);
		}
		return $body;
	}

	/** "Impressão digital" do checkout: muda quando muda o valor ou as regras de pagamento. */
	private static function signature( $order ) {
		return md5( self::money( $order->get_total() ) . '|' . wp_json_encode( self::payment_method_config() ) );
	}

	/**
	 * Devolve o endereço do checkout do Mercado Pago para este pedido.
	 * Reaproveita o checkout já aberto se nada mudou; se o valor ou as regras mudaram, cancela o antigo
	 * (para não existir cobrança com regras velhas) e cria outro.
	 *
	 * @return string|WP_Error
	 */
	public static function checkout_url( $order ) {
		$mp_id = (string) $order->get_meta( '_lorie_mp_order_id' );
		$sig   = self::signature( $order );
		if ( $mp_id ) {
			$fresh = (int) $order->get_meta( '_lorie_mp_created' ) > time() - 20 * HOUR_IN_SECONDS;
			$mp    = self::request( 'GET', '/v1/orders/' . rawurlencode( $mp_id ) );
			if ( ! is_wp_error( $mp ) ) {
				$status = (string) ( $mp['status'] ?? '' );
				if ( 'processed' === $status ) {
					self::apply( $order, $mp, 'nova tentativa' );
					return $order->get_checkout_order_received_url();
				}
				$open = in_array( $status, array( 'created', 'action_required' ), true );
				if ( $open && $fresh && $sig === $order->get_meta( '_lorie_mp_sig' ) && $order->get_meta( '_lorie_mp_checkout_url' ) ) {
					return (string) $order->get_meta( '_lorie_mp_checkout_url' );
				}
				if ( $open ) {
					self::cancel_remote( $order, $mp_id );
				}
			}
		}

		$attempt = (int) $order->get_meta( '_lorie_mp_attempt' ) + 1;
		$key     = 'lorie-' . $order->get_id() . '-' . $attempt . '-' . substr( $sig, 0, 12 );
		$mp      = self::request( 'POST', '/v1/orders', self::order_body( $order ), $key );
		// Endereço sem HTTPS (site de testes no computador) pode ser recusado: tenta sem as URLs de retorno.
		if ( is_wp_error( $mp ) && 400 === (int) $mp->get_error_data() && 0 !== strpos( home_url(), 'https://' ) ) {
			self::debug( 'Order recusada com URLs de retorno sem HTTPS (' . $mp->get_error_message() . '); nova tentativa sem elas.' );
			$mp = self::request( 'POST', '/v1/orders', self::order_body( $order, false ), $key . '-n' );
		}
		if ( is_wp_error( $mp ) ) {
			self::debug( 'Falha ao criar a order do pedido ' . $order->get_id() . ': ' . $mp->get_error_message() );
			return $mp;
		}
		if ( empty( $mp['id'] ) || empty( $mp['checkout_url'] ) ) {
			return new WP_Error( 'lorie_mp', 'O Mercado Pago não devolveu o endereço de pagamento.' );
		}

		$history   = (array) $order->get_meta( '_lorie_mp_orders' );
		$history[] = (string) $mp['id'];
		$order->update_meta_data( '_lorie_mp_order_id', (string) $mp['id'] );
		$order->update_meta_data( '_lorie_mp_orders', array_values( array_unique( array_filter( $history ) ) ) );
		$order->update_meta_data( '_lorie_mp_checkout_url', esc_url_raw( $mp['checkout_url'] ) );
		$order->update_meta_data( '_lorie_mp_sig', $sig );
		$order->update_meta_data( '_lorie_mp_attempt', $attempt );
		$order->update_meta_data( '_lorie_mp_created', time() );
		$order->update_meta_data( '_lorie_mp_state', 'created/created' );
		$order->update_meta_data( '_lorie_payment_label', 'Mercado Pago' );
		$order->save();
		lorie_order_log( $order, 'Checkout do Mercado Pago criado (' . $mp['id'] . ').', 0 );
		self::schedule_recheck( $order->get_id(), 1 );
		return (string) $mp['checkout_url'];
	}

	private static function cancel_remote( $order, $mp_id ) {
		$res = self::request( 'POST', '/v1/orders/' . rawurlencode( $mp_id ) . '/cancel', null, 'lorie-cancel-' . $mp_id );
		if ( is_wp_error( $res ) ) {
			self::debug( 'Não foi possível cancelar a order ' . $mp_id . ': ' . $res->get_error_message() );
		}
	}

	/** Pedido cancelado na loja (pela artesã ou por falta de pagamento): o checkout aberto deixa de valer. */
	public static function on_cancelled( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || self::GATEWAY !== $order->get_payment_method() || $order->get_date_paid() ) {
			return;
		}
		$mp_id = (string) $order->get_meta( '_lorie_mp_order_id' );
		if ( $mp_id && in_array( strtok( (string) $order->get_meta( '_lorie_mp_state' ), '/' ), array( 'created', 'action_required' ), true ) ) {
			self::cancel_remote( $order, $mp_id );
		}
	}

	/* ------------------------------------------------------------ Conferir o pagamento */

	/** Pedido da loja ligado a uma order do Mercado Pago. */
	public static function find_order( $mp_id, $external_reference = '' ) {
		$found = wc_get_orders( array( 'limit' => 1, 'meta_query' => array( array( 'key' => '_lorie_mp_order_id', 'value' => $mp_id ) ) ) ); // phpcs:ignore
		if ( $found ) {
			return $found[0];
		}
		// Checkout antigo do mesmo pedido (a cliente tentou de novo e pagou no anterior).
		if ( preg_match( '/^lorie-(\d+)$/', (string) $external_reference, $m ) ) {
			$order = wc_get_order( (int) $m[1] );
			if ( $order && in_array( $mp_id, (array) $order->get_meta( '_lorie_mp_orders' ), true ) ) {
				return $order;
			}
		}
		return null;
	}

	/** Consulta a order na API e aplica o resultado no pedido. */
	public static function sync( $order, $source, $mp_id = '' ) {
		$mp_id = $mp_id ? $mp_id : (string) $order->get_meta( '_lorie_mp_order_id' );
		if ( ! $mp_id ) {
			return new WP_Error( 'lorie_mp', 'Pedido sem checkout do Mercado Pago.' );
		}
		$mp = self::request( 'GET', '/v1/orders/' . rawurlencode( $mp_id ) );
		if ( is_wp_error( $mp ) ) {
			return $mp;
		}
		return self::apply( $order, $mp, $source );
	}

	/** Como a cliente pagou, em palavras ("Pix", "Cartão de crédito em 3x"). */
	public static function label( $mp ) {
		foreach ( (array) ( $mp['transactions']['payments'] ?? array() ) as $p ) {
			$type = (string) ( $p['payment_method']['type'] ?? '' );
			$n    = (int) ( $p['payment_method']['installments'] ?? 1 );
			if ( 'bank_transfer' === $type ) {
				return 'Pix';
			}
			if ( 'credit_card' === $type ) {
				return 'Cartão de crédito' . ( $n > 1 ? ' em ' . $n . 'x' : ' à vista' );
			}
			if ( 'account_money' === $type ) {
				return 'Saldo Mercado Pago';
			}
			if ( $type ) {
				return 'Mercado Pago (' . sanitize_text_field( $type ) . ')';
			}
		}
		return 'Mercado Pago';
	}

	/**
	 * Aplica no pedido o estado devolvido pela API. É a única função que marca um pedido como pago.
	 * Uma trava curta impede que o aviso e o retorno da cliente façam isso ao mesmo tempo.
	 *
	 * @return string Estado aplicado ("status/status_detail").
	 */
	public static function apply( $order, $mp, $source ) {
		$mp_id  = (string) ( $mp['id'] ?? '' );
		$status = (string) ( $mp['status'] ?? '' );
		$state  = $status . '/' . ( $mp['status_detail'] ?? '' );
		$lock   = 'lorie_mp_lock_' . $order->get_id();
		$tries  = 0;
		while ( ! add_option( $lock, time(), '', false ) ) {
			if ( (int) get_option( $lock ) < time() - 30 || ++$tries > 20 ) {
				update_option( $lock, time(), false );
				break;
			}
			usleep( 250000 );
			wp_cache_delete( $lock, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		try {
			$order = wc_get_order( $order->get_id() ); // estado mais recente, já com a trava
			if ( self::external_reference( $order ) !== (string) ( $mp['external_reference'] ?? '' ) ) {
				self::debug( 'Order ' . $mp_id . ' ignorada: referência não confere com o pedido ' . $order->get_id() . '.' );
				return $state;
			}
			$current = (string) $order->get_meta( '_lorie_mp_order_id' );
			$is_main = $mp_id === $current;

			if ( 'processed' === $status ) {
				if ( $order->get_date_paid() ) {
					// Já pago: aviso repetido não faz nada; pagamento em OUTRO checkout é cobrança em dobro.
					if ( $mp_id !== (string) $order->get_transaction_id() && ! in_array( $mp_id, (array) $order->get_meta( '_lorie_mp_dupes' ), true ) ) {
						$order->update_meta_data( '_lorie_mp_dupes', array_merge( (array) $order->get_meta( '_lorie_mp_dupes' ), array( $mp_id ) ) );
						$order->save();
						lorie_order_log( $order, 'ATENÇÃO: pagamento em duplicidade no Mercado Pago (' . $mp_id . '). Devolva esse valor pelo painel do Mercado Pago.', 0 );
					} elseif ( $is_main && 'partially_refunded' === ( $mp['status_detail'] ?? '' ) && $state !== $order->get_meta( '_lorie_mp_state' ) ) {
						$order->update_meta_data( '_lorie_mp_state', $state );
						$order->save();
						lorie_order_log( $order, 'Mercado Pago informou reembolso parcial deste pedido.', 0 );
					}
					return $state;
				}
				$paid = self::cents( $mp['total_paid_amount'] ?? 0 );
				if ( $paid < self::cents( $order->get_total() ) || ( ! empty( $mp['currency'] ) && 'BRL' !== $mp['currency'] ) ) {
					if ( $state . '!' !== $order->get_meta( '_lorie_mp_state' ) ) {
						$order->update_meta_data( '_lorie_mp_state', $state . '!' );
						$order->save();
						$order->update_status( 'on-hold', 'Valor pago no Mercado Pago diferente do total do pedido.' );
						lorie_order_log( $order, 'ATENÇÃO: o Mercado Pago informou R$ ' . number_format( $paid / 100, 2, ',', '.' ) . ' pagos, diferente do total do pedido. Confira antes de produzir.', 0 );
					}
					return $state;
				}
				$order->set_payment_method( self::GATEWAY );
				$order->set_payment_method_title( 'Mercado Pago' );
				$order->update_meta_data( '_lorie_mp_order_id', $mp_id );
				$order->update_meta_data( '_lorie_mp_state', $state );
				$order->update_meta_data( '_lorie_payment_label', self::label( $mp ) );
				$order->update_meta_data( '_lorie_mp_payments', array_values( array_filter( array_map( fn( $p ) => (string) ( $p['id'] ?? '' ), (array) ( $mp['transactions']['payments'] ?? array() ) ) ) ) );
				$order->save();
				lorie_order_log( $order, 'Pagamento confirmado pelo Mercado Pago: ' . self::label( $mp ) . ' (' . $source . ').', 0 );
				$order->payment_complete( $mp_id );
				return $state;
			}

			if ( ! $is_main || $state === $order->get_meta( '_lorie_mp_state' ) ) {
				return $state; // checkout antigo sem pagamento, ou nada mudou desde a última consulta
			}
			$order->update_meta_data( '_lorie_mp_state', $state );
			$order->save();

			if ( 'refunded' === $status ) {
				self::finish_refund( $order );
			} elseif ( 'charged_back' === $status ) {
				lorie_order_log( $order, 'ATENÇÃO: a cliente contestou a compra no cartão (chargeback). Acompanhe pelo painel do Mercado Pago.', 0 );
				$order->add_order_note( 'Contestação (chargeback) informada pelo Mercado Pago.' );
			} elseif ( in_array( $status, array( 'action_required', 'processing' ), true ) ) {
				$order->add_order_note( 'Mercado Pago: pagamento iniciado, aguardando conclusão (' . $state . ').' );
			} elseif ( in_array( $status, array( 'failed', 'canceled' ), true ) && ! $order->get_date_paid() ) {
				$order->add_order_note( 'Mercado Pago: pagamento não concluído (' . $state . ').' );
			}
			return $state;
		} finally {
			delete_option( $lock );
		}
	}

	/* ------------------------------------------------------------ Aviso do Mercado Pago (webhook) */

	/** Confere a assinatura do aviso: HMAC-SHA256 de "id:…;request-id:…;ts:…;" com a assinatura secreta. */
	public static function valid_signature( $signature, $request_id, $data_id, $secret ) {
		$ts = '';
		$v1 = '';
		foreach ( explode( ',', (string) $signature ) as $part ) {
			$kv = array_map( 'trim', explode( '=', $part, 2 ) );
			if ( 2 === count( $kv ) ) {
				if ( 'ts' === $kv[0] ) {
					$ts = $kv[1];
				} elseif ( 'v1' === $kv[0] ) {
					$v1 = $kv[1];
				}
			}
		}
		if ( '' === $ts || '' === $v1 || '' === (string) $secret ) {
			return false;
		}
		$manifest = '';
		if ( '' !== (string) $data_id ) {
			$manifest .= 'id:' . strtolower( (string) $data_id ) . ';';
		}
		if ( '' !== (string) $request_id ) {
			$manifest .= 'request-id:' . $request_id . ';';
		}
		$manifest .= 'ts:' . $ts . ';';
		return hash_equals( hash_hmac( 'sha256', $manifest, (string) $secret ), strtolower( $v1 ) );
	}

	public static function webhook() {
		$body = json_decode( (string) file_get_contents( 'php://input' ), true );
		list( $code, $text ) = self::handle_webhook(
			wp_unslash( $_GET ), // phpcs:ignore
			is_array( $body ) ? $body : array(),
			sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ?? '' ) ),
			sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUEST_ID'] ?? '' ) )
		);
		status_header( $code );
		nocache_headers();
		exit( esc_html( $text ) );
	}

	/**
	 * Trata um aviso. Devolve array( código HTTP, texto ): 200 encerra o assunto; 401 = assinatura
	 * inválida; 500 pede ao Mercado Pago para reenviar mais tarde.
	 */
	public static function handle_webhook( $query, $body, $signature, $request_id ) {
		// O PHP troca o ponto de "data.id" por sublinhado.
		$data_id = sanitize_text_field( (string) ( $query['data_id'] ?? ( $query['data.id'] ?? '' ) ) );
		$type    = sanitize_key( (string) ( $query['type'] ?? ( $body['type'] ?? '' ) ) );
		$secret  = self::webhook_secret();
		if ( '' !== $secret && ! self::valid_signature( $signature, $request_id, $data_id, $secret ) ) {
			self::debug( 'Aviso recusado: assinatura inválida.' );
			return array( 401, 'assinatura invalida' );
		}
		if ( '' === $data_id ) {
			$data_id = sanitize_text_field( (string) ( $body['data']['id'] ?? '' ) );
		}
		if ( 'order' !== $type || '' === $data_id || ! self::has_credentials() ) {
			return array( 200, 'ignorado' );
		}
		// O conteúdo do aviso nunca é usado: a order é consultada na API, que é a fonte da verdade.
		$mp = self::request( 'GET', '/v1/orders/' . rawurlencode( $data_id ) );
		if ( is_wp_error( $mp ) ) {
			// 404: order de outro sistema ou ambiente, não adianta reenviar. Outros erros: tentar de novo.
			return 404 === (int) $mp->get_error_data() ? array( 200, 'order desconhecida' ) : array( 500, 'consulta falhou' );
		}
		$order = self::find_order( (string) ( $mp['id'] ?? $data_id ), (string) ( $mp['external_reference'] ?? '' ) );
		if ( ! $order ) {
			return array( 200, 'pedido desconhecido' );
		}
		self::apply( $order, $mp, 'aviso do Mercado Pago' );
		return array( 200, 'ok' );
	}

	/* ------------------------------------------------------------ Volta da cliente ao site */

	/**
	 * Página "pedido recebido" de um pedido do Mercado Pago ainda sem pagamento: consulta a API antes
	 * de montar a página. Os parâmetros que o Mercado Pago põe na URL não valem como prova.
	 */
	public static function handle_return() {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}
		global $wp;
		$order = wc_get_order( absint( $wp->query_vars['order-received'] ?? 0 ) );
		$key   = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) ); // phpcs:ignore
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) || self::GATEWAY !== $order->get_payment_method() ) {
			return;
		}
		$how  = sanitize_key( $_GET['lorie_mp'] ?? '' ); // phpcs:ignore
		$seen = 'lorie_mp_seen_' . $order->get_id();
		// Na volta do Mercado Pago consulta sempre; em recargas da página, no máximo a cada 10 s.
		if ( ! $order->get_date_paid() && $order->get_meta( '_lorie_mp_order_id' ) && ( $how || ! get_transient( $seen ) ) ) {
			set_transient( $seen, 1, 10 );
			self::sync( $order, $how ? 'retorno da cliente' : 'página do pedido' );
			$order = wc_get_order( $order->get_id() );
		}
		if ( ! $how ) {
			return;
		}
		if ( 'fail' === $how && ! $order->get_date_paid() && $order->needs_payment() ) {
			wc_add_notice( 'O pagamento não foi concluído. Você pode tentar de novo ou escolher outra forma de pagamento.', 'error' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	/** Aviso na página do pedido enquanto o pagamento não foi confirmado. */
	public static function thankyou( $order_id ) {
		static $done = array();
		$order = wc_get_order( $order_id );
		if ( ! $order || self::GATEWAY !== $order->get_payment_method() || $order->get_date_paid() || isset( $done[ $order_id ] ) ) {
			return;
		}
		$done[ $order_id ] = true;
		if ( ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			return;
		}
		$waiting = in_array( strtok( (string) $order->get_meta( '_lorie_mp_state' ), '/' ), array( 'action_required', 'processing' ), true );
		?>
		<section class="lorie-paywait" data-lorie-paywait>
			<h2><?php echo $waiting ? 'Aguardando o pagamento' : 'Pagamento ainda não concluído'; ?></h2>
			<?php if ( $waiting ) : ?>
				<p>Assim que o Mercado Pago confirmar, o pedido <strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong> entra em produção e você recebe um e-mail. Se pagou por Pix, a confirmação costuma levar poucos segundos.</p>
			<?php else : ?>
				<p>Ainda não recebemos o pagamento do pedido <strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong>. Nada foi cobrado até agora.</p>
			<?php endif; ?>
			<?php if ( $order->needs_payment() ) : ?>
				<a class="btn btn--primary" href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php echo $waiting ? 'Voltar ao pagamento' : 'Pagar agora'; ?></a>
			<?php endif; ?>
		</section>
		<script>
		/* Recarrega algumas vezes, para a página mudar sozinha quando o pagamento cair. */
		(function () {
			try {
				var k = 'lorieMpWait<?php echo (int) $order_id; ?>', n = parseInt(sessionStorage.getItem(k) || '0', 10);
				if (document.querySelector('.woocommerce-order') && n < 12) setTimeout(function () { sessionStorage.setItem(k, n + 1); location.reload(); }, 15000);
			} catch (e) {}
		})();
		</script>
		<?php
	}

	/* ------------------------------------------------------------ Reconferência agendada */

	/** Rede de segurança caso o aviso do Mercado Pago não chegue: reconfere em 10 min, 1 h, 6 h e 24 h. */
	private static function schedule_recheck( $order_id, $round ) {
		$delays = array( 1 => 10 * MINUTE_IN_SECONDS, 2 => HOUR_IN_SECONDS, 3 => 6 * HOUR_IN_SECONDS, 4 => DAY_IN_SECONDS );
		if ( isset( $delays[ $round ] ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delays[ $round ], self::RECHECK, array( (int) $order_id, (int) $round ), 'lorie' );
		}
	}

	public static function recheck( $order_id, $round = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || self::GATEWAY !== $order->get_payment_method() || ! self::has_credentials() ) {
			return;
		}
		$refunding = 'refunding' === $order->get_meta( '_lorie_pay_status' );
		if ( $order->get_date_paid() && ! $refunding ) {
			return;
		}
		$state = self::sync( $order, 'reconferência automática' );
		$order = wc_get_order( $order_id );
		$open  = ! is_wp_error( $state ) && in_array( strtok( $state, '/' ), array( 'created', 'action_required', 'processing' ), true );
		if ( is_wp_error( $state ) || ( $open && ! $order->get_date_paid() ) || 'refunding' === $order->get_meta( '_lorie_pay_status' ) ) {
			self::schedule_recheck( $order_id, (int) $round + 1 );
		}
	}

	/* ------------------------------------------------------------ Reembolso */

	/**
	 * Pede o reembolso ao Mercado Pago. Chamado pelo WooCommerce a partir de Lorie_Refunds (que já
	 * cuida da confirmação explícita, da trava contra clique duplo e do histórico).
	 *
	 * @return true|WP_Error
	 */
	public static function refund( $order, $amount ) {
		$mp_id = (string) $order->get_transaction_id();
		if ( 0 !== strpos( $mp_id, 'ORD' ) ) {
			$mp_id = (string) $order->get_meta( '_lorie_mp_order_id' );
		}
		if ( ! $mp_id ) {
			return new WP_Error( 'lorie_mp', 'Este pedido não tem pagamento no Mercado Pago.' );
		}
		$amount = (float) $amount;
		$full   = self::cents( $amount ) >= self::cents( $order->get_total() );
		$body   = null;
		if ( ! $full ) {
			$pay = (array) $order->get_meta( '_lorie_mp_payments' );
			if ( ! $pay ) {
				return new WP_Error( 'lorie_mp', 'Não encontrei a transação para o reembolso parcial; faça pelo painel do Mercado Pago.' );
			}
			$body = array( 'transactions' => array( array( 'id' => $pay[0], 'amount' => self::money( $amount ) ) ) );
		}
		// Mesma chave para o mesmo pedido e valor: repetir a chamada não gera um segundo reembolso.
		$key = 'lorie-refund-' . $order->get_id() . '-' . self::cents( $amount ) . '-' . count( $order->get_refunds() );
		$res = self::request( 'POST', '/v1/orders/' . rawurlencode( $mp_id ) . '/refund', $body, $key );
		if ( is_wp_error( $res ) ) {
			self::debug( 'Reembolso recusado para o pedido ' . $order->get_id() . ': ' . $res->get_error_message() );
			return $res;
		}
		$done = 'refunded' === ( $res['status'] ?? '' ) || 'partially_refunded' === ( $res['status_detail'] ?? '' );
		// Enquanto o Mercado Pago não disser "reembolsado", o pedido fica "em processamento".
		$order->update_meta_data( '_lorie_refund_async', $done ? 'no' : 'yes' );
		$order->save();
		if ( ! $done ) {
			self::schedule_recheck( $order->get_id(), 1 );
		}
		return true;
	}

	/** O Mercado Pago confirmou o reembolso total: fecha o estado financeiro do pedido. */
	private static function finish_refund( $order ) {
		$left = (float) $order->get_total() - (float) $order->get_total_refunded();
		if ( $left > 0.009 ) {
			// Reembolso feito direto no painel do Mercado Pago: registra na loja sem cobrar de novo o provedor.
			wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => $left, 'reason' => 'Reembolso feito no Mercado Pago', 'refund_payment' => false, 'restock_items' => true ) );
			$order = wc_get_order( $order->get_id() );
		}
		if ( 'refunded' !== $order->get_meta( '_lorie_pay_status' ) ) {
			$order->update_meta_data( '_lorie_pay_status', 'refunded' );
			$order->update_meta_data( '_lorie_refund_async', 'no' );
			$order->save();
			lorie_order_log( $order, 'Reembolso confirmado pelo Mercado Pago.', 0 );
		}
	}
}
