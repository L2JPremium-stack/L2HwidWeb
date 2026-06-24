<?php
// ===== DEBUG (remova em produção) =====
// ===== bootstrap =====
$config = require 'config.php';
$displayErrors = !empty($config['debug']['display_errors']);
ini_set('display_errors', $displayErrors ? '1' : '0');
ini_set('display_startup_errors', $displayErrors ? '1' : '0');
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/includes/access-levels.php';
session_start();
date_default_timezone_set('America/Sao_Paulo');
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}



/**
 * Baseado no seu ClassId.java (id = ordinal()).
 * "Mage" aqui = qualquer ClassType.MYSTIC ou ClassType.PRIEST.
 *
 * Importante:
 * - Isso não depende de "lista mínima".
 * - Se você alterar/editar o enum (ordem/novas classes), atualize esta lista.
 */
function classIsMage(int $classId): bool
{
    static $MAGE_IDS = [
        // =========================
        // HUMAN (Mystic/Priest)
        // =========================
        10, // HUMAN_MYSTIC
        11, // HUMAN_WIZARD
        12, // SORCERER
        13, // NECROMANCER
        14, // WARLOCK
        15, // CLERIC (PRIEST)
        16, // BISHOP (PRIEST)
        17, // PROPHET (PRIEST)

        // =========================
        // ELF (Mystic/Priest)
        // =========================
        25, // ELVEN_MYSTIC
        26, // ELVEN_WIZARD
        27, // SPELLSINGER
        28, // ELEMENTAL_SUMMONER
        29, // ELVEN_ORACLE (PRIEST)
        30, // ELVEN_ELDER (PRIEST)

        // =========================
        // DARK ELF (Mystic/Priest)
        // =========================
        38, // DARK_MYSTIC
        39, // DARK_WIZARD
        40, // SPELLHOWLER
        41, // PHANTOM_SUMMONER
        42, // SHILLIEN_ORACLE (PRIEST)
        43, // SHILLIEN_ELDER (PRIEST)

        // =========================
        // ORC (Mystic)
        // =========================
        60, // ORC_MYSTIC
        61, // ORC_SHAMAN
        62, // OVERLORD
        63, // WARCRYER

        // =========================
        // 3rd classes (Mystic/Priest)
        // =========================
        105, // ARCHMAGE
        106, // SOULTAKER
        107, // ARCANA_LORD
        108, // CARDINAL
        109, // HIEROPHANT

        114, // MYSTIC_MUSE
        115, // ELEMENTAL_MASTER
        116, // EVAS_SAINT

        121, // STORM_SCREAMER
        122, // SPECTRAL_MASTER
        123, // SHILLIEN_SAINT

        126, // DOMINATOR
        127, // DOOMCRYER
    ];

    return in_array($classId, $MAGE_IDS, true);
}


function getRaceKey(int $raceId): string
{
    // 0 Human, 1 Elf, 2 DarkElf, 3 Orc, 4 Dwarf
    $raceKey = 'human';
    if ($raceId === 1) $raceKey = 'elf';
    elseif ($raceId === 2) $raceKey = 'dark';
    elseif ($raceId === 3) $raceKey = 'orc';
    elseif ($raceId === 4) $raceKey = 'dwarf';
    return $raceKey;
}
function accessLevelLabel(int $level): string
{
	if ($level === APP_ACCOUNT_BAN_ACCESS_LEVEL) return 'Banned';
    if ($level === 1) return 'GM / Admin';
    if ($level === 0) return 'Member';
    return 'Staff (' . $level . ')';
}

function normalizeL2Timestamp($value): ?int
{
    if ($value === null) {
        return null;
    }

    $value = trim((string)$value);
    if ($value === '' || !is_numeric($value)) {
        return null;
    }

    $timestamp = (int)$value;
    if ($timestamp <= 0) {
        return null;
    }

    // L2J usually stores lastactive in milliseconds. PHP date() expects seconds.
    while ($timestamp > 9999999999) {
        $timestamp = (int)floor($timestamp / 1000);
    }

    return $timestamp;
}

function formatL2Timestamp($value, string $format): string
{
    $timestamp = normalizeL2Timestamp($value);

    return $timestamp ? date($format, $timestamp) : '-';
}


function getSexKey(int $sex): string
{
    // 0 male, 1 female
    return ($sex === 1) ? 'female' : 'male';
}

