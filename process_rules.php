<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include "config.php";

// --- Form verileri ---
$domain    = $_POST['domain']    ?? '';
$primary   = $_POST['primary']   ?? '';
$rule      = $_POST['rule']      ?? '';
$advanced  = $_POST['advanced']  ?? '';
$security  = $_POST['security']  ?? '';
$reporting = $_POST['reporting'] ?? '';
$tasks     = $_POST['tasks']     ?? '';

$project = "
Domain: $domain
Primary Entity: $primary
Constraint/Rule: $rule
Advanced Feature: $advanced
Security/Access Control: $security
Reporting Requirement: $reporting
Common Tasks: $tasks
";

$prompt = "
You are a database design assistant.
From the following project description, extract the business rules needed for database modeling.
For each rule:
- Assign BR ID
- Specify Type (S/O/T/Y)
- Rule Statement
- ER Component (E/R/A/C)
- Implementation Tip
- Rationale
Output in table format.

Project:
$project
";

// --- Groq API ayarları ---
$url   = "https://api.groq.com/openai/v1/chat/completions";
$model = "openai/gpt-oss-120b";

$data = [
    "model" => $model,
    "messages" => [
        ["role" => "system", "content" => "You are a database design assistant."],
        ["role" => "user",   "content" => $prompt]
    ],
    "temperature" => 0.3
];

// --- cURL ---
$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL            => $url,
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        "Content-Type: application/json",
        "Authorization: Bearer " . $api_key3
    ],
    CURLOPT_POSTFIELDS     => json_encode($data),
    CURLOPT_TIMEOUT        => 60
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($curl);
curl_close($curl);


$result = json_decode($response, true);

if (!isset($result["choices"][0]["message"]["content"])) {
    die("Groq cevabı beklenen formatta değil.");
}

$generatedtext = $result["choices"][0]["message"]["content"];

$sql  = "INSERT INTO generations (input_rules, generated_tables) VALUES (?, ?)";
$stmt = $connection->prepare($sql);
$stmt->bind_param("ss", $project, $generatedtext);
$stmt->execute();
$project_id = $connection->insert_id;
$stmt->close();

header("Location: show_business_rules.php?project_id=$project_id");