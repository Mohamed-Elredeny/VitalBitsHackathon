<?php
/**
 * Diagnostic page — visit this ONCE from your browser to find out what's missing
 * or misconfigured on a host. DELETE this file after you're done (security).
 *
 *   https://your-host/aiu/drEssam/diag.php
 */

require __DIR__ . '/lib/db.php';

header('Content-Type: text/html; charset=utf-8');

$rows = [];
function check(string $what, callable $test, string $fix = ''): array {
    try {
        [$ok, $detail] = $test();
    } catch (Throwable $e) {
        $ok = false; $detail = $e->getMessage();
    }
    return ['what' => $what, 'ok' => $ok, 'detail' => $detail, 'fix' => $fix];
}

// 1. DB connection
$rows[] = check('Database connection', function () {
    $v = db()->query('SELECT VERSION() AS v')->fetch();
    return [true, 'Connected — MySQL/MariaDB ' . $v['v']];
});

// 2. Required tables
$required = ['staff','teams','team_members','team_messages','team_activity','message_files'];
$have = [];
foreach (db()->query('SHOW TABLES') as $r) $have[] = array_values($r)[0];
foreach ($required as $t) {
    $rows[] = check("Table `$t`",
        function () use ($t, $have) {
            return [in_array($t, $have, true), in_array($t, $have, true) ? 'exists' : 'MISSING'];
        },
        $t === 'team_activity' || $t === 'message_files'
            ? 'Run the CREATE TABLE for this table from README.md.' : 'Re-import sql/schema.sql'
    );
}

// 3. Required columns on teams
$cols = [];
foreach (db()->query("SHOW COLUMNS FROM teams") as $c) $cols[] = $c['Field'];
foreach (['template_url','video_url','status','feedback','assigned_professor_id','password_hash'] as $c) {
    $rows[] = check("teams.$c column",
        function () use ($c, $cols) {
            return [in_array($c, $cols, true), in_array($c, $cols, true) ? 'present' : 'MISSING'];
        },
        $c === 'template_url'
            ? 'ALTER TABLE teams ADD COLUMN template_url VARCHAR(500) DEFAULT NULL AFTER video_url;' : ''
    );
}

// 4. Uploads folder writable
$up = __DIR__ . '/assets/uploads';
$rows[] = check('assets/uploads writable',
    function () use ($up) {
        if (!is_dir($up)) return [false, 'Folder does not exist: ' . $up];
        if (!is_writable($up)) return [false, 'Not writable by PHP: ' . $up];
        $probe = $up . '/_probe_' . bin2hex(random_bytes(4)) . '.txt';
        $ok = @file_put_contents($probe, 'ok');
        if ($ok !== false) @unlink($probe);
        return [$ok !== false, $ok !== false ? 'writable ('.realpath($up).')' : 'file_put_contents failed'];
    },
    'chmod 775 assets/uploads   (or 755 with proper ownership)'
);

// 5. PHP upload limits
$rows[] = check('PHP upload limits', function () {
    $u = ini_get('upload_max_filesize');
    $p = ini_get('post_max_size');
    $ok = preg_match('/^(\d+)M/', $u, $m1) && (int)$m1[1] >= 20;
    return [(bool)$ok, "upload_max_filesize=$u · post_max_size=$p   (need ≥ 20M)"];
}, 'Set upload_max_filesize=25M and post_max_size=30M in php.ini or .htaccess');

// 6. BASE_URL sanity
$rows[] = check('BASE_URL resolution', function () {
    return [BASE_URL !== '', 'BASE_URL = "' . BASE_URL . '"'];
});

// 7. Admin account present
$rows[] = check('At least one admin exists', function () {
    $n = (int)db()->query("SELECT COUNT(*) FROM staff WHERE role='admin'")->fetchColumn();
    return [$n > 0, "$n admin(s)"];
});

$okCount   = count(array_filter($rows, fn($r) => $r['ok']));
$failCount = count($rows) - $okCount;
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>Diag · VitalBits</title>
<style>
  body{font:15px/1.5 system-ui,Segoe UI,sans-serif;background:#f4f6fb;color:#0e1a2e;margin:0;padding:40px 20px}
  .box{max-width:900px;margin:0 auto;background:#fff;border:1px solid #0002;border-radius:14px;padding:24px 28px;box-shadow:0 24px 70px -32px #0002}
  h1{margin:0 0 8px;color:#0a1f5c}
  .sum{margin:10px 0 20px;font-weight:600}
  .ok{color:#1f8a55}.bad{color:#c41a12}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{padding:10px 8px;text-align:left;border-bottom:1px solid #0001;vertical-align:top}
  th{font-size:12px;text-transform:uppercase;color:#5a6c87;letter-spacing:.5px}
  code{font:13px ui-monospace,Consolas,monospace;background:#f4f6fb;padding:1px 6px;border-radius:6px}
  .fix{color:#5a6c87;font-size:13px;margin-top:4px}
  .warn{background:#fff5f4;border:1px solid #c41a1244;border-radius:10px;padding:10px 14px;margin-top:16px;color:#7a0e08}
</style></head>
<body><div class="box">
  <h1>VitalBits Diagnostics</h1>
  <p class="sum">
    <span class="ok"><?= $okCount ?> OK</span> · <span class="<?= $failCount?'bad':'ok' ?>"><?= $failCount ?> failing</span>
    · PHP <?= PHP_VERSION ?>
  </p>
  <table>
    <tr><th style="width:50px"></th><th>Check</th><th>Detail</th></tr>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><span class="<?= $r['ok']?'ok':'bad' ?>" style="font-size:20px"><?= $r['ok']?'✓':'✗' ?></span></td>
        <td><b><?= htmlspecialchars($r['what']) ?></b>
            <?php if (!$r['ok'] && $r['fix']): ?><div class="fix">Fix: <code><?= htmlspecialchars($r['fix']) ?></code></div><?php endif; ?>
        </td>
        <td><?= htmlspecialchars($r['detail']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <div class="warn"><b>Delete this file</b> (<code>diag.php</code>) after you've fixed any issues — it exposes host details.</div>
</div></body></html>
