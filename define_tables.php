<?php
include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("PROJECT ID = NOT SET");
}
$project_id = (int)$_GET['project_id'];

/* -------------------------------------------------
   1️⃣ Entities çek
------------------------------------------------- */
$varliklar = [];
$result = $connection->query(
    "SELECT id, name, description
     FROM entities
     WHERE project_id = $project_id"
);

if ($result->num_rows === 0) {
    die("No entities found for project_id = $project_id");
}

while ($row = $result->fetch_assoc()) {
    $varliklar[] = $row;
}

/* -------------------------------------------------
   2️⃣ table_definitions'a ekle
------------------------------------------------- */
$table_map   = [];
$added_tables = [];

foreach ($varliklar as $varlik) {
    $table_name = strtolower($varlik['name']) . "s";

    $stmt = $connection->prepare(
        "INSERT INTO table_definitions (project_id, table_name, source_type, notes)
         VALUES (?, ?, 'ENTITY', ?)"
    );
    $stmt->bind_param("iss", $project_id, $table_name, $varlik['description']);

    if (!$stmt->execute()) {
        die($stmt->error);
    }

    $insert_id = $stmt->insert_id;
    $table_map[strtolower($varlik['name'])] = $insert_id;

    $added_tables[] = [
        'table_name'  => $table_name,
        'description' => $varlik['description'],
        'table_id'    => $insert_id,
        'columns'     => []   // kolonları sonra dolduracağız
    ];
}

/* -------------------------------------------------
   3️⃣ Attributes çek
------------------------------------------------- */
$result1 = $connection->query(
    "SELECT * FROM attributes WHERE project_id = $project_id"
);

if ($result1->num_rows === 0) {
    die("No attributes found for project_id = $project_id");
}

/* -------------------------------------------------
   4️⃣ table_columns'a ekle + tabloya bağla
------------------------------------------------- */
$table_index = [];
foreach ($added_tables as $i => $t) {
    $table_index[$t['table_id']] = $i;
}

$skipped = [];

while ($ozellik = $result1->fetch_assoc()) {
    $entity_key = strtolower($ozellik['entity_name']);

    if (!isset($table_map[$entity_key])) {
        $skipped[] = $ozellik['name'] . " (entity = " . $ozellik['entity_name'] . ")";
        continue;
    }

    $stmt = $connection->prepare(
        "INSERT INTO table_columns (table_definitions_id, column_name, data_type, is_pk, is_fk)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param(
        "issii",
        $table_map[$entity_key],
        $ozellik['name'],
        $ozellik['data_type'],
        $ozellik['is_pk'],
        $ozellik['is_fk']
    );

    if (!$stmt->execute()) {
        die($stmt->error);
    }

    $tid = $table_map[$entity_key];
    $added_tables[$table_index[$tid]]['columns'][] = [
        'column_name' => $ozellik['name'],
        'data_type'   => $ozellik['data_type'],
        'is_pk'       => $ozellik['is_pk'],
        'is_fk'       => $ozellik['is_fk']
    ];
}

