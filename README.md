# L2JNEXORA_WEB

<p align="center">
  <img src="assets/img/hero-bg.jpg" alt="Banner visual do servidor" width="100%">
</p>

Painel web completo para servidor Lineage II/L2J, com site público, cadastro/login, painel do jogador, doações via Pix/Mercado Pago, saldo do site, transferência de coins para o jogo, mercado de personagens, troca de nick, saque Pix e painel administrativo.

> Este README foi escrito para quem vai instalar, configurar e administrar o site. Ele também explica o que o jogador encontra no painel de usuário.

<p align="center">
  <img src="assets/img/DIVUL_OBT.png" alt="Imagem de divulgação oficial" width="75%">
</p>

## Sumário

- [O que o site faz](#o-que-o-site-faz)
- [Fotos e screenshots](#fotos-e-screenshots)
- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [Configuração principal](#configuração-principal)
- [Banco de dados e SQLs](#banco-de-dados-e-sqls)
- [Como virar admin manualmente](#como-virar-admin-manualmente)
- [Painel do usuário](#painel-do-usuário)
- [Painel admin](#painel-admin)
- [Mercado Pago, Pix e webhook](#mercado-pago-pix-e-webhook)
- [Arquivos e pastas importantes](#arquivos-e-pastas-importantes)
- [Manutenção e segurança](#manutenção-e-segurança)
- [Problemas comuns](#problemas-comuns)

## O que o site faz

O projeto é um site PHP para servidor Lineage II, integrado ao banco do L2J. Ele usa as tabelas do jogo, como `accounts`, `characters`, `items`, `clan_data`, `castle`, `grandboss_data`, `raidboss_spawnlist`, e adiciona tabelas próprias para recursos do site.

Principais recursos:

| Área | Recursos |
| --- | --- |
| Site público | Home, status do servidor, rates, notícias, rankings, boss status, siege, regras, download e suporte. |
| Cadastro e login | Criação de conta, sufixo opcional no login, captcha, proteção contra brute force e log de acessos. |
| Painel do usuário | Personagens da conta, saldo, doação Pix, transferência de saldo para item no jogo, mercado de personagens, troca de nick, saque Pix e histórico. |
| Mercado de personagens | Jogador anuncia personagem, personagem vai para conta escrow, comprador paga por Pix e o webhook transfere o personagem após aprovação. |
| Financeiro | Doações por Mercado Pago/Pix, saldo em `accounts.balance`, saques Pix solicitados pelo jogador e processados pelo admin. |
| Admin | Dashboard, jogadores online, monitor HWID, análise de processos, banimentos, busca de personagens, inventário, bloqueio de itens e fila de saques. |

## Fotos e screenshots

As imagens abaixo já fazem parte do projeto:

| Imagem | Caminho |
| --- | --- |
| Banner principal | `assets/img/hero-bg.jpg` |
| Divulgação oficial | `assets/img/DIVUL_OBT.png` |
| Bandeira PT | `assets/img/pt.png` |
| Bandeira US | `assets/img/us.png` |
| Ícones de raça/classe | `assets/img/races/` |
| Avatares enviados | `assets/img/avatars/` |

### Espaços para prints reais

O site precisa do banco L2J configurado para abrir as telas completas. Quando estiver online, tire os prints e substitua os espaços abaixo pelos caminhos das imagens.

#### Página inicial

<img width="578" height="741" alt="image" src="https://github.com/user-attachments/assets/560f2842-af5f-4e0e-b2c0-01de7abd292e" />

<!--
![Página inicial](docs/screenshots/home.png)
-->

#### Cadastro e login
<img width="525" height="328" alt="image" src="https://github.com/user-attachments/assets/35a8f499-f05e-4f6e-8be6-dc10874ccd42" />
<img width="722" height="437" alt="image" src="https://github.com/user-attachments/assets/fdb19d6b-4dc1-43ba-a1f8-50ebcfeca560" />


<!--
![Cadastro](docs/screenshots/cadastro.png)
![Login](docs/screenshots/login.png)
-->

#### Painel do usuário

<img width="678" height="557" alt="image" src="https://github.com/user-attachments/assets/f161c94c-7f96-4099-9d2b-df9746d72e60" />



<!--
![Painel do usuário](docs/screenshots/painel-usuario.png)
-->

#### Doação, transferência e saque Pix

<img width="1055" height="625" alt="image" src="https://github.com/user-attachments/assets/ef6870d4-5e36-411b-9b20-b764149b8c1f" />


<!--
![Doação Pix](docs/screenshots/doacao-pix.png)
![Transferência de saldo](docs/screenshots/transferencia-saldo.png)
![Saque Pix](docs/screenshots/saque-pix.png)
-->

#### Mercado de personagens

<img width="504" height="651" alt="image" src="https://github.com/user-attachments/assets/cbaddac2-315e-430c-a69a-6a08f8a5c51d" />

<!--
![Mercado de personagens](docs/screenshots/mercado-personagens.png)
-->

#### Painel admin

<img width="1350" height="643" alt="image" src="https://github.com/user-attachments/assets/c6a0d7d9-64cb-400d-a478-909fe26f1b3f" />
<img width="1358" height="642" alt="image" src="https://github.com/user-attachments/assets/1a91f58d-3180-4d36-996f-1de17b3efc19" />

<img width="1348" height="642" alt="image" src="https://github.com/user-attachments/assets/2fc330b3-347b-4414-9599-33fbb3f39d5a" />

<!--
![Dashboard admin](docs/screenshots/admin-dashboard.png)
![Personagens admin](docs/screenshots/admin-personagens.png)
![Monitor HWID](docs/screenshots/admin-hwid.png)
![Saques Pix admin](docs/screenshots/admin-saques.png)
-->

## Requisitos

Recomendado:

| Requisito | Observação |
| --- | --- |
| PHP 8.1+ | O projeto usa sessões, PDO, cURL, GD, SimpleXML e funções modernas de senha. |
| MySQL ou MariaDB | O banco deve ter as tabelas do servidor L2J e as tabelas extras do site. |
| Apache com `.htaccess` | Já existe proteção para `config.php`, `db.php`, `sql/`, `data/`, `includes/`, `partials/` e `logs/`. |
| HTTPS em produção | Necessário para webhook do Mercado Pago e recomendado para login/painel. |
| Extensão `pdo_mysql` | Conexão com o banco em `db.php`. |
| Extensão `curl` | Criação e consulta de pagamentos Mercado Pago. |
| Extensão `gd` | Geração do captcha em `captcha.php`. |
| Extensão `simplexml` | Leitura dos XMLs de itens e skills em `data/`. |
| Extensão `mbstring` | Validação e corte seguro de textos em UTF-8. |

Permissões de escrita recomendadas:

| Pasta | Motivo |
| --- | --- |
| `logs/` | Arquivos de debug quando ativado. |
| `assets/img/avatars/` | Upload de avatar do jogador. |

## Instalação

1. Envie todos os arquivos para a pasta pública do site, por exemplo `public_html/`, `htdocs/` ou a pasta do domínio.
2. Configure o domínio para apontar para a raiz onde está `index.php`.
3. Crie ou selecione o banco usado pelo servidor L2J.
4. Importe os SQLs do projeto no mesmo banco.
5. Edite `config.php` com dados do servidor, domínio, banco, Mercado Pago e opções do painel.
6. Acesse `index.php` no navegador.
7. Crie uma conta em `register.php`.
8. Promova sua conta para admin pelo banco, conforme a seção [Como virar admin manualmente](#como-virar-admin-manualmente).
9. Faça login e acesse `admin/index.php`.

Exemplo de importação via terminal:

```bash
mysql -u root -p l2jdb < sql/accounts.sql
mysql -u root -p l2jdb < sql/site_log.sql
mysql -u root -p l2jdb < sql/site_firewall.sql
mysql -u root -p l2jdb < sql/site_news.sql
mysql -u root -p l2jdb < sql/site_bosses.sql
mysql -u root -p l2jdb < sql/server_status.sql
mysql -u root -p l2jdb < sql/sql_donations.sql
mysql -u root -p l2jdb < sql/transfer_sql.sql
mysql -u root -p l2jdb < sql/withdrawal_sql.sql
mysql -u root -p l2jdb < sql/character_market_sql.sql
mysql -u root -p l2jdb < sql/admin_characters_system.sql
mysql -u root -p l2jdb < sql/hwid-monitor.sql
```

Importe também `sql/site_skills_classes.sql` caso queira manter essa tabela auxiliar disponível para futuras consultas/classes. No código atual, os nomes de itens e skills do mercado são lidos principalmente dos XMLs em `data/items/` e `data/skills/`.

## Configuração principal

Toda a configuração fica em `config.php`.

### Site

Edite:

```php
'site' => [
    'name' => 'Nome do Servidor',
    'base_url' => 'https://seu-dominio.com',
    'owner' => 'Nome da equipe',
    'discord' => 'https://discord.gg/seuconvite',
    'whatsapp_link' => 'https://wa.me/55...',
    'facebook' => 'https://facebook.com/...',
],
```

### Banco de dados

Edite:

```php
'db' => [
    'host' => '127.0.0.1',
    'name' => 'l2jdb',
    'user' => 'usuario_do_banco',
    'pass' => 'senha_do_banco',
],
```

O site espera encontrar as tabelas padrão do L2J nesse banco. As principais são `accounts`, `characters`, `items`, `clan_data`, `clan_skills`, `castle`, `siege_clans`, `grandboss_data` e `raidboss_spawnlist`.

### Rates e status

Edite:

```php
'rates' => [
    'xp' => '500',
    'sp' => '500',
    'adena' => '10',
    'drop' => '5',
    'enchant_min' => '3',
    'enchant_max' => '25',
],
```

O status online/offline é lido da tabela `server_status`. Ela precisa receber heartbeat do LoginServer/GameServer ou ser atualizada por algum script externo.

Exemplo:

```sql
UPDATE server_status
SET status='ONLINE', last_heartbeat=NOW()
WHERE server_type='GAME';
```

### Downloads

A página `download.php` baixa o arquivo `LineageII.exe` que está na raiz do projeto.

Para trocar o arquivo:

1. Substitua `LineageII.exe` na raiz.
2. Ajuste nome, descrição e links em `config.php`, bloco `downloads`.
3. Se usar CDN ou Google Drive direto, altere a URL no mesmo bloco.

### Sufixo de login

O cadastro/login pode usar sufixos como `usuario@br`, `usuario@main` e `usuario@vip`.

Configure em:

```php
'suffix' => [
    'enabled' => true,
    'optional' => true,
    'default_use' => true,
    'options' => [
        'BR' => 'br',
        'MAIN' => 'main',
        'VIP' => 'vip',
    ],
],
```

Se a conta foi criada com sufixo, use o login completo no banco e nos comandos SQL. Exemplo: `player@br`.

## Banco de dados e SQLs

Antes de importar qualquer SQL, faça backup do banco.

| Arquivo | Função |
| --- | --- |
| `sql/accounts.sql` | Altera `accounts` e adiciona `balance`, `last_ip`, `failed_logins`, `last_failed` e `password_site`. |
| `sql/site_log.sql` | Guarda ações do site: login, registro, doação, transferência, saque, troca de senha e mercado. |
| `sql/site_firewall.sql` | Bloqueio temporário por IP após falhas de login. |
| `sql/site_news.sql` | Notícias públicas exibidas em `news.php` e na home. |
| `sql/site_bosses.sql` | Mapa de IDs, nomes e níveis dos bosses. |
| `sql/server_status.sql` | Status LOGIN/GAME exibido na home e painel. |
| `sql/sql_donations.sql` | Pagamentos Pix/doações e crédito de saldo. |
| `sql/transfer_sql.sql` | Histórico de transferência de saldo para item no jogo. |
| `sql/withdrawal_sql.sql` | Pedidos de saque Pix do saldo do site. |
| `sql/character_market_sql.sql` | Mercado de personagens e auditoria de vendas. |
| `sql/admin_characters_system.sql` | Travamento de itens, histórico admin e log opcional de trade. |
| `sql/hwid-monitor.sql` | Relatórios de processos, regras suspeitas, ações admin e banimentos por conta/HWID. |
| `sql/site_skills_classes.sql` | Tabela auxiliar de skills por classe. |

### Contas antigas do servidor

O login do site verifica `accounts.password_site`, que usa `password_hash` com Argon2ID. As contas criadas pelo `register.php` já recebem:

- `accounts.password`: hash compatível com L2J.
- `accounts.password_site`: hash seguro para login no site.

Contas antigas que só possuem a senha L2J não terão `password_site`. Não é possível converter a hash antiga para Argon2ID sem saber a senha original. Para essas contas, será necessário criar um fluxo de migração/reset ou atualizar `password_site` manualmente com a senha informada pelo dono da conta.

## Como virar admin manualmente

O painel admin fica em:

```text
admin/index.php
```

O acesso é liberado quando a conta logada possui `accounts.access_level` dentro dos níveis permitidos em `config.php`:

```php
'admin' => [
    'allowed_access_levels' => [1, 2],
],
```

Por padrão:

| Nível | Significado |
| --- | --- |
| `0` | Jogador comum. |
| `1` | Admin. |
| `2` | GM/Admin permitido pelo site. |
| `-100` | Banido pelo sistema, não use para admin. |

Para promover uma conta manualmente:

```sql
UPDATE accounts
SET access_level = 1
WHERE login = 'sua_conta';
```

Para promover como GM:

```sql
UPDATE accounts
SET access_level = 2
WHERE login = 'sua_conta';
```

Para remover o admin:

```sql
UPDATE accounts
SET access_level = 0
WHERE login = 'sua_conta';
```

Se usa sufixo, informe o login completo:

```sql
UPDATE accounts
SET access_level = 1
WHERE login = 'sua_conta@br';
```

Depois disso:

1. Faça login normalmente em `login.php`.
2. Abra `panel.php`.
3. O botão `Admin` aparece no painel se a conta estiver autorizada.
4. Acesse `admin/index.php`.

## Painel do usuário

Arquivo principal:

```text
panel.php
```

O usuário precisa estar logado. Se não estiver, será enviado para `login.php`.

Recursos do painel:

| Recurso | Como funciona |
| --- | --- |
| Perfil da conta | Mostra login, nível de acesso, último IP, falhas de login e saldo. |
| Personagens | Lista personagens da conta, nível, PvP, PK, online/offline, hero/nobless e ícone de raça/classe. |
| Status do servidor | Mostra LOGIN/GAME usando `server_status`. |
| Doação | Cria Pix via Mercado Pago em `donate_create.php` e exibe QR Code. |
| Saldo | Saldo fica em `accounts.balance`. |
| Transferência | Converte saldo do site em item dentro da tabela `items`. |
| Mercado de personagens | Permite vender, cancelar venda, comprar via Pix e ver inventário/skills/augments do personagem anunciado. |
| Troca de nick | Debita saldo e altera `characters.char_name`, respeitando tamanho, formato e offline obrigatório se configurado. |
| Saque Pix | Usuário solicita saque, saldo fica reservado, admin aprova ou recusa. |
| Histórico | Lê ações recentes de `site_log`. |
| Segurança | Troca de senha em `password.php`. |

### Doação Pix

Arquivos principais:

| Arquivo | Função |
| --- | --- |
| `panel_donation_block.php` | Formulário e QR Code no painel. |
| `donate_create.php` | Cria pagamento Pix no Mercado Pago. |
| `donate_check.php` | Verifica status do pagamento no painel. |
| `mercadopago_webhook.php` | Recebe webhook e credita saldo. |

Quando o pagamento é aprovado:

```sql
UPDATE accounts
SET balance = balance + total_coins
WHERE login = 'conta';
```

### Transferência de saldo para o jogo

Arquivos principais:

| Arquivo | Função |
| --- | --- |
| `panel_transfer_block.php` | Formulário no painel. |
| `transfer_balance.php` | Debita saldo e entrega item no inventário. |

Configuração:

```php
'coin_transfer' => [
    'enabled' => true,
    'item_id' => 4037,
    'item_name' => 'Tickts Donate',
    'site_balance_per_item' => 1,
    'require_offline_target' => true,
    'allow_send_to_other_character' => true,
],
```

O item é entregue em `items`, no inventário do personagem. Se já existir stack do mesmo `item_id`, o sistema soma a quantidade. Se não existir, cria um novo `object_id`.

### Saque Pix

Arquivos principais:

| Arquivo | Função |
| --- | --- |
| `panel_withdraw_block.php` | Formulário e histórico do jogador. |
| `withdraw_balance.php` | Valida chave Pix, reserva saldo e cria pedido. |
| `admin/withdrawals.php` | Admin aprova, paga manualmente, tenta API ou recusa. |
| `admin/withdrawal_action.php` | Processa ações do admin. |

Configuração:

```php
'balance_withdrawal' => [
    'enabled' => true,
    'coin_name' => 'Coins',
    'site_balance_per_real' => 5,
    'min_reais' => 5.00,
    'max_reais' => 500.00,
    'allow_multiple_pending' => false,
],
```

Fluxo:

1. Jogador solicita o saque.
2. O saldo é debitado e reservado.
3. O pedido fica `pending`.
4. Admin paga manualmente no banco/app Pix e marca como `paid`, ou recusa e o saldo volta para a conta.

## Painel admin

Arquivos principais:

| Arquivo | Função |
| --- | --- |
| `admin/index.php` | Dashboard geral. |
| `admin/auth.php` | Proteção de acesso por `access_level`. |
| `admin/layout.php` | Layout, menu lateral e topo do admin. |
| `admin/characters.php` | Busca e filtro de personagens. |
| `admin/character-items.php` | Inventário do personagem/conta. |
| `admin/character-item-action.php` | Travar e destravar itens. |
| `admin/hwid-online.php` | Monitor de jogadores online via HWID. |
| `admin/hwid-player.php` | Análise detalhada de um computador/HWID. |
| `admin/hwid-banned.php` | Lista de computadores e contas banidas. |
| `admin/hwid-action.php` | Banir/desbanir conta, computador ou ambos. |
| `admin/withdrawals.php` | Fila de saques Pix. |

### Dashboard

Mostra:

- Clientes protegidos online.
- Personagens online.
- Computadores banidos.
- Contas bloqueadas.
- Saques Pix pendentes.
- Atalhos para monitorar jogadores, abrir saques e buscar personagens.

### Personagens

Em `admin/characters.php`, o admin pode:

- Buscar por nick ou conta.
- Filtrar todos, online, offline, banidos e phantom.
- Ver nível, PvP, PK, hero, nobless e último acesso.
- Abrir HWID vinculado.
- Abrir inventário do personagem.

### Inventário e bloqueio de itens

Em `admin/character-items.php`, o admin pode:

- Ver itens do personagem ou da conta inteira.
- Filtrar por equipado, inventário ou warehouse.
- Buscar por nome, item ID ou object ID.
- Travar item por `object_id`.
- Destravar item.

O bloqueio fica em `site_admin_item_locks`. Para o bloqueio realmente impedir movimentação dentro do jogo, o GameServer precisa consultar essa tabela ou receber integração equivalente.

### Monitor HWID

O painel usa:

- `hwid_devices`
- `hwid_sessions`
- `hwid_accounts`
- `hwid_process_reports`
- `hwid_process_entries`
- `hwid_process_rules`
- `hwid_admin_actions`
- `hwid_account_bans`

O arquivo `sql/hwid-monitor.sql` cria as tabelas de relatório, regras e auditoria. As tabelas base `hwid_devices`, `hwid_sessions` e `hwid_accounts` precisam existir na integração do client/GameServer.

Endpoint para envio de relatório:

```text
admin/api/hwid-report.php
```

O client precisa enviar:

- `X-L2-Timestamp`
- `X-L2-Nonce`
- `X-L2-Signature`
- JSON com CPU, HDD, MAC, versão, consentimento e processos.

A assinatura usa HMAC SHA-256 com o segredo de `config.php`:

```php
'hwid_monitor' => [
    'client_secret' => getenv('BAN_L2JDEV_2070') ?: 'BAN_L2JDEV_2070',
    'online_timeout_seconds' => 120,
],
```

Em produção, use variável de ambiente e troque o valor padrão.

## Mercado Pago, Pix e webhook

O mesmo webhook atende doações e mercado de personagens:

```text
https://seu-dominio.com/mercadopago_webhook.php
```

No `config.php`, configure:

```php
'donation' => [
    'enabled' => true,
    'mercadopago_access_token' => 'APP_USR-SEU_TOKEN_AQUI',
    'webhook_url' => 'https://seu-dominio.com/mercadopago_webhook.php',
    'ticket_name' => 'Tickts Donate',
    'ticket_price' => 5.00,
    'coin_name' => 'Coins',
    'coins_per_real' => 5,
],
```

Para o mercado de personagens:

```php
'character_market' => [
    'enabled' => true,
    'mercadopago_access_token' => '',
    'webhook_url' => 'https://seu-dominio.com/mercadopago_webhook.php',
    'min_price' => 1.00,
    'max_price' => 5000.00,
    'fee_percent' => 10,
    'seller_credit_per_real' => 1,
    'require_offline' => true,
    'allow_buy_own_listing' => false,
    'escrow_account_prefix' => '__market_sale__',
],
```

Se `character_market.mercadopago_access_token` estiver vazio, ele usa o token de `donation.mercadopago_access_token`.

Fluxo do mercado:

1. Vendedor anuncia o personagem.
2. O personagem sai da conta do vendedor e vai para uma conta escrow, por exemplo `__market_sale__10`.
3. Comprador informa e-mail/CPF e gera Pix.
4. Webhook recebe aprovação.
5. Sistema transfere o personagem para o comprador.
6. Sistema credita o saldo do vendedor já descontando a taxa.

## Arquivos e pastas importantes

| Caminho | Função |
| --- | --- |
| `index.php` | Página inicial, status, notícias, mercado, rankings e links principais. |
| `register.php` | Cadastro de conta. |
| `login.php` | Login com captcha, sufixo e firewall. |
| `logout.php` | Encerra sessão. |
| `panel.php` | Painel principal do usuário. |
| `password.php` | Troca de senha. |
| `download.php` | Página de download e rota para baixar `LineageII.exe`. |
| `ranking.php` | Rankings de PvP, PK, level, itens e clans. |
| `boss.php` | Grand Bosses e Raid Bosses. |
| `siege.php` | Castelos, siege e clans registrados. |
| `news.php` | Notícias publicadas. |
| `rules.php` | Regras do servidor. |
| `support.php` | Links de suporte WhatsApp/Discord. |
| `blocked.php` | Tela de IP bloqueado. |
| `config.php` | Configuração geral. |
| `db.php` | Conexão PDO com MySQL. |
| `includes/request.php` | IP real, proxies confiáveis e CSRF. |
| `includes/access-levels.php` | Nível de banimento usado pelo site. |
| `partials/header.php` | Header público e saldo/logado. |
| `partials/footer.php` | Rodapé. |
| `admin/` | Painel administrativo. |
| `assets/css/` | Estilos do site e painel. |
| `assets/js/app.js` | Scripts globais. |
| `assets/img/` | Imagens do site, raças e avatares. |
| `data/items/` | XMLs usados para identificar nomes de itens. |
| `data/skills/` | XMLs usados para identificar nomes de skills. |
| `sql/` | SQLs auxiliares do site. |
| `logs/` | Logs de debug quando ativado. |

## Notícias

As notícias são lidas de `site_news`.

Exemplo para criar uma notícia:

```sql
INSERT INTO site_news
    (title, slug, summary, content, category, tags, is_published, is_pinned, published_at)
VALUES
    ('Novo evento semanal', 'novo-evento-semanal', 'Evento com recompensas especiais.',
     'Detalhes completos do evento...', 'Eventos', 'TvT,Reward', 1, 0, NOW());
```

Campos importantes:

| Campo | Uso |
| --- | --- |
| `is_published` | `1` aparece no site, `0` fica oculto. |
| `is_pinned` | `1` fixa notícia acima das outras. |
| `published_at` | Data usada na ordenação. |
| `category` | Exemplo: Sistema, Eventos, Balance. |
| `tags` | Texto simples com tags separadas por vírgula. |

## Rankings, bosses e sieges

### Rankings

`ranking.php` usa:

- `characters` para PvP, PK e level.
- `items` para rankings por quantidade de item.
- `clan_data` para reputação de clan.
- `clan_skills` para quantidade de skills do clan.

O limite é configurado em:

```php
'ranking' => [
    'limit' => 5,
],
```

### Bosses

`boss.php` usa:

- `site_bosses` para nome e nível.
- `grandboss_data` para Grand Bosses.
- `raidboss_spawnlist` para Raid Bosses.

O nível mínimo dos Raid Bosses vem de:

```php
'raid' => [
    'limitPage' => 5,
    'limitlevel' => 60,
],
```

### Sieges

`siege.php` usa:

- `castle`
- `siege_clans`
- `clan_data`

Se o seu pack usa tabela de clan diferente, ajuste no começo de `siege.php`:

```php
$CLAN_TABLE = 'clan_data';
$CLAN_ID_COL = 'clan_id';
$CLAN_NAME_COL = 'clan_name';
```

## Manutenção e segurança

Checklist antes de colocar em produção:

- Troque todos os tokens e senhas reais em `config.php`.
- Use HTTPS.
- Deixe `debug.enabled` como `false`.
- Deixe `debug.display_errors` como `false`.
- Remova ou bloqueie `phpinfo.php`.
- Proteja `config.php`, `db.php`, `sql/`, `data/`, `includes/`, `partials/` e `logs/`.
- No Apache, mantenha o `.htaccess` enviado no projeto.
- No Nginx, crie regras equivalentes para negar acesso às pastas internas.
- Faça backup antes de importar SQL ou alterar `accounts`.
- Não use `access_level = -100` para staff, pois esse nível é usado como banimento.
- Mantenha o token do Mercado Pago fora de repositórios públicos.
- Configure o segredo HWID por variável de ambiente, não pelo valor padrão.

O `.htaccess` atual já inclui:

- `Options -Indexes`
- bloqueio de `config.php`, `db.php`, `phpinfo.php` e `.sql`
- bloqueio de acesso a `data/`, `includes/`, `logs/`, `partials/` e `sql/`

## Problemas comuns

### Tela de erro de conexão

Verifique `config.php`, bloco `db`, e confirme se o usuário do banco tem permissão no banco L2J.

### Login não funciona para conta antiga

Provável falta de `accounts.password_site`. Contas criadas pelo site têm esse campo. Contas antigas precisam de migração/reset manual.

### Admin recebe "Acesso restrito ao Admin/GM."

Confirme:

```sql
SELECT login, access_level
FROM accounts
WHERE login = 'sua_conta';
```

O nível precisa estar em `config.php`, `admin.allowed_access_levels`.

### Doação Pix não credita saldo

Verifique:

- Token Mercado Pago válido.
- Webhook HTTPS correto.
- `mercadopago_webhook.php` acessível publicamente.
- Tabela `site_donations`.
- Logs em `site_log`.
- Status do pagamento no Mercado Pago.

### Mercado de personagens não finaliza compra

Verifique:

- `site_character_market`.
- Webhook Mercado Pago.
- Personagem ainda na conta escrow.
- `buyer_account` preenchido.
- `mp_status` aprovado.

### Transferência de saldo não entrega item

Verifique:

- `coin_transfer.item_id`.
- Tabela `items`.
- Personagem offline, se `require_offline_target` estiver `true`.
- Saldo suficiente em `accounts.balance`.

### Saque Pix não aparece no admin

Verifique:

- `site_balance_withdrawals`.
- `balance_withdrawal.enabled`.
- Se o pedido ficou `pending`.
- Se a conta admin realmente tem acesso ao painel.

### Bosses sem nome

Importe `sql/site_bosses.sql`. A tabela `site_bosses` mapeia o ID do boss para nome e nível.

### Status LOGIN/GAME sempre offline

Atualize `server_status.status` e `server_status.last_heartbeat`. O site considera online apenas quando `status='ONLINE'` e o heartbeat é recente.

## Créditos e licença

Este projeto está sob a licença presente em `LICENSE`.

Personalize nome, domínio, imagens, links sociais, rates, downloads e textos em `config.php`, `assets/` e nas páginas PHP conforme o seu servidor.
