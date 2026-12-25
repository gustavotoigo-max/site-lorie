<?php
/**
 * Estilos do conteúdo que vem pronto do WooCommerce (tabela do pedido, endereços, links), nas
 * cores e fontes da marca. O WooCommerce aplica estas regras direto em cada elemento ao enviar.
 * Os e-mails montados em class-emails.php já levam o estilo em cada elemento e não dependem daqui.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$lorie_sans  = Lorie_Emails::SANS;
$lorie_serif = Lorie_Emails::SERIF;
?>
#body_content_inner {
	color: <?php echo Lorie_Emails::INK; // phpcs:ignore ?>;
	font-family: <?php echo $lorie_sans; // phpcs:ignore ?>;
	font-size: 16px;
	line-height: 1.6;
	text-align: left;
}
#body_content_inner p { margin: 0 0 16px; }
#body_content_inner h2, #body_content_inner h3 {
	margin: 28px 0 12px;
	font-family: <?php echo $lorie_serif; // phpcs:ignore ?>;
	font-weight: 500;
	font-size: 24px;
	line-height: 1.2;
	color: <?php echo Lorie_Emails::INK; // phpcs:ignore ?>;
	text-align: left;
}
#body_content_inner h3 { font-size: 20px; }
#body_content_inner a { color: <?php echo Lorie_Emails::GOLDD; // phpcs:ignore ?>; font-weight: 500; text-decoration: underline; }
#body_content_inner table { border-collapse: collapse; width: 100%; font-family: <?php echo $lorie_sans; // phpcs:ignore ?>; }
#body_content_inner .td, #body_content_inner th, #body_content_inner td {
	border: 0;
	border-bottom: 1px solid <?php echo Lorie_Emails::SAND; // phpcs:ignore ?>;
	padding: 12px 8px 12px 0;
	color: <?php echo Lorie_Emails::INK; // phpcs:ignore ?>;
	font-size: 15px;
	line-height: 1.5;
	vertical-align: top;
	text-align: left;
}
#body_content_inner th { font-weight: 500; }
#body_content_inner tfoot th, #body_content_inner tfoot td { color: <?php echo Lorie_Emails::MUTED; // phpcs:ignore ?>; }
#body_content_inner .address {
	padding: 14px 18px;
	border: 0;
	border-radius: 14px;
	background: <?php echo Lorie_Emails::LINEN; // phpcs:ignore ?>;
	color: <?php echo Lorie_Emails::INK; // phpcs:ignore ?>;
	font-style: normal;
	font-size: 14px;
	line-height: 1.6;
}
#body_content_inner #addresses td, #body_content_inner .addresses td { border: 0; padding: 0 8px 0 0; }
#body_content_inner .wc-item-meta { margin: 6px 0 0; padding: 0; list-style: none; font-size: 13px; color: <?php echo Lorie_Emails::MUTED; // phpcs:ignore ?>; }
#body_content_inner .wc-item-meta li { margin: 0; padding: 0; }
#body_content_inner .wc-item-meta p { display: inline; margin: 0; }
#body_content_inner img { border: 0; max-width: 100%; height: auto; border-radius: 10px; }
#body_content_inner small { font-size: 13px; color: <?php echo Lorie_Emails::MUTED; // phpcs:ignore ?>; }
.text-align-left { text-align: left; }
.text-align-right { text-align: right; }
.screen-reader-text { display: none; }
<?php
