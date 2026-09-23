<?php
include "config.php";
$project_id=$_GET['project_id'] ?? 0;
$stmt =$connection->prepare(
    "SELECT generated_tables FROM generations WHERE id= ?"
);
$stmt->bind_param("i",$project_id);
$stmt->execute();
$stmt->bind_result($rules_text);
$stmt->fetch();
$stmt->close();
$prompt = "
You are a database modeling assistant.

From the following business rules, extract ER components.

Return ONLY valid JSON in the exact format below.
Do NOT add explanations or text outside JSON.

Rules:
- Every attribute MUST belong to exactly one entity.
- Create more than 2 attributes for the entities.
- The \"entity\" field MUST NOT be empty.
- Use the exact entity name from the entities list.

JSON Format:

{
  \"entities\": [
    { \"name\": \"\", \"description\": \"\" }
  ],
  \"relationships\": [
    { \"name\": \"\", \"description\": \"\", \"cardinality\": \"1:N\" }
  ],
  \"attributes\": [
    {
      \"entity_name\": \"EntityName\",
      \"name\": \"\",
      \"data_type\": \"\",
      \"is_pk\": true,
      \"is_fk\": false
    }
  ],
  \"constraints\": [
    {
      \"br_code\": \"BR-01\",
      \"description\": \"\",
      \"type\": \"CHECK\"
    }
  ]
}

Business Rules:
$rules_text
";
//This prompt made for the our database format
$url   = "https://api.groq.com/openai/v1/chat/completions";
$model = "openai/gpt-oss-120b";

$data = [
    "model" => $model,
    "messages" => [
        ["role" => "system", "content" => "You are a database modeling assistant. Return ONLY valid JSON."],
        ["role" => "user",   "content" => $prompt]
    ],
    "temperature" => 0.2,
    "response_format" => ["type" => "json_object"]
];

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
    CURLOPT_TIMEOUT        => 90
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($curl);
curl_close($curl);

if ($curlErr) {
    die("cURL hatası: " . htmlspecialchars($curlErr));
}

if ($httpCode !== 200) {
    echo "<h3>Groq API Hatası (HTTP $httpCode)</h3>";
    echo "<pre>" . htmlspecialchars($response) . "</pre>";
    exit;
}

$result = json_decode($response, true);
$transformedtext = $result["choices"][0]["message"]["content"];
$clean_json=extract_json($transformedtext);
$erac=json_decode($clean_json,true);
if ($erac === null) {
    echo "<pre>RAW RESPONSE:\n";
    echo htmlspecialchars($transformedtext);
    echo "</pre>";
    die("JSON decode failed");
}

foreach($erac['entities'] as $varlik){
    $stmt= $connection->prepare(
        "INSERT INTO entities(project_id,name,description)
        VALUES (?,?,?)"
    );
    $stmt->bind_param(
        "iss",
        $project_id,
        $varlik['name'],
        $varlik['description']
    );
    $stmt->execute();
}
foreach($erac['relationships'] as $iliski){
    $stmt=$connection->prepare(
        "INSERT INTO relationships(project_id,name,description,cardinality)
        VALUES (?,?,?,?)"
    );
    $stmt->bind_param(
        "isss",
        $project_id,
        $iliski['name'],
        $iliski['description'],
        $iliski['cardinality']
    );
    $stmt->execute();
}
foreach($erac['attributes'] as $ozellik){
    $stmt=$connection->prepare(
        "INSERT INTO attributes(name,project_id,entity_name,data_type,is_pk,is_fk)
        VALUES (?,?,?,?,?,?)"
    );
    $is_pk =$ozellik['is_pk'] ? 1:0;
    $is_fk= $ozellik['is_fk']? 1:0;
    $stmt->bind_param(
        "sissii",
        $ozellik['name'],
        $project_id,
        $ozellik['entity_name'],
        $ozellik['data_type'],
        $is_pk,
        $is_fk
    );
    $stmt->execute();
}
foreach($erac['constraints'] as $kisitlama){
    $stmt=$connection->prepare(
        "INSERT INTO constraints(project_id,rule_reference,description,constraint_type)
        VALUES (?,?,?,?)"
    );
    $stmt->bind_param(
        "isss",
        $project_id,
        $kisitlama['br_code'],
        $kisitlama['description'],
        $kisitlama['type']
    );
    $stmt->execute();

}
function extract_json($text) {//This function erasing empty or any irrelevant thing from GPT's response with changing start and end message of the actual response with string positions
    $start = strpos($text, '{');
    $end   = strrpos($text, '}');

    if ($start === false || $end === false) {
        return null;
    }

    return substr($text, $start, $end - $start + 1);
}
header("Location: define_tables.php?project_id=$project_id");
exit;

?>