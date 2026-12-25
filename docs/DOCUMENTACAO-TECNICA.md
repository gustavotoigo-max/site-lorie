# Lorié — Documentação técnica completa

> Documento de referência do repositório **site-lorie** (loja de crochê feito à mão). Escrito para ser usado como conhecimento de um Projeto no Claude: descreve o que existe, onde está, como funciona, por que foi feito assim e o que falta.
>
> - Repositório: https://github.com/gustavotoigo-max/site-lorie (público, branch `main`)
> - Pasta local do dono: `C:\Projetos\Site Lorie` (tem a especificação de pagamentos, o PDF do logo e os .zip de instalação)
> - Versão: **1.2.0**, de 23/12/2026 (a 1.0.0 é de 18/10/2026).

---

## Sumário

1. [Visão geral](#1-visão-geral)
2. [Decisões de arquitetura](#2-decisões-de-arquitetura)
3. [Tecnologias e versões](#3-tecnologias-e-versões)
4. [Estrutura do repositório](#4-estrutura-do-repositório)
5. [Instalação, build e ambientes](#5-instalação-build-e-ambientes)
6. [Plugin `lorie-core`: módulo por módulo](#6-plugin-lorie-core-módulo-por-módulo)
7. [Tema `lorie`](#7-tema-lorie)
8. [Fluxos de ponta a ponta](#8-fluxos-de-ponta-a-ponta)
9. [Modelo de dados](#9-modelo-de-dados)
10. [Endpoints e URLs especiais](#10-endpoints-e-urls-especiais)
11. [Painel da artesã (admin)](#11-painel-da-artesã-admin)
12. [Textos e fotos editáveis (Personalizador)](#12-textos-e-fotos-editáveis-personalizador)
13. [Assistente de configuração e conteúdo de exemplo](#13-assistente-de-configuração-e-conteúdo-de-exemplo)
14. [Identidade visual](#14-identidade-visual)
15. [Segurança, segredos e LGPD](#15-segurança-segredos-e-lgpd)
16. [Testes realizados e como testar](#16-testes-realizados-e-como-testar)
17. [Problemas conhecidos e lições aprendidas](#17-problemas-conhecidos-e-lições-aprendidas)
18. [Pendências e próximos passos](#18-pendências-e-próximos-passos)
19. [Histórico](#19-histórico)
20. [Convenções para trabalhar neste projeto](#20-convenções-para-trabalhar-neste-projeto)

---

## 1. Visão geral

**Lorié** é a loja virtual de uma artesã que vende roupas e acessórios de crochê: bolsas, saias, blusinhas, chapéus e acessórios. A frase da marca é *"De uma geração para outra."*

O site foi pedido com estes 17 requisitos, e todos estão implementados:

| # | Requisito | Implementação |
|---|---|---|
| 1 | Página principal com slider em tela cheia, pouca poluição textual, e seções criativas de vendas | `front-page.php`: slider (CPT `lorie_slide`), faixa animada, categorias, novidades (carrossel), história, mais amados, encomendas personalizadas, benefícios, Instagram, newsletter |
| 2 | "Quem somos" como perfil da dona: foto à esquerda e caixa de texto abaixo com a história | `page-templates/quem-somos.php`, editável no Personalizador |
| 3 | Catálogo com subseções por tipo de produto, preço e botão de compra | `woocommerce/archive-product.php` + card `lorie_product_card()` |
| 4 | Carrinho clássico, fluido e rápido, com "Continuar comprando" | Carrinho lateral via wc-ajax + página Carrinho clássica estilizada |
| 5 | Estrutura de pagamento conforme o .md | `docs/especificacao-pagamentos.md`; `class-payments.php` e `class-refunds.php` |
| 6 | Site profissional, com ferramentas avançadas de UX | Sliders (Swiper), animações de entrada e parallax em CSS, compra rápida, busca instantânea, favoritos |
| 7 | Página de admin no estilo de site de vendas | Menu **Lorié** com painel próprio (`class-admin.php`) |
| 8 | Integração com WordPress para editar textos e fotos | Personalizador (painel "Lorié — textos e fotos") + CPT de slides |
| 9 | Lugares para posts do Instagram | `class-instagram.php` (modo manual ou automático) |
| 10 | Login com Google (com o símbolo) ou cadastro só com nome, e-mail, telefone, CPF e endereço | `class-account.php`, `class-google.php` |
| 11 | Página de encomendas só para a dona | **Lorié › Encomendas** (`class-board.php`) |
| 12 | Página de envios que gera imagem com os dados para os Correios e o logo | **Lorié › Envios** (`class-shipping.php` + canvas em `admin.js`) |
| 13 | Coisas úteis não pedidas, mais instruções de banco, hospedagem e variáveis | Extras (seção 7) + `docs/04` e `docs/05` |
| 14 | Pagamento: Mercado Pago (Pix e cartão), Pix direto e código de teste COMPREAQUI | `class-mercadopago.php`, `class-pix.php`, `class-gateway-*.php` |
| 15 | Botão de WhatsApp | Botão flutuante, "Tirar dúvida" no produto, resumo do pedido após a compra |
| 16 | A dona cria produtos com cores e tamanhos | **Lorié › Novo produto** (`class-products-admin.php`) |
| 17 | Repositório público sem nada sensível | `.gitignore` e `docs/05` |

**Estado atual:** versão de testes, rodando no computador do dono pelo programa **Local** (LocalWP). Ainda não está numa hospedagem. O pagamento é fictício. As fotos são provisórias (texturas de tricô geradas por computador). O número de WhatsApp é provisório.

---

## 2. Decisões de arquitetura

| Decisão | Por quê |
|---|---|
| **WordPress + WooCommerce** | O requisito 8 pede edição de textos e fotos pelo WordPress. O WooCommerce já resolve carrinho, estoque, variações (cor/tamanho), pedidos, cupons, e-mails, relatórios e, no futuro, um gateway Mercado Pago. É a base mais simples para quem nunca teve loja. |
| **Tema próprio clássico (PHP)**, não tema de blocos | Controle total do visual e dos templates do WooCommerce. A artesã edita conteúdo pelo Personalizador, não por um construtor de páginas. |
| **Plugin próprio separado do tema** | As regras de negócio (cadastro, pagamento, pedidos, painel) continuam funcionando se o tema mudar. O tema só desenha. |
| **Carrinho e checkout clássicos (shortcodes)**, não os blocos do WooCommerce | Os blocos não aceitam com facilidade campo próprio de pagamento (código COMPREAQUI), campos brasileiros (CPF, número, bairro) nem layout próprio. O plugin declara incompatibilidade com `cart_checkout_blocks`. |
| **Cadastro sem senha** (link mágico por e-mail + Google) | O requisito 10 limita o cadastro a nome, e-mail, telefone, CPF e endereço. Sem campo de senha, o acesso é por link de uso único ou Google. A senha interna é aleatória (32 caracteres). |
| **Checkout exige cadastro completo** | CPF e endereço são necessários para o envio e a etiqueta. Compra como convidado está desligada. |
| **Status de atendimento próprios + status financeiro separado** | A especificação de pagamentos (seção 6) separa o estado financeiro do operacional. O operacional é o status do pedido WooCommerce; o financeiro fica em `_lorie_pay_status`. |
| **Bibliotecas de front-end dentro do repositório** (sem CDN) | Funciona offline no Local, sem depender de terceiros, e com versões fixas. |
| **Endpoints `wc-ajax`** para o carrinho | São mais leves que `admin-ajax` e o carrinho do WooCommerce já vem carregado neles. |
| **Etiqueta gerada no navegador (canvas → PNG)** | Não precisa de biblioteca de imagem no servidor. O logo vem do mesmo domínio, então o canvas não fica "contaminado". |
| **HPOS declarado compatível** | Todo acesso a pedidos usa a API de objetos do WooCommerce (`wc_get_orders`, `$order->get_meta`), nunca o `postmeta` direto. |

---

## 3. Tecnologias e versões

- **PHP** 8.0+ (testado em 8.2); **WordPress** 6.5+ (testado em 6.8.3 e 7.2); **WooCommerce** 9+ (testado em 10.2.2 e 11.2.1). Banco MySQL/MariaDB em produção.
- Cabeçalho do plugin: `Requires Plugins: woocommerce`, então o WordPress só ativa o plugin com o WooCommerce ativo.

**Bibliotecas de front-end** (em `assets/vendor`):

| Biblioteca | Versão | Uso | Onde |
|---|---|---|---|
| Swiper (build sob medida: núcleo + navigation, pagination, autoplay, effect-fade, thumbs) | 11.2.10 | Slider principal, carrosséis, galeria do produto, compra rápida | tema (`swiper-lorie.min.js/.css`, gerados por `scripts/build.mjs`) |
| qrcode-generator | 1.4.4 | QR code da etiqueta de envio e do Pix direto | plugin |

As animações de entrada (`IntersectionObserver` + CSS), o parallax do slider (CSS `animation-timeline`) e a rolagem (nativa) não usam biblioteca. GSAP, ScrollTrigger e Lenis foram removidos na 1.1.0 (veja `docs/09-desempenho.md`).

**Ferramentas de build** (só para desenvolver; o site não depende de Node): `esbuild` e `swiper` em `package.json`.

**Fontes** (auto-hospedadas, em `assets/fonts`, woff2 variável, subset latin): **Cormorant Garamond** (títulos; pesos 300–700, normal e itálico) e **Jost** (texto; pesos 100–900). São 3 arquivos. O plugin tem cópias estáticas de Jost 400/500/600 e Cormorant 500/600/500 itálico para o painel e a etiqueta.

**Serviços externos no navegador:** **ViaCEP** (`https://viacep.com.br/ws/{cep}/json/`) preenche o endereço pelo CEP; é gratuito e não usa chave. Com o Pixel do Meta configurado, e só depois de a visitante aceitar os cookies de divulgação, o navegador carrega `connect.facebook.net/en_US/fbevents.js` (seção 6.10).

**Serviços externos no servidor:** Google OAuth (`accounts.google.com`, `oauth2.googleapis.com`) e, opcionalmente, a API do Instagram (`graph.instagram.com`).

---

## 4. Estrutura do repositório

```
site-lorie/
├─ README.md                       visão geral + tabela requisito → onde está
├─ .gitignore                      bloqueia wp-config, .env, uploads, *.sql, *.zip (menos instalar/), /vendor/ da raiz
├─ .env.example                    variáveis do Docker (copiar para .env)
├─ docker-compose.yml              alternativa ao Local: mariadb + wordpress:php8.3 + mailpit
├─ .gitattributes                  fim de linha sempre LF
├─ .github/workflows/publicar.yml  publicação automática: a cada mudança na main, envia tema e plugin para a hospedagem por FTP cifrado (dados de acesso nos Secrets do GitHub)
├─ package.json                    ferramentas de build (esbuild, swiper); node_modules/ não é versionado
├─ scripts/
│  ├─ build.mjs                    minifica main.css/main.js e gera o Swiper sob medida
│  ├─ swiper-entry.js / .css       entradas do build do Swiper
│  ├─ gerar-zips.py                build + gera instalar/*.zip
│  ├─ copia-de-seguranca.sh        cópia do banco e das fotos do site de testes, numa pasta fora do repositório
│  ├─ vigiar-dns.sh                consulta o Registro.br a cada 5 minutos e avisa quando o domínio passa a apontar para a hospedagem
│  ├─ sincronizar-local.mjs        build + copia tema e plugin para o site do Local
│  ├─ wp-local.sh                  WP-CLI no site do Local (usa o PHP do Local)
│  ├─ testar-pagamentos.php        teste automático dos pagamentos (Mercado Pago simulado), via WP-CLI
│  ├─ testar-instagram.php         teste automático do catálogo do Meta, Pixel, aviso de cookies e página de links, via WP-CLI
│  ├─ testar-emails.php            teste automático do fluxo de e-mails (nada é enviado de verdade), via WP-CLI
│  ├─ telas-de-conferencia.php     conferência visual sem senha: copia as telas do painel e uma prévia de cada e-mail para o site de testes; sem o argumento "telas", cria também um acesso temporário de cliente (rodar com "limpar" ao terminar)
│  └─ medir-alinhamento.js         mede no navegador o alinhamento de campos, botões e ícones de qualquer página (usado junto com o script acima)
├─ instalar/
│  ├─ lorie-core.zip               plugin pronto para "Enviar plugin" no WordPress
│  └─ lorie-tema.zip               tema pronto para "Enviar tema"
├─ docs/
│  ├─ 01-rodar-no-computador.md    instalação no Local (6 passos)
│  ├─ 02-personalizar-a-loja.md    WhatsApp, slides, textos, produtos, Instagram, frete
│  ├─ 03-login-com-google.md       credenciais OAuth no Google Cloud
│  ├─ 04-hospedagem-e-dominio.md   hospedagem, domínio, banco, SMTP, backup
│  ├─ 05-variaveis-e-seguranca.md  onde ficam segredos; o que nunca vai ao Git
│  ├─ 06-uso-diario.md             rotina da artesã (encomendas → envio)
│  ├─ 07-pagamentos.md             Pix direto e Mercado Pago: ligar, testar e colocar no ar
│  ├─ 08-checklist-antes-de-publicar.md
│  ├─ 09-desempenho.md             o que deixa a loja rápida, medições, cache na hospedagem
│  ├─ 10-instagram-e-meta.md       link da bio, catálogo para o Instagram Shopping e Pixel do Meta
│  ├─ 11-emails.md                 fluxo de e-mails da loja: o que sai, quando, como conferir e o que ajustar antes de publicar
│  ├─ 12-fotos-dos-produtos.md     padrão das fotos (vitrine 4:5 em fundo creme e ambiente), como fotografar, como tratar um lote (`scripts/tratar-fotos.py`) e como cadastrar as peças com as fotos (`scripts/cadastrar-pecas.php`)
│  ├─ especificacao-pagamentos.md  especificação original do dono (Mercado Pago, reembolso)
│  └─ DOCUMENTACAO-TECNICA.md      este documento
└─ wp-content/
   ├─ plugins/lorie-core/          REGRAS DA LOJA (≈5,5 MB, a maior parte são as fotos demo)
   │  ├─ lorie-core.php            bootstrap: constantes, HPOS, carga das classes, gateway
   │  ├─ includes/
   │  │  ├─ helpers.php            funções globais lorie_* (configurações, CPF, formatação, log)
   │  │  ├─ class-settings.php     salvar Lorié › Configurações (+ sincroniza frete grátis)
   │  │  ├─ class-account.php      cadastro, link mágico, completar cadastro, campos BR no checkout
   │  │  ├─ class-google.php       login com Google (REST start/callback)
   │  │  ├─ class-orders.php       status próprios, personalização, status financeiro, timeline
   │  │  ├─ class-emails.php       fluxo de e-mails (cadastro, pagamento, produção, entrega, avisos da loja), modelo visual, tela E-mails
   │  │  ├─ class-payments.php     configurações de pagamento, regra do meio ativo e histórico
   │  │  ├─ class-mercadopago.php  Mercado Pago (API de Orders): checkout, webhook, conferência, reembolso
   │  │  ├─ class-gateway-mercadopago.php  gateway WooCommerce "Pix ou cartão de crédito"
   │  │  ├─ class-pix.php          Pix direto: copia e cola, página do pedido, "Aguardando Pix"
   │  │  ├─ class-gateway-pix.php  gateway WooCommerce "Pix direto para a loja"
   │  │  ├─ class-gateway-test.php gateway WooCommerce "Código de pagamento" (COMPREAQUI)
   │  │  ├─ class-refunds.php      reembolso pelo painel (trava, estados, histórico)
   │  │  ├─ class-slides.php       CPT lorie_slide (slides do topo)
   │  │  ├─ class-colors.php       hex das cores (term meta) + criação de atributos/termos
   │  │  ├─ class-instagram.php    feed manual/automático + renovação do token
   │  │  ├─ class-social.php       vender pelo Instagram: catálogo do Meta (XML), Pixel, verificação do domínio, página "Links"
   │  │  ├─ class-leads.php        newsletter (inscrição, CSV, remover, link pessoal para sair da lista)
   │  │  ├─ class-admin.php        menu Lorié, layout do painel, Painel, Pagamentos, Configurações, Instagram, Newsletter
   │  │  ├─ class-products-admin.php  lista e editor simplificado de produtos (gera variações)
   │  │  ├─ class-board.php        Encomendas (quadro + lista de produção)
   │  │  ├─ class-shipping.php     Envios (dados da etiqueta, cards)
   │  │  └─ class-installer.php    Assistente + `wp lorie setup`
   │  ├─ templates/emails/         cabeçalho, rodapé e estilos da marca para os e-mails que continuam do WooCommerce
   │  ├─ assets/css/admin.css      visual do painel
   │  ├─ assets/js/admin.js        interações do painel + desenho da etiqueta
   │  ├─ assets/js/pix.js          QR Code e botão de copiar do Pix direto (página do pedido)
   │  ├─ assets/js/pixel.js        Pixel do Meta: só carrega a biblioteca depois do consentimento
   │  ├─ assets/img/logo-*.png     logos (circle, stack, wordmark, monogram, tagline)
   │  ├─ assets/fonts/, assets/vendor/qrcode.js
   │  └─ demo/*.jpg                24 imagens de exemplo (slides, peças, Instagram, "sobre")
   └─ themes/lorie/                VISUAL (≈2,1 MB)
      ├─ style.css                 cabeçalho do tema (estilos reais em assets/css/main.css)
      ├─ functions.php             carrega inc/*
      ├─ inc/performance.php       o que cada página carrega (defer, remoções, WebP, carregamento sob demanda)
      ├─ inc/setup.php             supports, menus, tamanhos de imagem, scripts, meta OG, helpers
      ├─ inc/icons.php             lorie_icon(): ícones SVG
      ├─ inc/customizer.php        padrões e controles do Personalizador
      ├─ inc/woocommerce.php       ajustes do WooCommerce, card de produto, amostras de cor
      ├─ inc/ajax.php              carrinho lateral, adicionar, quantidade, compra rápida, busca, favoritos
      ├─ header.php / footer.php   cabeçalho; rodapé + camadas (carrinho, busca, menu mobile, modal, WhatsApp, cookies)
      ├─ front-page.php            página inicial
      ├─ page.php / index.php / 404.php
      ├─ page-templates/quem-somos.php, favoritos.php, link-bio.php
      ├─ template-parts/quick-view.php
      ├─ woocommerce/archive-product.php, content-product.php, content-single-product.php, myaccount/form-login.php
      ├─ assets/css/main.css       design system + todo o CSS (≈880 linhas); main.min.css é gerado
      ├─ assets/js/main.js         todo o JS do site (≈720 linhas, depende de jQuery); main.min.js é gerado
      ├─ assets/img/               logos em WebP (inclui versões -light para fundo escuro) + PNG do favicon e do og:image
      ├─ assets/fonts/, assets/vendor/
      └─ screenshot.png            miniatura em Aparência › Temas
```

---

## 5. Instalação, build e ambientes

### 5.1 Instalar no Local (caminho oficial do dono)
Veja `docs/01-rodar-no-computador.md`. Em resumo:
1. Instalar o Local e criar o site `lorie` (Preferred).
2. Instalar e ativar o WooCommerce.
3. Plugins › Enviar plugin › `instalar/lorie-core.zip` › Ativar.
4. Aparência › Temas › Enviar tema › `instalar/lorie-tema.zip` › **Ativar** (esse passo já foi esquecido uma vez; veja a seção 17).
5. Lorié › Assistente › Configurar loja agora.

### 5.2 Gerar os pacotes depois de mudar o código
```bash
npm install                        # só na primeira vez (esbuild e swiper)
python scripts/gerar-zips.py       # roda o build e grava instalar/lorie-core.zip e instalar/lorie-tema.zip
node scripts/sincronizar-local.mjs # roda o build e copia tema e plugin direto para o site do Local
```
O build (`scripts/build.mjs`) gera `main.min.css`, `main.min.js` e `vendor/swiper-lorie.min.*`. Esses arquivos gerados são versionados, porque o site carrega os `.min` quando existem. Os zips de `instalar/` **são versionados de propósito**: as Releases do GitHub não puderam ser criadas na sessão de desenvolvimento. Ao atualizar no WordPress, enviar o zip de novo e escolher **"Substituir o atual pelo enviado"**.

### 5.3 Docker (opcional)
`cp .env.example .env` (trocar as senhas) e `docker compose up -d`. O WordPress fica em `http://localhost:8080` e o Mailpit em `http://localhost:8025`. O tema e o plugin são montados direto das pastas do repositório. Esse caminho não foi testado de ponta a ponta (imagens Docker padrão).

### 5.4 WP-CLI
```bash
wp lorie setup          # configura a loja (idempotente)
wp lorie setup --demo   # + peças, slides e fotos de exemplo
```

### 5.5 Prévia para a cliente
Usar o **Live Link** do Local: endereço temporário com usuário e senha, que só funciona com o PC ligado e o Local aberto. Em 16/11/2026 deu o erro *"You are not authorized to access createTunnelRequest"*, provavelmente por sessão expirada da conta do Local. Solução proposta: sair e entrar na conta, atualizar o Local, Router Mode = **Site Domains**. O resultado não foi confirmado.

---

## 6. Plugin `lorie-core`: módulo por módulo

**Bootstrap (`lorie-core.php`):**
- Define `LORIE_VERSION`, `LORIE_FILE`, `LORIE_DIR` e `LORIE_URL`.
- Em `before_woocommerce_init`, declara compatibilidade com HPOS e incompatibilidade com os blocos de carrinho/checkout.
- Em `plugins_loaded` (prioridade 20), carrega as classes se o WooCommerce existir; senão mostra um aviso.
- Em `woocommerce_init`, carrega o gateway; o filtro `woocommerce_payment_gateways` adiciona `Lorie_Gateway_Test`.
- Na ativação, grava `lorie_flush_rewrite`, que dispara `flush_rewrite_rules()` no `init` seguinte.

### 6.1 `helpers.php`: funções globais
| Função | O que faz |
|---|---|
| `lorie_settings()` / `lorie_get($key, $fallback)` | Configurações da loja (`lorie_settings`) com padrões e cache estático |
| `lorie_digits()` | Só dígitos |
| `lorie_whatsapp_url($texto)` | `https://wa.me/{numero}?text=...` |
| `lorie_instagram_url()` | URL do perfil |
| `lorie_valid_cpf()` | Valida os dígitos verificadores; rejeita sequências repetidas |
| `lorie_format_cpf/cep/phone()` | Máscaras BR |
| `lorie_logo_url($variante)` | Logo do plugin (circle, monogram…) |
| `lorie_states()` | UF ⇒ nome |
| `lorie_profile_keys()` / `lorie_profile_complete($user_id)` | Cadastro completo = telefone, CPF, CEP, rua, número, bairro, cidade e UF preenchidos |
| `lorie_pay_status_labels()` / `lorie_pay_status($order)` | Status financeiro (pending, approved, rejected, refunding, refunded, refund_failed) |
| `lorie_order_log($order, $msg, $user_id)` | Grava no histórico auditável (`_lorie_history`) e numa nota do pedido |
| `lorie_order_items($order)` | Itens simplificados: nome, qtd, variação, personalização, feito, miniatura |
| `lorie_custom_statuses()` | Os 4 status próprios |

**Padrões de `lorie_settings`:**

| Chave | Padrão |
|---|---|
| `store_name` | `Lorié` |
| `tagline` | `De uma geração para outra.` |
| `whatsapp` | `5500000000000` (**provisório**) |
| `whatsapp_message` | `Olá! Vim pelo site da Lorié e gostaria de mais informações.` |
| `instagram_handle` | `lorie.croche` |
| `email_contact` | e-mail do admin |
| `free_shipping_min` | `300` |
| `production_days` | `10` |
| `sender_*` | Remetente da etiqueta: `Lorié Crochê`, `Rua Exemplo, 123`, `Centro`, `Sua cidade`, `SP`, `00000-000`, telefone vazio (todos provisórios) |

### 6.2 `class-account.php`: contas e checkout brasileiro
- **Shortcode `[lorie_auth]`** (usado pelo `myaccount/form-login.php` do tema): abas Entrar / Criar cadastro.
  - **Entrar:** botão Google + "Receber link de acesso".
  - **Criar cadastro:** botão Google + formulário de perfil.
  - Lê `?redirect_to=checkout` (texto literal) ou uma URL, e `?lorie_err=google_off|google_fail|link_expired`.
- **Formulário de perfil** (`form_profile`, modos `register` e `complete`):
  - Campos: nome completo, e-mail (só no cadastro), telefone, CPF, CEP (busca no ViaCEP), rua, número, complemento, bairro, cidade, UF.
  - No cadastro, exige o consentimento com a Política de Privacidade.
- **AJAX** (admin-ajax, nonce `lorie_front`):
  - `lorie_register`: valida tudo e recusa e-mail ou CPF repetidos. Cria o cliente com `wc_create_new_customer` e senha aleatória, grava o perfil, faz login e redireciona.
  - `lorie_magic_link`: no máximo 1 envio por minuto por e-mail (transient `lorie_ml_*`). Gera um token de 48 caracteres hex, grava o **hash** e a validade de 20 minutos em `_lorie_magic` e envia o e-mail `link_acesso` (seção 6.17). A resposta é sempre genérica, para não revelar se o e-mail existe.
  - `lorie_complete_profile` (só para quem está logado): usado por quem entrou com Google.
- **Consumo do link:** em `init` (prioridade 5), `?lorie_magic={token}&u={id}&r={redirect}` verifica o hash e a validade, **apaga o token (uso único, também em tentativas inválidas)**, faz login e redireciona.
- **Endpoint "Minha conta":** `completar-cadastro`. Aparece no menu enquanto o perfil está incompleto. O item "Downloads" é removido.
- **Bloqueio do checkout** (`template_redirect`):
  - Sem login: aviso e redirecionamento para Minha conta com `redirect_to=checkout`.
  - Perfil incompleto: redirecionamento para `completar-cadastro`.
- **Campos brasileiros** (`woocommerce_default_address_fields`, que vale para PHP **e** para o JS de localização do WooCommerce):
  - Removido: empresa.
  - Ordem e rótulos: Nome, Sobrenome, CEP (com máscara e busca), Rua / Avenida, **Número** (novo), Complemento, **Bairro** (novo), Cidade, Estado. País escondido (só Brasil).
  - Cobrança: **CPF** (obrigatório, validado no checkout) e Telefone/WhatsApp obrigatório.
  - Chaves compatíveis com o plugin "Brazilian Market": `billing_cpf`, `billing_number`, `billing_neighborhood`.
- **Formato de endereço BR:** `{name} / {address_1}, {number} / {address_2} / {neighborhood} / {city} — {state_code} / CEP {postcode}`. O CPF aparece no admin do pedido.

### 6.3 `class-google.php`: login com Google
- Fluxo OAuth 2.0 *authorization code* feito no servidor.
- **Credenciais:** as constantes `LORIE_GOOGLE_CLIENT_ID` e `LORIE_GOOGLE_CLIENT_SECRET` (wp-config) têm prioridade sobre as opções `lorie_google_client_id` e `lorie_google_client_secret` (banco).
- **REST** `GET /wp-json/lorie/v1/google/start?redirect=`:
  - Sem credenciais, redireciona para `?lorie_err=google_off`.
  - Com credenciais, cria o `state` (transient de 10 minutos, `lorie_gstate_*`) e redireciona ao Google com `scope=openid email profile` e `prompt=select_account`.
- **REST** `GET /wp-json/lorie/v1/google/callback`:
  1. Confere o `state`, que é de uso único.
  2. Troca o `code` em `oauth2.googleapis.com/token`.
  3. Valida o `id_token` em `oauth2.googleapis.com/tokeninfo`: `aud` = client_id, `iss` do Google, `email_verified`.
  4. Procura o usuário por `lorie_google_sub`, depois pelo e-mail. Se não achar, cria um cliente.
  5. Faz login. Se o perfil estiver incompleto, envia para `completar-cadastro`.
- **URI de redirecionamento a cadastrar no Google:** `https://DOMINIO/wp-json/lorie/v1/google/callback`. O Google só aceita https ou localhost, por isso não funciona em `lorie.local`.

### 6.4 `class-orders.php`: pedidos
- **Status próprios** (`register_post_status` + filtro `wc_order_statuses`, inseridos depois de "Recebido (pago)"):

| Slug (sem `wc-`) | Rótulo | Conta como pago? |
|---|---|---|
| `processing` | Recebido (pago) | sim (núcleo) |
| `lorie-review` | Avaliando personalização | sim |
| `lorie-production` | Em produção | sim |
| `lorie-ready` | Pronto para envio | sim |
| `lorie-shipped` | Enviado | sim |
| `completed` | Entregue / concluído | sim (núcleo) |

  Os status próprios entram nos filtros `woocommerce_order_is_paid_statuses`, `woocommerce_reports_order_statuses`, `..._order_again` e `woocommerce_analytics_actionable_order_statuses`.
- **Personalização por peça:**
  - Na página do produto, um campo recolhível `lorie_personalizacao` (até 500 caracteres) fica antes do botão. Ele some se o produto tiver `_lorie_allow_custom = no`.
  - Vai para o item do carrinho com uma `lorie_key` única, para que peças personalizadas fiquem em linhas separadas.
  - Aparece no carrinho e é gravada no item do pedido como meta visível **`Personalização`**.
- **Status financeiro:**
  - Ao criar o pedido: `_lorie_pay_status = pending`.
  - Em `woocommerce_payment_complete`: `approved`. Se algum item tiver personalização, o status passa para `lorie-review`.
- **Frete:** havendo frete grátis disponível, mostra só o frete grátis e a retirada (`woocommerce_package_rates`).
- **Nome da variação limpo:** `woocommerce_product_variation_title_include_attributes = false`. A cor e o tamanho aparecem como meta abaixo do nome.
- **Para a cliente:**
  - Página de obrigado com um botão **"Enviar resumo do pedido no WhatsApp"**: o texto é montado pelo pedido e a cliente é quem envia.
  - Linha do tempo de 5 etapas em "Minha conta › Pedido", com o rastreio, se houver.
- **E-mails:** todos os avisos de pedido saem de `class-emails.php` (seção 6.17).

### 6.5 Pagamentos: configurações, Mercado Pago e Pix direto
Três gateways do WooCommerce, todos controlados por **Lorié › Pagamentos**. No checkout aparecem nesta ordem: `lorie_mercadopago`, `lorie_pix`, `lorie_test`.

**`class-payments.php` (configurações, especificação seção 5)**
- **Opção `lorie_payment_settings`:**

| Chave | Padrão | Uso |
|---|---|---|
| `mp_enabled` | false | Liga o Mercado Pago |
| `pix_enabled` / `credit_card_enabled` | true | Meios aceitos dentro do Mercado Pago |
| `max_installments` | 3 (de 1 a 12) | Máximo de parcelas no cartão |
| `pix_direct_enabled` | false | Liga o Pix direto |
| `pix_key_type`, `pix_key`, `pix_name`, `pix_city` | vazio | Chave e recebedor do Pix direto |
| `test_mode`, `test_code`, `show_hint` | true, `COMPREAQUI`, true | Pagamento de teste |

- **Regra:** `active_methods()` lista os meios que funcionam de verdade (ligados **e** configurados). Com a lista vazia o salvamento é recusado (`lorie_msg=none`). Mercado Pago ligado sem Pix e sem cartão também (`lorie_msg=mpnone`). Pix direto com chave inválida é salvo desligado, com aviso (`lorie_warn=pixkey`).
- **Histórico:** `lorie_payment_log` guarda até 100 entradas (quando, quem, o que mudou). A troca de credenciais entra só como "Credenciais do Mercado Pago: … atualizado", sem o valor.
- **Dica do código de teste no carrinho:** só aparece enquanto o teste for o único meio ativo.
- **Página "pedido recebido"** de pedido sem pagamento: o texto do topo vira "Falta só o pagamento" e a mensagem de agradecimento com o WhatsApp só aparece depois de pago.

**`class-mercadopago.php` + `class-gateway-mercadopago.php` (Checkout Pro pela API de Orders)**
- **Credenciais:** constantes `LORIE_MP_ACCESS_TOKEN` e `LORIE_MP_WEBHOOK_SECRET` no `wp-config.php` têm prioridade; sem elas, valem os campos do painel, gravados na opção `lorie_mp_credentials`. O Access Token é conferido em `GET /users/me` antes de salvar. A tela nunca devolve os valores, só os 4 últimos caracteres.
- **Abrir o checkout** (`checkout_url()`): `POST /v1/orders` com `type=online`, `processing_mode=manual`, `total_amount`, `external_reference=lorie-{id}`, `payer`, `items` (peças + frete; se os centavos não fecharem, um item único com o total) e `config`:
  - `config.payment_method.not_allowed_types`: todos os tipos da conta (`GET /v1/payment_methods`, em cache por 12 h) menos `bank_transfer` (Pix) e `credit_card`, conforme o painel. `max_installments` vem do painel.
  - `config.online`: `success_url`, `pending_url`, `failure_url` (página "pedido recebido" com `lorie_mp=ok|wait|fail`) e `auto_return=approved`.
  - Cabeçalho `X-Idempotency-Key` = pedido + tentativa + "impressão digital" (total e regras).
  - A cliente é redirecionada para `checkout_url`. O checkout aberto é reaproveitado por até 20 h; se o total ou as regras mudarem, o antigo é cancelado (`POST /v1/orders/{id}/cancel`) e outro é criado.
- **Confirmação** (`apply()`, única função que marca o pedido como pago): sempre a partir de `GET /v1/orders/{id}`. Confere `external_reference`, `total_paid_amount` e a moeda; só então chama `payment_complete()`. Uma trava por pedido (`lorie_mp_lock_{id}`) evita duas confirmações simultâneas. Valor menor que o total deixa o pedido "aguardando" com alerta; pagamento num segundo checkout do mesmo pedido gera alerta de duplicidade.
- **Quem dispara a consulta:**
  - Webhook `…/wc-api/lorie_mp/` (evento *Order*): valida `x-signature` (HMAC-SHA256 de `id:{data.id em minúsculas};request-id:{x-request-id};ts:{ts};`) quando há assinatura secreta salva; assinatura inválida responde 401. O corpo do aviso não é usado.
  - Volta da cliente à página "pedido recebido" (`template_redirect`), no máximo a cada 10 s.
  - Reconferência agendada (Action Scheduler, gancho `lorie_mp_recheck`) em 10 min, 1 h, 6 h e 24 h.
- **Reembolso:** `POST /v1/orders/{id}/refund` (corpo vazio = total) com `X-Idempotency-Key`. Se a resposta ainda não for `refunded`, grava `_lorie_refund_async = yes` e o pedido fica `refunding` até a consulta devolver `refunded`.
- **Cancelamento:** pedido cancelado na loja cancela o checkout aberto no Mercado Pago.
- **Registro técnico:** WooCommerce › Status › Logs › `lorie-mercadopago` (sem dados pessoais nem segredos).

**`class-pix.php` + `class-gateway-pix.php` (Pix direto)**
- Gera o BR Code estático do Banco Central (`payload()`): chave, nome (25) e cidade (15) sem acentos, valor do pedido, identificador `LORIE{id}` e CRC16-CCITT. O QR Code é desenhado no navegador por `assets/js/pix.js` com a `qrcode.js` do plugin.
- `process_payment`: grava o código no pedido e põe o pedido em `on-hold` (reserva o estoque e dispara o e-mail `aguardando`, que traz o copia e cola impresso por `Lorie_Pix::email()`).
- A página "pedido recebido", o pedido em Minha conta e o e-mail mostram as instruções enquanto o pedido estiver aguardando.
- **Encomendas › Aguardando Pix:** AJAX `lorie_pix_action` (`do=confirm` chama `payment_complete()`; `do=cancel` cancela e devolve o estoque). Um segundo clique encontra o pedido resolvido e não faz nada.
- `process_refund` só registra: a devolução é um Pix feito pela artesã no banco, e a janela de reembolso avisa disso.

### 6.6 `class-gateway-test.php`: pagamento fictício
- **ID:** `lorie_test`. **Título:** "Código de pagamento". Suporta `products` e `refunds`.
- No checkout, mostra o campo `lorie_paycode`. A comparação ignora maiúsculas e minúsculas e usa `hash_equals` contra `test_code`.
- `process_payment`: se o pedido já estiver pago, não paga de novo. Senão grava `_lorie_payment_label` = "Código de teste", chama `payment_complete('TESTE-{id}-{time}')`, registra no histórico e esvazia o carrinho.
- `process_refund`: devolve `true` na hora (simulação).

### 6.7 `class-refunds.php`: reembolso (especificação, seção 4)
- **AJAX** `lorie_refund` (nonce `lorie_admin`, capacidade `manage_woocommerce`). Recebe `order_id`, `reason` e `confirm`.
- **Regras:**
  - Exige confirmação explícita.
  - Recusa se já estiver em `refunding` ou `refunded`.
  - Só aceita pedido pago ou com `refund_failed`.
  - Devolve o valor restante (total menos o já reembolsado).
- **Trava atômica:** `add_option('lorie_refund_lock_{id}')`, que falha se a opção já existir. A trava expira em 120 segundos e é apagada no `finally`.
- **Fluxo:**
  1. Marca `refunding` e registra no histórico.
  2. Chama `wc_create_refund(refund_payment=true, restock_items=true)`.
  3. Em erro: `refund_failed` e mensagem de erro.
  4. Em sucesso: `refunded`, ou continua `refunding` se o pedido tiver `_lorie_refund_async = yes` (Mercado Pago ainda não confirmou; quem fecha é `Lorie_MercadoPago::apply()`). Grava `_lorie_refund_id`.

### 6.8 `class-slides.php`: slides do topo
- **CPT `lorie_slide`:** não público; editado pelo menu Lorié. Suporta título, imagem destacada e atributos de página (campo Ordem).
- **Metas:** `_lorie_eyebrow` (texto pequeno), `_lorie_btn_text`, `_lorie_btn_link`, `_lorie_align` (left, center ou right).
- `Lorie_Slides::get_slides()` devolve até 8 slides com foto, em ordem de `menu_order`.

### 6.9 `class-colors.php`: cores e tamanhos
- **Atributos globais:** `pa_cor` e `pa_tamanho` (criados por `ensure_attributes()`).
- O term meta **`lorie_hex`** dá a cor da amostra. Há um campo de cor na tela do termo. Sem hex, o padrão é `#d9cbb8`.
- `ensure_color($nome, $hex)` e `ensure_size($nome)` criam o termo ou reaproveitam o existente.

### 6.10 `class-instagram.php`
- **Opção `lorie_instagram`:** `{mode: manual|auto, posts: [{image: attachment_id, link}]}`, até 9 posts.
- **Token** na opção `lorie_instagram_token`, sem autoload, nunca exibido de volta.
- **Modo automático:** `graph.instagram.com/me/media`, com cache no transient `lorie_ig_feed` (1 hora; 10 minutos se vazio). Se falhar, cai no modo manual.
- **Cron diário** `lorie_instagram_refresh`: renova o token de longa duração (`ig_refresh_token`).

#### `class-social.php`: vender pelo Instagram
Guia de uso: `docs/10-instagram-e-meta.md`. Opção **`lorie_social`**: `{pixel_id, domain_code, links: [{label, url}]}` (até 3 links). Nada aqui é segredo: o ID do Pixel é público. Não há API de Conversões (exigiria um token).

- **Catálogo** em `/wc-api/lorie_catalogo/` (`Lorie_Social::feed_url()`), público, `X-Robots-Tag: noindex`. É RSS 2.0 com o namespace `g:` que o Gerenciador de Comércio do Meta lê como feed programado.
  - **Itens:** produtos publicados e não ocultos; produto simples = 1 item; produto variável = 1 item por variação publicada, com `item_group_id` = id do produto, `color` (`pa_cor`) e `size` (`pa_tamanho`). `g:id` é sempre o **id do WooCommerce** (produto simples ou variação).
  - **Campos:** `title`, `description` (resumo ou descrição, sem HTML), `link`, `image_link` (arquivo original em JPG/PNG, pois o site serve WebP e o Meta não aceita), até 5 `additional_image_link`, `availability`, `condition` = new, `price` / `sale_price` (`"159.90 BRL"`), `brand` (nome da loja), `product_type` (1ª categoria), `material` (`_lorie_material`).
  - **Fora do catálogo:** sem foto ou sem preço. `catalog()` devolve `items`, `skipped` (mostrado no painel) e `odd_images` (fotos fora de JPG/PNG).
  - **Cache:** transient `lorie_catalog_xml`, 15 min, apagado ao salvar produto/variação, mudar estoque ou mover para a lixeira.
- **Pixel do Meta** (`assets/js/pixel.js`, `defer`): só é enfileirado com `pixel_id` preenchido e para quem **não** tem `manage_woocommerce`. O arquivo só cria `fbq` e busca a biblioteca do Meta quando `localStorage.lorie_cookie_mkt` é `"yes"`. O endereço da biblioteca passa pelo filtro `lorie_pixel_src` (os testes apontam para um substituto local).
  - **Eventos:** `PageView` sempre; `ViewContent` na página da peça (`content_type` `product_group` + id do produto quando é variável); `AddToCart` pelo evento `lorie:added` do tema (dados vindos do filtro `lorie_added_to_cart_response`, na resposta de `wc-ajax=lorie_add`); `InitiateCheckout` no checkout com carrinho; `Purchase` na página "pedido recebido" com a chave certa, se o pedido está pago ou é Pix direto aguardando. A compra leva `eventID` `lorie-order-{id}` e uma marca em `localStorage` (`lorie_px_order_{id}`) para não repetir ao recarregar.
- **Consentimento (tema):** o filtro `lorie_marketing_cookies` (verdadeiro com Pixel configurado) troca o aviso de cookies por uma escolha: *Aceitar* / *Só os essenciais*. `main.js` grava `lorie_cookie_mkt` (`"yes"`/`"no"`) e dispara `lorie:consent`; o link "Preferências de cookies" do rodapé (`data-cookie-open`) reabre o aviso. Recusar depois de aceitar chama `fbq('consent','revoke')` e, nas páginas seguintes, nada é carregado.
- **Verificação do domínio:** `<meta name="facebook-domain-verification">` no `wp_head`. O campo aceita o código ou a linha `<meta …>` inteira.
- **Página "Links":** criada uma vez no `admin_init` (id na opção `lorie_links_page`, slug `links`) com o modelo `page-templates/link-bio.php` do tema: botões (links extras, catálogo, encomenda personalizada e WhatsApp, Quem somos) e as 6 peças mais novas; do rodapé fica só a linha final (`body.is-linkbio`).

### 6.11 `class-leads.php`: newsletter
- **Opção `lorie_newsletter`:** `{email_minusculo: {email, date, token}}`. O `token` (32 caracteres) identifica a pessoa no link de saída, sem expor o e-mail no endereço.
- **Inscrição nova** dispara `lorie_newsletter_subscribed` (e-mail `newsletter`). `unsubscribe_url()`, `email_by_token()` e `remove()` atendem o link `/?lorie_sair=TOKEN`: a página pede confirmação e só remove no clique do botão (POST), porque programas de e-mail abrem links sozinhos.
- **AJAX** `lorie_newsletter` para visitante ou logado; nonce `lorie_front`.
- **admin-post:** `lorie_newsletter_csv` (exporta CSV) e `lorie_newsletter_delete`.

### 6.12 `class-products-admin.php`: produtos
- **Lista** (`lorie-produtos`): grade com foto, filtro por categoria, busca, status, destaque, bolinhas de cor e estoque, mais Editar, Ver e Excluir (lixeira).
- **Editor** (`lorie-produto`, ou `&id=` para editar):
  - Campos: nome, descrição curta, descrição completa (editor *teeny*), fotos (galeria com arrastar para reordenar; a primeira é a principal) e cores (marcar as existentes ou criar nova com hex).
  - Também: tamanhos (marcar ou criar), visível na loja, destaque na home, aceita personalização, preço e preço promocional gerais (formato BR, ex. `1.234,50`), categoria (escolher ou criar na hora), estoque (vazio = sob encomenda) e prazo de produção.
  - **Opções da peça** (aparece quando há cor ou tamanho marcado; desenhada pelo `admin.js`): uma linha por combinação com preço, promoção, peças prontas e "Vender". Em branco, a linha usa o preço geral; estoque em branco é sob encomenda e `0` é esgotada. Acima da tabela, **Foto de cada cor**, escolhida entre as fotos da peça.
  - **Detalhes da peça** (material, medidas, cuidados) e **Envio** (peso em gramas e pacote em cm), todos opcionais.
- **Ao salvar** (`admin_post_lorie_save_product`):
  - Sem cor e sem tamanho, o produto é **simples**. Com qualquer um dos dois, é **variável**: os atributos são montados e `sync_variations()` **cria uma variação para cada combinação cor × tamanho**, atualiza as existentes e **apaga as combinações que saíram** (e as repetidas que surgem quando a peça deixa de ter cor ou tamanho).
  - Cada cor/tamanho do formulário tem um *token* (`t<id>` para termos existentes, `n<número>` para os criados na hora); a tabela (`opt[cor|tamanho][…]`) e as fotos (`color_img[cor]`) apontam para ele.
  - Linha com preço próprio usa só a sua promoção; linha sem preço herda preço e promoção gerais. "Vender" desligado grava a variação como `private` (a amostra aparece riscada no site). A foto da cor vira a imagem das variações daquela cor.
  - Sem a tabela no envio (`opt` ausente), todas as variações recebem o preço e o estoque gerais; é o caminho usado pelo conteúdo de exemplo.
  - Peso e medidas são convertidos para a unidade da loja (`wc_get_weight`, `wc_get_dimension`). Categoria nova (`new:Nome`) é criada e vai para o fim da ordem.
  - Converte simples ↔ variável quando necessário.
- `Lorie_Colors::sort_sizes()` grava a ordem dos tamanhos como numa etiqueta (Único, PP, P, M, G, GG…, depois os números); roda ao criar um tamanho e ao abrir o editor.
- O link "Editor avançado" abre o editor padrão do WooCommerce, para o que a tela simplificada não cobre (ex.: descrição própria de uma variação).

### 6.13 `class-board.php`: Encomendas
- **Colunas:** Novos (`processing`), Avaliar personalização (`lorie-review`), Em produção (`lorie-production`).
- **Lista de produção** no topo: soma das peças ainda não marcadas como feitas, agrupadas por nome + variação + personalização, com os números dos pedidos. Exclui os pedidos em avaliação.
- **Cartão do pedido:**
  - Número, idade do pedido (fica vermelho acima do prazo padrão), cliente, cidade/UF e link para o WhatsApp da cliente.
  - Itens com checkbox de "feito" (meta de item `_lorie_done`), personalização em destaque, observação da cliente, total e status financeiro.
- **Ações:**
  - Iniciar produção.
  - Aceitar e produzir.
  - Recusar e reembolsar (abre um modal com valor, meio, motivo e confirmação).
  - Pronto para envio.
  - Reembolsar.
- **AJAX:** `lorie_order_status` (com matriz de transições permitidas, ex. `processing → lorie-production|lorie-review`, `lorie-ready → lorie-shipped`) e `lorie_item_done`.

### 6.14 `class-shipping.php`: Envios
- **Colunas:** "A enviar" (`lorie-ready`) e "A caminho" (`lorie-shipped`).
- **Cartão:** endereço (de entrega, ou de cobrança se não houver), itens e ações.
  - Gerar etiqueta.
  - Código de rastreio + Marcar como enviado (grava `_lorie_tracking` em maiúsculas e dispara o e-mail).
  - Voltar para produção.
  - Marcar como entregue (`completed`).
- **Etiqueta** (`admin.js`): canvas 1181×1772 px (10×15 cm a 300 dpi), exportado em PNG.
  - **Topo:** logo circular e pedido, data e quantidade de peças.
  - **Meio:** bloco DESTINATÁRIO (nome, rua e número, complemento, bairro, cidade — UF, telefone e CEP grande).
  - **Base:** REMETENTE (de Lorié › Configurações), QR code ("Lorié pedido #N rastreio X") e a frase da marca no rodapé.
  - **Botões:** Baixar PNG ou Imprimir (janela com `@page 100mm 150mm`).

### 6.15 `class-admin.php`: menu e páginas (veja a seção 11)

### 6.16 `class-installer.php`: Assistente (veja a seção 13)

---

### 6.17 `class-emails.php`: fluxo de e-mails
Guia de uso: `docs/11-emails.md`. A lista dos e-mails, com rótulo e momento de envio, está em `Lorie_Emails::flow()`; os textos, em `build()`.

- **Substitui o WooCommerce:** os e-mails de `Lorie_Emails::REPLACED` (cliente e loja) ficam desligados por filtro, para nada chegar em dobro. Os que sobram (nota ao cliente, fatura) usam `templates/emails/email-header.php`, `email-footer.php` e `email-styles.php`, apontados pelo filtro `woocommerce_locate_template`.
- **Gatilhos:** `woocommerce_created_customer` (boas-vindas, vale para formulário e Google), `woocommerce_order_status_changed` (pedido), `woocommerce_order_partially_refunded`, `lorie_newsletter_subscribed` e o link mágico (`Lorie_Account`). Regras que não estão óbvias no código:
  - `on-hold` só avisa a cliente no Pix direto; no Mercado Pago esse status é conferência interna.
  - `lorie-ready` só gera e-mail quando o frete é retirada.
  - Loja: `loja_novo` uma vez por pedido (ao chegar em `on-hold`, `processing` ou `completed`); cancelamento só vira aviso se o pedido já tinha sido aceito, para o cancelamento automático de pedidos abandonados não encher a caixa.
- **Uma vez só:** meta `_lorie_emails_sent` no pedido (`{marca: timestamp}`). O quadro permite voltar etapas; o e-mail não se repete.
- **Lembrete de pagamento:** Action Scheduler, ação `lorie_email_reminder` (grupo `lorie`), agendada em `woocommerce_checkout_order_created`: +24 h no Pix direto, +20 min nos demais (antes do cancelamento automático de 60 min).
- **Envio:** `dispatch()` monta e manda por `WC()->mailer()->send()`, com `Reply-To` no e-mail de contato. Avisos da loja vão para `email_contact` (ou o e-mail do administrador). Remetente: opções `woocommerce_email_from_name` / `_from_address`, editadas na tela.
- **Modelo:** HTML em tabelas com estilo em cada elemento, 600 px, fundo creme, cartão branco, logo PNG do plugin. O texto de prévia usa `max-height:0`, porque o WooCommerce remove elementos com `display:none`. Fontes do site não são carregadas (programas de e-mail não aceitam); as miniaturas das peças são WebP.
- **Opção `lorie_emails`:** `{chave: yes|no}`; ausente = ligado. `link_acesso` é sempre ligado.
- **Tela** (`page()`), prévia (`admin-post.php?action=lorie_email_preview`) e teste (`lorie_email_test`, envia para quem está logado com o prefixo `[Teste]`), todos com `manage_woocommerce` e nonce. A prévia usa um pedido montado só na memória (`sample_order()`).

## 7. Tema `lorie`

### 7.1 `inc/setup.php`
- **Supports:** title-tag, post-thumbnails, html5, custom-logo, responsive-embeds e woocommerce (miniatura de 600 px, imagem principal de 1100 px).
- **Miniaturas forçadas em 4:5:** 600×750 e galeria 200×250. Tamanhos extras: `lorie-hero` (2400×1400) e `lorie-portrait` (900×1125, recortado).
- **Menus:** `primary`, `footer_shop`, `footer_help`.
- **Scripts** (todos com `defer`; detalhes em `inc/performance.php`): `main.js` em todas as páginas; Swiper só na página inicial e na do produto; `wc-add-to-cart-variation` só na página do produto. Na compra rápida, o `main.js` baixa o Swiper e o script de variações na hora (`LORIE.lazy`).
- **Versão dos arquivos:** `lorie_asset()` usa o `.min` quando existe e a data de modificação como versão.
- **`window.LORIE`** (localize): `ajax`, `wcAjax` (com `%%endpoint%%`), `nonce` (`lorie_front`), `cartUrl`, `checkout`, `freeMin`, `loggedIn` e os textos `i18n`.
- **Cabeçalho da página:**
  - Preload das 2 fontes variáveis principais e `theme-color`.
  - Meta description e Open Graph próprios, desligados se o Yoast ou o Rank Math estiverem ativos.
  - Favicon de reserva: o monograma.
- **Helpers:**
  - `lorie_mod($chave)`: theme mod com padrão.
  - `lorie_opt()`: configuração do plugin com fallback.
  - `lorie_wa()`, `lorie_img()`, `lorie_image($id)`: imagem com placeholder do monograma.
  - `lorie_menu()`: menu com fallback Início/Catálogo/Quem somos.
  - `lorie_product_categories()`: categorias de topo em ordem, sem a "Outros".

### 7.2 `inc/woocommerce.php`
- Tira os CSS `woocommerce-general` e `woocommerce-layout` (mantém o `smallscreen`), os wrappers, a sidebar e o breadcrumb padrão. Abre e fecha o próprio `<main>`.
- **Textos:** "Comprar", "Adicionar ao carrinho", "Confirmar pedido", "Você também vai amar". 16 produtos por página. "Continuar comprando" e "voltar para a loja" levam ao Catálogo.
- **Carrinho:** botão "Continuar comprando" nas ações. "Finalizar compra" e "Continuar comprando" ficam nos totais, com selos de confiança. Barra de frete grátis (`lorie_free_shipping_bar()`) no carrinho e no checkout.
- **Selos** (`lorie_product_badges`): Esgotado, −X% / Oferta, Novo (menos de 30 dias) e Últimas unidades (estoque ≤ 2).
- **`lorie_product_card($produto, $tag, $classe)`:** card único usado em todo lugar.
  - Mostra: foto e segunda foto ao passar o mouse, selos, coração de favorito e botão rápido sobre a foto.
  - Abaixo da foto: categoria, nome, preço, bolinhas de cor e botão **Comprar**. Em produto simples, `data-add` adiciona direto; em variável, `data-quick` abre a compra rápida.
- **Amostras** (filtro `woocommerce_dropdown_variation_attribute_options_html`): o `<select>` original fica escondido e ganha botões `.sw`. Para `pa_cor`, círculos com `--c: hex`; para os demais, botões de texto.
- `lorie_production_days($produto)` e os nomes do menu "Minha conta" (Início, Meus pedidos, Endereço, Meus dados, Sair).

### 7.3 `inc/ajax.php`: endpoints `wc-ajax`
| Endpoint | Entrada | Saída |
|---|---|---|
| `lorie_cart` | nada | `{html, count}` do carrinho lateral |
| `lorie_add` | `product_id`, `variation_id`, `quantity`, `attribute_*`, `lorie_personalizacao` | `{html, count, message}`. Para produto variável sem variação, procura a combinação com `find_matching_product_variation`. Roda as validações do WooCommerce. |
| `lorie_qty` | `key`, `qty` (0 remove) | `{html, count}` |
| `lorie_quick` | `id` (GET) | `{html}` de `template-parts/quick-view.php` |
| `lorie_search` | `q` (GET, ≥ 2 caracteres) | `{items:[{name,url,price,img}], all}`, até 6 |
| `lorie_wishlist` | `ids` (GET, separados por vírgula, máx. 60) | `{html}` com a grade de cards |

### 7.4 `assets/js/main.js` (jQuery + vanilla)
- **Utilidades:** `wcPost`, `wpPost`, `toast`, `store` (localStorage com try/catch).
- **Utilidades de carga:** `loadScript`/`loadStyle`, `needSwiper()` e `needVariations()` (baixam sob demanda); `wpPost` refaz o envio com um nonce novo (`wc-ajax=lorie_nonce`) quando a página veio do cache com o nonce vencido.
- **Rolagem e cabeçalho:** rolagem nativa, `lockScroll` e cabeçalho que fica sólido depois de 40 px e se esconde ao rolar para baixo (uma atualização por quadro).
- **Menu mobile:** abre com animação circular.
- **Slider principal:** efeito fade de 1,3 s, autoplay de 6,5 s, contador 01/04, barra de progresso, setas, Ken Burns e parallax em CSS. As fotos dos slides 2 em diante só são baixadas depois do `load`.
- **Carrosséis:** de 1,25 a 4 slides visíveis, conforme a largura.
- **Galeria do produto:** miniaturas e zoom em tela cheia. Ao escolher uma cor que tem foto própria (`lorie_img` nos dados da variação), a galeria vai até essa foto, na página da peça e na compra rápida; sem foto própria, nada muda.
- **Prazo por opção:** a linha "Pronta entrega / Produção em até N dias" acompanha a opção escolhida (`lorie_ready`).
- **Animações:** `[data-reveal]` e cards abaixo da primeira tela entram com `IntersectionObserver` + classe `.rv` (CSS). O que já está visível ao abrir nunca é escondido.
- **Catálogo:** os chips rolam até a seção e acendem conforme a seção visível (*scrollspy*).
- **Carrinho lateral:** abrir e fechar, Esc, +/− com atraso de 380 ms e remoção animada.
- **Adicionar ao carrinho:**
  - Intercepta o `submit` de `form.cart`. **Remove `add-to-cart` do FormData** para evitar item duplicado; veja a seção 17.
  - Um listener em fase de captura troca o `alert()` do WooCommerce ("escolha as opções") por toast + animação de "tremida" nas amostras.
- **Compra rápida:** modal que inicializa `wc_variation_form`, as amostras, a personalização e os botões +/− da quantidade.
- **Favoritos:** localStorage `lorie_wishlist`, contador no cabeçalho e página `/favoritos/`.
- **Busca:** camada com busca instantânea (atraso de 260 ms).
- **Formulários:**
  - Newsletter.
  - Máscaras de CPF, CEP e telefone.
  - **ViaCEP:** preenche `street/district/city/state` ou `billing_*`/`shipping_*` e foca no campo Número.
  - Abas de entrar/cadastro; envio por AJAX com erros por campo.
- **Avisos:** de cookies (`lorie_cookie_ok`); WhatsApp flutuante que aparece depois de 240 px na home.

### 7.5 `assets/css/main.css`: design system
- **Tokens em `:root`:**
  - Cores: `--cream #FBF6EF`, `--linen #F4ECE1`, `--sand #E9DCCB`, `--white #FFFDF9`, `--gold #B88A3E`, `--gold-2 #D4AE6A`, `--gold-dark #8E6527`, `--gold-soft #F3E7D2`, `--cocoa #3A2A21`, `--ink #2B201A`, `--muted #7A6A5E`, `--blush #EBD5CA`, `--sage #A7B09A`, `--wa #1FA855`.
  - Raios: `--radius 18px` e `--radius-lg 28px`.
  - Outros: sombras sm/padrão/lg, `--ease cubic-bezier(.22,.8,.24,1)`, `--header-h 78px` (66 px no mobile) e `--gutter clamp(16px,4vw,48px)`.
- **Regra global importante:** `[hidden] { display: none !important; }`. Veja a seção 17.
- **Cabeçalho na home (`.has-hero`):** transparente sobre o slider, com o logo claro. A home sobe por baixo do cabeçalho com margem negativa.
- **Pontos de quebra:** 1180, 980 (menu mobile) e 720 px (2 colunas de produto; carrinho em cartões).
- Com o usuário logado, a barra de admin do WordPress desloca o cabeçalho fixo em 32 px (46 px no mobile).

### 7.6 Templates
- **`front-page.php`**, nesta ordem:
  1. Slider (ou um estado vazio com botão "Adicionar fotos ao slider" para o admin).
  2. Faixa animada.
  3. Categorias (cards em arco).
  4. Novidades (10 mais recentes, em carrossel).
  5. História (foto em arco + selo girando).
  6. Mais amados (destaques; se houver menos de 4, os mais vendidos).
  7. Encomendas personalizadas (faixa escura, 4 passos e WhatsApp).
  8. Benefícios.
  9. Instagram (6).
- **Rodapé (todas as páginas):** newsletter, rodapé com 4 colunas (marca, Loja, Ajuda, Atendimento + chips de pagamento ou "Loja em fase de testes") e dados legais, se preenchidos.
- **`woocommerce/archive-product.php`:**
  - **Catálogo principal** (`is_shop` sem busca, ordenação ou página): uma seção por categoria, com até 8 peças e "Ver todas as N".
  - **Categoria, busca ou ordenação:** grade padrão com contagem, ordenação e paginação.
  - Chips de categoria fixos no topo nos dois casos.
- **`content-single-product.php`:**
  - **Esquerda:** galeria fixa com setas e miniaturas.
  - **Direita:** categoria, título, preço, descrição curta, formulário (amostras + personalização + quantidade + botão), "Tirar dúvida pelo WhatsApp" e selos (feito à mão; pronta entrega ou prazo de produção; envio rastreado).
  - **Abaixo:** acordeões (Descrição, Detalhes da peça, Prazo/envio/trocas, Avaliações) e Relacionados.
  - **Campos em branco não deixam vão:** sem descrição curta, descrição, detalhes ou cores/tamanhos, o bloco correspondente não é impresso, e a primeira seção que existir abre sozinha. Com uma foto só não há miniaturas; sem foto, entra o monograma num quadro menor (`.pdp--nophoto`). O bloco de preço/estoque da opção some quando está vazio.
  - "Detalhes da peça" junta material, medidas e cuidados (`lorie_product_details()`) às cores e aos tamanhos. Peso e medidas do pacote não aparecem no site.
  - Peça com preços diferentes entre as opções mostra "A partir de R$ X"; o selo de desconto usa o maior desconto entre elas.
- **`myaccount/form-login.php`:** coluna escura com o logo e as vantagens, mais `Lorie_Account::shortcode_auth()`.
- **`page.php`:** faixa de título (mostra "Pedido recebido" na página de obrigado), conteúdo em `.wc-page` para carrinho, checkout e conta, ou `.prose` para as demais.
- **`quem-somos.php`:**
  - **Perfil:** foto em arco à esquerda com selo, e ao lado texto pequeno, nome grande, função, frase, 3 números e botões WhatsApp/Instagram.
  - **Abaixo:** **caixa "Minha história"** (texto do Personalizador + conteúdo opcional do editor da página) e assinatura.
  - **Fim:** benefícios e chamada para o catálogo.
- **`favoritos.php`:** grade carregada por JS e estado vazio. **`404.php`:** "Ops, perdemos o fio da meada".

---

## 8. Fluxos de ponta a ponta

### 8.1 Compra
1. A cliente escolhe a peça: card → Comprar (simples) ou compra rápida, ou a página do produto → amostras de cor/tamanho → personalização opcional → Adicionar.
2. `wc-ajax=lorie_add` → o carrinho lateral abre com a barra de frete grátis.
3. Finalizar compra → `gate_checkout`: sem login, vai para Minha conta (`redirect_to=checkout`); com perfil incompleto, vai para `completar-cadastro`.
4. Cadastro (ou Google ou link mágico) → volta ao checkout com os dados preenchidos (CPF, telefone e endereço vêm do usuário).
5. Frete (fixo R$ 25, grátis acima de R$ 300 ou retirada) → termos → método "Código de pagamento" → **COMPREAQUI** → Confirmar pedido.
6. `payment_complete` → `_lorie_pay_status=approved` → status `processing`, ou `lorie-review` se houver personalização. O estoque é baixado.
7. Página "Pedido recebido": agradecimento, aviso de personalização, botão do WhatsApp e linha do tempo.

### 8.2 Atendimento (artesã)
`processing` ─Iniciar produção→ `lorie-production` ─Pronto→ `lorie-ready` ─(etiqueta + rastreio) Enviado→ `lorie-shipped` ─Entregue→ `completed`.

O caminho da personalização é `lorie-review` ─Aceitar→ `lorie-production`, ou ─Recusar e reembolsar→ `refunded`. Cada passo vai para `_lorie_history` e para as notas do pedido.

### 8.3 Reembolso
Modal (número, valor, meio, motivo e confirmação obrigatória) → `lorie_refund` → trava → `refunding` → `wc_create_refund` → `refunded` (ou `refund_failed`, que deixa tentar de novo). O botão fica desabilitado durante o processamento, contra clique duplo.

### 8.4 Entrar sem senha
- **Link mágico:** e-mail → `lorie_magic_link` → e-mail com botão → `/?lorie_magic=…&u=…` → login. O link vale uma vez, por 20 minutos.
- **Google:** botão → `/wp-json/lorie/v1/google/start` → Google → `/callback` → login (completa o cadastro na primeira vez).

---

## 9. Modelo de dados

### 9.1 Opções (`wp_options`)
| Opção | Conteúdo |
|---|---|
| `lorie_settings` | Configurações da loja (seção 6.1) |
| `lorie_payment_settings` | Pagamentos (seção 6.5) |
| `lorie_payment_log` | Histórico das alterações de pagamento (sem autoload) |
| `lorie_mp_credentials` | Access Token, assinatura secreta e nome da conta do Mercado Pago (quando não estão no `wp-config.php`) |
| `lorie_google_client_id` / `lorie_google_client_secret` | Credenciais Google (o segredo fica sem autoload) |
| `lorie_instagram` / `lorie_instagram_token` | Feed / token |
| `lorie_social` / `lorie_links_page` | Pixel do Meta, verificação do domínio e links extras / id da página "Links" |
| `lorie_newsletter` | Inscritos |
| `lorie_setup_done` | Data da última execução do assistente |
| `lorie_shipping_done` | Zona de frete já criada |
| `lorie_demo_images` | Mapa arquivo demo → id do anexo, para não importar duas vezes |
| `lorie_flush_rewrite` | Pedido de flush de regras |
| `lorie_refund_lock_{id}` | Trava temporária de reembolso |
| `woocommerce_lorie_test_settings` | Configurações do gateway de teste |

### 9.2 Transients
`lorie_ml_{md5 email}` (limite do link mágico), `lorie_gstate_{state}` (OAuth), `lorie_ig_feed`, `lorie_setup_log`.

### 9.3 Metadados
| Onde | Chave | Conteúdo |
|---|---|---|
| Pedido | `_lorie_pay_status` | Status financeiro |
| Pedido | `_lorie_history` | `[{t, user, msg}]` |
| Pedido | `_lorie_tracking` | Código de rastreio |
| Pedido | `_lorie_payment_label` | Como foi pago: "Pix", "Cartão de crédito em 3x", "Pix direto", "Código de teste" |
| Pedido | `_lorie_mp_order_id`, `_lorie_mp_orders`, `_lorie_mp_state`, `_lorie_mp_payments` | Order do Mercado Pago em uso, anteriores, último estado e transações |
| Pedido | `_lorie_pix_code`, `_lorie_pix_key`, `_lorie_pix_name` | Copia e cola, chave e recebedor do Pix direto |
| Pedido | `_lorie_refund_id` / `_lorie_refund_async` | Reembolso |
| Pedido | `_billing_cpf`, `_billing_number`, `_billing_neighborhood`, `_shipping_number`, `_shipping_neighborhood` | Campos BR (gravados pelo checkout) |
| Item do pedido | `Personalização` (visível) | Texto da cliente |
| Item do pedido | `_lorie_done` | Peça feita (Encomendas) |
| Produto | `_lorie_production_days` | Prazo próprio |
| Produto | `_lorie_allow_custom` | yes / no |
| Produto | `_lorie_material`, `_lorie_measures`, `_lorie_care` | Detalhes opcionais mostrados na página da peça |
| Produto variável | `_lorie_base_price`, `_lorie_base_sale` | Preço e promoção gerais (as opções em branco usam estes) |
| Termo `pa_tamanho` | `order` | Ordem de etiqueta, gravada por `Lorie_Colors::sort_sizes()` |
| Produto / anexo | `_lorie_demo` | Criado pelo conteúdo de exemplo |
| Usuário | `billing_*` e `shipping_*`, incluindo `billing_cpf` (só dígitos), `billing_number`, `billing_neighborhood` | Perfil |
| Usuário | `lorie_google_sub` | Vínculo com o Google |
| Usuário | `_lorie_magic` | `{hash, expires}` |
| Usuário | `lorie_privacy_consent` | Data do consentimento |
| Termo `pa_cor` | `lorie_hex` | Cor da amostra |
| Termo `product_cat` | `thumbnail_id`, `order` | Foto e ordem da categoria |
| Slide | `_lorie_eyebrow`, `_lorie_btn_text`, `_lorie_btn_link`, `_lorie_align` | Conteúdo do slide |

### 9.4 Navegador (localStorage)
`lorie_wishlist` (ids dos favoritos), `lorie_cookie_ok`.

---

## 10. Endpoints e URLs especiais

| Tipo | Nome | Quem pode | Nonce |
|---|---|---|---|
| wc-ajax | `lorie_cart`, `lorie_add`, `lorie_qty`, `lorie_quick`, `lorie_search`, `lorie_wishlist`, `lorie_nonce` | Público | — (o carrinho é da sessão) |
| admin-ajax | `lorie_register`, `lorie_magic_link`, `lorie_newsletter` | Público | `lorie_front` |
| admin-ajax | `lorie_complete_profile` | Logado | `lorie_front` |
| admin-ajax | `lorie_order_status`, `lorie_item_done`, `lorie_refund` | `manage_woocommerce` | `lorie_admin` |
| admin-post | `lorie_save_settings`, `lorie_save_payments`, `lorie_save_instagram`, `lorie_save_social`, `lorie_save_product`, `lorie_trash_product`, `lorie_newsletter_csv`, `lorie_newsletter_delete` | `manage_woocommerce` / `edit_products` | sim |
| admin-post | `lorie_setup` | `manage_options` | sim |
| REST | `GET /wp-json/lorie/v1/google/start`, `/google/callback` | Público | `state` OAuth |
| Query | `/?lorie_magic=TOKEN&u=ID&r=URL` | Público | token de uso único |
| Query | `?lorie_err=google_off\|google_fail\|link_expired` | — | mensagens no login |
| Endpoint de conta | `/minha-conta/completar-cadastro/` | Logado | — |
| WP-CLI | `wp lorie setup [--demo]` | Terminal | — |

**Páginas criadas pelo assistente** (slug): `inicio` (página inicial), `catalogo` (loja do WooCommerce), `quem-somos`, `carrinho`, `finalizar-compra`, `minha-conta`, `favoritos`, `trocas-e-devolucoes` (página de termos), `politica-de-privacidade`.

**Bases de link:** produto `/produto/…`, categoria `/categoria/…`. Links permanentes: `/%postname%/`.

---

## 11. Painel da artesã (admin)

Menu de topo **Lorié** (ícone de coração, posição 2). O contador mostra os pedidos ativos. A barra de admin tem o atalho **♥ Painel Lorié**, com Encomendas, Envios e Novo produto.

| Submenu | Slug | Capacidade | O que tem |
|---|---|---|---|
| Painel | `lorie` | manage_woocommerce | Vendas do mês, encomendas ativas, prontas para enviar, ticket médio, gráfico SVG de 14 dias, atalhos, últimos 8 pedidos (status + pagamento), estoque baixo (≤ 2) |
| Encomendas | `lorie-encomendas` | idem | Seção 6.13 |
| Envios | `lorie-envios` | idem | Seção 6.14 |
| Produtos / Novo produto | `lorie-produtos` / `lorie-produto` | idem | Seção 6.12 |
| Slides do topo | `edit.php?post_type=lorie_slide` | idem | CPT |
| Instagram | `lorie-instagram` | idem | Vender pelo Instagram (endereço do catálogo e itens de fora, verificação do domínio, ID do Pixel, link da bio e links extras) e fotos da página inicial (modo, token, 9 espaços com foto + link) |
| E-mails | `lorie-emails` | idem | Cada e-mail do fluxo com liga/desliga, "Ver como fica" e "Enviar teste"; nome e e-mail do remetente (seção 6.17) |
| Pagamentos | `lorie-pagamentos` | idem | Meios ativos hoje, Mercado Pago (conexão, Pix, cartão, parcelas, endereço dos avisos), Pix direto (chave e recebedor), pagamento de teste, histórico |
| Newsletter | `lorie-newsletter` | idem | Lista, remover, baixar CSV |
| Configurações | `lorie-config` | idem | Loja, remetente, Google (mostra a URI de callback); alerta se o WhatsApp ainda for o provisório |
| Textos e fotos do site | `customize.php?autofocus[panel]=lorie_panel` | edit_theme_options | Personalizador |
| Assistente | `lorie-assistente` | manage_options | Seção 13 |

**Visual do painel (`admin.css`):** fundo creme, cartões brancos, barra superior própria com abas (Painel, Encomendas, Envios, Produtos, Pagamentos, Configurações, Ver loja ↗), mesmas fontes da loja, *toasts* e modais com `<dialog>`.

**Avisos globais do plugin:**
- Tema Lorié não ativo: botão "Ativar o tema Lorié", ou "Enviar o tema" se ele não estiver instalado.
- Assistente ainda não executado.

**Conta da artesã:** recomenda-se o perfil **Gerente de loja** (`shop_manager`).

---

## 12. Textos e fotos editáveis (Personalizador)

Painel **"Lorié — textos e fotos"**. Os padrões ficam em `lorie_mod_defaults()` (`inc/customizer.php`). O transporte é *refresh* (pré-visualização recarrega).

| Seção | Chaves (theme mods) |
|---|---|
| Barra de aviso | `lorie_announce_on`, `lorie_announce` |
| Página inicial | `lorie_marquee` (1 frase por linha), `lorie_cats_eyebrow/title`, `lorie_new_eyebrow/title`, `lorie_featured_eyebrow/title`, `lorie_benefits` (`ícone\|título\|texto` por linha; ícones: hand, truck, shield, pencil, refresh, gift, yarn, clock, sparkle), `lorie_insta_eyebrow/title`, `lorie_news_title/text` |
| Página inicial — história | `lorie_story_image` (anexo), `lorie_story_eyebrow/title/text/btn` |
| Página inicial — encomendas | `lorie_custom_eyebrow/title/text`, `lorie_custom_steps` (`título\|texto` por linha) |
| Quem somos | `lorie_about_photo`, `lorie_about_eyebrow`, `lorie_about_name` (padrão "Lorié"), `lorie_about_role`, `lorie_about_quote`, `lorie_about_stats` (`valor\|legenda`), `lorie_about_story` (parágrafos separados por linha em branco; o padrão é um texto de exemplo marcado "[Escreva aqui a sua história…]") |
| Rodapé | `lorie_footer_text`, `lorie_legal` (CNPJ/CPF e endereço, exigidos pelo Decreto 7.962/2013) |

`lorie_lines($chave, $partes)` lê esses campos de várias linhas. O WhatsApp, o Instagram e o remetente **não** ficam no Personalizador: estão em Lorié › Configurações.

---

## 13. Assistente de configuração e conteúdo de exemplo

`Lorie_Installer::run($demo)`. Pode rodar quantas vezes quiser, porque cada etapa verifica se já existe.

1. **Ativa o tema Lorié**, se estiver instalado (`switch_theme`). Se não estiver, avisa.
2. **Opções:**
   - Moeda e mercado: BRL, `left_space`, milhar `.`, decimal `,`, apenas Brasil, entrega no endereço de cobrança.
   - Checkout: sem compra como convidado e sem cadastro no checkout ou no "Minha conta" padrão; telefone obrigatório, empresa escondida, complemento opcional.
   - Loja: sem impostos, cupons ligados, **coming soon desligado**, estoque ligado, retenção de estoque de 60 minutos, avaliações só de quem comprou, cores dos e-mails da marca.
   - WordPress: fuso America/Sao_Paulo, data d/m/Y, links `/%postname%/`, bases `produto`/`categoria`.
3. **Categorias:** Bolsas, Saias, Blusinhas, Chapéus e Acessórios, com descrição, ordem e foto. A categoria padrão vira "Outros".
4. **Atributos:** cores Caramelo `#C48C52`, Cru `#EFE4D2`, Terracota `#BE6E5A`, Rosé `#D6AAA0`, Grafite `#3C3A3E`, Sálvia `#96A080`, Palha `#DCBE8C` e Café `#78523A`; tamanhos PP, P, M, G, GG e Único.
5. **Páginas** (seção 10), com shortcodes clássicos e as opções de página do WooCommerce e da privacidade apontadas para elas.
6. **Limpeza:** manda para a lixeira as páginas automáticas duplicadas (`cart`, `checkout`, `my-account`, `shop`, `sample-page`, `refund_returns`, `privacy-policy`) que não forem as escolhidas, e o post "Hello World".
7. **Frete:** zona Brasil com "Envio pelos Correios" a R$ 25, "Frete grátis" acima de `free_shipping_min` e "Retirar com a artesã (combinar pelo WhatsApp)".
8. **Gateways:** liga o `lorie_test` e desliga BACS, cheque e pagamento na entrega.
9. **Menus:** Principal (Início, Catálogo, Bolsas, Roupas → Blusinhas, Quem somos), Rodapé — Loja (categorias) e Rodapé — Ajuda (Minha conta, Favoritos, Trocas, Privacidade).
10. **Exemplo** (opcional):
    - **10 peças:**

      | Peça | Preço | Observação |
      |---|---|---|
      | Bolsa Aurora | R$ 189,90 | 3 cores |
      | Bolsa Mar de Trigo | R$ 219,90 | — |
      | Mini bolsa Florescer | R$ 129,90 → 109,90 | estoque 3 |
      | Saia Brisa | R$ 159,90 | 2 cores × P/M/G |
      | Cropped Lírio | R$ 139,90 | 2 cores × PP–G |
      | Blusa Terracota | R$ 149,90 → 129,90 | — |
      | Chapéu Sol de Outono | R$ 119,90 | — |
      | Bucket Café | R$ 99,90 | — |
      | Scrunchie Nuvem | R$ 24,90 | — |
      | Tiara Trança | R$ 39,90 | — |

    - 4 slides, 6 fotos do Instagram e a foto de "história" e "Quem somos" (`sobre.jpg`).
    - As imagens são **texturas de tricô geradas por computador**: servem como espaço reservado, não são fotos reais.
11. **Idioma pt_BR:** baixa as traduções do WordPress, do WooCommerce e dos temas, se houver internet.

---

## 14. Identidade visual

- **Logo** original: `C:\Projetos\Site Lorie\Lorie_adesivo_redondo_5x5cm_producao.pdf` (adesivo redondo de 5×5 cm).
  - Desenho: monograma "LS" + "LORIÉ" + a frase "De uma geração para outra" + um coração, em dourado.
  - O PNG do PDF trazia um **fundo quadriculado embutido**. Ele foi removido por limiar de saturação e convertido em transparência.
- **Versões em `assets/img`:**
  - `logo-circle` (selo completo, usado na etiqueta e nos selos que giram).
  - `logo-stack` (sem o círculo) e `logo-wordmark` (só "LORIÉ", no cabeçalho).
  - `logo-monogram` (favicon e painel) e `logo-tagline`.
  - Versões `-light` (creme) para fundo escuro: cabeçalho sobre o slider e rodapé.
- **Clima:** moderno, fluido e aconchegante; creme, linho, dourado e cacau. Títulos serifados grandes, texto em sans geométrica, cantos arredondados e formas em arco (fotos de categorias, história e Quem somos).

---

## 15. Segurança, segredos e LGPD

- **Nunca no Git:**
  - `wp-config.php` (banco + salts).
  - `.env`, uploads e `*.sql`.
  - Segredo do Google, token do Instagram e credenciais do Mercado Pago (no banco, pelo painel, ou no `wp-config`: `LORIE_MP_ACCESS_TOKEN` e `LORIE_MP_WEBHOOK_SECRET`).
- **Campos de segredo** no painel nunca mostram o valor salvo: aparecem `••••`, e salvar com `••••` não sobrescreve.
- **Todos os formulários e AJAX** usam nonce + verificação de capacidade. As entradas são sanitizadas (`sanitize_*`, `wc_clean`, `absint`) e as saídas escapadas (`esc_*`, `wp_kses_post`).
- **Redirecionamentos:** `wp_validate_redirect`/`wp_safe_redirect`. A única exceção é o redirecionamento ao Google, que é intencional.
- **Link mágico:** o token só fica salvo em forma de hash, vale 20 minutos, é de uso único, tem limite de envio e a resposta não revela se o e-mail existe.
- **OAuth:** `state` de uso único e validação do `aud`, do `iss` e do `email_verified`.
- **Pagamento de teste:** `hash_equals` na comparação do código e pedido idempotente.
- **Mercado Pago:** nenhum dado de cartão passa pelo site; o Access Token só é usado no servidor; o pedido só é pago após consulta à API; webhook com assinatura conferida por `hash_equals`.
- **LGPD:**
  - Consentimento registrado no cadastro.
  - Política de privacidade e página de trocas criadas com textos-base marcados "[Revise este texto]" (incluem o direito de arrependimento de 7 dias do art. 49 do CDC).
  - Aviso de cookies essenciais.
  - Exclusão de dados pelas ferramentas nativas do WordPress.

---

## 16. Testes realizados e como testar

**Ambiente de teste usado no desenvolvimento** (sem MySQL nem Docker disponíveis):
- WordPress 6.8.3 via `git clone` do espelho oficial no GitHub, WooCommerce 10.2.2 (zip de release do GitHub) e o plugin oficial **SQLite Database Integration** v2.2.3 como banco.
- WP-CLI 2.12, servidor `php -S` com roteador para links bonitos.
- **Playwright + Chromium** para navegar, clicar e tirar prints no desktop (1440 px) e no mobile (390 px).

**Fluxos testados com sucesso:**
- **Instalação limpa:** WordPress novo + WooCommerce + upload dos dois zips + Assistente pela interface. O cenário "tema não ativado" também, com ativação automática e limpeza das páginas.
- **Compra completa:**
  1. Amostras de cor.
  2. Personalização.
  3. Carrinho lateral (sem duplicar).
  4. Compra rápida de produto variável.
  5. Página do carrinho.
  6. Bloqueio do checkout.
  7. Cadastro com CPF válido.
  8. Volta ao checkout com dados preenchidos.
  9. Código errado recusado.
  10. COMPREAQUI aprovado.
  11. Página de obrigado com linha do tempo e "Cor: Terracota" no item.
- **Painel:**
  - Encomendas: aceitar a personalização, marcar a peça como feita e passar para pronto.
  - Envios: gerar a etiqueta PNG, rastreio e marcar como enviado.
  - Reembolso: valor, histórico e status `refunded`.
- **Novo produto:** "1.234,50" vira 1234.50; uma cor nova é criada; 4 variações saem certas com estoque 2.
- **Link mágico:** o primeiro uso entra; o segundo é recusado.
- **Personalizador:** carrega sem erros. Nenhuma página com rolagem horizontal no mobile e nenhum aviso de PHP vindo do código Lorié.

**Na versão 1.1.0 e seguintes** (site do Local, WordPress 7.2 e WooCommerce 11.2.1, navegador em 1024 px e 375 px): página inicial, catálogo, compra rápida de produto variável (com download sob demanda do Swiper e do script de variações), página do produto, adicionar ao carrinho, carrinho lateral, página do carrinho e newsletter com nonce vencido. Sem erros no console. Não foram testados nesta versão: checkout completo, painel da artesã e Personalizador.

**Editor de produto com opções** (mesmo ambiente): gravação pela função da tela (`Lorie_Products_Admin::save()` via WP-CLI) de uma peça com 3 cores × 3 tamanhos, conferindo preço, promoção, estoque, "Vender", foto por cor, cor e categoria criadas na hora, peso e medidas; reabertura da tela com os mesmos valores; regravação sem a tabela e sem tamanhos (3 variações, nenhuma sobrando); peça antiga abrindo com as linhas em branco. A tela foi conferida numa cópia estática (tabela, fotos por cor, preencher todas, nova cor/categoria). No site: troca de foto por cor, preço e disponibilidade por opção, opção desligada, adicionar ao carrinho com o preço da opção, compra rápida, peça sem foto e sem textos, em 1280 px e 375 px. Não testado: a tela dentro do painel com login (envio de fotos pela biblioteca de mídia).

**Pagamentos** (mesmo ambiente): `scripts/testar-pagamentos.php` roda 69 verificações pelo WP-CLI com um Mercado Pago simulado dentro do teste (nenhuma chamada sai para a internet): código do Pix e CRC contra o exemplo do Banco Central, regras da tela de Pagamentos, pedido de Pix direto do checkout à confirmação e ao cancelamento, corpo do checkout do Mercado Pago, assinatura do webhook, valor divergente, aviso repetido, reembolso recusado, assíncrono e imediato, cancelamento. No navegador (1280 px e 375 px): página do pedido com o quadro do Pix, pedido do Mercado Pago sem pagamento, "Pagar pedido", telas Pagamentos e Encomendas. O endereço do webhook respondeu 401 a uma assinatura falsa. **Não foi testado:** o Mercado Pago de verdade (depende das credenciais da conta), a leitura do QR Code por um app de banco e as telas dentro do painel com login.

**E-mails** (mesmo ambiente): `scripts/testar-emails.php` roda 50 verificações pelo WP-CLI, capturando cada e-mail antes de sair: modelos da marca, e-mails do WooCommerce desligados, cadastro, link de acesso, lista de novidades e saída por código, pedido com Pix direto até a entrega, retirada, lembrete, recusa, cancelamento, reembolso parcial e total, avisos da loja, envio único, liga/desliga e teste pelo painel. No navegador: prévia dos 15 e-mails e a tela E-mails (cópias estáticas) em 1280 px e 375 px, sem apontamentos do medidor de alinhamento. Não foi testado: entrega real numa caixa de entrada (Gmail, Outlook, celular), que depende do SMTP da hospedagem.

**Como testar de novo:** seguir `docs/01`, fazer uma compra com COMPREAQUI, percorrer `docs/06` (rotina da artesã) e rodar `bash scripts/wp-local.sh eval-file "$(pwd -W)/scripts/testar-pagamentos.php"`.

---

## 17. Problemas conhecidos e lições aprendidas

| Situação | Causa | Solução aplicada |
|---|---|---|
| Site com o visual padrão e menu com Cart/Checkout/Sample Page | Tema Lorié não ativado no passo 5; o tema padrão (Twenty Twenty-Five) lista todas as páginas | O assistente ativa o tema; aviso vermelho no admin; limpeza das páginas duplicadas; `docs/01` atualizado |
| Modal invisível bloqueando cliques | CSS com `display:grid/flex` vence o atributo `hidden` | Regra global `[hidden]{display:none!important}` |
| Item adicionado duas vezes | O FormData levava `add-to-cart` e o `WC_Form_Handler` adicionava sozinho no wc-ajax, além do nosso `add_to_cart` | `fd.delete('add-to-cart')` no JS |
| Cadastro voltava para "Minha conta" em vez do checkout | `esc_url_raw('checkout')` virava `http://checkout` | Comparar o texto cru antes de escapar |
| Peças de exemplo não eram recriadas | `get_page_by_path(…, 'product')` também procura **anexos** com o mesmo slug | Usar `get_posts(post_type, name)` |
| Imagem da compra rápida não aparecia | `.swiper` tem `margin:auto` e, como item de grid, encolhe a 0 | `.qv__media{width:100%;margin:0}` |
| Rótulos do endereço em inglês no checkout | O JS de localização reaplica os rótulos do "locale" | Usar `woocommerce_default_address_fields` |
| `wc_get_orders(['limit'=>-1])` vazio | Específico do SQLite (ambiente de teste) | Usar `'limit' => 500` |
| Bibliotecas do visual fora do Git | O `.gitignore` tinha `vendor/`, que bloqueava `assets/vendor` | Corrigido em 23/12/2026: `/vendor/` só na raiz e arquivos restaurados a partir dos zips (conteúdo idêntico) |
| Textos do WooCommerce em inglês no teste | O ambiente de teste não tinha internet para baixar as traduções | No Local, o assistente baixa o pt_BR |
| Erro do Live Link "not authorized to access createTunnelRequest" | Provavelmente sessão da conta do Local expirada | Sair e entrar na conta, atualizar o Local, Router Mode = Site Domains (não confirmado) |
| Releases do GitHub | A sessão de desenvolvimento não tinha permissão para criar Releases | Zips versionados em `instalar/` |
| Carrinho com a tabela por baixo do resumo (telas de 980 a 1180 px) | A tabela não cabia ao lado do resumo de 400 px | Abaixo de 1180 px o resumo vai para baixo da tabela |
| Campo de quantidade maior que o controle na página do carrinho | Herdava o estilo dos campos de formulário | Regra própria para `.woocommerce-cart-form .quantity input.qty` |
| jQuery travando a abertura da página | Os scripts do WooCommerce são `defer` no `<head>` e puxam o jQuery para lá | jQuery e scripts do tema com `strategy => defer` (fora do fluxo de compra) |
| `scripts/gerar-zips.sh` não rodava no Windows | O Git Bash não traz o comando `zip` | Substituído por `scripts/gerar-zips.py` |

**Limitações atuais:**
- **Favoritos:** ficam só no navegador da cliente (localStorage).
- **Peso e medidas do pacote:** ficam gravados no produto, mas o frete ainda é o das zonas de entrega do WooCommerce; só passam a contar quando houver cálculo por transportadora.
- **Instagram automático:** exige conta profissional e token.
- **Pixel do Meta:** mede só quem aceita os cookies e não usa bloqueador (sem API de Conversões), então os números do Meta ficam abaixo dos pedidos reais.
- **Etiqueta:** não substitui a etiqueta oficial com postagem paga dos Correios; serve para colar no pacote. Para envio sem nota fiscal, os Correios pedem **declaração de conteúdo**, que não é gerada.
- **Login com Google:** não funciona em `lorie.local`.
- **Docker:** não foi testado de ponta a ponta.

---

## 18. Pendências e próximos passos

1. **Número real do WhatsApp** em Lorié › Configurações (ainda `5500000000000`).
2. **Fotos reais:** slides, peças, história, "Quem somos" e Instagram. Também remover as peças de exemplo.
3. **Textos reais:** história da dona, nome/função, números, políticas (tirar "[Revise este texto]") e dados legais no rodapé.
4. **Remetente real** da etiqueta.
5. **Prévia para a cliente:** resolver o Live Link ou publicar numa hospedagem.
6. **Hospedagem + domínio** (`docs/04`): WordPress, SSL, migração, **SMTP** (WP Mail SMTP + Brevo), backup (UpdraftPlus), segurança (Wordfence) e cache.
7. **Login com Google** em produção (`docs/03`).
8. **Pagamentos** (`docs/07`):
   - Cadastrar a chave do Pix direto e conferir o QR Code com o app do banco.
   - Mercado Pago: colar as credenciais de teste, fazer a compra e o reembolso de teste com o site publicado em HTTPS; depois credenciais de produção.
   - Desligar o pagamento de teste antes de divulgar a loja.
9. **Instagram** (`docs/10`): com a loja publicada, cadastrar o catálogo no Gerenciador de Comércio, verificar o domínio, criar o Pixel e conferir os eventos no Gerenciador de Eventos (aqui só foi testado com um substituto local da biblioteca do Meta); atualizar a Política de privacidade antes de ligar o Pixel.
10. **E-mails** (`docs/11`): com a loja publicada e o SMTP configurado, trocar o remetente para um e-mail do domínio e conferir os e-mails de verdade no Gmail, no Outlook e no celular.
11. **Ideias futuras:** textos dos e-mails editáveis pelo painel, origem das vendas no painel (campanhas e cupons por post), lembrete de carrinho abandonado, avaliações com foto, cálculo real de frete (Melhor Envio/Correios), etiqueta oficial, declaração de conteúdo, favoritos salvos na conta, reembolso parcial pelo painel Lorié.

---

## 19. Histórico

| Data | Commit | O que mudou |
|---|---|---|
| 18/10/2026 | `0900c35` | v1.0: tema, plugin, painel da artesã, assistente e guias |
| 18/10/2026 | `155693a` | Pacotes de instalação em `instalar/`; ajuste do cabeçalho com a barra de admin |
| 18/10/2026 | `57533c5` | O assistente ativa o tema e remove páginas duplicadas; aviso de tema inativo |
| 23/12/2026 | `b0adeb5` | Bibliotecas `assets/vendor` de volta ao código-fonte (`.gitignore` corrigido); esta documentação |
| 23/12/2026 | v1.1.0 | Desempenho: sem scripts travando a abertura, sem GSAP/Lenis, Swiper sob medida e sob demanda, fontes variáveis, logos e fotos em WebP, build e scripts de apoio; correções do carrinho (`docs/09-desempenho.md`) |
| 23/12/2026 | v1.2.0 | Editor de produto: preço, promoção, estoque e "Vender" por combinação de cor e tamanho, foto de cada cor, detalhes da peça, peso e pacote, categoria criada na hora, tamanhos em ordem de etiqueta; página da peça sem vãos quando um campo fica em branco |
| 24/12/2026 | v1.5.0 | Fluxo de e-mails com o visual da marca: cadastro, link de acesso, lista de novidades, pagamento (aguardando, lembrete, confirmado, recusado, cancelado, reembolso), produção, retirada, envio, entrega e avisos para a loja; tela Lorié › E-mails com prévia e teste; teste automático `scripts/testar-emails.php` (`docs/11-emails.md`) |
| 24/12/2026 | v1.4.0 | Vender pelo Instagram: catálogo de produtos para o Meta (Instagram Shopping), Pixel do Meta com consentimento no aviso de cookies, verificação do domínio e página "Links" para a bio; teste automático `scripts/testar-instagram.php` (`docs/10-instagram-e-meta.md`) |
| 24/12/2026 | v1.3.0 | Pagamentos: Mercado Pago (Checkout Pro pela API de Orders, Pix e cartão, webhook, reembolso) e Pix direto pela chave da loja com confirmação em Encomendas; tela Pagamentos refeita; teste automático `scripts/testar-pagamentos.php` |

---

## 20. Convenções para trabalhar neste projeto

- **Idioma:** tudo em **português do Brasil** (respostas, textos do site e comentários do código).
- **Público:** o dono não programa. Explicar com passo a passo, em **no máximo 6 passos por vez**; mostrar os seguintes só depois que esses forem concluídos. Ao criar um tutorial no Git, dar também as instruções completas na conversa.
- **Alterações de código:**
  - Regra de negócio vai no **plugin**; visual vai no **tema**.
  - Usar a API do WooCommerce (compatível com HPOS).
  - Manter nonce + capacidade + sanitização/escape.
- **Depois de alterar:**
  1. Rodar `node scripts/sincronizar-local.mjs` e testar no site do Local.
  2. Rodar `python scripts/gerar-zips.py` e versionar os zips de `instalar/` junto com os arquivos `.min` gerados.
  3. Orientar o dono a reenviar o zip no WordPress ("Substituir o atual pelo enviado").
- **Antes de cada push:**
  - Conferir que não vai nenhum segredo (`git status`; `.gitignore`).
  - Se a mudança afetar a instalação ou o uso, atualizar `docs/` e esta documentação.
- **Ao acrescentar dados persistentes,** registrar a nova chave na seção 9.
