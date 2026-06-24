<?php
require 'db.php';

$config = require __DIR__ . '/config.php';

$SUFFIX_CFG = $config['suffix'] ?? [];
$SUFFIX_ENABLED  = (bool)($SUFFIX_CFG['enabled'] ?? false);
$SUFFIX_OPTIONAL = (bool)($SUFFIX_CFG['optional'] ?? true);
$SUFFIX_DEFAULT  = (bool)($SUFFIX_CFG['default_use'] ?? false);
$SUFFIX_OPTIONS  = (array)($SUFFIX_CFG['options'] ?? []);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$msg = '';
$ok  = false;

function clientIp(): string {
    global $config;
    return app_client_ip($config);
}

function l2LastActiveNow(): int {
    return (int)floor(microtime(true) * 1000);
}

/** 3 opções fixas de sufixo */
$SUFFIX_OPTIONS = [
    'BR'   => 'br',
    'MAIN' => 'main',
    'VIP'  => 'vip',
];

/** CSRF */
if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_register'];

/** Anti-bot: tempo mínimo para enviar (em segundos) */
if (empty($_SESSION['reg_form_time'])) {
    $_SESSION['reg_form_time'] = microtime(true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CAPTCHA (obrigatório)
    $captcha = trim($_POST['captcha'] ?? '');
    $expected = $_SESSION['captcha_answer'] ?? null;
    $captchaTime = (int)($_SESSION['captcha_time'] ?? 0);

    if (!$msg) {
        if (!$expected || !$captchaTime || (time() - $captchaTime) > 180) {
            $msg = 'Captcha expirado. Atualize e tente novamente.';
        } elseif (!hash_equals((string)$expected, $captcha)) {
            $msg = 'Captcha inválido.';
        }
    }

    $ip = clientIp();

    // CSRF
    $csrfPost = $_POST['csrf'] ?? '';
    if (!hash_equals($csrf, $csrfPost)) {
        $msg = 'Falha de validação. Recarregue a página e tente novamente.';
    }

    // Honeypot
    $hp = trim($_POST['company'] ?? '');
    if (!$msg && $hp !== '') {
        $msg = 'Requisição inválida.';
    }

    // Tempo mínimo
    $t0 = (float)($_SESSION['reg_form_time'] ?? microtime(true));
    $elapsed = microtime(true) - $t0;
    if (!$msg && $elapsed < 2.5) {
        $msg = 'Registro muito rápido. Tente novamente.';
    }

    $baseUser = trim($_POST['user'] ?? '');
    $pass     = (string)($_POST['pass'] ?? '');
    $useSuffix = $SUFFIX_ENABLED && ($SUFFIX_OPTIONAL ? isset($_POST['use_suffix']) : true);
    $suffixKey = (string)($_POST['suffix'] ?? '');

    if (!$msg && $useSuffix && !isset($SUFFIX_OPTIONS[$suffixKey])) {
        $msg = 'Selecione um sufixo válido.';
    }

    if (!$msg && !preg_match('/^[a-zA-Z0-9_]{4,16}$/', $baseUser)) {
        $msg = 'Usuário inválido (use 4-16 caracteres: letras, números e _).';
    }

    if (!$msg && (strlen($pass) < 6 || strlen($pass) > 32)) {
        $msg = 'Senha inválida (6 a 32 caracteres).';
    }

    if ($useSuffix && isset($SUFFIX_OPTIONS[$suffixKey])) {
        $suffix = $SUFFIX_OPTIONS[$suffixKey];
        $loginFinal = strtolower($baseUser) . '@' . $suffix;
    } else {
        $suffix = null;
        $loginFinal = strtolower($baseUser);
    }

    // Rate limit por IP
    if (!$msg) {
        $stmt = $pdo->prepare("\n            SELECT COUNT(*)\n            FROM site_log\n            WHERE ip = ?\n              AND action IN ('register_success','register_fail')\n              AND time > UNIX_TIMESTAMP() - 3600\n        ");
        $stmt->execute([$ip]);

        if ((int)$stmt->fetchColumn() >= 5) {
            $msg = 'Limite de registros atingido. Tente novamente mais tarde.';
        }
    }

    // Criar conta
    if (!$msg) {
        $hashL2J  = base64_encode(sha1($pass, true));
        $hashSite = password_hash($pass, PASSWORD_ARGON2ID);

        try {
            $pdo->beginTransaction();

            $chk = $pdo->prepare("SELECT 1 FROM accounts WHERE login = ? LIMIT 1");
            $chk->execute([$loginFinal]);
            if ($chk->fetchColumn()) {
                throw new RuntimeException('Conta já existe.');
            }

            $ins = $pdo->prepare("\n                INSERT INTO accounts\n                    (login, password, password_site, access_level, lastactive, last_ip, failed_logins, last_failed, balance)\n                VALUES\n                    (?, ?, ?, 0, ?, ?, 0, 0, 0)\n            ");

            $ins->execute([$loginFinal, $hashL2J, $hashSite, l2LastActiveNow(), $ip]);

            $log = $pdo->prepare("\n                INSERT INTO site_log\n                    (ip, account, action, details, time)\n                VALUES\n                    (?, ?, 'register_success', ?, UNIX_TIMESTAMP())\n            ");
            $log->execute([$ip, $loginFinal, $useSuffix ? ('suffix=' . $suffix) : 'suffix=none']);

            $pdo->commit();

            $ok = true;
            $msg = 'Conta criada com sucesso: ' . $loginFinal;
            unset($_SESSION['captcha_answer'], $_SESSION['captcha_time']);

            $_SESSION['csrf_register'] = bin2hex(random_bytes(16));
            $_SESSION['reg_form_time'] = microtime(true);

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $log = $pdo->prepare("\n                INSERT INTO site_log\n                    (ip, account, action, details, time)\n                VALUES\n                    (?, ?, 'register_fail', ?, UNIX_TIMESTAMP())\n            ");
            $log->execute([$ip, $loginFinal ?? '-', 'error=' . substr($e->getMessage(), 0, 180)]);

            $msg = ($e instanceof RuntimeException) ? $e->getMessage() : 'Erro ao criar conta.';
        }
    }
}

$_SESSION['reg_form_time'] = microtime(true);
$siteName = $config['site']['name'] ?? 'Lineage II Server';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName); ?> - Criar Conta</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Crie sua conta no servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="auth-page register-page">
<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>
  <section class="hero-banner auth-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">COMECE SUA JORNADA</span>
      <h1 class="hero-title">Criar Conta</h1>
      <p class="hero-subtitle">Entre no mundo de <?= htmlspecialchars($siteName) ?> com uma conta segura e pronta para jogar.</p>
      <div class="hero-buttons">
        <a href="download.php" class="btn primary-gradient-btn">Baixar Jogo</a>
        <a href="login.php" class="btn secondary-outline-btn">Já tenho conta</a>
      </div>
    </div>
  </section>

  <section class="hero-info auth-shell">
    <div class="hero-info-inner">
      <section class="home-grid auth-grid">

        <div class="panel-card glass-card auth-info-card">
          <div class="card-glow"></div>
          <h3>Segurança da Conta</h3>
          <p>Use uma senha forte e guarde seus dados com cuidado.</p>
          <ul class="security-list auth-list">
            <li>Mínimo de 6 caracteres.</li>
            <li>Evite senhas já usadas em outros sites.</li>
            <li>Nunca compartilhe sua senha com ninguém.</li>
            <li>Resolva o captcha para confirmar que você é humano.</li>
          </ul>
          <div class="panel-image auth-image">
            <img src="assets/img/DIVUL_OBT.png" alt="Divulgação Oficial">
          </div>
        </div>

        <div class="panel-card glass-card auth-form-card">
          <div class="card-glow"></div>
          <form method="post" autocomplete="off" class="auth-form modern-auth-form">
            <h2>Criar Conta</h2>
            <p class="auth-form-subtitle">Preencha os dados abaixo para liberar seu acesso.</p>

            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_register']) ?>">
            <div style="position:absolute;left:-9999px;top:-9999px;" aria-hidden="true">
              <input type="text" name="company" tabindex="-1">
            </div>

            <label>Login</label>
            <div class="login-row">
              <input class="login-input" type="text" name="user" placeholder="Usuário" required minlength="4" maxlength="16" pattern="[A-Za-z0-9_]{4,16}" value="<?= htmlspecialchars($_POST['user'] ?? '') ?>">
            </div>

            <?php if ($SUFFIX_ENABLED && $SUFFIX_OPTIONAL): ?>
              <label class="suffix-toggle auth-suffix-toggle" for="useSuffix">
                <input type="checkbox" name="use_suffix" id="useSuffix" <?= ($SUFFIX_DEFAULT || isset($_POST['use_suffix'])) ? 'checked' : '' ?>>
                <span>Usar sufixo no login</span>
              </label>
            <?php endif; ?>

            <?php if ($SUFFIX_ENABLED): ?>
              <div class="suffix-row <?= (!$SUFFIX_OPTIONAL || isset($_POST['use_suffix']) || $SUFFIX_DEFAULT) ? 'active' : '' ?>" id="suffixRow">
                <select class="suffix-select" name="suffix" id="suffixSelect" <?= $SUFFIX_OPTIONAL ? '' : 'required' ?>>
                  <option value="" disabled <?= empty($_POST['suffix']) ? 'selected' : '' ?>>Escolha seu sufixo</option>
                  <?php foreach ($SUFFIX_OPTIONS as $k => $v): ?>
                    <option value="<?= htmlspecialchars($k) ?>" <?= (($_POST['suffix'] ?? '') === $k ? 'selected' : '') ?>>@<?= htmlspecialchars($v) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>

            <label>Senha</label>
            <input type="password" name="pass" placeholder="Senha" required minlength="6" maxlength="32">

            <label>Verificação Anti-Bot</label>
            <div class="captcha-row auth-captcha-row">
              <img class="captcha-img" src="captcha.php?<?= time() ?>" alt="captcha" onclick="this.src='captcha.php?'+Date.now()" title="Clique para atualizar">
              <input class="captcha-input" type="text" name="captcha" inputmode="numeric" autocomplete="off" placeholder="Resposta" required>
            </div>
            <small class="captcha-hint">Clique na imagem para gerar outro captcha.</small>

            <button type="submit" class="primary-gradient-btn auth-submit">Registrar</button>

            <?php if ($msg): ?>
              <div class="msg <?= $ok ? 'success' : 'error' ?> auth-message"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>

            <p class="login-hint <?= (!$SUFFIX_OPTIONAL || isset($_POST['use_suffix']) || $SUFFIX_DEFAULT) ? 'active' : '' ?>" id="loginHint">
              Dica: o login final será <strong>usuario@sufixo</strong> quando o sufixo estiver ativo.
            </p>
          </form>
        </div>

      </section>
    </div>
  </section>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
