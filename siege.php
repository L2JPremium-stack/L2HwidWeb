<?php
date_default_timezone_set('America/Sao_Paulo');
session_start();

require 'db.php';
$config = require __DIR__ . '/config.php';

if (file_exists(__DIR__ . '/includes/logger.php')) {
  require __DIR__ . '/includes/logger.php';
}

ini_set('display_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
ini_set('display_startup_errors', !empty($config['debug']['display_errors']) ? '1' : '0');
if (!empty($config['debug']['enabled'])) {
  error_reporting(E_ALL);
}

$siteName = $config['site']['name'] ?? 'Lineage II Server';
$MAX_CLANS_PREVIEW = $config['siege']['limit'] ?? 1;

/* =========================
   CONFIG: TABELA DE CLÃ
   Ajuste se necessário:
   - aCis: clan_data (clan_id, clan_name)
   - alguns packs: clan (clan_id, name)
========================= */
$CLAN_TABLE = 'clan_data';
$CLAN_ID_COL = 'clan_id';
$CLAN_NAME_COL = 'clan_name';

/* =========================
   HELPERS
========================= */
function formatAdena($n): string {
  return number_format((int)$n, 0, ',', '.');
}

function epochToDate($epoch): ?DateTime {
  if ($epoch === null) return null;
  $epoch = (string)$epoch;
  if ($epoch === '' || $epoch === '0') return null;

  // Detecta ms (13 dígitos) vs segundos (10 dígitos ou menos)
  $num = (int)$epoch;
  $sec = ($num > 20000000000) ? (int)floor($num / 1000) : $num;

  if ($sec <= 0) return null;

  $dt = new DateTime();
  $dt->setTimestamp($sec);
  return $dt;
}

function formatSiegeDate($epoch): string {
  $dt = epochToDate($epoch);
  if (!$dt) return 'Não definida';
  return $dt->format('d/m/Y H:i');
}

function clanTypeLabel($type): array
{
  switch ((int)$type) {
    case 0:  return ['Defensor', 'badge-defender'];
    case 1:  return ['Atacante', 'badge-attacker'];
    default: return ['Atacante', 'badge-attacker'];
  }
}

/* =========================
   LOAD CASTLES
========================= */
$castles = $pdo->query("
  SELECT id, name, taxPercent, treasury, siegeDate, regTimeOver, regTimeEnd
  FROM castle
  ORDER BY id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   LOAD REGISTRATIONS
========================= */
$regs = $pdo->query("
  SELECT sc.castle_id, sc.clan_id, sc.type, sc.castle_owner
  FROM siege_clans sc
  ORDER BY sc.castle_id ASC, sc.type ASC, sc.clan_id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$regsByCastle = [];
$clanIds = [];

foreach ($regs as $r) {
  $cid = (int)$r['castle_id'];
  $regsByCastle[$cid][] = $r;
  $clanIds[(int)$r['clan_id']] = true;
}

$clanNames = [];
if (!empty($clanIds)) {
  $ids = array_keys($clanIds);
  $placeholders = implode(',', array_fill(0, count($ids), '?'));

  $stmt = $pdo->prepare("
    SELECT {$CLAN_ID_COL} AS clan_id, {$CLAN_NAME_COL} AS clan_name
    FROM {$CLAN_TABLE}
    WHERE {$CLAN_ID_COL} IN ($placeholders)
  ");
  $stmt->execute($ids);

  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $clanNames[(int)$row['clan_id']] = $row['clan_name'];
  }
}

$totalCastles = count($castles);
$totalRegisteredClans = count($regs);
$nextSiegeLabel = 'Não definida';

$nextSiegeTs = null;
foreach ($castles as $c) {
  $dt = epochToDate($c['siegeDate'] ?? null);
  if ($dt) {
    $ts = $dt->getTimestamp();
    if ($nextSiegeTs === null || $ts < $nextSiegeTs) {
      $nextSiegeTs = $ts;
      $nextSiegeLabel = $dt->format('d/m/Y H:i');
    }
  }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($siteName) ?> - Siege Castle</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Confira as sieges, castelos, registros de clans, taxas e tesouros do servidor <?= htmlspecialchars($siteName) ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=5.0">
  <script src="assets/js/app.js" defer></script>
</head>
<body class="siege-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

  <!-- HERO BANNER: mesmo modelo visual da index/painel -->
  <section class="hero-banner siege-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">CASTLE SIEGE</span>
      <h1 class="hero-title">Siege Castles</h1>
      <p class="hero-subtitle">
        Acompanhe os castelos, datas de siege, tesouros, taxas e clans registrados para a próxima guerra.
      </p>
      <div class="hero-buttons">
        <a href="ranking.php" class="btn primary-gradient-btn">Ver Ranking</a>
        <a href="panel.php" class="btn secondary-outline-btn">Painel User</a>
      </div>
    </div>
  </section>

  <section class="hero-info siege-shell">
    <div class="hero-info-inner">

      <!-- RESUMO SUPERIOR -->
      <div class="rate-cards-grid siege-summary-grid">
        <div class="rate-card">
          <div class="rate-icon">🏰</div>
          <div class="rate-details">
            <span class="rate-title">Castelos</span>
            <span class="rate-value text-glow"><?= number_format($totalCastles, 0, ',', '.') ?></span>
          </div>
        </div>

        <div class="rate-card highlighted">
          <div class="rate-icon">⚔️</div>
          <div class="rate-details">
            <span class="rate-title">Clans Registrados</span>
            <span class="rate-value"><?= number_format($totalRegisteredClans, 0, ',', '.') ?></span>
          </div>
        </div>

        <div class="rate-card">
          <div class="rate-icon">⏳</div>
          <div class="rate-details">
            <span class="rate-title">Próxima Siege</span>
            <span class="rate-value"><?= htmlspecialchars($nextSiegeLabel) ?></span>
          </div>
        </div>
      </div>

      <section class="home-grid siege-home-grid">

        <div class="panel-card glass-card panel-full siege-intro-card">
          <div class="card-glow"></div>
          <h3>Dominação de Castelos</h3>
          <p>
            Cada castelo mostra as informações principais de guerra, economia e inscrição.
            Use os cards abaixo para verificar os clans atacantes, defensores e donos atuais.
          </p>
        </div>

        <div class="panel-card glass-card panel-full">
          <div class="card-glow"></div>
          <h3>Lista de Castelos</h3>

          <?php if (empty($castles)): ?>
            <div class="siege-empty-global">Nenhum castelo encontrado no banco de dados.</div>
          <?php else: ?>
            <div class="siege-grid siege-grid-modern">
              <?php foreach ($castles as $c):
                $castleId = (int)$c['id'];
                $regList = $regsByCastle[$castleId] ?? [];

                $siegeAt  = formatSiegeDate($c['siegeDate']);
                $regEnd   = formatSiegeDate($c['regTimeEnd']);
                $tax      = (int)$c['taxPercent'];
                $treasury = $c['treasury'];

                $totalRegs = count($regList);
                $show      = array_slice($regList, 0, $MAX_CLANS_PREVIEW);
                $hasMore   = $totalRegs > $MAX_CLANS_PREVIEW;

                $listId = 'clans_' . $castleId;
              ?>
                <article class="siege-card glass-card">
                  <div class="card-glow"></div>

                  <div class="siege-card-top">
                    <div>
                      <span class="siege-kicker">Castle</span>
                      <h3><?= htmlspecialchars($c['name']) ?></h3>
                    </div>
                    <span class="siege-count-badge"><?= $totalRegs ?> clans</span>
                  </div>

                  <div class="siege-meta">
                    <div class="item">
                      <span class="k">Taxa</span>
                      <span class="v"><?= $tax ?>%</span>
                    </div>

                    <div class="item">
                      <span class="k">Tesouro</span>
                      <span class="v"><?= formatAdena($treasury) ?></span>
                    </div>

                    <div class="item">
                      <span class="k">Próxima Siege</span>
                      <span class="v"><?= htmlspecialchars($siegeAt) ?></span>
                    </div>

                    <div class="item">
                      <span class="k">Registro até</span>
                      <span class="v"><?= htmlspecialchars($regEnd) ?></span>
                    </div>
                  </div>

                  <div class="siege-registrations">
                    <div class="title">
                      <span>Clans registrados</span>
                      <span><?= $totalRegs ?> total</span>
                    </div>

                    <?php if ($totalRegs === 0): ?>
                      <div class="siege-empty">Nenhum clan registrado.</div>
                    <?php else: ?>

                      <div class="clan-list" id="<?= $listId ?>">
                        <?php foreach ($show as $r):
                          $clanId = (int)$r['clan_id'];
                          $name   = $clanNames[$clanId] ?? ('Clan #' . $clanId);

                          $isOwner = !empty($r['castle_owner']) && (int)$r['castle_owner'] === 1;
                          if ($isOwner) {
                            $badgeText  = 'Owner';
                            $badgeClass = 'badge-owner';
                          } else {
                            [$badgeText, $badgeClass] = clanTypeLabel($r['type']);
                          }
                        ?>
                          <div class="clan-row">
                            <span class="clan-name"><?= htmlspecialchars($name) ?></span>
                            <span class="clan-badge <?= $badgeClass ?>"><?= htmlspecialchars($badgeText) ?></span>
                          </div>
                        <?php endforeach; ?>

                        <?php if ($hasMore): ?>
                          <button
                            class="clan-more primary-gradient-btn"
                            type="button"
                            data-target="<?= $listId ?>_all"
                            data-current="<?= $listId ?>"
                          >
                            Ver todos (<?= $totalRegs ?>)
                          </button>
                        <?php endif; ?>
                      </div>

                      <?php if ($hasMore): ?>
                        <div class="clan-list is-hidden" id="<?= $listId ?>_all">
                          <?php foreach ($regList as $r):
                            $clanId = (int)$r['clan_id'];
                            $name   = $clanNames[$clanId] ?? ('Clan #' . $clanId);

                            $isOwner = !empty($r['castle_owner']) && (int)$r['castle_owner'] === 1;
                            if ($isOwner) {
                              $badgeText  = 'Owner';
                              $badgeClass = 'badge-owner';
                            } else {
                              [$badgeText, $badgeClass] = clanTypeLabel($r['type']);
                            }
                          ?>
                            <div class="clan-row">
                              <span class="clan-name"><?= htmlspecialchars($name) ?></span>
                              <span class="clan-badge <?= $badgeClass ?>"><?= htmlspecialchars($badgeText) ?></span>
                            </div>
                          <?php endforeach; ?>

                          <button
                            class="clan-more secondary-outline-btn"
                            type="button"
                            data-target="<?= $listId ?>"
                            data-current="<?= $listId ?>_all"
                          >
                            Mostrar menos
                          </button>
                        </div>
                      <?php endif; ?>

                    <?php endif; ?>
                  </div>
                </article>
              <?php endforeach; ?>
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
/* Ajustes apenas para Siege, mantendo a base visual da index/painel */
.siege-hero-banner .hero-title {
  font-size: clamp(42px, 7vw, 86px);
}

.siege-shell {
  margin-top: 0;
}

.siege-shell .hero-info-inner {
  width: min(1180px, calc(100% - 32px));
  margin: 0 auto;
}

.siege-summary-grid {
  margin-bottom: 28px;
}

.siege-home-grid {
  align-items: start;
}

.siege-home-grid .panel-full {
  grid-column: 1 / -1;
}

.siege-page .panel-card.glass-card > h3,
.siege-page .siege-intro-card > h3 {
  display: flex;
  align-items: center;
  gap: 8px;
}

.siege-page .panel-card.glass-card > h3::before,
.siege-page .siege-intro-card > h3::before {
  content: '◆';
  color: var(--accent-2);
  font-size: 13px;
  text-shadow: 0 0 12px rgba(240,138,60,.65);
}

.siege-grid-modern {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
  gap: 20px;
  margin-top: 16px;
}

.siege-card.glass-card {
  padding: 22px;
  min-height: auto;
  background: rgba(12, 16, 28, 0.6);
  backdrop-filter: blur(16px);
  border: 1px solid rgba(255,255,255,0.08);
  border-radius: 18px;
  overflow: hidden;
  position: relative;
  box-shadow: 0 16px 48px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.03);
}

.siege-card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 14px;
  margin-bottom: 18px;
}

.siege-kicker {
  display: inline-block;
  margin-bottom: 6px;
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--accent-3);
  opacity: .9;
}

.siege-card h3 {
  margin: 0;
  font-family: 'Cinzel', serif;
  font-size: 24px;
  color: #fff7ed;
  text-shadow: 0 0 18px rgba(240,138,60,.18);
}

.siege-count-badge {
  flex: 0 0 auto;
  padding: 6px 10px;
  border-radius: 999px;
  background: rgba(240,138,60,.12);
  border: 1px solid rgba(240,138,60,.24);
  color: #ffd699;
  font-size: 12px;
  font-weight: 900;
}

.siege-card .siege-meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin: 0 0 18px;
}

