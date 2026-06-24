<?php
$marketCfg = $config['character_market'] ?? [];
$marketEnabled = !empty($marketCfg['enabled']);
$marketMin = (float)($marketCfg['min_price'] ?? 1.00);
$marketMax = (float)($marketCfg['max_price'] ?? 5000.00);
$marketFee = (int)($marketCfg['fee_percent'] ?? 10);
$marketRequireOffline = !empty($marketCfg['require_offline']);
$marketPayment = null;

function marketSafeSort(string $sort): string {
    return in_array($sort, ['price_asc', 'price_desc', 'newest'], true) ? $sort : 'price_asc';
}
function marketPageUrl(int $page, string $sort): string {
    return 'panel.php?market_page=' . max(1, $page) . '&market_sort=' . urlencode($sort) . '#character-market-card';
}
function marketFormatLoc(string $loc): string {
    $loc = strtoupper($loc);
    if ($loc === 'INVENTORY') return 'Bolsa';
    if ($loc === 'WAREHOUSE') return 'Baú';
    if ($loc === 'PAPERDOLL') return 'Equipado';
    return $loc;
}

function marketXmlBaseDir(): string {
    return __DIR__ . '/data';
}

function marketLoadXmlNames(string $type): array {
    static $cache = [];

    if (isset($cache[$type])) {
        return $cache[$type];
    }

    $cache[$type] = [];
    $dir = marketXmlBaseDir() . '/' . $type;

    if (!is_dir($dir)) {
        return $cache[$type];
    }

    $files = glob($dir . '/*.xml');
    if (!$files) {
        return $cache[$type];
    }

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_file($file);
        if (!$xml) {
            libxml_clear_errors();
            continue;
        }

        if ($type === 'items') {
            foreach ($xml->xpath('//item') ?: [] as $node) {
                $id = (int)($node['id'] ?? 0);
                $name = trim((string)($node['name'] ?? ''));
                if ($id > 0 && $name !== '') {
                    $cache[$type][$id] = $name;
                }
            }
        } else {
            foreach ($xml->xpath('//skill') ?: [] as $node) {
                $id = (int)($node['id'] ?? 0);
                $name = trim((string)($node['name'] ?? ''));
                if ($id > 0 && $name !== '') {
                    $cache[$type][$id] = $name;
                }
            }
        }
    }

    return $cache[$type];
}

function marketItemName(int $itemId): string {
    $names = marketLoadXmlNames('items');
    return $names[$itemId] ?? ('Item ' . $itemId);
}

function marketSkillName(int $skillId): string {
    $names = marketLoadXmlNames('skills');
    return $names[$skillId] ?? ('Skill ' . $skillId);
}

