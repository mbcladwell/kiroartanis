<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$prjid = getPrjid($sid);
$identity = getIdentityForSession($sid);
$username = $identity[1];

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

function prepPltForPsRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $psid  = $r['plate_set_id'];
        $pltid = $r['id'];
        $sys   = htmlspecialchars($r['plate_sys_name']);
        $bc    = htmlspecialchars($r['barcode']);
        $order = htmlspecialchars($r['plate_order']);
        $type  = htmlspecialchars($r['plate_type_name']);
        $fmt   = htmlspecialchars($r['format']);
        $out .= "<tr>"
              . "<td><input type=\"checkbox\" id=\"$sys\" name=\"plate-id\" value=\"$pltid\" onclick=\"handleChkbxClick()\"></td>"
              . "<td><a href=\"getwellsforplt?pltid=$pltid&psid=$psid\">$sys</a></td>"
              . "<td>$order</td><td>$type</td><td>$fmt</td><td>$bc</td></tr>";
    }
    return $out;
}

function prepArForPsRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = $r['id'];
        $sys  = htmlspecialchars($r['assay_run_sys_name']);
        $name = htmlspecialchars($r['assay_run_name']);
        $descr= htmlspecialchars($r['descr']);
        $type = htmlspecialchars($r['assay_type_name']);
        $lsys = htmlspecialchars($r['sys_name']);
        $lname= htmlspecialchars($r['name']);
        $out .= "<tr><td><a href=\"../assayrun/getarid?arid=$id\">$sys</a></td>"
              . "<td>$name</td><td>$descr</td><td>$type</td><td>$lsys</td><td>$lname</td></tr>";
    }
    return $out;
}

function prepHlForPsRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = $r['id'];
        $hlSys= htmlspecialchars($r['hitlist_sys_name']);
        $hlNm = htmlspecialchars($r['hitlist_name']);
        $descr= htmlspecialchars($r['descr']);
        $n    = htmlspecialchars($r['n']);
        $arSys= htmlspecialchars($r['assay_run_sys_name']);
        $out .= "<tr><td>$arSys</td>"
              . "<td><a href=\"/hitlist/gethlbyid?id=$id\">$hlSys</a></td>"
              . "<td>$hlNm</td><td>$descr</td><td>$n</td></tr>";
    }
    return $out;
}

function prepWellsForPltRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $pssSys = htmlspecialchars($r['plate_set_sys_name']);
        $pssId  = substr($pssSys, 3); // strip "PS-"
        $pltSys = htmlspecialchars($r['plate_sys_name']);
        $order  = htmlspecialchars($r['plate_order']);
        $wname  = htmlspecialchars($r['well_name']);
        $wtype  = htmlspecialchars($r['name']);
        $bycol  = htmlspecialchars($r['by_col']);
        $splsys = htmlspecialchars($r['sample_sys_name'] ?? '');
        $accs   = htmlspecialchars($r['accs_id'] ?? '');
        $out .= "<tr><td><a href=\"/plate/getpltforps?id=$pssId\">$pssSys</a></td>"
              . "<td>$pltSys</td><td>$order</td><td>$wname</td><td>$wtype</td>"
              . "<td>$bycol</td><td>$splsys</td><td>$accs</td></tr>";
    }
    return $out;
}

