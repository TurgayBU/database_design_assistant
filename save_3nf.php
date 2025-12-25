<?php
session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_SESSION["normalization_result"])) {
    die("No normalization data");
}

$project_id = (int)$_POST["project_id"];
$data = $_SESSION["normalization_result"];

/* ---------- EXTRACT 3NF ---------- */

$nf3 = null;
foreach ($data["normalization"] as $stage) {
    if ($stage["normal_form"] === "3NF") {
        $nf3 = $stage;
        break;
    }
}

if (!$nf3) {
    die("3NF not found");
}

/* ---------- SAVE FINAL 3NF ---------- */

$insertTable = $connection->prepare(
    "INSERT INTO nf_3_tables (project_id, table_name, attributes)
     VALUES (?, ?, ?)"
);

foreach ($nf3["tables"] as $table) {
    $attrs = json_encode($table["attributes"]);
    $insertTable->bind_param(
        "iss",
        $project_id,
        $table["table_name"],
        $attrs
    );
    $insertTable->execute();
}

unset($_SESSION["normalization_result"]);

echo "✔ Final 3NF schema saved successfully.";
?>