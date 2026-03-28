<?php
require_once __DIR__ . '/db.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/utilities/login') {
    $version = defined('LN_VERSION') ? LN_VERSION : '1.0';
    renderView('utilities', 'login', compact('version'));

} elseif ($path === '/utilities/menu') {
    requireAuth();
    $sid = getSid();
    $prjid = getPrjid($sid);
    $identity = getIdentityForSession($sid);
    $username = $identity[1];
    $group = $identity[2];
    $dest = ($group === 'admin') ? 'menu' : 'notadmin';
    renderView('utilities', $dest, compact('username', 'group'));

} elseif ($path === '/utilities/register') {
    requireAuth();
    $sid = getSid();
    $prjid = getPrjid($sid);
    $identity = getIdentityForSession($sid);
    $group = $identity[2];
    $rows = dbQuery("SELECT cust_id FROM config WHERE id = 1");
    $custId = $rows ? $rows[0]['cust_id'] : '';
    if (empty($custId)) {
        $dest = ($group === 'admin') ? 'register' : 'notadmin';
        renderView('utilities', $dest, []);
    } else {
        $row = dbQuery("SELECT cust_id, cust_key, cust_email, version FROM config WHERE id = 1")[0];
        $alltext = "Customer ID:&nbsp;" . htmlspecialchars($row['cust_id']) . "\n\n"
                 . "Registration key:&nbsp;" . htmlspecialchars($row['cust_key']) . "\n\n"
                 . "Email:&nbsp;" . htmlspecialchars($row['cust_email']) . "\n\n"
                 . "Version:&nbsp;" . htmlspecialchars($row['version']);
        renderView('utilities', 'isreg', compact('alltext'));
    }

} elseif ($path === '/registeraction' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAuth();
    $sid = getSid();
    $custId = trim($_POST['custid'] ?? '');
    $custKey = trim($_POST['custkey'] ?? '');
    $email = trim($_POST['email'] ?? '');
    // Validate key (stub — implement validate_key logic as needed)
    $validKey = !empty($custId) && !empty($custKey) && !empty($email);
    if ($validKey) {
        dbExec(
            "UPDATE config SET cust_id = ?, cust_key = ?, cust_email = ? WHERE id = 1",
            [$custId, $custKey, $email]
        );
        $row = dbQuery("SELECT cust_id, cust_key, cust_email, version FROM config WHERE id = 1")[0];
        $alltext = "Customer ID:&nbsp;" . htmlspecialchars($row['cust_id']) . "\n\n"
                 . "Registration key:&nbsp;" . htmlspecialchars($row['cust_key']) . "\n\n"
                 . "Email:&nbsp;" . htmlspecialchars($row['cust_email']) . "\n\n"
                 . "Version:&nbsp;" . htmlspecialchars($row['version']);
        renderView('utilities', 'isreg', compact('alltext'));
    } else {
        renderView('utilities', 'failreg', []);
    }

} elseif ($path === '/utilities/help') {
    $topic = $_GET['topic'] ?? '';
    redirect("../limsn/$topic/index.html");
}
