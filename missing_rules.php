<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("ERROR: project_id missing");
}

$project_id = (int)$_GET['project_id'];

/* ---------------- LOAD DATA ---------------- */

function fetchAll($conn, $sql) {
    $res = $conn->query($sql);
    if (!$res) {
        die("SQL ERROR: " . $conn->error);
    }
    return $res->fetch_all(MYSQLI_ASSOC);
}

$current_rules = fetchAll($connection,
    "SELECT input_rules, generated_tables FROM generations WHERE id=$project_id"
);

$entities = fetchAll($connection,
    "SELECT name, description FROM entities WHERE project_id=$project_id"
);

$relations = fetchAll($connection,
    "SELECT name, description FROM relationships WHERE project_id=$project_id"
);

$attributes = fetchAll($connection,
    "SELECT entity_name, name, data_type, is_pk, is_fk FROM attributes WHERE project_id=$project_id"
);

$constraints = fetchAll($connection,
    "SELECT rule_reference, description FROM constraints WHERE project_id=$project_id"
);

/* ---------------- PROMPT ---------------- */

$prompt = "
You are a database design assistant.

Given the existing business rules and ER model (entities, relationships, attributes, constraints),
your task is to:

1. Identify NEW business rules that are IMPLIED but NOT EXPLICITLY DEFINED.
2. For EACH new business rule:
   - Write the business rule statement
   - Identify its ERAC components

Return ONLY valid JSON in the following format:

{
  \"new_business_rules\": [
    {
      \"rule_text\": \"\",
      \"erac\": {
        \"entity\": \"\",
        \"relationship\": {
          \"name\": \"\",
          \"cardinality\": \"\",
          \"description\": \"\"
        },
        \"attribute\": {
          \"entity\": \"\",
          \"name\": \"\",
          \"data_type\": \"\",
          \"is_pk\": false,
          \"is_fk\": true
        },
        \"constraint\": {
          \"type\": \"FOREIGN_KEY | CHECK | UNIQUE\",
          \"description\": \"\"
        }
      }
    }
  ]
}

Do NOT include implementation SQL.
Do NOT include explanations outside JSON.

Existing Business Rules:
" . json_encode($current_rules, JSON_PRETTY_PRINT) . "

Entities:
" . json_encode($entities, JSON_PRETTY_PRINT) . "

Relationships:
" . json_encode($relations, JSON_PRETTY_PRINT) . "

Attributes:
" . json_encode($attributes, JSON_PRETTY_PRINT) . "

Constraints:
" . json_encode($constraints, JSON_PRETTY_PRINT) . "
";

/* ---------------- CHATGPT CALL ---------------- */

$data = [
    "model" => "gpt-4o-mini",
    "messages" => [
        ["role" => "user", "content" => $prompt]
    ]
];

$curl = curl_init("https://api.openai.com/v1/chat/completions");
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        $api_key3
    ],
    CURLOPT_POSTFIELDS => json_encode($data)
]);

$response = curl_exec($curl);

if ($response === false) {
    die("CURL ERROR: " . curl_error($curl));
}

$http = curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

/* ===== DECODE ONCE ===== */
$decoded = json_decode($response, true);

if (!isset($decoded["choices"][0]["message"]["content"])) {
    echo "<pre>";
    print_r($decoded);
    exit;
}

$content = $decoded["choices"][0]["message"]["content"];

/* ---- REMOVE ```json fences if present ---- */
$content = trim($content);
$content = preg_replace('/^```json/i', '', $content);
$content = preg_replace('/```$/', '', $content);
$content = trim($content);

/* ---- DECODE JSON ---- */
$aiJson = json_decode($content, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo "<pre>JSON ERROR: " . json_last_error_msg() . "</pre>";
    echo "<pre>RAW CONTENT:\n" . htmlspecialchars($content) . "</pre>";
    exit;
}

/* ---- NORMALIZE FORMAT ---- */
if (isset($aiJson["new_business_rules"])) {
    $rules = $aiJson["new_business_rules"];
} elseif (is_array($aiJson)) {
    // model returned array directly
    $rules = $aiJson;
} else {
    echo "<pre>UNEXPECTED JSON STRUCTURE</pre>";
    print_r($aiJson);
    exit;
}

/* ---------------- INSERT BUSINESS RULES ---------------- */