.siege-card .siege-meta .item {
  padding: 12px 14px;
  border-radius: 14px;
  background: rgba(0,0,0,.24);
  border: 1px solid rgba(255,255,255,.055);
}

.siege-card .siege-meta .k {
  display: block;
  margin-bottom: 6px;
  font-size: 11px;
  font-weight: 800;
  color: #cfd6ff;
  opacity: .7;
  text-transform: uppercase;
  letter-spacing: .04em;
}

.siege-card .siege-meta .v {
  display: block;
  font-size: 14px;
  font-weight: 900;
  color: #ffffff;
  overflow-wrap: anywhere;
}

.siege-registrations {
  padding-top: 16px;
  border-top: 1px solid rgba(255,255,255,.08);
}

.siege-registrations .title {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 12px;
  color: #fff7ed;
  font-weight: 900;
}

.siege-registrations .title span:last-child {
  opacity: .68;
  font-size: 12px;
}

.clan-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.clan-list.is-hidden {
  display: none;
}

.clan-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 11px 12px;
  border-radius: 12px;
  background: rgba(0,0,0,.22);
  border: 1px solid rgba(255,255,255,.05);
}

.clan-name {
  min-width: 0;
  color: #fff;
  font-size: 13px;
  font-weight: 800;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.clan-badge {
  flex: 0 0 auto;
  padding: 4px 9px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 900;
  text-transform: uppercase;
  letter-spacing: .03em;
}

.badge-owner {
  color: #ffe19a;
  background: rgba(255,196,107,.14);
  border: 1px solid rgba(255,196,107,.28);
}

.badge-defender {
  color: #9bd6ff;
  background: rgba(80,160,255,.13);
  border: 1px solid rgba(80,160,255,.25);
}

.badge-attacker {
  color: #ffb0a4;
  background: rgba(255,113,97,.13);
  border: 1px solid rgba(255,113,97,.25);
}

.siege-empty,
.siege-empty-global {
  padding: 14px;
  border-radius: 14px;
  background: rgba(0,0,0,.22);
  border: 1px solid rgba(255,255,255,.055);
  color: #d7c7b7;
  font-size: 13px;
}

.clan-more {
  width: 100%;
  margin-top: 4px;
  cursor: pointer;
  text-align: center;
}

button.clan-more.secondary-outline-btn {
  height: auto;
  padding: 12px 20px;
  color: #fff7ed !important;
  background: rgba(255,255,255,.06);
  border: 1px solid rgba(255,255,255,.16);
  border-radius: 10px;
  font-weight: 800;
}

@media (max-width: 720px) {
  .siege-hero-banner .hero-title {
    font-size: 40px;
  }

  .siege-shell .hero-info-inner {
    width: min(100% - 20px, 1180px);
  }

  .siege-grid-modern {
    grid-template-columns: 1fr;
  }

  .siege-card .siege-meta {
    grid-template-columns: 1fr;
  }

  .siege-card-top {
    flex-direction: column;
  }
}
</style>

<script>
document.addEventListener('click', function (event) {
  const btn = event.target.closest('.clan-more[data-target][data-current]');
  if (!btn) return;

  const current = document.getElementById(btn.dataset.current);
  const target = document.getElementById(btn.dataset.target);

  if (!current || !target) return;

  current.classList.add('is-hidden');
  target.classList.remove('is-hidden');
});
</script>

</body>
</html>
