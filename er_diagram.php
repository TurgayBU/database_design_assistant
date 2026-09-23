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
    if (!$res) die("SQL ERROR: " . $conn->error . " | QUERY: $sql");
    return $res->fetch_all(MYSQLI_ASSOC);
}

/* ---------------- ENTITIES ---------------- */
$entities = fetchAll($connection, "
    SELECT DISTINCT name
    FROM entities
    WHERE project_id = $project_id
");

/* ---------------- ATTRIBUTES ---------------- */
$attributes = fetchAll($connection, "
    SELECT entity_name, name, data_type, is_pk, is_fk
    FROM attributes
    WHERE project_id = $project_id
");

/* ---------------- ENTITY SET ---------------- */
$entitySet = [];
foreach ($entities as $e) {
    $entitySet[strtoupper($e['name'])] = true;
}

/* ---------------- ATTRIBUTE MAP ---------------- */
$attrMap = [];
foreach ($attributes as $a) {
    if (!$a['entity_name']) continue;
    $entity = strtoupper($a['entity_name']);
    $attrMap[$entity][] = $a;
}

/* ---------------- BUILD MERMAID ---------------- */
$mermaid = "erDiagram\n";

/* ----------- ENTITIES ----------- */
foreach ($entitySet as $entity => $_) {
    $mermaid .= "    $entity {\n";

    if (!empty($attrMap[$entity])) {
        foreach ($attrMap[$entity] as $attr) {
            $type = $attr['data_type'] ?: 'string';
            // Mermaid tip olarak sadece harf/rakam kabul eder, parantezleri temizle
            $type = preg_replace('/[^a-zA-Z0-9]/', '', $type);
            if ($type === '') $type = 'string';

            $name = preg_replace('/[^a-zA-Z0-9_]/', '_', $attr['name']);

            $flags = [];
            if ($attr['is_pk']) $flags[] = "PK";
            if ($attr['is_fk']) $flags[] = "FK";

            $suffix = $flags ? " " . implode(",", $flags) : "";
            $mermaid .= "        $type $name$suffix\n";
        }
    }

    $mermaid .= "    }\n";
}

/* ---------------- FK ANALYSIS ---------------- */
$fks = [];
foreach ($attributes as $a) {
    if ($a['is_fk']) {
        $fks[strtoupper($a['entity_name'])][] = $a;
    }
}

/* ---------------- JUNCTION TABLE DETECTION ---------------- */
$junctions = [];
foreach ($fks as $entity => $fkList) {
    $targets = [];
    foreach ($fkList as $fk) {
        foreach ($attributes as $pk) {
            if ($pk['is_pk'] && strtolower($pk['name']) === strtolower($fk['name'])) {
                if (strtoupper($pk['entity_name']) !== $entity) {
                    $targets[] = strtoupper($pk['entity_name']);
                }
            }
        }
    }
    if (count(array_unique($targets)) >= 2) {
        $junctions[$entity] = array_unique($targets);
    }
}

/* ---------------- DRAW RELATIONSHIPS ---------------- */

/* --- M:N via Junction --- */
foreach ($junctions as $junction => $targets) {
    if (count($targets) === 2) {
        $t = array_values($targets);
        $mermaid .= "    {$t[0]} }o--o{ {$t[1]} : \"$junction\"\n";
    }
}

/* --- Regular FK Relations --- */
$drawn = [];
foreach ($fks as $child => $fkList) {
    if (isset($junctions[$child])) continue;

    foreach ($fkList as $fk) {
        foreach ($attributes as $pk) {
            if (!$pk['is_pk']) continue;
            if (strtolower($pk['name']) !== strtolower($fk['name'])) continue;

            $parent = strtoupper($pk['entity_name']);
            if ($parent === $child) continue;

            $symbol = $fk['is_pk'] ? '||--|{' : '||--o{';
            $key = "$parent-$child";
            if (!isset($drawn[$key])) {
                $mermaid .= "    $parent $symbol $child : \"FK\"\n";
                $drawn[$key] = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ER Diagram — Project #<?= $project_id ?></title>
<script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js"></script>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: 'Segoe UI', Tahoma, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0; padding: 30px 20px 80px; color: #2c3e50;
    }
    .container { max-width: 1400px; margin: 0 auto; }

    .page-header { text-align: center; margin-bottom: 25px; }
    .page-header h1 {
        font-size: 26px; margin: 0 0 10px; color: #1f2d3d;
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .page-header h1::before { content: "📊"; font-size: 28px; }
    .project-badge {
        display: inline-block; background: #007BFF; color: #fff;
        padding: 4px 14px; border-radius: 20px;
        font-size: 14px; font-weight: 600;
    }

    .diagram-wrap {
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        padding: 30px;
        margin-bottom: 25px;
        overflow-x: auto;
        min-height: 300px;
    }

    .mermaid {
        display: flex;
        justify-content: center;
        min-width: 100%;
    }

    .debug-box {
        background: #f7f9fc;
        border-radius: 10px;
        padding: 16px 20px;
        margin-bottom: 20px;
        border-left: 4px solid #007BFF;
        font-family: 'Courier New', monospace;
        font-size: 12px;
        color: #465a6e;
        white-space: pre-wrap;
        max-height: 200px;
        overflow-y: auto;
    }
    .debug-title {
        font-family: 'Segoe UI', sans-serif;
        font-size: 13px;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 8px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .actions {
        text-align: right; margin-top: 20px;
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
        font-style: italic;
    }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>ER Diagram</h1>
        <div class="project-badge">Project ID: <?= $project_id ?></div>
    </div>

    <?php if (empty($entitySet)): ?>
        <div class="diagram-wrap">
            <div class="empty">Entity bulunamadı. Önceki adımları tamamlayın.</div>
        </div>
    <?php else: ?>
        <div class="diagram-wrap">
            <div class="mermaid">
<?= $mermaid ?>
            </div>
        </div>

        <!-- Debug: Mermaid kaynağını göster (sorun çözülünce silebilirsin) -->
        <details style="margin-bottom: 20px;">
            <summary style="cursor:pointer; color:#7a8b9a; font-size:13px;">🔍 Mermaid kaynağını göster</summary>
            <div class="debug-box">
                <div class="debug-title">Mermaid Syntax</div>
<?= htmlspecialchars($mermaid) ?>
            </div>
        </details>
    <?php endif; ?>

    <div class="actions">
        <form method="get" action="sql_generation.php">
            <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
            <button type="submit" class="next-button">SQL Generation →</button>
        </form>
    </div>

</div>

<script>
    mermaid.initialize({
        startOnLoad: true,
        theme: 'default',
        er: {
            diagramPadding: 20,
            layoutDirection: 'TB',
            minEntityWidth: 100,
            minEntityHeight: 75,
            entityPadding: 15,
            useMaxWidth: true
        }
    });
</script>

</body>
</html>