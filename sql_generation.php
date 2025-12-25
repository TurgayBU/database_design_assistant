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
   STEP 5: Call OpenAI API
-------------------------------- */
$data = [
    "model" => "gpt-4o-mini",
    "input" => [
        [
            "role" => "user",
            "content" => [
                ["type"=>"input_text","text"=>$prompt]
            ]
        ]
    ]
];

$curl = curl_init("https://api.openai.com/v1/responses");
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        $api_key3// from config.php
    ],
    CURLOPT_POSTFIELDS => json_encode($data)
]);

$response = curl_exec($curl);
if ($response === false) die("CURL ERROR: " . curl_error($curl));
curl_close($curl);

/* -------------------------------
   STEP 6: Extract AI output
-------------------------------- */
$result = json_decode($response, true);
$outputText = "";
if(!empty($result["output"])) {
    foreach ($result["output"] as $item) {
        foreach ($item["content"] as $block) {
            if ($block["type"] === "output_text") {
                $outputText .= $block["text"];
            }
        }
    }
}

$outputText = trim($outputText);
if ($outputText === "") die("AI OUTPUT EMPTY");

/* -------------------------------
   STEP 7: Save & redirect
-------------------------------- */
$_SESSION["sql_generation_result"] = $outputText;
header("Location: sql_generation_view.php?project_id=$project_id");
exit;
