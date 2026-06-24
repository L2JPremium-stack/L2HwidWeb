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
$limitTop = max(1, (int)($config['ranking']['limit'] ?? 10));

function safeRows(PDO $pdo, string $sql): array
{
    try {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function fmtAmount($value): string
{
    return number_format((float)($value ?? 0), 0, ',', '.');
}

/* =========================
   CONSULTAS
========================= */
$topPvp = safeRows($pdo, "
    SELECT char_name, level, pvpkills
    FROM characters
    ORDER BY pvpkills DESC, level DESC
    LIMIT {$limitTop}
");

$topPk = safeRows($pdo, "
    SELECT char_name, level, pkkills
    FROM characters
    ORDER BY pkkills DESC, level DESC
    LIMIT {$limitTop}
");

$topLevel = safeRows($pdo, "
    SELECT char_name, level
    FROM characters
    ORDER BY level DESC, lastAccess ASC
    LIMIT {$limitTop}
");

$topAdena = safeRows($pdo, "
    SELECT c.char_name, SUM(i.count) AS amount
    FROM items i
    JOIN characters c ON c.obj_id = i.owner_id
    WHERE i.item_id = 57
    GROUP BY c.obj_id
    ORDER BY amount DESC
    LIMIT {$limitTop}
");

$topGold = safeRows($pdo, "
    SELECT c.char_name, SUM(i.count) AS amount
    FROM items i
    JOIN characters c ON c.obj_id = i.owner_id
    WHERE i.item_id = 3470
    GROUP BY c.obj_id
    ORDER BY amount DESC
    LIMIT {$limitTop}
");

$topJewels = safeRows($pdo, "
    SELECT c.char_name, SUM(i.count) AS amount
    FROM items i
    JOIN characters c ON c.obj_id = i.owner_id
    WHERE i.item_id IN (6656, 6657, 6658, 6659, 6660, 6661, 6662, 8191)
    GROUP BY c.obj_id
    ORDER BY amount DESC
    LIMIT {$limitTop}
");

$topClanRep = safeRows($pdo, "
    SELECT clan_name, reputation_score
    FROM clan_data
    ORDER BY reputation_score DESC
    LIMIT {$limitTop}
");

$topClanSkills = safeRows($pdo, "
    SELECT cd.clan_name, COUNT(cs.skill_id) AS skills
    FROM clan_skills cs
    JOIN clan_data cd ON cd.clan_id = cs.clan_id
    GROUP BY cs.clan_id
    ORDER BY skills DESC
    LIMIT {$limitTop}
");

$rankingCards = [
    [
        'title' => 'Classificação PvP',
        'icon' => '🏆',
        'desc' => 'Jogadores com mais vitórias em combate.',
        'rows' => $topPvp,
        'name_key' => 'char_name',
        'value_key' => 'pvpkills',
        'value_label' => 'PvP',
        'format' => 'number',
    ],
    [
        'title' => 'Classificação PK',
        'icon' => '☠️',
        'desc' => 'Jogadores com maior pontuação PK.',
        'rows' => $topPk,
        'name_key' => 'char_name',
        'value_key' => 'pkkills',
        'value_label' => 'PK',
        'format' => 'number',
    ],
    [
        'title' => 'Classificação Level',
        'icon' => '⭐',
        'desc' => 'Personagens mais evoluídos do servidor.',
        'rows' => $topLevel,
        'name_key' => 'char_name',
        'value_key' => 'level',
        'value_label' => 'Level',
        'format' => 'number',
    ],
    [
        'title' => 'Classificação Adena',
        'icon' => '💰',
        'desc' => 'Maiores fortunas em Adena.',
        'rows' => $topAdena,
        'name_key' => 'char_name',
        'value_key' => 'amount',
        'value_label' => 'Adena',
        'format' => 'amount',
    ],
    [
        'title' => 'Classificação Gold Bar',
        'icon' => '🥇',
        'desc' => 'Ranking por quantidade de Gold Bar.',
        'rows' => $topGold,
        'name_key' => 'char_name',
        'value_key' => 'amount',
        'value_label' => 'Gold Bar',
        'format' => 'amount',
    ],
    [
        'title' => 'Classificação Jewels',
        'icon' => '💎',
        'desc' => 'Ranking por jewels e itens especiais.',
        'rows' => $topJewels,
        'name_key' => 'char_name',
        'value_key' => 'amount',
        'value_label' => 'Jewels',
        'format' => 'amount',
    ],
    [
        'title' => 'Clan Reputação',
        'icon' => '🏰',
        'desc' => 'Clans com maior reputação.',
        'rows' => $topClanRep,
        'name_key' => 'clan_name',
        'value_key' => 'reputation_score',
        'value_label' => 'Rep.',
        'format' => 'amount',
    ],
    [
        'title' => 'Clan Skills',
        'icon' => '📜',
        'desc' => 'Clans com mais skills registradas.',
        'rows' => $topClanSkills,
        'name_key' => 'clan_name',
        'value_key' => 'skills',
        'value_label' => 'Skills',
        'format' => 'number',
    ],
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName) ?> - Ranking</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Ranking oficial do servidor <?= htmlspecialchars($siteName) ?>: PvP, PK, Level, Adena, Gold Bar, Jewels e Clans.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="ranking-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

<section class="hero-banner ranking-hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <span class="hero-chronicle">HALL DA FAMA</span>
    <h1 class="hero-title">Ranking</h1>
    <p class="hero-subtitle">
      Acompanhe os melhores jogadores e clans do <?= htmlspecialchars($siteName) ?> em tempo real.
    </p>
    <div class="hero-buttons">
      <a href="register.php" class="btn primary-gradient-btn">Criar Conta</a>
      <a href="panel.php" class="btn secondary-outline-btn">Painel User</a>
    </div>
  </div>
</section>

<section class="hero-info ranking-shell">
  <div class="hero-info-inner">

    <div class="rate-cards-grid ranking-summary-grid">
      <div class="rate-card highlighted">
        <div class="rate-icon">🏆</div>
        <div class="rate-details">
          <span class="rate-title">Categorias</span>
          <span class="rate-value"><?= count($rankingCards) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">📋</div>
        <div class="rate-details">
          <span class="rate-title">Limite por Ranking</span>
          <span class="rate-value text-glow">Top <?= (int)$limitTop ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">⚔️</div>
        <div class="rate-details">
          <span class="rate-title">Foco</span>
          <span class="rate-value">PvP / PK</span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🏰</div>
        <div class="rate-details">
          <span class="rate-title">Clans</span>
          <span class="rate-value text-glow">Reputação</span>
        </div>
      </div>
    </div>

    <section class="home-grid ranking-grid">
      <?php foreach ($rankingCards as $card): ?>
        <div class="panel-card glass-card ranking-card">
          <div class="card-glow"></div>
          <div class="ranking-card-head">
            <div>
              <h3><span class="ranking-title-icon"><?= htmlspecialchars($card['icon']) ?></span><?= htmlspecialchars($card['title']) ?></h3>
              <p><?= htmlspecialchars($card['desc']) ?></p>
            </div>
            <span class="ranking-badge">Top <?= (int)$limitTop ?></span>
          </div>

          <div class="ranking-list-modern">
            <?php if (empty($card['rows'])): ?>
              <div class="ranking-empty">Nenhum registro encontrado.</div>
            <?php else: ?>
              <?php foreach ($card['rows'] as $i => $r): ?>
                <?php
                  $position = $i + 1;
                  $badgeClass = $position === 1 ? 'gold' : ($position === 2 ? 'silver' : ($position === 3 ? 'bronze' : ''));
                  $name = $r[$card['name_key']] ?? '-';
                  $rawValue = $r[$card['value_key']] ?? 0;
                  $value = $card['format'] === 'amount' ? fmtAmount($rawValue) : number_format((int)$rawValue, 0, ',', '.');
                ?>
                <div class="ranking-row-modern">
                  <span class="rank-badge <?= htmlspecialchars($badgeClass) ?>"><?= $position ?></span>
                  <span class="ranking-player-name"><?= htmlspecialchars($name) ?></span>
                  <span class="ranking-player-value"><?= htmlspecialchars($value) ?> <small><?= htmlspecialchars($card['value_label']) ?></small></span>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>

    <div class="ranking-actions">
      <a href="index.php" class="btn secondary-outline-btn">Voltar para Home</a>
      <a href="download.php" class="btn primary-gradient-btn">Baixar Jogo</a>
    </div>

  </div>
</section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
/* Ajustes da página de ranking usando a base visual da index/painel */
.ranking-hero-banner .hero-title { font-size: clamp(48px, 8vw, 96px); }
.ranking-shell { margin-top: 0; }
.ranking-shell .hero-info-inner { width: min(1180px, calc(100% - 32px)); margin: 0 auto; }
.ranking-summary-grid { margin-bottom: 28px; }
.ranking-grid { align-items: start; }
.ranking-card { min-height: auto; }
.ranking-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
.ranking-card-head h3 { margin: 0 0 6px; display: flex; align-items: center; gap: 8px; }
.ranking-card-head p { margin: 0; color: #d7c7b7; opacity: .86; font-size: 13px; line-height: 1.45; }
.ranking-title-icon { filter: drop-shadow(0 0 10px rgba(240,138,60,.45)); }
.ranking-badge { flex: 0 0 auto; font-size: 11px; font-weight: 900; text-transform: uppercase; letter-spacing: .6px; color: #ffd699; padding: 6px 10px; border-radius: 999px; border: 1px solid rgba(255,140,0,.24); background: rgba(255,140,0,.09); }
.ranking-list-modern { display: flex; flex-direction: column; gap: 10px; }
.ranking-row-modern { display: grid; grid-template-columns: 34px 1fr auto; align-items: center; gap: 12px; padding: 11px 12px; border-radius: 12px; background: rgba(0,0,0,.22); border: 1px solid rgba(255,255,255,.045); transition: transform .18s ease, border-color .18s ease, background .18s ease; }
.ranking-row-modern:hover { transform: translateX(4px); background: rgba(0,0,0,.32); border-color: rgba(255,140,0,.18); }
.ranking-player-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #fff; font-weight: 800; font-size: 13px; }
.ranking-player-value { color: var(--text-primary-color); font-weight: 900; font-size: 13px; white-space: nowrap; }
.ranking-player-value small { color: #d7c7b7; opacity: .75; font-weight: 700; margin-left: 3px; }
.ranking-empty { padding: 18px; border-radius: 12px; text-align: center; color: #d7c7b7; background: rgba(0,0,0,.18); border: 1px solid rgba(255,255,255,.05); }
.ranking-actions { display: flex; justify-content: center; gap: 12px; margin-top: 28px; flex-wrap: wrap; }
.ranking-actions .btn { width: auto; min-width: 180px; }
@media (max-width: 720px) {
  .ranking-hero-banner .hero-title { font-size: 44px; }
  .ranking-shell .hero-info-inner { width: min(100% - 20px, 1180px); }
  .ranking-card-head { flex-direction: column; }
  .ranking-row-modern { grid-template-columns: 30px 1fr; }
  .ranking-player-value { grid-column: 2; justify-self: start; }
  .ranking-actions .btn { width: 100%; }
}
</style>

</body>
</html>