/* -------------------------------------------------
   5️⃣ İstatistikler
------------------------------------------------- */
$total_tables  = count($added_tables);
$total_columns = 0;
foreach ($added_tables as $t) {
    $total_columns += count($t['columns']);
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Project Tables — #<?= $project_id ?></title>
<style>
    * { box-sizing: border-box; }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0;
        padding: 30px 20px 80px;
        color: #2c3e50;
    }

    .container {
        max-width: 1100px;
        margin: 0 auto;
    }

    /* ---------- HEADER ---------- */
    .page-header {
        text-align: center;
        margin-bottom: 35px;
    }

    .page-header h1 {
        font-size: 28px;
        margin: 0 0 10px;
        color: #1f2d3d;
    }

    .page-header .project-id {
        display: inline-block;
        background: #007BFF;
        color: #fff;
        padding: 4px 14px;
        border-radius: 20px;
        font-size: 14px;
        font-weight: 600;
        margin-bottom: 15px;
    }

    /* ---------- İSTATİSTİK KARTLARI ---------- */
    .stats {
        display: flex;
        gap: 15px;
        justify-content: center;
        margin-bottom: 35px;
        flex-wrap: wrap;
    }

    .stat-card {
        background: #fff;
        border-radius: 12px;
        padding: 18px 28px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.07);
        text-align: center;
        min-width: 130px;
    }

    .stat-card .number {
        font-size: 26px;
        font-weight: bold;
        color: #007BFF;
        line-height: 1;
    }

    .stat-card .label {
        font-size: 12px;
        color: #7a8b9a;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-top: 6px;
    }

    /* ---------- TABLO KARTLARI ---------- */
    .table-card {
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        margin-bottom: 22px;
        overflow: hidden;
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .table-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 22px rgba(0,0,0,0.12);
    }

    .table-card .card-header {
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff;
        padding: 16px 22px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .table-card .card-header h3 {
        margin: 0;
        font-size: 18px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .table-card .card-header h3::before {
        content: "▦";
        font-size: 20px;
        opacity: 0.9;
    }

    .table-card .card-header .desc {
        font-size: 13px;
        opacity: 0.9;
        font-style: italic;
        max-width: 100%;
    }

    .table-card .card-body {
        padding: 0;
    }

    .table-card table {
        width: 100%;
        border-collapse: collapse;
    }

    .table-card thead th {
        background: #f7f9fc;
        color: #465a6e;
        text-align: left;
        padding: 12px 18px;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        border-bottom: 2px solid #e3e9f2;
    }

    .table-card tbody td {
        padding: 12px 18px;
        border-bottom: 1px solid #eef2f7;
        font-size: 14px;
    }

    .table-card tbody tr:last-child td {
        border-bottom: none;
    }

    .table-card tbody tr:hover {
        background: #f4f9ff;
    }

    /* ---------- ROZETLER ---------- */
    .pill {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.3px;
    }

    .pill-yes {
        background: #d4f5dd;
        color: #1e7d3b;
    }

    .pill-no {
        background: #f0f2f5;
        color: #98a6b5;
    }

    .pill-pk {
        background: #fff3cd;
        color: #8a6d1a;
    }

    .pill-fk {
        background: #e2d9ff;
        color: #5b3cc4;
    }

    .col-name {
        font-weight: 600;
        color: #2c3e50;
    }

    .data-type {
        font-family: 'Courier New', monospace;
        background: #f4f6f8;
        padding: 2px 8px;
        border-radius: 5px;
        font-size: 12.5px;
        color: #465a6e;
    }

    /* ---------- UYARI KUTUSU ---------- */
    .alert {
        background: #fff8e1;
        border-left: 4px solid #ffc107;
        padding: 14px 18px;
        border-radius: 8px;
        margin-bottom: 22px;
        font-size: 14px;
        color: #6b5a00;
    }

    .alert strong {
        display: block;
        margin-bottom: 6px;
    }

    .alert ul {
        margin: 6px 0 0;
        padding-left: 20px;
    }

    /* ---------- ALT BUTON ---------- */
    .actions {
        text-align: right;
        margin-top: 35px;
    }

    .next-button {
        display: inline-block;
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff;
        padding: 14px 32px;
        border-radius: 10px;
        text-decoration: none;
        font-weight: 600;
        font-size: 15px;
        box-shadow: 0 4px 12px rgba(0,123,255,0.35);
        transition: transform 0.15s, box-shadow 0.15s;
    }

    .next-button:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,123,255,0.45);
    }

    /* ---------- RESPONSIVE ---------- */
    @media (max-width: 700px) {
        .table-card thead th,
        .table-card tbody td {
            padding: 9px 12px;
            font-size: 13px;
        }
        .table-card .card-header {
            flex-direction: column;
            align-items: flex-start;
        }
    }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>📋 Created Tables &amp; Columns</h1>
        <div class="project-id">Project ID: <?= $project_id ?></div>
    </div>

    <!-- İstatistikler -->
    <div class="stats">
        <div class="stat-card">
            <div class="number"><?= $total_tables ?></div>
            <div class="label">Tables</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= $total_columns ?></div>
            <div class="label">Columns</div>
        </div>
    </div>

    <!-- Atlananlar uyarısı -->
    <?php if (!empty($skipped)): ?>
        <div class="alert">
            <strong>⚠️ Atlanan özellikler:</strong>
            <ul>
                <?php foreach ($skipped as $s): ?>
                    <li><?= htmlspecialchars($s) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Tablo kartları -->
    <?php foreach ($added_tables as $table): ?>
        <div class="table-card">
            <div class="card-header">
                <h3><?= htmlspecialchars($table['table_name']) ?></h3>
                <?php if (!empty($table['description'])): ?>
                    <div class="desc"><?= htmlspecialchars($table['description']) ?></div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (empty($table['columns'])): ?>
                    <p style="padding: 16px 20px; color:#98a6b5; margin:0;">Bu tablo için kolon bulunamadı.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Column</th>
                                <th>Data Type</th>
                                <th>PK</th>
                                <th>FK</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($table['columns'] as $col): ?>
                                <tr>
                                    <td class="col-name"><?= htmlspecialchars($col['column_name']) ?></td>
                                    <td><span class="data-type"><?= htmlspecialchars($col['data_type']) ?></span></td>
                                    <td>
                                        <?php if ($col['is_pk']): ?>
                                            <span class="pill pill-pk">PK</span>
                                        <?php else: ?>
                                            <span class="pill pill-no">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($col['is_fk']): ?>
                                            <span class="pill pill-fk">FK</span>
                                        <?php else: ?>
                                            <span class="pill pill-no">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="actions">
        <a class="next-button" href="missing_rules.php?project_id=<?= $project_id ?>">
            Next: Missing Rules →
        </a>
    </div>

</div>

</body>
</html>