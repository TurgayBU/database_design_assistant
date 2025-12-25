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
    if (!$res) die("SQL ERROR: " . $conn->error);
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
            $name = $attr['name'];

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
        $mermaid .= "    {$targets[0]} }o--o{ {$targets[1]} : \"$junction\"\n";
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
<html>
<head>
    <meta charset="UTF-8">
    <title>Advanced ER Diagram</title>
    <script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            mermaid.initialize({ startOnLoad: true, theme: "default" });
            mermaid.contentLoaded();
        });
    </script>
    <style>
        .mermaid {
            max-width: 100%;
            overflow: auto;
            margin: auto;
        }
    </style>
</head>
<body>

<h2>Advanced ER Diagram (Auto Junction, Cardinality, Weak Entities)</h2>

<div class="mermaid">
<?= htmlspecialchars($mermaid) ?>
</div>

<form method="get" action="sql_generation.php">
    <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
    <button type="submit">SQL Generation</button>
</form>

</body>
</html>
