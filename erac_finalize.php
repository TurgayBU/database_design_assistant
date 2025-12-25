<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include "config.php";

if (!isset($_POST['project_id'])) {
    die("project_id missing");
}

$project_id = (int)$_POST['project_id'];
$selected   = $_POST['selected'] ?? [];

/* ================= HELPERS ================= */

function fetchOne($conn, $sql) {
    $res = $conn->query($sql);
    return $res ? $res->fetch_assoc() : null;
}

function finalEracExists($conn, $project_id, $type, $entity, $name) {
    $stmt = $conn->prepare("
        SELECT id FROM final_erac
        WHERE project_id = ?
          AND component_type = ?
          AND entity_name <=> ?
          AND component_name = ?
    ");

    // tüm parametreler değişken olmalı
    $proj = $project_id;
    $comp_type = $type;
    $ent = $entity;
    $comp_name = $name;

    $stmt->bind_param("isss", $proj, $comp_type, $ent, $comp_name);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function splitCompositeAttribute($names, $types) {
    $n = array_map('trim', explode(',', $names));
    $t = array_map('trim', explode(',', $types));
    $out = [];

    foreach ($n as $i => $name) {
        $out[] = [
            'name' => $name,
            'type' => $t[$i] ?? 'String'
        ];
    }
    return $out;
}

/* ================= PREPARE INSERT ================= */

$insert = $connection->prepare("
INSERT INTO final_erac
(project_id, component_type, entity_name, component_name,
 data_type, is_pk, is_fk, cardinality, description, source)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

/* ================= PROCESS SELECTION ================= */

foreach ($selected as $item) {

    $parts = explode('|', $item);
    $type  = $parts[0];

    /* ---------- ENTITY ---------- */
    if ($type === 'ENTITY') {

        $name = $parts[1];

        if (finalEracExists($connection, $project_id, 'ENTITY', null, $name)) {
            continue;
        }

        $entity_name = null;
        $data_type   = null;
        $cardinality = null;
        $description = null;
        $is_pk       = 0;
        $is_fk       = 0;
        $source      = 'USER_CONFIRMED';

        $insert->bind_param(
            "issssiiiss",
            $project_id,
            $type,
            $entity_name,
            $name,
            $data_type,
            $is_pk,
            $is_fk,
            $cardinality,
            $description,
            $source
        );
        $insert->execute();
    }

    /* ---------- ATTRIBUTE ---------- */
    if ($type === 'ATTRIBUTE') {

        [$t, $entity, $attr] = $parts;

        // base attribute?
        $base = fetchOne($connection, "
            SELECT data_type, is_pk, is_fk
            FROM attributes
            WHERE project_id = $project_id
              AND entity_name = '$entity'
              AND name = '$attr'
        ");

        if ($base) {

            if (!finalEracExists($connection, $project_id, 'ATTRIBUTE', $entity, $attr)) {
                
                $data_type   = $base['data_type'];
                $is_pk       = $base['is_pk'];
                $is_fk       = $base['is_fk'];
                $cardinality = null;
                $description = null;
                $source      = 'BASE';

                $insert->bind_param(
                    "issssiiiss",
                    $project_id,
                    $type,
                    $entity,
                    $attr,
                    $data_type,
                    $is_pk,
                    $is_fk,
                    $cardinality,
                    $description,
                    $source
                );
                $insert->execute();
            }

            continue;
        }

        // derived attribute
        $derived = fetchOne($connection, "
            SELECT description, extra_info
            FROM derived_erac
            WHERE project_id = $project_id
              AND component_type = 'ATTRIBUTE'
              AND related_entity = '$entity'
              AND component_name = '$attr'
        ");

        if (!$derived) continue;

        $extra = json_decode($derived['extra_info'], true);

        // composite attribute
        if (str_contains($attr, ',')) {

            $partsAttr = splitCompositeAttribute(
                $attr,
                $extra['data_type'] ?? ''
            );

            foreach ($partsAttr as $p) {

                if (finalEracExists($connection, $project_id, 'ATTRIBUTE', $entity, $p['name'])) continue;

                $data_type   = $p['type'];
                $is_pk       = 0;
                $is_fk       = 1;
                $cardinality = null;
                $description = $derived['description'];
                $source      = 'DERIVED';

                $insert->bind_param(
                    "issssiiiss",
                    $project_id,
                    $type,
                    $entity,
                    $p['name'],
                    $data_type,
                    $is_pk,
                    $is_fk,
                    $cardinality,
                    $description,
                    $source
                );
                $insert->execute();
            }

        } else {

            if (!finalEracExists($connection, $project_id, 'ATTRIBUTE', $entity, $attr)) {
                
                $data_type   = $extra['data_type'] ?? 'String';
                $is_pk       = $extra['is_pk'] ?? 0;
                $is_fk       = $extra['is_fk'] ?? 0;
                $cardinality = null;
                $description = $derived['description'];
                $source      = 'DERIVED';

                $insert->bind_param(
                    "issssiiiss",
                    $project_id,
                    $type,
                    $entity,
                    $attr,
                    $data_type,
                    $is_pk,
                    $is_fk,
                    $cardinality,
                    $description,
                    $source
                );
                $insert->execute();
            }
        }
    }

    /* ---------- RELATIONSHIP ---------- */
    if ($type === 'RELATIONSHIP') {

        $name = $parts[1];

        if (finalEracExists($connection, $project_id, 'RELATIONSHIP', null, $name)) continue;

        // base?
        $base = fetchOne($connection, "
            SELECT description, cardinality
            FROM relationships
            WHERE project_id = $project_id
              AND name = '$name'
        ");

        if ($base) {
            $entity_name = null;
            $data_type   = null;
            $is_pk       = 0;
            $is_fk       = 0;
            $cardinality = $base['cardinality'];
            $description = $base['description'];
            $source      = 'BASE';

            $insert->bind_param(
                "issssiiiss",
                $project_id,
                $type,
                $entity_name,
                $name,
                $data_type,
                $is_pk,
                $is_fk,
                $cardinality,
                $description,
                $source
            );
            $insert->execute();
            continue;
        }

        // derived
        $derived = fetchOne($connection, "
            SELECT description, extra_info
            FROM derived_erac
            WHERE project_id = $project_id
              AND component_type = 'RELATIONSHIP'
              AND component_name = '$name'
        ");

        if (!$derived) continue;

        $extra = json_decode($derived['extra_info'], true);

        $entity_name = null;
        $data_type   = null;
        $is_pk       = 0;
        $is_fk       = 0;
        $cardinality = $extra['cardinality'] ?? null;
        $description = $derived['description'];
        $source      = 'DERIVED';

        $insert->bind_param(
            "issssiiiss",
            $project_id,
            $type,
            $entity_name,
            $name,
            $data_type,
            $is_pk,
            $is_fk,
            $cardinality,
            $description,
            $source
        );
        $insert->execute();
    }
}

/* ================= DONE ================= */

header("Location: final_erac_view.php?project_id=$project_id");
exit;
?>
