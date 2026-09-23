<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* -------------------------------
   STEP 1: Check session
-------------------------------- */
if (!isset($_SESSION['sql_generation_result'])) {
    die("No SQL code generated yet. Run the generation first.");
}
$sql_code   = $_SESSION['sql_generation_result'];
$project_id = $_GET['project_id'] ?? '';

/* İstatistikler */
$lineCount    = substr_count($sql_code, "\n") + 1;
$charCount    = strlen($sql_code);
$tableCount   = preg_match_all('/CREATE\s+TABLE/i', $sql_code);
$viewCount    = preg_match_all('/CREATE\s+(OR\s+REPLACE\s+)?VIEW/i', $sql_code);
$triggerCount = preg_match_all('/CREATE\s+TRIGGER/i', $sql_code);
$selectCount  = preg_match_all('/SELECT\s+/i', $sql_code);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Generated SQL — Project #<?= htmlspecialchars($project_id) ?></title>
<!-- Syntax highlight -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/styles/atom-one-dark.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/languages/sql.min.js"></script>

<style>
    * { box-sizing: border-box; }

    body {
        font-family: 'Segoe UI', Tahoma, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0; padding: 30px 20px 80px; color: #2c3e50;
    }
    .container { max-width: 1200px; margin: 0 auto; }

    /* ---------- HEADER ---------- */
    .page-header { text-align: center; margin-bottom: 30px; }
    .page-header h1 {
        font-size: 28px; margin: 0 0 12px; color: #1f2d3d;
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .page-header h1::before { content: "🧾"; font-size: 30px; }
    .project-badge {
        display: inline-block; background: #007BFF; color: #fff;
        padding: 4px 14px; border-radius: 20px;
        font-size: 14px; font-weight: 600;
    }

    /* ---------- İSTATİSTİK ---------- */
    .stats {
        display: flex; gap: 12px; justify-content: center;
        margin-bottom: 28px; flex-wrap: wrap;
    }
    .stat-card {
        background: #fff; border-radius: 12px; padding: 14px 22px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.07);
        text-align: center; min-width: 110px;
    }
    .stat-card .number {
        font-size: 22px; font-weight: bold; line-height: 1;
        color: #007BFF;
    }
    .stat-card .label {
        font-size: 11px; color: #7a8b9a;
        text-transform: uppercase; letter-spacing: 0.5px;
        margin-top: 6px;
    }
    .num-green { color: #28a745; }
    .num-orange{ color: #fd7e14; }
    .num-red   { color: #dc3545; }
    .num-purple{ color: #6f42c1; }

    /* ---------- KOD BLOĞU ---------- */
    .code-wrap {
        background: #282c34;
        border-radius: 14px;
        box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        overflow: hidden;
        margin-bottom: 24px;
    }
    .code-header {
        background: #21252b;
        color: #abb2bf;
        padding: 12px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 13px;
        border-bottom: 1px solid #181a1f;
    }
    .code-header .dots {
        display: flex; gap: 6px;
    }
    .code-header .dots span {
        width: 12px; height: 12px; border-radius: 50%;
    }
    .dot-red    { background: #ff5f56; }
    .dot-yellow { background: #ffbd2e; }
    .dot-green  { background: #27c93f; }

    .code-header .filename {
        font-family: 'Courier New', monospace;
        font-weight: 600;
        color: #e5c07b;
    }

    .copy-btn {
        background: #3a3f4b;
        color: #abb2bf;
        border: 1px solid #4b5263;
        padding: 6px 14px;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 600;
        transition: all 0.15s;
    }
    .copy-btn:hover {
        background: #4b5263;
        color: #fff;
    }
    .copy-btn.copied {
        background: #28a745;
        border-color: #28a745;
        color: #fff;
    }

    pre {
        margin: 0;
        padding: 22px 24px;
        overflow-x: auto;
        font-size: 13.5px;
        line-height: 1.65;
        max-height: 70vh;
    }
    pre code {
        font-family: 'Consolas', 'Monaco', 'Courier New', monospace;
        background: transparent !important;
        padding: 0 !important;
    }

    /* ---------- ALT BUTONLAR ---------- */
    .actions {
        display: flex; gap: 12px; justify-content: flex-end;
        margin-top: 30px; flex-wrap: wrap;
    }
    .btn {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 12px 24px; border-radius: 10px;
        text-decoration: none; font-weight: 600; font-size: 14px;
        border: none; cursor: pointer;
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .btn-primary {
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff;
        box-shadow: 0 4px 12px rgba(0,123,255,0.35);
    }
    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,123,255,0.45);
    }
    .btn-secondary {
        background: #fff;
        color: #2c3e50;
        border: 1px solid #d6e0eb;
        box-shadow: 0 2px 6px rgba(0,0,0,0.05);
    }
    .btn-secondary:hover {
        background: #f7f9fc;
        border-color: #b8c7d6;
    }
    .btn-success {
        background: linear-gradient(135deg, #28a745 0%, #1e7d3b 100%);
        color: #fff;
        box-shadow: 0 4px 12px rgba(40,167,69,0.35);
    }
    .btn-success:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(40,167,69,0.45);
    }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>Generated SQL Code</h1>
        <div class="project-badge">Project ID: <?= htmlspecialchars($project_id) ?></div>
    </div>

    <!-- İstatistikler -->
    <div class="stats">
        <div class="stat-card">
            <div class="number"><?= $lineCount ?></div>
            <div class="label">Lines</div>
        </div>
        <div class="stat-card">
            <div class="number num-green"><?= $tableCount ?></div>
            <div class="label">Tables</div>
        </div>
        <div class="stat-card">
            <div class="number num-purple"><?= $viewCount ?></div>
            <div class="label">Views</div>
        </div>
        <div class="stat-card">
            <div class="number num-orange"><?= $triggerCount ?></div>
            <div class="label">Triggers</div>
        </div>
        <div class="stat-card">
            <div class="number num-red"><?= $selectCount ?></div>
            <div class="label">SELECTs</div>
        </div>
    </div>

    <!-- Kod bloğu -->
    <div class="code-wrap">
        <div class="code-header">
            <div class="dots">
                <span class="dot-red"></span>
                <span class="dot-yellow"></span>
                <span class="dot-green"></span>
            </div>
            <div class="filename">schema_project_<?= htmlspecialchars($project_id) ?>.sql</div>
            <button class="copy-btn" id="copyBtn" onclick="copyCode()">📋 Copy</button>
        </div>
        <pre><code class="language-sql" id="sqlCode"><?= htmlspecialchars($sql_code) ?></code></pre>
    </div>

    <!-- Alt butonlar -->
    <div class="actions">
        <a href="sql_generation.php?project_id=<?= htmlspecialchars($project_id) ?>" class="btn btn-secondary">
            🔄 Regenerate
        </a>
        <a href="/db-design-assistant/index.php" class="btn btn-primary">
            🏠 Ana Sayfa
        </a>
    </div>

</div>

<script>
    // Syntax highlight
    hljs.highlightAll();

    // Kopyala butonu
    function copyCode() {
        const code = document.getElementById('sqlCode').innerText;
        const btn  = document.getElementById('copyBtn');

        navigator.clipboard.writeText(code).then(() => {
            btn.textContent = '✓ Copied!';
            btn.classList.add('copied');
            setTimeout(() => {
                btn.textContent = '📋 Copy';
                btn.classList.remove('copied');
            }, 2000);
        }).catch(err => {
            alert('Kopyalama başarısız: ' + err);
        });
    }
</script>

</body>
</html>