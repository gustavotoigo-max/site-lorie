# 10 · Vender pelo Instagram

Tudo fica em **Lorié › Instagram**. São três peças que funcionam separadas; comece pela primeira, que não depende de nada.

| Peça | Para que serve | Do que precisa |
|---|---|---|
| **Link da bio** | Uma página da própria loja para pôr na bio: catálogo, encomenda personalizada, WhatsApp e as peças mais novas | Nada: já está pronta |
| **Catálogo para o Instagram** | Marcar as peças nas fotos e reels; o toque abre a página da peça na loja | Loja publicada com HTTPS, conta profissional no Instagram e uma Página no Facebook |
| **Pixel do Meta** | Saber quais posts e anúncios viraram visita, carrinho e compra, e anunciar para quem visitou a loja | Loja publicada e Política de privacidade atualizada |

Os nomes dos menus do Meta mudam de vez em quando. Se um não estiver igual ao descrito aqui, procure pelo mais parecido.

## A · Link da bio

1. Abra **Lorié › Instagram**, quadro **Link da bio**, e clique em **Ver a página** para conferir.
2. Se quiser, preencha até 3 **links extras** (texto do botão + endereço). Eles aparecem em destaque, no topo. Use para o que é do momento: uma feira, uma coleção, um reel.
3. Clique em **Salvar**.
4. Copie o **endereço para colar na bio**.
5. No Instagram: **Editar perfil › Links › Adicionar link externo**, cole o endereço e salve.
6. Abra o link pelo próprio Instagram, no celular, e toque em cada botão para conferir.

Os botões de WhatsApp usam o número de **Lorié › Configurações**. As peças mostradas são sempre as 6 mais novas da loja.

## B · Catálogo para o Instagram

Faça com a loja já publicada no endereço definitivo (o Meta não consegue ler o site de testes).

1. No Instagram, mude a conta para **profissional** (Configurações › Tipo de conta) e ligue-a a uma **Página do Facebook** da loja.
2. Abra o **Gerenciador de Comércio** do Meta (<https://business.facebook.com/commerce>) e crie um **catálogo** do tipo *Comércio eletrônico*, escolhendo **carregar as informações dos produtos** (não escolha conectar uma plataforma).
3. No catálogo: **Fontes de dados › Adicionar itens › Feed de dados › Feed programado**. Cole o **endereço do catálogo** que aparece em **Lorié › Instagram**, escolha atualização **diária** e moeda **BRL**.
4. Espere a primeira leitura terminar e abra **Itens**: devem aparecer todas as peças, com cada cor e tamanho como opção da mesma peça. Se o Meta apontar algum problema, veja “Se algo não funcionar”, abaixo.
5. Verifique o domínio: em **Configurações do negócio › Segurança da marca › Domínios**, adicione o endereço da loja e escolha **Adicionar uma metatag**. Copie o código, cole em **Lorié › Instagram › Verificação do domínio**, salve e volte ao Meta para clicar em **Verificar**.
6. No app do Instagram: **Configurações › Para profissionais › Configurar loja** (ou *Compras*), escolha o catálogo criado e envie a conta para análise. A aprovação costuma levar alguns dias; depois dela aparece a opção **Marcar produtos** ao publicar.

Daí em diante não há nada a manter: mudou preço, foto ou estoque na loja, o Meta copia sozinho na próxima leitura. Peça esgotada aparece como esgotada; peça apagada ou oculta sai do catálogo.

## C · Pixel do Meta

1. Acrescente à **Política de privacidade** da loja (Páginas › Política de privacidade) um parágrafo como este: *“Com a sua permissão, usamos cookies do Meta (Instagram e Facebook) para medir o resultado dos nossos anúncios e mostrar nossas peças a quem visitou a loja. Você pode recusar ou mudar de ideia a qualquer momento em ‘Preferências de cookies’, no rodapé do site.”*
2. No **Gerenciador de Eventos** do Meta (<https://business.facebook.com/events_manager>), clique em **Conectar dados › Web**, dê um nome e crie o Pixel (o Meta também chama de *conjunto de dados*). Quando perguntar como instalar, escolha **instalar o código manualmente** e feche: a loja já tem o código.
3. Copie o **ID** do Pixel (só números) e cole em **Lorié › Instagram › Pixel do Meta**. Salve.
4. Abra a loja numa **janela anônima**. O aviso de cookies agora pergunta *Aceitar* ou *Só os essenciais*. Clique em **Aceitar**, abra uma peça e adicione ao carrinho.
5. No Gerenciador de Eventos, aba **Testar eventos** (ou *Visão geral*, depois de alguns minutos), confira se chegaram *PageView*, *ViewContent* e *AddToCart*.
6. No Gerenciador de Comércio, em **Catálogo › Eventos** (ou *Fontes de eventos*), conecte este Pixel ao catálogo. É isso que permite anúncios que mostram a cada pessoa a peça que ela viu.

Para desligar o Pixel, apague o ID e salve: o aviso de cookies volta a ser o simples.

## O que a loja faz sozinha

- **Catálogo:** uma linha por peça ou, nas peças com opções, uma por cor/tamanho à venda, com nome, descrição, foto, preço, promoção, estoque, categoria e material. Fica guardado por 15 minutos e é refeito sempre que um produto muda.
- **Ficam de fora** as peças sem foto ou sem preço, as ocultas do catálogo e as opções com “Vender” desligado. O painel avisa quais ficaram de fora e por quê.
- **Pixel:** registra a visita, a peça vista, a peça adicionada ao carrinho, o começo da finalização e a compra (pedido pago, ou Pix direto aguardando a sua conferência), com os mesmos identificadores do catálogo. A compra é registrada uma vez só, mesmo que a cliente recarregue a página.
- **Privacidade:** nada do Meta é carregado antes de a visitante clicar em *Aceitar*. Quem escolhe *Só os essenciais* navega e compra normalmente, sem ser medida. As suas próprias visitas, conectada ao painel, não são registradas.

## Se algo não funcionar

- **O Meta não consegue ler o catálogo:** abra o endereço do catálogo no navegador. Deve aparecer uma página de texto com as peças. Se a hospedagem tiver firewall ou plugin de segurança, libere esse endereço para o leitor do Meta.
- **Foto recusada:** o Meta aceita JPG e PNG, com pelo menos 500 × 500 pontos. Troque a foto principal da peça.
- **Faltou uma peça:** veja o aviso “Ficaram de fora” no quadro do catálogo.
- **Nenhum evento chega ao Pixel:** confira se clicou em *Aceitar* no aviso, se não está conectada ao painel na mesma janela, e desligue bloqueadores de anúncio para o teste.
- **Compras medidas a menos:** é esperado. Quem recusa os cookies ou usa bloqueador não é contado; os números do Meta ficam sempre um pouco abaixo dos pedidos reais da loja.
