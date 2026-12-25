# 11 · E-mails da loja

A loja envia sozinha todos os avisos, do cadastro à entrega, com o visual da marca. Tudo fica em **Lorié › E-mails**: ligar ou desligar cada aviso, ver como ele fica e mandar um teste para você.

## O que é enviado, e quando

| Momento | E-mail | Quem recebe |
|---|---|---|
| Cadastro criado (formulário ou Google) | **Boas-vindas** | Cliente |
| Pediu para entrar na conta | **Link de acesso** (vale 20 minutos, uma vez) | Cliente |
| Deixou o e-mail em "Receba novidades" | **Entrou na lista de novidades**, com o link para sair | Quem se inscreveu |
| Comprou com Pix direto | **Pedido recebido, falta só o Pix**, com o valor e o copia e cola | Cliente |
| O pagamento não chegou | **Lembrete de pagamento**, uma vez só: 20 minutos depois no Mercado Pago, 24 horas depois no Pix direto | Cliente |
| Pagamento aprovado, ou Pix confirmado por você | **Pagamento confirmado**, com o resumo do pedido | Cliente |
| Pagamento recusado | **Pagamento não aprovado**, com o botão para tentar de novo | Cliente |
| Pedido cancelado | **Pedido cancelado** (diz se algo foi cobrado ou não) | Cliente |
| Reembolso total ou parcial | **Reembolso feito**, com o valor | Cliente |
| Você moveu para "Em produção" | **Entrou em produção** | Cliente |
| Ficou pronto e é retirada com a artesã | **Pronto para retirada** | Cliente |
| Você marcou como enviado | **Pedido enviado**, com o código e o botão de rastreio | Cliente |
| Pedido concluído | **Pedido entregue**, com o convite para avaliar a peça | Cliente |
| Pedido novo (pago ou aguardando o Pix) | **Novo pedido na loja** | Você |
| Pagamento recusado, ou pedido já aceito cancelado | **Pedido cancelado ou pagamento recusado** | Você |

Cada aviso de pedido sai **uma vez só**: se você voltar um pedido de etapa no quadro e avançar de novo, a cliente não recebe o e-mail repetido. Os e-mails de pedido mostram a barra de etapas (Pago, Produção, Pronto, Enviado, Entregue) e o resumo com foto, valores, pagamento e endereço.

## A · Conferir e ajustar os e-mails

1. Abra **Lorié › E-mails**.
2. Em qualquer linha, clique em **Ver como fica**: o e-mail abre numa aba nova, com um pedido de exemplo.
3. Clique em **Enviar teste** para receber aquele e-mail no seu endereço (o de quem está usando o painel). O assunto chega marcado com **[Teste]**.
4. Para parar de enviar um aviso, desligue a chave dele. O **Link de acesso** não pode ser desligado: é por ele que a cliente entra sem senha.
5. Em **Quem aparece como remetente**, confira o nome e o e-mail que a cliente vê.
6. Clique em **Salvar**.

No site de testes do Local nenhum e-mail sai do computador: os testes aparecem no Local, em **Tools › Mailpit**.

## B · Antes de publicar a loja

1. Configure o envio de e-mails da hospedagem (SMTP), como explica o [guia 4](04-hospedagem-e-dominio.md), passo 4. Sem isso os e-mails saem, mas tendem a cair no spam.
2. Em **Lorié › E-mails › Quem aparece como remetente**, use um e-mail do domínio da loja (por exemplo, `contato@` seguido do seu domínio). O painel mostra um aviso enquanto o remetente for de outro endereço.
3. Em **Lorié › Configurações**, confira o **E-mail de contato**: é para ele que vão as respostas das clientes e os avisos "para você".
4. Confira também o **WhatsApp**: os e-mails levam um link "chamar no WhatsApp" com esse número.
5. Com a loja publicada, use **Enviar teste** em dois ou três e-mails e abra-os no celular e no computador.
6. Faça uma compra de teste completa e confirme que chegaram, na ordem: pedido recebido ou pagamento confirmado, produção, enviado e entregue.

## Bom saber

- **Logo e fotos:** alguns programas de e-mail só mostram as imagens depois que a pessoa clica em "mostrar imagens". O texto e os botões funcionam mesmo sem elas. No Outlook de computador mais antigo, as fotos das peças não aparecem.
- **Letras:** o e-mail usa letras parecidas com as do site que já existem em qualquer aparelho, porque programas de e-mail não carregam as fontes do site.
- **Lista de novidades:** o link "Sair da lista" abre uma página de confirmação; a pessoa sai ao clicar no botão. Avisos de pedido continuam chegando normalmente.
- **Textos:** os textos dos e-mails são fixos nesta versão. Para mudar algum, peça o ajuste.
- **Outros e-mails do WordPress** (nota escrita por você num pedido, fatura enviada manualmente) continuam existindo e usam o mesmo cabeçalho e rodapé da marca.

## Se algo não funcionar

- **O teste não chegou:** olhe o spam. No site publicado, revise o SMTP (guia 4). No Local, olhe o Mailpit.
- **"O e-mail de teste não saiu":** o site não conseguiu enviar; quase sempre é o SMTP da hospedagem.
- **A cliente não recebeu um aviso:** confira se a chave dele está ligada em **Lorié › E-mails** e se o e-mail do cadastro dela está certo.
