<?php
/**
 * Cadastro simplificado de produtos para a artesã: nome, categoria, preço, fotos,
 * cores e tamanhos (gera as variações automaticamente), estoque ou sob encomenda.
 * Cada combinação de cor e tamanho pode ter preço, promoção, estoque e disponibilidade
 * próprios, e cada cor pode ter a sua foto. Tudo o que fica em branco usa o valor geral
 * (ou simplesmente não aparece no site).
 * O editor completo do WooCommerce continua disponível para casos avançados.
 */

defined( 'ABSPATH' ) || exit;

class Lorie_Products_Admin {

	public static function init() {
		add_action( 'admin_post_lorie_save_product', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_lorie_trash_product', array( __CLASS__, 'trash' ) );
	}

	public static function parse_price( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		$v = preg_replace( '/[^\d,\.]/', '', $v );
		if ( false !== strpos( $v, ',' ) ) {
			$v = str_replace( '.', '', $v );
			$v = str_replace( ',', '.', $v );
		}
		return wc_format_decimal( $v, 2 );
	}

	public static function price_br( $v ) {
		return '' === $v || null === $v ? '' : number_format( (float) $v, 2, ',', '.' );
	}

	/** Número digitado à brasileira ("1.250,5") para float; vazio continua vazio. */
	public static function parse_num( $v ) {
		$v = preg_replace( '/[^\d,\.]/', '', trim( (string) $v ) );
		if ( '' === $v ) {
			return '';
		}
		if ( false !== strpos( $v, ',' ) ) {
			$v = str_replace( ',', '.', str_replace( '.', '', $v ) );
		}
		return (float) $v;
	}

	/** Número para exibir no campo, sem zeros sobrando ("350", "12,5"). */
	public static function num_br( $v, $dec = 1 ) {
		return str_replace( '.', ',', (string) round( (float) $v, $dec ) );
	}

	/* ------------------------------------------------------------------ Lista */

	public static function page_list() {
		$cat   = isset( $_GET['cat'] ) ? absint( $_GET['cat'] ) : 0; // phpcs:ignore
		$s     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$args  = array( 'limit' => 200, 'status' => array( 'publish', 'draft', 'private' ), 'orderby' => 'date', 'order' => 'DESC' );
		if ( $cat ) {
			$term = get_term( $cat, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		}
		if ( $s ) {
			$args['s'] = $s;
		}
		$products = wc_get_products( $args );
		$cats     = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );

		$actions = '<a class="lorie-btn lorie-btn--primary" href="' . esc_url( admin_url( 'admin.php?page=lorie-produto' ) ) . '">+ Novo produto</a>';
		Lorie_Admin::header( 'Produtos', count( $products ) . ' peça(s) no catálogo.', $actions );
		?>
		<div class="lorie-toolbar">
			<nav class="lorie-chips">
				<a class="<?php echo $cat ? '' : 'is-active'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produtos' ) ); ?>">Todos</a>
				<?php foreach ( $cats as $c ) : ?>
					<a class="<?php echo $cat === $c->term_id ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produtos&cat=' . $c->term_id ) ); ?>"><?php echo esc_html( $c->name ); ?> <small><?php echo (int) $c->count; ?></small></a>
				<?php endforeach; ?>
			</nav>
			<form method="get" class="lorie-search">
				<input type="hidden" name="page" value="lorie-produtos">
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" placeholder="Buscar peça…">
			</form>
		</div>
		<?php if ( ! $products ) : ?>
			<section class="lorie-card lorie-empty-state">
				<p>Nenhuma peça encontrada.</p>
				<a class="lorie-btn lorie-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produto' ) ); ?>">Cadastrar a primeira peça</a>
			</section>
		<?php else : ?>
			<div class="lorie-products">
				<?php foreach ( $products as $p ) : ?>
					<?php
					$colors = array();
					if ( $p->is_type( 'variable' ) ) {
						foreach ( wc_get_product_terms( $p->get_id(), 'pa_cor', array( 'fields' => 'all' ) ) as $t ) {
							$colors[] = $t;
						}
					}
					$stock = $p->is_in_stock() ? ( $p->managing_stock() ? $p->get_stock_quantity() . ' em estoque' : ( $p->is_type( 'variable' ) ? 'Disponível' : 'Sob encomenda' ) ) : 'Esgotado';
					$trash = wp_nonce_url( admin_url( 'admin-post.php?action=lorie_trash_product&id=' . $p->get_id() ), 'lorie_trash_' . $p->get_id() );
					?>
					<article class="lorie-product">
						<a class="lorie-product__img" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produto&id=' . $p->get_id() ) ); ?>">
							<?php echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?>
							<?php if ( 'publish' !== $p->get_status() ) : ?><span class="lorie-pill lorie-pill--warn">Rascunho</span><?php endif; ?>
							<?php if ( $p->is_featured() ) : ?><span class="lorie-pill lorie-pill--ok lorie-product__star">★ Destaque</span><?php endif; ?>
						</a>
						<div class="lorie-product__body">
							<small class="lorie-muted"><?php echo wp_kses_post( wc_get_product_category_list( $p->get_id(), ', ' ) ); ?></small>
							<h3><?php echo esc_html( $p->get_name() ); ?></h3>
							<div class="lorie-product__price"><?php echo wp_kses_post( $p->get_price_html() ); ?></div>
							<div class="lorie-product__meta">
								<span class="lorie-dots"><?php foreach ( $colors as $t ) : ?><i style="background:<?php echo esc_attr( Lorie_Colors::hex( $t ) ); ?>" title="<?php echo esc_attr( $t->name ); ?>"></i><?php endforeach; ?></span>
								<span class="lorie-muted"><?php echo esc_html( $stock ); ?></span>
							</div>
							<div class="lorie-product__actions">
								<a class="lorie-btn lorie-btn--sm" href="<?php echo esc_url( admin_url( 'admin.php?page=lorie-produto&id=' . $p->get_id() ) ); ?>">Editar</a>
								<a class="lorie-link-btn" href="<?php echo esc_url( get_permalink( $p->get_id() ) ); ?>" target="_blank">Ver</a>
								<a class="lorie-link-btn lorie-link-btn--danger" href="<?php echo esc_url( $trash ); ?>" data-confirm="Mover &quot;<?php echo esc_attr( $p->get_name() ); ?>&quot; para a lixeira?">Excluir</a>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
		Lorie_Admin::footer();
	}

	public static function trash() {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'delete_post', $id ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_trash_' . $id );
		wp_trash_post( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=lorie-produtos' ) );
		exit;
	}

	/* ------------------------------------------------------------------ Editor */

	public static function page_edit() {
		Lorie_Colors::ensure_attributes();
		Lorie_Colors::sort_sizes();
		$id      = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
		$product = $id ? wc_get_product( $id ) : null;
		$is_edit = (bool) $product;

		$sel_colors = array();
		$sel_sizes  = array();
		$stock_qty  = '';
		$price      = $product ? $product->get_regular_price() : '';
		$sale       = $product ? $product->get_sale_price() : '';
		$opt_state  = array(); // "t<cor>|t<tamanho>" => preço, promoção, estoque e disponibilidade próprios.
		$color_img  = array(); // "t<cor>" => id da foto.
		if ( $product && $product->is_type( 'variable' ) ) {
			$sel_colors = wc_get_product_terms( $id, 'pa_cor', array( 'fields' => 'ids' ) );
			$sel_sizes  = wc_get_product_terms( $id, 'pa_tamanho', array( 'fields' => 'ids' ) );
			$variations = array_filter( array_map( 'wc_get_product', $product->get_children() ) );
			$first      = $variations ? reset( $variations ) : null;
			$price      = $product->get_meta( '_lorie_base_price' );
			$sale       = $product->get_meta( '_lorie_base_sale' );
			if ( '' === $price && $first ) {
				$price = $first->get_regular_price();
				$sale  = $first->get_sale_price();
			}
			$stock_qty = $first && $first->managing_stock() ? $first->get_stock_quantity() : '';
			foreach ( $variations as $v ) {
				$a   = $v->get_attributes();
				$ct  = ! empty( $a['pa_cor'] ) ? get_term_by( 'slug', $a['pa_cor'], 'pa_cor' ) : null;
				$st  = ! empty( $a['pa_tamanho'] ) ? get_term_by( 'slug', $a['pa_tamanho'], 'pa_tamanho' ) : null;
				$own = (float) $v->get_regular_price() !== (float) $price || (float) $v->get_sale_price() !== (float) $sale;
				$opt_state[ ( $ct ? 't' . $ct->term_id : '' ) . '|' . ( $st ? 't' . $st->term_id : '' ) ] = array(
					'price' => $own ? self::price_br( $v->get_regular_price() ) : '',
					'sale'  => $own ? self::price_br( $v->get_sale_price() ) : '',
					'stock' => true === $v->get_manage_stock() ? (string) (int) $v->get_stock_quantity() : '',
					'on'    => 'publish' === $v->get_status() ? 1 : 0,
				);
				if ( $ct && $v->get_image_id( 'edit' ) && ! isset( $color_img[ 't' . $ct->term_id ] ) ) {
					$color_img[ 't' . $ct->term_id ] = (int) $v->get_image_id( 'edit' );
				}
			}
		} elseif ( $product ) {
			$stock_qty = $product->managing_stock() ? $product->get_stock_quantity() : '';
		}

		$images = array();
		if ( $product ) {
			$images = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		}
		$cat_ids   = $product ? $product->get_category_ids() : array();
		$cats      = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
		$colors    = get_terms( array( 'taxonomy' => 'pa_cor', 'hide_empty' => false, 'orderby' => 'name' ) );
		$sizes     = get_terms( array( 'taxonomy' => 'pa_tamanho', 'hide_empty' => false, 'menu_order' => 'ASC' ) );
		$days      = $product ? $product->get_meta( '_lorie_production_days' ) : '';
		$custom_ok = $product ? 'no' !== $product->get_meta( '_lorie_allow_custom' ) : true;
		$weight_g  = $product && $product->has_weight() ? self::num_br( wc_get_weight( $product->get_weight(), 'g' ), 0 ) : '';
		$dims      = array();
		foreach ( array( 'length' => 'Comprimento', 'width' => 'Largura', 'height' => 'Altura' ) as $k => $label ) {
			$raw        = $product ? $product->{"get_$k"}() : '';
			$dims[ $k ] = array( $label, '' !== $raw && null !== $raw ? self::num_br( wc_get_dimension( $raw, 'cm' ), 1 ) : '' );
		}

		$actions = $is_edit ? '<a class="lorie-btn" href="' . esc_url( get_permalink( $id ) ) . '" target="_blank">Ver na loja ↗</a> <a class="lorie-link-btn" href="' . esc_url( get_edit_post_link( $id ) ) . '">Editor avançado</a>' : '';
		Lorie_Admin::header( $is_edit ? 'Editar: ' . $product->get_name() : 'Nova peça', 'Preencha o básico — as combinações de cor e tamanho são criadas automaticamente.', $actions );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lorie-editor" data-lorie-editor>
			<input type="hidden" name="action" value="lorie_save_product">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'lorie_save_product' ); ?>

			<div class="lorie-editor__main">
				<section class="lorie-card">
					<div class="lorie-field">
						<label for="p_name">Nome da peça</label>
						<input type="text" id="p_name" name="name" required value="<?php echo esc_attr( $product ? $product->get_name() : '' ); ?>" placeholder="Ex.: Bolsa Aurora" class="lorie-input-lg">
					</div>
					<div class="lorie-field">
						<label for="p_short">Descrição curta <small>(aparece ao lado do preço)</small></label>
						<textarea id="p_short" name="short" rows="3" placeholder="Duas ou três linhas sobre a peça."><?php echo esc_textarea( $product ? wp_strip_all_tags( $product->get_short_description() ) : '' ); ?></textarea>
					</div>
					<div class="lorie-field">
						<label>Descrição completa <small>(materiais, medidas, cuidados)</small></label>
						<?php
						wp_editor( $product ? $product->get_description() : '', 'p_desc', array(
							'textarea_name' => 'description',
							'textarea_rows' => 8,
							'media_buttons' => false,
							'teeny'         => true,
						) );
						?>
					</div>
				</section>

				<section class="lorie-card">
					<h2 class="lorie-h2">Fotos <small class="lorie-muted">a primeira é a principal · arraste para reordenar</small></h2>
					<div class="lorie-gallery" data-lorie-gallery>
						<?php foreach ( $images as $img ) : ?>
							<figure class="lorie-gallery__item" draggable="true">
								<?php echo wp_get_attachment_image( $img, 'thumbnail' ); ?>
								<input type="hidden" name="images[]" value="<?php echo (int) $img; ?>">
								<button type="button" class="lorie-gallery__rm" aria-label="Remover foto">×</button>
							</figure>
						<?php endforeach; ?>
						<button type="button" class="lorie-gallery__add" data-add-images>+ Adicionar fotos</button>
					</div>
				</section>

				<section class="lorie-card">
					<h2 class="lorie-h2">Cores</h2>
					<p class="lorie-muted">Marque as cores disponíveis. Deixe tudo desmarcado se a peça tem uma cor só.</p>
					<div class="lorie-swatches" data-lorie-colors>
						<?php foreach ( $colors as $c ) : ?>
							<label class="lorie-swatch">
								<input type="checkbox" name="colors[]" value="<?php echo (int) $c->term_id; ?>" data-tok="t<?php echo (int) $c->term_id; ?>" <?php checked( in_array( $c->term_id, $sel_colors, true ) ); ?>>
								<i style="background:<?php echo esc_attr( Lorie_Colors::hex( $c ) ); ?>"></i><span><?php echo esc_html( $c->name ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="lorie-addrow">
						<input type="text" placeholder="Nova cor (ex.: Verde-oliva)" data-new-color-name>
						<input type="color" value="#a7b09a" data-new-color-hex>
						<button type="button" class="lorie-btn lorie-btn--sm" data-add-color>Adicionar cor</button>
					</div>
				</section>

				<section class="lorie-card">
					<h2 class="lorie-h2">Tamanhos</h2>
					<p class="lorie-muted">Para bolsas e acessórios, normalmente "Único" ou nenhum.</p>
					<div class="lorie-chips lorie-chips--check" data-lorie-sizes>
						<?php foreach ( $sizes as $sz ) : ?>
							<label><input type="checkbox" name="sizes[]" value="<?php echo (int) $sz->term_id; ?>" data-tok="t<?php echo (int) $sz->term_id; ?>" <?php checked( in_array( $sz->term_id, $sel_sizes, true ) ); ?>><span><?php echo esc_html( $sz->name ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<div class="lorie-addrow">
						<input type="text" placeholder="Novo tamanho (ex.: 38)" data-new-size-name>
						<button type="button" class="lorie-btn lorie-btn--sm" data-add-size>Adicionar tamanho</button>
					</div>
				</section>

				<section class="lorie-card" data-lorie-options data-state="<?php echo esc_attr( wp_json_encode( (object) $opt_state ) ); ?>" data-color-img="<?php echo esc_attr( wp_json_encode( (object) $color_img ) ); ?>" hidden>
					<h2 class="lorie-h2">Opções da peça <small class="lorie-muted">só preencha o que for diferente</small></h2>
					<div data-color-photos-wrap hidden>
						<h3 class="lorie-h3">Foto de cada cor</h3>
						<p class="lorie-muted">Clique na foto que mostra cada cor. No site, a foto muda quando a cliente escolhe a cor. Sem foto marcada, nada muda.</p>
						<div class="lorie-colorphotos" data-color-photos></div>
					</div>
					<h3 class="lorie-h3">Preço e estoque de cada opção</h3>
					<p class="lorie-muted">Preço em branco usa o preço da peça. Peças prontas em branco quer dizer feita sob encomenda; <strong>0</strong> aparece como esgotada. Desmarque "Vender" na combinação que você não faz.</p>
					<div class="lorie-addrow lorie-optfill">
						<label for="p_fill">Peças prontas em todas as opções</label>
						<input type="number" min="0" id="p_fill" data-fill-stock>
						<button type="button" class="lorie-btn lorie-btn--sm" data-fill-apply>Aplicar</button>
					</div>
					<div class="lorie-opts-wrap">
						<table class="lorie-opts">
							<thead><tr><th>Opção</th><th>Preço (R$)</th><th>Promoção (R$)</th><th>Peças prontas</th><th>Vender</th></tr></thead>
							<tbody data-opt-rows></tbody>
						</table>
					</div>
				</section>

				<section class="lorie-card">
					<h2 class="lorie-h2">Detalhes da peça <small class="lorie-muted">opcionais · o que ficar em branco não aparece no site</small></h2>
					<div class="lorie-field">
						<label for="p_material">Material</label>
						<input type="text" id="p_material" name="material" value="<?php echo esc_attr( $product ? $product->get_meta( '_lorie_material' ) : '' ); ?>" placeholder="Ex.: Fio 100% algodão">
					</div>
					<div class="lorie-field">
						<label for="p_measures">Medidas da peça</label>
						<input type="text" id="p_measures" name="measures" value="<?php echo esc_attr( $product ? $product->get_meta( '_lorie_measures' ) : '' ); ?>" placeholder="Ex.: 30 cm de largura × 22 cm de altura, alça de 60 cm">
					</div>
					<div class="lorie-field">
						<label for="p_care">Cuidados</label>
						<textarea id="p_care" name="care" rows="2" placeholder="Ex.: Lavar à mão em água fria e secar à sombra."><?php echo esc_textarea( $product ? $product->get_meta( '_lorie_care' ) : '' ); ?></textarea>
					</div>
				</section>
			</div>

			<aside class="lorie-editor__side">
				<section class="lorie-card">
					<h2 class="lorie-h2">Publicação</h2>
					<label class="lorie-switch"><input type="checkbox" name="publish" value="1" <?php checked( ! $product || 'publish' === $product->get_status() ); ?>><span></span> Visível na loja</label>
					<label class="lorie-switch"><input type="checkbox" name="featured" value="1" <?php checked( $product && $product->is_featured() ); ?>><span></span> Destaque na página inicial</label>
					<label class="lorie-switch"><input type="checkbox" name="allow_custom" value="1" <?php checked( $custom_ok ); ?>><span></span> Aceita pedido de personalização</label>
					<button class="lorie-btn lorie-btn--primary lorie-btn--block" type="submit"><?php echo $is_edit ? 'Salvar alterações' : 'Publicar peça'; ?></button>
				</section>
				<section class="lorie-card">
					<h2 class="lorie-h2">Preço</h2>
					<div class="lorie-field lorie-field--money">
						<label for="p_price">Preço (R$)</label>
						<input type="text" inputmode="decimal" id="p_price" name="price" required value="<?php echo esc_attr( self::price_br( $price ) ); ?>" placeholder="189,90">
					</div>
					<div class="lorie-field lorie-field--money">
						<label for="p_sale">Preço promocional (R$) <small>opcional</small></label>
						<input type="text" inputmode="decimal" id="p_sale" name="sale" value="<?php echo esc_attr( self::price_br( $sale ) ); ?>">
					</div>
				</section>
				<section class="lorie-card">
					<h2 class="lorie-h2">Categoria</h2>
					<div class="lorie-radios" data-lorie-cats>
						<?php foreach ( $cats as $c ) : ?>
							<label class="lorie-radio"><input type="radio" name="category" value="<?php echo (int) $c->term_id; ?>" <?php checked( in_array( $c->term_id, $cat_ids, true ) ); ?> required> <?php echo esc_html( $c->name ); ?></label>
						<?php endforeach; ?>
					</div>
					<div class="lorie-addrow">
						<input type="text" placeholder="Nova categoria" data-new-cat-name>
						<button type="button" class="lorie-btn lorie-btn--sm" data-add-cat>Adicionar</button>
					</div>
				</section>
				<section class="lorie-card">
					<h2 class="lorie-h2">Estoque e prazo</h2>
					<div class="lorie-field" data-stock-general>
						<label for="p_stock">Peças prontas <small>(vazio = feito sob encomenda)</small></label>
						<input type="number" min="0" id="p_stock" name="stock" value="<?php echo esc_attr( $stock_qty ); ?>">
					</div>
					<div class="lorie-field">
						<label for="p_days">Prazo de produção (dias)</label>
						<input type="number" min="0" id="p_days" name="days" value="<?php echo esc_attr( $days ); ?>" placeholder="<?php echo esc_attr( lorie_get( 'production_days' ) ); ?>">
					</div>
				</section>
				<section class="lorie-card">
					<h2 class="lorie-h2">Envio <small class="lorie-muted">opcional</small></h2>
					<p class="lorie-muted">Peso e tamanho do pacote já embalado. Servem para calcular o frete por transportadora; não aparecem no site.</p>
					<div class="lorie-field">
						<label for="p_weight">Peso (gramas)</label>
						<input type="text" inputmode="decimal" id="p_weight" name="weight_g" value="<?php echo esc_attr( $weight_g ); ?>" placeholder="Ex.: 350">
					</div>
					<p class="lorie-dims__title">Tamanho do pacote <small>em centímetros</small></p>
					<div class="lorie-dims">
						<?php foreach ( $dims as $k => $d ) : ?>
							<div class="lorie-field">
								<label for="p_<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $d[0] ); ?></label>
								<input type="text" inputmode="decimal" id="p_<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $k ); ?>_cm" value="<?php echo esc_attr( $d[1] ); ?>">
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			</aside>
		</form>
		<?php
		Lorie_Admin::footer();
	}

	public static function save() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( 'Sem permissão.' );
		}
		check_admin_referer( 'lorie_save_product' );
		Lorie_Colors::ensure_attributes();
		$post = wp_unslash( $_POST );

		$id     = absint( $post['id'] ?? 0 );
		$name   = sanitize_text_field( $post['name'] ?? '' );
		$price  = self::parse_price( $post['price'] ?? '' );
		$sale   = self::parse_price( $post['sale'] ?? '' );
		$stock  = '' === trim( (string) ( $post['stock'] ?? '' ) ) ? null : absint( $post['stock'] );
		// Cada cor/tamanho marcado tem um "token" (t<id> para os que já existem, n<número> para os
		// criados agora no formulário). É por ele que a tabela de opções aponta para a combinação.
		$tok_c = array();
		$tok_s = array();
		foreach ( (array) ( $post['colors'] ?? array() ) as $cid ) {
			$tok_c[ 't' . absint( $cid ) ] = absint( $cid );
		}
		foreach ( (array) ( $post['sizes'] ?? array() ) as $sid ) {
			$tok_s[ 't' . absint( $sid ) ] = absint( $sid );
		}
		foreach ( (array) ( $post['new_colors'] ?? array() ) as $k => $nc ) {
			list( $n, $hex ) = array_pad( explode( '|', (string) $nc ), 2, '' );
			$tok_c[ sanitize_key( $k ) ] = Lorie_Colors::ensure_color( sanitize_text_field( $n ), $hex );
		}
		foreach ( (array) ( $post['new_sizes'] ?? array() ) as $k => $ns ) {
			$tok_s[ sanitize_key( $k ) ] = Lorie_Colors::ensure_size( sanitize_text_field( $ns ) );
		}
		$tok_c  = array_filter( $tok_c );
		$tok_s  = array_filter( $tok_s );
		$colors = array_values( array_unique( $tok_c ) );
		$sizes  = array_values( array_unique( $tok_s ) );
		$is_var = $colors || $sizes;

		// Valores próprios de cada combinação (null = a tabela não veio; vale o valor geral).
		$overrides = null;
		if ( isset( $post['opt'] ) && is_array( $post['opt'] ) ) {
			$overrides = array();
			foreach ( $post['opt'] as $key => $row ) {
				list( $ct, $st ) = array_pad( explode( '|', (string) $key ), 2, '' );
				$cid = '' !== $ct ? ( $tok_c[ $ct ] ?? 0 ) : 0;
				$sid = '' !== $st ? ( $tok_s[ $st ] ?? 0 ) : 0;
				if ( ( '' !== $ct && ! $cid ) || ( '' !== $st && ! $sid ) || isset( $overrides[ "$cid|$sid" ] ) ) {
					continue;
				}
				$row = (array) $row;
				$overrides[ "$cid|$sid" ] = array(
					'price' => self::parse_price( $row['price'] ?? '' ),
					'sale'  => self::parse_price( $row['sale'] ?? '' ),
					'stock' => '' === trim( (string) ( $row['stock'] ?? '' ) ) ? null : absint( $row['stock'] ),
					'on'    => ! empty( $row['on'] ),
				);
			}
		}

		// Categoria: uma das existentes ou uma criada agora ("new:Nome").
		$cat_raw = (string) ( $post['category'] ?? '' );
		$cat_id  = absint( $cat_raw );
		if ( 0 === strpos( $cat_raw, 'new:' ) ) {
			$cat_name = sanitize_text_field( substr( $cat_raw, 4 ) );
			$cat_term = $cat_name ? term_exists( $cat_name, 'product_cat' ) : 0;
			$is_new   = $cat_name && ! $cat_term;
			if ( $is_new ) {
				$cat_term = wp_insert_term( $cat_name, 'product_cat' );
			}
			$cat_id = $cat_term && ! is_wp_error( $cat_term ) ? (int) $cat_term['term_id'] : 0;
			if ( $is_new && $cat_id ) {
				// Categoria nova vai para o fim da lista do catálogo.
				update_term_meta( $cat_id, 'order', wp_count_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) );
			}
		}

		$product = self::product_object( $id, $is_var );
		$product->set_name( $name ? $name : 'Peça sem nome' );
		$product->set_status( ! empty( $post['publish'] ) ? 'publish' : 'draft' );
		$product->set_featured( ! empty( $post['featured'] ) );
		$product->set_short_description( wp_kses_post( wpautop( $post['short'] ?? '' ) ) );
		$product->set_description( wp_kses_post( $post['description'] ?? '' ) );
		$product->set_category_ids( array_filter( array( $cat_id ) ) );
		$imgs = array_values( array_filter( array_map( 'absint', (array) ( $post['images'] ?? array() ) ) ) );
		$product->set_image_id( $imgs[0] ?? 0 );
		$product->set_gallery_image_ids( array_slice( $imgs, 1 ) );
		$product->update_meta_data( '_lorie_production_days', absint( $post['days'] ?? 0 ) ?: '' );
		$product->update_meta_data( '_lorie_allow_custom', ! empty( $post['allow_custom'] ) ? 'yes' : 'no' );
		$product->update_meta_data( '_lorie_material', sanitize_text_field( $post['material'] ?? '' ) );
		$product->update_meta_data( '_lorie_measures', sanitize_text_field( $post['measures'] ?? '' ) );
		$product->update_meta_data( '_lorie_care', sanitize_textarea_field( $post['care'] ?? '' ) );

		// Peso e embalagem: digitados em gramas e centímetros, gravados na unidade da loja.
		$weight = self::parse_num( $post['weight_g'] ?? '' );
		$product->set_weight( '' === $weight || $weight <= 0 ? '' : wc_get_weight( $weight, get_option( 'woocommerce_weight_unit', 'kg' ), 'g' ) );
		foreach ( array( 'length', 'width', 'height' ) as $dim ) {
			$val = self::parse_num( $post[ $dim . '_cm' ] ?? '' );
			$product->{"set_$dim"}( '' === $val || $val <= 0 ? '' : wc_get_dimension( $val, get_option( 'woocommerce_dimension_unit', 'cm' ), 'cm' ) );
		}

		if ( ! $is_var ) {
			$product->set_regular_price( $price );
			$product->set_sale_price( $sale && (float) $sale < (float) $price ? $sale : '' );
			self::apply_stock( $product, $stock );
			$product->save();
		} else {
			$attrs = array();
			foreach ( array( 'pa_cor' => $colors, 'pa_tamanho' => $sizes ) as $tax => $ids ) {
				if ( ! $ids ) {
					continue;
				}
				$a = new WC_Product_Attribute();
				$a->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
				$a->set_name( $tax );
				$a->set_options( $ids );
				$a->set_visible( true );
				$a->set_variation( true );
				$attrs[] = $a;
			}
			$product->set_attributes( $attrs );
			$product->set_stock_status( 'instock' );
			$product->set_manage_stock( false );
			$product->update_meta_data( '_lorie_base_price', $price );
			$product->update_meta_data( '_lorie_base_sale', $sale && (float) $sale < (float) $price ? $sale : '' );
			$product->save();

			// Foto de cada cor: só vale se a foto continua entre as fotos da peça.
			$color_imgs = array();
			foreach ( (array) ( $post['color_img'] ?? array() ) as $tok => $img ) {
				$cid = $tok_c[ sanitize_key( $tok ) ] ?? 0;
				if ( $cid && in_array( absint( $img ), $imgs, true ) ) {
					$color_imgs[ $cid ] = absint( $img );
				}
			}
			self::sync_variations( $product, $colors, $sizes, $price, $sale, $stock, $overrides, $color_imgs );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=lorie-produto&id=' . $product->get_id() . '&lorie_msg=created' ) );
		exit;
	}

	private static function product_object( $id, $is_var ) {
		$type = $is_var ? 'variable' : 'simple';
		if ( $id && ( $existing = wc_get_product( $id ) ) ) {
			if ( $existing->get_type() !== $type ) {
				if ( 'simple' === $type ) {
					foreach ( $existing->get_children() as $child ) {
						wp_delete_post( $child, true );
					}
				}
				wp_set_object_terms( $id, $type, 'product_type' );
				wc_delete_product_transients( $id );
				$class = WC_Product_Factory::get_classname_from_product_type( $type );
				return new $class( $id );
			}
			return $existing;
		}
		return $is_var ? new WC_Product_Variable() : new WC_Product_Simple();
	}

	private static function apply_stock( $p, $stock ) {
		if ( null === $stock ) {
			$p->set_manage_stock( false );
			$p->set_stock_status( 'instock' );
		} else {
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $stock );
			$p->set_backorders( 'no' );
		}
	}

