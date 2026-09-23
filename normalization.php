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

// Ortak şema bilgisi (her iki istekte de kullanılacak)
$schemaBlock = "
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

/**
 * Groq API'ye istek atan ortak fonksiyon
 */
function callGroq($apiKey, $systemMsg, $userMsg) {
    $url   = "https://api.groq.com/openai/v1/chat/completions";
    $model = "openai/gpt-oss-120b";

    $data = [
        "model" => $model,
        "messages" => [
            ["role" => "system", "content" => $systemMsg],
            ["role" => "user",   "content" => $userMsg]
        ],
        "temperature" => 0.2,
        "max_tokens"  => 16000
    ];

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            "Content-Type: application/json",
            "Authorization: Bearer " . $apiKey
        ],
        CURLOPT_POSTFIELDS     => json_encode($data),
        CURLOPT_TIMEOUT        => 120
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($curl);
    curl_close($curl);

    if ($curlErr) {
        return ["error" => "CURL ERROR: " . $curlErr];
    }

    if ($httpCode !== 200) {
        return ["error" => "HTTP $httpCode: " . $response];
    }

    $decoded = json_decode($response, true);

    if (!isset($decoded['choices'][0]['message']['content'])) {
        return ["error" => "Unexpected response: " . print_r($decoded, true)];
    }

    $finishReason = $decoded['choices'][0]['finish_reason'] ?? 'unknown';
    if ($finishReason === 'length') {
        return ["error" => "Cevap max_tokens limitine takıldı."];
    }

    $content = $decoded['choices'][0]['message']['content'];

    // JSON fence temizle
    $content = trim(preg_replace('/^```json\s*/i', '', $content));
    $content = preg_replace('/^```/', '', $content);
    $content = preg_replace('/```$/', '', $content);

    // Control karakter temizle
    $content = preg_replace('/[\x00-\x1F\x7F]/', ' ', $content);

    $json = json_decode($content, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        return [
            "error" => "JSON ERROR: " . json_last_error_msg(),
            "raw"   => $content
        ];
    }

    return ["success" => $json];
}

/* ============================================================
   İSTEK 1: 0NF + 1NF
   ============================================================ */

$prompt1 = "
You MUST respond in JSON format. The output must be valid JSON only.

You are a DATABASE NORMALIZATION EXPLANATION ENGINE.

Your task: EXPLAIN how the GIVEN ER-based schema could have evolved from a BADLY DESIGNED 0NF table.

You will handle ONLY the first TWO normal forms: 0NF and 1NF.

=====================================================
RULES FOR THIS TASK
=====================================================

SHOW, DO NOT DESCRIBE.
Structural problems MUST be VISIBLE in the DATA.

1) You are STRICTLY FORBIDDEN from inventing new entities, tables, or attributes.
2) ALL attributes used MUST come ONLY from the Final 3NF schema below.
3) You MUST NOT rename attributes.
4) You MUST NOT change attribute meanings.

-----------------------------------------------------
0NF RULES (MANDATORY)
-----------------------------------------------------

5) 0NF MUST consist of EXACTLY ONE TABLE.
6) 0NF MUST include CLEARLY BROKEN DATA:
   - repeating groups or multi-valued attributes INSIDE THE SAME CELL (e.g., '10,11', 'A|B', '1;2')
7) 0NF MUST include ONLY 2 sample rows.
8) INSERT, UPDATE, and DELETE anomalies MUST be briefly explained.
9) Repeating groups MUST be SHOWN in sample_rows (not just described).
10) All attributes should be on this table.

-----------------------------------------------------
1NF RULES (MANDATORY)
-----------------------------------------------------

11) 1NF MUST remove repeating groups by expanding rows.
12) ALL cells MUST contain atomic values.
13) The SAME DATA from 0NF MUST be preserved (lossless).
14) You MUST explicitly STATE the COMPOSITE PRIMARY KEY used in 1NF.
15) 0NF and 1NF tables MUST NOT look identical.

-----------------------------------------------------
OUTPUT FORMAT (STRICT)
-----------------------------------------------------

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
    }
  ]
}

" . $schemaBlock;

$result1 = callGroq($api_key3,
    "You are a database normalization expert. Return ONLY valid JSON.",
    $prompt1
);

