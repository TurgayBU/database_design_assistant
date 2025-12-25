<?php
include "config.php";
$domain=$_POST['domain'] ?? '';
$primary=$_POST['primary'] ?? '';
$rule=$_POST['rule'] ?? '';
$advanced=$_POST['advanced'] ?? '';
$security=$_POST['security'] ?? '';
$reporting=$_POST['reporting'] ?? '';
$tasks=$_POST['tasks'] ?? '';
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

$url = "https://api.openai.com/v1/chat/completions";

$data = [
    "model" => "gpt-4o-mini",  
    "messages" => [
        ["role" => "user", "content" => $prompt]
    ]
];

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $url,
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        $api_key3
    ],
    CURLOPT_POSTFIELDS => json_encode($data)
]);

$response = curl_exec($curl);
curl_close($curl);
$result= json_decode($response,true);
$generatedtext=$result["choices"][0]["message"]["content"];// This style is coming from ChatGPT's answers modelling, and that's why we used this way yo got actual message
echo "<pre>";
$sql="INSERT INTO generations (input_rules,generated_tables) VALUES (?,?)";//"?" is placeholder for project and generatedtext
$stmt=$connection->prepare($sql);
$stmt->bind_param("ss",$project,$generatedtext);//"ss" means sending two string for database
$stmt->execute();
$project_id = $connection->insert_id;
header("Location: show_business_rules.php?project_id=$project_id");
exit;
?>