function resolveRaceIcon(int $raceId, int $sex, int $classId): string
{
    $raceKey = getRaceKey($raceId);       // human/elf/dark/orc/dwarf
    $sexKey  = getSexKey($sex);           // male/female
    $typeKey = classIsMage($classId) ? 'mage' : 'fighter';

    // Apenas essas raças têm ícones separados por type, conforme sua pasta
    $useType = in_array($raceKey, ['human', 'orc'], true);

    $baseDir = __DIR__ . '/assets/img/races/';
    $baseUrl = 'assets/img/races/';
    $exts    = ['jpg', 'png', 'webp'];

    // 1) tenta com type (human/orc)
    if ($useType) {
        foreach ($exts as $ext) {
            $file = "{$raceKey}_{$sexKey}_{$typeKey}.{$ext}";
            if (is_file($baseDir . $file)) {
                return $baseUrl . $file;
            }
        }
    }

    // 2) tenta sem type (elf/dark/dwarf e fallback geral)
    foreach ($exts as $ext) {
        $file = "{$raceKey}_{$sexKey}.{$ext}";
        if (is_file($baseDir . $file)) {
            return $baseUrl . $file;
        }
    }

    // 3) fallback
    foreach ($exts as $ext) {
        $file = "unknow.{$ext}";
        if (is_file($baseDir . $file)) {
            return $baseUrl . $file;
        }
    }

    // último fallback (caso não exista nem unknow.*)
    return $baseUrl . 'unknow.jpg';
}

$HEARTBEAT_LIMIT = 90; // segundos




function isServerOnline(array $row, int $limit): bool
{
    if (($row['status'] ?? 'OFFLINE') !== 'ONLINE')
        return false;

    if (empty($row['last_heartbeat']))
        return false;

    return (time() - strtotime($row['last_heartbeat'])) <= $limit;
}

/* =========================
   SERVER STATUS (DATABASE)
========================= */
$stmt = $pdo->query("
    SELECT server_type, status, last_heartbeat
    FROM server_status
");

$serverStatus = [
    'LOGIN' => ['status' => 'OFFLINE', 'last_heartbeat' => null],
    'GAME'  => ['status' => 'OFFLINE', 'last_heartbeat' => null]
];

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $serverStatus[$row['server_type']] = $row;
}


/* =========================
   SERVER STATUS (PORT CHECK)
========================= */
$checkHost   = $config['servers']['check_host'] ?? '127.0.0.1';
$displayHost = $config['servers']['display_host'] ?? $checkHost;
$timeout     = (float)($config['servers']['timeout'] ?? 0.6);

$loginName = $config['servers']['login']['name'] ?? 'Login Server';
$gameName  = $config['servers']['game']['name'] ?? 'Game Server';

$isLoginOnline = isServerOnline($serverStatus['LOGIN'], $HEARTBEAT_LIMIT);
$isGameOnline  = isServerOnline($serverStatus['GAME'],  $HEARTBEAT_LIMIT);

$loginClass = $isLoginOnline ? 'online' : 'offline';
$gameClass  = $isGameOnline  ? 'online' : 'offline';

$loginText  = $isLoginOnline ? 'Online' : 'Offline';
$gameText   = $isGameOnline ? 'Online' : 'Offline';



$user = $_SESSION['user'];
$ip   = app_client_ip($config);

$renameCfg = $config['character_rename'] ?? [];
$renameEnabled = !empty($renameCfg['enabled']);
$renameCost = max(0, (int)($renameCfg['cost'] ?? 100));
$renameMinLength = max(1, (int)($renameCfg['min_length'] ?? 3));
$renameMaxLength = max($renameMinLength, (int)($renameCfg['max_length'] ?? 16));
$renameRequireOffline = !empty($renameCfg['require_offline']);

function renameRedirect(string $type, string $code): void
{
    $param = $type === 'success' ? 'rename_success' : 'rename_error';
    header('Location: panel.php?' . $param . '=' . urlencode($code) . '#rename-card');
    exit;
}

function renameErrorMessage(string $code): string
{
    $messages = [
        'disabled' => 'Troca de nick indisponivel no momento.',
        'csrf' => 'Sessao expirada. Atualize a pagina e tente novamente.',
        'char' => 'Selecione um personagem valido da sua conta.',
        'name' => 'Nick invalido. Use apenas letras e numeros, comecando por uma letra.',
        'same' => 'O novo nick deve ser diferente do atual.',
        'taken' => 'Este nick ja esta em uso.',
        'balance' => 'Saldo insuficiente para trocar o nick.',
        'online' => 'O personagem precisa estar offline para trocar o nick.',
        'lock' => 'Outra troca de nick esta em andamento. Tente novamente em alguns segundos.',
        'fail' => 'Nao foi possivel trocar o nick agora.',
    ];

    return $messages[$code] ?? $messages['fail'];
}

