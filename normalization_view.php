<?php
session_start();
if (!isset($_SESSION["normalization_result"])) die("No normalization result found.");
$aiJson = $_SESSION["normalization_result"];
$project_id = $_GET['project_id'] ?? null;

// Eğer project_id yoksa hata mesajı
if (!$project_id) {
    die("No project_id found in the URL!");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Normalization Result</title>
<style>
body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
h1 { text-align: center; color: #2c3e50; }
.card { background: #fff; padding: 15px; margin-bottom: 30px; border-radius: 10px; box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
h2 { color: #2980b9; cursor: pointer; }
h3 { color: #16a085; cursor: pointer; }
.table-container { overflow-x: auto; margin-top: 10px; margin-bottom: 15px; }
table { border-collapse: collapse; width: 100%; min-width: 800px; }
th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
th { background-color: #34495e; color: #fff; }
tr:nth-child(even) { background-color: #f2f2f2; }
tr:nth-child(odd) { background-color: #ecf0f1; }
.multi-valued { background-color: #f8d7da; color: #721c24; font-weight: bold; }
.explanation { background: #f0f3f5; border-left: 4px solid #2980b9; padding: 8px; font-style: italic; }
.attribute-list { list-style: square; padding-left: 20px; }
.collapse { display: none; }
</style>
</head>
<body>
<h1>Normalization Result</h1>

<script>
function toggle(id) {
    const el = document.getElementById(id);
    if (el.style.display === "none") el.style.display = "block";
    else el.style.display = "none";
}
</script>

<?php
$nfIndex = 0;
foreach ($aiJson['normalization'] as $nf) {
    $nfIndex++;
    $nfId = "nf_$nfIndex";
    echo "<div class='card'>";
    echo "<h2 onclick='toggle(\"$nfId\")'>" . htmlspecialchars($nf['normal_form']) . " ▼</h2>";
    echo "<div id='$nfId' class='collapse'>";
    if (empty($nf['tables'])) echo "<p>No tables found.</p>";
    foreach ($nf['tables'] as $tableIndex => $table) {
        $tableId = "nf_{$nfIndex}_table_{$tableIndex}";
        echo "<h3 onclick='toggle(\"$tableId\")'>Table: " . htmlspecialchars($table['table_name']) . " ▼</h3>";
        echo "<div id='$tableId' class='collapse'>";
        
        // Attributes
        if (!empty($table['attributes'])) {
            echo "<strong>Attributes:</strong><ul class='attribute-list'>";
            foreach ($table['attributes'] as $attr) echo "<li>" . htmlspecialchars($attr) . "</li>";
            echo "</ul>";
        }

        // Primary Key
        if (isset($table['primary_key'])) echo "<strong>Primary Key:</strong> " . htmlspecialchars($table['primary_key']) . "<br>";

        // Sample Rows
        if (!empty($table['sample_rows'])) {
            echo "<strong>Sample Rows:</strong>";
            echo "<div class='table-container'><table><thead><tr>";
            foreach (array_keys($table['sample_rows'][0]) as $col) echo "<th>" . htmlspecialchars($col) . "</th>";
            echo "</tr></thead><tbody>";
            foreach ($table['sample_rows'] as $row) {
                echo "<tr>";
                foreach ($row as $cell) {
                    $class = '';
                    if ($nf['normal_form'] === '0NF' && preg_match('/[;,|]/', $cell)) $class = 'multi-valued';
                    echo "<td class='$class'>" . htmlspecialchars($cell) . "</td>";
                }
                echo "</tr>";
            }
            echo "</tbody></table></div>";
        }

        // Explanation
        if (!empty($table['explanation'])) echo "<div class='explanation'>" . htmlspecialchars($table['explanation']) . "</div>";
        echo "</div>"; // table collapse
    }
    echo "</div>"; // nf collapse
    echo "</div>"; // card
}
?>
<form method="get" action="erac_review.php">
    <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
    <button type="submit">Go Erac Review</button>
</form>
</body>
</html>
