<?php
/**
 * Cabeçalho dos e-mails do WooCommerce com o visual da marca (substitui o modelo padrão).
 * Usado pelos poucos e-mails que continuam do WooCommerce, como a nota ao cliente e a fatura do pedido.
 *
 * @var string $email_heading Título do e-mail.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo Lorie_Emails::header( isset( $email_heading ) ? (string) $email_heading : '', '', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
