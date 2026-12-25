# 7 · Pagamentos (Pix direto e Mercado Pago)

Tudo é ligado e desligado em **Lorié › Pagamentos**. A loja aceita três meios, e nunca deixa salvar se nenhum estiver funcionando.

| Meio | Como a cliente paga | Como o pedido é confirmado | Custo |
|---|---|---|---|
| **Pix direto na sua conta** | QR Code ou “copia e cola” com o valor do pedido, para a sua chave | **Você** confere no banco e clica em *Recebi o Pix* | Sem taxa |
| **Mercado Pago** | Na página do Mercado Pago, com Pix ou cartão de crédito parcelado | Sozinho, em segundos | Taxa do Mercado Pago por venda |
| **Pagamento de teste** | Digita um código | Na hora (não cobra nada) | Só para experimentar a loja |

Dá para usar os dois primeiros juntos. Comece pelo Pix direto, que fica pronto em 5 minutos.

## A · Pix direto

1. Abra **Lorié › Pagamentos**, quadro **Pix direto na sua conta**.
2. Escolha o tipo da chave (CPF, CNPJ, celular, e-mail ou aleatória) e digite a chave.
3. Preencha o **nome de quem recebe**, igual ao do banco, e a **cidade**.
4. Ligue **Aceitar Pix direto** e clique em **Salvar pagamentos**.
5. Faça um pedido de valor baixo na loja escolhendo *Pix direto para a loja* e leia o QR Code com o app do seu banco: confira se aparecem o seu nome e o valor certo.
6. Em **Lorié › Encomendas**, no quadro **Aguardando Pix**, clique em **Recebi o Pix**. O pedido vai para *Novos*.

No dia a dia: o pedido só entra na produção depois do *Recebi o Pix*. Se o dinheiro não chegar, *Não recebi, cancelar* devolve as peças ao estoque. Para devolver um Pix direto, faça o Pix de volta pelo app do banco e depois registre o reembolso no pedido: o site não mexe na sua conta.

## B · Mercado Pago em modo de teste

1. Crie a conta de vendedor em <https://www.mercadopago.com.br> e cadastre uma **chave Pix** nela (sem a chave, o Pix não aparece para a cliente).
2. Em <https://www.mercadopago.com.br/developers> › **Suas integrações** › **Criar aplicação**: escolha *Pagamentos online*, produto **Checkout Pro** e tipo de API **API de Orders**.
3. Na aplicação, abra **Credenciais de teste** e copie o **Access Token**. Em **Lorié › Pagamentos** › *Conexão com a sua conta*, cole no campo **Access Token** e salve. Deve aparecer *conectada*.
4. Na aplicação, abra **Webhooks** › **Configurar notificações**: cole o **endereço para os avisos** que o painel Lorié mostra, marque o evento **Order (Mercado Pago)** e salve. Copie a **assinatura secreta** gerada e cole no campo de mesmo nome do painel Lorié.
5. Ligue **Ativar o Mercado Pago na loja**, escolha Pix, cartão e o máximo de parcelas, e salve.
6. Faça uma compra de teste numa janela anônima, com um [cartão de teste do Mercado Pago](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-orders/integration-test/test-purchase-with-card). O pedido deve aparecer como pago em **Lorié › Encomendas**. Depois teste o **Reembolsar** nesse pedido.

O Access Token e a assinatura secreta ficam guardados só no servidor e nunca aparecem no site. Não os envie por e-mail, WhatsApp ou GitHub. Quem cuida da hospedagem pode, se preferir, colocá-los no `wp-config.php` ([guia 5](05-variaveis-e-seguranca.md)); nesse caso os campos do painel somem.

## C · Mercado Pago valendo

1. Na aplicação do Mercado Pago, copie o Access Token das **Credenciais de produção** e cole no painel Lorié no lugar do de teste.
2. Em **Webhooks**, repita o passo B4 no modo **Produção** e cole a nova assinatura secreta.
3. Faça uma compra real de valor baixo e depois reembolse pelo painel.
4. Desligue o **Pagamento de teste**. Enquanto ele estiver ligado, quem souber o código conclui um pedido sem pagar.

## O que o site faz sozinho

- **Regras por pedido:** Pix, cartão e parcelas valem para os próximos checkouts. Boleto, débito e saldo em conta ficam sempre de fora. Se a regra mudar com um checkout aberto, ele é cancelado e outro é criado.
- **Confirmação:** o pedido só vira pago depois que o site consulta o Mercado Pago. O que vem na volta da cliente ou no aviso recebido não vale como prova.
- **Sem aviso:** se o aviso do Mercado Pago não chegar, o site confere quando a cliente volta para a loja e de novo em 10 minutos, 1 hora, 6 horas e 24 horas.
- **Reembolso:** pedido pelo botão **Reembolsar** do painel. Fica *em processamento* até o Mercado Pago confirmar.
- **Alertas no histórico do pedido:** valor pago diferente do total, pagamento em duplicidade e contestação no cartão.

## Se algo não funcionar

| Sintoma | O que conferir |
|---|---|
| “O Mercado Pago recusou o Access Token” | Copie o token inteiro (começa com `APP_USR-`), sem espaços |
| A cliente não vê o Pix no Mercado Pago | A conta do Mercado Pago precisa ter chave Pix cadastrada |
| Pagou e o pedido não mudou | O endereço dos avisos e a assinatura secreta (passo B4); o site precisa estar em HTTPS |
| Erro de credencial ao pagar em modo de teste | No Mercado Pago, crie um **usuário de teste vendedor** e use o Access Token de produção dele |
| “Não foi possível abrir o pagamento agora” | Veja o motivo em WooCommerce › Status › Logs › `lorie-mercadopago` |

No site de testes do computador (`lorie.local`, sem HTTPS) o Mercado Pago não consegue enviar avisos e pode não trazer a cliente de volta sozinho. A conferência completa do Mercado Pago é feita com o site publicado.

Detalhes técnicos: [DOCUMENTACAO-TECNICA.md](DOCUMENTACAO-TECNICA.md), seção 6.5.
