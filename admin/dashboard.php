<?php
require __DIR__ . '/../lib/db.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_assignments'])) {
    $me   = current_staff();
    $bump = db()->prepare("UPDATE teams SET status = 'reviewing' WHERE id = ? AND status = 'pending'");
    $ins  = db()->prepare('INSERT IGNORE INTO team_professors (team_id, professor_id) VALUES (?, ?)');
    $del  = db()->prepare('DELETE FROM team_professors WHERE team_id = ? AND professor_id = ?');

    $profNames = [];
    foreach (db()->query("SELECT id, full_name FROM staff WHERE role='professor'") as $r) {
        $profNames[(int)$r['id']] = $r['full_name'];
    }
    $validProfs = array_keys($profNames);

    $posted = $_POST['profs'] ?? [];
    if (!is_array($posted)) $posted = [];

    // Iterate every team currently in the table so unticking all profs also takes effect.
    foreach (db()->query('SELECT id FROM teams') as $row) {
        $teamId = (int)$row['id'];
        $wantedRaw = $posted[$teamId] ?? [];
        $wanted = [];
        foreach ((array)$wantedRaw as $pid) {
            $pid = (int)$pid;
            if ($pid > 0 && in_array($pid, $validProfs, true)) $wanted[$pid] = true;
        }
        $current = team_professor_ids($teamId);
        $currentSet = array_flip($current);

        $toAdd    = array_diff_key($wanted, $currentSet);
        $toRemove = array_diff_key($currentSet, $wanted);

        foreach (array_keys($toAdd) as $pid) {
            $ins->execute([$teamId, $pid]);
            log_activity($teamId, 'admin', $me['full_name'] ?? 'Admin', 'professor_assigned',
                'Assigned to ' . ($profNames[$pid] ?? ('Professor #' . $pid)));
        }
        foreach (array_keys($toRemove) as $pid) {
            $del->execute([$teamId, $pid]);
            log_activity($teamId, 'admin', $me['full_name'] ?? 'Admin', 'professor_unassigned',
                'Removed ' . ($profNames[$pid] ?? ('Professor #' . $pid)));
        }
        // Bump status from pending → reviewing as soon as the team has any reviewer.
        if (!empty($wanted) && (!empty($toAdd) || empty($current))) {
            $bump->execute([$teamId]);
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
    'SELECT id, team_name, description, status,
            (SELECT COUNT(*) FROM team_members m WHERE m.team_id = t.id) AS member_count
       FROM teams t ORDER BY created_at DESC'
)->fetchAll();
$profs    = db()->query("SELECT id, full_name FROM staff WHERE role='professor' ORDER BY full_name")->fetchAll();
$allStaff = db()->query('SELECT id, full_name, email, role FROM staff ORDER BY created_at DESC')->fetchAll();

// Build [team_id => [prof_id, ...]] map for the assignment grid.
$assignedMap = [];
foreach (db()->query('SELECT team_id, professor_id FROM team_professors') as $r) {
    $assignedMap[(int)$r['team_id']][] = (int)$r['professor_id'];
}

$pageTitle = 'Admin';
include __DIR__ . '/../partials/layout_top.php';
?>
<div class="card">
  <h1>Admin · Assign Reviewers</h1>
  <p class="muted">Each team can be reviewed by one or more professors. Tick every reviewer for a team, then save.</p>
  <form method="post">
    <input type="hidden" name="save_assignments" value="1">
    <table>
      <tr><th>Team</th><th>Members</th><th>Status</th><th>Assigned Professors</th></tr>
      <?php foreach ($teams as $t): $assigned = $assignedMap[(int)$t['id']] ?? []; ?>
        <tr>
          <td><b><?= htmlspecialchars($t['team_name']) ?></b><br>
              <span class="muted"><?= htmlspecialchars(mb_strimwidth($t['description'],0,80,'…')) ?></span></td>
          <td><?= (int)$t['member_count'] ?></td>
          <td><span class="badge <?= $t['status'] ?>"><?= $t['status'] ?></span></td>
          <td>
            <div class="prof-picker">
              <?php if (!$profs): ?>
                <span class="muted">No professors yet — add one below.</span>
              <?php else: foreach ($profs as $p): $checked = in_array((int)$p['id'], $assigned, true); ?>
                <label class="prof-opt">
                  <input type="checkbox" name="profs[<?= (int)$t['id'] ?>][]" value="<?= (int)$p['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                  <?= htmlspecialchars($p['full_name']) ?>
                </label>
              <?php endforeach; endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <div class="actions"><span></span><button class="btn">Save assignments</button></div>
  </form>
</div>

<style>
  .prof-picker { display:flex; flex-wrap:wrap; gap:6px 14px; }
  .prof-opt { display:inline-flex; align-items:center; gap:6px; padding:4px 10px;
              border:1px solid #d6dbe6; border-radius:999px; background:#f7f9fd;
              font-size:13px; cursor:pointer; user-select:none; }
  .prof-opt input { width:auto; margin:0; vertical-align:middle; }
  .prof-opt:has(input:checked) { background:#e6f0ff; border-color:#5a8af0; color:#0a1f5c; font-weight:600; }
</style>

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
