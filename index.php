<?php
$config = $config ?? (file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : ['site'=>['name'=>'Lineage II Server']]);
$title  = $config['site']['name'] ?? 'Lineage II Server';
require 'db.php';
date_default_timezone_set('America/Sao_Paulo');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$isLogged = isset($_SESSION['user']);

function homeMarketPanelUrl(int $saleId): string
{
    return 'panel.php?market_sale=' . $saleId . '#market-sale-' . $saleId;
}

function homeMarketActionUrl(int $saleId, bool $isLogged): string
{
    $target = homeMarketPanelUrl($saleId);

    return $isLogged ? $target : 'login.php?next=' . urlencode($target);
}

$stmt = $pdo->query("
    SELECT server_type, status, last_heartbeat
    FROM server_status
");

$serverStatus = [
    'LOGIN' => ['status' => 'OFFLINE', 'last_heartbeat' => null],
    'GAME'  => ['status' => 'OFFLINE', 'last_heartbeat' => null]
];

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $type = strtoupper(trim($row['server_type'] ?? ''));
    if ($type === 'LOGIN' || $type === 'GAME') {
        $serverStatus[$type] = $row;
    }
}

$HEARTBEAT_LIMIT = 90;

function isServerOnline(array $row, int $limit): bool
{
    $status = strtoupper(trim($row['status'] ?? 'OFFLINE'));
    if ($status !== 'ONLINE')
        return false;

    $hbRaw = $row['last_heartbeat'] ?? null;
    if (!$hbRaw)
        return false;

    $hb = strtotime($hbRaw);
    if ($hb === false)
        return false;

    return (time() - $hb) <= $limit;
}

$loginName = $config['servers']['login']['name'] ?? 'Login Server';
$gameName  = $config['servers']['game']['name'] ?? 'Game Server';

$isLoginOnline = isServerOnline($serverStatus['LOGIN'], $HEARTBEAT_LIMIT);
$isGameOnline  = isServerOnline($serverStatus['GAME'],  $HEARTBEAT_LIMIT);

$loginClass = $isLoginOnline ? 'online' : 'offline';
$gameClass  = $isGameOnline  ? 'online' : 'offline';

$loginText  = $isLoginOnline ? 'Online' : 'Offline';
$gameText   = $isGameOnline  ? 'Online' : 'Offline';

/* =========================
   MÉTRICAS DO SERVIDOR
========================= */
$totalAccounts = (int)$pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn();
$totalChars    = (int)$pdo->query("SELECT COUNT(*) FROM characters")->fetchColumn();
$totalOnline   = 0;
try {
    $totalOnline = (int)$pdo->query("SELECT COUNT(*) FROM characters WHERE online = 1")->fetchColumn();
} catch (Exception $e) {
    // fallback
}

