<?php
require __DIR__ . '/lib/db.php';

$err = null;
$team = null;
$codeMsg = null;
$codeErr = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signin'])) {
    $code = trim($_POST['code'] ?? '');
    $pw   = $_POST['password'] ?? '';
    if ($code === '' || $pw === '') {
        $err = 'Enter your code and password.';
    } else {
        $st = db()->prepare(
            'SELECT m.code, m.full_name, t.id AS team_id, t.password_hash
               FROM team_members m JOIN teams t ON t.id = m.team_id
              WHERE m.code = ? LIMIT 1'
        );
        $st->execute([$code]);
        $row = $st->fetch();
        if (!$row || !password_verify($pw, $row['password_hash'])) {
            $err = 'Invalid code or team password.';
        } else {
            $_SESSION['student_code']    = $row['code'];
            $_SESSION['student_name']    = $row['full_name'];
            $_SESSION['student_team_id'] = (int)$row['team_id'];
            header('Location: ' . BASE_URL . '/result.php'); exit;
        }
    }
}

if (isset($_GET['logout'])) {
    unset($_SESSION['student_code'], $_SESSION['student_team_id'], $_SESSION['student_name']);
    header('Location: ' . BASE_URL . '/result.php'); exit;
}

// A signed-in student updates their own student ID (team_members.code).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_code']) && !empty($_SESSION['student_code'])) {
    $newCode = trim($_POST['new_code'] ?? '');
    $oldCode = (string)$_SESSION['student_code'];
    $tid     = (int)$_SESSION['student_team_id'];
    if ($newCode === '' || mb_strlen($newCode) > 50) {
        $codeErr = 'Enter a valid student ID (1–50 characters).';
    } elseif ($newCode === $oldCode) {
        $codeErr = 'New ID is the same as your current one.';
    } else {
        $chk = db()->prepare('SELECT 1 FROM team_members WHERE code = ? LIMIT 1');
        $chk->execute([$newCode]);
        if ($chk->fetchColumn()) {
            $codeErr = 'That student ID is already taken.';
        } else {
            try {
                $upd = db()->prepare('UPDATE team_members SET code = ? WHERE code = ? AND team_id = ?');
                $upd->execute([$newCode, $oldCode, $tid]);
                if ($upd->rowCount()) {
                    $_SESSION['student_code'] = $newCode;
                    log_activity($tid, 'student', $_SESSION['student_name'] ?? $newCode, 'student_id_changed',
                        'Student ID changed from ' . $oldCode . ' to ' . $newCode . '.');
                    header('Location: ' . BASE_URL . '/result.php?id_changed=1#me'); exit;
                }
                $codeErr = 'Could not update your student ID. Please sign in again.';
            } catch (PDOException $e) {
                $codeErr = ($e->getCode() === '23000')
                    ? 'That student ID is already taken.'
                    : 'Database error while updating your ID.';
            }
        }
    }
}

// Post a new chat message from a signed-in student (with optional file uploads)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['msg']) && !empty($_SESSION['student_team_id'])) {
    $body = trim($_POST['body'] ?? '');
    $hasFiles = !empty($_FILES['files']['name'][0]);
    if ($body !== '' || $hasFiles) {
        $tid = (int)$_SESSION['student_team_id'];
        $name = $_SESSION['student_name'] ?? $_SESSION['student_code'] ?? 'Student';
        $ins = db()->prepare(
            'INSERT INTO team_messages (team_id, sender_type, sender_name, body) VALUES (?,?,?,?)'
        );
        $ins->execute([$tid, 'student', $name, $body]);
        $mid = (int)db()->lastInsertId();
        $n = save_message_files($mid, $_FILES['files'] ?? null);
        log_activity($tid, 'student', $name, 'message_sent',
            ($body !== '' ? 'New message' : 'Sent attachment') . ($n > 0 ? " ($n file" . ($n>1?'s':'') . ' attached)' : ''));
    }
    header('Location: ' . BASE_URL . '/result.php#chat'); exit;
}

