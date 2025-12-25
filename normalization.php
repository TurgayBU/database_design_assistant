<?php
ob_start();

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include "config.php";

// Check project_id
if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("STEP 1 FAIL: project_id missing");
}
$project_id = (int)$_GET['project_id'];

// Helper function
function fetchAll($conn, $sql) {
    $res = $conn->query($sql);
    if (!$res) {
        die("SQL ERROR: " . $conn->error . " | QUERY: $sql");
    }
    return $res->fetch_all(MYSQLI_ASSOC);
}

// Fetch data
$attributes = fetchAll($connection, "SELECT entity_name, name, data_type, is_pk, is_fk FROM attributes WHERE project_id=$project_id");

$entities = fetchAll($connection, "SELECT name FROM entities WHERE project_id=$project_id");

$derived_erac = fetchAll($connection, "SELECT component_type, component_name, description, related_entity FROM derived_erac WHERE project_id=$project_id");

// Prepare prompt
$prompt = "
You are a DATABASE NORMALIZATION EXPLANATION ENGINE.

Your task is to EXPLAIN how the GIVEN ER-based schema
could have evolved from a BADLY DESIGNED 0NF table.

THIS IS NOT A DESIGN TASK.
THIS IS A STEP-BY-STEP TRANSFORMATION OF THE SAME DATA.

=====================================================
ABSOLUTE, NON-NEGOTIABLE RULES
=====================================================

SHOW, DO NOT DESCRIBE.
Structural problems MUST be VISIBLE in the DATA.

-----------------------------------------------------
DATA & STRUCTURE ENFORCEMENT
-----------------------------------------------------

1) You are STRICTLY FORBIDDEN from inventing new entities, tables, or attributes.
2) ALL attributes used in ALL normal forms MUST come ONLY from the Final 3NF schema below.
3) You MUST NOT rename attributes.
4) You MUST NOT change attribute meanings.
5) You MUST NOT introduce unrelated domains (e.g., social media, blogs, users/posts/tags unless they exist in the schema).

-----------------------------------------------------
0NF RULES (MANDATORY)
-----------------------------------------------------

6) 0NF MUST consist of EXACTLY ONE TABLE.
7) 0NF MUST include CLEARLY BROKEN DATA:
   - repeating groups or multi-valued attributes
   - INSIDE THE SAME CELL (e.g., \"10,11\", \"A|B\", \"1;2\")
8) 0NF MUST include ONLY 2–3 sample rows.
9) INSERT, UPDATE, and DELETE anomalies MUST be briefly explained.
10) Simply DESCRIBING repeating groups is INVALID — they MUST be SHOWN in sample_rows.
Extra-) All the attributes should be on this table.

-----------------------------------------------------
1NF RULES (MANDATORY)
-----------------------------------------------------

11) 1NF MUST remove repeating groups by expanding rows.
12) ALL cells MUST contain atomic values.
13) The SAME DATA from 0NF MUST be preserved (lossless).
14) You MUST explicitly STATE the COMPOSITE PRIMARY KEY used in 1NF.
15) 0NF and 1NF tables MUST NOT look identical.
    If they do, the answer is INVALID.

-----------------------------------------------------
2NF RULES (MANDATORY)
-----------------------------------------------------

16) 2NF MUST remove PARTIAL DEPENDENCIES.
17) Partial dependencies MUST be explained USING the composite key defined in 1NF.
18) Every table decomposition MUST be traceable back to the 1NF table.

-----------------------------------------------------
3NF RULES (MANDATORY)
-----------------------------------------------------

19) 3NF MUST remove TRANSITIVE DEPENDENCIES.
20) 3NF MUST MATCH THE FINAL ER-BASED SCHEMA EXACTLY.
21) NO extra tables, NO missing tables, NO extra attributes.

-----------------------------------------------------
SAMPLE DATA RULE (CRITICAL)
-----------------------------------------------------

22) EVERY table in EVERY normal form MUST include \"sample_rows\".
23) Answers missing sample_rows are INVALID.
24) 0NF sample_rows MUST VISIBLY contain non-atomic values.

=====================================================
OUTPUT FORMAT (STRICT)
=====================================================

Return ONLY VALID JSON in EXACTLY this structure:

{
  \"normalization\": [
    {
      \"normal_form\": \"0NF\",
      \"tables\": [
        {
          \"table_name\": \"UNNORMALIZED_DATA\",
          \"attributes\": [],
          \"sample_rows\": [],
          \"explanation\": \"\"
        }
      ]
    },
    {
      \"normal_form\": \"1NF\",
      \"tables\": [
        {
          \"table_name\": \"\",
          \"attributes\": [],
          \"primary_key\": \"\",
          \"sample_rows\": [],
          \"explanation\": \"\"
        }
      ]
    },
    {
      \"normal_form\": \"2NF\",
      \"tables\": []
    },
    {
      \"normal_form\": \"3NF\",
      \"tables\": []
    }
  ]
}

=====================================================
FINAL ER-BASED SCHEMA (TARGET 3NF)
=====================================================

Attributes:
" . json_encode($attributes, JSON_PRETTY_PRINT) . "

Entities:
" . json_encode($entities, JSON_PRETTY_PRINT) . "

Derived ERAC:
" . json_encode($derived_erac, JSON_PRETTY_PRINT) . "
";

// Prepare cURL for OpenAI API call
$data = [
    "model" => "gpt-4o-mini",  // Correct model
    "messages" => [
        ["role" => "user", "content" => $prompt]
    ]
];

$curl = curl_init("https://api.openai.com/v1/chat/completions");  // Correct API endpoint
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        $api_key3
      ],
    CURLOPT_POSTFIELDS => json_encode($data)
]);

// Execute cURL request
// Execute cURL request
$response = curl_exec($curl);

if ($response === false) {
    die("CURL ERROR: " . curl_error($curl));
}

curl_close($curl);

// Print raw API response to debug
echo "<pre>API Response: " . htmlspecialchars($response) . "</pre>";

// Decode the response JSON
// Decode the API response
$decoded = json_decode($response, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    die("<pre>STEP 8 FAIL: JSON ERROR: " . json_last_error_msg() . "\nRAW CONTENT:\n" . htmlspecialchars($response) . "</pre>");
}

// Check if choices are available and extract the content
if (isset($decoded['choices'][0]['message']['content'])) {
    $content = $decoded['choices'][0]['message']['content'];
} else {
    die("<pre>STEP 7 FAIL: Unexpected API response structure</pre>");
}

// Strip the ```json fences and decode again
$content = trim(preg_replace('/^```json\s*/i', '', $content));
$content = preg_replace('/^```/', '', $content);
$content = preg_replace('/```$/', '', $content);
$aiJson = json_decode($content, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    die("<pre>STEP 8 FAIL: JSON ERROR: " . json_last_error_msg() . "</pre>");
}

// Save and redirect
$_SESSION["normalization_result"] = $aiJson;
header("Location: normalization_view.php?project_id=$project_id");
exit;
