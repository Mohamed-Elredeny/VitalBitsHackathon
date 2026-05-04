<?php
require __DIR__ . '/../lib/db.php';
require_login('professor');

$me  = current_staff();
$tid = (int)($_GET['id'] ?? $_POST['team_id'] ?? 0);

if (!$tid) { header('Location: ' . BASE_URL . '/professor/dashboard.php'); exit; }

// Make sure this team is assigned to the signed-in professor.
$own = db()->prepare('SELECT 1 FROM team_professors WHERE team_id = ? AND professor_id = ?');
$own->execute([$tid, $me['id']]);
if (!$own->fetchColumn()) {
    http_response_code(403);
    $pageTitle = 'Not allowed';
    include __DIR__ . '/../partials/layout_top.php';
    echo '<div class="card"><h1>Not allowed</h1><p class="muted">This team is not assigned to you.</p>'
       . '<p><a class="btn ghost" href="' . BASE_URL . '/professor/dashboard.php">← Back to assigned teams</a></p></div>';
    include __DIR__ . '/../partials/layout_bottom.php';
    exit;
}

// Status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_status'])) {
    $status = $_POST['set_status'] ?? '';
    $fb     = trim($_POST['feedback'] ?? '');
    if (in_array($status, ['reviewing','needs_info','approved','rejected'], true)) {
        // Ownership was verified above — limit to id is enough.
        $upd = db()->prepare(
            'UPDATE teams SET status = ?, feedback = ?, reviewed_at = NOW() WHERE id = ?'
        );
        $upd->execute([$status, $fb, $tid]);
        if ($upd->rowCount()) {
            log_activity($tid, 'professor', $me['full_name'], 'status_changed',
                'Status set to ' . strtoupper(str_replace('_',' ',$status)) . ($fb !== '' ? ' — feedback updated.' : ''));
        }
    }
    header('Location: ' . BASE_URL . '/professor/team.php?id=' . $tid); exit;
}

// Send a message (with optional attachments)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['msg'])) {
    $body = trim($_POST['body'] ?? '');
    if ($body !== '' || !empty($_FILES['files']['name'][0])) {
        $ins = db()->prepare(
            'INSERT INTO team_messages (team_id, sender_type, sender_name, body) VALUES (?,?,?,?)'
        );
        $ins->execute([$tid, 'professor', $me['full_name'], $body]);
        $mid = (int)db()->lastInsertId();
        $n = save_message_files($mid, $_FILES['files'] ?? null);
        log_activity($tid, 'professor', $me['full_name'], 'message_sent',
            ($body !== '' ? 'New message' : 'Sent attachment') . ($n > 0 ? " ($n file" . ($n>1?'s':'') . ' attached)' : ''));
    }
    header('Location: ' . BASE_URL . '/professor/team.php?id=' . $tid . '#chat'); exit;
}

$st = db()->prepare(
    'SELECT t.id, t.team_name, t.description, t.video_url, t.template_url, t.status, t.feedback,
            t.created_at, t.reviewed_at,
            (SELECT COUNT(*) FROM team_professors tp WHERE tp.team_id = t.id) AS assigned_count
       FROM teams t WHERE t.id = ?'
);
$st->execute([$tid]);
$team = $st->fetch();
$team['professors'] = team_professors_list($tid);

$ms = db()->prepare('SELECT code, full_name, email, program FROM team_members WHERE team_id = ?');
$ms->execute([$tid]);
$team['team_members'] = $ms->fetchAll();

$msg = db()->prepare('SELECT * FROM team_messages WHERE team_id = ? ORDER BY created_at ASC');
$msg->execute([$tid]);
$msgs = $msg->fetchAll();
$msgIds = array_column($msgs, 'id');
$filesByMsg = [];
if ($msgIds) {
    $in = implode(',', array_map('intval', $msgIds));
    foreach (db()->query("SELECT * FROM message_files WHERE message_id IN ($in)") as $f)
        $filesByMsg[$f['message_id']][] = $f;
}
foreach ($msgs as &$m) $m['files'] = $filesByMsg[$m['id']] ?? [];
unset($m);
$team['messages'] = $msgs;

$act = db()->prepare('SELECT * FROM team_activity WHERE team_id = ? ORDER BY created_at DESC');
$act->execute([$tid]);
$team['activity'] = $act->fetchAll();

$pageTitle = 'Team · ' . $team['team_name'];
include __DIR__ . '/../partials/layout_top.php';