.auth-hero-banner .hero-title { font-size: clamp(42px, 7vw, 86px); }
.auth-shell { margin-top: 0; }
.auth-shell .hero-info-inner { width: min(1180px, calc(100% - 32px)); margin: 0 auto; }
.auth-grid { align-items: stretch; grid-template-columns: minmax(280px, .85fr) minmax(320px, 1.15fr); }
.auth-grid .panel-card { min-height: auto; }
.auth-info-card, .auth-form-card { position: relative; }
.auth-info-card h3, .auth-form-card h2 { font-family: 'Cinzel', serif; }
.auth-info-card h3::before { content: '◆'; color: var(--accent-2); font-size: 13px; margin-right: 8px; text-shadow: 0 0 12px rgba(240,138,60,.65); }
.auth-list { padding-left: 18px; margin-top: 14px; }
.auth-image { margin-top: 22px; }
.modern-auth-form { max-width: none; margin: 0; padding: 0; background: transparent; box-shadow: none; border-radius: 0; }
.modern-auth-form h2 { margin-bottom: 6px; color: #fff7ed; }
.auth-form-subtitle { margin: 0 0 18px; color: #d7c7b7; font-size: 13px; text-align: center; }
.modern-auth-form label { color: #f4d8b6; }
.auth-suffix-toggle { display: flex; align-items: center; gap: 10px; margin: 12px 0; color: #d7c7b7; }
.auth-suffix-toggle input { width: auto; height: auto; margin: 0; }
.suffix-row { display: none; margin-bottom: 14px; }
.suffix-row.active { display: block; }
.auth-submit { border: none; margin-top: 16px; height: 48px; }
.auth-message { margin-top: 14px; }
.login-hint { display: none; color: #d7c7b7; text-align: center; font-size: 12px; margin: 12px 0 0; }
.login-hint.active { display: block; }
@media (max-width: 860px) { .auth-grid { grid-template-columns: 1fr; } }
@media (max-width: 720px) { .auth-hero-banner .hero-title { font-size: 40px; } .auth-shell .hero-info-inner { width: min(100% - 20px, 1180px); } }
</style>
<script>
(function(){
  function bindSuffix(toggleId, rowId, selectId, hintId){
    const toggle = document.getElementById(toggleId);
    const row = document.getElementById(rowId);
    const select = document.getElementById(selectId);
    const hint = document.getElementById(hintId);
    if (!row) return;
    function apply(){
      const active = !toggle || toggle.checked;
      row.classList.toggle('active', active);
      if (hint) hint.classList.toggle('active', active);
      if (select && toggle) select.required = active;
    }
    if (toggle) toggle.addEventListener('change', apply);
    apply();
  }
  bindSuffix('useSuffix', 'suffixRow', 'suffixSelect', 'loginHint');
})();
</script>
</body>
</html>
