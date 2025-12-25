<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("project_id missing");
}

$project_id = (int)$_GET['project_id'];

$res = $connection->query("
    SELECT *
    FROM final_erac
    WHERE project_id = $project_id
    ORDER BY component_type, entity_name, component_name
");

if (!$res) {
    die("SQL error: " . $connection->error);
}

$data = $res->fetch_all(MYSQLI_ASSOC);

/* Gruplama */
$entities = [];
$attributes = [];
$relationships = [];
$constraints = [];

foreach ($data as $row) {
    switch ($row['component_type']) {
        case 'ENTITY':
            $entities[] = $row;
            break;
        case 'ATTRIBUTE':
            $attributes[$row['entity_name']][] = $row;
            break;
        case 'RELATIONSHIP':
            $relationships[] = $row;
            break;
        case 'CONSTRAINT':
            $constraints[] = $row;
            break;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Final ERAC</title>

<style>
body { font-family: Arial, sans-serif; margin: 40px; }
.entity-box {
    border: 2px solid #000;
    padding: 10px;
    margin-bottom: 20px;
    width: 420px;
}
.entity-title {
    font-weight: bold;
    font-size: 18px;
}
.attr { margin-left: 15px; }
.pk { font-weight: bold; }
.fk { color: #555; }
.rel-box {
    border: 1px dashed #666;
    padding: 10px;
    margin-top: 10px;
}
</style>
</head>

<body>

<h1>Final ERAC (User Confirmed)</h1>

<!-- ================= ENTITIES ================= -->

<h2>Entities</h2>

<?php foreach ($entities as $e): ?>
<div class="entity-box">
    <div class="entity-title"><?= $e['component_name'] ?></div>

    <?php if (!empty($attributes[$e['component_name']])): ?>
        <?php foreach ($attributes[$e['component_name']] as $a): ?>
            <div class="attr">
                <?= $a['component_name'] ?> :
                <?= $a['data_type'] ?>
                <?php if ($a['is_pk']): ?><span class="pk"> PK</span><?php endif; ?>
                <?php if ($a['is_fk']): ?><span class="fk"> FK</span><?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<!-- ================= RELATIONSHIPS ================= -->

<h2>Relationships</h2>

<?php foreach ($relationships as $r): ?>
<div class="rel-box">
    <strong><?= $r['component_name'] ?></strong><br>
    <small><?= $r['cardinality'] ?></small><br>
    <small><?= $r['description'] ?></small>
</div>
<?php endforeach; ?>

<!-- ================= CONSTRAINTS ================= -->

<?php if (!empty($constraints)): ?>
<h2>Constraints</h2>
<?php foreach ($constraints as $c): ?>
<div class="rel-box">
    <strong><?= $c['component_name'] ?></strong><br>
    <small><?= $c['description'] ?></small>
</div>
<?php endforeach; ?>
<?php endif; ?>
<form method="get" action="er_diagram.php">
    <input type="hidden" name="project_id" value="<?= htmlspecialchars($project_id) ?>">
    <button type="submit">ER Diagramına Git</button>
</form>

</body>
</html>
