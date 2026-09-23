<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include "config.php";

/* -------------------------------
   STEP 1: Validate project_id
-------------------------------- */
if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("project_id missing");
}
$project_id = (int)$_GET['project_id'];

/* -------------------------------
   STEP 2: Fetch final ERAC schema
-------------------------------- */
function fetchAll($conn, $sql) {
    $res = $conn->query($sql);
    if (!$res) die("SQL ERROR: " . $conn->error);
    return $res->fetch_all(MYSQLI_ASSOC);
}

// Entities
$entities = fetchAll($connection, "
    SELECT DISTINCT component_name
    FROM final_erac
    WHERE project_id=$project_id
      AND component_type='ENTITY'
");

// Attributes
$attributes = fetchAll($connection, "
    SELECT entity_name, component_name, data_type, is_pk, is_fk
    FROM final_erac
    WHERE project_id=$project_id
      AND component_type='ATTRIBUTE'
");

// Relationships
$relationships = fetchAll($connection, "
    SELECT component_name, cardinality
    FROM final_erac
    WHERE project_id=$project_id
      AND component_type='RELATIONSHIP'
");

/* -------------------------------
   STEP 3: Build locked lists
-------------------------------- */
$entitiesText = "";
foreach ($entities as $e) $entitiesText .= "- {$e['component_name']}\n";

$attributesText = "";
foreach ($attributes as $a) {
    $pk = $a['is_pk'] ? " (PK)" : "";
    $fk = $a['is_fk'] ? " (FK)" : "";
    $attributesText .= "- {$a['entity_name']}.{$a['component_name']}{$pk}{$fk}\n";
}

$relationshipsText = "";
foreach ($relationships as $r) {
    $relationshipsText .= "- {$r['component_name']} : {$r['cardinality']}\n";
}

/* -------------------------------
   STEP 4: Prepare AI prompt
-------------------------------- */
$prompt = "You are a DATABASE DESIGN AI.

Your task is to generate a complete SQL code for the following ER schema
taken from a database project.

REQUIREMENTS:
1) Generate CREATE TABLE statements including PK and FK constraints.
2) Generate ALTER TABLE statements if needed.
3) Define at least one TRIGGER, one VIEW, and one ROLE.
4) Generate at least 3 sample SELECT queries.
5) Include comments explaining each block.
6) Only use provided entities and attributes.

LOCKED ENTITIES:
$entitiesText

LOCKED ATTRIBUTES:
$attributesText

LOCKED RELATIONSHIPS:
$relationshipsText

OUTPUT FORMAT:
-- CREATE TABLE statements
...
-- ALTER TABLE statements
...
-- TRIGGER
...
-- VIEW
...
-- ROLE
...
-- SAMPLE SELECT QUERIES
...
";
/* -------------------------------
   STEP 5: Call Groq API (Chat Completions)
-------------------------------- */
$url   = "https://api.groq.com/openai/v1/chat/completions";
$model = "openai/gpt-oss-120b";

$data = [
    "model" => $model,
    "messages" => [
        ["role" => "system", "content" => "You are a database design expert. Output SQL code only, with comments."],
        ["role" => "user",   "content" => $prompt]
    ],
    "temperature" => 0.2,
    "max_tokens"  => 8000
];

$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        "Content-Type: application/json",
        "Authorization: Bearer " . $api_key3
    ],
    CURLOPT_POSTFIELDS     => json_encode($data),
    CURLOPT_TIMEOUT        => 120
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($curl);
curl_close($curl);

if ($curlErr) {
    die("CURL ERROR: " . htmlspecialchars($curlErr));
}

if ($httpCode !== 200) {
    echo "<h3>Groq API Hatası (HTTP $httpCode)</h3>";
    echo "<pre>" . htmlspecialchars($response) . "</pre>";
    exit;
}

/* -------------------------------
   STEP 6: Extract AI output
-------------------------------- */
$result = json_decode($response, true);

if (!isset($result["choices"][0]["message"]["content"])) {
    echo "<h3>Beklenmeyen cevap formatı</h3>";
    echo "<pre>" . htmlspecialchars(print_r($result, true)) . "</pre>";
    exit;
}

$finishReason = $result["choices"][0]["finish_reason"] ?? "unknown";
if ($finishReason === "length") {
    die("⚠️ Cevap max_tokens limitine takıldı. max_tokens değerini artır.");
}

$outputText = trim($result["choices"][0]["message"]["content"]);

if ($outputText === "") {
    die("AI OUTPUT EMPTY");
}

/* -------------------------------
   STEP 7: Save & redirect
-------------------------------- */
$_SESSION["sql_generation_result"] = $outputText;
header("Location: sql_generation_view.php?project_id=$project_id");
exit;