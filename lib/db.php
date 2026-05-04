<?php
require_once __DIR__ . '/../config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Database connection failed</title>';
        echo '<div style="max-width:640px;margin:60px auto;font-family:system-ui,sans-serif;padding:24px;border:1px solid #eee;border-radius:12px">';
        echo '<h1 style="color:#0a1f5c">Database connection failed</h1>';
        echo '<p>The app could not connect to MySQL. Fix the credentials in <code>config.php</code> (or create <code>config.local.php</code> with the correct values) and reload.</p>';
        echo '<p style="color:#555;font-size:13px"><b>Host:</b> ' . htmlspecialchars(DB_HOST) . '<br>';
        echo '<b>Database:</b> ' . htmlspecialchars(DB_NAME) . '<br>';
        echo '<b>User:</b> ' . htmlspecialchars(DB_USER) . '</p>';
        echo '<pre style="background:#fdf2f2;border:1px solid #f5c2c2;padding:12px;border-radius:8px;color:#7a0e08;white-space:pre-wrap">';
        echo htmlspecialchars($e->getMessage());
        echo '</pre></div>';
        exit;
    }
    return $pdo;
}

function staff_signin(string $email, string $password): bool {
    $st = db()->prepare('SELECT * FROM staff WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $row = $st->fetch();
    if (!$row || !password_verify($password, $row['password_hash'])) return false;
    unset($row['password_hash']);
    $_SESSION['staff'] = $row;
    return true;
}

function staff_signout(): void {
    unset($_SESSION['staff']);
    session_destroy();
}

function current_staff(): ?array {
    return $_SESSION['staff'] ?? null;
}

/**
 * Append a row to the team activity log.
 */
function log_activity(int $teamId, string $actorType, ?string $actorName, string $action, ?string $details = null): void {
    $st = db()->prepare(
        'INSERT INTO team_activity (team_id, actor_type, actor_name, action, details) VALUES (?,?,?,?,?)'
    );
    $st->execute([$teamId, $actorType, $actorName, $action, $details]);
}

/**
 * Save uploaded files for a message and insert the message_files rows.
 * $files is the entire $_FILES['files'] array (or null).
 */
function save_message_files(int $messageId, ?array $files): int {
    if (!$files || empty($files['name'])) return 0;
    $dir = __DIR__ . '/../assets/uploads/messages';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $allowedExt = ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','png','jpg','jpeg','gif','webp','zip','mp4','mov','webm'];
    $maxBytes = 50 * 1024 * 1024; // 50 MB per file
    $ins = db()->prepare(
        'INSERT INTO message_files (message_id, original_name, stored_name, mime_type, size_bytes) VALUES (?,?,?,?,?)'
    );
    $count = 0;
    $names = (array)$files['name'];
    foreach ($names as $i => $orig) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        if (($files['size'][$i] ?? 0) > $maxBytes) continue;
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) continue;
        $stored = bin2hex(random_bytes(8)) . '.' . $ext;
        if (move_uploaded_file($files['tmp_name'][$i], $dir . '/' . $stored)) {
            $ins->execute([
                $messageId, substr($orig, 0, 255), $stored,
                $files['type'][$i] ?? null, $files['size'][$i] ?? null
            ]);
            $count++;
        }
    }
    return $count;
}

/**
 * Return [id, full_name, email] of every professor currently assigned to a team.
 */
function team_professors_list(int $teamId): array {
    $st = db()->prepare(
        'SELECT s.id, s.full_name, s.email
           FROM team_professors tp JOIN staff s ON s.id = tp.professor_id
          WHERE tp.team_id = ? ORDER BY s.full_name'
    );
    $st->execute([$teamId]);
    return $st->fetchAll();
}

/**
 * Return the IDs (as ints) of every professor currently assigned to a team.
 */
function team_professor_ids(int $teamId): array {
    $st = db()->prepare('SELECT professor_id FROM team_professors WHERE team_id = ?');
    $st->execute([$teamId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Compute application progress for a team.
 * Returns ['step'=>1..4, 'percent'=>0..100, 'label'=>string].
 * Reads $team['assigned_count'] (preferred). Falls back to legacy
 * $team['assigned_professor_id'] for older callers.
 */
function team_progress(array $team): array {
    $status = $team['status'] ?? 'pending';
    $assigned = !empty($team['assigned_count']) || !empty($team['assigned_professor_id']);
    if ($status === 'approved' || $status === 'rejected') {
        return ['step' => 4, 'percent' => 100, 'label' => 'Decision: ' . strtoupper($status)];
    }
    if ($status === 'reviewing' || $status === 'needs_info') {
        return ['step' => 3, 'percent' => 70,
                'label' => $status === 'needs_info' ? 'Awaiting more info from your team' : 'Under review'];
    }
    if ($assigned) {
        return ['step' => 2, 'percent' => 45, 'label' => 'Assigned to a reviewer'];
    }
    return ['step' => 1, 'percent' => 18, 'label' => 'Submitted — waiting for assignment'];
}

function require_login(?string $role = null): void {
    if (empty($_SESSION['staff'])) {
        header('Location: ' . BASE_URL . '/staff.php'); exit;
    }
    if ($role && ($_SESSION['staff']['role'] ?? null) !== $role) {
        http_response_code(403); exit('Forbidden — wrong role.');
    }
}