function marketLoadCharDetails(PDO $pdo, int $charId): array {
    $details = [
        'items' => [],
        'warehouse' => [],
        'equipped' => [],
        'skills' => [],
        'augments' => [],
    ];

    $stmt = $pdo->prepare("\n        SELECT object_id, item_id, count, enchant_level, loc, loc_data, custom_type1, custom_type2\n        FROM items\n        WHERE owner_id=?\n          AND loc IN ('INVENTORY','WAREHOUSE','PAPERDOLL')\n        ORDER BY\n          FIELD(loc, 'PAPERDOLL', 'INVENTORY', 'WAREHOUSE'),\n          enchant_level DESC, item_id ASC\n    ");
    $stmt->execute([$charId]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $loc = strtoupper((string)($row['loc'] ?? ''));
        if ($loc === 'WAREHOUSE') $details['warehouse'][] = $row;
        elseif ($loc === 'PAPERDOLL') $details['equipped'][] = $row;
        else $details['items'][] = $row;
    }

    $stmt = $pdo->prepare("\n        SELECT skill_id, skill_level, class_index\n        FROM character_skills\n        WHERE char_obj_id=?\n        ORDER BY skill_level DESC, skill_id ASC\n    ");
    $stmt->execute([$charId]);
    $details['skills'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Suporta as duas tabelas comuns do L2J/acis: augmentations.item_id e weapon_augments.weapon_obj_id.
    try {
        $stmt = $pdo->prepare("\n            SELECT i.object_id, i.item_id, i.enchant_level, a.skill_id, a.skill_level, a.attributes\n            FROM items i\n            INNER JOIN augmentations a ON a.item_id = i.object_id\n            WHERE i.owner_id=?\n        ");
        $stmt->execute([$charId]);
        $details['augments'] = array_merge($details['augments'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {}

    try {
        $stmt = $pdo->prepare("\n            SELECT i.object_id, i.item_id, i.enchant_level, w.skill_id, w.skill_level, NULL AS attributes\n            FROM items i\n            INNER JOIN weapon_augments w ON w.weapon_obj_id = i.object_id\n            WHERE i.owner_id=?\n        ");
        $stmt->execute([$charId]);
        $details['augments'] = array_merge($details['augments'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {}

    return $details;
}
function marketRenderItemRow(array $item): string {
    $itemId = (int)($item['item_id'] ?? 0);
    $count = (int)($item['count'] ?? 0);
    $enchant = (int)($item['enchant_level'] ?? 0);
    $loc = marketFormatLoc((string)($item['loc'] ?? ''));

    $enchantHtml = $enchant > 0 ? '<span class="market-enchant">+' . $enchant . '</span> ' : '';
    $name = htmlspecialchars(marketItemName($itemId), ENT_QUOTES, 'UTF-8');

    return '<li>' . $enchantHtml . '<strong>' . $name . '</strong>'
        . '<span>Qtd. ' . number_format($count, 0, ',', '.') . ' • ' . htmlspecialchars($loc, ENT_QUOTES, 'UTF-8') . '</span></li>';
}
function marketRenderMarketPager(string $key, array $rows, string $empty, callable $renderer, int $perPage = 10): string {
    $total = count($rows);
    if ($total <= 0) {
        return '<p class="market-muted market-empty-mini">' . htmlspecialchars($empty, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $pages = max(1, (int)ceil($total / $perPage));
    $html = '<div class="market-data-pager" data-market-pager="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '" data-per-page="' . $perPage . '">';
    $html .= '<div class="market-data-pager-head"><span>Total: <strong>' . number_format($total, 0, ',', '.') . '</strong></span>';
    if ($pages > 1) {
        $html .= '<div class="market-data-controls"><button type="button" data-page-prev>Anterior</button><span data-page-label>1/' . $pages . '</span><button type="button" data-page-next>Próxima</button></div>';
    }
    $html .= '</div>';
    $html .= '<ul class="market-info-list market-paged-list">';
    foreach ($rows as $idx => $row) {
        $page = (int)floor($idx / $perPage) + 1;
        $html .= $renderer($row, $idx, $page);
    }
    $html .= '</ul></div>';
    return $html;
}

function marketRenderItemPager(string $key, array $rows, string $empty): string {
    return marketRenderMarketPager($key, $rows, $empty, function(array $row, int $idx, int $page): string {
        return str_replace('<li>', '<li data-market-page="' . $page . '">', marketRenderItemRow($row));
    }, 10);
}

function marketRenderSkillPager(string $key, array $rows, string $empty): string {
    return marketRenderMarketPager($key, $rows, $empty, function(array $sk, int $idx, int $page): string {
        $name = htmlspecialchars(marketSkillName((int)$sk['skill_id']), ENT_QUOTES, 'UTF-8');
        return '<li data-market-page="' . $page . '"><strong>' . $name . '</strong><span>Lv ' . (int)$sk['skill_level'] . ' • Classe ' . (int)$sk['class_index'] . '</span></li>';
    }, 12);
}

function marketRenderAugmentPager(string $key, array $rows, string $empty): string {
    return marketRenderMarketPager($key, $rows, $empty, function(array $aug, int $idx, int $page): string {
        $ench = (int)($aug['enchant_level'] ?? 0);
        $enchantHtml = $ench > 0 ? '<span class="market-enchant">+' . $ench . '</span> ' : '';
        $item = htmlspecialchars(marketItemName((int)$aug['item_id']), ENT_QUOTES, 'UTF-8');
        $skill = htmlspecialchars(marketSkillName((int)$aug['skill_id']), ENT_QUOTES, 'UTF-8');
        return '<li data-market-page="' . $page . '">' . $enchantHtml . '<strong>' . $item . '</strong><span class="market-augment">Augment ' . $skill . ' Lv ' . (int)$aug['skill_level'] . '</span></li>';
    }, 10);
}

if (!empty($_GET['char_market_payment'])) {
    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? AND buyer_account=? LIMIT 1");
    $stmt->execute([(int)$_GET['char_market_payment'], $user]);
    $marketPayment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$myPendingPaymentsStmt = $pdo->prepare("\n    SELECT *\n    FROM site_character_market\n    WHERE buyer_account=?\n      AND status='pending_payment'\n      AND qr_code IS NOT NULL\n      AND qr_code <> ''\n    ORDER BY updated_at DESC, id DESC\n    LIMIT 5\n");
$myPendingPaymentsStmt->execute([$user]);
$myPendingPayments = $myPendingPaymentsStmt->fetchAll(PDO::FETCH_ASSOC);

$mySalesStmt = $pdo->prepare("SELECT * FROM site_character_market WHERE seller_account=? AND status IN ('listed','pending_payment') ORDER BY id DESC LIMIT 5");
$mySalesStmt->execute([$user]);
$mySales = $mySalesStmt->fetchAll(PDO::FETCH_ASSOC);

$marketSort = marketSafeSort((string)($_GET['market_sort'] ?? 'price_asc'));
$marketPage = max(1, (int)($_GET['market_page'] ?? 1));
$marketFocusSaleId = max(0, (int)($_GET['market_sale'] ?? 0));
$marketPerPage = 5;
$marketOffset = ($marketPage - 1) * $marketPerPage;
$orderSql = 'price_amount ASC, id DESC';
if ($marketSort === 'price_desc') $orderSql = 'price_amount DESC, id DESC';
elseif ($marketSort === 'newest') $orderSql = 'created_at DESC, id DESC';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM site_character_market WHERE status='listed' AND seller_account<>?");
$countStmt->execute([$user]);
$marketTotal = (int)$countStmt->fetchColumn();
$marketTotalPages = max(1, (int)ceil($marketTotal / $marketPerPage));
if ($marketPage > $marketTotalPages) {
    $marketPage = $marketTotalPages;
    $marketOffset = ($marketPage - 1) * $marketPerPage;
}

$marketListStmt = $pdo->prepare("\n    SELECT\n        m.id, m.char_id, m.char_name, m.price_amount, m.status, m.created_at,\n        c.level, c.race, c.sex, c.classid, c.base_class, c.pvpkills, c.pkkills, c.nobless, c.hero, c.online, c.title\n    FROM site_character_market m\n    INNER JOIN characters c ON c.obj_Id = m.char_id\n    WHERE m.status='listed'\n      AND m.seller_account<>?\n    ORDER BY {$orderSql}\n    LIMIT {$marketPerPage} OFFSET {$marketOffset}\n");
$marketListStmt->execute([$user]);
$marketListings = $marketListStmt->fetchAll(PDO::FETCH_ASSOC);

if ($marketFocusSaleId > 0) {
    $marketHasFocusedSale = false;
    foreach ($marketListings as $listing) {
        if ((int)($listing['id'] ?? 0) === $marketFocusSaleId) {
            $marketHasFocusedSale = true;
            break;
        }
    }

    if (!$marketHasFocusedSale) {
        $marketFocusStmt = $pdo->prepare("
            SELECT
                m.id, m.char_id, m.char_name, m.price_amount, m.status, m.created_at,
                c.level, c.race, c.sex, c.classid, c.base_class, c.pvpkills, c.pkkills, c.nobless, c.hero, c.online, c.title
            FROM site_character_market m
            INNER JOIN characters c ON c.obj_Id = m.char_id
            WHERE m.id=?
              AND m.status='listed'
              AND m.seller_account<>?
            LIMIT 1
        ");
        $marketFocusStmt->execute([$marketFocusSaleId, $user]);
        $marketFocusedListing = $marketFocusStmt->fetch(PDO::FETCH_ASSOC);

        if ($marketFocusedListing) {
            array_unshift($marketListings, $marketFocusedListing);
        }
    }
}
?>

<div class="panel-card character-market-card panel-full" id="character-market-card">
    <h3>Mercado de Personagens</h3>

    <?php if (!$marketEnabled): ?>
        <div class="msg error">Mercado de personagens indisponível.</div>
    <?php else: ?>
        <?php if (($_GET['market_success'] ?? '') === 'listed'): ?>
            <div class="msg success">Personagem colocado à venda e removido temporariamente da sua conta.</div>
        <?php elseif (($_GET['market_success'] ?? '') === 'cancelled'): ?>
            <div class="msg success">Venda cancelada. O personagem voltou para sua conta.</div>
        <?php endif; ?>

        <?php
        $marketError = (string)($_GET['market_error'] ?? '');
        $marketErrors = [
            'disabled' => 'Mercado desativado.',
            'char' => 'Personagem não encontrado.',
            'online' => 'O personagem precisa estar offline.',
            'already' => 'Este personagem já está anunciado.',
            'price' => 'Valor inválido para venda.',
            'sale' => 'Venda não encontrada.',
            'locked' => 'Esta venda não pode ser cancelada agora.',
            'unavailable' => 'Este personagem não está mais disponível.',
            'own' => 'Você não pode comprar seu próprio personagem.',
            'cpf' => 'CPF inválido. Exemplo válido de formato: 068.600.781-62.',
            'email' => 'E-mail inválido.',
            'mp_config' => 'Mercado Pago não configurado.',
            'mp' => 'Não foi possível gerar o Pix.',
            'fail' => 'Não foi possível concluir a operação.',
        ];
        ?>
        <?php if ($marketError !== ''): ?>
            <div class="msg error"><?= htmlspecialchars($marketErrors[$marketError] ?? $marketErrors['fail']) ?></div>
        <?php endif; ?>

        <?php if ($marketPayment && !empty($marketPayment['qr_code'])): ?>
            <div class="market-payment-box">
                <p class="market-muted">Pix gerado para compra do personagem <strong><?= htmlspecialchars($marketPayment['char_name']) ?></strong>.</p>
                <div class="market-qr-wrap">
                    <img class="market-qr" src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=<?= urlencode($marketPayment['qr_code']) ?>" alt="QR Code Pix">
                </div>
                <div class="market-summary"><span>Valor</span><strong>R$ <?= number_format((float)$marketPayment['price_amount'], 2, ',', '.') ?></strong></div>
                <label for="marketPixCopy">Pix Copia e Cola</label>
                <textarea id="marketPixCopy" class="market-copy" readonly><?= htmlspecialchars($marketPayment['qr_code']) ?></textarea>
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('marketPixCopy').value)">Copiar código Pix</button>
                <p class="market-muted" id="marketStatusText">Status: <?= htmlspecialchars($marketPayment['mp_status']) ?></p>
            </div>
            <script>
            (function(){
                const id = <?= (int)$marketPayment['id'] ?>;
                const el = document.getElementById('marketStatusText');
                async function check(){
                    try {
                        const r = await fetch('character_market_check.php?id=' + id, {cache: 'no-store'});
                        const j = await r.json();
                        if (!j.ok) return;
                        el.textContent = j.done
                            ? 'Pagamento aprovado! O personagem ' + j.char_name + ' foi transferido para sua conta.'
                            : 'Status: ' + j.mp_status;
                        if (j.done) setTimeout(function(){ window.location.href = 'panel.php#character-market-card'; }, 1800);
                        else setTimeout(check, 7000);
                    } catch(e) { setTimeout(check, 10000); }
                }
                setTimeout(check, 3000);
            })();
            </script>
        <?php endif; ?>

        <?php if (!$marketPayment && !empty($myPendingPayments)): ?>
            <div class="market-section market-full">
                <h4>Meus Pix pendentes</h4>
                <p class="market-muted">Se você saiu da página, pode voltar ao QR Code por aqui.</p>
                <div class="market-list">
                    <?php foreach ($myPendingPayments as $p): ?>
                        <div class="market-row">
                            <div>
                                <strong><?= htmlspecialchars($p['char_name']) ?></strong>
                                <span>R$ <?= number_format((float)$p['price_amount'], 2, ',', '.') ?> • <?= htmlspecialchars($p['mp_status']) ?></span>
                            </div>
                            <a class="market-small-btn" href="panel.php?char_market_payment=<?= (int)$p['id'] ?>#character-market-card">Ver QR Code</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="market-grid">
            <div class="market-section">
                <h4>Vender personagem</h4>
                <p class="market-muted">Ao anunciar, o personagem sai temporariamente da sua conta até vender ou cancelar.</p>
                <?php if ($marketRequireOffline): ?>
                    <p class="market-warning">O personagem precisa estar offline.</p>
                <?php endif; ?>
                <form method="post" action="character_market_list.php" class="market-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('character_market_list')) ?>">
                    <label for="marketChar">Seu personagem</label>
                    <select id="marketChar" name="char_id" required>
                        <?php foreach ($characters as $c): ?>
                            <?php $online = ((int)($c['online'] ?? 0) === 1); ?>
                            <option value="<?= (int)$c['obj_Id'] ?>" <?= ($marketRequireOffline && $online) ? 'disabled' : '' ?>>
                                <?= htmlspecialchars((string)$c['char_name']) ?> - Lv <?= (int)$c['level'] ?><?= $online ? ' - ONLINE' : ' - offline' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="marketPrice">Preço em R$</label>
                    <input id="marketPrice" name="price" type="number" min="<?= $marketMin ?>" max="<?= $marketMax ?>" step="0.01" value="<?= $marketMin ?>" required>
                    <small>Taxa do servidor: <?= $marketFee ?>%. O vendedor recebe saldo no site após aprovação.</small>
                    <button type="submit">Colocar à venda</button>
                </form>
            </div>

            <div class="market-section">
                <h4>Minhas vendas ativas</h4>
                <?php if (empty($mySales)): ?>
                    <p class="market-muted">Nenhuma venda ativa.</p>
                <?php else: ?>
                    <div class="market-list">
                        <?php foreach ($mySales as $s): ?>
                            <div class="market-row">
                                <div>
                                    <strong><?= htmlspecialchars($s['char_name']) ?></strong>
                                    <span>R$ <?= number_format((float)$s['price_amount'], 2, ',', '.') ?> • <?= htmlspecialchars($s['status']) ?></span>
                                </div>
                                <?php if ($s['status'] === 'listed'): ?>
                                    <form method="post" action="character_market_cancel.php" class="market-inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('character_market_cancel')) ?>">
                                        <input type="hidden" name="sale_id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" class="market-small-btn market-danger-btn">Cancelar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="market-section market-full">
            <div class="market-headline">
                <div>
      
                </div>
                <form method="get" action="panel.php#character-market-card" class="market-filter-form">
                    <label for="marketSort">Ordenar</label>
                    <select id="marketSort" name="market_sort" onchange="this.form.submit()">
                        <option value="price_asc" <?= $marketSort === 'price_asc' ? 'selected' : '' ?>>Menor valor</option>
                        <option value="price_desc" <?= $marketSort === 'price_desc' ? 'selected' : '' ?>>Maior valor</option>
                        <option value="newest" <?= $marketSort === 'newest' ? 'selected' : '' ?>>Mais recentes</option>
                    </select>
                    <input type="hidden" name="market_page" value="1">
                </form>
            </div>

            <?php if (empty($marketListings)): ?>
                <p class="market-muted">Nenhum personagem disponível no momento.</p>
            <?php else: ?>
                <div class="market-listings market-listings-detailed">
                    <?php foreach ($marketListings as $s): ?>
                        <?php
                            $saleId = (int)$s['id'];
                            $isMarketFocused = $saleId === $marketFocusSaleId;
                            $charId = (int)$s['char_id'];
                            $details = marketLoadCharDetails($pdo, $charId);
                            $hasAug = !empty($details['augments']);
                            $hasEnchant = false;
                            foreach (array_merge($details['items'], $details['warehouse'], $details['equipped']) as $it) {
                                if ((int)($it['enchant_level'] ?? 0) > 0) { $hasEnchant = true; break; }
                            }
                        ?>
                        <div id="market-sale-<?= $saleId ?>" class="market-sale-card market-sale-card-wide<?= $isMarketFocused ? ' market-sale-card-focus' : '' ?>">
                            <div class="market-char-top">
                                <div>
                                    <strong><?= htmlspecialchars($s['char_name']) ?></strong>
                                    <span>Lv <?= (int)($s['level'] ?? 0) ?> • PvP <?= (int)($s['pvpkills'] ?? 0) ?> • PK <?= (int)($s['pkkills'] ?? 0) ?></span>
                                    <span><?= !empty($s['hero']) ? 'Hero • ' : '' ?><?= !empty($s['nobless']) ? 'Nobless' : 'Normal' ?></span>
                                </div>
                                <div class="market-price-tag">R$ <?= number_format((float)$s['price_amount'], 2, ',', '.') ?></div>
                            </div>

                            <div class="market-badges">
                                <?php if ($hasEnchant): ?><span class="market-badge market-badge-enchant">Itens enchant</span><?php endif; ?>
                                <?php if ($hasAug): ?><span class="market-badge market-badge-augment">Augment</span><?php endif; ?>
                                
                            </div>

                            <details class="market-details">
                                <summary>Ver informações do personagem</summary>

                                <?php $detailUid = 'market-detail-' . (int)$s['id'] . '-' . $charId; ?>
                                <div class="market-detail-tabs" data-market-tabs="<?= htmlspecialchars($detailUid) ?>">
                                    <div class="market-tab-buttons" role="tablist" aria-label="Informações do personagem">
                                        <button type="button" class="is-active" data-market-tab="equipped">Equipado <span><?= count($details['equipped']) ?></span></button>
                                        <button type="button" data-market-tab="bag">Bolsa <span><?= count($details['items']) ?></span></button>
                                        <button type="button" data-market-tab="warehouse">Baú <span><?= count($details['warehouse']) ?></span></button>
                                        <button type="button" data-market-tab="skills">Skills <span><?= count($details['skills']) ?></span></button>
                                        <button type="button" data-market-tab="augments">Augments <span><?= count($details['augments']) ?></span></button>
                                    </div>

                                    <div class="market-tab-panel is-active" data-market-panel="equipped">
                                        <h5>Itens equipados</h5>
                                        <?= marketRenderItemPager($detailUid . '-equipped', $details['equipped'], 'Nenhum item equipado listado.') ?>
                                    </div>
                                    <div class="market-tab-panel" data-market-panel="bag">
                                        <h5>Bolsa completa</h5>
                                        <?= marketRenderItemPager($detailUid . '-bag', $details['items'], 'Bolsa vazia ou não listada.') ?>
                                    </div>
                                    <div class="market-tab-panel" data-market-panel="warehouse">
                                        <h5>Baú completo</h5>
                                        <?= marketRenderItemPager($detailUid . '-warehouse', $details['warehouse'], 'Baú vazio ou não listado.') ?>
                                    </div>
                                    <div class="market-tab-panel" data-market-panel="skills">
                                        <h5>Skills completas</h5>
                                        <?= marketRenderSkillPager($detailUid . '-skills', $details['skills'], 'Nenhuma skill listada.') ?>
                                    </div>
                                    <div class="market-tab-panel" data-market-panel="augments">
                                        <h5>Augments</h5>
                                        <?= marketRenderAugmentPager($detailUid . '-augments', $details['augments'], 'Nenhum augment encontrado.') ?>
                                    </div>
                                </div>
                            </details>

                            <form method="post" action="character_market_buy.php" autocomplete="off" class="market-buy-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('character_market_buy')) ?>">
                                <input type="hidden" name="sale_id" value="<?= $saleId ?>">
                                <label>E-mail</label>
                                <input name="email" type="email" maxlength="120" required placeholder="seuemail@email.com">

                                <label>CPF</label>
                                <input class="cpf-mask" name="cpf" type="text" maxlength="14" inputmode="numeric" placeholder="000.000.000-00" required>
                             
                                 <button type="submit">Comprar via Pix</button>   
								<br>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="market-pagination">
                    <?php if ($marketPage > 1): ?>
                        <a href="<?= htmlspecialchars(marketPageUrl($marketPage - 1, $marketSort)) ?>">Anterior</a>
                    <?php else: ?>
                        <span>Anterior</span>
                    <?php endif; ?>

                    <strong>Página <?= $marketPage ?> de <?= $marketTotalPages ?></strong>

                    <?php if ($marketPage < $marketTotalPages): ?>
                        <a href="<?= htmlspecialchars(marketPageUrl($marketPage + 1, $marketSort)) ?>">Próxima</a>
                    <?php else: ?>
                        <span>Próxima</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <script>
        (function(){
            function maskCpf(input) {
                let v = input.value.replace(/\D/g, '').slice(0, 11);
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
                input.value = v;
            }
            document.querySelectorAll('#character-market-card input[name="cpf"], #character-market-card .cpf-mask')
                .forEach(function(input){
                    input.addEventListener('input', function(){ maskCpf(this); });
                    input.addEventListener('blur', function(){ maskCpf(this); });
                });

            document.querySelectorAll('#character-market-card .market-detail-tabs').forEach(function(box){
                const buttons = box.querySelectorAll('[data-market-tab]');
                const panels = box.querySelectorAll('[data-market-panel]');
                buttons.forEach(function(btn){
                    btn.addEventListener('click', function(){
                        const target = btn.getAttribute('data-market-tab');
                        buttons.forEach(function(b){ b.classList.toggle('is-active', b === btn); });
                        panels.forEach(function(panel){
                            panel.classList.toggle('is-active', panel.getAttribute('data-market-panel') === target);
                        });
                    });
                });
            });

            document.querySelectorAll('#character-market-card .market-data-pager').forEach(function(pager){
                let page = 1;
                const perPage = parseInt(pager.getAttribute('data-per-page') || '10', 10);
                const items = Array.from(pager.querySelectorAll('[data-market-page]'));
                const totalPages = Math.max(1, Math.ceil(items.length / perPage));
                const label = pager.querySelector('[data-page-label]');
                const prev = pager.querySelector('[data-page-prev]');
                const next = pager.querySelector('[data-page-next]');

                function render(){
                    items.forEach(function(item){
                        item.style.display = (parseInt(item.getAttribute('data-market-page'), 10) === page) ? '' : 'none';
                    });
                    if (label) label.textContent = page + '/' + totalPages;
                    if (prev) prev.disabled = page <= 1;
                    if (next) next.disabled = page >= totalPages;
                }

                if (prev) prev.addEventListener('click', function(){ if (page > 1) { page--; render(); } });
                if (next) next.addEventListener('click', function(){ if (page < totalPages) { page++; render(); } });
                render();
            });
        })();
        </script>
    <?php endif; ?>
</div>
