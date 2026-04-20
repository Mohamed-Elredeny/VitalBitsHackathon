<?php
require __DIR__ . '/../lib/db.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign'])) {
    $upd  = db()->prepare('UPDATE teams SET assigned_professor_id = ? WHERE id = ?');
    $bump = db()->prepare("UPDATE teams SET status = 'reviewing' WHERE id = ? AND status = 'pending' AND assigned_professor_id IS NOT NULL");
    $me   = current_staff();
    $profNames = [];
    foreach (db()->query("SELECT id, full_name FROM staff WHERE role='professor'") as $r) $profNames[$r['id']] = $r['full_name'];
    foreach ($_POST['assign'] as $teamId => $profId) {
        $teamId = (int)$teamId;
        $newPid = $profId === '' ? null : (int)$profId;
        // skip no-op
        $cur = db()->prepare('SELECT assigned_professor_id FROM teams WHERE id = ?');
        $cur->execute([$teamId]); $curPid = $cur->fetchColumn();
        if ((int)$curPid === (int)$newPid) continue;
        $upd->execute([$newPid, $teamId]);
        if ($newPid) {
            $bump->execute([$teamId]);
            log_activity($teamId, 'admin', $me['full_name'] ?? 'Admin', 'professor_assigned',
                'Assigned to ' . ($profNames[$newPid] ?? ('Professor #' . $newPid)));
        } else {
            log_activity($teamId, 'admin', $me['full_name'] ?? 'Admin', 'professor_unassigned', 'Reviewer cleared.');
        }
    }
    header('Location: ' . BASE_URL . '/admin/dashboard.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promote'])) {
    $allowed = ['professor','admin'];
    if (in_array($_POST['role'] ?? '', $allowed, true)) {
        $upd = db()->prepare('UPDATE staff SET role = ? WHERE id = ?');
        $upd->execute([$_POST['role'], (int)$_POST['promote']]);
    }
    header('Location: ' . BASE_URL . '/admin/dashboard.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_staff'])) {
    $name  = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pw    = $_POST['password'] ?? '';
    $role  = in_array($_POST['role'] ?? '', ['professor','admin'], true) ? $_POST['role'] : 'professor';
    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($pw) >= 4) {
        try {
            $ins = db()->prepare('INSERT INTO staff (full_name, email, password_hash, role) VALUES (?,?,?,?)');
            $ins->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $e) { /* duplicate email — ignore */ }
    }
    header('Location: ' . BASE_URL . '/admin/dashboard.php'); exit;
}

$teams = db()->query(
    'SELECT id, team_name, description, status, assigned_professor_id,
            (SELECT COUNT(*) FROM team_members m WHERE m.team_id = t.id) AS member_count
       FROM teams t ORDER BY created_at DESC'
)->fetchAll();
$profs    = db()->query("SELECT id, full_name FROM staff WHERE role='professor' ORDER BY full_name")->fetchAll();
$allStaff = db()->query('SELECT id, full_name, email, role FROM staff ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'Admin';
include __DIR__ . '/../partials/layout_top.php';
?>
<div class="card">
  <h1>Admin · Assign Reviewers</h1>
  <p class="muted">Assign each team to a professor for review.</p>
  <form method="post">
    <table>
      <tr><th>Team</th><th>Members</th><th>Status</th><th>Assigned Professor</th></tr>
      <?php foreach ($teams as $t): ?>
        <tr>
          <td><b><?= htmlspecialchars($t['team_name']) ?></b><br>
              <span class="muted"><?= htmlspecialchars(mb_strimwidth($t['description'],0,80,'…')) ?></span></td>
          <td><?= (int)$t['member_count'] ?></td>
          <td><span class="badge <?= $t['status'] ?>"><?= $t['status'] ?></span></td>
          <td>
            <select name="assign[<?= $t['id'] ?>]">
              <option value="">— unassigned —</option>
              <?php foreach ($profs as $p): ?>
                <option value="<?= $p['id'] ?>" <?= (int)$t['assigned_professor_id']===(int)$p['id']?'selected':'' ?>>
                  <?= htmlspecialchars($p['full_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <div class="actions"><span></span><button class="btn">Save assignments</button></div>
  </form>
</div>

<div class="card" style="margin-top:22px">
  <h2>Staff &amp; Roles</h2>
  <table>
    <tr><th>Name</th><th>Email</th><th>Role</th><th>Update</th></tr>
    <?php foreach ($allStaff as $u): ?>
      <tr>
        <td><?= htmlspecialchars($u['full_name']) ?></td>
        <td><?= htmlspecialchars($u['email']) ?></td>
        <td><span class="badge"><?= $u['role'] ?></span></td>
        <td>
          <form method="post" style="display:flex;gap:8px">
            <input type="hidden" name="promote" value="<?= $u['id'] ?>">
            <select name="role">
              <?php foreach (['professor','admin'] as $r): ?>
                <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= $r ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn sm">Save</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card" style="margin-top:22px">
  <h2>Add Staff Member</h2>
  <form method="post">
    <input type="hidden" name="add_staff" value="1">
    <div class="row">
      <div><label>Full name</label><input name="full_name" required></div>
      <div><label>Email</label><input name="email" type="email" required></div>
      <div><label>Password</label><input name="password" type="password" required></div>
      <div><label>Role</label>
        <select name="role">
          <option value="professor">professor</option>
          <option value="admin">admin</option>
        </select>
      </div>
    </div>
    <div class="actions" style="justify-content:flex-end"><button class="btn">Add staff</button></div>
  </form>
</div>
<?php include __DIR__ . '/../partials/layout_bottom.php'; ?>
