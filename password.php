<?php
require 'db.php';
session_start();

$msg = '';
$error = '';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$ip   = app_client_ip($config);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !app_verify_csrf('password_change')) {
    $error = 'Sessao expirada. Atualize a pagina e tente novamente.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $captcha     = trim($_POST['captcha'] ?? '');
    $expected    = $_SESSION['captcha_answer'] ?? null;
    $captchaTime = (int)($_SESSION['captcha_time'] ?? 0);

    $captchaOk = true;

    if (!$expected || !$captchaTime || (time() - $captchaTime) > 180) {
        $captchaOk = false;
        $error = 'Captcha expirado. Atualize e tente novamente.';
    } elseif ($captcha === '' || !hash_equals((string)$expected, (string)$captcha)) {
        $captchaOk = false;
        $error = 'Captcha invalido.';
    }

    unset($_SESSION['captcha_answer'], $_SESSION['captcha_time']);

    if (!$captchaOk) {
        $pdo->prepare("
            INSERT INTO site_log (ip, account, action, details, time)
            VALUES (?, ?, 'password_fail', 'invalid_captcha', UNIX_TIMESTAMP())
        ")->execute([$ip, $user]);
    } else {
        $current = (string)($_POST['current_pass'] ?? '');
        $new     = (string)($_POST['new_pass'] ?? '');
        $confirm = (string)($_POST['confirm_pass'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {
            $error = 'Preencha todos os campos.';
        } elseif ($new !== $confirm) {
            $error = 'As senhas nao coincidem.';
        } elseif (strlen($new) < 6 || strlen($new) > 32) {
            $error = 'A senha deve ter entre 6 e 32 caracteres.';
        } else {
            $stmt = $pdo->prepare("SELECT password_site FROM accounts WHERE login=?");
            $stmt->execute([$user]);
            $acc = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$acc || !password_verify($current, (string)$acc['password_site'])) {
                $error = 'Senha atual incorreta.';

                $pdo->prepare("
                    INSERT INTO site_log (ip, account, action, details, time)
                    VALUES (?, ?, 'password_fail', 'invalid_current', UNIX_TIMESTAMP())
                ")->execute([$ip, $user]);
            } else {
                $hashL2J  = base64_encode(sha1($new, true));
                $hashSite = password_hash($new, PASSWORD_ARGON2ID);

                $pdo->prepare("
                    UPDATE accounts
                    SET password = ?,
                        password_site = ?
                    WHERE login = ?
                ")->execute([$hashL2J, $hashSite, $user]);

                $pdo->prepare("
                    INSERT INTO site_log (ip, account, action, details, time)
                    VALUES (?, ?, 'password', 'change', UNIX_TIMESTAMP())
                ")->execute([$ip, $user]);

                $msg = 'Senha alterada com sucesso.';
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
  <title><?= htmlspecialchars($siteName); ?> - Seguran&ccedil;a da Conta</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Altere sua senha no servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="auth-page password-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar musica" title="Silenciar musica">&#128266;</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>
  <section class="hero-banner auth-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">SEGURANCA DA CONTA</span>
      <h1 class="hero-title">Trocar Senha</h1>
      <p class="hero-subtitle">Mantenha seu acesso protegido atualizando sua senha em um ambiente seguro.</p>
      <div class="hero-buttons">
        <a href="panel.php" class="btn primary-gradient-btn">Voltar ao Painel</a>
        <a href="logout.php" class="btn secondary-outline-btn">Sair da Conta</a>
      </div>
    </div>
  </section>

  <section class="hero-info auth-shell">
    <div class="hero-info-inner">
      <section class="home-grid auth-grid">

        <div class="panel-card glass-card auth-info-card">
          <div class="card-glow"></div>
          <h3>Protecao da Conta</h3>
          <p>Informe sua senha atual e escolha uma nova senha forte para proteger seu acesso.</p>

          <ul class="security-list auth-list">
            <li>Use entre 6 e 32 caracteres.</li>
            <li>Evite senhas ja utilizadas em outros sites.</li>
            <li>Nunca compartilhe sua senha com terceiros.</li>
          </ul>

          <div class="panel-image auth-image">
            <img src="assets/img/DIVUL_OBT.png" alt="Divulgacao Oficial">
          </div>
        </div>

        <div class="panel-card glass-card auth-form-card">
          <div class="card-glow"></div>

          <form method="post" class="auth-form modern-auth-form" autocomplete="off">
            <h2>Alterar Senha</h2>
            <p class="auth-form-subtitle">Confirme sua senha atual, defina a nova senha e resolva o captcha.</p>

            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('password_change')) ?>">

            <label>Senha atual</label>
            <input type="password" name="current_pass" placeholder="Senha atual" required>

            <label>Nova senha</label>
            <input type="password" name="new_pass" placeholder="Nova senha" required minlength="6" maxlength="32">

            <label>Confirmar nova senha</label>
            <input type="password" name="confirm_pass" placeholder="Confirmar nova senha" required minlength="6" maxlength="32">

            <label>Verificacao Anti-Bot</label>
            <div class="captcha-row auth-captcha-row">
              <img class="captcha-img"
                   src="captcha.php?<?= time() ?>"
                   alt="captcha"
                   onclick="this.src='captcha.php?'+Date.now()"
                   title="Clique para atualizar">

              <input class="captcha-input"
                     type="text"
                     name="captcha"
                     inputmode="numeric"
                     autocomplete="off"
                     placeholder="Resposta"
                     required>
            </div>

            <small class="captcha-hint">Clique na imagem para gerar outro captcha.</small>

            <button type="submit" class="primary-gradient-btn auth-submit">Salvar Alteracoes</button>

            <?php if ($msg): ?>
              <div class="msg success auth-message"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
              <div class="msg error auth-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
          </form>
        </div>

      </section>
    </div>
  </section>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

</body>
</html>
