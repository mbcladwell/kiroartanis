<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$prjid = getPrjid($sid);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

function getResponseColumn($response) {
    return ['0'=>'bkgrnd_sub','1'=>'norm','2'=>'norm_pos','3'=>'p_enhance'][$response] ?? 'norm';
}

function getThresholdMetricCol($metric) {
    return ['1'=>'mean_pos','2'=>'mean_neg_2_sd','3'=>'mean_neg_3_sd'][$metric] ?? 'mean_neg_3_sd';
}

function prepArRowsNoLink($rows) {
    $out = '';
    foreach ($rows as $r) {
        $arSys  = htmlspecialchars($r['assay_run_sys_name']);
        $arName = htmlspecialchars($r['assay_run_name']);
        $descr  = htmlspecialchars($r['descr']);
        $atName = htmlspecialchars($r['assay_type_name']);
        $lSys   = htmlspecialchars($r['sys_name']);
        $lytId  = substr($lSys, 4);
        $lName  = htmlspecialchars($r['name']);
        $out .= "<tr><td>$arSys</td><td>$arName</td><td>$descr</td><td>$atName</td>"
              . "<td><a href=\"/layout/lytbyid?id=$lytId\">$lSys</a></td><td>$lName</td></tr>";
    }
    return $out;
}

function prepHlForArRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $arSys  = htmlspecialchars($r['assay_run_sys_name']);
        $arName = htmlspecialchars($r['assay_run_name']);
        $atName = htmlspecialchars($r['assay_type_name']);
        $hlSys  = htmlspecialchars($r['hitlist_sys_name']);
        $hlId   = substr($hlSys, 3);
        $hlName = htmlspecialchars($r['hitlist_name']);
        $descr  = htmlspecialchars($r['descr']);
        $nhits  = htmlspecialchars($r['n']);
        $out .= "<tr><td>$arSys</td><td>$arName</td><td>$atName</td>"
              . "<td><a href=\"/hitlist/gethlbyid?id=$hlId\">$hlSys</a></td>"
              . "<td>$hlName</td><td>$descr</td><td>$nhits</td></tr>";
    }
    return $out;
}

function getHitListsForArid($arid) {
    $rows = dbQuery(
        "SELECT assay_run.id, assay_run.assay_run_sys_name, assay_run.assay_run_name,
                assay_type.assay_type_name, hit_list.hitlist_sys_name,
                hit_list.hitlist_name, hit_list.descr, hit_list.n
         FROM assay_run, plate_set, hit_list, assay_type
         WHERE assay_type.id = assay_run.assay_type_id
           AND hit_list.assay_run_id = assay_run.id
           AND assay_run.plate_set_id = plate_set.id
           AND assay_run.id = ?",
        [$arid]
    );
    return prepHlForArRows($rows);
}

// MySQL 8+ supports ROW_NUMBER(); for older MySQL use a variable-based workaround
function getMainDataTableSql($response, $arid) {
    $col = getResponseColumn($response);
    return "SELECT ROW_NUMBER() OVER (ORDER BY assay_result.$col DESC) AS rn,
                   assay_result.$col AS val, plate_layout.well_type_id
            FROM assay_run, assay_result
            JOIN plate_layout ON (assay_result.well = plate_layout.well_by_col)
            WHERE assay_result.assay_run_id = assay_run.id
              AND plate_layout.plate_layout_name_id = assay_run.plate_layout_name_id
              AND assay_run.id = $arid";
}

function getHitsTableSql($response, $threshold, $arid) {
    $col = getResponseColumn($response);
    return "SELECT ROW_NUMBER() OVER (ORDER BY assay_result.$col DESC) AS rn,
                   assay_result.$col AS val, plate_layout.well_type_id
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
              AND assay_result.$col > $threshold
              AND assay_run.id = $arid";
}

// Build SVG scatter plot data string (tab-separated: index\tvalue\tcolor)
function prepArForG($rows) {
    $colorMap = ['1'=>'#000000','2'=>'#00ff00','3'=>'#ff0000','4'=>'#969696'];
    $lines = [];
    foreach ($rows as $r) {
        $idx   = $r['rn'];
        $val   = $r['val'];
        $color = $colorMap[$r['well_type_id']] ?? '#000000';
        $lines[] = "$idx\t$val\t$color";
    }
    return implode("\n", $lines);
}

// Minimal inline SVG scatter plot (replaces gnuplot)
function makeScatterPlotSvg($response, $metric, $threshold, $nrows, $numHits, $dataBody) {
    $points = '';
    $lines  = explode("\n", trim($dataBody));
    $maxY   = 0;
    $parsed = [];
    foreach ($lines as $line) {
        $cols = explode("\t", $line);
        if (count($cols) < 3) continue;
        $x = (float)$cols[0];
        $y = (float)$cols[1];
        $c = htmlspecialchars($cols[2]);
        if ($y > $maxY) $maxY = $y;
        $parsed[] = compact('x','y','c');
    }
    if (!$parsed || $nrows == 0 || $maxY == 0) return '<p>No plot data.</p>';
    $w = 600; $h = 300; $pad = 40;
    $scaleX = ($w - 2*$pad) / $nrows;
    $scaleY = ($h - 2*$pad) / $maxY;
    foreach ($parsed as $p) {
        $px = $pad + $p['x'] * $scaleX;
        $py = $h - $pad - $p['y'] * $scaleY;
        $points .= "<circle cx=\"$px\" cy=\"$py\" r=\"2\" fill=\"{$p['c']}\" />";
    }
    // threshold line
    $ty = $h - $pad - $threshold * $scaleY;
    $thLine = "<line x1=\"$pad\" y1=\"$ty\" x2=\"" . ($w-$pad) . "\" y2=\"$ty\" stroke=\"blue\" stroke-dasharray=\"4\"/>";
    return "<svg width=\"$w\" height=\"$h\" xmlns=\"http://www.w3.org/2000/svg\">"
         . "<rect width=\"$w\" height=\"$h\" fill=\"white\" stroke=\"#ccc\"/>"
         . $points . $thLine
         . "<text x=\"" . ($w/2) . "\" y=\"" . ($h-5) . "\" text-anchor=\"middle\" font-size=\"11\">Rank ($nrows total, $numHits hits)</text>"
         . "</svg>";
}

function prepAlldataRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $cols = array_map('htmlspecialchars', array_values($r));
        $out .= '<tr>' . implode('', array_map(fn($c) => "<td>$c</td>", $cols)) . '</tr>';
    }
    return $out;
}

if ($path === '/assayrun/getarid') {
    $arid     = $_GET['arid'] ?? '';
    $response = '1';
    $metric   = '3';
    $metricCol= getThresholdMetricCol($metric);
    $thRow    = dbQuery("SELECT $metricCol AS tval FROM assay_run_stats WHERE response_type = ? AND assay_run_id = ?", [$response, $arid]);
    $threshold    = $thRow ? (float)$thRow[0]['tval'] : 0;
    $thresholdstr = (string)$threshold;
    $arRows   = dbQuery(
        "SELECT assay_run.id, assay_run.assay_run_sys_name, assay_run.assay_run_name,
                assay_run.descr, assay_type.assay_type_name,
                plate_layout_name.sys_name, plate_layout_name.name
         FROM assay_run, assay_type, plate_layout_name
         WHERE assay_run.plate_layout_name_id = plate_layout_name.id
           AND assay_run.assay_type_id = assay_type.id
           AND assay_run.id = ?",
        [$arid]
    );
    $body     = prepArRowsNoLink($arRows);
    $dataRows = dbQuery(getMainDataTableSql($response, (int)$arid));
    $nrows    = count($dataRows);
    $dataBody = prepArForG($dataRows);
    $hitRows  = dbQuery(getHitsTableSql($response, $thresholdstr, (int)$arid));
    $numHits  = (string)count($hitRows);
    $outfile2 = makeScatterPlotSvg($response, $metric, $threshold, $nrows, $numHits, $dataBody);
    $hitLists = getHitListsForArid($arid);
    $hitListsEncode = $hitLists ? htmlspecialchars($hitLists) : '';
    $aridq        = htmlspecialchars($arid);
    $responseq    = htmlspecialchars($response);
    $thresholdq   = htmlspecialchars($thresholdstr);
    $metricq      = htmlspecialchars($metric);
    $bodyEncodeq  = htmlspecialchars($body);
    $hitListsEncodeq = $hitListsEncode ? htmlspecialchars($hitListsEncode) : '';
    renderView('assayrun', 'getarid', compact(
        'arid','body','outfile2','hitLists','aridq','responseq','thresholdq',
        'metricq','bodyEncodeq','hitListsEncodeq'
    ));

} elseif ($path === '/assayrun/replot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arid         = trim($_POST['arid'] ?? '');
    $bodyEncode   = urldecode($_POST['bodyencode'] ?? '');
    $hitListsEncode= urldecode($_POST['hitlistsencode'] ?? '');
    $body         = htmlspecialchars_decode($bodyEncode);
    $hitLists     = htmlspecialchars_decode($hitListsEncode);
    $response     = trim($_POST['response'] ?? '1');
    $manthreshold = trim($_POST['manthreshold'] ?? '');
    $manFlag      = $manthreshold !== '';
    $metric       = $manFlag ? '4' : trim($_POST['threshold'] ?? '3');
    if ($manFlag) {
        $thresholdstr = $manthreshold;
    } else {
        $metricCol = getThresholdMetricCol($metric);
        $thRow = dbQuery("SELECT $metricCol AS tval FROM assay_run_stats WHERE response_type = ? AND assay_run_id = ?", [$response, $arid]);
        $thresholdstr = $thRow ? (string)$thRow[0]['tval'] : '0';
    }
    $threshold = (float)$thresholdstr;
    $dataRows  = dbQuery(getMainDataTableSql($response, (int)$arid));
    $nrows     = count($dataRows);
    $dataBody  = prepArForG($dataRows);
    $hitRows   = dbQuery(getHitsTableSql($response, $thresholdstr, (int)$arid));
    $numHits   = (string)count($hitRows);
    $outfile2  = makeScatterPlotSvg($response, $metric, $threshold, $nrows, $numHits, $dataBody);
    $aridq         = htmlspecialchars($arid);
    $responseq     = htmlspecialchars($response);
    $thresholdq    = htmlspecialchars($thresholdstr);
    $numhitsq      = htmlspecialchars($numHits);
    $bodyEncodeq   = htmlspecialchars($bodyEncode);
    $hitListsEncodeq = htmlspecialchars($hitListsEncode);
    renderView('assayrun', 'replot', compact(
        'arid','body','outfile2','hitLists','aridq','responseq','thresholdq',
        'numhitsq','bodyEncodeq','hitListsEncodeq'
    ));

} elseif ($path === '/assayrun/getalldata' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $arid = trim($_POST['arid'] ?? '');
    // MySQL equivalent of the PostgreSQL get_all_data_for_assay_run() function
    $rows = dbQuery("SELECT * FROM get_all_data_for_assay_run(?)", [$arid]);
    $body = prepAlldataRows($rows);
    $aridq = htmlspecialchars($arid);
    renderView('assayrun', 'getalldata', compact('body', 'arid', 'aridq'));
}
