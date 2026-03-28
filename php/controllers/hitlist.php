<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$prjid = getPrjid($sid);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

function prepHlForArRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = $r['id'];
        $sys  = htmlspecialchars($r['hitlist_sys_name']);
        $name = htmlspecialchars($r['hitlist_name']);
        $descr= htmlspecialchars($r['descr']);
        $n    = htmlspecialchars($r['n']);
        $out .= "<tr><td><a href=\"/hitlist/gethlbyid?id=$id\">$sys</a></td>"
              . "<td>$name</td><td>$descr</td><td>$n</td></tr>";
    }
    return $out;
}

function prepHlRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $sys  = htmlspecialchars($r['sample_sys_name']);
        $prj  = htmlspecialchars($r['project_id']);
        $accs = htmlspecialchars($r['accs_id']);
        $out .= "<tr><td>$sys</td><td>$prj</td><td>$accs</td></tr>";
    }
    return $out;
}

function prepHlCounts($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = htmlspecialchars($r['id']);
        $sys  = htmlspecialchars($r['plate_set_sys_name']);
        $type = htmlspecialchars($r['plate_type_name']);
        $fmt  = htmlspecialchars($r['plate_format_id']);
        $n    = htmlspecialchars($r['nhits']);
        $out .= "<tr><td><input type=\"radio\" id=\"psid\" name=\"psid\" value=\"$id\"></td>"
              . "<td>$id</td><td>$sys</td><td>$type</td><td>$fmt</td><td>$n</td></tr>";
    }
    return $out;
}

