# 9 · Desempenho e velocidade

O que deixa a loja rápida, o que já está feito no código e o que depende da hospedagem.

## O que o código já faz (versão 1.1.0)

| Ponto | Como ficou |
|---|---|
| Scripts que travam a abertura da página | Nenhum. Todos carregam com `defer` (em paralelo, sem segurar a primeira pintura). No carrinho, checkout e conta fica o padrão do WooCommerce, por segurança com módulos de pagamento. |
| Bibliotecas de animação | GSAP, ScrollTrigger e Lenis saíram. As animações de entrada usam `IntersectionObserver` + CSS; o parallax do slider é CSS puro; a rolagem é a nativa do navegador. |
| Slider (Swiper) | Versão sob medida, só com os módulos usados (89 KB no lugar de 155 KB). Carrega só na página inicial e na página do produto; nas outras, só se a cliente abrir a compra rápida. |
| Script de cor/tamanho do WooCommerce | Só na página do produto; na compra rápida é baixado na hora. |
| Scripts e estilos que a loja não usa | Removidos: jQuery Migrate, emojis do WordPress, estilos do editor de blocos (exceto em páginas de texto com blocos) e o rastreio de origem do pedido do WooCommerce (que também gravava cookies de rastreamento). |
| CSS e JS do tema | Minificados (`main.min.css`, `main.min.js`). A versão do arquivo é a data de modificação, então o navegador só baixa de novo quando muda. |
| Fontes | 3 arquivos variáveis no lugar de 9 (101 KB no lugar de 157 KB). |
| Logos | WebP no tamanho em que aparecem. |
| Fotos enviadas pelo painel | O WordPress gera os tamanhos em **WebP** (cerca de 40% mais leve que JPG). A artesã pode enviar a foto do celular como está. |
| Slides do topo | Só a primeira foto é baixada ao abrir; as outras depois que a página carregou. O texto do primeiro slide aparece sem esperar o JavaScript. |
| Páginas em cache | Os formulários (newsletter, cadastro, link de acesso) pedem um código de segurança novo sozinhos quando a página veio do cache com o código vencido. |

## Medição (site de testes no Local, sem cache)

| Página | Antes | Depois |
|---|---|---|
| Início — JavaScript | 510 KB em 17 arquivos, 5 travando a abertura | 213 KB em 7 arquivos, nenhum travando |
| Início — fontes | 157 KB em 9 arquivos | 101 KB em 3 arquivos |
| Catálogo — total | 1.024 KB em 32 arquivos | 282 KB em 11 arquivos |
| Produto — total | 947 KB em 32 arquivos | 491 KB em 19 arquivos |
| Foto de produto (600×750) | ~45 KB (JPG) | ~26 KB (WebP) |

Na página inicial o total baixado depende de quantas fotos estão na tela; por isso a comparação é por tipo de arquivo.

## O que depende da hospedagem

Sem cache, cada visita faz o servidor montar a página (cerca de 0,2 a 0,4 s no Local). Com cache de página, a visitante recebe a página pronta em poucos milésimos. Isso é o que mais pesa na velocidade real.

1. Prefira hospedagem com servidor **LiteSpeed** (Hostinger e várias outras) e instale o plugin **LiteSpeed Cache**. Em outro tipo de servidor, use o plugin de cache que a hospedagem indicar.
2. Deixe o plugin de cache no modo padrão. Ele já reconhece o WooCommerce e não guarda carrinho, checkout nem "Minha conta".
3. **Não ligue** as opções de "combinar", "adiar" ou "atrasar" JavaScript e CSS do plugin de cache. O tema já faz isso do jeito certo e essas opções costumam quebrar o carrinho.
4. Ative **compressão (gzip ou brotli)** e **cache do navegador** — normalmente um botão no painel da hospedagem ou no plugin de cache.
5. Use PHP 8.2 ou mais novo com **OPcache** ligado (padrão nas boas hospedagens).

## Para a loja continuar rápida

- Fotos: envie em JPG ou PNG, de preferência com o lado maior de até 2.500 px. O site cuida do resto.
- Slides do topo: até 4 ou 5. Cada slide é uma foto grande.
- Cada plugin novo pode carregar scripts em todas as páginas. Instale só o necessário (backup, segurança, cache, envio de e-mail) e teste a loja depois.
- Não instale construtores de página (Elementor e parecidos): são a principal causa de WordPress lento.

## Para quem mexe no código

```bash
npm install                        # só na primeira vez
node scripts/build.mjs             # gera main.min.css, main.min.js e o Swiper sob medida
node scripts/sincronizar-local.mjs # build + copia tema e plugin para o site do Local
python scripts/gerar-zips.py       # build + gera instalar/lorie-core.zip e lorie-tema.zip
bash scripts/wp-local.sh media regenerate --yes   # refaz os tamanhos das fotos (WebP) no site do Local
```

- Edite sempre `main.css` e `main.js`; os `.min` são gerados. Com `SCRIPT_DEBUG` ligado no `wp-config.php`, o site carrega os arquivos sem minificar.
- A lógica de carregamento fica em `wp-content/themes/lorie/inc/performance.php`.
- Um script novo que dependa do jQuery precisa ser registrado com `strategy => defer`. Se não for, o WordPress volta o jQuery ao carregamento normal (travando a abertura) naquela página.
