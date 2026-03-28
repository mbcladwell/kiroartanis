<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$prjid = getPrjid($sid);
$identity = getIdentityForSession($sid);
$username = $identity[1];
$group = $identity[2];

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// ── helpers ──────────────────────────────────────────────────────────────────

function prepPsRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id       = $r['id'];
        $sys      = htmlspecialchars($r['plate_set_sys_name']);
        $name     = htmlspecialchars($r['plate_set_name']);
        $descr    = htmlspecialchars($r['descr']);
        $type     = htmlspecialchars($r['plate_type_name']);
        $nplates  = htmlspecialchars($r['num_plates']);
        $fmt      = htmlspecialchars($r['format']);
        $layout   = htmlspecialchars($r['sys_name']);
        $layoutId = $r['id_layout'] ?? $r['plate_layout_name_id'] ?? '';
        $reps     = htmlspecialchars($r['replicates']);
        $wl       = ($r['rearray_id'] ?? '0') == '0' ? '' : htmlspecialchars($r['rearray_id']);
        $wlData   = ($r['rearray_id'] ?? '0') == '0' ? '0' : htmlspecialchars($r['rearray_id']);
        $idval    = "$id+$nplates+$fmt+$layoutId+$reps+$wlData";
        $out .= "<tr>"
              . "<td><input type=\"checkbox\" id=\"$sys\" name=\"plateset-id\" value=\"$idval\" onclick=\"handleChkbxClick()\"></td>"
              . "<td><a href=\"/plate/getpltforps?id=$id\">$sys</a></td>"
              . "<td>$name</td><td>$descr</td><td>$type</td><td>$nplates</td><td>$fmt</td>"
              . "<td><a href=\"/layout/lytbyid?id=$layoutId\">$layout</a></td>"
              . "<td>$reps</td><td>$wl</td></tr>";
    }
    return $out;
}

function prepArRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = $r['id'];
        $sys  = htmlspecialchars($r['assay_run_sys_name']);
        $name = htmlspecialchars($r['assay_run_name']);
        $descr= htmlspecialchars($r['descr']);
        $type = htmlspecialchars($r['assay_type_name']);
        $lsys = htmlspecialchars($r['sys_name']);
        $lname= htmlspecialchars($r['name']);
        $out .= "<tr><td><a href=\"/assayrun/getarid?arid=$id\">$sys</a></td>"
              . "<td>$name</td><td>$descr</td><td>$type</td><td>$lsys</td><td>$lname</td></tr>";
    }
    return $out;
}

function prepHlForPrjRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $arid    = $r['id'];
        $arSys   = htmlspecialchars($r['assay_run_sys_name']);
        $arName  = htmlspecialchars($r['assay_run_name']);
        $atName  = htmlspecialchars($r['assay_type_name']);
        $hlSys   = htmlspecialchars($r['hitlist_sys_name']);
        $hlId    = substr($hlSys, 3);
        $hlName  = htmlspecialchars($r['hitlist_name']);
        $descr   = htmlspecialchars($r['descr']);
        $nhits   = htmlspecialchars($r['n']);
        $out .= "<tr><td><a href=\"/assayrun/getarid?arid=$arid\">$arSys</a></td>"
              . "<td>$arName</td><td>$atName</td>"
              . "<td><a href=\"/hitlist/gethlbyid?id=$hlId\">$hlSys</a></td>"
              . "<td>$hlName</td><td>$descr</td><td>$nhits</td></tr>";
    }
    return $out;
}

function getAssayRunsForPrjid($prjid) {
    $rows = dbQuery(
        "SELECT assay_run.id, assay_run.assay_run_sys_name, assay_run.assay_run_name,
                assay_run.descr, assay_type.assay_type_name,
                plate_layout_name.sys_name, plate_layout_name.name
         FROM assay_run, assay_type, plate_set, plate_layout_name
         WHERE assay_run.plate_layout_name_id = plate_layout_name.id
           AND assay_run.assay_type_id = assay_type.id
           AND assay_run.plate_set_id = plate_set.id
           AND plate_set.project_id = ?",
        [$prjid]
    );
    return prepArRows($rows);
}

