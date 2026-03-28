<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$prjid = getPrjid($sid);
$identity = getIdentityForSession($sid);
$group = $identity[2];

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Helper: build target rows HTML
function prepTrgRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $sys  = htmlspecialchars($r['target_sys_name']);
        $prj  = htmlspecialchars($r['project_id']);
        $name = htmlspecialchars($r['target_name']);
        $descr= htmlspecialchars($r['descr']);
        $accs = htmlspecialchars($r['accs_id']);
        $out .= "<tr><td>$sys</td><td>$prj</td><td>$name</td><td>$descr</td><td>$accs</td></tr>";
    }
    return $out;
}

function prepTrgLytNameRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = $r['id'];
        $prj  = $r['project_id'] !== null ? 'PRJ-' . htmlspecialchars($r['project_id']) : '';
        $sys  = htmlspecialchars($r['target_layout_name_sys_name']);
        $name = htmlspecialchars($r['target_layout_name_name']);
        $descr= htmlspecialchars($r['target_layout_name_desc']);
        $reps = htmlspecialchars($r['reps']);
        $out .= "<tr><td>$prj</td><td><a href=\"gettrglytbyid?id=$id\">$sys</a></td>"
              . "<td>$name</td><td>$descr</td><td>$reps</td></tr>";
    }
    return $out;
}

function prepTrgLytByIdRows($rows) {
    $out = '';
    foreach ($rows as $r) {
        $sys  = htmlspecialchars($r['target_sys_name']);
        $prj  = $r['project_id'] !== null ? 'PRJ-' . htmlspecialchars($r['project_id']) : '';
        $name = htmlspecialchars($r['target_name']);
        $quad = htmlspecialchars($r['quad']);
        $descr= htmlspecialchars($r['descr']);
        $accs = htmlspecialchars($r['accs_id']);
        $out .= "<tr><td>$sys</td><td>$prj</td><td>$name</td><td>$quad</td><td>$descr</td><td>$accs</td></tr>";
    }
    return $out;
}

function extractProjects($rows) {
    $out = '';
    foreach ($rows as $r) {
        $v = htmlspecialchars($r['project_sys_name']);
        $out .= "<option value=\"$v\">$v</option>";
    }
    return $out;
}

function extractTargets($rows) {
    $out = '';
    foreach ($rows as $r) {
        $id   = htmlspecialchars($r['id']);
        $sys  = htmlspecialchars($r['target_sys_name']);
        $name = htmlspecialchars($r['target_name']);
        $out .= "<option value=\"$id\">$sys $name</option>";
    }
    return $out;
}