if (!empty($_SESSION['student_team_id'])) {
    $st = db()->prepare(
        'SELECT t.id, t.team_name, t.description, t.video_url, t.template_url, t.status, t.feedback,
                (SELECT COUNT(*) FROM team_professors tp WHERE tp.team_id = t.id) AS assigned_count
           FROM teams t WHERE t.id = ?'
    );
    $st->execute([$_SESSION['student_team_id']]);
    $team = $st->fetch();
    if ($team) {
        $team['professors'] = team_professors_list((int)$team['id']);
        $ms = db()->prepare('SELECT code, full_name, email, program FROM team_members WHERE team_id = ?');
        $ms->execute([$team['id']]);
        $team['team_members'] = $ms->fetchAll();
        $msg = db()->prepare('SELECT * FROM team_messages WHERE team_id = ? ORDER BY created_at ASC');
        $msg->execute([$team['id']]);
        $msgs = $msg->fetchAll();
        $msgIds = array_column($msgs, 'id');
        $filesByMsg = [];
        if ($msgIds) {
            $in = implode(',', array_map('intval',$msgIds));
            foreach (db()->query("SELECT * FROM message_files WHERE message_id IN ($in)") as $f)
                $filesByMsg[$f['message_id']][] = $f;
        }
        foreach ($msgs as &$m) $m['files'] = $filesByMsg[$m['id']] ?? [];
        unset($m);
        $team['messages'] = $msgs;
        $act = db()->prepare('SELECT * FROM team_activity WHERE team_id = ? ORDER BY created_at DESC');
        $act->execute([$team['id']]);
        $team['activity'] = $act->fetchAll();
    }
}

$pageTitle = 'Check Result';
include __DIR__ . '/partials/layout_top.php';

function render_progress(array $team): void {
    $p = team_progress($team);
    $steps = [
        1 => 'Submitted',
        2 => 'Assigned',
        3 => 'Under Review',
        4 => 'Decision',
    ];
    ?>
    <div class="progress">
      <div class="bar"><span style="width:<?= $p['percent'] ?>%"></span></div>
      <div class="label"><span>Application progress</span><span><?= htmlspecialchars($p['label']) ?></span></div>
      <div class="progress-steps">
        <?php foreach ($steps as $i => $name):
          $cls = $i < $p['step'] ? 'done' : ($i === $p['step'] ? 'current' : '');
        ?>
          <div class="ps <?= $cls ?>"><div class="dot"><?= $i ?></div><?= $name ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}
