<?php
// ===== bootstrap =====
date_default_timezone_set('America/Sao_Paulo');
session_start();

$config = require __DIR__ . '/config.php';
require 'db.php';

if (file_exists(__DIR__ . '/includes/logger.php')) {
    require __DIR__ . '/includes/logger.php';
}

if (!empty($config['debug']['enabled'])) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

/* =========================
   DOWNLOAD DO CLIENTE
   Arquivo esperado na raiz: LineageII.exe
========================= */
if (isset($_GET['download'])) {
    $allowed = [
        'client'  => 'LineageII.exe',
        'updater' => 'LineageII.exe',
        'patch'   => 'LineageII.exe',
    ];

    $key = strtolower(trim((string)$_GET['download']));

    if (!isset($allowed[$key])) {
        http_response_code(404);
        exit('Download inválido.');
    }

    $fileName = $allowed[$key];
    $filePath = __DIR__ . '/' . $fileName;

    if (!is_file($filePath) || !is_readable($filePath)) {
        http_response_code(404);
        exit('Arquivo de download não encontrado...');
    }

    if (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
    header('Content-Transfer-Encoding: binary');
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: private, no-transform, no-store, must-revalidate');
    header('Pragma: public');

    readfile($filePath);
    exit;
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';
$dl       = $config['downloads'] ?? [];
$items    = $dl['items'] ?? [];
$reqs     = $dl['requirements'] ?? [];
$notes    = $dl['notes'] ?? [];

$discord = $config['site']['discord'] ?? null;
$whats   = $config['site']['whatsapp_link'] ?? null;

// Caso o config não tenha itens, cria opções padrão. Todas baixam o LineageII.exe da raiz.
if (empty($items)) {
    $items = [
        [
            'name' => 'Cliente Completo',
            'desc' => 'Baixe o cliente oficial pronto para instalar e jogar no servidor.',
            'tag' => 'Recomendado',
            'size' => 'LineageII.exe',
            'icon' => '⬇',
            'primary' => true,
            'download_key' => 'client',
        ],
        [
            'name' => 'Updater / Launcher',
            'desc' => 'Use esta opção para baixar o mesmo instalador oficial pela rota segura do site.',
            'tag' => 'Alternativo',
            'size' => 'LineageII.exe',
            'icon' => '⚙',
            'primary' => false,
            'download_key' => 'updater',
        ],
        [
            'name' => 'Patch Manual',
            'desc' => 'Opção extra para quem deseja iniciar o download manualmente.',
            'tag' => 'Manual',
            'size' => 'LineageII.exe',
            'icon' => '🛡',
            'primary' => false,
            'download_key' => 'patch',
        ],
    ];
}

function downloadHref(array $item, int $index): string
{
    // Mantém qualquer URL externa se você quiser usar config, mas força o download local quando não houver URL válida.
    $key = $item['download_key'] ?? null;
    if (!$key) {
        $key = $index === 0 ? 'client' : ($index === 1 ? 'updater' : 'patch');
    }
    return 'download.php?download=' . rawurlencode((string)$key);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName); ?> - Download</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Downloads oficiais do servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="download-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

<!-- HERO BANNER: mesmo padrão da index/painel -->
<section class="hero-banner download-hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <span class="hero-chronicle">Baixe o Jogo</span>
    <h1 class="hero-title"><?= htmlspecialchars($dl['title'] ?? 'Baixe o Jogo') ?></h1>
    <p class="hero-subtitle">
      <?= htmlspecialchars($dl['subtitle'] ?? 'Prepare seu cliente Lineage II Interlude e entre no mundo de Elysian com estabilidade, performance e conteúdo clássico.') ?>
    </p>
    <div class="hero-buttons">
      <a href="download.php?download=client" class="btn primary-gradient-btn">Baixar LineageII.exe</a>
      <a href="panel.php" class="btn secondary-outline-btn">Painel User</a>
    </div>
  </div>
</section>

<section class="hero-info download-shell">
  <div class="hero-info-inner">

    <!-- CARDS DE RESUMO -->
    <div class="rate-cards-grid download-summary-grid">
      <div class="rate-card">
        <div class="rate-icon">⬇</div>
        <div class="rate-details">
          <span class="rate-title">Arquivo</span>
          <span class="rate-value text-glow">LineageII.exe</span>
        </div>
      </div>

      <div class="rate-card highlighted">
        <div class="rate-icon">⚔</div>
        <div class="rate-details">
          <span class="rate-title">Crônica</span>
          <span class="rate-value">Interlude</span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">📁</div>
        <div class="rate-details">
          <span class="rate-title">Instalação</span>
          <span class="rate-value">Simples</span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🛡</div>
        <div class="rate-details">
          <span class="rate-title">Fonte</span>
          <span class="rate-value text-glow">Oficial</span>
        </div>
      </div>
    </div>

    <section class="home-grid download-home-grid">

      <!-- DOWNLOADS -->
      <div class="panel-card glass-card panel-full">
        <div class="card-glow"></div>
        <h3>Opções de Download</h3>

        <div class="download-options-grid">
          <?php foreach ($items as $i => $it):
            $name = $it['name'] ?? 'Arquivo';
            $desc = $it['desc'] ?? '';
            $tag  = $it['tag'] ?? 'Download';
            $size = $it['size'] ?? 'LineageII.exe';
            $icon = $it['icon'] ?? '⬇';
            $primary = !empty($it['primary']) || $i === 0;
            $href = downloadHref($it, $i);
          ?>
            <div class="download-modern-card <?= $primary ? 'is-primary' : '' ?>">
              <div class="download-modern-top">
                <span class="download-modern-icon"><?= htmlspecialchars($icon) ?></span>
                <div>
                  <strong><?= htmlspecialchars($name) ?></strong>
                  <small><?= htmlspecialchars($tag) ?></small>
                </div>
              </div>

              <p><?= htmlspecialchars($desc ?: 'Clique para baixar o arquivo oficial LineageII.exe diretamente da raiz do site.') ?></p>

              <div class="download-modern-meta">
                <span><?= htmlspecialchars($size ?: 'LineageII.exe') ?></span>
                <span>Download seguro</span>
              </div>

              <a href="<?= htmlspecialchars($href) ?>" class="btn primary-gradient-btn" download>
                Baixar agora
              </a>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- COMO INSTALAR -->
      <div class="panel-card glass-card">
        <div class="card-glow"></div>
        <h3>Como instalar</h3>

        <div class="steps-flow">
          <div class="step-card">
            <div class="step-num">1</div>
            <div class="step-desc">Baixe o arquivo <strong>LineageII.exe</strong> pelo botão oficial.</div>
          </div>
          <div class="step-card">
            <div class="step-num">2</div>
            <div class="step-desc">Instale ou extraia em uma pasta fora de <strong>Arquivos de Programas</strong>.</div>
          </div>
          <div class="step-card">
            <div class="step-num">3</div>
            <div class="step-desc">Ex.: <strong>C:\Games\Lineage2</strong></div>
          </div>
          <div class="step-card">
            <div class="step-num">4</div>
            <div class="step-desc">Execute como Administrador na primeira vez e entre no servidor.</div>
          </div>
        </div>
      </div>

      <!-- PRÉ-REQUISITOS -->
      <div class="panel-card glass-card">
        <div class="card-glow"></div>
        <h3>Pré-requisitos</h3>

        <?php if (!empty($reqs)): ?>
          <div class="download-reqs-modern">
            <?php foreach ($reqs as $r): ?>
              <a href="<?= htmlspecialchars($r['url'] ?? '#') ?>" target="_blank" rel="noopener" class="download-req-modern">
                <strong><?= htmlspecialchars($r['name'] ?? 'Requisito') ?></strong>
                <span><?= htmlspecialchars($r['desc'] ?? '') ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <ul class="feature-list">
            <li><span class="feat-bullet">◆</span><span class="feat-text">Windows atualizado.</span></li>
            <li><span class="feat-bullet">◆</span><span class="feat-text">Permissão para executar o launcher.</span></li>
            <li><span class="feat-bullet">◆</span><span class="feat-text">Antivírus configurado para não bloquear a pasta do jogo.</span></li>
          </ul>
        <?php endif; ?>
      </div>

      <!-- DICAS -->
      <div class="panel-card glass-card panel-full">
        <div class="card-glow"></div>
        <h3>Dicas importantes</h3>

        <div class="download-tips-grid">
          <?php if (!empty($notes)): ?>
            <?php foreach ($notes as $n): ?>
              <div class="step-card">
                <div class="step-num">!</div>
                <div class="step-desc"><?= htmlspecialchars(str_replace('C:\Games\Lineage2Detona', 'C:\Games\Lineage2', (string)$n)) ?></div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="step-card">
              <div class="step-num">!</div>
              <div class="step-desc">Evite instalar em <strong>C:\Program Files</strong> para não ter problemas de permissão.</div>
            </div>
            <div class="step-card">
              <div class="step-num">!</div>
              <div class="step-desc">Use uma pasta simples, por exemplo: <strong>C:\Games\Lineage2</strong>.</div>
            </div>
            <div class="step-card">
              <div class="step-num">!</div>
              <div class="step-desc">Caso o Windows bloqueie, execute o arquivo como Administrador.</div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- SUPORTE -->
      <?php if ($discord || $whats): ?>
      <div class="panel-card glass-card panel-full">
        <div class="card-glow"></div>
        <h3>Suporte</h3>
        <div class="download-support-modern">
          <?php if ($discord): ?>
            <a href="<?= htmlspecialchars($discord) ?>" target="_blank" rel="noopener" class="btn primary-gradient-btn">Discord</a>
          <?php endif; ?>
          <?php if ($whats): ?>
            <a href="<?= htmlspecialchars($whats) ?>" target="_blank" rel="noopener" class="btn secondary-outline-btn">WhatsApp</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

    </section>
  </div>
</section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
/* Ajustes exclusivos da página de download seguindo index/panel */
.download-hero-banner .hero-title { font-size: clamp(42px, 7vw, 86px); }
.download-shell { margin-top: 0; }
.download-shell .hero-info-inner { width: min(1180px, calc(100% - 32px)); margin: 0 auto; }
.download-summary-grid { margin-bottom: 28px; }
.download-home-grid { align-items: start; }
.download-home-grid .panel-full { grid-column: 1 / -1; }
.download-home-grid .panel-card { min-height: auto; }
.download-home-grid .panel-card > h3 { display: flex; align-items: center; gap: 8px; }
.download-home-grid .panel-card > h3::before { content: '◆'; color: var(--accent-2); font-size: 13px; text-shadow: 0 0 12px rgba(240,138,60,.65); }
.download-options-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px; }
.download-modern-card { position: relative; padding: 20px; border-radius: 16px; background: rgba(0,0,0,.22); border: 1px solid rgba(255,255,255,.06); overflow: hidden; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease; }
.download-modern-card:hover { transform: translateY(-3px); border-color: rgba(255,140,0,.30); box-shadow: 0 18px 46px rgba(0,0,0,.45), 0 0 24px rgba(255,110,0,.10); }
.download-modern-card.is-primary { border-color: rgba(255,140,0,.32); background: linear-gradient(180deg, rgba(255,110,0,.12), rgba(0,0,0,.22)); }
.download-modern-top { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
.download-modern-top strong { display: block; color: #fff7ed; font-size: 16px; }
.download-modern-top small { display: block; margin-top: 3px; color: var(--text-primary-color); font-weight: 800; text-transform: uppercase; letter-spacing: .5px; }
.download-modern-icon { width: 46px; height: 46px; display: grid; place-items: center; border-radius: 14px; background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.08); font-size: 22px; }
.download-modern-card p { color: #d7c7b7; line-height: 1.55; min-height: 48px; }
.download-modern-meta { display: flex; justify-content: space-between; gap: 10px; margin: 16px 0; color: #cfd6ff; font-size: 12px; font-weight: 800; opacity: .85; }
.download-reqs-modern { display: grid; gap: 12px; }
.download-req-modern { display: block; padding: 14px; border-radius: 12px; background: rgba(0,0,0,.20); border: 1px solid rgba(255,255,255,.05); text-decoration: none; transition: all .2s ease; }
.download-req-modern:hover { transform: translateX(4px); border-color: rgba(255,140,0,.18); }
.download-req-modern strong { display: block; color: #fff7ed; margin-bottom: 4px; }
.download-req-modern span { display: block; color: #d7c7b7; font-size: 13px; }
.download-tips-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
.download-support-modern { display: flex; gap: 12px; flex-wrap: wrap; }
.download-support-modern .btn { width: auto; min-width: 180px; }
@media (max-width: 720px) {
  .download-hero-banner .hero-title { font-size: 40px; }
  .download-shell .hero-info-inner { width: min(100% - 20px, 1180px); }
  .download-modern-meta { flex-direction: column; }
  .download-support-modern .btn { width: 100%; }
}
</style>

</body>
</html>