	/**
	 * Cria/atualiza uma variação para cada combinação cor × tamanho e remove as que saíram.
	 *
	 * $overrides ("idCor|idTamanho" => price, sale, stock, on) traz os valores próprios de cada
	 * combinação; null significa "todas usam o preço e o estoque gerais". $color_imgs (idCor => idFoto)
	 * liga cada cor à sua foto.
	 */
	public static function sync_variations( $product, $colors, $sizes, $price, $sale, $stock, $overrides = null, $color_imgs = array() ) {
		$sale   = $sale && (float) $sale < (float) $price ? $sale : '';
		$combos = array();
		foreach ( $colors ? $colors : array( 0 ) as $cid ) {
			foreach ( $sizes ? $sizes : array( 0 ) as $sid ) {
				$attrs = array();
				if ( $cid ) {
					$attrs['pa_cor'] = get_term( $cid, 'pa_cor' )->slug;
				}
				if ( $sid ) {
					$attrs['pa_tamanho'] = get_term( $sid, 'pa_tamanho' )->slug;
				}
				ksort( $attrs );
				$combos[ wp_json_encode( $attrs ) ] = array( $attrs, (int) $cid, (int) $sid );
			}
		}

		$existing = array();
		foreach ( $product->get_children() as $child_id ) {
			$v = wc_get_product( $child_id );
			if ( ! $v ) {
				continue;
			}
			$a = array_filter( $v->get_attributes() );
			ksort( $a );
			$key = wp_json_encode( $a );
			// Quando a peça deixa de ter cor (ou tamanho), várias opções antigas passam a ser
			// iguais entre si: fica uma só e as repetidas saem, em vez de sobrarem escondidas.
			if ( isset( $existing[ $key ] ) ) {
				$v->delete( true );
				continue;
			}
			$existing[ $key ] = $v;
		}

		$menu = 0;
		foreach ( $combos as $key => $combo ) {
			list( $attrs, $cid, $sid ) = $combo;
			$own     = is_array( $overrides ) ? ( $overrides[ "$cid|$sid" ] ?? null ) : null;
			$v_price = $price;
			$v_sale  = $sale;
			$v_stock = $stock;
			if ( $own ) {
				// Preço próprio leva a sua própria promoção; só a promoção preenchida vale sobre o preço geral.
				if ( '' !== $own['price'] ) {
					$v_price = $own['price'];
					$v_sale  = $own['sale'];
				} elseif ( '' !== $own['sale'] ) {
					$v_sale = $own['sale'];
				}
				$v_stock = $own['stock'];
			}
			$v = $existing[ $key ] ?? new WC_Product_Variation();
			unset( $existing[ $key ] );
			$v->set_parent_id( $product->get_id() );
			$v->set_attributes( $attrs );
			$v->set_regular_price( $v_price );
			$v->set_sale_price( $v_sale && (float) $v_sale < (float) $v_price ? $v_sale : '' );
			$v->set_status( $own && ! $own['on'] ? 'private' : 'publish' );
			$v->set_menu_order( $menu++ );
			$v->set_image_id( $cid && ! empty( $color_imgs[ $cid ] ) ? $color_imgs[ $cid ] : 0 );
			self::apply_stock( $v, $v_stock );
			$v->save();
		}
		foreach ( $existing as $old ) {
			$old->delete( true );
		}
		WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );
	}
}