if ($path === '/target/getall') {
    $rows = dbQuery("SELECT id, target_sys_name, project_id, target_name, descr, accs_id FROM target");
    $body = prepTrgRows($rows);
    renderView('target', 'getall', compact('body'));

} elseif ($path === '/target/gettrglyt') {
    $rows = dbQuery("SELECT id, project_id, target_layout_name_sys_name, target_layout_name_name, target_layout_name_desc, reps FROM target_layout_name");
    $body = prepTrgLytNameRows($rows);
    renderView('target', 'gettrglyt', compact('body'));

} elseif ($path === '/target/gettrglytbyid') {
    $id = $_GET['id'] ?? '';
    $rows = dbQuery(
        "SELECT target.id, target.target_sys_name, target.descr, target_layout_name.project_id,
                target.target_name, target_layout.quad, target_layout_name_sys_name,
                target_layout_name_name, target_layout_name_desc, target_layout_name.reps, target.accs_id
         FROM target_layout_name, target_layout, target
         WHERE target_layout.target_layout_name_id = target_layout_name.id
           AND target_layout.target_id = target.id
           AND target_layout_name.id = ?",
        [$id]
    );
    $trgLytSysName = $rows ? htmlspecialchars($rows[0]['target_layout_name_sys_name']) : '';
    $trgLytName    = $rows ? htmlspecialchars($rows[0]['target_layout_name_name']) : '';
    $trgLytDescr   = $rows ? htmlspecialchars($rows[0]['target_layout_name_desc']) : '';
    $reps          = $rows ? htmlspecialchars($rows[0]['reps']) : '';
    $header = "Targets in $trgLytSysName\nName: $trgLytName\nDescription: $trgLytDescr\nReplication: $reps";
    $body = prepTrgLytByIdRows($rows);
    renderView('target', 'gettrglytbyid', compact('body', 'header', 'trgLytSysName', 'trgLytName', 'trgLytDescr', 'reps'));

} elseif ($path === '/target/addsingle') {
    $prjRows = dbQuery("SELECT project_sys_name FROM project");
    $allProjects = extractProjects($prjRows);
    renderView('target', 'addsingle', compact('allProjects', 'prjid'));

} elseif ($path === '/addsingleaction') {
    $prjName = $_GET['projects'] ?? '';
    $id = substr($prjName, 4); // strip "PRJ-"
    $tname = $_GET['tname'] ?? '';
    $desc  = $_GET['desc'] ?? '';
    $accs  = $_GET['accs'] ?? '';
    dbExec("SELECT new_target(?, ?, ?, ?)", [$id, $tname, $desc, $accs]);
    redirect('/target/getall');

} elseif ($path === '/target/addbulk') {
    renderView('target', 'addbulk', compact('prjid'));

} elseif ($path === '/addbulkaction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = urldecode($_POST['datatransfer'] ?? '');
    $lines = array_slice(explode("\n", $raw), 1); // skip header
    $rows2d = [];
    foreach ($lines as $line) {
        $cols = explode("\t", trim($line));
        if (count($cols) >= 3) $rows2d[] = $cols;
    }
    // Build array string for bulk_target_upload
    $parts = [];
    foreach ($rows2d as $cols) {
        $c0 = addslashes(trim($cols[0]));
        $c1 = addslashes(trim($cols[1]));
        $c2 = isset($cols[2]) ? addslashes(trim($cols[2])) : '';
        $c3 = isset($cols[3]) ? addslashes(trim($cols[3])) : '';
        $parts[] = "{\"$c0\", \"$c1\", \"$c2\", \"$c3\"}";
    }
    $arr = '{' . implode(',', $parts) . '}';
    dbExec("SELECT bulk_target_upload(?)", [$arr]);
    redirect('/target/getall');

} elseif ($path === '/target/addtrglyt') {
    $prjRows = dbQuery("SELECT project_sys_name FROM project");
    $allProjects = extractProjects($prjRows);
    $trgRows = dbQuery("SELECT id, target_sys_name, target_name FROM target");
    $allTargets = extractTargets($trgRows);
    renderView('target', 'addtrglyt', compact('allProjects', 'allTargets', 'prjid'));

} elseif ($path === '/addtrglytaction') {
    $prjName = $_GET['projects'] ?? '';
    $id = substr($prjName, 4);
    $tlytname = $_GET['tlytname'] ?? '';
    $desc  = $_GET['desc'] ?? '';
    $reps  = $_GET['reps'] ?? '1';
    $q1 = $_GET['t1'] ?? '';
    $q2 = ($reps === '2') ? ($_GET['t2'] ?? '') : (($reps === '4') ? $q1 : ($_GET['t2'] ?? ''));
    $q3 = ($reps === '2') ? $q1 : (($reps === '4') ? $q1 : ($_GET['t3'] ?? ''));
    $q4 = ($reps === '2') ? ($_GET['t2'] ?? '') : (($reps === '4') ? $q1 : ($_GET['t4'] ?? ''));
    dbExec("SELECT new_target_layout_name(?, ?, ?, ?, ?, ?, ?, ?)", [$id, $tlytname, $desc, $reps, $q1, $q2, $q3, $q4]);
    redirect('/target/gettrglyt');
}
