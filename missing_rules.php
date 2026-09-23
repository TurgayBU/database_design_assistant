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

/* ---------------- GROQ API ---------------- */
$url   = "https://api.groq.com/openai/v1/chat/completions";
$model = "openai/gpt-oss-120b";

$data = [
    "model" => $model,
    "messages" => [
        ["role" => "system", "content" => "You are a database design assistant. Return ONLY valid JSON."],
        ["role" => "user",   "content" => $prompt]
    ],
    "temperature" => 0.2,
    "response_format" => ["type" => "json_object"]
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
    CURLOPT_TIMEOUT        => 90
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

$decoded = json_decode($response, true);

if (!isset($decoded["choices"][0]["message"]["content"])) {
    echo "<h3>Beklenmeyen cevap</h3><pre>";
    print_r($decoded);
    echo "</pre>";
    exit;
}

$content = trim($decoded["choices"][0]["message"]["content"]);
$content = preg_replace('/^```json/i', '', $content);
$content = preg_replace('/```$/', '', $content);
$content = trim($content);

$aiJson = json_decode($content, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo "<pre>JSON ERROR: " . json_last_error_msg() . "</pre>";
    echo "<pre>RAW CONTENT:\n" . htmlspecialchars($content) . "</pre>";
    exit;
}

if (isset($aiJson["new_business_rules"])) {
    $rules = $aiJson["new_business_rules"];
} elseif (is_array($aiJson)) {
    $rules = $aiJson;
} else {
    echo "<pre>UNEXPECTED JSON STRUCTURE</pre>";
    print_r($aiJson);
    exit;
}

/* ---------------- INSERT ---------------- */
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

if (!$insertRule || !$insertErac) {
    die("Prepare error: " . $connection->error);
}

foreach ($rules as $rule) {

    if (empty($rule["rule_text"])) continue;

    $ruleText = $rule["rule_text"];

    $insertRule->bind_param("is", $project_id, $ruleText);
    if (!$insertRule->execute()) {
        echo "Rule insert error: " . $insertRule->error . "<br>";
        continue;
    }

    $derivedRuleId = $insertRule->insert_id;

    /* ---------- ENTITY ---------- */
    if (!empty($rule["erac"]["entity"])) {
        $type          = "ENTITY";
        $componentName = $rule["erac"]["entity"];
        $description   = $ruleText;
        $relatedEntity = "";
        $extraInfo     = "{}";

        $insertErac->bind_param(
            "iisssss",
            $project_id, $derivedRuleId, $type,
            $componentName, $description,
            $relatedEntity, $extraInfo
        );
        $insertErac->execute();
    }

    /* ---------- RELATIONSHIP ---------- */
    if (!empty($rule["erac"]["relationship"]["name"])) {
        $type          = "RELATIONSHIP";
        $componentName = $rule["erac"]["relationship"]["name"];
        $description   = $rule["erac"]["relationship"]["description"] ?? "";
        $relatedEntity = "";
        $extraInfo     = json_encode([
            "cardinality" => $rule["erac"]["relationship"]["cardinality"] ?? "1:N"
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id, $derivedRuleId, $type,
            $componentName, $description,
            $relatedEntity, $extraInfo
        );
        $insertErac->execute();
    }

    /* ---------- ATTRIBUTE ---------- */
    if (!empty($rule["erac"]["attribute"]["name"])) {
        $type          = "ATTRIBUTE";
        $componentName = $rule["erac"]["attribute"]["name"];
        $description   = $ruleText;
        $relatedEntity = $rule["erac"]["attribute"]["entity"] ?? "";
        $extraInfo     = json_encode([
            "data_type" => $rule["erac"]["attribute"]["data_type"] ?? "VARCHAR",
            "is_pk"     => $rule["erac"]["attribute"]["is_pk"] ?? false,
            "is_fk"     => $rule["erac"]["attribute"]["is_fk"] ?? false
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id, $derivedRuleId, $type,
            $componentName, $description,
            $relatedEntity, $extraInfo
        );
        $insertErac->execute();
    }

    /* ---------- CONSTRAINT ---------- */
    if (!empty($rule["erac"]["constraint"]["type"])) {
        $type          = "CONSTRAINT";
        $componentName = $rule["erac"]["constraint"]["type"];
        $description   = $rule["erac"]["constraint"]["description"] ?? "";
        $relatedEntity = "";
        $extraInfo     = json_encode([
            "constraint_type" => $rule["erac"]["constraint"]["type"]
        ]);

        $insertErac->bind_param(
            "iisssss",
            $project_id, $derivedRuleId, $type,
            $componentName, $description,
            $relatedEntity, $extraInfo
        );
        $insertErac->execute();
    }
}

$derived_erac = fetchAll($connection,
    "SELECT * FROM derived_erac WHERE project_id=$project_id"
);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Missing Rules & Derived ERAC</title>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: 'Segoe UI', Tahoma, sans-serif;
        background: linear-gradient(135deg, #eef2f7 0%, #e3e9f2 100%);
        margin: 0; padding: 30px 20px 80px; color: #2c3e50;
    }
    .container { max-width: 1100px; margin: 0 auto; }

    .page-header { text-align: center; margin-bottom: 35px; }
    .page-header h1 { font-size: 28px; margin: 0 0 10px; color: #1f2d3d; }
    .project-badge {
        display: inline-block; background: #007BFF; color: #fff;
        padding: 4px 14px; border-radius: 20px; font-size: 14px; font-weight: 600;
    }

    .stats { display: flex; gap: 15px; justify-content: center; margin-bottom: 35px; flex-wrap: wrap; }
    .stat-card {
        background: #fff; border-radius: 12px; padding: 18px 28px;
        box-shadow: 0 3px 10px rgba(0,0,0,0.07); text-align: center; min-width: 130px;
    }
    .stat-card .number { font-size: 26px; font-weight: bold; color: #007BFF; line-height: 1; }
    .stat-card .label {
        font-size: 12px; color: #7a8b9a; text-transform: uppercase;
        letter-spacing: 0.5px; margin-top: 6px;
    }

    .rule {
        background: #fff; border-radius: 14px; padding: 22px 26px;
        margin-bottom: 20px; box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        border-left: 5px solid #007BFF;
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .rule:hover { transform: translateY(-2px); box-shadow: 0 8px 22px rgba(0,0,0,0.12); }

    .rule h3 {
        color: #007BFF; font-size: 16px; margin: 0 0 10px;
        display: flex; align-items: center; gap: 8px;
    }
    .rule h3::before { content: "📌"; font-size: 18px; }

    .rule-text { font-size: 15px; line-height: 1.6; color: #2c3e50; margin: 8px 0 16px; }

    .erac-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 12px; margin-top: 14px;
    }

    .erac-item {
        background: #f7f9fc; border-radius: 10px; padding: 12px 15px;
        border-left: 3px solid #007BFF;
    }
    .erac-item .label {
        font-size: 11px; color: #7a8b9a; text-transform: uppercase;
        letter-spacing: 0.5px; font-weight: 600; margin-bottom: 4px;
    }
    .erac-item .value { font-size: 13.5px; color: #2c3e50; font-weight: 500; }

    .component-badge {
        display: inline-block; padding: 3px 10px; border-radius: 12px;
        font-size: 11px; font-weight: 600; letter-spacing: 0.3px;
    }
    .badge-entity       { background: #d4f5dd; color: #1e7d3b; }
    .badge-relationship { background: #e2d9ff; color: #5b3cc4; }
    .badge-attribute    { background: #fff3cd; color: #8a6d1a; }
    .badge-constraint   { background: #ffd6d6; color: #b32d2d; }

    .section-title {
        font-size: 22px; color: #1f2d3d; margin: 45px 0 20px;
        padding-bottom: 10px; border-bottom: 2px solid #d6e0eb;
    }

    .empty {
        text-align: center; padding: 40px; color: #98a6b5;
        background: #fff; border-radius: 12px; box-shadow: 0 3px 10px rgba(0,0,0,0.05);
    }

    .actions { text-align: right; margin-top: 40px; }
    .next-button {
        display: inline-block;
        background: linear-gradient(135deg, #007BFF 0%, #0056b3 100%);
        color: #fff; padding: 14px 32px; border-radius: 10px;
        text-decoration: none; font-weight: 600; font-size: 15px;
        box-shadow: 0 4px 12px rgba(0,123,255,0.35);
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .next-button:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,123,255,0.45); }
</style>
</head>
<body>

<div class="container">

    <div class="page-header">
        <h1>🔍 Missing Rules &amp; Derived ERAC</h1>
        <div class="project-badge">Project ID: <?= $project_id ?></div>
    </div>

    <div class="stats">
        <div class="stat-card">
            <div class="number"><?= count($rules) ?></div>
            <div class="label">New Rules</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= count($derived_erac) ?></div>
            <div class="label">ERAC Components</div>
        </div>
    </div>

    <h2 class="section-title">📋 Newly Discovered Business Rules</h2>

    <?php if (empty($rules)): ?>
        <div class="empty">Yeni kural bulunamadı.</div>
    <?php else: ?>
        <?php foreach ($rules as $i => $rule): ?>
            <div class="rule">
                <h3>Rule #<?= $i + 1 ?></h3>
                <div class="rule-text">
                    <?= htmlspecialchars($rule["rule_text"] ?? "(no text)") ?>
                </div>

                <?php if (!empty($rule["erac"])): ?>
                    <div class="erac-grid">
                        <?php if (!empty($rule["erac"]["entity"])): ?>
                            <div class="erac-item">
                                <div class="label">Entity</div>
                                <div class="value"><?= htmlspecialchars($rule["erac"]["entity"]) ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($rule["erac"]["relationship"]["name"])): ?>
                            <div class="erac-item">
                                <div class="label">Relationship</div>
                                <div class="value">
                                    <?= htmlspecialchars($rule["erac"]["relationship"]["name"]) ?>
                                    <?php if (!empty($rule["erac"]["relationship"]["cardinality"])): ?>
                                        <br><small style="color:#7a8b9a;">Cardinality: <?= htmlspecialchars($rule["erac"]["relationship"]["cardinality"]) ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($rule["erac"]["attribute"]["name"])): ?>
                            <div class="erac-item">
                                <div class="label">Attribute</div>
                                <div class="value">
                                    <?= htmlspecialchars($rule["erac"]["attribute"]["name"]) ?>
                                    <br><small style="color:#7a8b9a;">
                                        <?= htmlspecialchars($rule["erac"]["attribute"]["entity"] ?? "") ?>
                                        · <?= htmlspecialchars($rule["erac"]["attribute"]["data_type"] ?? "") ?>
                                    </small>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($rule["erac"]["constraint"]["type"])): ?>
                            <div class="erac-item">
                                <div class="label">Constraint</div>
                                <div class="value">
                                    <?= htmlspecialchars($rule["erac"]["constraint"]["type"]) ?>
                                    <br><small style="color:#7a8b9a;">
                                        <?= htmlspecialchars($rule["erac"]["constraint"]["description"] ?? "") ?>
                                    </small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <h2 class="section-title">🗄️ Derived ERAC Components (DB)</h2>

    <?php if (empty($derived_erac)): ?>
        <div class="empty">Veritabanında ERAC kaydı bulunamadı.</div>
    <?php else: ?>
        <?php foreach ($derived_erac as $entry): ?>
            <div class="rule">
                <h3>
                    <span class="component-badge badge-<?= strtolower($entry['component_type']) ?>">
                        <?= htmlspecialchars($entry['component_type']) ?>
                    </span>
                    <?= htmlspecialchars($entry['component_name']) ?>
                </h3>
                <div class="rule-text">
                    <?= htmlspecialchars($entry['description'] ?? '') ?>
                </div>
                <?php if (!empty($entry['extra_info']) && $entry['extra_info'] !== '{}'): ?>
                    <div class="erac-item" style="margin-top: 10px;">
                        <div class="label">Extra Info</div>
                        <div class="value" style="font-family: monospace; font-size: 12px;">
                            <?= htmlspecialchars($entry['extra_info']) ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="actions">
        <a class="next-button" href="normalization.php?project_id=<?= $project_id ?>">
            Next: Normalization Phase →
        </a>
    </div>

</div>

</body>
</html>