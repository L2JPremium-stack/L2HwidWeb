<?php
session_start();
require 'db.php';

$config = file_exists(__DIR__ . '/config.php')
    ? require __DIR__ . '/config.php'
    : ['site' => ['name' => 'Lineage II Server']];

date_default_timezone_set('America/Sao_Paulo');

ini_set('display_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
ini_set('display_startup_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
if (!empty($config['debug']['enabled'])) {
    error_reporting(E_ALL);
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';

/*
 * Captura todos os IPs possíveis da requisição.
 * Isso ajuda quando a hospedagem usa Cloudflare, proxy ou X-Forwarded-For.
 */
function displayIpShort(string $ip): string
{
    // IPv4 mostra normal.
    if (strpos($ip, ':') === false) {
        return $ip;
    }

    // IPv6: mostra abreviado visualmente no card pequeno.
    if (strlen($ip) <= 28) {
        return $ip;
    }

    return substr($ip, 0, 18) . '…' . substr($ip, -8);
}

$clientIp = app_client_ip($config);

/*
 * Preferência: confiar no banco.
 * Busca o bloqueio usando todos os IPs válidos detectados.
 */
$stmt = $pdo->prepare("SELECT ip, blocked_until, reason FROM site_firewall WHERE ip=? ORDER BY blocked_until DESC LIMIT 1");
$stmt->execute([$clientIp]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

$blockedIp     = (string)($row['ip'] ?? $clientIp);
$blockedUntil  = (int)($row['blocked_until'] ?? 0);
$reason        = (string)($row['reason'] ?? 'blocked');

// Se não está mais bloqueado, volta ao login.
if (!$blockedUntil || $blockedUntil <= time()) {
    header('Location: login.php');
    exit;
}

$remaining = $blockedUntil - time();

function fmtSeconds(int $s): string
{
    if ($s < 0) {
        $s = 0;
    }

    $m = intdiv($s, 60);
    $h = intdiv($m, 60);
    $d = intdiv($h, 24);

    $m = $m % 60;
    $h = $h % 24;

    if ($d > 0) {
        return "{$d}d {$h}h {$m}m";
    }

    if ($h > 0) {
        return "{$h}h {$m}m";
    }

    return "{$m}m";
}

function reasonLabel(string $reason): array
{
    switch ($reason) {
        case 'brute_force':
            return [
                'title' => 'Acesso Temporariamente Bloqueado',
                'desc'  => 'Detectamos muitas tentativas de login em sequência. Para proteger sua conta, o acesso foi bloqueado por um período.',
                'label' => 'Tentativas excessivas',
            ];

        default:
            return [
                'title' => 'Acesso Bloqueado',
                'desc'  => 'O acesso foi temporariamente restrito por segurança.',
                'label' => 'Bloqueio de segurança',
            ];
    }
}

$info = reasonLabel($reason);
$unlockIso = date('c', $blockedUntil);
$unlockHuman = date('d/m/Y H:i:s', $blockedUntil);
$remainingHuman = fmtSeconds($remaining);
$shortIp = displayIpShort($blockedIp);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName) ?> - <?= htmlspecialchars($info['title']) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Página de bloqueio temporário de acesso do servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="blocked-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

<section class="hero-banner blocked-hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <span class="hero-chronicle">SEGURANÇA DA CONTA</span>
    <h1 class="hero-title">Acesso Bloqueado</h1>
    <p class="hero-subtitle">
      Seu acesso foi limitado temporariamente para proteger sua conta e o servidor.
    </p>
    <div class="hero-buttons">
      <a href="login.php" class="btn secondary-outline-btn">Voltar ao Login</a>
      <a href="index.php" class="btn primary-gradient-btn">Página Inicial</a>
    </div>
  </div>
</section>

<section class="hero-info blocked-shell">
  <div class="hero-info-inner">

    <div class="rate-cards-grid blocked-summary-grid">
      <div class="rate-card highlighted">
        <div class="rate-icon">⏳</div>
        <div class="rate-details">
          <span class="rate-title">Tempo Restante</span>
          <span class="rate-value text-glow countdown" id="countdown"><?= htmlspecialchars($remainingHuman) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🔓</div>
        <div class="rate-details">
          <span class="rate-title">Liberado em</span>
          <span class="rate-value blocked-small-value"><?= htmlspecialchars($unlockHuman) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🌐</div>
        <div class="rate-details">
          <span class="rate-title">IP bloqueado</span>
          <span class="rate-value blocked-small-value blocked-ip-short" title="<?= htmlspecialchars($blockedIp) ?>"><?= htmlspecialchars($shortIp) ?></span>
        </div>
      </div>

      <div class="rate-card">
        <div class="rate-icon">🛡️</div>
        <div class="rate-details">
          <span class="rate-title">Motivo</span>
          <span class="rate-value blocked-small-value"><?= htmlspecialchars($info['label']) ?></span>
        </div>
      </div>
    </div>

    <section class="home-grid blocked-home-grid">

      <div class="panel-card glass-card panel-full blocked-main-card" role="alert" aria-live="polite">
        <div class="card-glow"></div>
        <div class="blocked-card-head">
          <div>
            <h3><?= htmlspecialchars($info['title']) ?></h3>
            <p><?= htmlspecialchars($info['desc']) ?></p>
          </div>
          <span class="blocked-badge">Bloqueio Ativo</span>
        </div>

        <div class="blocked-details-grid">
          <div class="blocked-detail-box">
            <span class="k">Tempo restante</span>
            <span class="v countdown" id="countdownBox"><?= htmlspecialchars($remainingHuman) ?></span>
          </div>

          <div class="blocked-detail-box">
            <span class="k">Data de liberação</span>
            <span class="v blocked-date-value"><?= htmlspecialchars($unlockHuman) ?></span>
          </div>

          <div class="blocked-detail-box blocked-ip-box">
            <span class="k">IP bloqueado</span>
            <span class="v blocked-ip-value" title="<?= htmlspecialchars($blockedIp) ?>"><?= htmlspecialchars($blockedIp) ?></span>
          </div>

          <div class="blocked-detail-box">
            <span class="k">Código do motivo</span>
            <span class="v blocked-reason-value"><?= htmlspecialchars($reason) ?></span>
          </div>
        </div>

        <div class="blocked-actions-modern">
          <a href="login.php" class="btn secondary-outline-btn">Voltar ao Login</a>
          <a href="login.php" class="btn primary-gradient-btn disabled" id="retryBtn">Aguarde para tentar novamente</a>
        </div>

        <div class="blocked-note">
          Se você não reconhece essas tentativas, recomendamos trocar sua senha assim que o acesso for liberado.
        </div>
      </div>

      <div class="panel-card glass-card">
        <div class="card-glow"></div>
        <h3>O que aconteceu?</h3>
        <ul class="feature-list">
          <li><span class="feat-bullet">◆</span><span class="feat-text">O sistema detectou muitas tentativas de login em sequência.</span></li>
          <li><span class="feat-bullet">◆</span><span class="feat-text">O bloqueio é temporário e protege sua conta contra força bruta.</span></li>
          <li><span class="feat-bullet">◆</span><span class="feat-text">Quando o tempo acabar, o botão de tentativa será liberado automaticamente.</span></li>
        </ul>
      </div>

      <div class="panel-card glass-card">
        <div class="card-glow"></div>
        <h3>Dicas de segurança</h3>
        <ul class="feature-list">
          <li><span class="feat-bullet">◆</span><span class="feat-text">Use uma senha forte e diferente de outros sites.</span></li>
          <li><span class="feat-bullet">◆</span><span class="feat-text">Não compartilhe seu login com outros jogadores.</span></li>
          <li><span class="feat-bullet">◆</span><span class="feat-text">Evite tentar várias senhas seguidas para não renovar o bloqueio.</span></li>
        </ul>
      </div>

    </section>
  </div>
</section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
.blocked-hero-banner .hero-title { font-size: clamp(42px, 7vw, 86px); }
.blocked-shell { margin-top: 0; }
.blocked-shell .hero-info-inner { width: min(1180px, calc(100% - 32px)); margin: 0 auto; }
.blocked-summary-grid { margin-bottom: 28px; }
.blocked-home-grid { align-items: start; }
.blocked-home-grid .panel-full { grid-column: 1 / -1; }
.blocked-small-value { font-size: clamp(12px, 1.15vw, 16px) !important; line-height: 1.25; }
.blocked-ip-short { font-family: Consolas, Monaco, monospace; letter-spacing: -0.5px; }
.blocked-card-head { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:18px; }
.blocked-card-head h3 { margin:0 0 8px; }
.blocked-card-head p { margin:0; max-width:780px; line-height:1.65; }
.blocked-badge { display:inline-flex; align-items:center; justify-content:center; padding:8px 12px; border-radius:999px; background:rgba(255,113,97,.12); color:#ffd1cc; border:1px solid rgba(255,113,97,.28); font-size:12px; font-weight:900; text-transform:uppercase; white-space:nowrap; box-shadow:0 0 18px rgba(255,113,97,.12); }
.blocked-details-grid { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:12px; margin-top:18px; }
.blocked-detail-box { min-width:0; background:rgba(0,0,0,.22); border:1px solid rgba(255,255,255,.06); border-radius:14px; padding:14px; overflow:hidden; }
.blocked-detail-box .k { display:block; font-size:12px; color:#d7c7b7; opacity:.82; margin-bottom:8px; }
.blocked-detail-box .v { display:block; max-width:100%; font-size:20px; font-weight:900; color:#fff7ed; font-variant-numeric:tabular-nums; }
.blocked-date-value { font-size:18px !important; line-height:1.25; }
.blocked-reason-value { font-size:14px !important; line-height:1.35; overflow-wrap:anywhere; word-break:break-word; }
.blocked-ip-value {
  display:block;
  width:100%;
  max-width:100%;
  font-family: Consolas, Monaco, 'Courier New', monospace;
  font-size: 12px !important;
  line-height: 1.35;
  letter-spacing: -0.4px;
  white-space: normal;
  overflow-wrap: anywhere;
  word-break: break-all;
  color:#fff7ed;
}
.blocked-actions-modern { display:flex; flex-wrap:wrap; gap:12px; margin-top:18px; }
.blocked-actions-modern .btn { width:auto; min-width:190px; }
.blocked-actions-modern .disabled { opacity:.55; pointer-events:none; filter:grayscale(.25); }
.blocked-note { margin-top:14px; padding:12px 14px; border-radius:14px; background:rgba(255,140,0,.08); border:1px solid rgba(255,140,0,.18); color:#ffdf9f; font-size:13px; line-height:1.5; }
.panel-card.glass-card > h3 { display:flex; align-items:center; gap:8px; }
.panel-card.glass-card > h3::before { content:'◆'; color:var(--accent-2); font-size:13px; text-shadow:0 0 12px rgba(240,138,60,.65); }
@media (max-width: 1000px) { .blocked-details-grid { grid-template-columns:1fr 1fr; } }
@media (max-width: 640px) { .blocked-hero-banner .hero-title { font-size:40px; } .blocked-shell .hero-info-inner { width:min(100% - 20px, 1180px); } .blocked-card-head { flex-direction:column; } .blocked-details-grid { grid-template-columns:1fr; } .blocked-actions-modern .btn { width:100%; } }
</style>

<script>
(function(){
  const unlockAt = new Date("<?= $unlockIso ?>").getTime();
  const cdEl = document.getElementById('countdown');
  const cdBoxEl = document.getElementById('countdownBox');
  const retryBtn = document.getElementById('retryBtn');

  function pad(n){ return String(n).padStart(2, '0'); }

  function fmt(ms){
    if (ms < 0) ms = 0;
    const s = Math.floor(ms / 1000);
    const m = Math.floor(s / 60);
    const h = Math.floor(m / 60);
    const d = Math.floor(h / 24);
    const mm = m % 60;
    const hh = h % 24;
    const ss = s % 60;

    if (d > 0) return `${d}d ${hh}h ${mm}m`;
    if (h > 0) return `${hh}h ${mm}m ${pad(ss)}s`;
    return `${mm}m ${pad(ss)}s`;
  }

  function tick(){
    const left = unlockAt - Date.now();
    const text = fmt(left);

    if (cdEl) cdEl.textContent = text;
    if (cdBoxEl) cdBoxEl.textContent = text;

    if (left <= 0) {
      if (retryBtn) {
        retryBtn.classList.remove('disabled');
        retryBtn.textContent = 'Tentar novamente';
      }
      clearInterval(timer);
    }
  }

  const timer = setInterval(tick, 250);
  tick();
})();
</script>

</body>
</html>