function renameSuccessMessage(string $code): string
{
    return $code === '1' ? 'Nick alterado com sucesso.' : 'Operacao concluida.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['panel_action'] ?? '') === 'character_rename') {
    if (!$renameEnabled) {
        renameRedirect('error', 'disabled');
    }

    if (!app_verify_csrf('character_rename')) {
        renameRedirect('error', 'csrf');
    }

    $charId = (int)($_POST['rename_char_id'] ?? 0);
    $newName = trim((string)($_POST['new_char_name'] ?? ''));
    $newNameLength = strlen($newName);

    if ($charId <= 0) {
        renameRedirect('error', 'char');
    }

    if (
        $newNameLength < $renameMinLength ||
        $newNameLength > $renameMaxLength ||
        !preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $newName)
    ) {
        renameRedirect('error', 'name');
    }

    $renameLockName = 'site_character_rename_' . sha1(strtolower($newName));
    $renameGotLock = false;

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare("SELECT GET_LOCK(?, 10)");
        $lockStmt->execute([$renameLockName]);
        $renameGotLock = ((int)$lockStmt->fetchColumn() === 1);

        if (!$renameGotLock) {
            throw new RuntimeException('lock');
        }

        $stmt = $pdo->prepare("SELECT balance FROM accounts WHERE login=? FOR UPDATE");
        $stmt->execute([$user]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$account || (int)($account['balance'] ?? 0) < $renameCost) {
            throw new RuntimeException('balance');
        }

        $stmt = $pdo->prepare("
            SELECT obj_Id, char_name, online
            FROM characters
            WHERE obj_Id=?
              AND account_name=?
              AND (deletetime IS NULL OR deletetime = 0)
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$charId, $user]);
        $char = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$char) {
            throw new RuntimeException('char');
        }

        $oldName = (string)$char['char_name'];

        if (strcasecmp($oldName, $newName) === 0) {
            throw new RuntimeException('same');
        }

        if ($renameRequireOffline && (int)($char['online'] ?? 0) === 1) {
            throw new RuntimeException('online');
        }

        $stmt = $pdo->prepare("
            SELECT obj_Id
            FROM characters
            WHERE char_name=?
              AND obj_Id<>?
              AND (deletetime IS NULL OR deletetime = 0)
            LIMIT 1
        ");
        $stmt->execute([$newName, $charId]);

        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('taken');
        }

        if ($renameCost > 0) {
            $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE login=? AND balance >= ?");
            $stmt->execute([$renameCost, $user, $renameCost]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('balance');
            }
        }

        $stmt = $pdo->prepare("UPDATE characters SET char_name=? WHERE obj_Id=? AND account_name=?");
        $stmt->execute([$newName, $charId, $user]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('char');
        }

        $details = 'Trocou nick do personagem ' . $oldName . ' para ' . $newName . '. Custo: ' . $renameCost;
        $stmt = $pdo->prepare("
            INSERT INTO site_log (ip, account, action, details, time)
            VALUES (?, ?, 'character_rename', ?, UNIX_TIMESTAMP())
        ");
        $stmt->execute([$ip, $user, $details]);

        $pdo->commit();

        if ($renameGotLock) {
            try {
                $releaseStmt = $pdo->prepare("SELECT RELEASE_LOCK(?)");
                $releaseStmt->execute([$renameLockName]);
            } catch (Throwable $ignored) {
            }
            $renameGotLock = false;
        }

        renameRedirect('success', '1');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($renameGotLock) {
            try {
                $releaseStmt = $pdo->prepare("SELECT RELEASE_LOCK(?)");
                $releaseStmt->execute([$renameLockName]);
            } catch (Throwable $ignored) {
            }
        }

        $allowed = ['balance', 'char', 'same', 'online', 'taken', 'lock'];
        $code = in_array($e->getMessage(), $allowed, true) ? $e->getMessage() : 'fail';
        renameRedirect('error', $code);
    }
}

$renameErrorRaw = $_GET['rename_error'] ?? '';
$renameSuccessRaw = $_GET['rename_success'] ?? '';
$renameError = is_scalar($renameErrorRaw) && $renameErrorRaw !== '' ? renameErrorMessage((string)$renameErrorRaw) : '';
$renameSuccess = is_scalar($renameSuccessRaw) && $renameSuccessRaw !== '' ? renameSuccessMessage((string)$renameSuccessRaw) : '';



/* =========================
   INFO DA CONTA
========================= */
$stmt = $pdo->prepare("
    SELECT access_level, lastactive, last_ip, failed_logins, balance
    FROM accounts
    WHERE login=?
");
$stmt->execute([$user]);
$acc = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    'access_level' => 0,
    'lastactive' => null,
    'last_ip' => '-',
    'failed_logins' => 0,
	'balance' => 0
];

$balanceWithdrawalCfg = $config['balance_withdrawal'] ?? [];
$hideSiteBalance = !empty($balanceWithdrawalCfg['hide_site_balance']);
$adminAllowedLevels = $config['admin']['allowed_access_levels'] ?? [1, 2];
if (!is_array($adminAllowedLevels)) {
    $adminAllowedLevels = [1, 2];
}
$adminAllowedLevels = array_map('intval', $adminAllowedLevels);
$canAccessAdmin = in_array((int)($acc['access_level'] ?? 0), $adminAllowedLevels, true);

