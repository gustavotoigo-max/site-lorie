<?php
/**
 * Pix direto pela chave da artesã (sem intermediário e sem taxa).
 *
 * O site só mostra a chave, o QR Code e o "copia e cola" com o valor do pedido; o dinheiro cai
 * direto na conta dela. Como não há aviso automático do banco, o pedido fica "Aguardando Pix"
 * até a artesã conferir o extrato e confirmar o recebimento em Lorié › Encomendas.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Pix {

	const GATEWAY = 'lorie_pix';

	public static function init() {
		add_action( 'woocommerce_thankyou_' . self::GATEWAY, array( __CLASS__, 'thankyou' ), 1 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'thankyou' ), 1 );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email' ), 10, 3 );
		add_action( 'wp_ajax_lorie_pix_action', array( __CLASS__, 'ajax_action' ) );
	}

	public static function key_types() {
		return array(
			'cpf'    => 'CPF',
			'cnpj'   => 'CNPJ',
			'phone'  => 'Celular',
			'email'  => 'E-mail',
			'random' => 'Chave aleatória',
		);
	}

	/** Chave no formato exigido pelo Banco Central para cada tipo; vazio se for inválida. */
	public static function normalize_key( $type, $key ) {
		$key = trim( (string) $key );
		switch ( $type ) {
			case 'cpf':
				$d = lorie_digits( $key );
				return 11 === strlen( $d ) && lorie_valid_cpf( $d ) ? $d : '';
			case 'cnpj':
				$d = lorie_digits( $key );
				return 14 === strlen( $d ) ? $d : '';
			case 'phone':
				$d = lorie_digits( $key );
				if ( 0 === strpos( $d, '55' ) && strlen( $d ) >= 12 ) {
					$d = substr( $d, 2 );
				}
				return in_array( strlen( $d ), array( 10, 11 ), true ) ? '+55' . $d : '';
			case 'email':
				$e = strtolower( $key );
				return is_email( $e ) && strlen( $e ) <= 77 ? $e : '';
			case 'random':
				$k = strtolower( $key );
				return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $k ) ? $k : '';
		}
		return '';
	}

	/** Chave como a cliente está acostumada a ver (com pontos, traços e parênteses). */
	public static function display_key( $type, $key ) {
		if ( 'cpf' === $type ) {
			return lorie_format_cpf( $key );
		}
		if ( 'cnpj' === $type && 14 === strlen( $key ) ) {
			return preg_replace( '/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $key );
		}
		if ( 'phone' === $type ) {
			return lorie_format_phone( substr( $key, 3 ) );
		}
		return $key;
	}

	/** Dados do recebedor prontos para uso, ou null quando o Pix direto não está configurado. */
	public static function receiver() {
		$s   = Lorie_Payments::get();
		$key = self::normalize_key( $s['pix_key_type'], $s['pix_key'] );
		if ( ! $key || ! trim( $s['pix_name'] ) ) {
			return null;
		}
		return array(
			'type' => $s['pix_key_type'],
			'key'  => $key,
			'name' => trim( $s['pix_name'] ),
			'city' => trim( $s['pix_city'] ) ? trim( $s['pix_city'] ) : 'Brasil',
		);
	}

	public static function is_ready() {
		$s = Lorie_Payments::get();
		return ! empty( $s['pix_direct_enabled'] ) && null !== self::receiver();
	}

	/** Texto sem acentos e sem símbolos, como o padrão do QR Code pede para nome e cidade. */
	private static function plain( $text, $max ) {
		$text = strtoupper( remove_accents( (string) $text ) );
		$text = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^A-Z0-9 ]/', ' ', $text ) ) );
		return trim( substr( $text, 0, $max ) );
	}

	private static function field( $id, $value ) {
		return $id . str_pad( (string) strlen( $value ), 2, '0', STR_PAD_LEFT ) . $value;
	}

	/** CRC16-CCITT (polinômio 0x1021, valor inicial 0xFFFF), exigido no fim do código. */
	public static function crc16( $data ) {
		$crc = 0xFFFF;
		$len = strlen( $data );
		for ( $i = 0; $i < $len; $i++ ) {
			$crc ^= ord( $data[ $i ] ) << 8;
			for ( $b = 0; $b < 8; $b++ ) {
				$crc = ( $crc & 0x8000 ) ? ( ( $crc << 1 ) ^ 0x1021 ) : ( $crc << 1 );
				$crc &= 0xFFFF;
			}
		}
		return strtoupper( str_pad( dechex( $crc ), 4, '0', STR_PAD_LEFT ) );
	}

	/**
	 * Monta o "Pix copia e cola" (BR Code estático do Banco Central) com o valor do pedido.
	 * $name e $city já saem sem acento; $txid identifica o pedido no extrato (até 25 letras/números).
	 */
	public static function payload( $key, $name, $city, $amount, $txid = '' ) {
		$txid    = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $txid ), 0, 25 );
		$account = self::field( '00', 'br.gov.bcb.pix' ) . self::field( '01', $key );
		$code    = self::field( '00', '01' )
			. self::field( '26', $account )
			. self::field( '52', '0000' )
			. self::field( '53', '986' );
		if ( (float) $amount > 0 ) {
			$code .= self::field( '54', number_format( (float) $amount, 2, '.', '' ) );
		}
		$code .= self::field( '58', 'BR' )
			. self::field( '59', self::plain( $name, 25 ) )
			. self::field( '60', self::plain( $city, 15 ) )
			. self::field( '62', self::field( '05', $txid ? $txid : '***' ) )
			. '6304';
		return $code . self::crc16( $code );
	}

	/** Código do pedido: é gravado no próprio pedido, para não mudar se a chave for trocada depois. */
	public static function order_payload( $order ) {
		$saved = $order->get_meta( '_lorie_pix_code' );
		if ( $saved ) {
			return $saved;
		}
		$r = self::receiver();
		return $r ? self::payload( $r['key'], $r['name'], $r['city'], $order->get_total(), 'LORIE' . $order->get_id() ) : '';
	}

	public static function awaiting( $order ) {
		return $order && self::GATEWAY === $order->get_payment_method() && $order->has_status( 'on-hold' ) && ! $order->is_paid();
	}

	/* ------------------------------------------------------------ Cliente */

	/** Quadro com QR Code, copia e cola e chave, na página "pedido recebido" e em Minha conta › pedido. */
	public static function thankyou( $order_id ) {
		static $done = array();
		$order = wc_get_order( $order_id );
		if ( ! self::awaiting( $order ) || isset( $done[ $order_id ] ) ) {
			return;
		}
		$done[ $order_id ] = true;
		$code = self::order_payload( $order );
		if ( ! $code ) {
			return;
		}
		$key   = $order->get_meta( '_lorie_pix_key' );
		$name  = $order->get_meta( '_lorie_pix_name' );
		$total = html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ), ENT_QUOTES, 'UTF-8' );
		$wa    = lorie_whatsapp_url( 'Olá! Fiz o Pix do pedido #' . $order->get_order_number() . ' (' . $total . '). Segue o comprovante.' );

		wp_enqueue_script( 'lorie-qrcode', LORIE_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'lorie-pix', LORIE_URL . 'assets/js/pix.js', array( 'lorie-qrcode' ), LORIE_VERSION, true );
		?>
		<section class="lorie-pix" data-lorie-pix="<?php echo esc_attr( $code ); ?>">
			<h2>Falta só o Pix</h2>
			<p class="lorie-pix__lead">Pague <strong><?php echo esc_html( $total ); ?></strong> pelo app do seu banco. O pedido <strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong> entra em produção assim que a artesã conferir o pagamento.</p>
			<div class="lorie-pix__grid">
				<div class="lorie-pix__qr" data-pix-qr aria-label="QR Code do Pix"></div>
				<div class="lorie-pix__steps">
					<ol>
						<li>Abra o app do banco e escolha <strong>Pix › Ler QR Code</strong> ou <strong>Pix copia e cola</strong>.</li>
						<li>Confira o valor e o nome <?php echo $name ? '<strong>' . esc_html( $name ) . '</strong>' : 'do recebedor'; ?> antes de confirmar.</li>
						<li>Envie o comprovante pelo WhatsApp para agilizar.</li>
					</ol>
					<label class="lorie-pix__label" for="lorie-pix-code">Pix copia e cola</label>
					<div class="lorie-pix__copy">
						<input type="text" id="lorie-pix-code" readonly value="<?php echo esc_attr( $code ); ?>">
						<button type="button" class="lorie-btn" data-pix-copy>Copiar código</button>
					</div>
					<?php if ( $key ) : ?>
						<p class="lorie-pix__key">Ou use a chave: <strong><?php echo esc_html( $key ); ?></strong></p>
					<?php endif; ?>
					<a class="lorie-btn lorie-btn--whatsapp" target="_blank" rel="noopener" href="<?php echo esc_url( $wa ); ?>">Enviar comprovante no WhatsApp</a>
				</div>
			</div>
		</section>
		<?php
	}

	/** O mesmo aviso, em texto, no e-mail "pedido recebido" (sem QR Code: muitos e-mails bloqueiam imagens). */
	public static function email( $order, $sent_to_admin, $plain_text ) {
		if ( $sent_to_admin || ! self::awaiting( $order ) ) {
			return;
		}
		$code = self::order_payload( $order );
		if ( ! $code ) {
			return;
		}
		$key = $order->get_meta( '_lorie_pix_key' );
		if ( $plain_text ) {
			echo "\nFalta só o Pix. Copie o código abaixo e cole no app do seu banco (Pix copia e cola):\n" . $code . "\n" . ( $key ? 'Ou use a chave: ' . $key . "\n" : '' ) . "\n"; // phpcs:ignore
			return;
		}
		echo '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;"><tr><td style="background:#F4ECE1;border-radius:16px;padding:18px 20px;font-size:15px;line-height:1.55;color:#2B201A;">';
		echo '<p style="margin:0 0 4px;font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:#7A6A5E;">Valor do Pix</p>';
		echo '<p style="margin:0 0 14px;font-size:24px;font-weight:600;line-height:1.2;">R$&nbsp;' . esc_html( number_format( (float) $order->get_total(), 2, ',', '.' ) ) . '</p>';
		echo '<p style="margin:0 0 8px;">No app do seu banco, escolha <strong style="font-weight:600;">Pix copia e cola</strong> e cole este código:</p>';
		echo '<p style="margin:0;padding:12px 14px;background:#FFFDF9;border:1px dashed #B88A3E;border-radius:12px;word-break:break-all;font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.5;">' . esc_html( $code ) . '</p>';
		if ( $key ) {
			echo '<p style="margin:12px 0 0;font-size:14px;color:#7A6A5E;">Ou faça o Pix para a chave <strong style="font-weight:600;color:#2B201A;">' . esc_html( $key ) . '</strong>.</p>';
		}
		echo '</td></tr></table>';
	}

	/* ------------------------------------------------------------ Painel */

	/** Pedidos esperando a artesã conferir o Pix, do mais antigo para o mais novo. */
	public static function awaiting_orders() {
		return wc_get_orders( array( 'status' => 'on-hold', 'payment_method' => self::GATEWAY, 'limit' => 100, 'orderby' => 'date', 'order' => 'ASC' ) );
	}

	/** Botões do painel: "Recebi o Pix" e "Não recebi, cancelar". */
	public static function ajax_action() {
		check_ajax_referer( 'lorie_admin', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 );
		}
		$order = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
		$do    = sanitize_key( $_POST['do'] ?? '' );
		if ( ! $order || self::GATEWAY !== $order->get_payment_method() ) {
			wp_send_json_error( array( 'message' => 'Pedido não encontrado.' ) );
		}
		// Idempotência: um segundo clique (ou outra aba) encontra o pedido já resolvido e não repete nada.
		if ( ! self::awaiting( $order ) ) {
			wp_send_json_success( array( 'message' => 'Este pedido já foi resolvido.' ) );
		}
		if ( 'confirm' === $do ) {
			lorie_order_log( $order, 'Pix direto conferido e confirmado pela artesã.' );
			$order->payment_complete( 'PIX-' . $order->get_id() . '-' . time() );
			wp_send_json_success( array( 'message' => 'Pagamento confirmado. O pedido foi para "Novos".' ) );
		}
		if ( 'cancel' === $do ) {
			lorie_order_log( $order, 'Pix direto não recebido: pedido cancelado pela artesã.' );
			$order->update_status( 'cancelled', 'Pix não recebido.' );
			wp_send_json_success( array( 'message' => 'Pedido cancelado. As peças voltaram para o estoque.' ) );
		}
		wp_send_json_error( array( 'message' => 'Ação desconhecida.' ) );
	}
}