$newsHome = $pdo->query("
  SELECT id, title, category, tags, published_at
  FROM site_news
  WHERE is_published = 1
  ORDER BY is_pinned DESC, published_at DESC, id DESC
  LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$homeMarketEnabled = !empty($config['character_market']['enabled']);
$homeMarketListings = [];
$homeMarketTotal = 0;

if ($homeMarketEnabled) {
    try {
        $homeMarketTotal = (int)$pdo
            ->query("SELECT COUNT(*) FROM site_character_market WHERE status='listed'")
            ->fetchColumn();

        $homeMarketStmt = $pdo->query("
            SELECT
                m.id, m.char_name, m.price_amount, m.created_at,
                c.level, c.pvpkills, c.pkkills, c.nobless, c.hero, c.online, c.title
            FROM site_character_market m
            INNER JOIN characters c ON c.obj_Id = m.char_id
            WHERE m.status='listed'
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT 8
        ");
        $homeMarketListings = $homeMarketStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ignored) {
        $homeMarketListings = [];
        $homeMarketTotal = 0;
    }
}

function newsMetaLine(array $n): string {
  $dt = $n['published_at'] ? date('d/m/Y', strtotime($n['published_at'])) : '—';
  $cat = trim((string)($n['category'] ?? ''));
  $tags = trim((string)($n['tags'] ?? ''));

  $parts = [$dt];
  if ($cat !== '') $parts[] = $cat;
  if ($tags !== '') $parts[] = $tags;

  return implode(' • ', $parts);
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">

  <title><?= htmlspecialchars($title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- SEO básico -->
  <meta name="description" content="Servidor Lineage II Interlude (L2J) com foco em estabilidade, performance e experiência clássica. Eventos, ranking e comunidade ativa.">
  <meta name="keywords" content="Lineage 2, Lineage II, L2J, Interlude, MMORPG, server, private server, PvP, PvE, clan, siege, olympiad">
  <meta name="author" content="<?= htmlspecialchars($config['site']['owner'] ?? $title) ?>">

  <!-- Social preview (opcional) -->
  <meta property="og:title" content="<?= htmlspecialchars($title) ?>">
  <meta property="og:description" content="Lineage II Interlude (L2J) — servidor clássico, estável e com conteúdo.">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="pt_BR">
  <meta property="og:image" content="assets/img/DIVUL_OBT.png">

  <!-- ÍCONE / FAVICON -->
	<link rel="icon" href="/favicon.ico">
	<link rel="apple-touch-icon" href="/favicon.ico">
  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- CSS -->
  <link rel="stylesheet" href="assets/css/style.css?v=5.1">


  <!-- JS -->
  <script src="assets/js/app.js" defer></script>
</head>
<body>


<?php require __DIR__ . '/partials/header.php'; ?>

<main>

<!-- HERO BANNER -->
<section class="hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <h1 class="hero-title">L2 ELYSIAN</h1>
    <span class="hero-chronicle">INTERLUDE x500</span>
    <p class="hero-subtitle">Vivencie a era de ouro de Lineage II Interlude no servidor mais completo, estável e competitivo.</p>
    <div class="hero-buttons">
      <a href="register.php" class="btn primary-gradient-btn">Registro</a>
      <a href="panel.php" class="btn secondary-outline-btn">Painel User</a>

    </div>
  </div>
</section>

<!-- BLOCO DE INFO ABAIXO DO HERO -->
<section class="hero-info">
  <div class="hero-info-inner">
    <div class="rate-cards-grid">
      
      <div class="rate-card">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">XP Rate</span>
          <span class="rate-value text-glow">x<?= (int)($config['rates']['xp'] ?? 500) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M2 12h20M19 19l-5-5M5 5l5 5M19 5l-5 5M5 19l5-5"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">SP Rate</span>
          <span class="rate-value text-glow">x<?= (int)($config['rates']['sp'] ?? 500) ?></span>
        </div>
      </div>

      <div class="rate-card highlighted">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">Adena Rate</span>
          <span class="rate-value">x<?= (int)($config['rates']['adena'] ?? 10) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">Drop Rate</span>
          <span class="rate-value">x<?= (int)($config['rates']['drop'] ?? 5) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">Enchant Max</span>
          <span class="rate-value">+<?= (int)($config['rates']['enchant_max'] ?? 25) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">
          <svg viewBox="0 0 24 24" class="icon-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M4 19.5A2.5 2.5 0 0 0 6.5 22H20M4 19.5V3c0-1.1.9-2 2-2h14v16H6.5C5.7 17 5 17.7 5 18.5v1.5z"/></svg>
        </div>
        <div class="rate-details">
          <span class="rate-title">Crônica</span>
          <span class="rate-value text-glow">Interlude</span>
        </div>
      </div>

    </div>
  <!-- INFO GRID (o que um site L2 precisa) -->
  <section class="home-grid">

    <!-- SERVIDOR / FEATURES -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
        Recursos do Servidor
      </h3>
      <ul class="feature-list">
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          </span>
          <span class="feat-text"><strong>Interlude (L2J)</strong> com otimizações de performance e correções exclusivas.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 17.5L3 6V3h3l11.5 11.5M13 19l6-6M19 19l-3-3M5 19h3l11.5-11.5V5h-3L5 16.5V19z"/></svg>
          </span>
          <span class="feat-text"><strong>Eventos automáticos:</strong> TvT, CTF, DeathMatch diariamente.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          </span>
          <span class="feat-text"><strong>Proteções robustas:</strong> anti-bot e anti-inject ativos.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 22 8.5 17 21 7 21 2 8.5 12 2"/></svg>
          </span>
          <span class="feat-text"><strong>Sistema de VIP/AIO:</strong> regras transparentes e prazos claros.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          </span>
          <span class="feat-text"><strong>Economia controlada:</strong> farm equilibrado e progressão justa.</span>
        </li>
      </ul>
    </div>

    <!-- STATUS / UPTIME -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        Status do Servidor
      </h3>

      <div class="online-players-display">
        <div class="online-players-count">
          <span class="online-label">ONLINE PLAYERS</span>
          <span class="online-number"><?= number_format($totalOnline, 0, ',', '.') ?></span>
        </div>
        <div class="online-players-pulse">
          <span class="pulse-ring"></span>
          <span class="pulse-core"></span>
        </div>
      </div>

      <div class="status-monitor">
        <div class="status-device">
          <div class="status-info-row">
            <span class="status-name"><?= htmlspecialchars($loginName) ?></span>
            <span class="status-indicator <?= $loginClass ?>-glow">
              <span class="pulse-dot"></span>
              <?= $loginText ?>
            </span>
          </div>
        </div>

        <div class="status-device">
          <div class="status-info-row">
            <span class="status-name"><?= htmlspecialchars($gameName) ?></span>
            <span class="status-indicator <?= $gameClass ?>-glow">
              <span class="pulse-dot"></span>
              <?= $gameText ?>
            </span>
          </div>
        </div>
      </div>

      <div class="metric-meter-container">
        <div class="metric-meter-row">
          <div class="metric-meter-info">
            <span class="metric-label">Contas Criadas</span>
            <span class="metric-val"><?= number_format($totalAccounts, 0, ',', '.') ?></span>
          </div>
          <div class="progress-track">
            <div class="progress-bar amber-glow-bar" style="width: 100%;"></div>
          </div>
        </div>

        <div class="metric-meter-row">
          <div class="metric-meter-info">
            <span class="metric-label">Personagens</span>
            <span class="metric-val"><?= number_format($totalChars, 0, ',', '.') ?></span>
          </div>
          <div class="progress-track">
            <div class="progress-bar orange-glow-bar" style="width: 100%;"></div>
          </div>
        </div>
      </div>
    </div>
 <!-- PATCH NOTES / NOTÍCIAS -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        Últimas Atualizações
      </h3>
      
      <div class="news-list-modern">
        <?php if (!$newsHome): ?>
          <div class="news-item-modern empty">
            <span class="news-item-title">Sem novidades no momento</span>
            <span class="news-item-meta">—</span>
          </div>
        <?php else: ?>
          <?php foreach ($newsHome as $n): ?>
            <div class="news-item-modern">
              <div class="news-item-header">
                <span class="news-item-tag"><?= htmlspecialchars($n['category'] ?? 'Update') ?></span>
                <span class="news-item-date"><?= $n['published_at'] ? date('d/m/Y', strtotime($n['published_at'])) : '—' ?></span>
              </div>
              <a href="news.php" class="news-item-title"><?= htmlspecialchars($n['title']) ?></a>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      
      <div class="panel-actions">
        <a class="btn primary-gradient-btn" href="news.php">Ver Todos os Patch Notes</a>
      </div>
    </div>
    <?php if ($homeMarketEnabled): ?>
    <div class="panel-card glass-card panel-full home-market-card" id="home-character-market">
      <div class="card-glow"></div>
      <div class="home-market-head">
        <h3>
          <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l2 7H4l2-7z"/><path d="M4 10v11h16V10"/><path d="M9 21v-7h6v7"/></svg>
          Personagens a venda
        </h3>
        <?php if ($homeMarketTotal > 0): ?>
          <span><?= number_format($homeMarketTotal, 0, ',', '.') ?> disponivel<?= $homeMarketTotal === 1 ? '' : 's' ?></span>
        <?php endif; ?>
      </div>

      <?php if (empty($homeMarketListings)): ?>
        <p class="home-market-empty">Nenhum personagem esta a venda no momento.</p>
      <?php else: ?>
        <div class="home-market-table-wrap">
          <table class="home-market-table">
            <thead>
              <tr>
                <th>Personagem</th>
                <th>Level</th>
                <th>PvP</th>
                <th>PK</th>
                <th>Destaques</th>
                <th>Valor</th>
                <th>Acao</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($homeMarketListings as $sale): ?>
                <?php
                  $saleId = (int)($sale['id'] ?? 0);
                  $features = [];
                  if (!empty($sale['hero'])) $features[] = 'Hero';
                  if (!empty($sale['nobless'])) $features[] = 'Nobless';
                  if ((int)($sale['online'] ?? 0) === 1) $features[] = 'Online';
                  if (empty($features)) $features[] = 'Normal';
                ?>
                <tr>
                  <td data-label="Personagem">
                    <strong><?= htmlspecialchars((string)($sale['char_name'] ?? '-')) ?></strong>
                    <?php if (!empty($sale['title'])): ?>
                      <small><?= htmlspecialchars((string)$sale['title']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td data-label="Level"><?= number_format((int)($sale['level'] ?? 0), 0, ',', '.') ?></td>
                  <td data-label="PvP"><?= number_format((int)($sale['pvpkills'] ?? 0), 0, ',', '.') ?></td>
                  <td data-label="PK"><?= number_format((int)($sale['pkkills'] ?? 0), 0, ',', '.') ?></td>
                  <td data-label="Destaques"><?= htmlspecialchars(implode(' / ', $features)) ?></td>
                  <td data-label="Valor" class="home-market-price"><strong>R$ <?= number_format((float)($sale['price_amount'] ?? 0), 2, ',', '.') ?></strong></td>
                  <td data-label="Acao" class="home-market-action-cell">
                    <a class="market-small-btn home-market-action" href="<?= htmlspecialchars(homeMarketActionUrl($saleId, $isLogged)) ?>">
                      <?= $isLogged ? 'Comprar no painel' : 'Login para comprar' ?>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($homeMarketTotal > count($homeMarketListings)): ?>
          <div class="home-market-foot">
            <span>Mostrando os mais recentes.</span>
            <a href="<?= htmlspecialchars($isLogged ? 'panel.php#character-market-card' : 'login.php?next=' . urlencode('panel.php#character-market-card')) ?>">Ver todos no painel</a>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- DOWNLOAD -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
        Download & Instalação
      </h3>
      <div class="steps-flow">
        <div class="step-card">
          <div class="step-num">1</div>
          <div class="step-desc">Baixe o cliente <strong>Interlude</strong> ou Patch oficial.</div>
        </div>
        <div class="step-card">
          <div class="step-num">2</div>
          <div class="step-desc">Extraia os arquivos na pasta do seu jogo.</div>
        </div>
        <div class="step-card">
          <div class="step-num">3</div>
          <div class="step-desc">Abra o launcher e entre no mundo de Elysian!</div>
        </div>
      </div>
      <div class="panel-actions">
        <a class="btn primary-gradient-btn" href="download.php">
          <span>Abrir Página de Download</span>
        </a>
      </div>
    </div>

    <!-- REGRAS -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
        Regras & Fair Play
      </h3>
      <ul class="feature-list">
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="7.86 2 16.14 2 22 7.86 22 16.14 16.14 22 7.86 22 2 16.14 2 7.86 7.86 2"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          </span>
          <span class="feat-text"><strong>Proibido bot/macro:</strong> qualquer tipo de automação resultará em ban permanente.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
          </span>
          <span class="feat-text"><strong>Exploração de bugs:</strong> reporte falhas imediatamente, não tire proveito.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          </span>
          <span class="feat-text"><strong>Respeito no chat:</strong> livre de preconceitos, ofensas graves ou doxxing.</span>
        </li>
        <li>
          <span class="feat-bullet">
            <svg viewBox="0 0 24 24" class="bullet-svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          </span>
          <span class="feat-text"><strong>Comércio seguro:</strong> utilize os painéis oficiais para evitar golpes.</span>
        </li>
      </ul>
      <div class="panel-actions">
        <a class="btn primary-gradient-btn" href="rules.php">Ler Regras Completas</a>
      </div>
    </div>

    <!-- RANKINGS -->
    <div class="panel-card glass-card">
      <div class="card-glow"></div>
      <h3>
        <svg class="title-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6M18 9h1.5a2.5 2.5 0 0 0 0-5H18M4 22h16M10 14.66V17c0 .55-.45 1-1 1H4v2h16v-2h-5c-.55 0-1-.45-1-1v-2.34M12 2a5 5 0 0 0-5 5v3c0 2.76 2.24 5 5 5s5-2.24 5-5V7a5 5 0 0 0-5-5z"/></svg>
        Rankings do Servidor
      </h3>
      <div class="ranking-preview-list">
        <div class="rank-item-mock">
          <span class="rank-badge gold">1º</span>
          <span class="rank-char">Arthur Pendragon</span>
          <span class="rank-details-text">1540 PVP</span>
        </div>
        <div class="rank-item-mock">
          <span class="rank-badge silver">2º</span>
          <span class="rank-char">Lancelot</span>
          <span class="rank-details-text">1422 PVP</span>
        </div>
        <div class="rank-item-mock">
          <span class="rank-badge bronze">3º</span>
          <span class="rank-char">Ginevra</span>
          <span class="rank-details-text">1195 PVP</span>
        </div>
      </div>
      <div class="panel-actions flex-actions">
        <a class="btn btn-outline-gold" href="ranking.php" style="flex: 1;">Geral</a>
        <a class="btn btn-outline-gold" href="siege.php" style="flex: 1;">Sieges</a>
        <a class="btn btn-outline-gold" href="boss.php" style="flex: 1;">Bosses</a>
      </div>
    </div>

   
  </section>

  <!-- COMUNIDADE / SUPORTE -->
  <section class="community">
    <div class="panel-card panel-full">
      <h3>Comunidade e Suporte</h3>
      <p class="muted">
        Entre no Discord, tire dúvidas, reporte bugs e acompanhe anúncios oficiais.
      </p>


		<div class="community-actions community-actions--mmorpg">
		<a class="soc-btn soc-discord" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($config['site']['discord'] ?? '#') ?>">
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<g clip-path="url(#clip0_42_2)">
					<path d="M20.3001 4.51C18.7216 3.79651 17.058 3.28901 15.3501 3C15.1154 3.41473 14.9038 3.84204 14.7161 4.28C12.8961 4.00844 11.046 4.00844 9.22605 4.28C9.03738 3.844 8.82605 3.41733 8.59205 3C6.88205 3.289 5.21205 3.797 3.63205 4.51C0.502052 9.1 -0.347948 13.57 0.0720517 18.01C1.91205 19.35 3.96205 20.37 6.14205 21.03C6.6354 20.376 7.07041 19.68 7.44205 18.95C6.73205 18.688 6.04205 18.364 5.39205 17.982C5.56405 17.858 5.73138 17.7333 5.89405 17.608C7.79574 18.4912 9.86726 18.9488 11.9641 18.9488C14.0608 18.9488 16.1324 18.4912 18.0341 17.608C18.1987 17.742 18.3661 17.8667 18.5361 17.982C17.8823 18.3644 17.1963 18.689 16.4861 18.952C16.8591 19.678 17.2941 20.372 17.7861 21.022C19.9761 20.37 22.0261 19.352 23.8661 18.012C24.3641 12.902 23.0151 8.462 20.2961 4.512L20.3001 4.51ZM8.00005 15.31C6.82005 15.31 5.84005 14.25 5.84005 12.94C5.84005 11.63 6.78405 10.56 8.00005 10.56C9.21005 10.56 10.1801 11.63 10.1601 12.94C10.1401 14.25 9.20705 15.31 8.00005 15.31ZM15.9701 15.31C14.7801 15.31 13.8101 14.25 13.8101 12.94C13.8101 11.63 14.7541 10.56 15.9701 10.56C17.1901 10.56 18.1501 11.63 18.1301 12.94C18.1101 14.25 17.1791 15.31 15.9701 15.31Z" fill="currentColor"></path>
				</g>
				<defs><clipPath id="clip0_42_2"><rect width="24" height="24" fill="white"></rect></clipPath></defs>
				</svg>
			<span>Discord</span>
		</a>
		
		<a class="soc-btn soc-whatsapp" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($config['site']['whatsapp_link'] ?? '#') ?>">
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none"
					xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M20.5 11.9c0 4.7-3.8 8.6-8.6 8.6-1.5 0-2.9-.4-4.1-1l-3.3 1 1.1-3.2c-.7-1.3-1.1-2.7-1.1-4.3C4.5 7.2 8.4 3.4 13.1 3.4c4.7 0 8.4 3.8 8.4 8.5Z" stroke="currentColor" stroke-width="1.6"/>
				<path d="M10.2 8.6c.2-.4.3-.4.6-.4h.5c.1 0 .3 0 .4.3l.7 1.6c.1.2.1.4 0 .6l-.3.4c-.1.2-.2.3 0 .6.2.3.7 1.2 1.5 1.9.9.8 1.6 1 1.9 1.1.2 0 .4 0 .5-.2l.6-.7c.2-.2.3-.2.6-.1l1.6.8c.3.1.3.3.3.4 0 .2-.1.9-.6 1.3-.5.5-1.2.7-2 .5-.8-.2-2.6-1-3.8-2.1-1.4-1.2-2.3-2.8-2.6-3.6-.3-.8 0-1.5.2-1.8Z" fill="currentColor"/>
				</svg>
			<span>WhatsApp</span>
		</a>
		
		<a class="soc-btn soc-facebook" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($config['site']['facebook'] ?? '#') ?>">
		<svg width="24" height="24" viewBox="0 0 24 24" fill="none"
					xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M22 12C22 6.48 17.52 2 12 2C6.48 2 2 6.48 2 12C2 16.84 5.44 20.87 10 21.8V15H8V12H10V9.5C10 7.57 11.57 6 13.5 6H16V9H14C13.45 9 13 9.45 13 10V12H16V15H13V21.95C18.05 21.45 22 17.19 22 12Z" fill="currentColor"></path>
				</svg>
			<span>Facebook</span>
		</a>
		
		<a class="soc-btn soc-support is-primary" href="support.php" onclick="openSupportModal(this.href); return false;">
			<span>Central de Suporte</span>
		</a>
		</div>
    </div>
	
	
</section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>
<!-- Música -->
<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<!-- Modal Overlay de Suporte -->
<style>
.support-modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.85);
    backdrop-filter: blur(8px);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 99999;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.support-modal-overlay.active {
    opacity: 1;
}

.support-modal-content {
    background: #111;
    border: 1px solid rgba(255, 191, 115, 0.2);
    border-radius: 18px;
    width: 90%;
    max-width: 1100px;
    height: 85%;
    position: relative;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.7), 0 0 30px rgba(255, 191, 115, 0.1);
    transform: scale(0.9);
    transition: transform 0.3s ease;
    overflow: hidden;
}

.support-modal-overlay.active .support-modal-content {
    transform: scale(1);
}

.support-modal-close {
    position: absolute;
    top: 15px;
    right: 20px;
    background: rgba(0, 0, 0, 0.5);
    border: 1px solid rgba(255, 191, 115, 0.3);
    color: #eec889;
    font-size: 30px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10;
    transition: all 0.2s;
    line-height: 1;
    padding-bottom: 4px;
}

.support-modal-close:hover {
    background: #eec889;
    color: #000;
    box-shadow: 0 0 10px #eec889;
}

#supportIframe {
    width: 100%;
    height: 100%;
    border: none;
    border-radius: 18px;
}
</style>

<div id="supportModal" class="support-modal-overlay" style="display: none;">
    <div class="support-modal-content">
        <button class="support-modal-close" onclick="closeSupportModal()">&times;</button>
        <iframe id="supportIframe" src="" frameborder="0"></iframe>
    </div>
</div>

<script>
function openSupportModal(url) {
    const modal = document.getElementById('supportModal');
    const iframe = document.getElementById('supportIframe');
    iframe.src = url;
    modal.style.display = 'flex';
    setTimeout(() => {
        modal.classList.add('active');
    }, 10);
}

function closeSupportModal() {
    const modal = document.getElementById('supportModal');
    const iframe = document.getElementById('supportIframe');
    modal.classList.remove('active');
    setTimeout(() => {
        modal.style.display = 'none';
        iframe.src = '';
    }, 300);
}

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('supportModal');
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeSupportModal();
        }
    });
});

function send(action){
    try {
      if (window.chrome && window.chrome.webview) {
        window.chrome.webview.postMessage({ action: action });
        return;
      }
    } catch(e) {}
    const s = document.getElementById('launcherStatus');
    if (s) s.textContent = 'Comando: ' + action;
  }
  document.querySelectorAll('[data-launcher-action]').forEach(function(btn){
    btn.addEventListener('click', function(){ send(btn.getAttribute('data-launcher-action')); });
  });
  window.onLauncherMessage = function(data){
    const s = document.getElementById('launcherStatus');
    if (!s) return;
    if (typeof data === 'string') s.textContent = data;
    else if (data && data.status) s.textContent = data.status;
  };
  window.onLauncherResize = function(w,h){ document.body.dataset.w=w; document.body.dataset.h=h; };
</script>

</body>
</html>
