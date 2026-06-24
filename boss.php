<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

require 'db.php';
$config = require __DIR__ . '/config.php';
date_default_timezone_set('America/Sao_Paulo');

$RAID_PER_PAGE = $config['raid']['limitPage'] ?? 10;
$MIN_RAID_LEVEL = $config['raid']['limitlevel'] ?? 20;
/* =========================
   LOAD BOSS NAMES
========================= */
$bossNames = [];
$stmt = $pdo->query("SELECT id, name, level FROM site_bosses");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
  $bossNames[(int)$r['id']] = $r;
}

/* =========================
   LOAD GRAND BOSSES
========================= */
$grandBossesRaw = $pdo->query("
  SELECT boss_id, respawn_time, currentHP, currentMP, status
  FROM grandboss_data
  ORDER BY boss_id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   LOAD RAID BOSSES
========================= */
$raidBosses = $pdo->query("
  SELECT boss_id, respawn_time, currentHp, currentMp
  FROM raidboss_spawnlist
  GROUP BY boss_id
  ORDER BY boss_id ASC
")->fetchAll(PDO::FETCH_ASSOC);

usort($raidBosses, function($a, $b) use ($bossNames) {
  $la = (int)($bossNames[(int)$a['boss_id']]['level'] ?? 0);
  $lb = (int)($bossNames[(int)$b['boss_id']]['level'] ?? 0);

  // level desc
  if ($la !== $lb) return $lb <=> $la;

  // desempate: nome asc (opcional)
  $na = $bossNames[(int)$a['boss_id']]['name'] ?? '';
  $nb = $bossNames[(int)$b['boss_id']]['name'] ?? '';
  return strcasecmp($na, $nb);
});


$raidBosses = array_values(array_filter($raidBosses, function($b) use ($bossNames, $MIN_RAID_LEVEL) {
  $lvl = (int)($bossNames[(int)$b['boss_id']]['level'] ?? 0);
  return $lvl >= $MIN_RAID_LEVEL;
}));

/* =========================
   HELPERS
========================= */
 
function grandBossStatus(int $respawnMs): array
{
    $nowMs = (int)(microtime(true) * 1000);

    // Morto (aguardando respawn)
    if ($respawnMs > $nowMs) {
        return ['Dead', 'dead'];
    }

    // Sem respawn programado = dormindo (não acordado)
    return ['Alive', 'alive'];
}

function raidBossStatus($hp, int $respawnMs): array {
  $nowMs = (int)(microtime(true) * 1000);

  if ($hp !== null && (float)$hp > 0) return ['Alive', 'alive'];
  if ($respawnMs > $nowMs) return ['Respawning', 'respawn'];
  return ['Dead', 'dead'];
}


 

function formatRespawnAt($respawnMs): string
{
    if ((int)$respawnMs <= 0) {
        return '—';
    }

    $sec = (int)($respawnMs / 1000);

    if ($sec <= time()) {
        return '—';
    }

    // timestamp é UTC absoluto → convertemos explicitamente
    $dt = (new DateTimeImmutable('@' . $sec))
        ->setTimezone(new DateTimeZone('America/Sao_Paulo'));

    return $dt->format('d/m/Y H:i');
}



/* =========================
   DEDUPE GRAND BOSSES BY NAME
   (ex.: Frintezza / Scarlet duplicados)
   -> mantemos 1 por nome (o que tem respawn mais "importante")
========================= */
$grandBosses = [];
$seen = [];
/* =========================
   HIDE FRINTEZZA FORMS (SCARLET)
   (apenas Grand Boss)
========================= */
$HIDE_GRAND_BOSS_IDS = [
  29046, 29047, // Scarlet forms (ajuste se necessário)
];

// filtra o RAW (somente grandboss_data)
$grandBossesRawFiltered = [];
foreach ($grandBossesRaw as $b) {
  $id = (int)$b['boss_id'];

  // esconde apenas as forms do Frintezza
  if (in_array($id, $HIDE_GRAND_BOSS_IDS, true)) {
    continue;
  }

  $grandBossesRawFiltered[] = $b;
}


foreach ($grandBossesRawFiltered as $b) {
  $id = (int)$b['boss_id'];
  $info = $bossNames[$id] ?? ['name'=>"Boss #$id",'level'=>'?'];

  $key = mb_strtolower(trim($info['name']));
  if ($key === '') $key = "boss#$id";

  // score: preferir ALIVE (HP>0), depois o que tem respawn maior (mais futuro), depois id menor
  $hp = $b['currentHP'];
  $aliveScore = ($hp !== null && (float)$hp > 0) ? 1000000000000 : 0;
  $resp = (int)$b['respawn_time'];
  $score = $aliveScore + $resp;

  if (!isset($seen[$key])) {
    $seen[$key] = ['score' => $score, 'row' => $b];
  } else {
    if ($score > $seen[$key]['score']) {
      $seen[$key] = ['score' => $score, 'row' => $b];
    }
  }
}

foreach ($seen as $k => $v) {
  $grandBosses[] = $v['row'];
}

// ordena por nome
usort($grandBosses, function($a, $b) use ($bossNames){
  $ia = $bossNames[(int)$a['boss_id']]['name'] ?? '';
  $ib = $bossNames[(int)$b['boss_id']]['name'] ?? '';
  return strcasecmp($ia, $ib);
});
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($config['site']['name']) ?> • Bosses</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Lista de Grand Bosses e Raid Bosses do servidor <?= htmlspecialchars($config['site']['name'] ?? 'Lineage II Server') ?>.">
  <link rel="icon" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/favicon.ico">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700;800;900&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="assets/css/style.css?v=5.0">

  <script>
    window.RAID_PER_PAGE = <?= (int)$RAID_PER_PAGE ?>;
  </script>
  <script src="assets/js/app.js" defer></script>
</head>
<body class="bosses-page">

<audio id="bgMusic" src="assets/audio/theme.mp3" autoplay loop preload="auto"></audio>
<button id="musicToggle" class="music-toggle" aria-label="Silenciar música" title="Silenciar música">🔊</button>

<?php require __DIR__ . '/partials/header.php'; ?>

<main>

  <!-- HERO BANNER -->
  <section class="hero-banner bosses-hero-banner">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="hero-chronicle">EPIC HUNTS</span>
      <h1 class="hero-title">Bosses</h1>
      <p class="hero-subtitle">
        Acompanhe Grand Bosses, Raid Bosses, status atual e previsão de respawn em tempo real.
      </p>
      <div class="hero-buttons">
        <a href="#grand-bosses-card" class="btn primary-gradient-btn">Grand Bosses</a>
        <a href="#raid-bosses-card" class="btn secondary-outline-btn">Raid Bosses</a>
      </div>
    </div>
  </section>

  <section class="hero-info bosses-shell">
    <div class="hero-info-inner">

      <!-- RESUMO -->
      <div class="rate-cards-grid bosses-summary-grid">
        <div class="rate-card">
          <div class="rate-icon">👑</div>
          <div class="rate-details">
            <span class="rate-title">Grand Bosses</span>
            <span class="rate-value text-glow"><?= count($grandBosses) ?></span>
          </div>
        </div>

        <div class="rate-card highlighted">
          <div class="rate-icon">🐉</div>
          <div class="rate-details">
            <span class="rate-title">Raid Bosses</span>
            <span class="rate-value"><?= count($raidBosses) ?></span>
          </div>
        </div>

        <div class="rate-card">
          <div class="rate-icon">📄</div>
          <div class="rate-details">
            <span class="rate-title">Por Página</span>
            <span class="rate-value"><?= (int)$RAID_PER_PAGE ?></span>
          </div>
        </div>

        <div class="rate-card">
          <div class="rate-icon">⚔️</div>
          <div class="rate-details">
            <span class="rate-title">Level Mínimo</span>
            <span class="rate-value text-glow"><?= (int)$MIN_RAID_LEVEL ?>+</span>
          </div>
        </div>
      </div>

      <section class="home-grid bosses-home-grid">

        <!-- GRAND BOSSES -->
        <div class="panel-card glass-card panel-full" id="grand-bosses-card">
          <div class="card-glow"></div>

          <div class="boss-modern-head">
            <div>
              <span class="section-kicker">Bosses Épicos</span>
              <h3>Grand Bosses</h3>
              <p>Monstros principais com controle de status, HP/MP e horário de respawn.</p>
            </div>
            <div class="boss-search-wrap">
              <input type="text" class="boss-search" placeholder="Pesquisar grand boss..." data-target="grand">
            </div>
          </div>

          <div class="boss-list boss-list-modern" id="grand-bosses">
            <?php if (empty($grandBosses)): ?>
              <div class="boss-empty-modern">Nenhum Grand Boss encontrado.</div>
            <?php else: ?>
              <?php foreach ($grandBosses as $b):
                $id = (int)$b['boss_id'];
                $info = $bossNames[$id] ?? ['name'=>"Boss #$id",'level'=>'?'];
                [$st,$cls] = grandBossStatus((int)$b['respawn_time']);
                $respawnMs = (int)$b['respawn_time'];
              ?>
                <div class="boss-row boss-row-modern" data-name="<?= htmlspecialchars(mb_strtolower($info['name']), ENT_QUOTES, 'UTF-8') ?>">
                  <div class="boss-main">
                    <div class="boss-rank-mark">👑</div>
                    <div class="boss-title">
                      <div class="boss-name"><?= htmlspecialchars($info['name']) ?></div>
                      <div class="boss-sub">
                        <span>Level <?= htmlspecialchars((string)$info['level']) ?></span>
                         
                      </div>
                    </div>

                    <div class="boss-right">
                      <span class="boss-chip <?= $cls ?>"><?= htmlspecialchars($st) ?></span>
                      <span class="boss-chip countdown" data-respawn-ms="<?= $respawnMs ?>"></span>
                    </div>
                  </div>

                  <div class="boss-extra boss-extra-modern">
                    <div class="boss-box">
                      <span class="k">Respawn</span>
                      <span class="v"><?= htmlspecialchars(formatRespawnAt($respawnMs)) ?></span>
                    </div>
                    <div class="boss-box">
                      <span class="k">HP / MP</span>
                      <span class="v">
                        HP: <?= number_format((float)($b['currentHP'] ?? 0),0,',','.') ?> •
                        MP: <?= number_format((float)($b['currentMP'] ?? 0),0,',','.') ?>
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- RAID BOSSES -->
        <div class="panel-card glass-card panel-full" id="raid-bosses-card">
          <div class="card-glow"></div>

          <div class="boss-modern-head">
            <div>
              <span class="section-kicker">Caçadas do Mundo</span>
              <h3>Raid Bosses</h3>
              <p>Lista filtrada por level mínimo, com busca e paginação para navegação rápida.</p>
            </div>
            <div class="boss-search-wrap">
              <input type="text" class="boss-search" placeholder="Pesquisar raid boss..." data-target="raid">
            </div>
          </div>

          <div class="boss-list boss-list-modern" id="raid-bosses">
            <?php if (empty($raidBosses)): ?>
              <div class="boss-empty-modern">Nenhum Raid Boss encontrado.</div>
            <?php else: ?>
              <?php foreach ($raidBosses as $b):
                $id = (int)$b['boss_id'];
                $info = $bossNames[$id] ?? ['name'=>"Boss #$id",'level'=>'?'];
                [$st,$cls] = raidBossStatus($b['currentHp'], (int)$b['respawn_time']);
                $respawnMs = (int)$b['respawn_time'];
              ?>
                <div class="boss-row boss-row-modern" data-name="<?= htmlspecialchars(mb_strtolower($info['name']), ENT_QUOTES, 'UTF-8') ?>">
                  <div class="boss-main">
                    <div class="boss-rank-mark">🐉</div>
                    <div class="boss-title">
                      <div class="boss-name"><?= htmlspecialchars($info['name']) ?></div>
                      <div class="boss-sub">
                        <span>Level <?= htmlspecialchars((string)$info['level']) ?></span>
                         
                      </div>
                    </div>

                    <div class="boss-right">
                      <span class="boss-chip <?= $cls ?>"><?= htmlspecialchars($st) ?></span>
                      <span class="boss-chip countdown" data-respawn-ms="<?= $respawnMs ?>"></span>
                    </div>
                  </div>

                  <div class="boss-extra boss-extra-modern">
                    <div class="boss-box">
                      <span class="k">Respawn</span>
                      <span class="v"><?= htmlspecialchars(formatRespawnAt($respawnMs)) ?></span>
                    </div>
                    <div class="boss-box">
                      <span class="k">HP / MP</span>
                      <span class="v">
                        HP: <?= number_format((float)($b['currentHp'] ?? 0),0,',','.') ?> •
                        MP: <?= number_format((float)($b['currentMp'] ?? 0),0,',','.') ?>
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <div class="boss-pager boss-pager-modern" id="raid-pager">
            <div class="info" id="raid-page-info"></div>
            <div class="nav">
              <button class="boss-btn secondary-outline-btn" id="raid-prev" type="button">◀ Anterior</button>
              <button class="boss-btn primary-gradient-btn" id="raid-next" type="button">Próximo ▶</button>
            </div>
          </div>
        </div>

      </section>
    </div>
  </section>

</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
<button id="toTop" class="to-top" aria-label="Voltar ao topo" title="Voltar ao topo"></button>

<style>
/* Ajustes locais para manter Bosses no mesmo modelo visual da index/painel */
.bosses-hero-banner .hero-title { font-size: clamp(48px, 8vw, 96px); }
.bosses-shell { margin-top: 0; }
.bosses-shell .hero-info-inner {
  width: min(1180px, calc(100% - 32px));
  margin: 0 auto;
}
.bosses-summary-grid { margin-bottom: 28px; }
.bosses-home-grid { align-items: start; }
.bosses-home-grid .panel-full { grid-column: 1 / -1; }

.boss-modern-head {
  display: flex;
  justify-content: space-between;
  gap: 18px;
  align-items: flex-start;
  margin-bottom: 18px;
}
.boss-modern-head h3 {
  margin: 4px 0 6px;
  color: #fff7ed;
  font-size: 24px;
}
.boss-modern-head p {
  margin: 0;
  max-width: 680px;
  color: #d7c7b7;
  font-size: 14px;
  line-height: 1.5;
}
.section-kicker {
  display: inline-flex;
  color: var(--accent-3);
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .14em;
  text-transform: uppercase;
  text-shadow: 0 0 14px rgba(240,138,60,.35);
}
.boss-search-wrap {
  width: min(320px, 100%);
  flex: 0 0 min(320px, 100%);
}
.boss-search {
  width: 100%;
  height: 44px;
  margin: 0;
  border-radius: 12px;
  background: rgba(0,0,0,.32);
  border: 1px solid rgba(255,255,255,.09);
  color: #fff7ed;
}

.boss-list-modern {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.boss-row-modern {
  background: rgba(0,0,0,.22);
  border: 1px solid rgba(255,255,255,.06);
  border-radius: 16px;
  padding: 14px;
  transition: transform .18s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease;
}
.boss-row-modern:hover {
  transform: translateY(-2px);
  background: rgba(0,0,0,.30);
  border-color: rgba(240,138,60,.22);
  box-shadow: 0 12px 30px rgba(0,0,0,.28);
}
.boss-main {
  display: flex;
  align-items: center;
  gap: 14px;
}
.boss-rank-mark {
  width: 42px;
  height: 42px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  background: rgba(240,138,60,.10);
  border: 1px solid rgba(240,138,60,.20);
  box-shadow: inset 0 0 0 1px rgba(255,255,255,.03);
  flex: 0 0 auto;
}
.boss-title {
  min-width: 0;
  flex: 1;
}
.boss-name {
  color: #fff7ed;
  font-weight: 900;
  letter-spacing: .02em;
}
.boss-sub {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 4px;
  color: #d7c7b7;
  font-size: 12px;
}
.boss-right {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  flex-wrap: wrap;
}
.boss-chip {
  display: inline-flex;
  align-items: center;
  min-height: 28px;
  padding: 5px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 900;
  text-transform: uppercase;
  border: 1px solid rgba(255,255,255,.10);
  background: rgba(255,255,255,.06);
  color: #fff7ed;
}
.boss-chip.alive {
  color: #71e48b;
  background: rgba(113,228,139,.10);
  border-color: rgba(113,228,139,.22);
}
.boss-chip.dead,
.boss-chip.respawn {
  color: #ffdf9f;
  background: rgba(240,138,60,.10);
  border-color: rgba(240,138,60,.22);
}
.boss-extra-modern {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  margin-top: 12px;
}
.boss-box {
  background: rgba(255,255,255,.035);
  border: 1px solid rgba(255,255,255,.06);
  border-radius: 12px;
  padding: 10px 12px;
}
.boss-box .k {
  display: block;
  font-size: 11px;
  font-weight: 800;
  color: #a99480;
  text-transform: uppercase;
  letter-spacing: .08em;
  margin-bottom: 4px;
}
.boss-box .v {
  display: block;
  color: #f4eee6;
  font-size: 13px;
  font-weight: 700;
}
.boss-pager-modern {
  margin-top: 18px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}
.boss-pager-modern .nav {
  display: flex;
  gap: 10px;
}
.boss-pager-modern .boss-btn {
  width: auto;
  margin: 0;
  height: auto;
  min-height: 42px;
  padding: 10px 16px;
}
.boss-empty-modern {
  padding: 24px;
  border-radius: 14px;
  background: rgba(0,0,0,.22);
  border: 1px solid rgba(255,255,255,.06);
  color: #d7c7b7;
  text-align: center;
}

@media (max-width: 760px) {
  .boss-modern-head {
    flex-direction: column;
  }
  .boss-search-wrap {
    width: 100%;
    flex-basis: auto;
  }
  .boss-main {
    align-items: flex-start;
  }
  .boss-right {
    width: 100%;
    justify-content: flex-start;
  }
  .boss-extra-modern {
    grid-template-columns: 1fr;
  }
  .bosses-shell .hero-info-inner {
    width: min(100% - 20px, 1180px);
  }
}
</style>

</body>
</html>
