<?php
include "config.php";
if (!isset($_GET['project_id']) || !is_numeric($_GET['project_id'])) {
    die("PROJECT ID = NOT SET");
}
$project_id = (int)$_GET['project_id'];

$varliklar=[];
$result=$connection->query(
    "SELECT id,name,description
    FROM entities
    WHERE project_id=$project_id"
);
if ($result->num_rows === 0) {
    die("No entities found for project_id = $project_id");
}

while($row=$result->fetch_assoc()){
    $varliklar[]=$row;
}

$table_map = [];
$added_tables = [];

foreach ($varliklar as $varlik) {
    $table_name = strtolower($varlik['name']) . "s";

    $stmt = $connection->prepare(
        "INSERT INTO table_definitions (project_id, table_name, source_type, notes)
         VALUES (?, ?, 'ENTITY', ?)"
    );

    $stmt->bind_param("iss", $project_id, $table_name, $varlik['description']);

    if (!$stmt->execute()) {
        die($stmt->error);
    }

    $insert_id = $stmt->insert_id;
    $table_map[strtolower($varlik['name'])] = $insert_id;

    $added_tables[] = [
        'table_name' => $table_name,
        'description' => $varlik['description'],
        'table_id' => $insert_id
    ];
}

$result1=$connection->query(
    "SELECT * FROM attributes WHERE project_id=$project_id"
);
if ($result1->num_rows === 0) {
    die("No attributes found for project_id = $project_id");
}

$added_columns = [];

while ($ozellik = $result1->fetch_assoc()) {
    $entity_key = strtolower($ozellik['entity_name']);

    if (!isset($table_map[$entity_key])) {
        echo "SKIPPED {$ozellik['name']} (entity={$ozellik['entity_name']})<br>";
        continue;
    }

    $stmt = $connection->prepare(
        "INSERT INTO table_columns (table_definitions_id, column_name, data_type, is_pk, is_fk)
         VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "issii",
        $table_map[$entity_key],
        $ozellik['name'],
        $ozellik['data_type'],
        $ozellik['is_pk'],
        $ozellik['is_fk']
    );

    if (!$stmt->execute()) {
        die($stmt->error);
    }

    $added_columns[] = [
        'table_id' => $table_map[$entity_key],
        'column_name' => $ozellik['name'],
        'data_type' => $ozellik['data_type'],
        'is_pk' => $ozellik['is_pk'],
        'is_fk' => $ozellik['is_fk']
    ];
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Project Tables</title>
<style>
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background-color: #f0f2f5;
    margin: 0;
    padding: 20px;
}

h2 {
    text-align: center;
    color: #333;
    margin-bottom: 30px;
}

.table-card {
    background-color: #fff;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    padding: 20px;
    margin-bottom: 25px;
    transition: transform 0.2s;
}

.table-card:hover {
    transform: translateY(-5px);
}

.table-card h3 {
    margin-top: 0;
    color: #007BFF;
}

.table-card p {
    font-size: 14px;
    color: #555;
}

.table-card table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

.table-card table th,
.table-card table td {
    border: 1px solid #ddd;
    padding: 10px;
    text-align: left;
    font-size: 14px;
}

.table-card table th {
    background-color: #f7f9fc;
    color: #333;
}

.table-card table tr:nth-child(even) {
    background-color: #f9f9f9;
}

@media (max-width: 600px) {
    .table-card table, .table-card table th, .table-card table td {
        font-size: 12px;
    }
}
</style>
</head>
<body>

<h2>Created Tables and Columns for Project ID <?php echo $project_id; ?></h2>

<?php foreach ($added_tables as $table): ?>
    <div class="table-card">
        <h3>Table: <?php echo htmlspecialchars($table['table_name']); ?></h3>
        <p>Description: <?php echo htmlspecialchars($table['description']); ?></p>
        <table>
            <tr>
                <th>Column Name</th>
                <th>Data Type</th>
                <th>PK</th>
                <th>FK</th>
            </tr>
            <?php foreach ($added_columns as $col): 
                if ($col['table_id'] === $table['table_id']): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($col['column_name']); ?></td>
                        <td><?php echo htmlspecialchars($col['data_type']); ?></td>
                        <td><?php echo $col['is_pk'] ? 'YES' : 'NO'; ?></td>
                        <td><?php echo $col['is_fk'] ? 'YES' : 'NO'; ?></td>
                    </tr>
            <?php endif; endforeach; ?>
        </table>
    </div>
<?php endforeach; ?>
<a class="next-button" href="missing_rules.php?project_id=<?php echo $project_id; ?>">
    Next: Missing Rules
</a>
</body>
</html>
