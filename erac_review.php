<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("project_id missing");
}

$project_id = (int)$_GET['project_id'];

function fetchAll($conn, $sql) {
    $res = $conn->query($sql);
    if (!$res) {
        die("SQL ERROR: " . $conn->error);
    }
    return $res->fetch_all(MYSQLI_ASSOC);
}

/* ---------------- BASE ERAC ---------------- */

$baseEntities = fetchAll($connection, "
    SELECT name AS component_name, description
    FROM entities
    WHERE project_id = $project_id
");

$baseAttributes = fetchAll($connection, "
    SELECT entity_name, name AS component_name, data_type, is_pk, is_fk
    FROM attributes
    WHERE project_id = $project_id
");

$baseRelationships = fetchAll($connection, "
    SELECT name AS component_name, description, cardinality
    FROM relationships
    WHERE project_id = $project_id
");

/* ---------------- DERIVED ERAC ---------------- */

$derivedERAC = fetchAll($connection, "
    SELECT component_type, component_name, description, related_entity, extra_info
    FROM derived_erac
    WHERE project_id = $project_id
");

// Create an array to store already selected component names (base ERAC components)
$baseEntityNames = array_map(function($e) { return $e['component_name']; }, $baseEntities);
$baseAttributeNames = array_map(function($a) { return $a['entity_name'] . '.' . $a['component_name']; }, $baseAttributes);
$baseRelationshipNames = array_map(function($r) { return $r['component_name']; }, $baseRelationships);

?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>ERAC Review</title>

<style>
body { font-family: Arial, sans-serif; margin: 30px; }
h2 { margin-top: 40px; }
.box { border: 1px solid #ccc; padding: 10px; margin-bottom: 10px; }
.derived { background: #f9f9f9; }
small { color: #666; }
</style>
</head>

<body>

<h1>Stage 5.5 — ERAC Review & Selection</h1>

<form method="post" action="erac_finalize.php">

<input type="hidden" name="project_id" value="<?= $project_id ?>">

<!-- ================= ENTITIES ================= -->

<h2>Entities</h2>

<?php foreach ($baseEntities as $e): ?>
<div class="box">
<label>
<input type="checkbox" name="selected[]" value="ENTITY|<?= $e['component_name'] ?>" checked>
<strong><?= $e['component_name'] ?></strong>
</label>
</div>
<?php endforeach; ?>

<?php foreach ($derivedERAC as $d):
if ($d['component_type'] !== 'ENTITY') continue;
// Skip if the component already exists in base entities, but show the derived one
if (in_array($d['component_name'], $baseEntityNames)): ?>
<div class="box derived">
<label>
<input type="checkbox" name="selected[]" value="ENTITY|<?= $d['component_name'] ?>">
<strong><?= $d['component_name'] ?> (Derived)</strong>
</label>
<br>
<small><?= $d['description'] ?></small>
</div>
<?php endif;
endforeach; ?>

<!-- ================= ATTRIBUTES ================= -->

<h2>Attributes</h2>

<?php foreach ($baseAttributes as $a): ?>
<div class="box">
<label>
<input type="checkbox" name="selected[]" 
value="ATTRIBUTE|<?= $a['entity_name'] ?>|<?= $a['component_name'] ?>" checked>
<strong><?= $a['entity_name'] ?>.<?= $a['component_name'] ?></strong>
</label>
<br>
<small>
<?= $a['data_type'] ?>
<?= $a['is_pk'] ? ' PK' : '' ?>
<?= $a['is_fk'] ? ' FK' : '' ?>
</small>
</div>
<?php endforeach; ?>

<?php foreach ($derivedERAC as $d):
if ($d['component_type'] !== 'ATTRIBUTE') continue;

$extra = json_decode($d['extra_info'], true);
// Skip if the component already exists in base attributes, but show the derived one
if (in_array($d['related_entity'] . '.' . $d['component_name'], $baseAttributeNames)): ?>
<div class="box derived">
<label>
<input type="checkbox" name="selected[]" 
value="ATTRIBUTE|<?= $d['related_entity'] ?>|<?= $d['component_name'] ?>">
<strong><?= $d['related_entity'] ?>.<?= $d['component_name'] ?> (Derived)</strong>
</label>
<br>
<small>
<?= $extra['data_type'] ?? '' ?>
<?= !empty($extra['is_pk']) ? ' PK' : '' ?>
<?= !empty($extra['is_fk']) ? ' FK' : '' ?>
</small>
</div>
<?php endif;
endforeach; ?>

<!-- ================= RELATIONSHIPS ================= -->

<h2>Relationships</h2>

<?php foreach ($baseRelationships as $r): ?>
<div class="box">
<label>
<input type="checkbox" name="selected[]" value="RELATIONSHIP|<?= $r['component_name'] ?>" checked>
<strong><?= $r['component_name'] ?></strong>
</label>
<br>
<small><?= $r['cardinality'] ?></small>
</div>
<?php endforeach; ?>

<?php foreach ($derivedERAC as $d):
if ($d['component_type'] !== 'RELATIONSHIP') continue;

$extra = json_decode($d['extra_info'], true);
// Skip if the component already exists in base relationships, but show the derived one
if (in_array($d['component_name'], $baseRelationshipNames)): ?>
<div class="box derived">
<label>
<input type="checkbox" name="selected[]" value="RELATIONSHIP|<?= $d['component_name'] ?>">
<strong><?= $d['component_name'] ?> (Derived)</strong>
</label>
<br>
<small><?= $extra['cardinality'] ?? '' ?></small>
</div>
<?php endif;
endforeach; ?>

<br><br>
<button type="submit">Confirm Selected ERAC Components</button>

</form>

</body>
</html>
