<?php
require_once __DIR__ . '/db.php';

requireAuth();
$sid = getSid();
$identity = getIdentityForSession($sid);
$group = $identity[2];

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/sessions/getall') {
    $dest = ($group === 'admin') ? 'getall' : 'notadmin';
    $rows = dbQuery(
        "SELECT sessions.sid, person.lnuser, person.usergroup, sessions.expires
         FROM sessions, person, sess_person
         WHERE sessions.sid = sess_person.sid AND person.id = sess_person.person_id"
    );
    $body = '';
    foreach ($rows as $r) {
        $id = htmlspecialchars($r['sid']);
        $lnuser = htmlspecialchars($r['lnuser']);
        $usergroup = htmlspecialchars($r['usergroup']);
        $expires = $r['expires'];
        $expiresTs = strtotime($expires);
        $now = time();
        $expired = ($now - $expiresTs) > 0;
        $expireText = $expired
            ? htmlspecialchars($expires)
            : '<font style="color:red">' . htmlspecialchars($expires) . '</font>';
        $body .= "<tr><td>$id</td><td>$lnuser</td><td>$usergroup</td><td>$expireText</td></tr>";
    }
    renderView('sessions', $dest, compact('body'));
}
