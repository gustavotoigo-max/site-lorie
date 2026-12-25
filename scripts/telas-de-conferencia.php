<?php
/**
 * Prepara o site de testes do Local para conferir o visual de TODAS as telas sem digitar senha.
 *
 * O que faz:
 *   1. Grava em <site>/lorie-conferencia/ uma cópia parada (HTML) de cada tela do painel Lorié,
 *      com o mesmo CSS do painel de verdade, mais o medidor scripts/medir-alinhamento.js.
 *   2. Cria uma cliente de teste e um acesso temporário por chave na URL (?lorie_conf=CHAVE), para
 *      abrir carrinho, finalização da compra e "Minha conta" como se ela estivesse logada.
 *   3. Grava também uma cópia de cada e-mail da loja (email-<nome>.html), com dados de exemplo.
 *   Com "telas", faz só as cópias paradas (1 e 3), sem criar cliente nem acesso temporário.
 *   Com "limpar", apaga tudo isso (pasta, acesso temporário e cliente de teste).
 *
 * Só roda em endereço de teste (.local, .test ou localhost). Nunca deixe a preparação ligada:
 * rode o "limpar" ao terminar.
 *
 * Como rodar (Git Bash, na pasta do repositório, com o site ligado no Local):
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/telas-de-conferencia.php"
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/telas-de-conferencia.php" telas
 *   bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/telas-de-conferencia.php" limpar
 *
 * Resultado: a lista das telas geradas e a chave do acesso temporário.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Lorie_Admin' ) ) {
	echo "Rode pelo WP-CLI, com o plugin Lorié ativo.\n";
	return;
}
$lc_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
if ( 'localhost' !== $lc_host && ! preg_match( '/\.(local|test|localhost)$/', $lc_host ) ) {
	echo "Este script só roda no site de testes (endereço .local, .test ou localhost).\n";
	return;
}

$lc_dir   = ABSPATH . 'lorie-conferencia/';
$lc_mu    = WP_CONTENT_DIR . '/mu-plugins/lorie-conferencia.php';
$lc_login = 'lorie_conferencia';

// ------------------------------------------------------------------ limpar
$lc_user = get_user_by( 'login', $lc_login );
if ( file_exists( $lc_mu ) ) {
	unlink( $lc_mu );
}
if ( is_dir( $lc_dir ) ) {
	array_map( 'unlink', glob( $lc_dir . '*' ) );
	rmdir( $lc_dir );
}
if ( $lc_user ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	global $wpdb;
	$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $lc_user->ID ) );
	wp_delete_user( $lc_user->ID );
}
if ( isset( $args[0] ) && 'limpar' === $args[0] ) {
	echo "Limpo: pasta lorie-conferencia, acesso temporário e cliente de teste removidos.\n";
	return;
}

// ------------------------------------------------------------------ telas do painel
$lc_admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $lc_admins[0]->ID );
if ( ! defined( 'WP_ADMIN' ) ) {
	define( 'WP_ADMIN', true );
}
require_once ABSPATH . 'wp-admin/includes/admin.php';

$lc_simple   = wc_get_products( array( 'status' => 'publish', 'type' => 'simple', 'limit' => 1, 'return' => 'ids' ) );
$lc_variable = wc_get_products( array( 'status' => 'publish', 'type' => 'variable', 'limit' => 1, 'return' => 'ids' ) );
$lc_screens  = array(
	'painel'           => array( 'lorie', array( 'Lorie_Admin', 'page_dashboard' ), array() ),
	'encomendas'       => array( 'lorie-encomendas', array( 'Lorie_Board', 'page' ), array() ),
	'envios'           => array( 'lorie-envios', array( 'Lorie_Shipping', 'page' ), array() ),
	'produtos'         => array( 'lorie-produtos', array( 'Lorie_Products_Admin', 'page_list' ), array() ),
	'produto-novo'     => array( 'lorie-produto', array( 'Lorie_Products_Admin', 'page_edit' ), array() ),
	'produto-simples'  => array( 'lorie-produto', array( 'Lorie_Products_Admin', 'page_edit' ), array( 'id' => $lc_simple ? $lc_simple[0] : 0 ) ),
	'produto-variavel' => array( 'lorie-produto', array( 'Lorie_Products_Admin', 'page_edit' ), array( 'id' => $lc_variable ? $lc_variable[0] : 0 ) ),
	'instagram'        => array( 'lorie-instagram', array( 'Lorie_Admin', 'page_instagram' ), array() ),
	'pagamentos'       => array( 'lorie-pagamentos', array( 'Lorie_Admin', 'page_payments' ), array() ),
	'emails'           => array( 'lorie-emails', array( 'Lorie_Emails', 'page' ), array() ),
	'newsletter'       => array( 'lorie-newsletter', array( 'Lorie_Admin', 'page_newsletter' ), array() ),
	'configuracoes'    => array( 'lorie-config', array( 'Lorie_Admin', 'page_settings' ), array() ),
	'assistente'       => array( 'lorie-assistente', array( 'Lorie_Installer', 'page' ), array() ),
);

// Dados que o script do painel espera (os mesmos que a tela de verdade recebe).
$_GET['page'] = 'lorie';
Lorie_Admin::assets( '' );
$lc_data = (string) wp_scripts()->get_data( 'lorie-admin', 'data' );
$lc_v    = time();
$lc_css  = '/wp-admin/load-styles.php?c=0&dir=ltr&load=dashicons,common,forms,admin-menu,dashboard,list-tables,edit,media,buttons,l10n&ver=' . $lc_v;
$lc_head = '<!doctype html><html lang="pt-BR" class="wp-toolbar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
	. '<link rel="stylesheet" href="' . $lc_css . '">'
	. '<link rel="stylesheet" href="' . esc_url( LORIE_URL . 'assets/css/admin.css?v=' . $lc_v ) . '">'
	. '<script src="' . esc_url( includes_url( 'js/jquery/jquery.min.js' ) ) . '"></script></head>'
	. '<body class="wp-admin wp-core-ui lorie-admin-screen"><div id="wpwrap"><div id="adminmenuback"></div><div id="wpcontent"><div id="wpbody"><div id="wpbody-content">';
$lc_foot = '</div></div></div></div><script>' . $lc_data . '</script>'
	. '<script src="' . esc_url( LORIE_URL . 'assets/vendor/qrcode.js' ) . '"></script>'
	. '<script src="' . esc_url( LORIE_URL . 'assets/js/admin.js?v=' . $lc_v ) . '"></script></body></html>';

wp_mkdir_p( $lc_dir );
foreach ( $lc_screens as $lc_name => $lc_s ) {
	if ( ! is_callable( $lc_s[1] ) ) {
		echo "  (pulei $lc_name: a tela não existe)\n";
		continue;
	}
	$_GET = array_merge( array( 'page' => $lc_s[0] ), $lc_s[2] );
	ob_start();
	try {
		call_user_func( $lc_s[1] );
	} catch ( Throwable $e ) {
		echo "  (erro em $lc_name: " . $e->getMessage() . ")\n";
	}
	file_put_contents( $lc_dir . $lc_name . '.html', $lc_head . ob_get_clean() . $lc_foot );
	echo '  ' . home_url( '/lorie-conferencia/' . $lc_name . '.html' ) . "\n";
}
$_GET = array();
copy( __DIR__ . '/medir-alinhamento.js', $lc_dir . 'medir-alinhamento.js' );

// ------------------------------------------------------------------ e-mails (com dados de exemplo)
if ( class_exists( 'Lorie_Emails' ) ) {
	foreach ( array_keys( Lorie_Emails::flow() ) as $lc_name ) {
		$lc_html = Lorie_Emails::sample_html( $lc_name );
		if ( ! $lc_html ) {
			echo "  (sem prévia do e-mail $lc_name)\n";
			continue;
		}
		file_put_contents( $lc_dir . 'email-' . $lc_name . '.html', $lc_html );
		echo '  ' . home_url( '/lorie-conferencia/email-' . $lc_name . '.html' ) . "\n";
	}
}
if ( isset( $args[0] ) && 'telas' === $args[0] ) {
	echo "Só as cópias paradas foram criadas. Ao terminar: rode de novo com \"limpar\".\n";
	return;
}

// ------------------------------------------------------------------ cliente de teste
$lc_id = wp_insert_user( array(
	'user_login' => $lc_login,
	'user_pass'  => wp_generate_password( 32 ),
	'user_email' => 'conferencia@example.com',
	'first_name' => 'Cliente',
	'last_name'  => 'de Conferência',
	'role'       => 'customer',
) );
if ( is_wp_error( $lc_id ) ) {
	echo 'Não consegui criar a cliente de teste: ' . $lc_id->get_error_message() . "\n";
	return;
}
// Cadastro completo (com um CPF de exemplo), para a loja deixar chegar até a finalização da compra.
Lorie_Account::save_profile( $lc_id, array(
	'full_name' => 'Cliente de Conferência', 'phone' => '41999990000', 'cpf' => '11144477735', 'cep' => '80010000', 'street' => 'Rua das Flores',
	'number' => '100', 'complement' => '', 'district' => 'Centro', 'city' => 'Curitiba', 'state' => 'PR', 'email' => 'conferencia@example.com',
) );
$lc_key = wp_generate_password( 32, false );
wp_mkdir_p( dirname( $lc_mu ) );
file_put_contents( $lc_mu, "<?php\n// Temporário: criado por scripts/telas-de-conferencia.php. Apague com o mesmo script + \"limpar\".\n"
	. "function lorie_conf_ok() {\n\treturn isset( \$_GET['lorie_conf'] ) && hash_equals( '" . $lc_key . "', (string) \$_GET['lorie_conf'] );\n}\n"
	. "add_filter( 'determine_current_user', function ( \$id ) {\n\treturn lorie_conf_ok() ? " . (int) $lc_id . " : \$id;\n}, 99 );\n"
	. "// A chave acompanha os redirecionamentos dentro do próprio site.\n"
	. "add_filter( 'wp_redirect', function ( \$url ) {\n"
	. "\treturn ( lorie_conf_ok() && 0 === strpos( \$url, home_url() ) ) ? add_query_arg( 'lorie_conf', rawurlencode( (string) \$_GET['lorie_conf'] ), \$url ) : \$url;\n}, 99 );\n" );
echo "CHAVE: $lc_key\n";
echo "Exemplo: " . home_url( '/minha-conta/?lorie_conf=' . $lc_key ) . "\n";
echo "Ao terminar: rode de novo com \"limpar\".\n";
