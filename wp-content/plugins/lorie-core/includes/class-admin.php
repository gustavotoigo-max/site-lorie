<?php
/**
 * Painel da artesã dentro do WordPress (menu "Lorié"): visão geral de vendas,
 * atalhos e páginas de configuração. Encomendas, Envios e Produtos têm classes próprias.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
		add_filter( 'parent_file', array( __CLASS__, 'slides_parent' ) );
	}

	public static function is_lorie_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore
		return 0 === strpos( $page, 'lorie' );
	}

	public static function body_class( $classes ) {
		return self::is_lorie_screen() ? $classes . ' lorie-admin-screen' : $classes;
	}

	public static function count_status( $statuses ) {
		$n = 0;
		foreach ( (array) $statuses as $s ) {
			$n += (int) wc_orders_count( $s );
		}
		return $n;
	}

	public static function menu() {
		$cap      = 'manage_woocommerce';
		$active   = self::count_status( array( 'processing', 'lorie-review', 'lorie-production' ) );
		$to_ship  = self::count_status( array( 'lorie-ready' ) );
		$badge    = fn( $n ) => $n ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>' : '';
		$icon     = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 17.5s-6.5-3.9-6.5-8.6A3.6 3.6 0 0 1 10 6.6a3.6 3.6 0 0 1 6.5 2.3c0 4.7-6.5 8.6-6.5 8.6z"/></svg>' );

		add_menu_page( 'Lorié', 'Lorié' . $badge( $active ), $cap, 'lorie', array( __CLASS__, 'page_dashboard' ), $icon, 2 );
		add_submenu_page( 'lorie', 'Painel', 'Painel', $cap, 'lorie', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'lorie', 'Encomendas', 'Encomendas' . $badge( $active ), $cap, 'lorie-encomendas', array( 'Lorie_Board', 'page' ) );
		add_submenu_page( 'lorie', 'Envios', 'Envios' . $badge( $to_ship ), $cap, 'lorie-envios', array( 'Lorie_Shipping', 'page' ) );
		add_submenu_page( 'lorie', 'Produtos', 'Produtos', $cap, 'lorie-produtos', array( 'Lorie_Products_Admin', 'page_list' ) );
		add_submenu_page( 'lorie', 'Novo produto', 'Novo produto', $cap, 'lorie-produto', array( 'Lorie_Products_Admin', 'page_edit' ) );
		add_submenu_page( 'lorie', 'Slides do topo', 'Slides do topo', $cap, 'edit.php?post_type=lorie_slide' );
		add_submenu_page( 'lorie', 'Instagram', 'Instagram', $cap, 'lorie-instagram', array( __CLASS__, 'page_instagram' ) );
		add_submenu_page( 'lorie', 'Pagamentos', 'Pagamentos', $cap, 'lorie-pagamentos', array( __CLASS__, 'page_payments' ) );
		add_submenu_page( 'lorie', 'E-mails', 'E-mails', $cap, 'lorie-emails', array( 'Lorie_Emails', 'page' ) );
		add_submenu_page( 'lorie', 'Newsletter', 'Newsletter', $cap, 'lorie-newsletter', array( __CLASS__, 'page_newsletter' ) );
		add_submenu_page( 'lorie', 'Configurações', 'Configurações', $cap, 'lorie-config', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'lorie', 'Textos e fotos do site', 'Textos e fotos do site', 'edit_theme_options', 'customize.php?autofocus[panel]=lorie_panel' );
		add_submenu_page( 'lorie', 'Assistente de configuração', 'Assistente', 'manage_options', 'lorie-assistente', array( 'Lorie_Installer', 'page' ) );
	}

	public static function slides_parent( $parent ) {
		global $current_screen;
		if ( $current_screen && 'lorie_slide' === $current_screen->post_type ) {
			return 'lorie';
		}
		return $parent;
	}

	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$bar->add_node( array( 'id' => 'lorie-panel', 'title' => '♥ Painel Lorié', 'href' => admin_url( 'admin.php?page=lorie' ) ) );
		$bar->add_node( array( 'parent' => 'lorie-panel', 'id' => 'lorie-enc', 'title' => 'Encomendas', 'href' => admin_url( 'admin.php?page=lorie-encomendas' ) ) );
		$bar->add_node( array( 'parent' => 'lorie-panel', 'id' => 'lorie-env', 'title' => 'Envios', 'href' => admin_url( 'admin.php?page=lorie-envios' ) ) );
		$bar->add_node( array( 'parent' => 'lorie-panel', 'id' => 'lorie-new', 'title' => 'Novo produto', 'href' => admin_url( 'admin.php?page=lorie-produto' ) ) );
	}

	public static function assets( $hook ) {
		if ( ! self::is_lorie_screen() ) {
			return;
		}
		wp_enqueue_style( 'lorie-admin', LORIE_URL . 'assets/css/admin.css', array(), LORIE_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'lorie-qrcode', LORIE_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'lorie-admin', LORIE_URL . 'assets/js/admin.js', array( 'lorie-qrcode' ), LORIE_VERSION, true );
		wp_localize_script( 'lorie-admin', 'LORIE_ADMIN', array(
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'lorie_admin' ),
			'logo'   => lorie_logo_url( 'circle' ),
			'store'  => lorie_get( 'store_name' ),
			'tagline'=> lorie_get( 'tagline' ),
			'sender' => array(
				'name'     => lorie_get( 'sender_name' ),
				'street'   => lorie_get( 'sender_street' ),
				'district' => lorie_get( 'sender_district' ),
				'city'     => lorie_get( 'sender_city' ),
				'state'    => lorie_get( 'sender_state' ),
				'cep'      => lorie_get( 'sender_cep' ),
				'phone'    => lorie_get( 'sender_phone' ),
			),
		) );
	}

	/* ------------------------------------------------------------------ Layout */

	public static function header( $title, $subtitle = '', $actions = '' ) {
		$page  = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'lorie'; // phpcs:ignore
		$tabs  = array(
			'lorie'            => 'Painel',
			'lorie-encomendas' => 'Encomendas',
			'lorie-envios'     => 'Envios',
			'lorie-produtos'   => 'Produtos',
			'lorie-pagamentos' => 'Pagamentos',
			'lorie-emails'     => 'E-mails',
			'lorie-config'     => 'Configurações',
		);
		?>
		<div class="lorie-wrap">
			<header class="lorie-top">
				<a class="lorie-top__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie' ) ); ?>">
					<img src="<?php echo esc_url( lorie_logo_url( 'monogram' ) ); ?>" alt="" width="28" height="40">
					<span>Lorié <em>ateliê</em></span>
				</a>
				<nav class="lorie-top__nav">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<a class="<?php echo $slug === $page || ( 'lorie-produtos' === $slug && 'lorie-produto' === $page ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<a class="lorie-top__site" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank">Ver loja ↗</a>
			</header>
			<div class="lorie-head">
				<div>
					<h1 class="lorie-h1"><?php echo esc_html( $title ); ?></h1>
					<?php if ( $subtitle ) : ?>
						<p class="lorie-sub"><?php echo wp_kses_post( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
				<div class="lorie-head__actions"><?php echo $actions; // phpcs:ignore ?></div>
			</div>
			<?php self::flash(); ?>
		<?php
	}

	public static function footer() {
		echo '</div>';
	}

	public static function flash() {
		$m = isset( $_GET['lorie_msg'] ) ? sanitize_key( $_GET['lorie_msg'] ) : ''; // phpcs:ignore
		$map = array(
			'saved'   => array( 'ok', 'Alterações salvas.' ),
			'none'    => array( 'error', 'Nada foi salvo: a loja precisa de pelo menos uma forma de pagamento funcionando.' ),
			'mpnone'  => array( 'error', 'Nada foi salvo: para ativar o Mercado Pago, deixe ligado o Pix ou o cartão de crédito.' ),
			'created' => array( 'ok', 'Produto salvo e publicado no catálogo.' ),
			'setup'   => array( 'ok', 'Loja configurada! Confira o site.' ),
			'mailtest' => array( 'ok', 'E-mail de teste enviado para o seu endereço. Se não aparecer em alguns minutos, olhe a caixa de spam.' ),
			'mailfail' => array( 'error', 'O e-mail de teste não saiu. O envio de e-mails do site pode não estar configurado (veja o guia 11).' ),
		);
		if ( isset( $map[ $m ] ) ) {
			echo '<div class="lorie-flash lorie-flash--' . esc_attr( $map[ $m ][0] ) . '">' . esc_html( $map[ $m ][1] ) . '</div>';
		}
	}

	public static function money( $v ) {
		return 'R$ ' . number_format( (float) $v, 2, ',', '.' );
	}

	/* ------------------------------------------------------------------ Painel */

	public static function page_dashboard() {
		$paid   = array( 'processing', 'lorie-review', 'lorie-production', 'lorie-ready', 'lorie-shipped', 'completed' );
		$since  = strtotime( '-29 days', strtotime( 'today', current_time( 'timestamp' ) ) );
		$orders = wc_get_orders( array(
			'status'       => $paid,
			'limit' => 500,
			'date_created' => '>=' . $since,
		) );

		$month_start = strtotime( gmdate( 'Y-m-01', current_time( 'timestamp' ) ) );
		$month_total = 0;
		$month_count = 0;
		$days        = array();
		for ( $i = 13; $i >= 0; $i-- ) {
			$days[ gmdate( 'Y-m-d', strtotime( "-{$i} days", current_time( 'timestamp' ) ) ) ] = 0;
		}
		foreach ( $orders as $o ) {
			$ts = $o->get_date_created() ? $o->get_date_created()->getOffsetTimestamp() : 0;
			$net = (float) $o->get_total() - (float) $o->get_total_refunded();
			if ( $ts >= $month_start ) {
				$month_total += $net;
				$month_count++;
			}
			$d = gmdate( 'Y-m-d', $ts );
			if ( isset( $days[ $d ] ) ) {
				$days[ $d ] += $net;
			}
		}
		$active  = self::count_status( array( 'processing', 'lorie-review', 'lorie-production' ) );
		$review  = self::count_status( array( 'lorie-review' ) );
		$to_ship = self::count_status( array( 'lorie-ready' ) );
		$ticket  = $month_count ? $month_total / $month_count : 0;

		$actions = '<a class="lorie-btn lorie-btn--primary" href="' . esc_url( admin_url( 'admin.php?page=lorie-produto' ) ) . '">+ Novo produto</a>';
		$hello   = wp_get_current_user()->first_name ? wp_get_current_user()->first_name : wp_get_current_user()->display_name;
		self::header( 'Olá, ' . $hello . ' ♥', 'Resumo do ateliê hoje, ' . date_i18n( 'j \d\e F' ) . '.', $actions );
		?>
		<section class="lorie-kpis">
			<div class="lorie-kpi"><span class="lorie-kpi__label">Vendas no mês</span><strong class="lorie-kpi__value"><?php echo esc_html( self::money( $month_total ) ); ?></strong><span class="lorie-kpi__hint"><?php echo (int) $month_count; ?> pedido(s)</span></div>
			<a class="lorie-kpi lorie-kpi--link" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-encomendas' ) ); ?>"><span class="lorie-kpi__label">Encomendas ativas</span><strong class="lorie-kpi__value"><?php echo (int) $active; ?></strong><span class="lorie-kpi__hint"><?php echo (int) $review; ?> aguardando avaliação</span></a>
			<a class="lorie-kpi lorie-kpi--link" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-envios' ) ); ?>"><span class="lorie-kpi__label">Prontas para enviar</span><strong class="lorie-kpi__value"><?php echo (int) $to_ship; ?></strong><span class="lorie-kpi__hint">gerar etiqueta</span></a>
			<div class="lorie-kpi"><span class="lorie-kpi__label">Ticket médio (mês)</span><strong class="lorie-kpi__value"><?php echo esc_html( self::money( $ticket ) ); ?></strong><span class="lorie-kpi__hint">por pedido</span></div>
		</section>

		<div class="lorie-cols">
			<section class="lorie-card lorie-card--chart">
				<h2 class="lorie-h2">Vendas — últimos 14 dias</h2>
				<?php echo self::bar_chart( $days ); // phpcs:ignore ?>
			</section>
			<section class="lorie-card">
				<h2 class="lorie-h2">Atalhos</h2>
				<div class="lorie-shortcuts">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produto' ) ); ?>"><span>＋</span>Cadastrar peça</a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=lorie_slide' ) ); ?>"><span>▣</span>Fotos do slider</a>
					<a href="<?php echo esc_url( admin_url( 'customize.php?autofocus[panel]=lorie_panel' ) ); ?>"><span>✎</span>Textos e fotos</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-instagram' ) ); ?>"><span>◎</span>Instagram</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-pagamentos' ) ); ?>"><span>$</span>Pagamentos</a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_coupon' ) ); ?>"><span>%</span>Cupons</a>
				</div>
			</section>
		</div>

		<div class="lorie-cols">
			<section class="lorie-card">
				<h2 class="lorie-h2">Últimos pedidos</h2>
				<?php
				$recent = wc_get_orders( array( 'limit' => 8, 'orderby' => 'date', 'order' => 'DESC', 'status' => array_merge( $paid, array( 'pending', 'cancelled', 'refunded' ) ) ) );
				if ( ! $recent ) {
					echo '<p class="lorie-empty">Nenhum pedido ainda. Assim que a primeira cliente comprar, ele aparece aqui.</p>';
				} else {
					echo '<table class="lorie-table"><thead><tr><th>Pedido</th><th>Cliente</th><th>Status</th><th>Pagamento</th><th class="num">Total</th></tr></thead><tbody>';
					foreach ( $recent as $o ) {
						$pay = lorie_pay_status( $o );
						echo '<tr><td><a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a><br><small>' . esc_html( $o->get_date_created() ? $o->get_date_created()->date_i18n( 'd/m H:i' ) : '' ) . '</small></td>'
							. '<td>' . esc_html( $o->get_formatted_billing_full_name() ) . '</td>'
							. '<td><span class="lorie-pill lorie-pill--' . esc_attr( $o->get_status() ) . '">' . esc_html( wc_get_order_status_name( $o->get_status() ) ) . '</span></td>'
							. '<td><span class="lorie-pay lorie-pay--' . esc_attr( $pay ) . '">' . esc_html( lorie_pay_status_labels()[ $pay ] ?? $pay ) . '</span></td>'
							. '<td class="num">' . esc_html( self::money( $o->get_total() ) ) . '</td></tr>';
					}
					echo '</tbody></table>';
				}
				?>
			</section>
			<section class="lorie-card">
				<h2 class="lorie-h2">Estoque baixo</h2>
				<?php
				$low = wc_get_products( array( 'limit' => 200, 'manage_stock' => true, 'type' => array( 'simple', 'variation' ), 'return' => 'objects' ) );
				$low = array_slice( array_filter( $low, fn( $p ) => $p->get_manage_stock() && $p->get_stock_quantity() <= 2 ), 0, 8 );
				if ( ! $low ) {
					echo '<p class="lorie-empty">Tudo certo com o estoque. ✓</p>';
				} else {
					echo '<ul class="lorie-list">';
					foreach ( $low as $p ) {
						$parent = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
						$variant = $p->is_type( 'variation' ) ? wc_get_formatted_variation( $p, true, false ) : '';
						echo '<li><span><a href="' . esc_url( admin_url( 'admin.php?page=lorie-produto&id=' . $parent ) ) . '">' . esc_html( $p->get_name() ) . '</a>' . ( $variant ? ' <small class="lorie-muted">' . esc_html( $variant ) . '</small>' : '' ) . '</span><span class="lorie-pill lorie-pill--warn">' . (int) $p->get_stock_quantity() . ' un.</span></li>';
					}
					echo '</ul>';
				}
				?>
			</section>
		</div>
		<?php
		self::footer();
	}

	private static function bar_chart( $days ) {
		$max = max( 1, max( $days ) );
		$w   = 640;
		$h   = 200;
		$n   = count( $days );
		$bw  = $w / $n;
		$svg = '<svg class="lorie-chart" viewBox="0 0 ' . $w . ' ' . ( $h + 28 ) . '" role="img" aria-label="Vendas por dia">';
		$i   = 0;
		foreach ( $days as $d => $v ) {
			$bh   = $v > 0 ? max( 4, ( $v / $max ) * ( $h - 20 ) ) : 2;
			$x    = $i * $bw + $bw * 0.18;
			$y    = $h - $bh;
			$svg .= '<g><title>' . esc_html( date_i18n( 'd/m', strtotime( $d ) ) . ' — ' . self::money( $v ) ) . '</title>';
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $y, 1 ) . '" width="' . round( $bw * 0.64, 1 ) . '" height="' . round( $bh, 1 ) . '" rx="4" class="' . ( $v > 0 ? 'bar' : 'bar bar--zero' ) . '"/></g>';
			if ( 0 === $i % 2 ) {
				$svg .= '<text x="' . round( $x + $bw * 0.32, 1 ) . '" y="' . ( $h + 18 ) . '" text-anchor="middle">' . esc_html( date_i18n( 'd/m', strtotime( $d ) ) ) . '</text>';
			}
			$i++;
		}
		return $svg . '</svg>';
	}

	/* ------------------------------------------------------------------ Pagamentos */

	public static function page_payments() {
		$s        = Lorie_Payments::get();
		$log      = get_option( Lorie_Payments::LOG, array() );
		$active   = Lorie_Payments::active_methods( $s );
		$has_cred = Lorie_MercadoPago::has_credentials();
		$account  = Lorie_MercadoPago::account();
		$tok_cfg  = defined( 'LORIE_MP_ACCESS_TOKEN' ) && LORIE_MP_ACCESS_TOKEN;
		$sec_cfg  = defined( 'LORIE_MP_WEBHOOK_SECRET' ) && LORIE_MP_WEBHOOK_SECRET;
		$has_sec  = '' !== Lorie_MercadoPago::webhook_secret();
		$mp_on    = in_array( 'mercadopago', $active, true );
		$pix_on   = in_array( 'pix_direct', $active, true );
		$real     = $mp_on || $pix_on;
		$https    = 0 === strpos( home_url(), 'https://' );
		$names    = array();
		if ( $mp_on ) {
			$names[] = 'Mercado Pago (' . implode( ' e ', array_filter( array( $s['pix_enabled'] ? 'Pix' : '', $s['credit_card_enabled'] ? 'cartão em até ' . (int) $s['max_installments'] . 'x' : '' ) ) ) . ')';
		}
		if ( $pix_on ) {
			$names[] = 'Pix direto na sua conta';
		}
		if ( $s['test_mode'] ) {
			$names[] = 'código de teste (não cobra)';
		}
		self::header( 'Pagamentos', 'Escolha como suas clientes podem pagar. As regras valem para <strong>novos</strong> pedidos.' );

		$warn  = isset( $_GET['lorie_warn'] ) ? array_map( 'sanitize_key', explode( ',', (string) wp_unslash( $_GET['lorie_warn'] ) ) ) : array(); // phpcs:ignore
		$texts = array(
			'mptoken' => 'O Mercado Pago recusou o Access Token colado. Copie de novo o Access Token completo (ele começa com APP_USR-). As outras alterações foram salvas.',
			'mpcred'  => 'O Mercado Pago está ligado, mas ainda falta colar o Access Token. Ele só aparece para a cliente depois disso.',
			'pixkey'  => 'A chave Pix ou o nome do recebedor não estão corretos, então o Pix direto ficou desligado. Confira os campos e ligue de novo.',
		);
		foreach ( $warn as $w ) {
			if ( isset( $texts[ $w ] ) ) {
				echo '<div class="lorie-flash lorie-flash--error">' . esc_html( $texts[ $w ] ) . '</div>';
			}
		}
		?>
		<div class="lorie-status">
			<strong>Hoje a cliente pode pagar com:</strong>
			<?php foreach ( $names as $n ) : ?>
				<span class="lorie-pill lorie-pill--ok"><?php echo esc_html( $n ); ?></span>
			<?php endforeach; ?>
		</div>
		<?php if ( $s['test_mode'] && $real ) : ?>
			<div class="lorie-flash lorie-flash--error">O <strong>pagamento de teste</strong> ainda está ligado: quem souber o código conclui um pedido sem pagar. Desligue-o antes de divulgar a loja.</div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
			<input type="hidden" name="action" value="lorie_save_payments">
			<?php wp_nonce_field( 'lorie_save_payments' ); ?>
			<div class="lorie-cols">
			<section class="lorie-card">
				<h2 class="lorie-h2">Mercado Pago
					<?php if ( $mp_on ) : ?>
						<span class="lorie-pill lorie-pill--ok">ativo</span>
					<?php elseif ( $has_cred ) : ?>
						<span class="lorie-pill">conectado, desligado</span>
					<?php else : ?>
						<span class="lorie-pill lorie-pill--warn">falta conectar</span>
					<?php endif; ?>
				</h2>
				<p class="lorie-muted">A cliente paga na página do Mercado Pago (Pix ou cartão) e o pedido é confirmado sozinho. O Mercado Pago cobra uma taxa por venda.</p>
				<label class="lorie-switch"><input type="checkbox" name="mp_enabled" value="1" <?php checked( $s['mp_enabled'] ); ?>><span></span> Ativar o <strong>Mercado Pago</strong> na loja</label>
				<div class="lorie-sub-opts">
					<label class="lorie-switch"><input type="checkbox" name="pix_enabled" value="1" <?php checked( $s['pix_enabled'] ); ?>><span></span> Aceitar <strong>Pix</strong></label>
					<label class="lorie-switch"><input type="checkbox" name="credit_card_enabled" value="1" <?php checked( $s['credit_card_enabled'] ); ?> data-toggle-target="#lorie-installments"><span></span> Aceitar <strong>cartão de crédito</strong></label>
					<div id="lorie-installments" class="lorie-field">
						<label for="max_installments">Máximo de parcelas no cartão</label>
						<select name="max_installments" id="max_installments">
							<?php for ( $i = 1; $i <= 12; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>" <?php selected( (int) $s['max_installments'], $i ); ?>><?php echo (int) $i; ?>x</option>
							<?php endfor; ?>
						</select>
					</div>
				</div>
				<?php if ( $mp_on && $s['pix_enabled'] && false === Lorie_MercadoPago::account_has_pix() ) : ?>
					<p class="lorie-flash lorie-flash--error">Sua conta do Mercado Pago ainda não tem <strong>chave Pix</strong> cadastrada, então o Pix não aparece para a cliente. Cadastre uma chave no app do Mercado Pago.</p>
				<?php endif; ?>

				<details class="lorie-more" <?php echo $has_cred ? '' : 'open'; ?>>
					<summary>Conexão com a sua conta <?php echo $has_cred ? '— conectada' . ( $account ? ' (' . esc_html( $account ) . ')' : '' ) : '— falta colar o Access Token'; ?></summary>
					<div class="lorie-field">
						<label for="mp_access_token">Access Token</label>
						<?php if ( $tok_cfg ) : ?>
							<p class="lorie-help">Definido no arquivo <code>wp-config.php</code> do site (<?php echo esc_html( Lorie_MercadoPago::tail( Lorie_MercadoPago::access_token() ) ); ?>).</p>
						<?php else : ?>
							<input type="password" id="mp_access_token" name="mp_access_token" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $has_cred ? esc_attr( 'Salvo (' . Lorie_MercadoPago::tail( Lorie_MercadoPago::access_token() ) . ') — cole aqui só para trocar' ) : 'Cole aqui (começa com APP_USR-)'; ?>">
							<p class="lorie-help">Fica guardado só no servidor e nunca aparece no site. Não envie esse código para ninguém.</p>
						<?php endif; ?>
					</div>
					<div class="lorie-field">
						<label for="mp_webhook_secret">Assinatura secreta dos avisos (webhook)</label>
						<?php if ( $sec_cfg ) : ?>
							<p class="lorie-help">Definida no arquivo <code>wp-config.php</code> do site.</p>
						<?php else : ?>
							<input type="password" id="mp_webhook_secret" name="mp_webhook_secret" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $has_sec ? esc_attr( 'Salva (' . Lorie_MercadoPago::tail( Lorie_MercadoPago::webhook_secret() ) . ') — cole aqui só para trocar' ) : 'Cole aqui a assinatura secreta'; ?>">
						<?php endif; ?>
					</div>
					<div class="lorie-field">
						<label>Endereço para os avisos de pagamento</label>
						<code class="lorie-copy"><?php echo esc_html( Lorie_MercadoPago::webhook_url() ); ?></code>
						<p class="lorie-help">No painel do Mercado Pago, em <em>Suas integrações › Webhooks</em>, cole este endereço e marque o evento <strong>Order (Mercado Pago)</strong>. É por ele que o pedido é confirmado mesmo se a cliente fechar a página.</p>
						<?php if ( ! $https ) : ?>
							<p class="lorie-help"><strong>Este site está sem HTTPS</strong> (site de testes): o Mercado Pago não consegue enviar avisos para cá. O pedido é confirmado quando a cliente volta para a loja.</p>
						<?php elseif ( $has_cred && ! $has_sec ) : ?>
							<p class="lorie-help"><strong>Falta a assinatura secreta:</strong> sem ela o site não consegue conferir se o aviso veio mesmo do Mercado Pago (o pagamento é sempre consultado no Mercado Pago antes de valer, mas cole a assinatura para ficar completo).</p>
						<?php endif; ?>
					</div>
					<?php if ( $has_cred && ! $tok_cfg ) : ?>
						<label class="lorie-check-sm"><input type="checkbox" name="mp_clear" value="1"> Apagar as credenciais salvas</label>
					<?php endif; ?>
				</details>
			</section>

			<section class="lorie-card">
				<h2 class="lorie-h2">Pix direto na sua conta
					<span class="lorie-pill <?php echo $pix_on ? 'lorie-pill--ok' : ''; ?>"><?php echo $pix_on ? 'ativo' : 'desligado'; ?></span>
				</h2>
				<p class="lorie-muted">A cliente vê o QR Code e o “copia e cola” com o valor do pedido e paga para a sua chave. Sem taxa. O site <strong>não</strong> fica sabendo sozinho que o Pix caiu: você confere no banco e clica em <em>Recebi o Pix</em> em Encomendas.</p>
				<label class="lorie-switch"><input type="checkbox" name="pix_direct_enabled" value="1" <?php checked( $s['pix_direct_enabled'] ); ?>><span></span> Aceitar <strong>Pix direto</strong></label>
				<div class="lorie-field">
					<label for="pix_key">Sua chave Pix</label>
					<div class="lorie-inline">
						<select name="pix_key_type" aria-label="Tipo da chave">
							<?php foreach ( Lorie_Pix::key_types() as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['pix_key_type'], $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" id="pix_key" name="pix_key" value="<?php echo esc_attr( $s['pix_key'] ); ?>" autocomplete="off">
					</div>
				</div>
				<div class="lorie-field">
					<label for="pix_name">Nome de quem recebe (como está no banco)</label>
					<input type="text" id="pix_name" name="pix_name" value="<?php echo esc_attr( $s['pix_name'] ); ?>" maxlength="60" autocomplete="off">
				</div>
				<div class="lorie-field">
					<label for="pix_city">Cidade</label>
					<input type="text" id="pix_city" name="pix_city" value="<?php echo esc_attr( $s['pix_city'] ); ?>" maxlength="40" autocomplete="off">
				</div>
				<p class="lorie-help">Depois de salvar, faça um pedido de teste de valor baixo e leia o QR Code com o app do seu banco para conferir se aparece o seu nome.</p>
			</section>

			<section class="lorie-card">
				<h2 class="lorie-h2">Pagamento de teste
					<span class="lorie-pill <?php echo $s['test_mode'] ? 'lorie-pill--warn' : ''; ?>"><?php echo $s['test_mode'] ? 'ligado' : 'desligado'; ?></span>
				</h2>
				<p class="lorie-muted">Serve só para experimentar a loja: o pedido é aprovado quando a pessoa digita o código abaixo. Nenhum valor é cobrado.</p>
				<label class="lorie-switch"><input type="checkbox" name="test_mode" value="1" <?php checked( $s['test_mode'] ); ?>><span></span> Ativar pagamento por código</label>
				<div class="lorie-field">
					<label for="test_code">Código</label>
					<input type="text" id="test_code" name="test_code" value="<?php echo esc_attr( $s['test_code'] ); ?>" style="text-transform:uppercase;letter-spacing:.12em;font-weight:600">
				</div>
				<label class="lorie-switch"><input type="checkbox" name="show_hint" value="1" <?php checked( $s['show_hint'] ); ?>><span></span> Mostrar o código como dica no carrinho</label>
				<p class="lorie-help">A dica só aparece enquanto o teste for a única forma de pagamento.</p>
			</section>
			</div>
			<p class="lorie-savebar"><button class="lorie-btn lorie-btn--primary" type="submit">Salvar pagamentos</button></p>
		</form>
		<section class="lorie-card">
			<h2 class="lorie-h2">Histórico de alterações</h2>
			<?php if ( ! $log ) : ?>
				<p class="lorie-empty">Nenhuma alteração registrada ainda.</p>
			<?php else : ?>
				<table class="lorie-table"><thead><tr><th>Quando</th><th>Quem</th><th>O que mudou</th></tr></thead><tbody>
				<?php foreach ( array_slice( $log, 0, 30 ) as $row ) : ?>
					<tr><td><?php echo esc_html( date_i18n( 'd/m/Y H:i', $row['t'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?></td><td><?php echo esc_html( $row['user'] ); ?></td><td><?php echo esc_html( implode( ' · ', $row['changes'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</section>
		<?php
		self::footer();
	}

	/* ------------------------------------------------------------------ Configurações */

	public static function page_settings() {
		$s = lorie_settings();
		self::header( 'Configurações da loja', 'Dados de contato, WhatsApp, remetente das etiquetas e login com Google.' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lorie_save_settings">
			<?php wp_nonce_field( 'lorie_save_settings' ); ?>
			<div class="lorie-cols">
			<?php foreach ( Lorie_Settings::fields() as $group => $fields ) : ?>
				<section class="lorie-card">
					<h2 class="lorie-h2"><?php echo esc_html( $group ); ?></h2>
					<?php foreach ( $fields as $key => $def ) : ?>
						<div class="lorie-field">
							<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def[0] ); ?></label>
							<input type="<?php echo 'number' === $def[1] ? 'number' : esc_attr( $def[1] ); ?>" step="any" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" <?php echo isset( $def[2] ) ? 'placeholder="' . esc_attr( $def[2] ) . '"' : ''; ?>>
						</div>
					<?php endforeach; ?>
					<?php if ( 'Loja' === $group && '5500000000000' === $s['whatsapp'] ) : ?>
						<p class="lorie-flash lorie-flash--error">O WhatsApp ainda está com o número provisório. Coloque o número da loja.</p>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			</div>
			<section class="lorie-card">
				<h2 class="lorie-h2">Login com Google</h2>
				<p class="lorie-muted">Crie as credenciais no Google Cloud (passo a passo em <code>docs/03-login-com-google.md</code>). URI de redirecionamento autorizada:<br><code class="lorie-copy"><?php echo esc_html( Lorie_Google::callback_url() ); ?></code></p>
				<div class="lorie-cols">
					<div class="lorie-field">
						<label for="google_client_id">Client ID</label>
						<input type="text" id="google_client_id" name="google_client_id" value="<?php echo esc_attr( Lorie_Google::client_id() ); ?>" <?php disabled( defined( 'LORIE_GOOGLE_CLIENT_ID' ) ); ?>>
					</div>
					<div class="lorie-field">
						<label for="google_client_secret">Client Secret <small>(guardado no banco, nunca exibido)</small></label>
						<input type="password" id="google_client_secret" name="google_client_secret" value="<?php echo Lorie_Google::client_secret() ? '••••••••••••' : ''; ?>" autocomplete="new-password" <?php disabled( defined( 'LORIE_GOOGLE_CLIENT_SECRET' ) ); ?>>
					</div>
				</div>
				<p>Status: <?php echo Lorie_Google::enabled() ? '<span class="lorie-pill lorie-pill--ok">configurado</span>' : '<span class="lorie-pill lorie-pill--warn">não configurado</span>'; ?></p>
			</section>
			<p><button class="lorie-btn lorie-btn--primary" type="submit">Salvar configurações</button></p>
		</form>
		<?php
		self::footer();
	}

	/* ------------------------------------------------------------------ Instagram */

	public static function page_instagram() {
		$o = Lorie_Instagram::get();
		self::header( 'Instagram', 'Ligue a loja ao Instagram para vender por lá e escolha as fotos que aparecem na página inicial.' );
		?>
		<?php
		$social  = Lorie_Social::get();
		$catalog = Lorie_Social::catalog();
		$links   = Lorie_Social::links_url();
		$https   = 0 === strpos( home_url(), 'https://' );
		$warn    = isset( $_GET['lorie_warn'] ) ? sanitize_key( wp_unslash( $_GET['lorie_warn'] ) ) : ''; // phpcs:ignore
		if ( 'pixel' === $warn ) {
			echo '<div class="lorie-flash lorie-flash--error">O ID do Pixel tem só números (15 ou 16 dígitos). O campo ficou em branco; confira e cole de novo.</div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lorie_save_social">
			<?php wp_nonce_field( 'lorie_save_social' ); ?>
			<div class="lorie-cols">
			<section class="lorie-card">
				<h2 class="lorie-h2">Catálogo para o Instagram <span class="lorie-pill lorie-pill--ok"><?php echo count( $catalog['items'] ); ?> item(ns)</span></h2>
				<p class="lorie-muted">Com o catálogo, você marca as peças nas fotos e nos reels e o toque leva direto para a página da peça. O Meta lê este endereço sozinho, todos os dias: preço, foto e estoque ficam sempre iguais aos do site.</p>
				<div class="lorie-field">
					<label>Endereço do catálogo</label>
					<code class="lorie-copy"><?php echo esc_html( Lorie_Social::feed_url() ); ?></code>
					<p class="lorie-help">Cole no <em>Gerenciador de Comércio</em> do Meta, em <em>Catálogo › Fontes de dados › Feed de dados › Feed programado</em>. Cada cor e tamanho entra como uma opção da mesma peça.</p>
				</div>
				<?php if ( ! $https ) : ?>
					<p class="lorie-help"><strong>Este é o site de testes</strong> (sem HTTPS): o Meta só consegue ler o catálogo com a loja publicada.</p>
				<?php endif; ?>
				<?php if ( $catalog['skipped'] ) : ?>
					<p class="lorie-flash lorie-flash--error">Ficaram de fora: <?php echo esc_html( implode( '; ', array_map( fn( $s ) => $s['name'] . ' (' . $s['why'] . ')', array_slice( $catalog['skipped'], 0, 8 ) ) ) ); ?>.</p>
				<?php endif; ?>
				<?php if ( $catalog['odd_images'] ) : ?>
					<p class="lorie-help"><strong><?php echo (int) $catalog['odd_images']; ?> item(ns)</strong> estão com foto fora do formato JPG ou PNG e podem ser recusados pelo Meta. Troque a foto principal dessas peças por uma em JPG.</p>
				<?php endif; ?>
				<div class="lorie-field">
					<label for="domain_code">Verificação do domínio (Meta)</label>
					<input type="text" id="domain_code" name="domain_code" value="<?php echo esc_attr( $social['domain_code'] ); ?>" autocomplete="off" spellcheck="false" placeholder="Cole o código ou a linha &lt;meta …&gt; inteira">
					<p class="lorie-help">No Meta: <em>Configurações do negócio › Segurança da marca › Domínios</em>, opção “Adicionar uma metatag”. Depois de salvar aqui, clique em Verificar lá.</p>
				</div>
			</section>

			<section class="lorie-card">
				<h2 class="lorie-h2">Pixel do Meta <span class="lorie-pill <?php echo $social['pixel_id'] ? 'lorie-pill--ok' : ''; ?>"><?php echo $social['pixel_id'] ? 'ligado' : 'desligado'; ?></span></h2>
				<p class="lorie-muted">Mostra, no Gerenciador de Anúncios, quais posts e anúncios viraram visita, carrinho e compra, e permite anunciar para quem visitou a loja.</p>
				<div class="lorie-field">
					<label for="pixel_id">ID do Pixel (conjunto de dados)</label>
					<input type="text" id="pixel_id" name="pixel_id" value="<?php echo esc_attr( $social['pixel_id'] ); ?>" inputmode="numeric" autocomplete="off" placeholder="Só números">
					<p class="lorie-help">Fica no <em>Gerenciador de Eventos</em> do Meta. Deixe em branco para desligar.</p>
				</div>
				<p class="lorie-help">Com o Pixel ligado, o aviso de cookies da loja passa a perguntar <em>Aceitar</em> ou <em>Só os essenciais</em>, e o Pixel só funciona para quem aceita. Suas próprias visitas, com você conectada ao painel, não são contadas.</p>
				<p class="lorie-help"><strong>Antes de ligar:</strong> acrescente à Política de privacidade que a loja usa cookies do Meta (Instagram/Facebook) para medir anúncios.</p>
			</section>

			<section class="lorie-card">
				<h2 class="lorie-h2">Link da bio</h2>
				<p class="lorie-muted">Uma página leve da própria loja para pôr na bio do Instagram: catálogo, encomenda personalizada, WhatsApp e as peças mais novas.</p>
				<?php if ( $links ) : ?>
					<div class="lorie-field">
						<label>Endereço para colar na bio</label>
						<code class="lorie-copy"><?php echo esc_html( $links ); ?></code>
						<p class="lorie-help"><a href="<?php echo esc_url( $links ); ?>" target="_blank" rel="noopener">Ver a página ↗</a></p>
					</div>
				<?php else : ?>
					<p class="lorie-help">A página é criada sozinha quando o tema Lorié está ativo. Atualize esta tela.</p>
				<?php endif; ?>
				<h3 class="lorie-h3">Links extras <small class="lorie-muted">até 3, aparecem em destaque no topo</small></h3>
				<?php for ( $i = 0; $i < 3; $i++ ) : ?>
					<?php $l = $social['links'][ $i ] ?? array( 'label' => '', 'url' => '' ); ?>
					<div class="lorie-inline lorie-inline--link">
						<input type="text" name="link_label[]" value="<?php echo esc_attr( $l['label'] ); ?>" maxlength="40" placeholder="Texto do botão" aria-label="Texto do botão <?php echo (int) $i + 1; ?>">
						<input type="url" name="link_url[]" value="<?php echo esc_attr( $l['url'] ); ?>" placeholder="https://…" aria-label="Endereço do botão <?php echo (int) $i + 1; ?>">
					</div>
				<?php endfor; ?>
				<p class="lorie-help">Exemplos: “Feira de sábado”, “Coleção de inverno”, um reel novo.</p>
			</section>
			</div>
			<p class="lorie-savebar"><button class="lorie-btn lorie-btn--primary" type="submit">Salvar</button></p>
		</form>

		<h2 class="lorie-h2" style="margin-top:28px">Fotos do Instagram na página inicial</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lorie_save_instagram">
			<?php wp_nonce_field( 'lorie_save_instagram' ); ?>
			<section class="lorie-card">
				<h2 class="lorie-h2">Como mostrar</h2>
				<label class="lorie-radio"><input type="radio" name="ig_mode" value="manual" <?php checked( $o['mode'], 'manual' ); ?>> <strong>Manual</strong> — eu escolho as fotos e o link de cada post</label>
				<label class="lorie-radio"><input type="radio" name="ig_mode" value="auto" <?php checked( $o['mode'], 'auto' ); ?>> <strong>Automático</strong> — últimos posts pela API do Instagram (precisa de token)</label>
				<div class="lorie-field" style="max-width:520px">
					<label for="ig_token">Token de acesso (modo automático)</label>
					<input type="password" id="ig_token" name="ig_token" value="<?php echo get_option( Lorie_Instagram::TOKEN ) ? '••••••••••••' : ''; ?>" autocomplete="new-password">
					<label class="lorie-check-sm"><input type="checkbox" name="ig_token_clear" value="1"> remover token salvo</label>
				</div>
			</section>
			<section class="lorie-card">
				<h2 class="lorie-h2">Fotos (modo manual) <small class="lorie-muted">até 9</small></h2>
				<div class="lorie-ig-grid" data-lorie-ig>
					<?php
					$posts = $o['posts'];
					for ( $i = 0; $i < 9; $i++ ) :
						$p   = $posts[ $i ] ?? array( 'image' => 0, 'link' => '' );
						$src = $p['image'] ? wp_get_attachment_image_url( $p['image'], 'thumbnail' ) : '';
						?>
						<div class="lorie-ig-slot">
							<button type="button" class="lorie-ig-slot__img" data-pick-image style="<?php echo $src ? 'background-image:url(' . esc_url( $src ) . ')' : ''; ?>"><?php echo $src ? '' : '+ foto'; ?></button>
							<input type="hidden" name="ig_image[]" value="<?php echo (int) $p['image']; ?>">
							<input type="url" name="ig_link[]" value="<?php echo esc_attr( $p['link'] ); ?>" placeholder="Link do post">
							<button type="button" class="lorie-link-btn" data-clear-image>remover</button>
						</div>
					<?php endfor; ?>
				</div>
				<p><button class="lorie-btn lorie-btn--primary" type="submit">Salvar Instagram</button></p>
			</section>
		</form>
		<?php
		self::footer();
	}

	/* ------------------------------------------------------------------ Newsletter */

	public static function page_newsletter() {
		$list    = Lorie_Leads::all();
		$csv     = wp_nonce_url( admin_url( 'admin-post.php?action=lorie_newsletter_csv' ), 'lorie_newsletter_csv' );
		$actions = $list ? '<a class="lorie-btn" href="' . esc_url( $csv ) . '">Baixar planilha (CSV)</a>' : '';
		self::header( 'Newsletter', count( $list ) . ' pessoa(s) pediram para receber novidades.', $actions );
		echo '<section class="lorie-card">';
		if ( ! $list ) {
			echo '<p class="lorie-empty">Ainda não há inscritos. O formulário fica no fim da página inicial.</p>';
		} else {
			echo '<table class="lorie-table"><thead><tr><th>E-mail</th><th>Data</th><th></th></tr></thead><tbody>';
			foreach ( array_reverse( $list ) as $row ) {
				$del = wp_nonce_url( admin_url( 'admin-post.php?action=lorie_newsletter_delete&email=' . rawurlencode( $row['email'] ) ), 'lorie_newsletter_delete' );
				echo '<tr><td>' . esc_html( $row['email'] ) . '</td><td>' . esc_html( mysql2date( 'd/m/Y H:i', $row['date'] ) ) . '</td><td class="num"><a class="lorie-link-btn" href="' . esc_url( $del ) . '">remover</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section>';
		self::footer();
	}
}
