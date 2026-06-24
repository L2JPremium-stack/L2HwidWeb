<?php
// ===== bootstrap =====
date_default_timezone_set('America/Sao_Paulo');
session_start();

$config = require __DIR__ . '/config.php';
require 'db.php';

if (!empty($config['debug']['enabled'])) {
  ini_set('display_errors', '1');
  ini_set('display_startup_errors', '1');
  error_reporting(E_ALL);
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';
$PER_PAGE = (int)($config['news']['limit'] ?? 10);
$PER_PAGE = max(1, $PER_PAGE);

$page = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$offset = ($page - 1) * $PER_PAGE;

// total
$stmt = $pdo->query("SELECT COUNT(*) FROM site_news WHERE is_published = 1");
$total = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $PER_PAGE));

// clamp
if ($page > $totalPages) {
  $page = $totalPages;
  $offset = ($page - 1) * $PER_PAGE;
}

// list
$stmt = $pdo->prepare("
  SELECT id, title, summary, category, tags, published_at
  FROM site_news
  WHERE is_published = 1
  ORDER BY is_pinned DESC, published_at DESC, id DESC
  LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit', $PER_PAGE, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$news = $stmt->fetchAll(PDO::FETCH_ASSOC);

function newsMetaLine(array $n): string {
  $dt = $n['published_at'] ? date('d/m/Y H:i', strtotime($n['published_at'])) : '—';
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
  <title><?= htmlspecialchars($siteName) ?> • Notícias</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Notícias, atualizações e comunicados oficiais do servidor <?= htmlspecialchars($siteName) ?>.">

  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="news-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

  <!-- HERO BANNER: mesmo modelo da index/painel -->
  <section class="hero-banner news-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">COMUNICADOS OFICIAIS</span>
      <h1 class="hero-title">Notícias</h1>
      <p class="hero-subtitle">
        Acompanhe novidades, eventos, manutenções, atualizações e avisos importantes do <?= htmlspecialchars($siteName) ?>.
      </p>
      <div class="hero-buttons">
        <a href="index.php" class="btn primary-gradient-btn">Voltar ao Início</a>
        <a href="panel.php" class="btn secondary-outline-btn">Painel User</a>
      </div>
    </div>
  </section>

  <section class="hero-info news-shell">
    <div class="hero-info-inner">

      <!-- RESUMO SUPERIOR -->
      <div class="rate-cards-grid news-summary-grid">
        <div class="rate-card highlighted">
          <div class="rate-icon">📰</div>
          <div class="rate-details">
            <span class="rate-title">Publicadas</span>
            <span class="rate-value"><?= number_format($total, 0, ',', '.') ?></span>
          </div>
        </div>

        <div class="rate-card">
          <div class="rate-icon">📄</div>
          <div class="rate-details">
            <span class="rate-title">Página</span>
            <span class="rate-value text-glow"><?= (int)$page ?>/<?= (int)$totalPages ?></span>
          </div>
        </div>

        <div class="rate-card">
          <div class="rate-icon">⚜️</div>
          <div class="rate-details">
            <span class="rate-title">Servidor</span>
            <span class="rate-value text-glow"><?= htmlspecialchars($siteName) ?></span>
          </div>
        </div>
      </div>

      <section class="home-grid news-home-grid">
        <div class="panel-card glass-card panel-full">
          <div class="card-glow"></div>
          <h3>Últimas Notícias</h3>

          <div class="news-modern-list">
            <?php if (!$news): ?>
              <div class="news-modern-item empty">
                <div class="news-modern-icon">🕯️</div>
                <div>
                  <div class="news-modern-title">Sem notícias publicadas</div>
                  <div class="news-modern-meta">Nenhum comunicado oficial foi encontrado no momento.</div>
                </div>
              </div>
            <?php else: ?>
              <?php foreach ($news as $n): ?>
                <?php
                  $category = trim((string)($n['category'] ?? ''));
                  $published = $n['published_at'] ? date('d/m/Y', strtotime($n['published_at'])) : '—';
                ?>
                <article class="news-modern-item">
                  <div class="news-modern-icon">✦</div>
                  <div class="news-modern-content">
                    <div class="news-modern-topline">
                      <span class="news-modern-tag"><?= htmlspecialchars($category !== '' ? $category : 'Notícia') ?></span>
                      <span class="news-modern-date"><?= htmlspecialchars($published) ?></span>
                    </div>

                    <h4 class="news-modern-title"><?= htmlspecialchars($n['title']) ?></h4>
                    <div class="news-modern-meta"><?= htmlspecialchars(newsMetaLine($n)) ?></div>

                    <?php if (!empty($n['summary'])): ?>
                      <p class="news-modern-summary"><?= htmlspecialchars($n['summary']) ?></p>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <?php if ($totalPages > 1): ?>
            <div class="news-pager">
              <div class="news-pager-info">
                Página <?= (int)$page ?> / <?= (int)$totalPages ?> • Mostrando <?= count($news) ?> de <?= (int)$total ?>
              </div>

              <div class="news-pager-nav">
                <a class="btn secondary-outline-btn news-page-btn <?= $page <= 1 ? 'is-disabled' : '' ?>"
                   href="?p=<?= max(1, $page - 1) ?>"
                   <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                  ◀ Anterior
                </a>

                <a class="btn primary-gradient-btn news-page-btn <?= $page >= $totalPages ? 'is-disabled' : '' ?>"
                   href="?p=<?= min($totalPages, $page + 1) ?>"
                   <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
                  Próximo ▶
                </a>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>

    </div>
  </section>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
/* Ajustes apenas da página de notícias, usando a mesma base visual da index/painel */
.news-hero-banner .hero-title {
  font-size: clamp(44px, 7vw, 90px);
}

.news-shell {
  margin-top: 0;
}

.news-shell .hero-info-inner {
  width: min(1120px, calc(100% - 32px));
  margin: 0 auto;
}

.news-summary-grid {
  margin-bottom: 28px;
}

.news-home-grid {
  align-items: start;
}

.news-home-grid .panel-full {
  grid-column: 1 / -1;
}

.news-home-grid .panel-card {
  min-height: auto;
}

.panel-card.glass-card > h3 {
  display: flex;
  align-items: center;
  gap: 8px;
}

.panel-card.glass-card > h3::before {
  content: '◆';
  color: var(--accent-2);
  font-size: 13px;
  text-shadow: 0 0 12px rgba(240,138,60,.65);
}

.news-modern-list {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.news-modern-item {
  display: grid;
  grid-template-columns: 48px 1fr;
  gap: 14px;
  padding: 16px;
  border-radius: 16px;
  background: rgba(0, 0, 0, 0.22);
  border: 1px solid rgba(255, 255, 255, 0.055);
  box-shadow: inset 0 1px 0 rgba(255,255,255,.025);
  transition: transform .2s ease, border-color .2s ease, background .2s ease, box-shadow .2s ease;
}

.news-modern-item:hover {
  transform: translateY(-2px);
  background: rgba(0, 0, 0, 0.31);
  border-color: rgba(255, 140, 0, 0.18);
  box-shadow: 0 14px 34px rgba(0,0,0,.28);
}

.news-modern-item.empty {
  align-items: center;
}

.news-modern-icon {
  width: 48px;
  height: 48px;
  display: grid;
  place-items: center;
  border-radius: 14px;
  color: #fff7ed;
  background: linear-gradient(135deg, rgba(230,81,0,.18), rgba(255,87,34,.10));
  border: 1px solid rgba(255, 140, 0, 0.18);
  box-shadow: 0 0 18px rgba(230,81,0,.12);
  font-weight: 900;
  flex: 0 0 auto;
}

.news-modern-content {
  min-width: 0;
}

.news-modern-topline {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 7px;
}

.news-modern-tag {
  display: inline-flex;
  align-items: center;
  max-width: 60%;
  padding: 4px 10px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 900;
  letter-spacing: .65px;
  text-transform: uppercase;
  color: #ffd699;
  background: rgba(240, 138, 60, 0.10);
  border: 1px solid rgba(240, 138, 60, 0.20);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.news-modern-date,
.news-modern-meta {
  color: #cfd6ff;
  opacity: .68;
  font-size: 12px;
}

.news-modern-title {
  margin: 0 0 6px;
  color: #fff7ed;
  font-size: 18px;
  line-height: 1.25;
  font-weight: 900;
  font-family: 'Cinzel', 'Montserrat', sans-serif;
  letter-spacing: .2px;
}

.news-modern-summary {
  margin: 10px 0 0;
  color: #d7c7b7;
  font-size: 14px;
  line-height: 1.55;
}

.news-pager {
  margin-top: 18px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding-top: 16px;
  border-top: 1px solid rgba(255,255,255,.07);
}

.news-pager-info {
  color: #d7c7b7;
  font-size: 13px;
}

.news-pager-nav {
  display: flex;
  gap: 10px;
  align-items: center;
}

.news-page-btn {
  width: auto;
  min-width: 138px;
  padding-inline: 18px;
}

.news-page-btn.is-disabled {
  pointer-events: none;
  opacity: .45;
  filter: grayscale(.35);
}

@media (max-width: 720px) {
  .news-hero-banner .hero-title {
    font-size: 42px;
  }

  .news-shell .hero-info-inner {
    width: min(100% - 20px, 1120px);
  }

  .news-modern-item {
    grid-template-columns: 1fr;
  }

  .news-modern-icon {
    width: 42px;
    height: 42px;
  }

  .news-modern-topline {
    align-items: flex-start;
    flex-direction: column;
    gap: 6px;
  }

  .news-modern-tag {
    max-width: 100%;
  }

  .news-pager {
    align-items: stretch;
    flex-direction: column;
  }

  .news-pager-nav {
    flex-direction: column;
  }

  .news-page-btn {
    width: 100%;
  }
}
</style>

</body>
</html>
