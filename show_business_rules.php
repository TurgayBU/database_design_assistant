<?php
// show_business_rules.php
include "config.php";

/* -------------------------------------------------
   1️⃣ project_id al ve kontrol et
------------------------------------------------- */
$project_id = $_GET['project_id'] ?? null;

if (!$project_id || !is_numeric($project_id)) {
    die("Geçersiz project ID");
}

/* -------------------------------------------------
   2️⃣ DB'den business rules çek
------------------------------------------------- */
$sql = "SELECT generated_tables FROM generations WHERE id = ?";
$stmt = $connection->prepare($sql);
$stmt->bind_param("i", $project_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Bu project_id için business rules bulunamadı");
}

$row = $result->fetch_assoc();
$generated_tables = trim($row['generated_tables']);

/* -------------------------------------------------
   3️⃣ Markdown tablo → HTML tablo
------------------------------------------------- */
function markdownTableToHtml($markdown) {
    $lines = array_values(array_filter(array_map('trim', explode("\n", $markdown))));

    if (count($lines) < 3) {
        return "<p>Gösterilecek tablo bulunamadı.</p>";
    }

    // Header
    $headers = array_map('trim', explode('|', trim($lines[0], '|')));
    $html = '<table class="br-table"><thead><tr>';

    foreach ($headers as $h) {
        $html .= "<th>" . htmlspecialchars($h) . "</th>";
    }
    $html .= '</tr></thead><tbody>';

    // Rows (skip header + separator)
    for ($i = 2; $i < count($lines); $i++) {
        $cols = array_map('trim', explode('|', trim($lines[$i], '|')));
        $html .= '<tr>';

        foreach ($cols as $index => $col) {
            if (isset($headers[$index]) && strtolower($headers[$index]) === 'type') {
                $type = strtolower($col);
                $html .= '<td><span class="badge badge-' . $type . '">' . htmlspecialchars($col) . '</span></td>';
            } else {
                $html .= '<td>' . htmlspecialchars($col) . '</td>';
            }
        }
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    return $html;
}

$businessRulesHtml = markdownTableToHtml($generated_tables);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Business Rules</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>
body {
    font-family: 'Segoe UI', Tahoma, sans-serif;
    background: #f4f6f8;
    padding: 40px;
    margin: 0;
}

.container {
    max-width: 1200px;
    margin: auto;
}

h1 {
    text-align: center;
    margin-bottom: 30px;
    color: #333;
}

/* TABLE */
.br-table {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.br-table th {
    background: #007BFF;
    color: #fff;
    padding: 14px;
    text-align: left;
}

.br-table td {
    padding: 14px;
    border-bottom: 1px solid #eee;
    vertical-align: top;
}

.br-table tr:hover {
    background-color: #f1f7ff;
}

/* BADGES */
.badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 14px;
    color: #fff;
    font-weight: bold;
    font-size: 12px;
}

.badge-s { background: #28a745; } /* Structural */
.badge-t { background: #17a2b8; } /* Transactional */
.badge-y { background: #6f42c1; } /* Analytical */
.badge-c { background: #dc3545; } /* Constraint */
.badge-o { background: #fd7e14; } /* Operational */

/* RESPONSIVE */
@media (max-width: 900px) {
    .br-table {
        display: block;
        overflow-x: auto;
    }
}

/* ACTIONS */
.actions {
    margin-top: 30px;
    text-align: right;
}

button {
    padding: 12px 28px;
    background-color: #007BFF;
    border: none;
    border-radius: 8px;
    color: #fff;
    font-size: 16px;
    cursor: pointer;
}

button:hover {
    background-color: #0056b3;
}
</style>
</head>
<body>

<div class="container">
    <h1>Generated Business Rules</h1>

    <?= $businessRulesHtml ?>

    <div class="actions">
        <form action="generate_erac.php" method="get">
            <input type="hidden" name="project_id" value="<?= $project_id ?>">
            <button type="submit">Generate ER / AC Diagram</button>
        </form>
    </div>

    <br>

</div>

</body>
</html>