$insertRule = $connection->prepare("
    INSERT INTO derived_business_rules
    (project_id, rule_text, source)
    VALUES (?, ?, 'AI')
");

$insertErac = $connection->prepare("
    INSERT INTO derived_erac
    (project_id, derived_rule_id,
     component_type, component_name,
     description, related_entity, extra_info)
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

foreach ($rules as $rule) {

    /* ---------- INSERT BUSINESS RULE ---------- */
    $ruleText = $rule["rule_text"];

    $insertRule->bind_param(
        "is",
        $project_id,
        $ruleText
    );
    $insertRule->execute();

    $derivedRuleId = $insertRule->insert_id;

    /* ---------- ENTITY ---------- */
    if (!empty($rule["erac"]["entity"])) {
        $type = "ENTITY";
        $componentName = $rule["erac"]["entity"];
        $description = $ruleText;
        $relatedEntity = null;
        $extraInfo = null;

        $insertErac->bind_param(
            "iisssss",
            $project_id,
            $derivedRuleId,
            $type,
            $componentName,
            $description,
            $relatedEntity,
            $extraInfo
        );

        $insertErac->execute();
    }

    /* ---------- RELATIONSHIP ---------- */
    if (!empty($rule["erac"]["relationship"]["name"])) {
        $type = "RELATIONSHIP";
        $componentName = $rule["erac"]["relationship"]["name"];
        $description = $rule["erac"]["relationship"]["description"];
        $relatedEntity = null;
        $extraInfo = json_encode([
            "cardinality" => $rule["erac"]["relationship"]["cardinality"]
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id,
            $derivedRuleId,
            $type,
            $componentName,
            $description,
            $relatedEntity,
            $extraInfo
        );

        $insertErac->execute();
    }

    /* ---------- ATTRIBUTE ---------- */
    if (!empty($rule["erac"]["attribute"]["name"])) {
        $type = "ATTRIBUTE";
        $componentName = $rule["erac"]["attribute"]["name"];
        $description = $ruleText;
        $relatedEntity = $rule["erac"]["attribute"]["entity"];
        $extraInfo = json_encode([
            "data_type" => $rule["erac"]["attribute"]["data_type"],
            "is_pk" => $rule["erac"]["attribute"]["is_pk"],
            "is_fk" => $rule["erac"]["attribute"]["is_fk"]
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id,
            $derivedRuleId,
            $type,
            $componentName,
            $description,
            $relatedEntity,
            $extraInfo
        );

        $insertErac->execute();
    }

    /* ---------- CONSTRAINT ---------- */
    if (!empty($rule["erac"]["constraint"]["type"])) {
        $type = "CONSTRAINT";
        $componentName = $rule["erac"]["constraint"]["type"];
        $description = $rule["erac"]["constraint"]["description"];
        $relatedEntity = null;
        $extraInfo = json_encode([
            "constraint_type" => $rule["erac"]["constraint"]["type"]
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id,
            $derivedRuleId,
            $type,
            $componentName,
            $description,
            $relatedEntity,
            $extraInfo
        );

        $insertErac->execute();
    }
}
$derived_erac=fetchAll($connection,
    "SELECT * FROM derived_erac WHERE project_id=$project_id"
);
/* ---------------- OUTPUT ---------------- */
echo "<html><head><title>Generated Business Rules & ERAC</title><style>
    body { font-family: 'Arial', sans-serif; background-color: #f0f0f0; margin: 0; padding: 0; color: #333; }
    .container { width: 85%; margin: 20px auto; background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0px 0px 15px rgba(0, 0, 0, 0.1); }
    h1 { text-align: center; color: #0056b3; font-size: 2em; margin-bottom: 20px; }
    .rule { margin-bottom: 30px; padding: 20px; background-color: #e9f7f7; border-left: 5px solid #007bff; border-radius: 5px; }
    .rule h3 { color: #007bff; font-size: 1.4em; margin-bottom: 10px; }
    .rule p { font-size: 1em; line-height: 1.6; margin: 8px 0; }
    .key { font-weight: bold; color: #333; }
    .erac { margin-top: 10px; background-color: #f9f9f9; padding: 15px; border-radius: 5px; }
    .erac pre { background-color: #fff; border: 1px solid #ddd; padding: 10px; border-radius: 5px; overflow-x: auto; }
    .erac p { margin: 5px 0; color: #555; }
    .erac .key { color: #007bff; }
    .erac .cardinality { font-style: italic; color: #888; }
    .derived-erac { background-color: #f1f1f1; padding: 20px; border-radius: 5px; margin-top: 30px; }
    .derived-erac h2 { color: #5A5A5A; font-size: 1.6em; margin-bottom: 20px; }
    .derived-erac .entry { background-color: #fff; padding: 15px; margin-bottom: 10px; border-left: 5px solid #28a745; }
    .derived-erac .entry h4 { color: #28a745; font-size: 1.3em; margin-bottom: 10px; }
    .derived-erac .entry p { margin: 5px 0; color: #444; }
</style></head><body>";

echo "<div class='container'>";
echo "<h1>Generated Business Rules</h1>";

// Loop through and display each business rule
foreach ($rules as $rule) {
    echo "<div class='rule'>";
    echo "<h3>Business Rule:</h3>";
    echo "<p><span class='key'>Rule Text:</span> " . htmlspecialchars($rule["rule_text"]) . "</p>";

    // ERAC components display
    if (!empty($rule["erac"])) {
        echo "<div class='erac'>";

        // Entity
        if (!empty($rule["erac"]["entity"])) {
            echo "<p><span class='key'>Entity:</span> " . htmlspecialchars($rule["erac"]["entity"]) . "</p>";
        }

        // Relationship
        if (!empty($rule["erac"]["relationship"]["name"])) {
            echo "<p><span class='key'>Relationship Name:</span> " . htmlspecialchars($rule["erac"]["relationship"]["name"]) . "</p>";
            echo "<p><span class='key'>Description:</span> " . htmlspecialchars($rule["erac"]["relationship"]["description"]) . "</p>";
            echo "<p><span class='key cardinality'>Cardinality:</span> " . htmlspecialchars($rule["erac"]["relationship"]["cardinality"]) . "</p>";
        }

        // Attribute
        if (!empty($rule["erac"]["attribute"]["name"])) {
            echo "<p><span class='key'>Attribute Name:</span> " . htmlspecialchars($rule["erac"]["attribute"]["name"]) . "</p>";
            echo "<p><span class='key'>Entity:</span> " . htmlspecialchars($rule["erac"]["attribute"]["entity"]) . "</p>";
            echo "<p><span class='key'>Data Type:</span> " . htmlspecialchars($rule["erac"]["attribute"]["data_type"]) . "</p>";
            echo "<p><span class='key'>Is Primary Key:</span> " . ($rule["erac"]["attribute"]["is_pk"] ? "Yes" : "No") . "</p>";
            echo "<p><span class='key'>Is Foreign Key:</span> " . ($rule["erac"]["attribute"]["is_fk"] ? "Yes" : "No") . "</p>";
        }

        // Constraint
        if (!empty($rule["erac"]["constraint"]["type"])) {
            echo "<p><span class='key'>Constraint Type:</span> " . htmlspecialchars($rule["erac"]["constraint"]["type"]) . "</p>";
            echo "<p><span class='key'>Description:</span> " . htmlspecialchars($rule["erac"]["constraint"]["description"]) . "</p>";
        }

        echo "</div>"; // end of ERAC
    }

    echo "</div>"; // end of rule
}

// New section for derived ERAC
echo "<div class='derived-erac'>";
echo "<h2>Derived ERAC Data</h2>";

// Loop through and display the derived ERAC data
foreach ($derived_erac as $entry) {
    echo "<div class='entry'>";
    echo "<h4>Component: " . htmlspecialchars($entry['component_name']) . "</h4>";
    echo "<p><span class='key'>Type:</span> " . htmlspecialchars($entry['component_type']) . "</p>";
    echo "<p><span class='key'>Description:</span> " . htmlspecialchars($entry['description']) . "</p>";

    // If extra_info is available, display it as JSON
    if (!empty($entry['extra_info'])) {
        echo "<p><span class='key'>Extra Info:</span></p><pre>" . htmlspecialchars($entry['extra_info']) . "</pre>";
    }

    echo "</div>"; // end of entry
}

echo "</div>"; // end of derived_erac section

echo "</div>"; // end of container
echo "</body></html>";
?>
<a class="next-button" href="normalization.php?project_id=<?php echo $project_id; ?>">
    Next: Normalization Phase
</a>