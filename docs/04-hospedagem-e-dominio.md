# 4 · Hospedagem, domínio, banco de dados e e-mail

**O que já está contratado**
- **Hospedagem**: HostGator (plano de hospedagem com cPanel, servidor no Brasil, SSL grátis e instalador de WordPress).
- **Domínio**: `useelorie.com.br`, registrado no Registro.br. O endereço da loja é `https://www.useelorie.com.br`.
- **Banco de dados**: você não instala nada à parte. A hospedagem cria o MySQL quando instala o WordPress; o Local já traz um no computador.

### Passo 1 — Apontar o domínio para a hospedagem
1. No Portal do Cliente da HostGator (<https://cliente.hostgator.com.br>), menu **Hospedagens**, clique na engrenagem do plano e copie os dois endereços de **DNS Nameservers**, na seção **Informações técnicas**. Eles também vêm no e-mail "Parabéns! Seu plano de hospedagem de sites está disponível".
2. No <https://registro.br/login>, clique no domínio, role até **DNS** e clique em **Alterar Servidores DNS**.
3. Cole os dois endereços em **Servidor 1** e **Servidor 2** e clique em **Salvar alterações**. A troca leva de minutos a 24 horas.

### Passo 2 — Instalar o WordPress na hospedagem
1. No Portal do Cliente: **Sites › Meus Sites › Criar site › Criar Site › Criar manualmente no WordPress › Sim, criar manualmente**.
2. Escolha o domínio `useelorie.com.br` (não o domínio temporário), defina **Usuário** e **Senha** e clique em **Continuar** e depois em **Começar agora**.

O usuário criado aqui é provisório: a cópia da loja traz o usuário do site de testes. Confira que o endereço abre com **https** (cadeado); o certificado só sai depois que o domínio aponta para a hospedagem.

### Passo 3 — Levar a loja do computador para a hospedagem
1. Antes de tudo, faça a cópia de segurança do site de testes: `bash scripts/copia-de-seguranca.sh` (banco e fotos, numa pasta fora do repositório).
2. No site de testes, ligue o modo **Em breve** (WooCommerce › Configurações › Visibilidade do site) para a loja chegar fechada ao público.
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