if ($path === '/hitlist/gethlforarid') {
    $id   = $_GET['id'] ?? '';
    $rows = dbQuery(
        "SELECT id, hitlist_sys_name, hitlist_name, descr, n FROM hit_list WHERE assay_run_id = ?",
        [$id]
    );
    $body = prepHlForArRows($rows);
    renderView('hitlist', 'gethlforarid', compact('body', 'id'));

} elseif ($path === '/hitlist/gethlbyid') {
    $hlid = $_GET['id'] ?? '';
    $rows = dbQuery(
        "SELECT sample.id, sample.sample_sys_name, plate_set.project_id, sample.accs_id
         FROM hit_list, sample, hit_sample, plate_set, assay_run
         WHERE sample.id = hit_sample.sample_id
           AND hit_list.id = hit_sample.hitlist_id
           AND plate_set.id = assay_run.plate_set_id
           AND hit_list.assay_run_id = assay_run.id
           AND hitlist_id = ?",
        [$hlid]
    );
    $numhits = count($rows);
    $body    = prepHlRows($rows);
    $rows2   = dbQuery(
        "SELECT MAX(plate_set.id) AS id, plate_set.plate_set_sys_name,
                MAX(plate_type.plate_type_name) AS plate_type_name,
                MAX(plate_set.plate_format_id) AS plate_format_id,
                COUNT(sample.id) AS nhits
         FROM plate_set, plate_plate_set, plate_type, plate, well, well_sample, sample
         WHERE plate_plate_set.plate_set_id = plate_set.id
           AND plate_plate_set.plate_id = plate.id
           AND plate_set.plate_type_id = plate_type.id
           AND well.plate_id = plate.id
           AND well_sample.well_id = well.id
           AND well_sample.sample_id = sample.id
           AND sample.id IN (
               SELECT sample.id FROM hit_list, hit_sample, plate_set, assay_run, sample
               WHERE hit_sample.hitlist_id = hit_list.id
                 AND hit_sample.sample_id = sample.id
                 AND assay_run.plate_set_id = plate_set.id
                 AND hit_list.assay_run_id = assay_run.id
                 AND hit_sample.hitlist_id IN (
                     SELECT hit_list.id FROM hit_list, assay_run
                     WHERE hit_list.assay_run_id = assay_run.id
                       AND hit_list.id = ?
                       AND assay_run.id IN (
                           SELECT assay_run.id FROM assay_run
                           WHERE assay_run.plate_set_id IN (
                               SELECT plate_set.id FROM plate_set WHERE plate_set.project_id = ?
                           )
                       )
                 )
           )
         GROUP BY plate_set.plate_set_sys_name",
        [$hlid, $prjid]
    );
    $body2    = prepHlCounts($rows2);
    $prjidq   = htmlspecialchars($prjid);
    $sidq     = htmlspecialchars($sid);
    $hlidq    = htmlspecialchars($hlid);
    $numhitsq = htmlspecialchars((string)$numhits);
    renderView('hitlist', 'gethlbyid', compact('body','body2','hlid','numhits','prjidq','sidq','hlidq','numhitsq'));

} elseif ($path === '/hitlist/importhl') {
    $arid = $_GET['arid'] ?? '';
    renderView('hitlist', 'importhl', compact('arid', 'prjid', 'sid'));

} elseif ($path === '/hitlist/forprj') {
    $qPrjid = $_GET['prjid'] ?? $prjid;
    $rows   = dbQuery(
        "SELECT hit_list.id, hit_list.hitlist_sys_name, hit_list.hitlist_name, hit_list.descr, hit_list.n
         FROM hit_list, assay_run, plate_set
         WHERE hit_list.assay_run_id = assay_run.id
           AND assay_run.plate_set_id = plate_set.id
           AND plate_set.project_id = ?",
        [$qPrjid]
    );
    $body = prepHlForArRows($rows);
    renderView('hitlist', 'forprj', compact('body', 'prjid' => $qPrjid));

} elseif ($path === '/hitlist/addtoar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arid         = $_POST['arid'] ?? '';
    $datatransfer = urldecode($_POST['datatransfer'] ?? '');
    $numHits      = $_POST['hitcount'] ?? '';
    $aridq        = htmlspecialchars($arid);
    $datatransferq= htmlspecialchars($datatransfer);
    $numHitsq     = htmlspecialchars($numHits);
    renderView('hitlist', 'addtoar', compact('arid','aridq','datatransfer','datatransferq','numHits','numHitsq'));

} elseif ($path === '/hitlist/addstep2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = $_POST['hlname'] ?? '';
    $descr   = $_POST['descr'] ?? '';
    $numHits = $_POST['hitcount'] ?? '';
    $arid    = $_POST['arid'] ?? '';
    $raw     = urldecode($_POST['datatransfer'] ?? '');
    $lines   = array_filter(array_map('trim', explode("\n", $raw)));
    array_shift($lines); // skip header
    $ids = [];
    foreach ($lines as $line) {
        if ($line === '') continue;
        $cols = explode("\t", $line);
        $val  = trim($cols[0]);
        if ($val === '') continue;
        // if starts with "S" it's a sys name like SPL-123, extract numeric part
        $ids[] = (substr($val, 0, 1) === 'S') ? substr($val, 4) : $val;
    }
    $pgArr = '\'{"' . implode('","', $ids) . '"}\'' ;
    dbExec("SELECT new_hit_list(?, ?, ?, ?, ?, $pgArr)", [$name, $descr, $numHits, $arid, $sid]);
    redirect("/assayrun/getarid?arid=$arid");

} elseif ($path === '/hitlist/viewhits' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arid      = $_POST['arid'] ?? '';
    $threshold = $_POST['threshold'] ?? '';
    $responseId= $_POST['response'] ?? '1';
    $colMap    = ['0'=>'bkgrnd_sub','1'=>'norm','2'=>'norm_pos','3'=>'p_enhance'];
    $column    = $colMap[$responseId] ?? 'norm';
    $responseLabel = ['0'=>'Background Subtracted','1'=>'Normalized','2'=>'Normalized to positive controls','3'=>'% Enhanced'][$responseId] ?? '';
    $sql = "SELECT plate_plate_set.plate_id, well.by_col, assay_result.$column,
                   plate_layout.well_type_id, well_sample.sample_id
            FROM assay_result, assay_run, plate_layout_name, plate_layout, plate_set,
                 plate, plate_plate_set, well_numbers, well, well_sample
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
              AND assay_result.$column > ?
            ORDER BY assay_result.$column";
    $aslist  = dbQuery($sql, [$arid, $threshold]);
    $body    = '';
    $intArr  = [];
    foreach ($aslist as $r) {
        $p = htmlspecialchars($r['plate_id']);
        $w = htmlspecialchars($r['by_col']);
        $s = htmlspecialchars($r['sample_id']);
        $body   .= "<tr><td>$p</td><td>$w</td><td>$s</td></tr>";
        $intArr[] = $r['sample_id'];
    }
    $numHits      = count($aslist);
    $hlIntArrayq  = htmlspecialchars(implode('+', $intArr));
    $aridq        = htmlspecialchars($arid);
    renderView('hitlist', 'viewhits', compact('body','arid','aridq','threshold','responseLabel','numHits','hlIntArrayq'));

} elseif ($path === '/hitlist/newhitlistfromview' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arid    = $_POST['arid'] ?? '';
    $hlname  = $_POST['hlname'] ?? '';
    $descr   = $_POST['descr'] ?? '';
    $numHits = $_POST['numhits'] ?? '';
    $intArr  = urldecode($_POST['int-array'] ?? '');
    $intArr  = str_replace('+', '","', $intArr);
    $pgArr   = '\'{"' . $intArr . '"}\'' ;
    dbExec("SELECT new_hit_list(?, ?, ?, ?, ?, $pgArr)", [$hlname, $descr, $numHits, $arid, $sid]);
    redirect("/assayrun/getarid?arid=$arid");

} elseif ($path === '/hitlist/rearray' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hlid    = $_POST['hlid'] ?? '';
    $psid    = $_POST['psid'] ?? '';
    $numhits = $_POST['numhits'] ?? '';
    $ptRows  = dbQuery("SELECT id, plate_type_name FROM plate_type WHERE plate_type_name = 'rearray'");
    $plateTypes = '';
    foreach ($ptRows as $r) {
        $v = htmlspecialchars($r['id']);
        $n = htmlspecialchars($r['plate_type_name']);
        $plateTypes .= "<option value=\"$v\">$n</option>";
    }
    $prjidq  = htmlspecialchars($prjid);
    $sidq    = htmlspecialchars($sid);
    $hlidq   = htmlspecialchars($hlid);
    $psidq   = htmlspecialchars($psid);
    $numhitsq= htmlspecialchars($numhits);
    renderView('hitlist', 'rearray', compact('hlid','psid','numhits','plateTypes','prjidq','sidq','hlidq','psidq','numhitsq'));

} elseif ($path === '/hitlist/rearraystep2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hlid    = $_POST['hlid'] ?? '';
    $psid    = $_POST['psid'] ?? '';
    $psname  = urldecode($_POST['psname'] ?? '');
    $psdescr = urldecode($_POST['psdescr'] ?? '');
    $format  = $_POST['format'] ?? '96';
    $typeid  = $_POST['typeid'] ?? '2';
    $numhits = $_POST['numhits'] ?? '';
    $platetype = 'rearray';
    $sampleRows = dbQuery(
        "SELECT id, name FROM plate_layout_name WHERE plate_format_id = ? AND source_dest = 'source'",
        [$format]
    );
    $sampleLayouts = '';
    foreach ($sampleRows as $r) {
        $v = htmlspecialchars($r['id']);
        $n = htmlspecialchars($r['name']);
        $sampleLayouts .= "<option value=\"$v\">$n</option>";
    }
    $prjidq  = htmlspecialchars($prjid);
    $sidq    = htmlspecialchars($sid);
    $hlidq   = htmlspecialchars($hlid);
    $psidq   = htmlspecialchars($psid);
    $numhitsq= htmlspecialchars($numhits);
    $psnameq = htmlspecialchars($psname);
    $psdescrq= htmlspecialchars($psdescr);
    $formatq = htmlspecialchars($format);
    renderView('hitlist', 'rearraystep2', compact(
        'hlid','psid','psname','psdescr','format','platetype','numhits','sampleLayouts',
        'prjidq','sidq','hlidq','psidq','numhitsq','psnameq','psdescrq','formatq'
    ));

} elseif ($path === '/hitlist/rearrayaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hlid      = $_POST['hlid'] ?? '';
    $psid      = $_POST['psid'] ?? '';
    $numhits   = $_POST['numhits'] ?? '';
    $psname    = urldecode($_POST['psname'] ?? '');
    $psdescr   = urldecode($_POST['psdescr'] ?? '');
    $format    = $_POST['format'] ?? '96';
    $pltlytid  = $_POST['samplelyt'] ?? '';
    $row = dbQuery("SELECT unknown_n FROM plate_layout_name WHERE id = ?", [$pltlytid])[0] ?? [];
    $numUnksPerPlate = (int)($row['unknown_n'] ?? 1);
    $numplates = (int)ceil((int)$numhits / $numUnksPerPlate);
    $newPsRow = dbQuery("SELECT new_plate_set(?, ?, ?, ?, 2, ?, ?, ?, false, 3)",
        [$psdescr, $psname, $numplates, $format, $prjid, $pltlytid, $sid])[0] ?? [];
    $newPsid = (string)(array_values($newPsRow)[0] ?? '');
    dbExec("SELECT rearray_transfer_samples(?, ?, ?)", [$psid, $newPsid, $hlid]);
    redirect("/plateset/getps?id=$prjid");
}
