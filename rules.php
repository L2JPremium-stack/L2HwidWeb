<?php
// ===== bootstrap =====
date_default_timezone_set('America/Sao_Paulo');
session_start();

$config = require __DIR__ . '/config.php';
require 'db.php';

if (file_exists(__DIR__ . '/includes/logger.php')) {
    require __DIR__ . '/includes/logger.php';
}

ini_set('display_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
ini_set('display_startup_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
if (!empty($config['debug']['enabled'])) {
    error_reporting(E_ALL);
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';
$discord  = $config['site']['discord'] ?? null;
$whats    = $config['site']['whatsapp_link'] ?? null;

$rules = [
    [
        'num' => '01',
        'title' => 'Conduta e Comunidade',
        'icon' => '👥',
        'items' => [
            '<strong>Respeito:</strong> proibido racismo, xenofobia, homofobia, assédio, ameaças, perseguição e discurso de ódio.',
            '<strong>Doxxing:</strong> proibido expor informações pessoais de terceiros, mesmo “como brincadeira”.',
            '<strong>Spam/Flood:</strong> proibido spam, propaganda não autorizada e flood em chats públicos.',
            '<strong>Impersonação:</strong> proibido se passar por Staff, GM, streamers ou outros jogadores.',
            '<strong>Conteúdo ilegal:</strong> qualquer conteúdo ilegal resulta em banimento imediato.',
        ],
        'note' => 'O Staff pode aplicar sanções para proteger a comunidade, mesmo em casos não previstos explicitamente.'
    ],
    [
        'num' => '02',
        'title' => 'Fair Play e Anti-Cheat',
        'icon' => '🛡️',
        'items' => [
            '<strong>Bot/Macro/Automação:</strong> proibido qualquer bot, macro, autoclicker, script ou automação não autorizada.',
            '<strong>Cheats/Hacks:</strong> proibido uso de cheat engine, injeção de DLL, mod menu, edits e ferramentas similares.',
            '<strong>Exploit/Bug abuse:</strong> explorar falhas para vantagem é proibido. Bugs devem ser reportados.',
            '<strong>Packet/Inject:</strong> qualquer tentativa de manipulação de pacotes, bypass ou automação via cliente modificado é proibida.',
            '<strong>Multi-box:</strong> permitido ou proibido conforme política do servidor. Se permitido, limites e regras serão aplicados.',
        ],
        'warn' => 'Dica: se você tiver dúvidas sobre um programa/macro, pergunte no suporte antes de usar.'
    ],
    [
        'num' => '03',
        'title' => 'Economia, Trades e Segurança',
        'icon' => '💰',
        'items' => [
            '<strong>Golpes:</strong> golpes e fraudes em trades podem resultar em punição.',
            '<strong>Trades oficiais:</strong> use sistemas oficiais do jogo, como trade window e private store.',
            '<strong>RMT:</strong> compra/venda de adena, itens ou conta por dinheiro fora do servidor pode ser punida.',
            '<strong>Conta:</strong> você é responsável por sua conta, senha e segurança do seu computador.',
        ],
        'note' => 'O servidor pode aplicar rollback de itens/moedas em caso de exploração, fraude, duplicação ou comprometimento do ambiente.'
    ],
    [
        'num' => '04',
        'title' => 'Doações, Loja e Reembolsos',
        'icon' => '🏦',
        'intro' => 'O servidor é mantido por custos de infraestrutura, rede, proteção, serviços e manutenção. Contribuições financeiras são consideradas doações voluntárias para manutenção do projeto.',
        'items' => [
            '<strong>Sem reembolso:</strong> doações são não reembolsáveis, inclusive em casos de punição, desistência, wipe, rollback ou mudança de economia.',
            '<strong>Benefícios digitais:</strong> itens, coins e benefícios são digitais e podem ser ajustados por balanceamento.',
            '<strong>Chargeback:</strong> contestação/chargeback pode gerar banimento e bloqueio do acesso por segurança.',
            '<strong>Entregas:</strong> prazos podem variar; em caso de falhas, o suporte analisará logs e comprovantes.',
        ],
        'success' => 'Transparência: doações ajudam diretamente na manutenção do dedicado, anti-DDoS, backups e melhorias do servidor.'
    ],
    [
        'num' => '05',
        'title' => 'Estabilidade, Manutenção e Infraestrutura',
        'icon' => '⚙️',
        'items' => [
            '<strong>Manutenção:</strong> podem ocorrer manutenções programadas ou emergenciais para garantir estabilidade e segurança.',
            '<strong>Interrupções:</strong> quedas por rede, datacenter, DDoS, energia ou terceiros podem ocorrer.',
            '<strong>Backups:</strong> rotinas de segurança existem, mas não garantem recuperação total em 100% dos cenários extremos.',
            '<strong>Wipe/Rollback:</strong> pode ser necessário em caso de exploit grave, duplicação, corrupção de dados ou eventos críticos.',
        ],
        'note' => 'Ao jogar, você aceita que serviços online podem sofrer instabilidades eventuais.'
    ],
    [
        'num' => '06',
        'title' => 'Punições e Aplicação',
        'icon' => '⚖️',
        'intro' => 'As punições variam conforme gravidade e reincidência:',
        'items' => [
            '<strong>Advertência:</strong> para infrações leves e primeira ocorrência.',
            '<strong>Mute:</strong> para spam, ofensas e conduta em chat.',
            '<strong>Bloqueio temporário:</strong> para infrações moderadas ou suspeitas em investigação.',
            '<strong>Banimento:</strong> para cheats, bots, exploit, doxxing, ameaças, fraude e reincidência.',
            '<strong>Rollback/remoção de itens:</strong> quando necessário para restaurar integridade da economia.',
        ],
        'meta' => [
            'Provas' => 'Logs / prints / vídeos / auditoria',
            'Decisão' => 'Staff pode ser final',
        ]
    ],
    [
        'num' => '07',
        'title' => 'Privacidade e Logs',
        'icon' => '🔐',
        'items' => [
            '<strong>Logs técnicos:</strong> registramos IP, ações de segurança, tentativas de login e eventos de auditoria para proteção do serviço.',
            '<strong>Compartilhamento:</strong> não vendemos dados; podemos compartilhar informações apenas quando exigido por lei ou para mitigar fraude/ataques.',
            '<strong>Cliente:</strong> softwares de proteção podem coletar informações técnicas do ambiente para anti-cheat.',
        ]
    ],
    [
        'num' => '08',
        'title' => 'Disposições Finais',
        'icon' => '📜',
        'items' => [
            'As regras podem ser atualizadas para manter o equilíbrio e segurança do servidor.',
            'Não conhecer as regras não isenta o jogador de punições.',
            'Em caso de dúvida, procure o suporte antes de tomar qualquer ação.',
        ]
    ],
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName) ?> - Regras</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Regras oficiais, fair play e termos de conduta do servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="rules-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

<section class="hero-banner rules-hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <span class="hero-chronicle">FAIR PLAY & COMUNIDADE</span>
    <h1 class="hero-title">Regras do Servidor</h1>
    <p class="hero-subtitle">
      Ao jogar no <strong><?= htmlspecialchars($siteName) ?></strong>, você concorda com as regras abaixo. Elas existem para manter a comunidade segura, competitiva e justa.
    </p>
    <div class="hero-buttons">
      <a href="register.php" class="btn primary-gradient-btn">Criar Conta</a>
      <a href="download.php" class="btn secondary-outline-btn">Baixar Jogo</a>
    </div>
  </div>
</section>

<section class="hero-info rules-shell">
  <div class="hero-info-inner">

    <div class="rate-cards-grid rules-summary-grid">
      <div class="rate-card">
        <div class="rate-icon">📌</div>
        <div class="rate-details">
          <span class="rate-title">Aplicação</span>
          <span class="rate-value text-glow">Todos</span>
        </div>
      </div>

      <div class="rate-card highlighted">
        <div class="rate-icon">⚔️</div>
        <div class="rate-details">
          <span class="rate-title">Versão</span>
          <span class="rate-value">Interlude</span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🛡️</div>
        <div class="rate-details">
          <span class="rate-title">Política</span>
          <span class="rate-value">Fair Play</span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🔄</div>
        <div class="rate-details">
          <span class="rate-title">Atualizações</span>
          <span class="rate-value text-glow">Sem aviso</span>
        </div>
      </div>
    </div>

    <section class="home-grid rules-grid">
      <?php foreach ($rules as $rule): ?>
        <article class="panel-card glass-card rule-card">
          <div class="card-glow"></div>

          <div class="rule-card-head">
            <div class="rule-icon-wrap">
              <span class="rule-icon"><?= htmlspecialchars($rule['icon']) ?></span>
              <span class="rule-num"><?= htmlspecialchars($rule['num']) ?></span>
            </div>
            <div>
              <span class="rule-kicker">Regra <?= htmlspecialchars($rule['num']) ?></span>
              <h3><?= htmlspecialchars($rule['title']) ?></h3>
            </div>
          </div>

          <?php if (!empty($rule['intro'])): ?>
            <p class="rule-intro"><?= $rule['intro'] ?></p>
          <?php endif; ?>

          <ul class="feature-list rules-list">
            <?php foreach ($rule['items'] as $item): ?>
              <li>
                <span class="feat-bullet">◆</span>
                <span class="feat-text"><?= $item ?></span>
              </li>
            <?php endforeach; ?>
          </ul>

          <?php if (!empty($rule['note'])): ?>
            <div class="rule-note"><?= htmlspecialchars($rule['note']) ?></div>
          <?php endif; ?>

          <?php if (!empty($rule['warn'])): ?>
            <div class="rule-alert warn"><?= htmlspecialchars($rule['warn']) ?></div>
          <?php endif; ?>

          <?php if (!empty($rule['success'])): ?>
            <div class="rule-alert success"><?= htmlspecialchars($rule['success']) ?></div>
          <?php endif; ?>

          <?php if (!empty($rule['meta']) && is_array($rule['meta'])): ?>
            <div class="rule-status-box">
              <?php foreach ($rule['meta'] as $label => $value): ?>
                <div class="status-row">
                  <span class="label"><?= htmlspecialchars($label) ?></span>
                  <span class="value"><?= htmlspecialchars($value) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>

      <article class="panel-card glass-card panel-full rules-support-card">
        <div class="card-glow"></div>
        <h3>Precisa de ajuda?</h3>
        <p>Antes de usar qualquer programa, macro ou recurso duvidoso, fale com o suporte. É melhor perguntar antes do que arriscar sua conta.</p>
        <div class="rules-actions">
          <?php if ($discord): ?>
            <a href="<?= htmlspecialchars($discord) ?>" target="_blank" rel="noopener" class="btn primary-gradient-btn">Discord</a>
          <?php endif; ?>

          <?php if ($whats): ?>
            <a href="<?= htmlspecialchars($whats) ?>" target="_blank" rel="noopener" class="btn secondary-outline-btn">WhatsApp</a>
          <?php endif; ?>

          <a href="panel.php" class="btn secondary-outline-btn">Painel do Usuário</a>
        </div>
      </article>
    </section>

  </div>
</section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
/* Ajustes apenas da página de regras, mantendo a identidade da index/painel */
.rules-hero-banner .hero-title { font-size: clamp(44px, 7vw, 92px); }
.rules-shell { margin-top: 0; }
.rules-shell .hero-info-inner { width: min(1180px, calc(100% - 32px)); margin: 0 auto; }
.rules-summary-grid { margin-bottom: 28px; }
.rules-grid { align-items: start; }
.rules-grid .panel-full { grid-column: 1 / -1; }
.rule-card { min-height: auto; }
.rule-card-head {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-bottom: 16px;
}
.rule-icon-wrap {
  width: 58px;
  height: 58px;
  border-radius: 18px;
  display: grid;
  place-items: center;
  position: relative;
  flex: 0 0 58px;
  background: linear-gradient(180deg, rgba(240,138,60,.20), rgba(208,74,47,.11));
  border: 1px solid rgba(255, 196, 107, .22);
  box-shadow: 0 12px 30px rgba(0,0,0,.32), 0 0 22px rgba(240,138,60,.10);
}
.rule-icon { font-size: 24px; line-height: 1; }
.rule-num {
  position: absolute;
  right: -7px;
  bottom: -7px;
  min-width: 28px;
  height: 24px;
  padding: 0 7px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  font-weight: 900;
  color: #fff7ed;
  background: linear-gradient(135deg, #e65100, #ff5722);
  border: 1px solid rgba(255,255,255,.14);
  box-shadow: 0 8px 18px rgba(230,81,0,.30);
}
.rule-kicker {
  display: block;
  margin-bottom: 3px;
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--accent-3);
  opacity: .9;
}
.rule-card h3 { margin: 0; }
.rule-intro {
  margin-top: -4px;
  margin-bottom: 16px;
  color: #d7c7b7;
  line-height: 1.55;
}
.rules-list .feat-bullet {
  color: var(--accent-2);
  text-shadow: 0 0 12px rgba(240,138,60,.65);
  font-size: 12px;
  margin-top: 3px;
}
.rules-list .feat-text { color: #e6e9f0; }
.rule-note,
.rule-alert,
.rule-status-box {
  margin-top: 16px;
  border-radius: 14px;
  padding: 13px 15px;
  font-size: 13px;
  line-height: 1.45;
}
.rule-note {
  background: rgba(0,0,0,.20);
  border: 1px solid rgba(255,255,255,.07);
  color: #d7c7b7;
}
.rule-alert.warn {
  background: rgba(255,140,0,.10);
  color: #ffdf9f;
  border: 1px solid rgba(255,140,0,.22);
}
.rule-alert.success {
  background: rgba(76,255,154,.10);
  color: #bfffe0;
  border: 1px solid rgba(76,255,154,.16);
}
.rule-status-box {
  background: rgba(0,0,0,.22);
  border: 1px solid rgba(255,255,255,.07);
}
.rule-status-box .status-row {
  display: flex;
  justify-content: space-between;
  gap: 14px;
  padding: 8px 0;
  border-bottom: 1px solid rgba(255,255,255,.06);
}
.rule-status-box .status-row:last-child { border-bottom: 0; }
.rule-status-box .label {
  color: #a99480;
  font-size: 12px;
  font-weight: 800;
  text-transform: uppercase;
}
.rule-status-box .value {
  color: #fff7ed;
  font-size: 13px;
  font-weight: 800;
  text-align: right;
}
.rules-support-card p { max-width: 780px; }
.rules-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 18px;
}
.rules-actions .btn {
  width: auto;
  min-width: 180px;
}
@media (max-width: 720px) {
  .rules-hero-banner .hero-title { font-size: 40px; }
  .rules-shell .hero-info-inner { width: min(100% - 20px, 1180px); }
  .rule-card-head { align-items: flex-start; }
  .rules-actions .btn { width: 100%; }
  .rule-status-box .status-row { flex-direction: column; gap: 4px; }
  .rule-status-box .value { text-align: left; }
}
</style>

</body>
</html>