$adminPendingWithdrawals = [];
$adminPendingWithdrawTotal = 0;

if ($canAccessAdmin) {
    try {
        $adminPendingWithdrawTotal = (int)$pdo
            ->query("SELECT COUNT(*) FROM site_balance_withdrawals WHERE status='pending'")
            ->fetchColumn();

        if ($adminPendingWithdrawTotal > 0) {
            $adminPendingWithdrawStmt = $pdo->query("
                SELECT id, account, amount_balance, amount_brl, pix_key_type, created_at
                FROM site_balance_withdrawals
                WHERE status='pending'
                ORDER BY created_at DESC, id DESC
                LIMIT 5
            ");
            $adminPendingWithdrawals = $adminPendingWithdrawStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $ignored) {
        $adminPendingWithdrawals = [];
        $adminPendingWithdrawTotal = 0;
    }
}

/* =========================
   PERSONAGENS DA CONTA (até 7)
========================= */
$maxChars = 7;

$charsStmt = $pdo->prepare("
    SELECT
        obj_Id,
        char_slot,
        char_name,
        level,
        race,
        sex,
        classid,
        base_class,
        pvpkills,
        pkkills,
        karma,
        title,
        clanid,
        online,
        onlinetime,
        lastAccess,
        nobless,
        hero,
        vip,
        vip_end,
        aio,
        aio_end
    FROM characters
    WHERE account_name = ?
      AND (deletetime IS NULL OR deletetime = 0)
    ORDER BY char_slot ASC, lastAccess DESC
    LIMIT {$maxChars}
");
$charsStmt->execute([$user]);
$characters = $charsStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   ÚLTIMAS AÇÕES
========================= */
$historyPerPage = 5;
$historyPageRaw = $_GET['history_page'] ?? 1;
$historyPage = is_scalar($historyPageRaw) ? max(1, (int)$historyPageRaw) : 1;

$historyCountStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM site_log
    WHERE account=?
");
$historyCountStmt->execute([$user]);
$historyTotal = (int)$historyCountStmt->fetchColumn();
$historyTotalPages = max(1, (int)ceil($historyTotal / $historyPerPage));
$historyPage = min($historyPage, $historyTotalPages);
$historyOffset = ($historyPage - 1) * $historyPerPage;

$logs = $pdo->prepare("
    SELECT action, details, time
    FROM site_log
    WHERE account=?
    ORDER BY time DESC
    LIMIT {$historyPerPage} OFFSET {$historyOffset}
");
$logs->execute([$user]);
$history = $logs->fetchAll(PDO::FETCH_ASSOC);

function historyPageUrl(int $page): string
{
    $params = $_GET;

    if ($page <= 1) {
        unset($params['history_page']);
    } else {
        $params['history_page'] = $page;
    }

    $query = http_build_query($params);
    return 'panel.php' . ($query ? '?' . $query : '') . '#activity-history';
}

/* =========================
   MÉTRICAS DO SERVIDOR
========================= */
$totalAccounts = (int)$pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn();
$totalChars    = (int)$pdo->query("SELECT COUNT(*) FROM characters")->fetchColumn();

/* =========================
   TOP PVP / PK
========================= */
$limitTop = 1; // ajuste aqui: 3, 5, 10...

$topPvp = $pdo->prepare("
    SELECT char_name, level, pvpkills
    FROM characters
    WHERE pvpkills IS NOT NULL
    ORDER BY pvpkills DESC, level DESC, char_name ASC
    LIMIT {$limitTop}
");
$topPvp->execute();
$topPvpList = $topPvp->fetchAll(PDO::FETCH_ASSOC);

$topPk = $pdo->prepare("
    SELECT char_name, level, pkkills
    FROM characters
    WHERE pkkills IS NOT NULL
    ORDER BY pkkills DESC, level DESC, char_name ASC
    LIMIT {$limitTop}
");
$topPk->execute();
$topPkList = $topPk->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($config['site']['name']); ?> - Painel do Usuário</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Painel do usuário do servidor <?= htmlspecialchars($config['site']['name'] ?? 'Lineage II Server') ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <link rel="stylesheet" href="assets/css/panel.css?v=1.3">
  <script src="assets/js/app.js?v=1.2" defer></script>
</head>
<body class="user-panel-page">

<?php require __DIR__ . '/partials/header.php'; ?>

<main>
<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

  <!-- HERO BANNER: mesmo modelo da index/painel -->
  <section class="hero-banner news-hero-banner">
    <div class="hero-overlay"></div>
  <div class="hero-content">
    <span class="hero-chronicle">ÁREA DO USUÁRIO</span>
    <h1 class="hero-title">Painel da Conta</h1>
    <p class="hero-subtitle">
      Bem-vindo, <strong style="color:#ffd08a;"><?= htmlspecialchars($user) ?></strong>. Gerencie seus personagens, saldo e recursos.
    </p>
    <div class="hero-buttons">
      <a href="download.php" class="btn primary-gradient-btn">Download</a>
      <?php if ($canAccessAdmin): ?>
        <a href="admin/index.php" class="btn secondary-outline-btn">Admin</a>
      <?php endif; ?>
      <a href="logout.php" class="btn secondary-outline-btn">Sair da Conta</a>
    </div>
  </div>
  </section>
  
 

<!-- LAYOUT PRINCIPAL: SIDEBAR + MAIN -->
<div class="panel-layout-wrapper">
  <div class="panel-layout">

    <!-- ==================== SIDEBAR ==================== -->
    <aside class="panel-sidebar">

      <!-- Perfil da Conta -->
      <div class="panel-sidebar-card sidebar-profile">
        <?php
          $avatarHash = hash('sha256', strtolower($user));
          $avatarFile = __DIR__ . '/assets/img/avatars/' . $avatarHash . '.jpg';
          $avatarUrl  = is_file($avatarFile)
            ? 'assets/img/avatars/' . $avatarHash . '.jpg?v=' . filemtime($avatarFile)
            : null;
        ?>
        <div class="sidebar-avatar-ring" id="avatarRing" title="Clique para alterar sua foto de perfil" role="button" tabindex="0" aria-label="Alterar foto de perfil">
          <?php if ($avatarUrl): ?>
            <img id="avatarImg" class="sidebar-avatar-img" src="<?= htmlspecialchars($avatarUrl) ?>" alt="Avatar de <?= htmlspecialchars($user) ?>">
          <?php else: ?>
            <span id="avatarEmoji" class="sidebar-avatar-emoji">👤</span>
          <?php endif; ?>
          <div class="sidebar-avatar-overlay" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M20 5h-2.83l-1.41-1.41C15.37 3.21 14.7 3 14 3h-4c-.7 0-1.37.21-1.76.59L6.83 5H4C2.9 5 2 5.9 2 7v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm-8 13c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.65 0-3 1.35-3 3s1.35 3 3 3 3-1.35 3-3-1.35-3-3-3z"/></svg>
            <span>Alterar Foto</span>
          </div>
        </div>
        <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none" aria-hidden="true">
        <div class="sidebar-username"><?= htmlspecialchars($user) ?></div>
        <div class="sidebar-user-level"><?= htmlspecialchars(accessLevelLabel((int)($acc['access_level'] ?? 0))) ?></div>

        <?php if (!$hideSiteBalance): ?>
        <div class="sidebar-balance">
          <span class="sidebar-balance-label">Saldo</span>
          <span class="sidebar-balance-value">💰 <?= number_format((int)($acc['balance'] ?? 0), 0, ',', '.') ?></span>
        </div>
        <?php endif; ?>

        <div class="sidebar-stats-grid">
          <div class="sidebar-stat">
            <span class="sidebar-stat-label">Chars</span>
            <span class="sidebar-stat-value"><?= count($characters) ?>/<?= (int)$maxChars ?></span>
          </div>
          <div class="sidebar-stat">
            <span class="sidebar-stat-label">Falhas</span>
            <span class="sidebar-stat-value"><?= (int)($acc['failed_logins'] ?? 0) ?></span>
          </div>
          <div class="sidebar-stat">
            <span class="sidebar-stat-label">Acesso</span>
            <span class="sidebar-stat-value"><?= formatL2Timestamp($acc['lastactive'] ?? null, 'H:i') ?></span>
          </div>
        </div>

        <div class="sidebar-last-activity">
          Última atividade
          <strong><?= formatL2Timestamp($acc['lastactive'] ?? null, 'd/m/Y H:i') ?></strong>
        </div>

        <div class="sidebar-actions">
          <a href="password.php" class="btn primary-gradient-btn" style="flex:1;font-size:11px;">🔒 Trocar Senha</a>
        </div>
      </div>
      <!-- Navegação Interna -->
      <div class="panel-sidebar-card sidebar-nav">
        <div class="sidebar-section-title">Navegação</div>
        <nav class="sidebar-nav-list">
          <a href="#section-characters" class="sidebar-nav-item">⚔️ Personagens</a>
          <a href="#section-donation" class="sidebar-nav-item">💳 Doação</a>
          <?php if (!$hideSiteBalance): ?>
          <a href="#section-transfer" class="sidebar-nav-item">🔄 Transferência</a>
          <?php endif; ?>
          <a href="#section-market" class="sidebar-nav-item">🏪 Mercado</a>
          <a href="#rename-card" class="sidebar-nav-item">✏️ Trocar Nick</a>
          <a href="#section-withdraw" class="sidebar-nav-item">💸 Saque PIX</a>
          <a href="#activity-history" class="sidebar-nav-item">📋 Histórico</a>
          <a href="password.php" class="sidebar-nav-item">🔒 Segurança</a>
        </nav>
      </div>




    </aside>
    <!-- /SIDEBAR -->

    <!-- ==================== MAIN CONTENT ==================== -->
    <div class="panel-main">

      <!-- Chips de navegação (visíveis apenas em mobile) -->
      <div class="panel-nav-chips">
        <a href="#section-characters" class="nav-chip">⚔️ Personagens</a>
        <a href="#section-donation" class="nav-chip">💳 Doação</a>
        <?php if (!$hideSiteBalance): ?>
        <a href="#section-transfer" class="nav-chip">🔄 Transferência</a>
        <?php endif; ?>
        <a href="#section-market" class="nav-chip">🏪 Mercado</a>
        <a href="#rename-card" class="nav-chip">✏️ Nick</a>
        <a href="#section-withdraw" class="nav-chip">💸 Saque</a>
        <a href="#activity-history" class="nav-chip">📋 Histórico</a>
      </div>
<!--
     <div class="panel-card glass-card panel-section" id="section-characters">
        <div class="card-glow"></div>
      <!-- Status do Servidor -->
	   <!--
      <div class="panel-sidebar-card sidebar-server-status">
        <div class="sidebar-section-title">Status do Servidor</div>
        <div class="status-monitor">
          <div class="status-device">
            <div class="status-info-row">
              <span class="status-name"><?= htmlspecialchars($loginName) ?></span>
              <span class="status-indicator <?= $loginClass ?>-glow"><span class="pulse-dot"></span><?= $loginText ?></span>
            </div>
          </div>
          <div class="status-device">
            <div class="status-info-row">
              <span class="status-name"><?= htmlspecialchars($gameName) ?></span>
              <span class="status-indicator <?= $gameClass ?>-glow"><span class="pulse-dot"></span><?= $gameText ?></span>
            </div>
          </div>
        </div>
      </div>
	   </div>-->
      <!-- ── PERSONAGENS ── -->
      <div class="panel-card glass-card panel-section" id="section-characters">
        <div class="card-glow"></div>
        <h3>Personagens da Conta</h3>

        <?php if (empty($characters)): ?>
          <p style="color:#cfd6ff;">Nenhum personagem encontrado nesta conta.</p>
        <?php else: ?>
          <div class="char-grid">
            <?php foreach ($characters as $c): ?>
              <?php
                $raceId  = (int)($c['race'] ?? 0);
                $sex     = (int)($c['sex'] ?? 0);
                $classId = (int)($c['classid'] ?? 0);
                $iconPath = resolveRaceIcon($raceId, $sex, $classId);
                $charId = (int)$c['obj_Id'];
                $name   = $c['char_name'] ?? '';
                $levelC = (int)($c['level'] ?? 0);
                $pvp    = (int)($c['pvpkills'] ?? 0);
                $pk     = (int)($c['pkkills'] ?? 0);
                $online = (int)($c['online'] ?? 0) === 1;
              ?>
              <button class="char-tile" type="button" data-char="<?= $charId ?>">
                <img class="char-icon" src="<?= htmlspecialchars($iconPath) ?>" onerror="this.src='assets/img/races/unknow.jpg';" alt="avatar" width="64" height="64">
                <div class="char-meta">
                  <div class="char-name">
                    <?= htmlspecialchars($name) ?>
                    <span class="dot <?= $online ? 'on' : 'off' ?>"></span>
                  </div>
                  <div class="char-sub">• Lv <?= $levelC ?> • PvP <?= $pvp ?> • PK <?= $pk ?></div>
                </div>
              </button>
            <?php endforeach; ?>
          </div>

          <script>
            window.__chars = <?= json_encode($characters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
          </script>
        <?php endif; ?>
      </div>

      <!-- ── DOAÇÃO + TRANSFERÊNCIA (duo-grid) ── -->
      <div class="panel-duo-wrap">
        <div class="panel-card glass-card panel-section" id="section-donation">
          <div class="card-glow"></div>
          <?php require __DIR__ . '/panel_donation_block.php'; ?>
        </div>
        <?php if (!$hideSiteBalance): ?>
        <div class="panel-card glass-card panel-section" id="section-transfer">
          <div class="card-glow"></div>
          <?php require __DIR__ . '/panel_transfer_block.php'; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- ── MERCADO DE PERSONAGENS ── -->
      <div class="panel-card glass-card panel-section" id="section-market">
        <div class="card-glow"></div>
        <?php require __DIR__ . '/panel_character_market_block.php'; ?>
      </div>

      <!-- ── NICK + SAQUE (duo-grid) ── -->
      <div class="panel-duo-wrap">
      <div class="panel-card glass-card panel-section" id="rename-card">
        <div class="card-glow"></div>
        <h3>Trocar Nick do Personagem</h3>
        <p>Escolha um personagem da sua conta e defina um novo nick sem simbolos.</p>

        <?php if ($renameSuccess): ?>
          <div class="msg success"><?= htmlspecialchars($renameSuccess) ?></div>
        <?php endif; ?>

        <?php if ($renameError): ?>
          <div class="msg error"><?= htmlspecialchars($renameError) ?></div>
        <?php endif; ?>

        <?php if (!$renameEnabled): ?>
          <div class="msg error">Troca de nick indisponivel no momento.</div>
        <?php elseif (empty($characters)): ?>
          <p style="color:#cfd6ff;">Nenhum personagem encontrado nesta conta.</p>
        <?php else: ?>
          <div class="rename-summary">
            <span>Custo: <strong><?= number_format($renameCost, 0, ',', '.') ?> Coins</strong></span>
            <?php if (!$hideSiteBalance): ?>
              <span>Seu saldo: <strong><?= number_format((int)($acc['balance'] ?? 0), 0, ',', '.') ?> Coins</strong></span>
            <?php endif; ?>
            <?php if ($renameRequireOffline): ?>
              <span>Personagem precisa estar <strong>offline</strong></span>
            <?php endif; ?>
          </div>

          <form method="post" action="panel.php#rename-card" class="panel-form rename-form" autocomplete="off">
            <input type="hidden" name="panel_action" value="character_rename">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('character_rename')) ?>">

            <label>Personagem</label>
            <select name="rename_char_id" required>
              <option value="" disabled selected>Selecione o personagem</option>
              <?php foreach ($characters as $char): ?>
                <?php
                  $charOnline = (int)($char['online'] ?? 0) === 1;
                  $charLabel = (string)($char['char_name'] ?? '');
                ?>
                <option value="<?= (int)$char['obj_Id'] ?>" <?= ($renameRequireOffline && $charOnline) ? 'disabled' : '' ?>>
                  <?= htmlspecialchars($charLabel) ?><?= $charOnline ? ' - Online' : ' - Offline' ?>
                </option>
              <?php endforeach; ?>
            </select>

            <input
              type="text"
              name="new_char_name"
              placeholder="Exemplo: ElysianHero"
              required
              minlength="<?= (int)$renameMinLength ?>"
              maxlength="<?= (int)$renameMaxLength ?>"
              pattern="[A-Za-z][A-Za-z0-9]*"
              title="Use apenas letras e numeros, comecando por uma letra.">

            <small class="rename-hint">
              Permitido: <?= (int)$renameMinLength ?> a <?= (int)$renameMaxLength ?> caracteres, letras e numeros, comecando por letra.
            </small>

            <button type="submit" class="primary-gradient-btn">Confirmar Troca de Nick</button>
          </form>
        <?php endif; ?>
      </div>

      <div class="panel-card glass-card panel-section" id="section-withdraw">
        <div class="card-glow"></div>
        <?php require __DIR__ . '/panel_withdraw_block.php'; ?>
      </div>
      </div><!-- /.panel-duo-wrap rename+withdraw -->

      <!-- ── HISTÓRICO DE ATIVIDADES ── -->

      <!-- ── HISTÓRICO DE ATIVIDADES ── -->
      <div class="panel-card glass-card panel-section" id="section-history">
        <div class="card-glow"></div>
        <div class="history-card-head">
          <h3 id="activity-history">&Uacute;ltimas Atividades</h3>
          <?php if ($historyTotal > 0): ?>
            <span><?= number_format($historyTotal, 0, ',', '.') ?> registro<?= $historyTotal === 1 ? '' : 's' ?></span>
          <?php endif; ?>
        </div>
        <table class="panel-table">
          <thead>
            <tr>
              <th>Ação</th>
              <th>Detalhes</th>
              <th>Data</th>
            </tr>
          </thead>
          <tbody>
          <?php if (empty($history)): ?>
            <tr><td colspan="3">Nenhuma atividade recente.</td></tr>
          <?php else: ?>
            <?php foreach ($history as $log): ?>
              <tr>
                <td><?= htmlspecialchars($log['action']) ?></td>
                <td><?= htmlspecialchars($log['details'] ?? '-') ?></td>
                <td><?= date('d/m/Y H:i', (int)$log['time']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
        <?php if ($historyTotalPages > 1): ?>
          <?php
            $startPage = max(1, $historyPage - 2);
            $endPage = min($historyTotalPages, $historyPage + 2);

            if (($endPage - $startPage) < 4) {
                $startPage = max(1, min($startPage, $historyTotalPages - 4));
                $endPage = min($historyTotalPages, max($endPage, 5));
            }
          ?>
          <nav class="history-pagination" aria-label="Paginacao das ultimas atividades">
            <?php if ($historyPage > 1): ?>
              <a href="<?= htmlspecialchars(historyPageUrl($historyPage - 1)) ?>">&laquo; Anterior</a>
            <?php else: ?>
              <span class="disabled">&laquo; Anterior</span>
            <?php endif; ?>

            <?php if ($startPage > 1): ?>
              <a href="<?= htmlspecialchars(historyPageUrl(1)) ?>">1</a>
              <?php if ($startPage > 2): ?>
                <span class="ellipsis">...</span>
              <?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
              <?php if ($p === $historyPage): ?>
                <strong><?= $p ?></strong>
              <?php else: ?>
                <a href="<?= htmlspecialchars(historyPageUrl($p)) ?>"><?= $p ?></a>
              <?php endif; ?>
            <?php endfor; ?>

            <?php if ($endPage < $historyTotalPages): ?>
              <?php if ($endPage < $historyTotalPages - 1): ?>
                <span class="ellipsis">...</span>
              <?php endif; ?>
              <a href="<?= htmlspecialchars(historyPageUrl($historyTotalPages)) ?>"><?= $historyTotalPages ?></a>
            <?php endif; ?>

            <?php if ($historyPage < $historyTotalPages): ?>
              <a href="<?= htmlspecialchars(historyPageUrl($historyPage + 1)) ?>">Pr&oacute;xima &raquo;</a>
            <?php else: ?>
              <span class="disabled">Pr&oacute;xima &raquo;</span>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      </div>

    </div><!-- /.panel-main -->
  </div><!-- /.panel-layout -->
</div><!-- /.panel-layout-wrapper -->

</main>

<?php if ($canAccessAdmin && $adminPendingWithdrawTotal > 0): ?>
  <aside class="admin-withdraw-alert" data-admin-withdraw-alert aria-label="Aviso de saques Pix pendentes">
    <button
      class="admin-withdraw-alert-toggle"
      type="button"
      data-admin-withdraw-toggle
      aria-expanded="false"
      aria-controls="adminWithdrawAlertList">
      <span class="admin-withdraw-alert-dot" aria-hidden="true"></span>
      <span class="admin-withdraw-alert-copy">
        <strong><?= number_format($adminPendingWithdrawTotal, 0, ',', '.') ?> saque<?= $adminPendingWithdrawTotal === 1 ? '' : 's' ?> Pix pendente<?= $adminPendingWithdrawTotal === 1 ? '' : 's' ?></strong>
        <small>Clique para ver as notificacoes</small>
      </span>
    </button>

    <div class="admin-withdraw-alert-panel" id="adminWithdrawAlertList" hidden>
      <div class="admin-withdraw-alert-head">
        <strong>Saques aguardando admin</strong>
        <a href="admin/index.php?status=pending">Abrir todos</a>
      </div>

      <div class="admin-withdraw-alert-list">
        <?php foreach ($adminPendingWithdrawals as $pendingWithdrawal): ?>
          <?php
            $pendingId = (int)($pendingWithdrawal['id'] ?? 0);
            $pendingCreatedAt = (int)($pendingWithdrawal['created_at'] ?? 0);
          ?>
          <a class="admin-withdraw-alert-item" href="admin/index.php?status=pending#withdrawal-<?= $pendingId ?>">
            <strong>#<?= $pendingId ?> - <?= htmlspecialchars((string)($pendingWithdrawal['account'] ?? '-')) ?></strong>
            <span>
              R$ <?= number_format((float)($pendingWithdrawal['amount_brl'] ?? 0), 2, ',', '.') ?>
              - <?= number_format((int)($pendingWithdrawal['amount_balance'] ?? 0), 0, ',', '.') ?> saldo
            </span>
            <small><?= $pendingCreatedAt > 0 ? date('d/m/Y H:i', $pendingCreatedAt) : 'Data indisponivel' ?></small>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if ($adminPendingWithdrawTotal > count($adminPendingWithdrawals)): ?>
        <p class="admin-withdraw-alert-more">
          +<?= number_format($adminPendingWithdrawTotal - count($adminPendingWithdrawals), 0, ',', '.') ?> pendente<?= ($adminPendingWithdrawTotal - count($adminPendingWithdrawals)) === 1 ? '' : 's' ?> no admin.
        </p>
      <?php endif; ?>
    </div>
  </aside>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>




<script>
(() => {
  const alertBox = document.querySelector('[data-admin-withdraw-alert]');
  if (!alertBox) return;

  const toggle = alertBox.querySelector('[data-admin-withdraw-toggle]');
  const panel = document.getElementById('adminWithdrawAlertList');
  if (!toggle || !panel) return;

  const setOpen = (open) => {
    panel.hidden = !open;
    alertBox.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  };

  toggle.addEventListener('click', () => {
    setOpen(panel.hidden);
  });

  document.addEventListener('click', (event) => {
    if (!alertBox.contains(event.target)) {
      setOpen(false);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      setOpen(false);
    }
  });

  window.setTimeout(() => {
    alertBox.classList.add('is-ready');
  }, 120);
})();
</script>

</body>
</html>
