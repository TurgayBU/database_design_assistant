<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("project_id missing");
}

$project_id = (int)$_GET['project_id'];

$res = $connection->query("
    SELECT *
    FROM final_erac
    WHERE project_id = $project_id
    ORDER BY component_type, entity_name, component_name
");

if (!$res) {
    die("SQL error: " . $connection->error);
}

$data = $res->fetch_all(MYSQLI_ASSOC);

/* ---------------- GRUPLAMA ---------------- */
$entities      = [];
$attributes    = [];   // entity_name => [attr, attr, ...]
$orphanAttrs   = [];   // entity'si bulunamayan attribute'lar
$relationships = [];
$constraints   = [];

$entityNames = [];

// Önce entity isimlerini topla
foreach ($data as $row) {
    if ($row['component_type'] === 'ENTITY') {
        $entityNames[$row['component_name']] = true;
    }
}

// Sonra grupla
foreach ($data as $row) {
    switch ($row['component_type']) {
        case 'ENTITY':
            $entities[] = $row;
            break;

        case 'ATTRIBUTE':
            $ent = $row['entity_name'] ?? '';
            if ($ent !== '' && isset($entityNames[$ent])) {
                $attributes[$ent][] = $row;
            } else {
                $orphanAttrs[] = $row;
            }
            break;

        case 'RELATIONSHIP':
            $relationships[] = $row;
            break;

        case 'CONSTRAINT':
            $constraints[] = $row;
            break;
    }
}

/* İstatistikler */
$totalAttrs = 0;
foreach ($attributes as $list) $totalAttrs += count($list);

$totalComponents = count($entities) + $totalAttrs + count($relationships) + count($constraints);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Final ERAC — Project #<?= $project_id ?></title>
<style>
    * { box-sizing: border-box; }

    body {
        font-family: 'Segoe UI', Tahoma, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0; padding: 30px 20px 80px; color: #2c3e50;
    }
    .container { max-width: 1200px; margin: 0 auto; }

    /* ---------- HEADER ---------- */
    .page-header { text-align: center; margin-bottom: 35px; }
    .page-header h1 {
        font-size: 28px; margin: 0 0 12px; color: #1f2d3d;
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .page-header h1::before { content: "🗄️"; font-size: 30px; }
    .project-badge {
        display: inline-block; background: #007BFF; color: #fff;
        padding: 4px 14px; border-radius: 20px;
        font-size: 14px; font-weight: 600;
    }

    /* ---------- İSTATİSTİK ---------- */
    .stats {
        display: flex; gap: 15px; justify-content: center;
        margin-bottom: 35px; flex-wrap: wrap;
    }
    .stat-card {
        background: #fff; border-radius: 12px; padding: 16px 26px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.07);
        text-align: center; min-width: 120px;
    }
    .stat-card .number {
        font-size: 24px; font-weight: bold; line-height: 1;
    }
    .stat-card .label {
        font-size: 11px; color: #7a8b9a;
        text-transform: uppercase; letter-spacing: 0.5px;
        margin-top: 6px;
    }
    .num-blue  { color: #007BFF; }
    .num-green { color: #28a745; }
    .num-orange{ color: #fd7e14; }
    .num-red   { color: #dc3545; }

    /* ---------- BÖLÜM BAŞLIĞI ---------- */
    .section-title {
        font-size: 20px; color: #1f2d3d;
        margin: 40px 0 20px;
        padding-bottom: 10px;
        border-bottom: 2px solid #d6e0eb;
        display: flex; align-items: center; gap: 10px;
    }
    .section-title .count {
        background: #e3edf9; color: #1a5490;
        font-size: 13px; padding: 2px 10px;
        border-radius: 12px; font-weight: 600;
    }

    /* ---------- ENTITY KARTLARI ---------- */
    .entity-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 20px;
    }

    .entity-box {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        overflow: hidden;
        transition: transform 0.2s, box-shadow 0.2s;
        border-top: 4px solid #007BFF;
    }
    .entity-box:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 22px rgba(0,0,0,0.12);
    }
    .entity-header {
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff;
        padding: 14px 20px;
        font-size: 16px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .entity-header .table-icon { opacity: 0.8; margin-right: 8px; }
    .entity-header .attr-count {
        background: rgba(255,255,255,0.25);
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
    }

    .entity-desc {
        padding: 10px 20px 0;
        color: #7a8b9a;
        font-size: 13px;
        font-style: italic;
    }

    .entity-attrs {
        padding: 8px 20px 18px;
    }

    .attr-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid #f0f3f5;
        font-size: 14px;
    }
    .attr-row:last-child { border-bottom: none; }

    .attr-name {
        font-weight: 500;
        color: #2c3e50;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .attr-name .key-icon { font-size: 12px; }

    .attr-type {
        font-family: 'Courier New', monospace;
        font-size: 12px;
        background: #f4f6f8;
        color: #465a6e;
        padding: 2px 8px;
        border-radius: 5px;
    }

    /* ---------- ROZETLER ---------- */
    .badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.4px;
        margin-left: 4px;
    }
    .badge-pk { background: #fff3cd; color: #8a6d1a; }
    .badge-fk { background: #e2d9ff; color: #5b3cc4; }

    /* ---------- RELATIONSHIP / CONSTRAINT KARTLARI ---------- */
    .rel-list { display: grid; gap: 12px; }

    .rel-box {
        background: #fff;
        border-radius: 10px;
        padding: 16px 20px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        border-left: 4px solid #fd7e14;
        display: flex;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .rel-box:hover {
        transform: translateX(3px);
        box-shadow: 0 4px 14px rgba(0,0,0,0.1);
    }
    .rel-box.constraint { border-left-color: #dc3545; }

    .rel-icon {
        font-size: 22px;
        flex-shrink: 0;
    }

    .rel-info { flex: 1; min-width: 200px; }
    .rel-name {
        font-weight: 700;
        font-size: 15px;
        color: #2c3e50;
        margin-bottom: 4px;
    }
    .rel-desc {
        font-size: 13px;
        color: #7a8b9a;
        line-height: 1.5;
    }

    .rel-badge {
        background: #d4f5dd;
        color: #1e7d3b;
        padding: 4px 12px;
        border-radius: 14px;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
    }
    .rel-badge.type {
        background: #ffd6d6;
        color: #b32d2d;
    }

    /* ---------- ORPHAN UYARI ---------- */
    .alert {
        background: #fff8e1;
        border-left: 4px solid #ffc107;
        padding: 14px 18px;
        border-radius: 8px;
        margin-bottom: 22px;
        font-size: 14px;
        color: #6b5a00;
    }
    .alert strong { display: block; margin-bottom: 6px; }

    /* ---------- ALT BUTON ---------- */
    .actions {
        text-align: right; margin-top: 45px;
        position: sticky; bottom: 20px;
        background: rgba(255,255,255,0.85);
        backdrop-filter: blur(6px);
        padding: 14px 20px;
        border-radius: 12px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.1);
    }
    .next-button {
        display: inline-block;
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff; padding: 14px 32px; border-radius: 10px;
        text-decoration: none; font-weight: 600; font-size: 15px;
        box-shadow: 0 4px 12px rgba(0,123,255,0.35);
        transition: transform 0.15s, box-shadow 0.15s;
        border: none; cursor: pointer;
    }
    .next-button:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,123,255,0.45);
    }

    .empty {
        text-align: center; padding: 40px; color: #98a6b5;
        background: #fff; border-radius: 12px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        font-style: italic;
    }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>Final ERAC</h1>
        <div class="project-badge">Project ID: <?= $project_id ?></div>
    </div>

    <!-- İstatistikler -->
    <div class="stats">
        <div class="stat-card">
            <div class="number num-blue"><?= count($entities) ?></div>
            <div class="label">Entities</div>
        </div>
        <div class="stat-card">
            <div class="number num-green"><?= $totalAttrs ?></div>
            <div class="label">Attributes</div>
        </div>
        <div class="stat-card">
            <div class="number num-orange"><?= count($relationships) ?></div>
            <div class="label">Relationships</div>
        </div>
        <div class="stat-card">
            <div class="number num-red"><?= count($constraints) ?></div>
            <div class="label">Constraints</div>
        </div>
    </div>

    <!-- Orphan uyarı -->
    <?php if (!empty($orphanAttrs)): ?>
        <div class="alert">
            <strong>⚠️ Yetim Attribute'lar (Entity bulunamadı):</strong>
            <?php foreach ($orphanAttrs as $o): ?>
                <div>• <code><?= htmlspecialchars($o['entity_name'] ?? '?') ?>.<?= htmlspecialchars($o['component_name']) ?></code></small></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ================= ENTITIES ================= -->
    <h2 class="section-title">
        🏛️ Entities
        <span class="count"><?= count($entities) ?></span>
    </h2>

    <?php if (empty($entities)): ?>
        <div class="empty">Entity bulunamadı.</div>
    <?php else: ?>
        <div class="entity-grid">
            <?php foreach ($entities as $e): ?>
                <?php $entName = $e['component_name']; ?>
                <div class="entity-box">
                    <div class="entity-header">
                        <span><span class="table-icon">▦</span><?= htmlspecialchars($entName) ?></span>
                        <span class="attr-count"><?= count($attributes[$entName] ?? []) ?> alan</span>
                    </div>

                    <?php if (!empty($e['description'])): ?>
                        <div class="entity-desc"><?= htmlspecialchars($e['description']) ?></div>
                    <?php endif; ?>

                    <div class="entity-attrs">
                        <?php if (empty($attributes[$entName])): ?>
                            <div style="color:#98a6b5;font-size:13px;font-style:italic;padding:8px 0;">
                                Attribute bulunamadı.
                            </div>
                        <?php else: ?>
                            <?php foreach ($attributes[$entName] as $a): ?>
                                <div class="attr-row">
                                    <div class="attr-name">
                                        <?php if (!empty($a['is_pk'])): ?>
                                            <span class="key-icon">🔑</span>
                                        <?php elseif (!empty($a['is_fk'])): ?>
                                            <span class="key-icon">🔗</span>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($a['component_name']) ?>
                                        <?php if (!empty($a['is_pk'])): ?><span class="badge badge-pk">PK</span><?php endif; ?>
                                        <?php if (!empty($a['is_fk'])): ?><span class="badge badge-fk">FK</span><?php endif; ?>
                                    </div>
                                    <div class="attr-type"><?= htmlspecialchars($a['data_type'] ?? '') ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ================= RELATIONSHIPS ================= -->
    <h2 class="section-title">
        🔗 Relationships
        <span class="count"><?= count($relationships) ?></span>
    </h2>

    <?php if (empty($relationships)): ?>
        <div class="empty">Relationship bulunamadı.</div>
    <?php else: ?>
        <div class="rel-list">
            <?php foreach ($relationships as $r): ?>
                <div class="rel-box">
                    <div class="rel-icon">🔗</div>
                    <div class="rel-info">
                        <div class="rel-name"><?= htmlspecialchars($r['component_name']) ?></div>
                        <?php if (!empty($r['description'])): ?>
                            <div class="rel-desc"><?= htmlspecialchars($r['description']) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($r['cardinality'])): ?>
                        <div class="rel-badge"><?= htmlspecialchars($r['cardinality']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ================= CONSTRAINTS ================= -->
    <?php if (!empty($constraints)): ?>
        <h2 class="section-title">
            🛡️ Constraints
            <span class="count"><?= count($constraints) ?></span>
        </h2>
        <div class="rel-list">
            <?php foreach ($constraints as $c): ?>
                <div class="rel-box constraint">
                    <div class="rel-icon">🛡️</div>
                    <div class="rel-info">
                        <div class="rel-name"><?= htmlspecialchars($c['component_name']) ?></div>
                        <?php if (!empty($c['description'])): ?>
                            <div class="rel-desc"><?= htmlspecialchars($c['description']) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($c['constraint_type'])): ?>
                        <div class="rel-badge type"><?= htmlspecialchars($c['constraint_type']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="actions">
        <form method="get" action="er_diagram.php">
            <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
            <button type="submit" class="next-button">ER Diagramına Git →</button>
        </form>
    </div>

</div>

</body>
</html>