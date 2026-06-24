<?php
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

return [
    'site' => [
        'name' => 'L2Elysian',
        'base_url' => 'https://L2Elysian.com.br',
		'owner' => 'L2Elysian',
		'discord' => 'https://discord.gg/userId',
		'whatsapp_link' => 'https://wa.me/5564984083891?text=Ol%C3%A1%21%20Preciso%20de%20suporte%20no%20Lineage%202%20Dev.',
  		'facebook' => 'https://www.facebook.com/JuvenilJ/',
		
    ],
	    'hwid_monitor' => [
        'client_secret' => getenv('BAN_L2JDEV_2070')
            ?: 'BAN_L2JDEV_2070',
        'online_timeout_seconds' => 120,
    ],
	
	
	'character_market' => [
    'enabled' => true,

    // Usa o mesmo token/webhook do bloco donation quando vazio.
    'mercadopago_access_token' => '',

    // URL pública do webhook. Precisa ser HTTPS em produção.
    'webhook_url' => 'https://L2Elysian.com.br/mercadopago_webhook.php',


    // Venda de personagem.
    'min_price' => 1.00,
    'max_price' => 5000.00,
    'fee_percent' => 10, // taxa do servidor. Ex.: venda R$100, vendedor recebe 90 de saldo site.
    'seller_credit_per_real' => 1, // 1 real aprovado = 1 saldo no site antes da taxa.

    // Segurança.
    'require_offline' => true,
    'allow_buy_own_listing' => false,
    'escrow_account_prefix' => '__market_sale__',
    'pix_expiration_minutes' => 3600,
],


	'donation' => [
    'enabled' => true,

    // Mercado Pago: coloque seu Access Token de PRODUÇÃO aqui.
    // Exemplo: APP_USR-xxxxxxxxxxxxxxxx
    'mercadopago_access_token' => 'APP_USR-790329947985852-030903-b64926c09b74b8fc10a498fc41970b7d-768411501',

    // URL pública do webhook. Precisa ser HTTPS em produção.
    'webhook_url' => 'https://L2Elysian.com.br/mercadopago_webhook.php',

    // Produto
    'ticket_name' => 'Tickts Donate',
    'ticket_price' => 5.00,
    'coin_name' => 'Coins',

    // A moeda do jogo não tem divisão.
    // 1 ticket de R$ 5 = 5 Coins. Ex: R$ 100 = 100 Coins + 5% = 105 Coins.
    'coins_per_real' => 5,
    'bonus_min_amount' => 100.00,
    'bonus_percent' => 20,

    // Quantidade mínima/máxima de tickets por pagamento.
    'min_tickets' => 1,
    'max_tickets' => 200,

    // Validade do Pix em minutos.
    'pix_expiration_minutes' => 30,

    // E-mail técnico do pagador quando a conta do jogo não tem e-mail cadastrado.
    'payer_email_domain' => 'l2elysian.@gmail.com',
],

'coin_transfer' => [
    'enabled' => true,

    // Item que será entregue dentro do jogo.
    // Configure aqui o ID real do item stackable no seu servidor.
    'item_id' => 4037,
    'item_name' => 'Tickts Donate',

    // Conversão: 1 balance do site = 1 item no jogo.
    'site_balance_per_item' => 1,

    // Limites por transferência.
    'min_amount' => 1,
    'max_amount' => 100000,

    // Segurança:
    // true = só entrega para personagem offline. Recomendado.
    // Inserir item direto no banco em personagem online pode gerar inconsistência.
    'require_offline_target' => true,

    // Permitir enviar para personagem de outra conta pelo nome.
    'allow_send_to_other_character' => true,
],

'character_rename' => [
    'enabled' => true,

    // Custo em saldo do site para trocar o nome de um personagem.
    'cost' => 10,

    // Padrao L2OFF simples: comeca com letra e usa apenas letras/numeros.
    'min_length' => 3,
    'max_length' => 16,

    // Recomendado: trocar nick apenas com personagem offline.
    'require_offline' => true,
],

'balance_withdrawal' => [
    // Liga/desliga o painel de saque Pix.
    'enabled' => true,

    // Se true, remove os cards normais de saldo e o bloco de transferir saldo para o jogo.
    // O saldo continua aparecendo dentro do painel de saque para o jogador saber quanto pode solicitar.
    'hide_site_balance' => false,

    // Nome exibido para o saldo do site.
    'coin_name' => 'Coins',

    // Conversao usada no saque: quantos saldos do site equivalem a R$ 1,00.
    // Ex.: se R$ 1,00 compra 5 Coins, deixe 5.
    'site_balance_per_real' => 5,

    // Limites em reais por solicitacao de saque.
    'min_reais' => 5.00,
    'max_reais' => 500.00,

    // false = uma solicitacao pendente por conta. Recomendado para evitar duplicidade.
    'allow_multiple_pending' => false,

    // Tenta criar a tabela automaticamente no primeiro envio, caso o usuario do banco permita.
    'auto_create_table' => true,

    // Payout automatico:
    // O Mercado Pago mostra payouts nos relatorios, mas a documentacao publica nao expoe
    // um endpoint simples para enviar Pix para qualquer chave. Deixe desligado ate ter
    // um endpoint/contrato oficial habilitado para sua conta.
    'payout_api' => [
        'enabled' => false,
        'endpoint' => '',
        'access_token' => '',
        'timeout' => 20,
    ],
],

'admin' => [
    // 1 = Admin, 2 = GM.
    'allowed_access_levels' => [1, 2],
],

	'debug' => [
        'enabled' => false,                 // false em produção final
        'log_file' => __DIR__ . '/logs/debug.log',
        'display_errors' => false,          // false em produção final
    ],

    'request' => [
        // IPs/CIDRs de proxies confiaveis. Somente quando REMOTE_ADDR estiver aqui
        // o site usa CF-Connecting-IP/X-Forwarded-For/X-Real-IP.
        'trusted_proxies' => [
            '127.0.0.1',
            '::1',
        ],
    ],

    'ranking' => [
        'limit' => 5,
		
    ],
	
	'siege' => [
        'limit' => 1,
		
    ],
	
	'news' => [
        'limit' => 5,
		
    ],
	
	
	'raid' => [
        'limitPage' => 5,
		'limitlevel' => 60,
    ],
	
	'suffix' => [
		'enabled' => true,          // se false: não mostra checkbox nem select e nunca usa sufixo
		'optional' => true,         // se true: checkbox aparece e usuário escolhe usar ou não
		'default_use' => true,     // estado inicial do checkbox (marcado ou não)
	
		// opções permitidas
		'options' => [
		'BR'   => 'br',
		'MAIN' => 'main',
		'VIP'  => 'vip',
		],
	],
  
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'l2jdb',
        'user' => 'root',
        'pass' => 'root',
    ],

    // =========================
    // SERVERS (STATUS / UI)
    // =========================
    'servers' => [
        // Host usado para o TESTE de porta (ideal: IP interno/localhost se o site estiver na mesma máquina)
        'check_host' => '127.0.0.1',

        // Host exibido para o usuário (ideal: domínio ou IP público)
        'display_host' => '127.0.0.1',

        'login' => [
            'port' => 2106,
            'name' => 'Login Server',
        ],
        'game' => [
            'port' => 7777,
            'name' => 'Game Server',
        ],

        // timeout do teste de porta (segundos)
        'timeout' => 0.6,
    ],
	
	'rates' => [
        // Host usado para o TESTE de porta (ideal: IP interno/localhost se o site estiver na mesma máquina)
        'xp' => '500',

        // Host exibido para o usuário (ideal: domínio ou IP público)
        'sp' => '500',
		'adena' => '10',
		'drop' => '5',
		'enchant_min' => '3',
		'enchant_max' => '25',

    ],
		'downloads' => [
		'title' => 'Downloads Oficiais',
		'subtitle' => 'Interlude clássico (2003–2006) com infraestrutura moderna em 2026. Baixe, instale e jogue.',
		
		// Recomendado: use links diretos (CDN, Google Drive direto, Mega, etc.)
		'items' => [
			[
				'id' => 'updater',
				'name' => 'LineageII.exe (Recomendado)',
				'desc' => 'Instala e mantém seu client sempre atualizado automaticamente.',
				'tag'  => 'Crie uma pasta adicione o launcher dentro e rode LineageII.exe',
				'size' => '≈ 4 MB',
				'url'  => 'https://lineageii.com.br/LineageII.exe',
				'icon' => '⬇', // pode trocar depois
				'primary' => true,
			] 
		],
	
		// Pré-requisitos (links opcionais)
		'requirements' => [
			[
				'name' => 'DirectX 9.0c',
				'desc' => 'Melhor compatibilidade para Interlude em PCs modernos.',
				'url'  => 'https://www.microsoft.com/en-us/download/details.aspx?id=8109',
			],
			[
				'name' => 'Microsoft Visual C++ (x86)',
				'desc' => 'Pacotes redistribuíveis necessários em alguns sistemas.',
				'url'  => 'https://learn.microsoft.com/en-us/cpp/windows/latest-supported-vc-redist',
			],
		],
	
		// Checksums (opcional)
		'checksums' => [
			// 'client' => ['sha256' => '...', 'md5' => '...'],
		],
	
		// Notas rápidas
		'notes' => [
			'Extraia o jogo em uma pasta fora de “Arquivos de Programas”. Ex.: C:\Games\Lineage2Detona',
			'Execute o updater como Administrador na primeira vez (Windows).',
			'Adicione a pasta do jogo como exceção no antivírus caso haja falso-positivo.',
		],
	],
	
];
