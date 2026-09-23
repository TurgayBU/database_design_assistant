<?php
session_start();
if (!isset($_SESSION["normalization_result"])) die("No normalization result found.");
$aiJson = $_SESSION["normalization_result"];
$project_id = $_GET['project_id'] ?? null;

if (!$project_id) {
    die("No project_id found in the URL!");
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Normalization Result</title>
<style>
    * { box-sizing: border-box; }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0;
        padding: 30px 20px 80px;
        color: #2c3e50;
    }

    .container { max-width: 1200px; margin: 0 auto; }

    /* ---------- HEADER ---------- */
    .page-header { text-align: center; margin-bottom: 35px; }
    .page-header h1 {
        font-size: 30px; margin: 0 0 12px; color: #1f2d3d;
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .page-header h1::before { content: "📐"; font-size: 32px; }
    .project-badge {
        display: inline-block; background: #007BFF; color: #fff;
        padding: 4px 14px; border-radius: 20px;
        font-size: 14px; font-weight: 600;
    }

    /* ---------- NORMAL FORM KARTLARI ---------- */
    .card {
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        margin-bottom: 24px;
        overflow: hidden;
        transition: box-shadow 0.2s;
    }
    .card:hover { box-shadow: 0 8px 22px rgba(0,0,0,0.12); }

    /* NF başlığı (0NF, 1NF, 2NF, 3NF) */
    .nf-header {
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff;
        padding: 18px 24px;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 20px;
        font-weight: 700;
        user-select: none;
        transition: background 0.2s;
    }
    .nf-header:hover {
        background: linear-gradient(135deg, #0069d9 0%, #004494 100%);
    }
    .nf-header .arrow {
        font-size: 14px;
        transition: transform 0.3s;
    }
    .nf-header.open .arrow { transform: rotate(180deg); }

    .nf-body { padding: 20px 24px; display: none; }
    .nf-body.open { display: block; }

    /* ---------- TABLO KARTI (iç içe) ---------- */
    .table-card {
        background: #f7f9fc;
        border-radius: 10px;
        margin-bottom: 18px;
        border-left: 4px solid #007BFF;
        overflow: hidden;
    }
    .table-card:last-child { margin-bottom: 0; }

    .table-header {
        padding: 14px 18px;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 16px;
        font-weight: 600;
        color: #2c3e50;
        user-select: none;
        background: #eef4fb;
    }
    .table-header:hover { background: #e3edf9; }
    .table-header .arrow { font-size: 12px; transition: transform 0.3s; }
    .table-header.open .arrow { transform: rotate(180deg); }

    .table-body { padding: 18px; display: none; background: #fff; }
    .table-body.open { display: block; }

    /* ---------- BİLEŞENLER ---------- */
    .label {
        font-size: 12px;
        color: #7a8b9a;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 700;
        margin-bottom: 6px;
        display: block;
    }

    .attribute-list {
        list-style: none;
        padding: 0;
        margin: 0 0 16px;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .attribute-list li {
        background: #e3edf9;
        color: #1a5490;
        padding: 4px 12px;
        border-radius: 14px;
        font-size: 13px;
        font-weight: 500;
    }

    .pk-badge {
        display: inline-block;
        background: #fff3cd;
        color: #8a6d1a;
        padding: 4px 12px;
        border-radius: 14px;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 16px;
    }
    .pk-badge::before { content: "🔑 "; }

    /* ---------- TABLO GÖRÜNÜMÜ ---------- */
    .table-container {
        overflow-x: auto;
        border-radius: 8px;
        border: 1px solid #e3e9f2;
        margin-bottom: 16px;
    }
    table {
        border-collapse: collapse;
        width: 100%;
        min-width: 700px;
        font-size: 13.5px;
    }
    th, td {
        padding: 10px 14px;
        text-align: left;
        border-bottom: 1px solid #eef2f7;
    }
    th {
        background: #465a6e;
        color: #fff;
        font-weight: 600;
        font-size: 12.5px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        white-space: nowrap;
    }
    tbody tr:hover { background: #f4f9ff; }
    tbody tr:last-child td { border-bottom: none; }

    .multi-valued {
        background: #ffe0e0;
        color: #b32d2d;
        font-weight: 600;
        border-radius: 4px;
        padding: 2px 6px;
        display: inline-block;
    }

    /* ---------- AÇIKLAMA KUTUSU ---------- */
    .explanation {
        background: #f0f7ff;
        border-left: 4px solid #007BFF;
        padding: 12px 16px;
        border-radius: 6px;
        font-size: 14px;
        line-height: 1.6;
        color: #2c3e50;
        margin-top: 12px;
    }
    .explanation::before {
        content: "💡 ";
        font-size: 15px;
    }

    .empty-msg {
        color: #98a6b5;
        font-style: italic;
        padding: 12px;
        text-align: center;
    }

    /* ---------- ALT BUTON ---------- */
    .actions { text-align: right; margin-top: 40px; }
    .next-button {
        display: inline-block;
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff; padding: 14px 32px; border-radius: 10px;
        text-decoration: none; font-weight: 600; font-size: 15px;
        box-shadow: 0 4px 12px rgba(0,123,255,0.35);
        transition: transform 0.15s, box-shadow 0.15s;
        border: none;
        cursor: pointer;
    }
    .next-button:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,123,255,0.45);
    }

    /* ---------- İSTATİSTİK ---------- */
    .stats {
        display: flex;
        gap: 15px;
        justify-content: center;
        margin-bottom: 35px;
        flex-wrap: wrap;
    }
    .stat-card {
        background: #fff; border-radius: 12px;
        padding: 16px 26px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.07);
        text-align: center; min-width: 120px;
    }
    .stat-card .number {
        font-size: 24px; font-weight: bold;
        color: #007BFF; line-height: 1;
    }
    .stat-card .label {
        font-size: 11px; color: #7a8b9a;
        text-transform: uppercase; letter-spacing: 0.5px;
        margin-top: 6px;
    }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>Normalization Result</h1>
        <div class="project-badge">Project ID: <?= htmlspecialchars($project_id) ?></div>
    </div>

    <?php
    // İstatistikleri hesapla
    $totalNF = count($aiJson['normalization'] ?? []);
    $totalTables = 0;
    foreach ($aiJson['normalization'] as $nf) {
        $totalTables += count($nf['tables'] ?? []);
    }
    ?>

    <div class="stats">
        <div class="stat-card">
            <div class="number"><?= $totalNF ?></div>
            <div class="label">Normal Forms</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= $totalTables ?></div>
            <div class="label">Total Tables</div>
        </div>
    </div>

    <?php
    $nfIndex = 0;
    foreach ($aiJson['normalization'] as $nf):
        $nfIndex++;
        $nfId = "nf_$nfIndex";
        $isFirst = ($nfIndex === 1);
    ?>
        <div class="card">
            <div class="nf-header <?= $isFirst ? 'open' : '' ?>" onclick="toggleNF('<?= $nfId ?>', this)">
                <span><?= htmlspecialchars($nf['normal_form']) ?></span>
                <span class="arrow">▼</span>
            </div>
            <div id="<?= $nfId ?>" class="nf-body <?= $isFirst ? 'open' : '' ?>">

                <?php if (empty($nf['tables'])): ?>
                    <p class="empty-msg">Bu normal form için tablo bulunamadı.</p>
                <?php else: ?>
                    <?php foreach ($nf['tables'] as $tableIndex => $table):
                        $tableId = "nf_{$nfIndex}_table_{$tableIndex}";
                        $isFirstTable = ($tableIndex === 0);
                    ?>
                        <div class="table-card">
                            <div class="table-header <?= $isFirstTable ? 'open' : '' ?>" onclick="toggleTable('<?= $tableId ?>', this)">
                                <span>▦ <?= htmlspecialchars($table['table_name']) ?></span>
                                <span class="arrow">▼</span>
                            </div>
                            <div id="<?= $tableId ?>" class="table-body <?= $isFirstTable ? 'open' : '' ?>">

                                <?php if (!empty($table['attributes'])): ?>
                                    <span class="label">Attributes</span>
                                    <ul class="attribute-list">
                                        <?php foreach ($table['attributes'] as $attr): ?>
                                            <li><?= htmlspecialchars($attr) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>

                                <?php if (!empty($table['primary_key'])): ?>
                                    <span class="label">Primary Key</span>
                                    <div class="pk-badge"><?= htmlspecialchars($table['primary_key']) ?></div>
                                <?php endif; ?>

                                <?php if (!empty($table['sample_rows'])): ?>
                                    <span class="label">Sample Rows</span>
                                    <div class="table-container">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <?php foreach (array_keys($table['sample_rows'][0]) as $col): ?>
                                                        <th><?= htmlspecialchars($col) ?></th>
                                                    <?php endforeach; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($table['sample_rows'] as $row): ?>
                                                    <tr>
                                                        <?php foreach ($row as $cell): ?>
                                                            <?php
                                                            $isMulti = ($nf['normal_form'] === '0NF' && preg_match('/[;,|]/', (string)$cell));
                                                            ?>
                                                            <td>
                                                                <?php if ($isMulti): ?>
                                                                    <span class="multi-valued"><?= htmlspecialchars((string)$cell) ?></span>
                                                                <?php else: ?>
                                                                    <?= htmlspecialchars((string)$cell) ?>
                                                                <?php endif; ?>
                                                            </td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($table['explanation'])): ?>
                                    <div class="explanation"><?= htmlspecialchars($table['explanation']) ?></div>
                                <?php endif; ?>

                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div>
        </div>
    <?php endforeach; ?>

    <div class="actions">
        <form method="get" action="erac_review.php">
            <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
            <button type="submit" class="next-button">Go ERAC Review →</button>
        </form>
    </div>

</div>

<script>
function toggleNF(id, headerEl) {
    const el = document.getElementById(id);
    const isOpen = el.classList.contains('open');
    if (isOpen) {
        el.classList.remove('open');
        headerEl.classList.remove('open');
    } else {
        el.classList.add('open');
        headerEl.classList.add('open');
    }
}

function toggleTable(id, headerEl) {
    const el = document.getElementById(id);
    const isOpen = el.classList.contains('open');
    if (isOpen) {
        el.classList.remove('open');
        headerEl.classList.remove('open');
    } else {
        el.classList.add('open');
        headerEl.classList.add('open');
    }
}
</script>

</body>
</html>