if (isset($result1["error"])) {
    echo "<h3>0NF/1NF İsteği Başarısız</h3>";
    echo "<pre>" . htmlspecialchars($result1["error"]) . "</pre>";
    if (isset($result1["raw"])) {
        echo "<pre>RAW:\n" . htmlspecialchars($result1["raw"]) . "</pre>";
    }
    exit;
}

sleep(65);
/* ============================================================
   İSTEK 2: 2NF + 3NF
   ============================================================ */

$prompt2 = "
You MUST respond in JSON format. The output must be valid JSON only.

You are a DATABASE NORMALIZATION EXPLANATION ENGINE.

Your task: EXPLAIN how the GIVEN ER-based schema could have evolved from a BADLY DESIGNED 0NF table.

You will handle ONLY the LAST TWO normal forms: 2NF and 3NF.

=====================================================
RULES FOR THIS TASK
=====================================================

SHOW, DO NOT DESCRIBE.

1) You are STRICTLY FORBIDDEN from inventing new entities, tables, or attributes.
2) ALL attributes used MUST come ONLY from the Final 3NF schema below.
3) You MUST NOT rename attributes.
4) You MUST NOT change attribute meanings.

-----------------------------------------------------
2NF RULES (MANDATORY)
-----------------------------------------------------

5) 2NF MUST remove PARTIAL DEPENDENCIES.
6) Partial dependencies MUST be explained USING the composite key defined in 1NF.
7) Every table decomposition MUST be traceable back to the 1NF table.
8) 2NF MUST include sample_rows for each table (2 rows is enough).

-----------------------------------------------------
3NF RULES (MANDATORY)
-----------------------------------------------------

9) 3NF MUST remove TRANSITIVE DEPENDENCIES.
10) 3NF MUST MATCH THE FINAL ER-BASED SCHEMA EXACTLY.
11) NO extra tables, NO missing tables, NO extra attributes.
12) 3NF MUST include sample_rows for each table (2 rows is enough).

-----------------------------------------------------
OUTPUT FORMAT (STRICT)
-----------------------------------------------------

Return ONLY VALID JSON in EXACTLY this structure:

{
  \"normalization\": [
    {
      \"normal_form\": \"2NF\",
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
      \"normal_form\": \"3NF\",
      \"tables\": [
        {
          \"table_name\": \"\",
          \"attributes\": [],
          \"primary_key\": \"\",
          \"sample_rows\": [],
          \"explanation\": \"\"
        }
      ]
    }
  ]
}

" . $schemaBlock;

$result2 = callGroq($api_key3,
    "You are a database normalization expert. Return ONLY valid JSON.",
    $prompt2
);

if (isset($result2["error"])) {
    echo "<h3>2NF/3NF İsteği Başarısız</h3>";
    echo "<pre>" . htmlspecialchars($result2["error"]) . "</pre>";
    if (isset($result2["raw"])) {
        echo "<pre>RAW:\n" . htmlspecialchars($result2["raw"]) . "</pre>";
    }
    exit;
}

/* ============================================================
   SONUÇLARI BİRLEŞTİR
   ============================================================ */

$combined = [
    "normalization" => []
];

// İstek 1'den gelen 0NF ve 1NF
if (isset($result1["success"]["normalization"])) {
    foreach ($result1["success"]["normalization"] as $nf) {
        $combined["normalization"][] = $nf;
    }
}

// İstek 2'den gelen 2NF ve 3NF
if (isset($result2["success"]["normalization"])) {
    foreach ($result2["success"]["normalization"] as $nf) {
        $combined["normalization"][] = $nf;
    }
}

// Normal form sırasını düzelt (0NF → 1NF → 2NF → 3NF)
$order = ["0NF" => 1, "1NF" => 2, "2NF" => 3, "3NF" => 4];
usort($combined["normalization"], function($a, $b) use ($order) {
    $oa = $order[$a["normal_form"] ?? ""] ?? 99;
    $ob = $order[$b["normal_form"] ?? ""] ?? 99;
    return $oa - $ob;
});

// Session'a kaydet
$_SESSION["normalization_result"] = $combined;

// View'a yönlendir
header("Location: normalization_view.php?project_id=$project_id");
exit;