# 4 · Hospedagem, domínio, banco de dados e e-mail

**O que já está contratado**
- **Hospedagem**: HostGator (plano de hospedagem com cPanel, servidor no Brasil, SSL grátis e instalador de WordPress).
- **Domínio**: `useelorie.com.br`, registrado no Registro.br. O endereço da loja é `https://useelorie.com.br` (quem digita com `www` é levado para ele).
- **Banco de dados**: você não instala nada à parte. A hospedagem cria o MySQL quando instala o WordPress; o Local já traz um no computador.

### Passo 1 — Apontar o domínio para a hospedagem
1. No Portal do Cliente da HostGator (<https://cliente.hostgator.com.br>), menu **Hospedagens**, clique na engrenagem do plano e copie os dois endereços de **DNS Nameservers**, na seção **Informações técnicas**. Eles também vêm no e-mail "Parabéns! Seu plano de hospedagem de sites está disponível".
2. No <https://registro.br/login>, clique no domínio, role até **DNS** e clique em **Alterar Servidores DNS**.
3. Cole os dois endereços em **Servidor 1** e **Servidor 2** e clique em **Salvar alterações**.

Como o domínio nasce usando o DNS do próprio Registro.br, a troca passa por **duas esperas de cerca de 2 horas**, cada uma com o aviso "os servidores DNS do domínio se encontram em transição": a primeira tira o domínio do modo automático e a segunda, depois de salvar os servidores de novo, entrega o domínio para a hospedagem. Para acompanhar sem ficar atualizando a tela: `bash scripts/vigiar-dns.sh`.

### Passo 2 — Instalar o WordPress na hospedagem
No cPanel da HostGator, abra **WordPress Manager by Softaculous › Instalar**, escolha `https://` com o domínio `useelorie.com.br`, deixe o diretório vazio, defina usuário e senha, desmarque plugins e temas extras e clique em **Instalar**.

O usuário criado aqui é provisório: a cópia da loja traz o usuário do site de testes. O painel só abre com **https** (cadeado), e o certificado só sai depois que o domínio aponta para a hospedagem.

### Passo 3 — Levar a loja do computador para a hospedagem
1. Antes de tudo, faça a cópia de segurança do site de testes: `bash scripts/copia-de-seguranca.sh` (banco e fotos, numa pasta fora do repositório).
2. No site de testes, ligue o modo **Em breve** (WooCommerce › Configurações › Visibilidade do site, opção de site inteiro) para a loja chegar fechada ao público. O visitante vê a página da marca com o campo de avise-me (`template-parts/em-breve.php` do tema); quem administra entra normalmente pelo `/wp-admin`.
3. Com o plugin **All-in-One WP Migration** no site de testes, exporte para arquivo, sem os plugins de uso obrigatório do Local.
4. No WordPress da hospedagem, instale o mesmo plugin e importe o arquivo. Ele troca os endereços `lorie.local` pelo domínio.
5. Entre com o usuário do site de testes, **troque a senha por uma forte**, salve **Configurações › Links permanentes** e remova o plugin de migração.
6. No site de testes, desligue o modo Em breve.

A loja fica em **Em breve** até o [checklist](08-checklist-antes-de-publicar.md) estar cumprido.

### Passo 4 — E-mails que chegam de verdade
Os links de acesso e avisos de pedido são e-mails. Para não caírem no spam, instale o plugin **WP Mail SMTP** e conecte a um serviço de envio (ex.: Brevo, que tem plano gratuito) usando um e-mail do seu domínio (ex.: `contato@useelorie.com.br`; a HostGator inclui e-mail no domínio no primeiro ano). Faça o teste de envio do próprio plugin.

### Passo 5 — Backup, segurança e velocidade
Instale **UpdraftPlus** (backup automático para o Google Drive), **Wordfence** (segurança, com verificação em duas etapas para o admin) e o plugin de cache que a hospedagem recomendar (ex.: LiteSpeed Cache). O cache de página é o que mais pesa na velocidade: siga o guia [Desempenho e velocidade](09-desempenho.md), principalmente o aviso de **não** ligar as opções de combinar ou adiar JavaScript. Mantenha WordPress, WooCommerce e plugins atualizados.

### Passo 6 — Ajustes finais
- **Configurações › Links permanentes**: "Nome do post" (o assistente já faz isso).
- **Lorié › Configurações**: confira WhatsApp e remetente.
- Ative o login com Google (guia 3) e passe pelo [checklist](08-checklist-antes-de-publicar.md).

### Publicação automática pelo GitHub
Depois que a loja está na hospedagem, toda mudança que entra na `main` do GitHub envia sozinha o **tema** e o **plugin** para o site (`.github/workflows/publicar.yml`). Produtos, fotos, pedidos e configurações não passam pelo GitHub: ficam na hospedagem.

Para ligar, uma vez só:
1. No cPanel, em **Contas FTP**, crie uma conta só para isso, com o **Diretório** `public_html/wp-content` e uma senha gerada pelo próprio cPanel.
2. No GitHub, em **Settings › Secrets and variables › Actions › New repository secret**, crie `FTP_SERVIDOR` (o nome do servidor da hospedagem, no formato `br000.hostgator.com.br`), `FTP_USUARIO` (o usuário completo da conta FTP) e `FTP_SENHA`.
3. Na aba **Actions**, abra **Publicar na hospedagem** e clique em **Run workflow** para a primeira publicação. Bolinha verde quer dizer que chegou.

A senha do FTP fica só no cofre do GitHub: nunca em arquivo, documento ou conversa. Para trocar, gere outra no cPanel e atualize o `FTP_SENHA`.
