<?php
session_start();

require 'db.php';

$config = require __DIR__ . '/config.php';

function loginNextTarget(string $next): string
{
    $next = trim($next);

    if (preg_match('/^panel\.php(?:[?#].*)?$/', $next)) {
        return $next;
    }

    return 'panel.php';
}

$loginNext = loginNextTarget((string)($_POST['next'] ?? $_GET['next'] ?? ''));

$SUFFIX_CFG      = $config['suffix'] ?? [];
$SUFFIX_ENABLED  = (bool)($SUFFIX_CFG['enabled'] ?? false);
$SUFFIX_OPTIONAL = (bool)($SUFFIX_CFG['optional'] ?? true);
$SUFFIX_DEFAULT  = (bool)($SUFFIX_CFG['default_use'] ?? false);
$SUFFIX_OPTIONS  = (array)($SUFFIX_CFG['options'] ?? []);

if (isset($_SESSION['user'])) {
    header('Location: ' . $loginNext);
    exit;
}

$msg = '';
$ip  = app_client_ip($config);
$suffixKey = (string)($_POST['suffix'] ?? '');

/* FIREWALL – BLOQUEIO PRÉVIO */
$stmt = $pdo->prepare("SELECT blocked_until, reason FROM site_firewall WHERE ip=?");
$stmt->execute([$ip]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

$blockedUntil = $row['blocked_until'] ?? null;
$reason       = $row['reason'] ?? 'blocked';

if ($blockedUntil && (int)$blockedUntil > time()) {
    header("Location: blocked.php?until=".(int)$blockedUntil."&reason=".urlencode($reason));
    exit;
}

/* LOGIN */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $baseUser  = trim($_POST['user'] ?? '');
    $pass      = (string)($_POST['pass'] ?? '');

    $useSuffix = $SUFFIX_ENABLED && ($SUFFIX_OPTIONAL ? isset($_POST['use_suffix']) : true);

    if ($baseUser === '' || $pass === '') {
        $msg = 'Dados inválidos.';
    }

    $user = strtolower($baseUser);

    if (!$msg && $useSuffix) {
        if (!isset($SUFFIX_OPTIONS[$suffixKey])) {
            $msg = 'Selecione um sufixo válido.';
        } else {
            $user .= '@' . $SUFFIX_OPTIONS[$suffixKey];
        }
    }

    if ($msg) {
        $pdo->prepare("\n            INSERT INTO site_log (ip, account, action, details, time)\n            VALUES (?, ?, 'login_fail', 'invalid_suffix', UNIX_TIMESTAMP())\n        ")->execute([$ip, $user]);
    } else {
        $captcha     = trim($_POST['captcha'] ?? '');
        $expected    = $_SESSION['captcha_answer'] ?? null;
        $captchaTime = (int)($_SESSION['captcha_time'] ?? 0);

        $captchaOk = true;

        if (!$expected || !$captchaTime || (time() - $captchaTime) > 180) {
            $captchaOk = false;
            $msg = 'Captcha expirado. Atualize e tente novamente.';
        } elseif ($captcha === '' || !hash_equals((string)$expected, (string)$captcha)) {
            $captchaOk = false;
            $msg = 'Captcha inválido.';
        }

        unset($_SESSION['captcha_answer'], $_SESSION['captcha_time']);

        if (!$captchaOk) {
            $pdo->prepare("\n                INSERT INTO site_log (ip, account, action, details, time)\n                VALUES (?, ?, 'login_fail', 'invalid_captcha', UNIX_TIMESTAMP())\n            ")->execute([$ip, $user]);
        } else {
            $stmt = $pdo->prepare("\n                SELECT password_site, failed_logins\n                FROM accounts\n                WHERE login=?\n            ");
            $stmt->execute([$user]);
            $acc = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$acc || !password_verify($pass, $acc['password_site'])) {
                $newFails = null;

                if ($acc) {
                    $newFails = ((int)$acc['failed_logins']) + 1;

                    $pdo->prepare("\n                        UPDATE accounts\n                        SET failed_logins = ?,\n                            last_failed = UNIX_TIMESTAMP()\n                        WHERE login=?\n                    ")->execute([$newFails, $user]);
                }

                $pdo->prepare("\n                    INSERT INTO site_log (ip, account, action, details, time)\n                    VALUES (?, ?, 'login_fail', 'invalid_credentials', UNIX_TIMESTAMP())\n                ")->execute([$ip, $user]);

                if ($acc && $newFails >= 5) {
                    $pdo->prepare("\n                        INSERT INTO site_firewall (ip, blocked_until, reason)\n                        VALUES (?, UNIX_TIMESTAMP() + 600, 'brute_force')\n                        ON DUPLICATE KEY UPDATE\n                            blocked_until = VALUES(blocked_until),\n                            reason = VALUES(reason)\n                    ")->execute([$ip]);

                    $pdo->prepare("\n                        INSERT INTO site_log (ip, account, action, details, time)\n                        VALUES (?, ?, 'firewall_block', 'brute_force', UNIX_TIMESTAMP())\n                    ")->execute([$ip, $user]);
                }

                $msg = 'Usuário ou senha inválidos.';
            } else {
                session_regenerate_id(true);

                $pdo->prepare("\n                    UPDATE accounts\n                    SET failed_logins = 0,\n                        last_ip = ?\n                    WHERE login=?\n                ")->execute([$ip, $user]);

                $pdo->prepare("\n                    INSERT INTO site_log (ip, account, action, time)\n                    VALUES (?, ?, 'login_success', UNIX_TIMESTAMP())\n                ")->execute([$ip, $user]);

                $_SESSION['user'] = $user;
                header('Location: ' . $loginNext);
                exit;
            }
        }
    }
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName); ?> - Login</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Acesse sua conta no servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.1">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="auth-page login-page">
<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>
  <section class="hero-banner auth-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">ÁREA DO JOGADOR</span>
      <h1 class="hero-title">Login</h1>
      <p class="hero-subtitle">Acesse sua conta para gerenciar personagens, saldo e recursos do servidor.</p>
      <div class="hero-buttons">
        <a href="<?= htmlspecialchars($loginNext) ?>" class="btn primary-gradient-btn">Abrir Painel</a>
        <a href="register.php" class="btn secondary-outline-btn">Criar Conta</a>
      </div>
    </div>
  </section>

  <section class="hero-info auth-shell">
    <div class="hero-info-inner">
      <section class="home-grid auth-grid">

        <div class="panel-card glass-card auth-info-card">
          <div class="card-glow"></div>
          <h3>Bem-vindo ao <?= htmlspecialchars($siteName); ?></h3>
          <p>Sua diversão é nossa satisfação. Entre e continue sua jornada em Interlude.</p>
          <ul class="security-list auth-list">
            <li>Use seus dados de acesso com segurança.</li>
            <li>Respeite outros jogadores e a comunidade.</li>
            <li>Após 5 falhas, o IP pode ser bloqueado temporariamente.</li>
          </ul>
          <div class="panel-image auth-image">
            <img src="assets/img/DIVUL_OBT.png" alt="Divulgação Oficial">
          </div>
        </div>

        <div class="panel-card glass-card auth-form-card">
          <div class="card-glow"></div>
          <form method="post" autocomplete="off" class="auth-form modern-auth-form">
            <input type="hidden" name="next" value="<?= htmlspecialchars($loginNext) ?>">
            <h2>Acessar Conta</h2>
            <p class="auth-form-subtitle">Informe seu login, senha e captcha para continuar.</p>

            <label>Login</label>
            <div class="login-row">
              <input class="login-input" type="text" name="user" placeholder="Usuário" required minlength="3" maxlength="16" pattern="[A-Za-z0-9_]{3,16}" value="<?= htmlspecialchars($_POST['user'] ?? '') ?>">
            </div>

            <?php if ($SUFFIX_ENABLED && $SUFFIX_OPTIONAL): ?>
              <label class="suffix-toggle auth-suffix-toggle" for="useSuffixLogin">
                <input type="checkbox" name="use_suffix" id="useSuffixLogin" <?= ($SUFFIX_DEFAULT || isset($_POST['use_suffix'])) ? 'checked' : '' ?>>
                <span>Usar sufixo no login</span>
              </label>
            <?php endif; ?>

            <?php if ($SUFFIX_ENABLED): ?>
              <div class="suffix-row <?= (!$SUFFIX_OPTIONAL || isset($_POST['use_suffix']) || $SUFFIX_DEFAULT) ? 'active' : '' ?>" id="suffixRowLogin">
                <select class="suffix-select" name="suffix" id="suffixSelectLogin" <?= $SUFFIX_OPTIONAL ? '' : 'required' ?>>
                  <option value="" disabled <?= empty($suffixKey) ? 'selected' : '' ?>>Escolha seu sufixo</option>
                  <?php foreach ($SUFFIX_OPTIONS as $k => $v): ?>
                    <option value="<?= htmlspecialchars($k) ?>" <?= ($suffixKey === $k ? 'selected' : '') ?>>@<?= htmlspecialchars($v) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>

            <label>Senha</label>
            <input type="password" name="pass" placeholder="Senha" required>

            <label>Verificação Anti-Bot</label>
            <div class="captcha-row auth-captcha-row">
              <img class="captcha-img" src="captcha.php?<?= time() ?>" alt="captcha" onclick="this.src='captcha.php?'+Date.now()" title="Clique para atualizar">
              <input class="captcha-input" type="text" name="captcha" inputmode="numeric" autocomplete="off" placeholder="Resposta" required>
            </div>
            <small class="captcha-hint">Clique na imagem para gerar outro captcha.</small>

            <button type="submit" class="primary-gradient-btn auth-submit">Entrar</button>

            <?php if ($msg): ?>
              <div class="msg error auth-message"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>

            <p class="auth-bottom-link">Ainda não tem conta? <a href="register.php">Criar conta agora</a></p>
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
.auth-bottom-link { text-align: center; color: #d7c7b7; font-size: 13px; margin: 14px 0 0; }
.auth-bottom-link a { color: var(--accent-3); text-decoration: none; font-weight: 800; }
.auth-bottom-link a:hover { color: #fff7ed; }
@media (max-width: 860px) { .auth-grid { grid-template-columns: 1fr; } }
@media (max-width: 720px) { .auth-hero-banner .hero-title { font-size: 40px; } .auth-shell .hero-info-inner { width: min(100% - 20px, 1180px); } }
</style>
<script>
(function(){
  function bindSuffix(toggleId, rowId, selectId){
    const toggle = document.getElementById(toggleId);
    const row = document.getElementById(rowId);
    const select = document.getElementById(selectId);
    if (!row) return;
    function apply(){
      const active = !toggle || toggle.checked;
      row.classList.toggle('active', active);
      if (select && toggle) select.required = active;
    }
    if (toggle) toggle.addEventListener('change', apply);
    apply();
  }
  bindSuffix('useSuffixLogin', 'suffixRowLogin', 'suffixSelectLogin');
})();
</script>
</body>
</html>