?>
<div class="card" style="max-width:760px;margin:30px auto">
<?php if ($team): ?>
  <h1><?= htmlspecialchars($team['team_name']) ?></h1>
  <p class="muted">Signed in as <b><?= htmlspecialchars($_SESSION['student_code']) ?></b> · <a href="?logout=1">sign out</a></p>

  <?php $status = $team['status'] ?? 'pending'; ?>
  <p>Status: <span class="badge <?= htmlspecialchars($status) ?>"><?= str_replace('_',' ', $status) ?></span></p>

  <?php if (!empty($team['professors'])): ?>
    <p class="muted">Reviewer<?= count($team['professors']) > 1 ? 's' : '' ?>:
      <?php $names = array_map(fn($p) => htmlspecialchars($p['full_name']), $team['professors']); ?>
      <?= implode(', ', $names) ?>
    </p>
  <?php endif; ?>

  <?php render_progress($team); ?>

  <?php if (!empty($_GET['id_changed'])): ?>
    <div class="alert ok">Your student ID has been updated. Use it next time you sign in.</div>
  <?php endif; ?>

  <details id="me" class="info-block" style="margin-top:14px" <?= $codeErr ? 'open' : '' ?>>
    <summary><b>Change my Student ID</b></summary>
    <p class="muted" style="margin-top:8px">Update the student ID linked to your account. Each ID must be unique across all teams.</p>
    <?php if ($codeErr): ?><div class="alert err"><?= htmlspecialchars($codeErr) ?></div><?php endif; ?>
    <form method="post" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">
      <input type="hidden" name="change_code" value="1">
      <div style="flex:1;min-width:220px">
        <label>New Student ID</label>
        <input name="new_code" maxlength="50" required>
      </div>
      <button class="btn" type="submit">Save new ID</button>
    </form>
  </details>

  <h3>Project</h3>
  <p><?= nl2br(htmlspecialchars($team['description'])) ?></p>
  <?php if (!empty($team['video_url'])): ?>
    <p><a href="<?= htmlspecialchars($team['video_url']) ?>" target="_blank">Pitch video ↗</a></p>
  <?php endif; ?>
  <?php if (!empty($team['template_url'])): ?>
    <p><a href="<?= htmlspecialchars($team['template_url']) ?>" target="_blank">Submitted template ↗</a></p>
  <?php endif; ?>

  <?php if (!empty($team['feedback'])): ?>
    <h3>Reviewer Feedback</h3>
    <div class="alert <?= $status === 'approved' ? 'ok' : ($status === 'rejected' ? 'err' : '') ?>">
      <?= nl2br(htmlspecialchars($team['feedback'])) ?>
    </div>
  <?php endif; ?>

  <h3>Team Members</h3>
  <table>
    <tr><th>Student ID</th><th>Student Name</th><th>Student Email</th><th>Program</th></tr>
    <?php foreach (($team['team_members'] ?? []) as $m): ?>
      <tr>
        <td><?= htmlspecialchars($m['code']) ?></td>
        <td><?= htmlspecialchars($m['full_name']) ?></td>
        <td><?= htmlspecialchars($m['email']) ?></td>
        <td><?= htmlspecialchars($m['program']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h3 id="chat" style="margin-top:24px">Conversation with reviewer</h3>
  <div class="thread">
    <?php if (empty($team['messages'])): ?>
      <div class="empty">No messages yet. Use the box below to ask a question or send updates to your reviewer.</div>
    <?php else: foreach ($team['messages'] as $m): ?>
      <div class="msg <?= htmlspecialchars($m['sender_type']) ?>">
        <div class="meta"><?= htmlspecialchars($m['sender_name']) ?> · <?= htmlspecialchars($m['created_at']) ?></div>
        <?php if ($m['body'] !== ''): ?><div><?= nl2br(htmlspecialchars($m['body'])) ?></div><?php endif; ?>
        <?php if (!empty($m['files'])): ?>
          <div class="attachments">
            <?php foreach ($m['files'] as $f): ?>
              <a class="attach" href="<?= BASE_URL ?>/assets/uploads/messages/<?= htmlspecialchars($f['stored_name']) ?>" target="_blank">
                📎 <?= htmlspecialchars($f['original_name']) ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>
  <form method="post" class="thread-form" enctype="multipart/form-data">
    <input type="hidden" name="msg" value="1">
    <div style="flex:1;display:flex;flex-direction:column;gap:8px">
      <textarea name="body" placeholder="Write a message to your reviewer..."></textarea>
      <input type="file" name="files[]" multiple>
    </div>
    <button class="btn" type="submit">Send</button>
  </form>

  <h3 style="margin-top:24px">Activity log</h3>
  <ul class="timeline">
    <?php if (empty($team['activity'])): ?>
      <li class="muted">No activity recorded yet.</li>
    <?php else: foreach ($team['activity'] as $a): ?>
      <li>
        <span class="when"><?= htmlspecialchars($a['created_at']) ?></span>
        <span class="actor"><?= htmlspecialchars($a['actor_name'] ?? ucfirst($a['actor_type'])) ?></span>
        <span class="what"><?= htmlspecialchars(str_replace('_',' ',$a['action'])) ?></span>
        <?php if ($a['details']): ?><div class="details muted"><?= htmlspecialchars($a['details']) ?></div><?php endif; ?>
      </li>
    <?php endforeach; endif; ?>
  </ul>
<?php else: ?>
  <h1>Check Your Result</h1>
  <p class="muted">Enter your student code and your team's password.</p>
  <?php if (!empty($_GET['registered'])): ?>
    <div class="alert ok">Team registered successfully. Any member can now sign in with their code and the team password.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['reset'])): ?>
    <div class="alert ok">Team password updated. Sign in with your student code and the new password.</div>
  <?php endif; ?>
  <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="signin" value="1">
    <label>Student Code</label><input name="code" required autofocus>
    <label>Team Password</label><input name="password" type="password" required>
    <div class="actions" style="justify-content:space-between;align-items:center">
      <a href="<?= BASE_URL ?>/forgot_password.php" class="muted" style="text-decoration:underline">Forgot team password?</a>
      <button class="btn" type="submit">Sign in</button>
    </div>
  </form>
<?php endif; ?>
</div>
<?php include __DIR__ . '/partials/layout_bottom.php'; ?>
