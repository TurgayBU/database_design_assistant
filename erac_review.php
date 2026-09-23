<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("project_id missing");
}

$project_id = (int)$_GET['project_id'];

function fetchAll($conn, $sql) {
    $res = $conn->query($sql);
    if (!$res) {
        die("SQL ERROR: " . $conn->error);
    }
    return $res->fetch_all(MYSQLI_ASSOC);
}

/* ---------------- BASE ERAC ---------------- */
$baseEntities = fetchAll($connection, "
    SELECT name AS component_name, description
    FROM entities
    WHERE project_id = $project_id
");

$baseAttributes = fetchAll($connection, "
    SELECT entity_name, name AS component_name, data_type, is_pk, is_fk
    FROM attributes
    WHERE project_id = $project_id
");

$baseRelationships = fetchAll($connection, "
    SELECT name AS component_name, description, cardinality
    FROM relationships
    WHERE project_id = $project_id
");

/* ---------------- DERIVED ERAC ---------------- */
$derivedERAC = fetchAll($connection, "
    SELECT component_type, component_name, description, related_entity, extra_info
    FROM derived_erac
    WHERE project_id = $project_id
");

/* ---------------- AYIRMA ---------------- */
$derivedEntities     = [];
$derivedAttributes   = [];
$derivedRelationships = [];
$derivedConstraints   = [];

foreach ($derivedERAC as $d) {
    switch ($d['component_type']) {
        case 'ENTITY':       $derivedEntities[]      = $d; break;
        case 'ATTRIBUTE':    $derivedAttributes[]    = $d; break;
        case 'RELATIONSHIP': $derivedRelationships[] = $d; break;
        case 'CONSTRAINT':   $derivedConstraints[]   = $d; break;
    }
}

/* İstatistikler */
$totalBase    = count($baseEntities) + count($baseAttributes) + count($baseRelationships);
$totalDerived = count($derivedERAC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ERAC Review & Selection</title>
<style>
    * { box-sizing: border-box; }

    body {
        font-family: 'Segoe UI', Tahoma, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0; padding: 30px 20px 80px; color: #2c3e50;
    }

    .container { max-width: 1100px; margin: 0 auto; }

    /* ---------- HEADER ---------- */
    .page-header { text-align: center; margin-bottom: 35px; }
    .page-header h1 {
        font-size: 28px; margin: 0 0 12px; color: #1f2d3d;
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .page-header h1::before { content: "✅"; font-size: 30px; }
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
        text-align: center; min-width: 130px;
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

    /* ---------- BÖLÜM BAŞLIĞI ---------- */
    .section-title {
        font-size: 20px; color: #1f2d3d;
        margin: 35px 0 18px;
        padding-bottom: 10px;
        border-bottom: 2px solid #d6e0eb;
        display: flex; align-items: center; gap: 10px;
    }
    .section-title .count {
        background: #e3edf9; color: #1a5490;
        font-size: 13px; padding: 2px 10px;
        border-radius: 12px; font-weight: 600;
    }

    /* ---------- KUTU ------------- */
    .box {
        background: #fff; border-radius: 10px;
        padding: 14px 18px; margin-bottom: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        border-left: 4px solid #007BFF;
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .box:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .box.derived {
        border-left-color: #fd7e14;
        background: #fffaf3;
    }
    .box.constraint {
        border-left-color: #dc3545;
        background: #fff5f5;
    }
    .box label {
        display: flex; align-items: flex-start; gap: 10px;
        cursor: pointer; user-select: none;
    }
    .box input[type="checkbox"] {
        width: 18px; height: 18px;
        margin-top: 2px; cursor: pointer;
        accent-color: #007BFF;
        flex-shrink: 0;
    }
    .box .info { flex: 1; }
    .box .name {
        font-weight: 600; color: #2c3e50;
        font-size: 15px;
    }
    .box small {
        display: block; color: #7a8b9a;
        font-size: 13px; margin-top: 4px;
    }

    /* ---------- ROZETLER ---------- */
    .badge {
        display: inline-block; padding: 2px 9px;
        border-radius: 10px; font-size: 11px;
        font-weight: 600; letter-spacing: 0.3px;
        margin-left: 6px; vertical-align: middle;
    }
    .badge-pk  { background: #fff3cd; color: #8a6d1a; }
    .badge-fk  { background: #e2d9ff; color: #5b3cc4; }
    .badge-type{ background: #e3edf9; color: #1a5490; }
    .badge-derived {
        background: #ffe5cc; color: #b35c00;
        margin-left: 6px;
    }
    .badge-cardinality {
        background: #d4f5dd; color: #1e7d3b;
        margin-left: 6px;
    }

    /* ---------- GRUP ALANI ---------- */
    .group-header {
        background: #f7f9fc; border-radius: 8px;
        padding: 10px 16px; margin: 22px 0 12px;
        font-size: 13px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.5px;
        color: #465a6e;
        display: flex; justify-content: space-between; align-items: center;
    }
    .group-header .sub {
        font-weight: 500; text-transform: none;
        color: #98a6b5; font-size: 12px;
    }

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
        background: linear-gradient(135deg, #28a745 0%, #1e7d3b 100%);
        color: #fff; padding: 14px 32px; border-radius: 10px;
        text-decoration: none; font-weight: 600; font-size: 15px;
        box-shadow: 0 4px 12px rgba(40,167,69,0.35);
        transition: transform 0.15s, box-shadow 0.15s;
        border: none; cursor: pointer;
    }
    .next-button:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(40,167,69,0.45);
    }

    .empty-msg {
        color: #98a6b5; font-style: italic;
        padding: 18px; text-align: center;
        background: #fff; border-radius: 10px;
    }

    /* ---------- TOPLU SEÇİM ---------- */
    .select-all {
        background: #fff; border-radius: 8px;
        padding: 10px 16px; margin-bottom: 16px;
        font-size: 13px; display: flex; gap: 16px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.05);
    }
    .select-all a {
        color: #007BFF; text-decoration: none;
        font-weight: 600; cursor: pointer;
    }
    .select-all a:hover { text-decoration: underline; }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>ERAC Review &amp; Selection</h1>
        <div class="project-badge">Project ID: <?= $project_id ?></div>
    </div>

    <div class="stats">
        <div class="stat-card">
            <div class="number num-blue"><?= $totalBase ?></div>
            <div class="label">Base ERAC</div>
        </div>
        <div class="stat-card">
            <div class="number num-orange"><?= $totalDerived ?></div>
            <div class="label">Derived ERAC</div>
        </div>
        <div class="stat-card">
            <div class="number num-green"><?= count($derivedEntities) + count($derivedAttributes) + count($derivedRelationships) + count($derivedConstraints) ?></div>
            <div class="label">Total Derived</div>
        </div>
    </div>

    <form method="post" action="erac_finalize.php" id="eracForm">
        <input type="hidden" name="project_id" value="<?= $project_id ?>">

        <!-- Toplu seçim -->
        <div class="select-all">
            <span>Hızlı seçim:</span>
            <a onclick="selectAll('derived')">Tüm Derived'leri Seç</a>
            <a onclick="selectAll('none')">Hiçbirini Seçme</a>
            <a onclick="selectAll('base')">Sadece Base'leri Seç</a>
        </div>

        <!-- ================= ENTITIES ================= -->
        <h2 class="section-title">
            🏛️ Entities
            <span class="count"><?= count($baseEntities) + count($derivedEntities) ?></span>
        </h2>

        <?php if (!empty($baseEntities)): ?>
            <div class="group-header">
                <span>Base Entities</span>
                <span class="sub"><?= count($baseEntities) ?> adet — otomatik onaylı</span>
            </div>
            <?php foreach ($baseEntities as $e): ?>
                <div class="box">
                    <label>
                        <input type="checkbox" name="selected[]" value="ENTITY|<?= htmlspecialchars($e['component_name']) ?>" checked data-type="base">
                        <div class="info">
                            <span class="name"><?= htmlspecialchars($e['component_name']) ?></span>
                            <?php if (!empty($e['description'])): ?>
                                <small><?= htmlspecialchars($e['description']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($derivedEntities)): ?>
            <div class="group-header">
                <span>Derived Entities</span>
                <span class="sub"><?= count($derivedEntities) ?> adet — seçmek isteyebilirsiniz</span>
            </div>
            <?php foreach ($derivedEntities as $d): ?>
                <div class="box derived">
                    <label>
                        <input type="checkbox" name="selected[]" value="ENTITY|<?= htmlspecialchars($d['component_name']) ?>" data-type="derived">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($d['component_name']) ?>
                                <span class="badge badge-derived">Derived</span>
                            </span>
                            <?php if (!empty($d['description'])): ?>
                                <small><?= htmlspecialchars($d['description']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- ================= ATTRIBUTES ================= -->
        <h2 class="section-title">
            📋 Attributes
            <span class="count"><?= count($baseAttributes) + count($derivedAttributes) ?></span>
        </h2>

        <?php if (!empty($baseAttributes)): ?>
            <div class="group-header">
                <span>Base Attributes</span>
                <span class="sub"><?= count($baseAttributes) ?> adet — otomatik onaylı</span>
            </div>
            <?php foreach ($baseAttributes as $a): ?>
                <div class="box">
                    <label>
                        <input type="checkbox" name="selected[]" value="ATTRIBUTE|<?= htmlspecialchars($a['entity_name']) ?>|<?= htmlspecialchars($a['component_name']) ?>" checked data-type="base">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($a['entity_name']) ?>.<?= htmlspecialchars($a['component_name']) ?>
                                <?php if ($a['is_pk']): ?><span class="badge badge-pk">PK</span><?php endif; ?>
                                <?php if ($a['is_fk']): ?><span class="badge badge-fk">FK</span><?php endif; ?>
                            </span>
                            <small><?= htmlspecialchars($a['data_type']) ?></small>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($derivedAttributes)): ?>
            <div class="group-header">
                <span>Derived Attributes</span>
                <span class="sub"><?= count($derivedAttributes) ?> adet</span>
            </div>
            <?php foreach ($derivedAttributes as $d):
                $extra = json_decode($d['extra_info'], true);
            ?>
                <div class="box derived">
                    <label>
                        <input type="checkbox" name="selected[]" value="ATTRIBUTE|<?= htmlspecialchars($d['related_entity']) ?>|<?= htmlspecialchars($d['component_name']) ?>" data-type="derived">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($d['related_entity']) ?>.<?= htmlspecialchars($d['component_name']) ?>
                                <span class="badge badge-derived">Derived</span>
                                <?php if (!empty($extra['is_pk'])): ?><span class="badge badge-pk">PK</span><?php endif; ?>
                                <?php if (!empty($extra['is_fk'])): ?><span class="badge badge-fk">FK</span><?php endif; ?>
                            </span>
                            <?php if (!empty($extra['data_type'])): ?>
                                <small><?= htmlspecialchars($extra['data_type']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- ================= RELATIONSHIPS ================= -->
        <h2 class="section-title">
            🔗 Relationships
            <span class="count"><?= count($baseRelationships) + count($derivedRelationships) ?></span>
        </h2>

        <?php if (!empty($baseRelationships)): ?>
            <div class="group-header">
                <span>Base Relationships</span>
                <span class="sub"><?= count($baseRelationships) ?> adet</span>
            </div>
            <?php foreach ($baseRelationships as $r): ?>
                <div class="box">
                    <label>
                        <input type="checkbox" name="selected[]" value="RELATIONSHIP|<?= htmlspecialchars($r['component_name']) ?>" checked data-type="base">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($r['component_name']) ?>
                                <?php if (!empty($r['cardinality'])): ?>
                                    <span class="badge badge-cardinality"><?= htmlspecialchars($r['cardinality']) ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($r['description'])): ?>
                                <small><?= htmlspecialchars($r['description']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($derivedRelationships)): ?>
            <div class="group-header">
                <span>Derived Relationships</span>
                <span class="sub"><?= count($derivedRelationships) ?> adet</span>
            </div>
            <?php foreach ($derivedRelationships as $d):
                $extra = json_decode($d['extra_info'], true);
            ?>
                <div class="box derived">
                    <label>
                        <input type="checkbox" name="selected[]" value="RELATIONSHIP|<?= htmlspecialchars($d['component_name']) ?>" data-type="derived">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($d['component_name']) ?>
                                <span class="badge badge-derived">Derived</span>
                                <?php if (!empty($extra['cardinality'])): ?>
                                    <span class="badge badge-cardinality"><?= htmlspecialchars($extra['cardinality']) ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($d['description'])): ?>
                                <small><?= htmlspecialchars($d['description']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- ================= CONSTRAINTS ================= -->
        <?php if (!empty($derivedConstraints)): ?>
            <h2 class="section-title">
                🛡️ Constraints
                <span class="count"><?= count($derivedConstraints) ?></span>
            </h2>
            <div class="group-header">
                <span>Derived Constraints</span>
                <span class="sub"><?= count($derivedConstraints) ?> adet</span>
            </div>
            <?php foreach ($derivedConstraints as $d):
                $extra = json_decode($d['extra_info'], true);
            ?>
                <div class="box constraint">
                    <label>
                        <input type="checkbox" name="selected[]" value="CONSTRAINT|<?= htmlspecialchars($d['component_name']) ?>" data-type="derived">
                        <div class="info">
                            <span class="name">
                                <?= htmlspecialchars($d['component_name']) ?>
                                <span class="badge badge-derived">Derived</span>
                                <?php if (!empty($extra['constraint_type'])): ?>
                                    <span class="badge badge-type"><?= htmlspecialchars($extra['constraint_type']) ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($d['description'])): ?>
                                <small><?= htmlspecialchars($d['description']) ?></small>
                            <?php endif; ?>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="actions">
            <button type="submit" class="next-button">Confirm Selected ERAC Components →</button>
        </div>
    </form>

</div>

<script>
function selectAll(mode) {
    const checkboxes = document.querySelectorAll('#eracForm input[type="checkbox"]');

    checkboxes.forEach(cb => {
        const type = cb.getAttribute('data-type');

        if (mode === 'derived') {
            cb.checked = (type === 'derived');
        } else if (mode === 'base') {
            cb.checked = (type === 'base');
        } else if (mode === 'none') {
            cb.checked = false;
        }
    });
}
</script>

</body>
</html>