function getHitListsForPrjid($prjid) {
    $rows = dbQuery(
        "SELECT assay_run.id, assay_run.assay_run_sys_name, assay_run.assay_run_name,
                assay_type.assay_type_name, hit_list.hitlist_sys_name,
                hit_list.hitlist_name, hit_list.descr, hit_list.n
         FROM assay_run, plate_set, hit_list, assay_type
         WHERE assay_type.id = assay_run.assay_type_id
           AND hit_list.assay_run_id = assay_run.id
           AND assay_run.plate_set_id = plate_set.id
           AND plate_set.project_id = ?",
        [$prjid]
    );
    return prepHlForPrjRows($rows);
}

function dropdownContentsWithId($rows) {
    $out = '';
    foreach ($rows as $r) {
        $vals = array_values($r);
        $id   = htmlspecialchars($vals[0]);
        $name = htmlspecialchars($vals[1]);
        $out .= "<option value=\"$id\">$name</option>";
    }
    return $out;
}

// ── routes ───────────────────────────────────────────────────────────────────

if ($path === '/plateset/getps') {
    $qPrjid = $_GET['id'] ?? $prjid;
    // update prjid in session
    dbExec("UPDATE sess_person SET prjid = ? WHERE sid = ?", [$qPrjid, $sid]);

    $rows = dbQuery(
        "SELECT plate_set.id, plate_set.plate_set_sys_name, plate_set_name, plate_set.descr,
                plate_type.plate_type_name, num_plates, plate_format.format,
                plate_layout_name.sys_name, plate_layout_name.id AS id_layout,
                plate_layout_name.replicates,
                rearray_pairs.id AS rearray_id
         FROM plate_format, plate_type, plate_layout_name, plate_set
         LEFT JOIN rearray_pairs ON plate_set.id = rearray_pairs.dest
         WHERE plate_format.id = plate_set.plate_format_id
           AND plate_set.plate_layout_name_id = plate_layout_name.id
           AND plate_set.plate_type_id = plate_type.id
           AND project_id = ?
         ORDER BY plate_set.id",
        [$qPrjid]
    );
    $body      = prepPsRows($rows);
    $assayRuns = getAssayRunsForPrjid($qPrjid);
    $hitLists  = getHitListsForPrjid($qPrjid);
    $prjidq    = htmlspecialchars($qPrjid);
    renderView('plateset', 'getps', compact('body', 'assayRuns', 'hitLists', 'prjidq', 'prjid' => $qPrjid));

} elseif ($path === '/plateset/add') {
    $qPrjid  = $_GET['prjid'] ?? $prjid;
    $maxplates = 10; // default; increase if registered
    $rows = dbQuery("SELECT cust_id, cust_key, cust_email FROM config WHERE id = 1");
    $registered = false;
    if ($rows) {
        $cfg = $rows[0];
        $registered = !empty($cfg['cust_id']) && !empty($cfg['cust_key']) && !empty($cfg['cust_email']);
    }
    $allowedplates = $registered ? (string)$maxplates : '10';
    $prjidq        = htmlspecialchars($qPrjid);
    $allowedplatesq= htmlspecialchars($allowedplates);
    $sidq          = htmlspecialchars($sid);
    $ptRows = dbQuery("SELECT id, plate_type_name FROM plate_type");
    $plateTypes = dropdownContentsWithId($ptRows);
    renderView('plateset', 'add', compact('prjidq', 'allowedplates', 'allowedplatesq', 'sidq', 'plateTypes', 'prjid' => $qPrjid));

} elseif ($path === '/plateset/addstep2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psname       = urldecode($_POST['psname'] ?? '');
    $psdescr      = urldecode($_POST['psdescr'] ?? '');
    $allowedplates= urldecode($_POST['allowedplates'] ?? '10');
    $numplatesPre = $_POST['numplates'] ?? '1';
    $numplates    = ((int)$numplatesPre > (int)$allowedplates) ? $allowedplates : $numplatesPre;
    $format       = $_POST['format'] ?? '96';
    $typeid       = $_POST['type'] ?? '1';
    $plttype      = ['1'=>'assay','2'=>'rearray','3'=>'master','4'=>'daughter','5'=>'archive','6'=>'replicate'][$typeid] ?? 'assay';
    $sampleRows   = dbQuery("SELECT id, name FROM plate_layout_name WHERE source_dest = 'source' AND plate_format_id = ?", [$format]);
    $sampleLayouts= dropdownContentsWithId($sampleRows);
    $trgSql = ($format === '96')
        ? "SELECT id, target_layout_name_name FROM target_layout_name WHERE (project_id = ? AND reps = 1) OR (project_id IS NULL AND reps = 1)"
        : "SELECT id, target_layout_name_name FROM target_layout_name WHERE project_id = ? OR project_id IS NULL";
    $trgRows      = dbQuery($trgSql, [$prjid]);
    $targetLayouts= dropdownContentsWithId($trgRows);
    $trgDesc      = ($plttype === 'assay') ? ($format === '96' ? '(only singlicates)' : '(optional)') : '(disabled -- for assay plates only)';
    $prjidq       = htmlspecialchars($prjid);
    $sidq         = htmlspecialchars($sid);
    $psnameq      = htmlspecialchars($psname);
    $psdescrq     = htmlspecialchars($psdescr);
    $formatq      = htmlspecialchars($format);
    $plttypeidq   = htmlspecialchars($typeid);
    $plttypeq     = htmlspecialchars($plttype);
    $numplatesq   = htmlspecialchars($numplates);
    renderView('plateset', 'addstep2', compact(
        'prjidq','sidq','psnameq','psdescrq','formatq','plttypeidq','plttypeq','numplatesq',
        'psname','psdescr','format','plttype','numplates','sampleLayouts','targetLayouts','trgDesc'
    ));

} elseif ($path === '/plateset/addaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psname   = $_POST['psname'] ?? '';
    $psdescr  = $_POST['psdescr'] ?? '';
    $numplates= $_POST['numplates'] ?? '1';
    $format   = $_POST['format'] ?? '96';
    $plttypeid= $_POST['plttypeid'] ?? '1';
    $spllytid = $_POST['samplelyt'] ?? '';
    $trglytid = $_POST['trglyt'] ?? '1';
    dbExec("SELECT new_plate_set(?, ?, ?, ?, ?, ?, ?, ?, true, ?)",
        [$psdescr, $psname, $numplates, $format, $plttypeid, $prjid, $spllytid, $sid, $trglytid]);
    redirect("/plateset/getps?id=$prjid");

} elseif ($path === '/plateset/editps' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psidRaw = urldecode($_POST['plateset-id'] ?? '');
    $parts   = explode('+', $psidRaw);
    $psid    = $parts[0];
    $rows    = dbQuery("SELECT plate_set_name, descr FROM plate_set WHERE id = ?", [$psid]);
    $name    = $rows ? htmlspecialchars($rows[0]['plate_set_name']) : '';
    $descr   = $rows ? htmlspecialchars($rows[0]['descr']) : '';
    renderView('plateset', 'editps', compact('psid', 'name', 'descr'));

} elseif ($path === '/plateset/editaction') {
    $psname = $_GET['psname'] ?? '';
    $descr  = $_GET['descr'] ?? '';
    $psid   = $_GET['psid'] ?? '';
    dbExec("UPDATE plate_set SET plate_set_name = ?, descr = ? WHERE id = ?", [$psname, $descr, $psid]);
    redirect("/plateset/getps?id=$prjid");

} elseif ($path === '/plateset/group' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $today   = date('Y-m-d');
    $rawIds  = $_POST['plateset-id'] ?? [];
    if (!is_array($rawIds)) $rawIds = [$rawIds];
    $decoded = array_map('urldecode', $rawIds);
    $start   = array_map(fn($x) => explode('+', $x), $decoded);
    $formatEqual = count(array_unique(array_column($start, 2))) === 1;
    $layoutEqual = count(array_unique(array_column($start, 3))) === 1;
    $format  = $start[0][2] ?? '96';
    $lytId   = $start[0][3] ?? '1';
    $totPlates = array_sum(array_map(fn($x) => (int)($x[1] ?? 0), $start));
    $psNumText = implode('; ', array_map(fn($x) => 'PS-' . $x[0] . ' (' . $x[1] . ')', $start));
    $lytRow  = dbQuery("SELECT name, descr FROM plate_layout_name WHERE id = ?", [$lytId]);
    $lytTxt  = $lytRow ? htmlspecialchars($lytRow[0]['name'] . '; ' . $lytRow[0]['descr']) : '';
    $ptRows  = dbQuery("SELECT id, plate_type_name FROM plate_type");
    $plateTypes = dropdownContentsWithId($ptRows);
    $totplatesq = htmlspecialchars($totPlates);
    $formatq    = htmlspecialchars($format);
    $lytidq     = htmlspecialchars($lytId);
    if ($formatEqual && $layoutEqual) {
        renderView('plateset', 'groupps', compact('today','username','psNumText','totPlates','totplatesq','format','formatq','lytTxt','lytId','lytidq','plateTypes'));
    } else {
        renderView('plateset', 'grouperror', []);
    }

} elseif ($path === '/plateset/createbygroup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psname   = urldecode($_POST['psname'] ?? '');
    $descr    = urldecode($_POST['descr'] ?? '');
    $totPlates= $_POST['totplates'] ?? '1';
    $format   = $_POST['format'] ?? '96';
    $type     = $_POST['type'] ?? '1';
    $lytId    = $_POST['lytid'] ?? '1';
    dbExec("SELECT new_plate_set_from_group(?, ?, ?, ?, ?, ?, ?, ?)",
        [$descr, $psname, $totPlates, $format, $type, $prjid, $lytId, $sid]);
    redirect("/plateset/getps?id=$prjid");

} elseif ($path === '/plateset/importpsdata' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psidRaw = urldecode($_POST['plateset-id'] ?? '');
    $parts   = explode('+', $psidRaw);
    $psid    = $parts[0];
    $row     = dbQuery(
        "SELECT plate_set.plate_set_name, plate_set.descr AS plate_set_descr, plate_set.num_plates,
                plate_set.plate_format_id, plate_set.plate_layout_name_id,
                plate_layout_name.name AS lyt_name, plate_layout_name.descr AS lyt_descr,
                plate_layout_name.control_loc, plate_layout_name.sys_name
         FROM plate_set, plate_layout_name
         WHERE plate_set.plate_layout_name_id = plate_layout_name.id AND plate_set.id = ?",
        [$psid]
    )[0] ?? [];
    $format    = $row['plate_format_id'] ?? '';
    $numPlates = $row['num_plates'] ?? '';
    $lytName   = htmlspecialchars($row['lyt_name'] ?? '');
    $lytSysName= htmlspecialchars($row['sys_name'] ?? '');
    $psDescr   = htmlspecialchars(urldecode($row['plate_set_descr'] ?? ''));
    $controlLoc= htmlspecialchars($row['control_loc'] ?? '');
    $rowsNeeded= (int)$numPlates * (int)$format;
    $descr     = htmlspecialchars($row['descr'] ?? '');
    renderView('plateset', 'impdata', compact('psid','format','numPlates','lytName','lytSysName','psDescr','controlLoc','rowsNeeded','descr'));

} elseif ($path === '/plateset/impdataaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $dataRaw   = $_POST['datatransfer'] ?? '';
    $tempFile  = sys_get_temp_dir() . '/lims_' . bin2hex(random_bytes(8)) . '.txt';
    file_put_contents($tempFile, urldecode($dataRaw));
    $psid      = $_POST['psid'] ?? '';
    $numPlates = $_POST['num-plates'] ?? '';
    $format    = $_POST['format'] ?? '';
    $rowsNeeded= $_POST['rows-needed'] ?? '';
    $psDescr   = urldecode($_POST['ps-descr'] ?? '');
    $controlLoc= urldecode($_POST['control-loc'] ?? '');
    $lytSysName= $_POST['lyt-sys-name'] ?? '';
    $lytName   = urldecode($_POST['lyt-name'] ?? '');
    $lytTxt    = "$lytSysName;$lytName";
    $filename  = $_POST['myfile'] ?? '';
    renderView('plateset', 'impdataaction', compact('psid','format','numPlates','rowsNeeded','psDescr','controlLoc','lytTxt','lytSysName','controlLoc','filename','tempFile'));

} elseif ($path === '/plateset/impassdatadb' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datafile   = urldecode($_POST['datafile'] ?? '');
    $psid       = $_POST['psid'] ?? '';
    $assayName  = $_POST['assayname'] ?? '';
    $assayDescr = $_POST['assay-descr'] ?? '';
    $assayType  = $_POST['assay-type'] ?? '';
    $algorithm  = $_POST['algorithm'] ?? '0';
    $hlName     = $_POST['hlname'] ?? '';
    $hlDescr    = $_POST['hldescr'] ?? '';
    $lytSysName = urldecode($_POST['lytsysname'] ?? '');
    $pltLytNameId = substr($lytSysName, 4);
    // get assay type id
    $atRow = dbQuery("SELECT id FROM assay_type WHERE assay_type_name = ?", [$assayType]);
    $assayTypeId = $atRow ? $atRow[0]['id'] : 1;
    // create assay run
    $arRow = dbQuery("SELECT new_assay_run(?, ?, ?, ?, ?, ?)",
        [$assayName, $assayDescr, $assayTypeId, $psid, $pltLytNameId, $sid]);
    $assayRunId = $arRow ? array_values($arRow[0])[0] : 0;
    // parse data file and insert
    if (file_exists($datafile)) {
        $lines = file($datafile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        array_shift($lines); // skip header
        $vals = [];
        foreach ($lines as $line) {
            $cols = explode("\t", trim($line));
            if (count($cols) >= 3) {
                $vals[] = "($assayRunId, " . (int)$cols[0] . ", " . (int)$cols[1] . ", " . (float)$cols[2] . ")";
            }
        }
        if ($vals) {
            dbExec("INSERT INTO assay_result_pre (assay_run_id, plate_order, well, response) VALUES " . implode(',', $vals));
        }
    }
    dbExec("SELECT process_assay_run_data(?)", [$assayRunId]);
    sleep(2);
    // auto hit selection
    if ($algorithm !== '0') {
        $nhits = $_POST['nhits'] ?? '0';
        if ($algorithm === '1') {
            $hitIds = dbQuery(
                "SELECT well_sample.sample_id FROM assay_result, assay_run, plate_layout_name, plate_layout,
                        plate_set, plate, plate_plate_set, well_numbers, well, well_sample
                 WHERE assay_run.plate_set_id = plate_set.id
                   AND assay_run.plate_layout_name_id = plate_layout_name.id
                   AND assay_run.id = assay_result.assay_run_id
                   AND assay_result.plate_order = plate_plate_set.plate_order
                   AND assay_result.well = well.by_col
                   AND plate_set.plate_layout_name_id = plate_layout_name.id
                   AND plate_set.plate_format_id = well_numbers.plate_format
                   AND plate_layout.well_by_col = well.by_col
                   AND plate_set.id = plate_plate_set.plate_set_id
                   AND plate_plate_set.plate_id = plate.id
                   AND plate.id = well.plate_id
                   AND well.by_col = well_numbers.by_col
                   AND well_sample.well_id = well.id
                   AND plate_layout_name.id = plate_layout.plate_layout_name_id
                   AND plate_layout.well_type_id = 1
                   AND assay_result.assay_run_id = ?
                 ORDER BY assay_result.norm LIMIT ?",
                [$assayRunId, (int)$nhits]
            );
            $ids = array_map(fn($r) => $r['sample_id'], $hitIds);
            $pgArr = '\'{"' . implode('","', $ids) . '"}\'' ;
            dbExec("SELECT new_hit_list(?, ?, ?, ?, ?, $pgArr)", [$hlName, $hlDescr, count($ids), $assayRunId, $sid]);
        } else {
            $metricCol = ['2'=>'mean_neg_2_sd','3'=>'mean_neg_3_sd','4'=>'mean_pos'][$algorithm] ?? 'mean_neg_3_sd';
            $thRow = dbQuery("SELECT $metricCol AS tval FROM assay_run_stats WHERE response_type = 1 AND assay_run_id = ?", [$assayRunId]);
            $threshold = $thRow ? $thRow[0]['tval'] : 0;
            $hitIds = dbQuery(
                "SELECT well_sample.sample_id FROM assay_result, assay_run, plate_layout_name, plate_layout,
                        plate_set, plate, plate_plate_set, well_numbers, well, well_sample
                 WHERE assay_run.plate_set_id = plate_set.id
                   AND assay_run.plate_layout_name_id = plate_layout_name.id
                   AND assay_run.id = assay_result.assay_run_id
                   AND assay_result.plate_order = plate_plate_set.plate_order
                   AND assay_result.well = well.by_col
                   AND plate_set.plate_layout_name_id = plate_layout_name.id
                   AND plate_set.plate_format_id = well_numbers.plate_format
                   AND plate_layout.well_by_col = well.by_col
                   AND plate_set.id = plate_plate_set.plate_set_id
                   AND plate_plate_set.plate_id = plate.id
                   AND plate.id = well.plate_id
                   AND well.by_col = well_numbers.by_col
                   AND well_sample.well_id = well.id
                   AND plate_layout_name.id = plate_layout.plate_layout_name_id
                   AND plate_layout.well_type_id = 1
                   AND assay_result.assay_run_id = ?
                   AND assay_result.norm > ?
                 ORDER BY assay_result.norm",
                [$assayRunId, $threshold]
            );
            $ids = array_map(fn($r) => $r['sample_id'], $hitIds);
            if ($ids) {
                $pgArr = '\'{"' . implode('","', $ids) . '"}\'' ;
                dbExec("SELECT new_hit_list(?, ?, ?, ?, ?, $pgArr)", [$hlName, $hlDescr, count($ids), $assayRunId, $sid]);
            }
        }
    }
    redirect("/plate/getpltforps?id=$psid");

} elseif ($path === '/plateset/importaccs' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psidRaw = urldecode($_POST['plateset-id'] ?? '');
    $parts   = explode('+', $psidRaw);
    $psid    = $parts[0];
    $row     = dbQuery("SELECT num_plates, plate_format_id FROM plate_set WHERE id = ?", [$psid])[0] ?? [];
    $numPlates = (string)($row['num_plates'] ?? '');
    $format    = (string)($row['plate_format_id'] ?? '');
    $r2        = dbQuery("SELECT get_number_samples_for_psid(?)", [$psid])[0] ?? [];
    $rowsNeeded= (string)(array_values($r2)[0] ?? '');
    $psidq     = htmlspecialchars($psid);
    $formatq   = htmlspecialchars($format);
    $rowsNeededq = htmlspecialchars($rowsNeeded);
    $numPlatesq  = htmlspecialchars($numPlates);
    renderView('plateset', 'impaccs', compact('psid','psidq','numPlates','numPlatesq','format','formatq','rowsNeeded','rowsNeededq'));

} elseif ($path === '/plateset/impaccsaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datatransfer = urldecode($_POST['datatransfer'] ?? '');
    $psid = $_POST['psid'] ?? '';
    $tempFile = sys_get_temp_dir() . '/lims_accs_' . bin2hex(random_bytes(8)) . '.txt';
    file_put_contents($tempFile, $datatransfer);
    dbExec("TRUNCATE temp_accs_id");
    $lines = file($tempFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    array_shift($lines);
    $vals = [];
    foreach ($lines as $line) {
        $cols = explode("\t", trim($line));
        if (count($cols) >= 3 && $cols[0] !== '') {
            $vals[] = "(" . (int)$cols[0] . ", " . (int)$cols[1] . ", '" . addslashes($cols[2]) . "')";
        }
    }
    if ($vals) dbExec("INSERT INTO temp_accs_id (plate_order, by_col, accs_id) VALUES " . implode(',', $vals));
    dbExec("SELECT process_access_ids(?)", [$psid]);
    redirect("/plateset/getps?id=$prjid");

} elseif ($path === '/plateset/importbc' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $psidRaw = urldecode($_POST['plateset-id'] ?? '');
    $parts   = explode('+', $psidRaw);
    $psid    = $parts[0];
    $row     = dbQuery("SELECT plate_set_name, descr, num_plates FROM plate_set WHERE id = ?", [$psid])[0] ?? [];
    $numPlates = (string)($row['num_plates'] ?? '');
    $psname    = htmlspecialchars($row['plate_set_name'] ?? '');
    $descr     = htmlspecialchars(urldecode($row['descr'] ?? ''));
    $psidq     = htmlspecialchars($psid);
    $numPlatesq= htmlspecialchars($numPlates);
    $psnameq   = htmlspecialchars($psname);
    $descrq    = htmlspecialchars($descr);
    renderView('plateset', 'impbc', compact('psid','psidq','numPlates','numPlatesq','psname','psnameq','descr','descrq'));

} elseif ($path === '/plateset/impbcaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datatransfer = urldecode($_POST['datatransfer'] ?? '');
    $psid = $_POST['psid'] ?? '';
    $tempFile = sys_get_temp_dir() . '/lims_bc_' . bin2hex(random_bytes(8)) . '.txt';
    file_put_contents($tempFile, $datatransfer);
    dbExec("TRUNCATE temp_barcode_id");
    $lines = file($tempFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    array_shift($lines);
    $vals = [];
    foreach ($lines as $line) {
        $cols = explode("\t", trim($line));
        if (count($cols) >= 2 && $cols[0] !== '') {
            $vals[] = "(" . (int)$cols[0] . ", '" . addslashes($cols[1]) . "')";
        }
    }
    if ($vals) dbExec("INSERT INTO temp_barcode_id (plate_order, barcode_id) VALUES " . implode(',', $vals));
    dbExec("SELECT process_barcode_ids(?)", [$psid]);
    redirect("/plate/getpltforps?id=$psid");

} elseif ($path === '/plateset/reformat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $today    = date('Y-m-d');
    $a        = urldecode($_POST['plateset-id'] ?? '');
    $parts    = explode('+', $a);
    $srcpsid  = $parts[0];
    $srcnplates = (int)($parts[1] ?? 0);
    $srcformat  = $parts[2] ?? '96';
    $destformat = (string)((int)$srcformat * 4);
    $srclytid   = $parts[3] ?? '1';
    $lytRow  = dbQuery("SELECT name, descr FROM plate_layout_name WHERE id = ?", [$srclytid])[0] ?? [];
    $srcspllyttxt = htmlspecialchars(($lytRow['name'] ?? '') . '; ' . ($lytRow['descr'] ?? ''));
    $ptRows  = dbQuery("SELECT id, plate_type_name FROM plate_type");
    $plateTypes = dropdownContentsWithId($ptRows);
    $srclytidq  = htmlspecialchars($srclytid);
    $destformatq= htmlspecialchars($destformat);
    $srcpsidq   = htmlspecialchars($srcpsid);
    renderView('plateset', 'reformatps', compact('today','username','srcpsid','srcnplates','srcformat','destformat','srcspllyttxt','plateTypes','srclytidq','destformatq','srcpsidq'));

} elseif ($path === '/plateset/reformatconfirm' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $today      = date('Y-m-d');
    $srcpsid    = $_POST['srcpsid'] ?? '';
    $destname   = urldecode($_POST['destname'] ?? '');
    $destdescr  = urldecode($_POST['destdescr'] ?? '');
    $desttype   = $_POST['desttype'] ?? '';
    $destformat = $_POST['destformat'] ?? '';
    $destsamprep= $_POST['destsamprep'] ?? '1';
    $desttargrep= $_POST['desttargrep'] ?? '1';
    $srclytid   = $_POST['srclytid'] ?? '';
    $srcnplates = $_POST['srcnplates'] ?? '';
    $destnplates= (string)(int)ceil((int)$srcnplates * (int)$destsamprep / 4);
    $destlytdescr = $destsamprep . 'S' . $desttargrep . 'T';
    $lytRow = dbQuery(
        "SELECT id, sys_name, name, descr FROM plate_layout_name, layout_source_dest
         WHERE layout_source_dest.src = ? AND layout_source_dest.dest = plate_layout_name.id
           AND plate_layout_name.descr = ?",
        [$srclytid, $destlytdescr]
    )[0] ?? [];
    $destlytid     = (string)($lytRow['id'] ?? '');
    $destlytsysname= htmlspecialchars($lytRow['sys_name'] ?? '');
    $destlytname   = htmlspecialchars($lytRow['name'] ?? '');
    $destlytdescr2 = htmlspecialchars($lytRow['descr'] ?? '');
    $destlyttxt    = "$destlytsysname;$destlytname;$destlytdescr2";
    $trgRows = dbQuery(
        "SELECT id, target_layout_name_name FROM target_layout_name WHERE (project_id = ? AND reps = ?) OR (project_id IS NULL AND reps = ?)",
        [$prjid, $desttargrep, $desttargrep]
    );
    $desttargetlyts = dropdownContentsWithId($trgRows);
    $srcpsidq   = htmlspecialchars($srcpsid);
    $destnameq  = htmlspecialchars($destname);
    $destdescrq = htmlspecialchars($destdescr);
    $desttypeq  = htmlspecialchars($desttype);
    $destformatq= htmlspecialchars($destformat);
    $destsamprepq = htmlspecialchars($destsamprep);
    $desttargrepq = htmlspecialchars($desttargrep);
    $srclytidq  = htmlspecialchars($srclytid);
    $srcnplatesq= htmlspecialchars($srcnplates);
    $destlytidq = htmlspecialchars($destlytid);
    renderView('plateset', 'reformatconfirm', compact(
        'today','username','srcpsid','destname','destdescr','desttype','destformat','destsamprep',
        'desttargrep','destnplates','destlyttxt','desttargetlyts',
        'srcpsidq','destnameq','destdescrq','desttypeq','destformatq','destsamprepq',
        'desttargrepq','srclytidq','srcnplatesq','destlytidq'
    ));

} elseif ($path === '/plateset/reformataction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $srcpsid    = $_POST['srcpsid'] ?? '';
    $destname   = $_POST['destname'] ?? '';
    $destdescr  = urldecode($_POST['destdescr'] ?? '');
    $desttype   = $_POST['desttype'] ?? '';
    $destformat = $_POST['destformat'] ?? '';
    $destsamprep= $_POST['destsamprep'] ?? '1';
    $desttargrep= $_POST['desttargrep'] ?? '1';
    $srclytid   = $_POST['srclytid'] ?? '';
    $destlytid  = $_POST['destlytid'] ?? '';
    $srcnplates = $_POST['srcnplates'] ?? '';
    $desttrglyt = $_POST['desttrglyt'] ?? '';
    $destnplates= (string)(int)ceil((int)$srcnplates * (int)$destsamprep / 4);
    dbExec("SELECT reformat_plate_set(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$srcpsid, $srcnplates, $destsamprep, $destdescr, $destname, $destnplates,
         $destformat, $desttype, $prjid, $destlytid, $sid, $desttrglyt, $desttargrep]);
    redirect("/plateset/getps?id=$prjid");

} elseif ($path === '/plateset/worklist' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $wl    = $_POST['wl'] ?? '';
    $psidRaw = urldecode($_POST['plateset-id'] ?? '');
    $parts = explode('+', $psidRaw);
    $psid  = $parts[0];
    $rows  = dbQuery(
        "SELECT sample_id, source_plate, source_well, dest_plate, dest_well FROM worklists WHERE rearray_pairs_id = ?",
        [$wl]
    );
    $body = '';
    foreach ($rows as $r) {
        $sid2 = htmlspecialchars($r['sample_id']);
        $sp   = htmlspecialchars($r['source_plate']);
        $sw   = htmlspecialchars($r['source_well']);
        $dp   = htmlspecialchars($r['dest_plate']);
        $dw   = htmlspecialchars($r['dest_well']);
        $body .= "<tr><td>$sid2</td><td>$sp</td><td>$sw</td><td>$dp</td><td>$dw</td></tr>";
    }
    $prjidq = htmlspecialchars($prjid);
    renderView('plateset', 'worklist', compact('body', 'psid', 'prjidq'));
}
