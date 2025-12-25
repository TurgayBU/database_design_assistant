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
$sql_code = $_SESSION['sql_generation_result'];
$project_id = $_GET['project_id'] ?? '';
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Generated SQL Code</title>
<style>
body { font-family: Arial, sans-serif; margin: 20px; background:#f9f9f9; }
h2 { color:#333; }
pre { background:#f4f4f4; padding:15px; border-radius:5px; overflow:auto; }
</style>
</head>
<body>

<h2>Generated SQL Code for Project <?= htmlspecialchars($project_id) ?></h2>

<pre><?= htmlspecialchars($sql_code) ?></pre>

<p><a href="sql_generation.php?project_id=<?= htmlspecialchars($project_id) ?>">Regenerate SQL</a></p>
<p><a href="/db-design-assistant/index.php">Go Back To Main</a></p>
</body>
</html>