if ($path === '/plate/getpltforps') {
    $psid = $_GET['id'] ?? '';
    $rows = dbQuery(
        "SELECT plate_plate_set.plate_set_id, plate.id, plate.plate_sys_name,
                plate_plate_set.plate_order, plate_type.plate_type_name,
                plate_format.format, plate.barcode
         FROM plate_set, plate, plate_type, plate_format, plate_plate_set
         WHERE plate_plate_set.plate_set_id = ?
           AND plate.plate_type_id = plate_type.id
           AND plate_plate_set.plate_id = plate.id
           AND plate_plate_set.plate_set_id = plate_set.id
           AND plate_format.id = plate.plate_format_id
         ORDER BY plate_plate_set.plate_order DESC",
        [$psid]
    );
    $body = prepPltForPsRows($rows);
    $rows2 = dbQuery(
        "SELECT assay_run.id, assay_run.assay_run_sys_name, assay_run.assay_run_name,
                assay_run.descr, assay_type.assay_type_name,
                plate_layout_name.sys_name, plate_layout_name.name
         FROM assay_run, assay_type, plate_layout_name
         WHERE assay_run.plate_layout_name_id = plate_layout_name.id
           AND assay_run.assay_type_id = assay_type.id
           AND plate_set_id = ?",
        [$psid]
    );
    $body2 = prepArForPsRows($rows2);
    $rows3 = dbQuery(
        "SELECT hit_list.id, hitlist_sys_name, hitlist_name, hit_list.descr, n, assay_run_sys_name
         FROM hit_list, assay_run
         WHERE hit_list.assay_run_id = assay_run.id AND assay_run.plate_set_id = ?",
        [$psid]
    );
    $body3  = prepHlForPsRows($rows3);
    $psidq  = htmlspecialchars($psid);
    renderView('plate', 'getpltforps', compact('body','body2','body3','psid','psidq'));

} elseif ($path === '/plate/getwellsforplt') {
    $pltid = $_GET['pltid'] ?? '';
    $psid  = $_GET['psid'] ?? '';
    $rows  = dbQuery(
        "SELECT plate_set.plate_set_sys_name, plate.plate_sys_name, plate_plate_set.plate_order,
                well_numbers.well_name, well_type.name, well.by_col,
                sample.sample_sys_name, sample.accs_id
         FROM plate_set, plate_plate_set, plate, well, well_numbers, plate_layout, well_type, sample, well_sample
         WHERE plate_plate_set.plate_set_id = plate_set.id
           AND plate_plate_set.plate_id = plate.id
           AND plate.id = well.plate_id
           AND plate_set.id = ?
           AND well_numbers.plate_format = plate_set.plate_format_id
           AND well_numbers.by_col = well.by_col
           AND plate_layout.plate_layout_name_id = plate_set.plate_layout_name_id
           AND plate_layout.well_type_id = well_type.id
           AND plate_layout.well_by_col = well.by_col
           AND well_sample.well_id = well.id
           AND well_sample.sample_id = sample.id
           AND plate.id = ?",
        [$psid, $pltid]
    );
    $body  = prepWellsForPltRows($rows);
    $psidq = htmlspecialchars($psid);
    renderView('plate', 'getwellsforplt', compact('body','pltid','psid','psidq'));

} elseif ($path === '/plate/getwellsforps' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psid            = $_POST['psid'] ?? '';
    $includeControls = ($_POST['includecontrols'] ?? 'false') !== 'false';
    if ($includeControls) {
        $sql = "SELECT plate_set.plate_set_sys_name, plate.plate_sys_name, plate_plate_set.plate_order,
                       well_numbers.well_name, well_type.name, well.by_col,
                       a.sample_sys_name, a.accs_id
                FROM plate_set, plate_plate_set, plate_layout, well_numbers, well_type, plate, well
                LEFT JOIN (SELECT well_sample.well_id, sample.sample_sys_name, sample.accs_id
                           FROM well, well_sample, sample
                           WHERE well_sample.well_id = well.id AND well_sample.sample_id = sample.id) AS a
                       ON well.id = a.well_id
                WHERE plate_plate_set.plate_set_id = plate_set.id
                  AND plate_plate_set.plate_id = plate.id
                  AND plate.id = well.plate_id
                  AND plate_set.id = ?
                  AND well_numbers.plate_format = plate_set.plate_format_id
                  AND plate_layout.plate_layout_name_id = plate_set.plate_layout_name_id
                  AND plate_layout.well_type_id = well_type.id
                  AND plate_layout.well_by_col = well.by_col
                  AND plate.id = well.plate_id
                  AND plate_plate_set.plate_id = plate.id
                  AND well.by_col = well_numbers.by_col
                ORDER BY plate.id DESC, well.by_col DESC";
    } else {
        $sql = "SELECT plate_set.plate_set_sys_name, plate.plate_sys_name, plate_plate_set.plate_order,
                       well_numbers.well_name, well_type.name, well.by_col,
                       sample.sample_sys_name, sample.accs_id
                FROM plate_set, plate_plate_set, plate, well, well_numbers, plate_layout, well_type, sample, well_sample
                WHERE plate_plate_set.plate_set_id = plate_set.id
                  AND plate_plate_set.plate_id = plate.id
                  AND plate.id = well.plate_id
                  AND plate_set.id = ?
                  AND well_numbers.plate_format = plate_set.plate_format_id
                  AND well_numbers.by_col = well.by_col
                  AND plate_layout.plate_layout_name_id = plate_set.plate_layout_name_id
                  AND plate_layout.well_type_id = well_type.id
                  AND plate_layout.well_by_col = well.by_col
                  AND well_sample.well_id = well.id
                  AND well_sample.sample_id = sample.id";
    }
    $rows = dbQuery($sql, [$psid]);
    $body = prepWellsForPltRows($rows);
    renderView('plate', 'getwellsforps', compact('body','psid'));

} elseif ($path === '/plate/groupplts' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $today   = date('Y-m-d');
    $allPltIds = $_POST['plate-id'] ?? [];
    if (!is_array($allPltIds)) $allPltIds = [$allPltIds];
    $allPltIdsTxt = implode(',', $allPltIds);
    $numPlates    = (string)count($allPltIds);
    $firstPlate   = $allPltIds[0] ?? '';
    $row = dbQuery("SELECT plate_format_id, plate_layout_name_id FROM plate WHERE id = ?", [$firstPlate])[0] ?? [];
    $format     = (string)($row['plate_format_id'] ?? '96');
    $lytNameId  = (string)($row['plate_layout_name_id'] ?? '1');
    $lytRow = dbQuery("SELECT name, descr FROM plate_layout_name WHERE id = ?", [$lytNameId])[0] ?? [];
    $lyttxt = htmlspecialchars(($lytRow['name'] ?? '') . '; ' . ($lytRow['descr'] ?? ''));
    $ptRows = dbQuery("SELECT id, plate_type_name FROM plate_type");
    $plateTypes = '';
    foreach ($ptRows as $r) {
        $v = htmlspecialchars($r['id']);
        $n = htmlspecialchars($r['plate_type_name']);
        $plateTypes .= "<option value=\"$v\">$n</option>";
    }
    $numPlatesq      = htmlspecialchars($numPlates);
    $formatq         = htmlspecialchars($format);
    $lyttxtq         = htmlspecialchars($lyttxt);
    $lytNameIdq      = htmlspecialchars($lytNameId);
    $allPltIdsTxtq   = htmlspecialchars($allPltIdsTxt);
    renderView('plate', 'groupplts', compact(
        'today','username','allPltIdsTxt','numPlates','format','lyttxt',
        'plateTypes','numPlatesq','formatq','lyttxtq','lytNameIdq','allPltIdsTxtq'
    ));

} elseif ($path === '/plate/createbygroup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psname      = urldecode($_POST['psname'] ?? '');
    $descr       = urldecode($_POST['descr'] ?? '');
    $numPlates   = $_POST['numplates'] ?? '1';
    $format      = $_POST['format'] ?? '96';
    $type        = $_POST['type'] ?? '1';
    $lytNameId   = $_POST['lytnameid'] ?? '1';
    $allPltIdsTxt= urldecode($_POST['allplateids'] ?? '');
    $psRow = dbQuery("SELECT new_plate_set_from_group(?, ?, ?, ?, ?, ?, ?, ?)",
        [$descr, $psname, $numPlates, $format, $type, $prjid, $lytNameId, $sid])[0] ?? [];
    $newPsid = (string)(array_values($psRow)[0] ?? '');
    if ($allPltIdsTxt) {
        dbExec("SELECT assoc_plate_ids_with_plate_set_id(?, ?)", [$allPltIdsTxt, $newPsid]);
    }
    redirect("/plateset/getps?id=$prjid");
}
