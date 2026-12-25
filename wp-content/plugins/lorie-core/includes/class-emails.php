<?php
/**
 * E-mails da loja: o fluxo completo de uma loja online (cadastro, pagamento, produção, envio e
 * pós-venda) com o visual da marca. Liga/desliga, prévia e envio de teste em Lorié › E-mails.
 *
 * Os e-mails de pedido para a cliente são montados aqui (e os equivalentes do WooCommerce ficam
 * desligados, para nada chegar em dobro). Os demais e-mails do WooCommerce (aviso de pedido novo
 * para a loja, nota ao cliente, troca de senha) continuam dele, mas usam o mesmo cabeçalho,
 * rodapé e cores: ver templates/emails/.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lorie_Emails {

	const OPTION   = 'lorie_emails';
	const REMINDER = 'lorie_email_reminder';
	const SENT     = '_lorie_emails_sent';

	/** E-mails do WooCommerce que este fluxo substitui. */
	const REPLACED = array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_refunded_order', 'customer_partially_refunded_order', 'customer_failed_order', 'customer_cancelled_order', 'customer_new_account', 'new_order', 'cancelled_order', 'failed_order' );

	const INK   = '#2B201A';
	const MUTED = '#7A6A5E';
	const GOLD  = '#B88A3E';
	const GOLDD = '#8E6527';
	const CREAM = '#FBF6EF';
	const LINEN = '#F4ECE1';
	const SAND  = '#E9DCCB';
	const WHITE = '#FFFDF9';
	const SANS  = "'Jost','Helvetica Neue',Helvetica,Arial,sans-serif";
	const SERIF = "'Cormorant Garamond',Georgia,'Times New Roman',serif";

	public static function init() {
		add_filter( 'woocommerce_locate_template', array( __CLASS__, 'locate' ), 10, 2 );
		foreach ( self::REPLACED as $id ) {
			add_filter( 'woocommerce_email_enabled_' . $id, '__return_false' );
		}

		add_action( 'woocommerce_created_customer', array( __CLASS__, 'on_customer' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status' ), 20, 4 );
		add_action( 'woocommerce_order_partially_refunded', array( __CLASS__, 'on_partial_refund' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'schedule_reminder' ), 20 );
		add_action( self::REMINDER, array( __CLASS__, 'reminder' ) );
		add_action( 'lorie_newsletter_subscribed', array( __CLASS__, 'on_newsletter' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_unsubscribe' ), 1 );

		add_action( 'admin_post_lorie_save_emails', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_lorie_email_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_lorie_email_test', array( __CLASS__, 'test' ) );
	}

	/* ------------------------------------------------------------------ Fluxo */

	/** Todos os e-mails do fluxo, na ordem em que a cliente os recebe. */
	public static function flow() {
		return array(
			'boas_vindas'   => array( 'group' => 'Cadastro e acesso', 'label' => 'Boas-vindas', 'when' => 'Assim que a cliente cria o cadastro, pelo formulário ou pelo Google.' ),
			'link_acesso'   => array( 'group' => 'Cadastro e acesso', 'label' => 'Link de acesso', 'when' => 'Quando a cliente pede para entrar na conta. Fica sempre ligado: é assim que ela entra sem senha.', 'locked' => true ),
			'newsletter'    => array( 'group' => 'Cadastro e acesso', 'label' => 'Entrou na lista de novidades', 'when' => 'Quando alguém deixa o e-mail em "Receba novidades". Leva o link para sair da lista.' ),
			'aguardando'    => array( 'group' => 'Pedido e pagamento', 'label' => 'Pedido recebido, aguardando pagamento', 'when' => 'Logo depois da compra com Pix direto, com o código copia e cola.' ),
			'lembrete'      => array( 'group' => 'Pedido e pagamento', 'label' => 'Lembrete de pagamento', 'when' => 'Uma única vez, se o pagamento não chegar: 20 minutos depois no Mercado Pago, 24 horas depois no Pix direto.' ),
			'pago'          => array( 'group' => 'Pedido e pagamento', 'label' => 'Pagamento confirmado', 'when' => 'Quando o pagamento é aprovado (ou quando você confirma o Pix direto).' ),
			'falhou'        => array( 'group' => 'Pedido e pagamento', 'label' => 'Pagamento não aprovado', 'when' => 'Quando o pagamento é recusado. Leva o botão para tentar de novo.' ),
			'cancelado'     => array( 'group' => 'Pedido e pagamento', 'label' => 'Pedido cancelado', 'when' => 'Quando o pedido é cancelado, por você ou por falta de pagamento.' ),
			'reembolso'     => array( 'group' => 'Pedido e pagamento', 'label' => 'Reembolso feito', 'when' => 'Quando um reembolso, total ou parcial, é concluído.' ),
			'producao'      => array( 'group' => 'Produção e entrega', 'label' => 'Entrou em produção', 'when' => 'Quando você move o pedido para "Em produção".' ),
			'pronto'        => array( 'group' => 'Produção e entrega', 'label' => 'Pronto para retirada', 'when' => 'Quando o pedido fica pronto e a cliente escolheu retirar com você.' ),
			'enviado'       => array( 'group' => 'Produção e entrega', 'label' => 'Pedido enviado', 'when' => 'Quando você marca o pedido como enviado, com o código de rastreio.' ),
			'entregue'      => array( 'group' => 'Produção e entrega', 'label' => 'Pedido entregue', 'when' => 'Quando o pedido é concluído. Convida a cliente a avaliar a peça.' ),
			'loja_novo'     => array( 'group' => 'Avisos para você', 'label' => 'Novo pedido na loja', 'when' => 'Para o e-mail de contato da loja, a cada pedido novo (pago ou aguardando o Pix).', 'store' => true ),
			'loja_problema' => array( 'group' => 'Avisos para você', 'label' => 'Pedido cancelado ou pagamento recusado', 'when' => 'Para o e-mail de contato da loja, quando o pagamento é recusado ou um pedido já aceito é cancelado.', 'store' => true ),
		);
	}

	public static function enabled( $key ) {
		$flow = self::flow();
		if ( ! isset( $flow[ $key ] ) ) {
			return false;
		}
		if ( ! empty( $flow[ $key ]['locked'] ) ) {
			return true;
		}
		$opt = (array) get_option( self::OPTION, array() );
		return 'no' !== ( $opt[ $key ] ?? 'yes' );
	}

	/** Os avisos para a loja vão para o "E-mail de contato" de Lorié › Configurações. */
	public static function store_recipient( $recipient = '' ) {
		$contact = lorie_get( 'email_contact' );
		return is_email( $contact ) ? $contact : ( $recipient ? $recipient : get_option( 'admin_email' ) );
	}

	/* ------------------------------------------------------------------ Gatilhos */

	public static function on_customer( $customer_id ) {
		$user = get_userdata( $customer_id );
		if ( $user ) {
			self::dispatch( 'boas_vindas', array( 'user' => $user ) );
		}
	}

	public static function on_status( $order_id, $from, $to, $order ) {
		$map = array(
			'on-hold'          => 'aguardando',
			'processing'       => 'pago',
			'failed'           => 'falhou',
			'cancelled'        => 'cancelado',
			'refunded'         => 'reembolso',
			'lorie-production' => 'producao',
			'lorie-ready'      => 'pronto',
			'lorie-shipped'    => 'enviado',
			'completed'        => 'entregue',
		);
		if ( ! $order ) {
			return;
		}
		self::notify_store( $order, $from, $to );
		if ( ! isset( $map[ $to ] ) ) {
			return;
		}
		$key = $map[ $to ];
		// "Em espera" no Mercado Pago é conferência interna (valor diferente), não um pedido de pagamento.
		if ( 'aguardando' === $key && ( $order->is_paid() || $order->get_date_paid() || Lorie_MercadoPago::GATEWAY === $order->get_payment_method() ) ) {
			return;
		}
		if ( 'pronto' === $key && ! self::is_pickup( $order ) ) {
			return;
		}
		self::dispatch_once( $order, $key, $key );
	}

	/** Avisos para a loja: pedido novo (uma vez só), pagamento recusado e cancelamento de pedido já aceito. */
	private static function notify_store( $order, $from, $to ) {
		if ( in_array( $to, array( 'on-hold', 'processing', 'completed' ), true ) ) {
			self::dispatch_once( $order, 'loja_novo', 'loja_novo' );
		} elseif ( 'failed' === $to ) {
			self::dispatch_once( $order, 'loja_problema', 'loja_falhou', array( 'problem' => 'failed' ) );
		} elseif ( 'cancelled' === $to && ! in_array( $from, array( 'pending', 'failed', 'checkout-draft' ), true ) ) {
			// Pedido abandonado sem pagar é cancelado sozinho pela loja: não vira aviso.
			self::dispatch_once( $order, 'loja_problema', 'loja_cancelado', array( 'problem' => 'cancelled' ) );
		}
	}

	public static function on_partial_refund( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( $order && $refund ) {
			self::dispatch_once( $order, 'reembolso', 'reembolso_' . $refund_id, array( 'amount' => abs( (float) $refund->get_total() ) ) );
		}
	}

	public static function schedule_reminder( $order ) {
		if ( ! $order || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$delay = Lorie_Pix::GATEWAY === $order->get_payment_method() ? DAY_IN_SECONDS : 20 * MINUTE_IN_SECONDS;
		as_schedule_single_action( time() + $delay, self::REMINDER, array( (int) $order->get_id() ), 'lorie' );
	}

	public static function reminder( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->is_paid() || $order->get_date_paid() ) {
			return;
		}
		if ( $order->has_status( 'pending' ) || Lorie_Pix::awaiting( $order ) ) {
			self::dispatch_once( $order, 'lembrete', 'lembrete' );
		}
	}

	public static function on_newsletter( $email ) {
		self::dispatch( 'newsletter', array( 'email' => $email ) );
	}

	/** Envia um e-mail de pedido no máximo uma vez (o pedido pode voltar de etapa no painel). */
	private static function dispatch_once( $order, $key, $mark, $ctx = array() ) {
		$sent = (array) $order->get_meta( self::SENT );
		if ( isset( $sent[ $mark ] ) ) {
			return false;
		}
		$ok = self::dispatch( $key, array( 'order' => $order ) + $ctx );
		if ( $ok ) {
			$sent[ $mark ] = time();
			$order->update_meta_data( self::SENT, $sent );
			$order->save_meta_data();
		}
		return $ok;
	}

	/* ------------------------------------------------------------------ Envio */

	public static function dispatch( $key, $ctx = array(), $to = '', $prefix = '' ) {
		if ( ! $to && ! self::enabled( $key ) ) {
			return false;
		}
		$mail = self::build( $key, $ctx );
		if ( ! $mail ) {
			return false;
		}
		if ( ! $to ) {
			$flow = self::flow();
			if ( ! empty( $flow[ $key ]['store'] ) ) {
				$to = self::store_recipient();
			} else {
				$to = isset( $ctx['order'] ) ? $ctx['order']->get_billing_email() : ( isset( $ctx['user'] ) ? $ctx['user']->user_email : ( $ctx['email'] ?? '' ) );
			}
		}
		if ( ! is_email( $to ) ) {
			return false;
		}
		return self::send( $to, $prefix . $mail['subject'], self::document( $mail ) );
	}

	public static function send( $to, $subject, $html ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$reply   = lorie_get( 'email_contact' );
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . wp_specialchars_decode( lorie_get( 'store_name' ), ENT_QUOTES ) . ' <' . $reply . '>';
		}
		return (bool) WC()->mailer()->send( $to, $subject, $html, $headers );
	}

	/* ------------------------------------------------------------------ Peças do modelo */

	/** Aponta os modelos de e-mail do WooCommerce (cabeçalho, rodapé e estilos) para os da marca. */
	public static function locate( $template, $name ) {
		if ( in_array( $name, array( 'emails/email-header.php', 'emails/email-footer.php', 'emails/email-styles.php' ), true ) ) {
			$own = LORIE_DIR . 'templates/' . $name;
			if ( file_exists( $own ) ) {
				return $own;
			}
		}
		return $template;
	}

	/** Abertura do e-mail: fundo creme, logo, cartão branco e título. $woo marca o conteúdo que vem pronto do WooCommerce. */
	public static function header( $heading, $pre = '', $eyebrow = '', $woo = false ) {
		$store = lorie_get( 'store_name' );
		$h  = '<!DOCTYPE html><html lang="pt-BR"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';
		$h .= '<meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="color-scheme" content="light"><title>' . esc_html( $store ) . '</title>';
		$h .= '<style>@media only screen and (max-width:620px){.lr-card{padding:30px 22px !important;border-radius:20px !important}.lr-h1{font-size:29px !important}.lr-step{font-size:9px !important;letter-spacing:0 !important}.lr-thumb{width:48px !important}}</style></head>';
		$h .= '<body style="margin:0;padding:0;background:' . self::CREAM . ';-webkit-text-size-adjust:100%;">';
		if ( $pre ) {
			// Texto de prévia da caixa de entrada (sem display:none, que o WooCommerce remove).
			$h .= '<div style="max-height:0;max-width:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:' . self::CREAM . ';">' . esc_html( $pre ) . '</div>';
		}
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . self::CREAM . ';"><tr><td align="center" style="padding:36px 12px 44px;">';
		$h .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">';
		$h .= '<tr><td align="center" style="padding:0 0 26px;"><a href="' . esc_url( home_url( '/' ) ) . '" style="text-decoration:none;"><img src="' . esc_url( lorie_logo_url( 'wordmark' ) ) . '" width="148" height="40" alt="' . esc_attr( $store ) . '" style="display:block;border:0;width:148px;height:40px;"></a></td></tr>';
		$h .= '<tr><td class="lr-card" style="background:' . self::WHITE . ';border:1px solid ' . self::SAND . ';border-radius:24px;padding:42px 44px;font-family:' . self::SANS . ';font-size:16px;line-height:1.6;color:' . self::INK . ';">';
		if ( $eyebrow ) {
			$h .= '<p style="margin:0 0 10px;font-size:12px;line-height:1.4;letter-spacing:.14em;text-transform:uppercase;color:' . self::GOLDD . ';">' . esc_html( $eyebrow ) . '</p>';
		}
		$h .= '<h1 class="lr-h1" style="margin:0 0 22px;font-family:' . self::SERIF . ';font-weight:500;font-size:34px;line-height:1.15;color:' . self::INK . ';">' . esc_html( $heading ) . '</h1>';
		$h .= '<div id="' . ( $woo ? 'body_content_inner' : 'lr_body' ) . '">';
		return $h;
	}

	public static function footer( $reason = '' ) {
		$store = lorie_get( 'store_name' );
		$links = array();
		if ( lorie_digits( lorie_get( 'whatsapp' ) ) ) {
			$links[] = array( lorie_whatsapp_url(), 'WhatsApp' );
		}
		if ( lorie_get( 'instagram_handle' ) ) {
			$links[] = array( 'https://www.instagram.com/' . rawurlencode( lorie_get( 'instagram_handle' ) ) . '/', 'Instagram' );
		}
		$links[] = array( wc_get_page_permalink( 'myaccount' ), 'Minha conta' );
		$parts   = array();
		foreach ( $links as $l ) {
			$parts[] = '<a href="' . esc_url( $l[0] ) . '" style="color:' . self::GOLDD . ';text-decoration:none;font-weight:500;">' . esc_html( $l[1] ) . '</a>';
		}
		$f  = '</div></td></tr>';
		$f .= '<tr><td align="center" style="padding:28px 20px 0;font-family:' . self::SANS . ';font-size:13px;line-height:1.7;color:' . self::MUTED . ';">';
		$f .= '<p style="margin:0 0 10px;font-size:14px;">' . implode( ' <span style="color:' . self::SAND . ';">&nbsp;·&nbsp;</span> ', $parts ) . '</p>';
		$f .= '<p style="margin:0 0 4px;font-family:' . self::SERIF . ';font-size:18px;line-height:1.4;color:' . self::INK . ';">' . esc_html( $store ) . '</p>';
		if ( lorie_get( 'tagline' ) ) {
			$f .= '<p style="margin:0 0 12px;">' . esc_html( lorie_get( 'tagline' ) ) . '</p>';
		}
		$f .= '<p style="margin:0;font-size:12px;">' . esc_html( $reason ? $reason : 'Você recebeu este e-mail por causa de um cadastro ou pedido em ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '.' ) . '</p>';
		$f .= '</td></tr></table></td></tr></table></body></html>';
		return $f;
	}

	public static function document( $mail ) {
		return self::header( $mail['heading'], $mail['pre'] ?? '', $mail['eyebrow'] ?? '' ) . $mail['body'] . self::footer( $mail['footer'] ?? '' );
	}

	private static function p( $html, $muted = false ) {
		return '<p style="margin:0 0 16px;' . ( $muted ? 'font-size:14px;color:' . self::MUTED . ';' : '' ) . '">' . $html . '</p>';
	}

	private static function button( $url, $label, $primary = true ) {
		$style = $primary
			? 'background:' . self::INK . ';border:1px solid ' . self::INK . ';color:#ffffff;'
			: 'background:' . self::WHITE . ';border:1px solid ' . self::SAND . ';color:' . self::INK . ';';
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 26px;"><tr><td align="center" style="border-radius:999px;' . ( $primary ? 'background:' . self::INK . ';' : '' ) . '">'
			. '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:15px 32px;border-radius:999px;font-family:' . self::SANS . ';font-size:15px;font-weight:500;line-height:1;letter-spacing:.02em;text-decoration:none;' . $style . '">' . esc_html( $label ) . '</a>'
			. '</td></tr></table>';
	}

	/** Quadro de destaque (aviso, código de rastreio, valor). */
	private static function box( $html ) {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;"><tr><td style="background:' . self::LINEN . ';border-radius:16px;padding:16px 20px;font-size:15px;line-height:1.55;color:' . self::INK . ';">' . $html . '</td></tr></table>';
	}

	/** Linha do tempo do pedido, igual à de "Minha conta": 0 = pago … 4 = entregue. */
	private static function steps( $index ) {
		$labels = array( 'Pago', 'Produção', 'Pronto', 'Enviado', 'Entregue' );
		$out    = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 26px;"><tr>';
		foreach ( $labels as $i => $label ) {
			$done = $i <= $index;
			$out .= '<td width="20%" valign="top" style="padding:0 3px;">'
				. '<div style="height:4px;border-radius:4px;font-size:0;line-height:0;background:' . ( $done ? self::GOLD : self::SAND ) . ';">&nbsp;</div>'
				. '<p class="lr-step" style="margin:9px 0 0;font-size:11px;line-height:1.3;letter-spacing:.06em;text-transform:uppercase;text-align:center;color:' . ( $done ? self::INK : self::MUTED ) . ';' . ( $i === $index ? 'font-weight:600;' : '' ) . '">' . esc_html( $label ) . '</p>'
				. '</td>';
		}
		return $out . '</tr></table>';
	}

	private static function money( $v ) {
		return 'R$&nbsp;' . number_format( (float) $v, 2, ',', '.' );
	}

	private static function number( $order ) {
		return $order->get_id() ? $order->get_order_number() : '1234';
	}

	private static function is_pickup( $order ) {
		foreach ( $order->get_shipping_methods() as $m ) {
			if ( 0 === strpos( (string) $m->get_method_id(), 'local_pickup' ) || 0 === strpos( (string) $m->get_method_id(), 'pickup_location' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Resumo do pedido: peças com foto, valores, pagamento e entrega. */
	private static function summary( $order ) {
		$line = 'padding:14px 0;border-bottom:1px solid ' . self::SAND . ';';
		$out  = '<p style="margin:30px 0 4px;font-size:12px;line-height:1.4;letter-spacing:.14em;text-transform:uppercase;color:' . self::MUTED . ';">Resumo do pedido nº ' . esc_html( self::number( $order ) ) . '</p>';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . self::SAND . ';">';
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$img     = $product && $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ) : '';
			$meta    = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				$meta[] = esc_html( wp_strip_all_tags( $m->display_key ) ) . ': ' . esc_html( trim( wp_strip_all_tags( $m->display_value ) ) );
			}
			if ( ! $order->get_id() ) {
				// Pedido de exemplo (prévia): os detalhes ainda não foram gravados, então são lidos direto.
				foreach ( $item->get_meta_data() as $m ) {
					if ( is_scalar( $m->value ) && '' !== (string) $m->value && '_' !== substr( (string) $m->key, 0, 1 ) ) {
						$meta[] = esc_html( $m->key ) . ': ' . esc_html( (string) $m->value );
					}
				}
			}
			$out .= '<tr>';
			$out .= '<td class="lr-thumb" width="60" valign="top" style="' . $line . 'width:60px;">' . ( $img ? '<img src="' . esc_url( $img ) . '" width="60" alt="" style="display:block;width:100%;max-width:60px;height:auto;border:0;border-radius:10px;">' : '' ) . '</td>';
			$out .= '<td valign="top" style="' . $line . 'padding-left:14px;padding-right:10px;">'
				. '<span style="font-family:' . self::SERIF . ';font-size:19px;line-height:1.25;color:' . self::INK . ';">' . esc_html( $item->get_name() ) . '</span>'
				. ( $meta ? '<br><span style="font-size:13px;line-height:1.5;color:' . self::MUTED . ';">' . implode( '<br>', $meta ) . '</span>' : '' )
				. '<br><span style="font-size:13px;line-height:1.5;color:' . self::MUTED . ';">Quantidade: ' . (int) $item->get_quantity() . '</span></td>';
			$out .= '<td valign="top" align="right" style="' . $line . 'white-space:nowrap;font-size:15px;">' . self::money( $item->get_total() ) . '</td>';
			$out .= '</tr>';
		}
		$out .= '</table>';

		$rows = array( array( 'Subtotal', self::money( $order->get_subtotal() ) ) );
		if ( (float) $order->get_discount_total() > 0 ) {
			$rows[] = array( 'Desconto', '−&nbsp;' . self::money( $order->get_discount_total() ) );
		}
		foreach ( $order->get_fees() as $fee ) {
			$rows[] = array( esc_html( $fee->get_name() ), self::money( $fee->get_total() ) );
		}
		$ship = $order->get_shipping_method();
		if ( $ship ) {
			$rows[] = array( esc_html( $ship ), (float) $order->get_shipping_total() > 0 ? self::money( $order->get_shipping_total() ) : 'Grátis' );
		}
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 0;">';
		foreach ( $rows as $r ) {
			$out .= '<tr><td style="padding:7px 0;font-size:15px;color:' . self::MUTED . ';">' . $r[0] . '</td><td align="right" style="padding:7px 0;font-size:15px;white-space:nowrap;">' . $r[1] . '</td></tr>';
		}
		$out .= '<tr><td style="padding:12px 0 0;border-top:1px solid ' . self::SAND . ';font-size:18px;font-weight:600;">Total</td><td align="right" style="padding:12px 0 0;border-top:1px solid ' . self::SAND . ';font-size:18px;font-weight:600;white-space:nowrap;">' . self::money( $order->get_total() ) . '</td></tr>';
		$out .= '</table>';

		$info = array();
		if ( $order->get_payment_method_title() ) {
			$info[] = '<strong style="font-weight:500;color:' . self::INK . ';">Pagamento:</strong> ' . esc_html( $order->get_payment_method_title() );
		}
		if ( self::is_pickup( $order ) ) {
			$info[] = '<strong style="font-weight:500;color:' . self::INK . ';">Entrega:</strong> retirada com a artesã, combinada pelo WhatsApp';
		} else {
			$addr = $order->get_formatted_shipping_address() ? $order->get_formatted_shipping_address() : $order->get_formatted_billing_address();
			if ( $addr ) {
				$info[] = '<strong style="font-weight:500;color:' . self::INK . ';">Entrega para:</strong><br>' . wp_kses( $addr, array( 'br' => array() ) );
			}
		}
		if ( $info ) {
			$out .= '<p style="margin:22px 0 0;font-size:14px;line-height:1.6;color:' . self::MUTED . ';">' . implode( '<br>', $info ) . '</p>';
		}
		return $out;
	}

	/** Instruções do meio de pagamento (o Pix direto imprime aqui o copia e cola). */
	private static function payment_instructions( $order ) {
		ob_start();
		do_action( 'woocommerce_email_before_order_table', $order, false, false, null );
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ Textos */

	/** Monta assunto, título e corpo de um e-mail do fluxo. Devolve null se faltar algo para montá-lo. */
	public static function build( $key, $ctx = array() ) {
		$store = wp_specialchars_decode( lorie_get( 'store_name' ), ENT_QUOTES );
		$order = $ctx['order'] ?? null;
		$user  = $ctx['user'] ?? null;
		$name  = $order ? $order->get_billing_first_name() : ( $user ? ( $user->first_name ? $user->first_name : $user->display_name ) : '' );
		$hi    = self::p( $name ? 'Oi, ' . esc_html( $name ) . '!' : 'Oi!' );
		$n     = $order ? self::number( $order ) : '';
		$eye   = $order ? 'Pedido nº ' . $n : '';
		$view  = $order ? $order->get_view_order_url() : '';
		$shop  = wc_get_page_permalink( 'shop' );
		$wa    = lorie_digits( lorie_get( 'whatsapp' ) ) ? lorie_whatsapp_url( $order ? 'Olá! Tenho uma dúvida sobre o pedido nº ' . $n . '.' : '' ) : '';
		$help  = $wa ? self::p( 'Qualquer dúvida, é só responder este e-mail ou <a href="' . esc_url( $wa ) . '" style="color:' . self::GOLDD . ';">chamar no WhatsApp</a>.', true ) : self::p( 'Qualquer dúvida, é só responder este e-mail.', true );

		if ( in_array( $key, array( 'aguardando', 'lembrete', 'pago', 'falhou', 'cancelado', 'reembolso', 'producao', 'pronto', 'enviado', 'entregue', 'loja_novo', 'loja_problema' ), true ) && ! $order ) {
			return null;
		}

		switch ( $key ) {
			case 'boas_vindas':
				if ( ! $user ) {
					return null;
				}
				return array(
					'subject' => "Seu cadastro na {$store} está pronto",
					'heading' => 'Que bom ter você aqui',
					'pre'     => 'Seu cadastro foi criado. Aqui não tem senha para decorar.',
					'body'    => $hi
						. self::p( 'Seu cadastro na ' . esc_html( $store ) . ' foi criado. Cada peça daqui é feita à mão, ponto a ponto, e agora você pode acompanhar tudo de perto.' )
						. self::box( '<strong style="font-weight:600;">Sem senha para decorar.</strong> Para entrar, peça um link de acesso pelo seu e-mail ou use sua conta Google.' )
						. self::p( 'Com o cadastro você acompanha cada etapa do pedido, compra mais rápido e guarda suas peças favoritas.' )
						. self::button( $shop, 'Conhecer as peças' )
						. $help,
				);

			case 'link_acesso':
				if ( empty( $ctx['link'] ) ) {
					return null;
				}
				return array(
					'subject' => "Seu link de acesso — {$store}",
					'heading' => 'Seu link de acesso',
					'pre'     => 'O link vale por 20 minutos e só pode ser usado uma vez.',
					'body'    => $hi
						. self::p( 'Clique no botão abaixo para entrar na sua conta da ' . esc_html( $store ) . '. O link vale por 20 minutos e só pode ser usado uma vez.' )
						. self::button( $ctx['link'], 'Entrar na minha conta' )
						. self::p( 'Se não foi você quem pediu, pode ignorar este e-mail: ninguém entra na sua conta sem ele.', true ),
				);

			case 'newsletter':
				$out = empty( $ctx['unsubscribe'] ) ? Lorie_Leads::unsubscribe_url( $ctx['email'] ?? '' ) : $ctx['unsubscribe'];
				return array(
					'subject' => "Você está na lista de novidades da {$store}",
					'heading' => 'Você está na lista',
					'pre'     => 'Lançamentos, peças únicas e encomendas abertas, em primeira mão.',
					'body'    => self::p( 'Oi!' )
						. self::p( 'A partir de agora você recebe em primeira mão os lançamentos, as peças únicas e as encomendas abertas da ' . esc_html( $store ) . '. Sem spam: só escrevemos quando tem novidade de verdade.' )
						. self::button( $shop, 'Ver o catálogo' )
						. ( $out ? self::p( 'Não quer mais receber? <a href="' . esc_url( $out ) . '" style="color:' . self::GOLDD . ';">Sair da lista</a>.', true ) : '' ),
				);

			case 'aguardando':
				$pix = Lorie_Pix::GATEWAY === $order->get_payment_method();
				return array(
					'subject' => $pix ? "Falta só o Pix do pedido nº {$n}" : "Recebemos seu pedido nº {$n}",
					'heading' => $pix ? 'Recebemos seu pedido. Falta só o Pix' : 'Recebemos seu pedido',
					'eyebrow' => $eye,
					'pre'     => $pix ? 'Copie o código do e-mail e cole no app do seu banco.' : 'Estamos aguardando a confirmação do pagamento.',
					'body'    => $hi
						. self::p( $pix ? 'Seu pedido está reservado. Para a artesã começar, falta só o pagamento por Pix:' : 'Seu pedido está reservado e estamos aguardando a confirmação do pagamento. Assim que ela chegar, avisamos por aqui.' )
						. self::payment_instructions( $order )
						. ( $pix ? self::p( 'Assim que o Pix for conferido, você recebe a confirmação por e-mail.', true ) : '' )
						. self::button( $view, 'Ver meu pedido', false )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'lembrete':
				$pix = Lorie_Pix::awaiting( $order );
				return array(
					'subject' => "Seu pedido nº {$n} está esperando o pagamento",
					'heading' => 'Seu pedido está esperando por você',
					'eyebrow' => $eye,
					'pre'     => 'As peças continuam reservadas. Falta só concluir o pagamento.',
					'body'    => $hi
						. self::p( 'As peças do seu pedido continuam reservadas, mas o pagamento ainda não chegou. ' . ( $pix ? 'É só usar o código abaixo no app do seu banco:' : 'A reserva dura pouco tempo: para garantir, conclua o pagamento pelo botão abaixo.' ) )
						. ( $pix ? self::payment_instructions( $order ) . self::button( $view, 'Ver meu pedido', false ) : self::button( $order->get_checkout_payment_url(), 'Concluir pagamento' ) )
						. self::p( 'Já pagou? Então pode desconsiderar este aviso: a confirmação chega em seguida.', true )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'pago':
				return array(
					'subject' => "Pagamento confirmado — pedido nº {$n}",
					'heading' => 'Pagamento confirmado',
					'eyebrow' => $eye,
					'pre'     => 'Seu pedido entrou na fila da artesã. Avisamos a cada etapa.',
					'body'    => self::steps( 0 ) . $hi
						. self::p( 'Recebemos o pagamento do seu pedido. Obrigada pela confiança! Agora ele entra na fila da artesã: cada peça é feita à mão, ponto a ponto.' )
						. ( Lorie_Orders::has_personalization( $order ) ? self::box( '<strong style="font-weight:600;">Seu pedido tem personalização.</strong> A artesã avalia o que você pediu e, se não for possível fazer, entra em contato e você recebe o reembolso.' ) : '' )
						. self::p( 'Você recebe um e-mail quando a produção começar e outro quando o pedido for enviado.' )
						. self::button( $view, 'Acompanhar meu pedido' )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'falhou':
				return array(
					'subject' => "O pagamento do pedido nº {$n} não foi aprovado",
					'heading' => 'O pagamento não foi aprovado',
					'eyebrow' => $eye,
					'pre'     => 'Seu pedido continua guardado. Você pode tentar de novo.',
					'body'    => $hi
						. self::p( 'O pagamento do seu pedido não foi aprovado. Isso acontece: limite do cartão, um dado digitado errado ou o banco pedindo uma confirmação.' )
						. self::p( 'Seu pedido continua guardado. Você pode tentar de novo, com o mesmo meio de pagamento ou com outro:' )
						. self::button( $order->get_checkout_payment_url(), 'Tentar de novo' )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'cancelado':
				$paid = (bool) $order->get_date_paid();
				return array(
					'subject' => "Seu pedido nº {$n} foi cancelado",
					'heading' => 'Seu pedido foi cancelado',
					'eyebrow' => $eye,
					'pre'     => $paid ? 'O reembolso é avisado em outro e-mail.' : 'Nada foi cobrado. As peças voltaram para a vitrine.',
					'body'    => $hi
						. self::p( $paid
							? 'Seu pedido foi cancelado. Como ele já estava pago, o reembolso é feito pela mesma forma de pagamento e avisado em outro e-mail.'
							: 'O pagamento não foi concluído, então o pedido foi cancelado e as peças voltaram para a vitrine. Nada foi cobrado.' )
						. self::p( 'Se ainda quiser as peças, é só fazer um novo pedido:' )
						. self::button( $shop, 'Voltar ao catálogo' )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'reembolso':
				$amount  = isset( $ctx['amount'] ) ? (float) $ctx['amount'] : (float) $order->get_total();
				$partial = isset( $ctx['amount'] ) && $amount < (float) $order->get_total();
				return array(
					'subject' => "Reembolso do pedido nº {$n}",
					'heading' => $partial ? 'Reembolso parcial feito' : 'Reembolso feito',
					'eyebrow' => $eye,
					'pre'     => 'O valor volta pela mesma forma de pagamento.',
					'body'    => $hi
						. self::p( 'Fizemos o reembolso do seu pedido:' )
						. self::box( '<span style="font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:' . self::MUTED . ';">Valor devolvido</span><br><strong style="font-size:24px;font-weight:600;">' . self::money( $amount ) . '</strong>' )
						. self::p( 'O valor volta pela mesma forma de pagamento. No Pix costuma cair no mesmo dia; no cartão de crédito aparece em uma das próximas faturas, conforme o banco.' )
						. $help,
				);

			case 'producao':
				return array(
					'subject' => "Sua peça entrou em produção — pedido nº {$n}",
					'heading' => 'Sua peça entrou em produção',
					'eyebrow' => $eye,
					'pre'     => 'A artesã já começou. Avisamos quando o pedido for enviado.',
					'body'    => self::steps( 1 ) . $hi
						. self::p( 'Boa notícia: a artesã já começou a produzir o seu pedido. É a etapa mais demorada e a mais caprichada, feita ponto a ponto.' )
						. self::p( self::is_pickup( $order ) ? 'Avisamos por e-mail quando estiver pronto para você retirar.' : 'Avisamos por e-mail quando ele for enviado, com o código de rastreio.' )
						. self::button( $view, 'Acompanhar meu pedido' )
						. $help,
				);

			case 'pronto':
				return array(
					'subject' => "Seu pedido nº {$n} está pronto para retirada",
					'heading' => 'Seu pedido está pronto',
					'eyebrow' => $eye,
					'pre'     => 'É só combinar a retirada com a artesã.',
					'body'    => self::steps( 2 ) . $hi
						. self::p( 'Seu pedido ficou pronto. Agora é só combinar o melhor dia e horário para a retirada.' )
						. ( $wa ? self::button( lorie_whatsapp_url( 'Olá! Meu pedido nº ' . $n . ' está pronto e quero combinar a retirada.' ), 'Combinar a retirada pelo WhatsApp' ) : self::p( 'Responda este e-mail para combinar a retirada.' ) )
						. self::summary( $order ),
				);

			case 'enviado':
				$tracking = (string) $order->get_meta( '_lorie_tracking' );
				return array(
					'subject' => "Seu pedido nº {$n} foi enviado",
					'heading' => 'Seu pedido está a caminho',
					'eyebrow' => $eye,
					'pre'     => $tracking ? 'Código de rastreio: ' . $tracking : 'Seu pedido saiu para entrega.',
					'body'    => self::steps( 3 ) . $hi
						. self::p( 'Seu pedido foi embalado com carinho e já saiu para entrega.' )
						. ( $tracking
							? self::box( '<span style="font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:' . self::MUTED . ';">Código de rastreio</span><br><strong style="font-size:20px;font-weight:600;letter-spacing:.06em;">' . esc_html( $tracking ) . '</strong>' )
								. self::button( 'https://rastreamento.correios.com.br/app/index.php?objetos=' . rawurlencode( $tracking ), 'Rastrear nos Correios' )
								. self::p( 'O rastreio pode levar algumas horas para mostrar a primeira movimentação.', true )
							: self::button( $view, 'Acompanhar meu pedido' ) )
						. self::summary( $order )
						. '<div style="height:22px;line-height:22px;font-size:0;">&nbsp;</div>' . $help,
				);

			case 'entregue':
				$review = '';
				foreach ( $order->get_items() as $item ) {
					$product = $item->get_product();
					if ( $product ) {
						$review = get_permalink( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) . '#reviews';
						break;
					}
				}
				$ig = lorie_get( 'instagram_handle' );
				return array(
					'subject' => "Seu pedido nº {$n} foi entregue",
					'heading' => 'Chegou! Esperamos que você ame',
					'eyebrow' => $eye,
					'pre'     => 'Conte para a gente o que achou da sua peça.',
					'body'    => self::steps( 4 ) . $hi
						. self::p( 'Seu pedido foi entregue. Cada peça leva horas de trabalho à mão, e saber que ela chegou bem é a melhor parte.' )
						. self::p( 'Se puder, conte o que achou: sua avaliação ajuda outras pessoas a escolher e ajuda a artesã a seguir criando.' )
						. ( $review ? self::button( $review, 'Avaliar minha peça' ) : '' )
						. ( $ig ? self::p( 'Vai usar? Marque <a href="' . esc_url( 'https://www.instagram.com/' . rawurlencode( $ig ) . '/' ) . '" style="color:' . self::GOLDD . ';">@' . esc_html( $ig ) . '</a> no Instagram. Adoramos ver as peças por aí.' ) : '' )
						. $help,
				);

			case 'loja_novo':
			case 'loja_problema':
				$who    = trim( $order->get_formatted_billing_full_name() );
				$who    = esc_html( $who ? $who : 'Uma cliente' );
				$total  = self::money( $order->get_total() );
				$admin  = $order->get_id() ? $order->get_edit_order_url() : admin_url( 'admin.php?page=lorie-encomendas' );
				$reach  = array_filter( array( $order->get_billing_email(), $order->get_billing_phone() ) );
				$footer = 'Aviso interno da loja, enviado para o e-mail de contato. Para ligar ou desligar: painel Lorié › E-mails.';
				$tail   = self::button( $admin, 'Abrir o pedido no painel' )
					. ( $reach ? self::p( 'Contato da cliente: ' . esc_html( implode( ' · ', $reach ) ), true ) : '' )
					. self::summary( $order );
				if ( 'loja_problema' === $key ) {
					$failed = 'failed' === ( $ctx['problem'] ?? $order->get_status() );
					$paid   = (bool) $order->get_date_paid();
					return array(
						'subject' => $failed ? "Pagamento recusado no pedido nº {$n}" : "Pedido nº {$n} cancelado",
						'heading' => $failed ? 'Pagamento recusado' : 'Pedido cancelado',
						'eyebrow' => $eye,
						'pre'     => $failed ? 'A cliente já recebeu o botão para tentar de novo.' : ( $paid ? 'Confira se o valor já foi devolvido.' : 'As peças voltaram para o estoque.' ),
						'footer'  => $footer,
						'body'    => ( $failed
								? self::p( 'O pagamento do pedido de ' . $who . ', de ' . $total . ', não foi aprovado.' )
									. self::p( 'Ela já recebeu um e-mail com o botão para tentar de novo. O pedido fica guardado enquanto isso; você não precisa fazer nada.' )
								: self::p( 'O pedido de ' . $who . ', de ' . $total . ', foi cancelado. As peças voltaram para o estoque.' )
									. ( $paid ? self::box( '<strong style="font-weight:600;">Este pedido já tinha sido pago.</strong> Se o valor ainda não foi devolvido, faça o reembolso pelo painel.' ) : '' ) )
							. $tail,
					);
				}
				$paid  = $order->is_paid() || $order->get_date_paid();
				$pix   = Lorie_Pix::GATEWAY === $order->get_payment_method();
				$check = ! $paid && ! $pix;
				return array(
					'subject' => $paid ? "Novo pedido pago: nº {$n}" : ( $pix ? "Novo pedido nº {$n}, aguardando o Pix" : "Novo pedido nº {$n}: confira o pagamento" ),
					'heading' => $paid ? 'Novo pedido pago' : ( $pix ? 'Novo pedido, aguardando o Pix' : 'Novo pedido para conferir' ),
					'eyebrow' => $eye,
					'pre'     => wp_strip_all_tags( html_entity_decode( $who . ' · ' . $total, ENT_QUOTES, 'UTF-8' ) ),
					'footer'  => $footer,
					'body'    => ( $paid
							? self::p( $who . ' fez um pedido de ' . $total . ' e o pagamento já foi aprovado.' )
							: ( $pix
								? self::p( $who . ' fez um pedido de ' . $total . ' e escolheu pagar por Pix direto.' )
									. self::box( '<strong style="font-weight:600;">Quando o Pix cair na sua conta,</strong> confirme o pagamento no painel. É isso que avisa a cliente e libera a produção.' )
								: self::p( $who . ' fez um pedido de ' . $total . ', mas o pagamento precisa da sua conferência antes de seguir. Os detalhes estão nas notas do pedido.' ) ) )
						. ( Lorie_Orders::has_personalization( $order ) ? self::box( '<strong style="font-weight:600;">Tem personalização.</strong> Avalie o que a cliente pediu antes de começar a produzir.' ) : '' )
						. $tail,
				);
		}
		return null;
	}

	/* ------------------------------------------------------------------ Sair da lista de novidades */

	public static function maybe_unsubscribe() {
		if ( empty( $_GET['lorie_sair'] ) ) { // phpcs:ignore
			return;
		}
		$token = sanitize_key( wp_unslash( $_GET['lorie_sair'] ) ); // phpcs:ignore
		$email = Lorie_Leads::email_by_token( $token );
		$home  = '<p><a href="' . esc_url( home_url( '/' ) ) . '">Voltar para a loja</a></p>';
		nocache_headers();
		if ( ! $email ) {
			wp_die( '<h1>Você não está mais na lista</h1><p>Este e-mail já foi retirado da lista de novidades.</p>' . $home, 'Lista de novidades', array( 'response' => 200 ) ); // phpcs:ignore
		}
		// A saída só acontece no clique do botão: programas de e-mail abrem os links sozinhos para conferi-los.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['lorie_sair_ok'] ) ) { // phpcs:ignore
			Lorie_Leads::remove( $email );
			wp_die( '<h1>Pronto, você saiu da lista</h1><p>Não enviaremos mais novidades para este e-mail. Os avisos sobre pedidos continuam chegando normalmente.</p>' . $home, 'Lista de novidades', array( 'response' => 200 ) ); // phpcs:ignore
		}
		wp_die( '<h1>Sair da lista de novidades?</h1><p>Você deixa de receber os lançamentos e as encomendas abertas. Os avisos sobre pedidos continuam chegando normalmente.</p><form method="post"><p><button type="submit" name="lorie_sair_ok" value="1" class="button button-large">Sim, quero sair da lista</button></p></form>' . $home, 'Lista de novidades', array( 'response' => 200 ) ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ Prévia e teste */

	/** Pedido de exemplo, só na memória (nada é gravado), com as peças mais novas da loja. */
	public static function sample_order( $key ) {
		$user  = wp_get_current_user();
		$order = new WC_Order();
		$order->set_billing_first_name( $user && $user->first_name ? $user->first_name : 'Marina' );
		$order->set_billing_last_name( 'Souza' );
		$order->set_billing_email( $user && $user->user_email ? $user->user_email : 'cliente@example.com' );
		foreach ( array( 'address_1' => 'Rua das Flores', 'city' => 'Curitiba', 'state' => 'PR', 'postcode' => '80010-000', 'country' => 'BR' ) as $k => $v ) {
			$order->{"set_billing_$k"}( $v );
			$order->{"set_shipping_$k"}( $v );
		}
		$order->set_date_created( time() );
		$order->set_shipping_first_name( $order->get_billing_first_name() );
		$order->set_shipping_last_name( 'Souza' );
		$order->update_meta_data( '_billing_number', '100' );
		$order->update_meta_data( '_billing_neighborhood', 'Centro' );
		$sum = 0;
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 2, 'orderby' => 'date', 'order' => 'DESC' ) ) as $i => $p ) {
			$price = (float) $p->get_price();
			$item  = new WC_Order_Item_Product();
			$item->set_product( $p );
			$item->set_quantity( 1 );
			$item->set_subtotal( $price );
			$item->set_total( $price );
			if ( 0 === $i && 'pago' === $key ) {
				$item->add_meta_data( 'Personalização', 'Bordar as iniciais M.S. na parte de dentro', true );
			}
			$order->add_item( $item );
			$sum += $price;
		}
		$pickup = 'pronto' === $key;
		$ship   = new WC_Order_Item_Shipping();
		$ship->set_method_id( $pickup ? 'local_pickup' : 'flat_rate' );
		$ship->set_method_title( $pickup ? 'Retirar com a artesã' : 'Envio pelos Correios' );
		$ship->set_total( $pickup ? 0 : 25 );
		$order->add_item( $ship );
		$order->set_shipping_total( $pickup ? 0 : 25 );
		$order->set_total( $sum + ( $pickup ? 0 : 25 ) );
		$order->update_meta_data( '_lorie_tracking', 'AA123456789BR' );

		$pix = in_array( $key, array( 'aguardando' ), true );
		$order->set_payment_method( $pix ? Lorie_Pix::GATEWAY : Lorie_MercadoPago::GATEWAY );
		$order->set_payment_method_title( $pix ? 'Pix' : 'Cartão de crédito' );
		$order->set_status( $pix ? 'on-hold' : ( 'lembrete' === $key || 'falhou' === $key ? 'pending' : 'processing' ) );
		if ( $pix ) {
			$order->update_meta_data( '_lorie_pix_code', '00020126580014br.gov.bcb.pix0136exemplo-de-codigo-copia-e-cola-da-loja5204000053039865802BR5905LORIE6008CURITIBA62070503***6304ABCD' );
			$order->update_meta_data( '_lorie_pix_key', 'chave-pix-da-loja' );
		}
		return $order;
	}

	private static function sample_ctx( $key ) {
		$ctx = array( 'user' => wp_get_current_user(), 'email' => wp_get_current_user()->user_email, 'link' => wc_get_page_permalink( 'myaccount' ), 'unsubscribe' => home_url( '/' ) );
		if ( in_array( $key, array( 'aguardando', 'lembrete', 'pago', 'falhou', 'cancelado', 'reembolso', 'producao', 'pronto', 'enviado', 'entregue', 'loja_novo', 'loja_problema' ), true ) ) {
			$ctx['order'] = self::sample_order( $key );
		}
		return $ctx;
	}

	/** HTML final de um e-mail de exemplo, já com os estilos aplicados como no envio de verdade. */
	public static function sample_html( $key ) {
		$flow = self::flow();
		if ( ! isset( $flow[ $key ] ) ) {
			return '';
		}
		$mailer = WC()->mailer();
		$ctx    = self::sample_ctx( $key );
		$mail = self::build( $key, $ctx );
		return $mail ? ( new WC_Email() )->style_inline( self::document( $mail ) ) : '';
	}

	public static function preview() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_email_preview' );
		$html = self::sample_html( sanitize_key( wp_unslash( $_GET['key'] ?? '' ) ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo $html ? $html : '<p style="font-family:sans-serif;padding:40px">Não foi possível montar a prévia deste e-mail.</p>'; // phpcs:ignore
		exit;
	}

	/** Envia o e-mail de exemplo para quem está logado no painel. */
	public static function test() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_email_test' );
		$key  = sanitize_key( wp_unslash( $_GET['key'] ?? '' ) );
		$flow = self::flow();
		$to   = wp_get_current_user()->user_email;
		$ok   = false;
		if ( isset( $flow[ $key ] ) && is_email( $to ) ) {
			$ok = self::dispatch( $key, self::sample_ctx( $key ), $to, '[Teste] ' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lorie-emails&lorie_msg=' . ( $ok ? 'mailtest' : 'mailfail' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ Painel */

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_save_emails' );
		$on  = isset( $_POST['on'] ) ? array_map( 'sanitize_key', array_keys( (array) wp_unslash( $_POST['on'] ) ) ) : array(); // phpcs:ignore
		$opt = array();
		foreach ( self::flow() as $key => $def ) {
			if ( empty( $def['locked'] ) ) {
				$opt[ $key ] = in_array( $key, $on, true ) ? 'yes' : 'no';
			}
		}
		update_option( self::OPTION, $opt, false );

		$name = sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) );
		if ( '' !== $name ) {
			update_option( 'woocommerce_email_from_name', $name );
		}
		$from = sanitize_email( wp_unslash( $_POST['from_address'] ?? '' ) );
		if ( is_email( $from ) ) {
			update_option( 'woocommerce_email_from_address', $from );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lorie-emails&lorie_msg=saved' ) );
		exit;
	}

	public static function page() {
		$groups = array();
		foreach ( self::flow() as $key => $def ) {
			$groups[ $def['group'] ][ $key ] = $def;
		}
		$me      = wp_get_current_user()->user_email;
		$from    = (string) get_option( 'woocommerce_email_from_address' );
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$contact = lorie_get( 'email_contact' );
		Lorie_Admin::header( 'E-mails', 'Tudo que a loja envia sozinha, do cadastro à entrega, com a cara da marca. Ligue ou desligue cada aviso, veja como fica e mande um teste para você.' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lorie_save_emails">
			<?php wp_nonce_field( 'lorie_save_emails' ); ?>

			<?php foreach ( $groups as $group => $items ) : ?>
				<section class="lorie-card">
					<h2 class="lorie-h2"><?php echo esc_html( $group ); ?></h2>
					<ul class="lorie-mails">
						<?php foreach ( $items as $key => $def ) : ?>
							<li>
								<label class="lorie-switch">
									<input type="checkbox" name="on[<?php echo esc_attr( $key ); ?>]" value="1" aria-label="<?php echo esc_attr( 'Enviar: ' . $def['label'] ); ?>" <?php checked( self::enabled( $key ) ); ?> <?php disabled( ! empty( $def['locked'] ) ); ?>><span></span>
								</label>
								<div class="lorie-mails__text"><strong><?php echo esc_html( $def['label'] ); ?></strong><small><?php echo esc_html( $def['when'] ); ?></small></div>
								<span class="lorie-mails__actions">
									<a class="lorie-btn lorie-btn--sm" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lorie_email_preview&key=' . $key ), 'lorie_email_preview' ) ); ?>">Ver como fica</a>
									<a class="lorie-btn lorie-btn--sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lorie_email_test&key=' . $key ), 'lorie_email_test' ) ); ?>">Enviar teste</a>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>

			<section class="lorie-card">
				<h2 class="lorie-h2">Quem aparece como remetente</h2>
				<div class="lorie-cols lorie-cols--fields">
					<div class="lorie-field">
						<label for="m_from_name">Nome do remetente</label>
						<input type="text" id="m_from_name" name="from_name" value="<?php echo esc_attr( (string) get_option( 'woocommerce_email_from_name' ) ); ?>">
					</div>
					<div class="lorie-field">
						<label for="m_from_address">E-mail do remetente</label>
						<input type="email" id="m_from_address" name="from_address" value="<?php echo esc_attr( $from ); ?>">
					</div>
				</div>
				<p class="lorie-help">As respostas das clientes e os avisos para você vão para <strong><?php echo esc_html( $contact ? $contact : 'o e-mail do administrador' ); ?></strong>, o "E-mail de contato" de <a href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-config' ) ); ?>">Configurações</a>.</p>
				<p class="lorie-help">Os testes são enviados para <strong><?php echo esc_html( $me ); ?></strong>, o e-mail de quem está usando o painel agora.</p>
				<?php if ( $from && false === strpos( $from, '@' . preg_replace( '/^www\./', '', $host ) ) ) : ?>
					<div class="lorie-status"><span class="lorie-pill lorie-pill--warn">Atenção</span> O e-mail do remetente não é do endereço da loja (<?php echo esc_html( $host ); ?>). Com a loja publicada, use um e-mail do próprio domínio, senão as mensagens tendem a cair no spam.</div>
				<?php endif; ?>
			</section>

			<div class="lorie-savebar"><button class="lorie-btn lorie-btn--primary" type="submit">Salvar</button></div>
		</form>
		<?php
		Lorie_Admin::footer();
	}
}