function render_progress(array $team): void {
    $p = team_progress($team);
    $steps = [1=>'Submitted',2=>'Assigned',3=>'Under Review',4=>'Decision'];
    ?>
    <div class="progress">
      <div class="bar"><span style="width:<?= $p['percent'] ?>%"></span></div>
      <div class="label"><span>Progress</span><span><?= htmlspecialchars($p['label']) ?></span></div>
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
<div class="card">
  <p style="margin:0 0 10px"><a class="btn ghost sm" href="<?= BASE_URL ?>/professor/dashboard.php">← All assigned teams</a></p>
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
    <h1 style="margin:0"><?= htmlspecialchars($team['team_name']) ?></h1>
    <span class="badge <?= $team['status'] ?>"><?= str_replace('_',' ', strtoupper($team['status'])) ?></span>
  </div>
  <p class="muted">Submitted <?= htmlspecialchars($team['created_at']) ?><?= $team['reviewed_at'] ? ' · last reviewed ' . htmlspecialchars($team['reviewed_at']) : '' ?></p>

  <?php if (!empty($team['professors']) && count($team['professors']) > 1): ?>
    <p class="muted">Reviewers:
      <?php $names = array_map(fn($p) => htmlspecialchars($p['full_name']), $team['professors']); ?>
      <?= implode(', ', $names) ?>
    </p>
  <?php endif; ?>

  <?php render_progress($team); ?>

  <h3>Project description</h3>
  <p><?= nl2br(htmlspecialchars($team['description'])) ?></p>
  <div class="btn-group" style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($team['video_url']): ?><a class="btn ghost sm" href="<?= htmlspecialchars($team['video_url']) ?>" target="_blank">▶ Open pitch video</a><?php endif; ?>
    <?php if (!empty($team['template_url'])): ?><a class="btn ghost sm" href="<?= htmlspecialchars($team['template_url']) ?>" target="_blank">📄 Open submitted template</a><?php endif; ?>
  </div>

  <h3 style="margin-top:18px">Members (<?= count($team['team_members']) ?>)</h3>
  <table>
    <tr><th>Student ID</th><th>Student Name</th><th>Student Email</th><th>Program</th></tr>
    <?php foreach ($team['team_members'] as $m): ?>
      <tr><td><?= htmlspecialchars($m['code']) ?></td>
          <td><?= htmlspecialchars($m['full_name']) ?></td>
          <td><?= htmlspecialchars($m['email']) ?></td>
          <td><?= htmlspecialchars($m['program']) ?></td></tr>
    <?php endforeach; ?>
  </table>

  <h3 id="chat" style="margin-top:22px">Conversation</h3>
  <div class="thread">
    <?php if (empty($team['messages'])): ?>
      <div class="empty">No messages yet.</div>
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
    <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
    <div style="flex:1;display:flex;flex-direction:column;gap:8px">
      <textarea name="body" placeholder="Send a message to the team..."></textarea>
      <input type="file" name="files[]" multiple>
    </div>
    <button class="btn" type="submit">Send</button>
  </form>

  <h3 style="margin-top:22px">Activity log</h3>
  <ul class="timeline">
    <?php if (empty($team['activity'])): ?>
      <li class="muted">No activity recorded.</li>
    <?php else: foreach ($team['activity'] as $a): ?>
      <li>
        <span class="when"><?= htmlspecialchars($a['created_at']) ?></span>
        <span class="actor"><?= htmlspecialchars($a['actor_name'] ?? ucfirst($a['actor_type'])) ?></span>
        <span class="what"><?= htmlspecialchars(str_replace('_',' ',$a['action'])) ?></span>
        <?php if ($a['details']): ?><div class="details muted"><?= htmlspecialchars($a['details']) ?></div><?php endif; ?>
      </li>
    <?php endforeach; endif; ?>
  </ul>

  <h3 style="margin-top:18px">Update status</h3>
  <form method="post" style="margin-top:8px">
    <input type="hidden" name="team_id" value="<?= $team['id'] ?>">
    <label>Decision feedback (visible to the team)</label>
    <textarea name="feedback"><?= htmlspecialchars($team['feedback']??'') ?></textarea>
    <div class="actions" style="flex-wrap:wrap;gap:8px">
      <button class="btn ghost" name="set_status" value="reviewing">Mark Under Review</button>
      <button class="btn ghost" name="set_status" value="needs_info">Ask for More Info</button>
      <button class="btn bad"   name="set_status" value="rejected">Reject</button>
      <button class="btn ok"    name="set_status" value="approved">Approve</button>
    </div>
  </form>
</div>
<?php include __DIR__ . '/../partials/layout_bottom.php'; ?>
