# 12 · Fotos dos produtos

Todas as vitrines da loja mostram a foto em **4:5** (em pé), sobre o fundo creme da marca. Para a loja ficar com cara
de vitrine profissional, cada peça tem dois tipos de foto:

| Tipo | Como é | Onde usar |
|---|---|---|
| **Vitrine** | Peça recortada, centralizada no fundo creme, com sombra suave | Foto principal do produto |
| **Ambiente** | A peça no cenário (mármore, piscina, plantas), enquadrada em 4:5 e com o tom da marca | Segunda foto na galeria e no Instagram |

As fotos tratadas saem em 1600 × 2000 pixels, em JPG leve. O site gera sozinho os tamanhos menores.

## Como tirar a foto para o tratamento ficar perfeito

1. **Peça inteira no quadro**, com folga dos quatro lados. Alça, franja ou pluma cortada na beirada da foto não tem
   como ser recuperada.
2. **Nada na frente da peça**: folha, fio, mão ou outro objeto por cima aparece no recorte.
3. **Fundo liso e diferente da cor da peça**: parede ou lençol claro para peça escura, superfície mais escura para
   peça branca.
4. **Luz do dia, perto de uma janela**, sem flash. Luz amarelada de lâmpada muda a cor do fio.
5. **Peça de frente e com a plaquinha Lorié visível**, a câmera na altura do meio da peça.
6. **Envie o arquivo original** (no WhatsApp, como "documento"). A foto enviada como imagem comum chega menor e
   perde nitidez.

## Como tratar um lote novo

O tratamento é feito pelo script `scripts/tratar-fotos.py` (o comentário no topo do arquivo traz o comando e todos os
ajustes por foto). Ele recorta a peça, limpa a borda, corrige a cor quando pedido e monta o quadro 4:5.

- A primeira execução baixa o modelo de recorte (cerca de 1 GB) e usa bastante memória; as seguintes são rápidas.
- Os ajustes de cada foto (nome final, versão de ambiente, correção de luz) ficam num arquivo `ajustes.json` ao lado
  das fotos, fora do repositório.
- Confira sempre o resultado ampliado antes de publicar: recorte de plumas e franjas é o que mais pede ajuste.

## Como cadastrar um lote de peças com as fotos

O script `scripts/cadastrar-pecas.php` (comando e formato da lista no comentário do topo) envia as fotos para a
biblioteca e cria as peças no mesmo formato da tela **Lorié › Produtos**: categoria, fotos na ordem e, quando o modelo
existe em várias cores, a foto de cada cor.

- As peças entram como **rascunho**, sem preço: não aparecem na loja até alguém completar e marcar **Visível na loja**.
- Rodar de novo atualiza só as fotos das mesmas peças; nome, preço e descrição postos no painel continuam.
- A lista das peças (`pecas.json`) fica junto das fotos, fora do repositório.

Para completar cada rascunho, em **Lorié › Produtos › Editar**: nome, descrição curta, preço, medidas e peso (o frete
depende do peso), marcar **Visível na loja** e **Salvar alterações**.

## Bom saber

- A cor da peça não é alterada por filtro: só se corrige o tom da luz. A cliente escolhe pela cor, então ela precisa
  ser fiel.
- Foto com a peça cortada pela beirada serve como **ambiente**, mas não como **vitrine**.
- No cadastro do produto, a primeira foto é a que aparece na vitrine. Coloque a de vitrine primeiro.
