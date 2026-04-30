<?php
require __DIR__ . '/lib/db.php';

$err  = null;
$info = null;

// Cancel / start over
if (isset($_GET['cancel'])) {
    unset($_SESSION['pwreset_team_id'], $_SESSION['pwreset_lookup_code'], $_SESSION['pwreset_expires']);
    header('Location: ' . BASE_URL . '/forgot_password.php'); exit;
}

// Stage 1 — look up the team by any member's student code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lookup'])) {
    $code = trim($_POST['code'] ?? '');
    if ($code === '') {
        $err = 'Enter a student code from your team.';
    } else {
        $st = db()->prepare(
            'SELECT t.id, t.team_name
               FROM team_members m JOIN teams t ON t.id = m.team_id
              WHERE m.code = ? LIMIT 1'
        );
        $st->execute([$code]);
        $row = $st->fetch();
        if (!$row) {
            $err = 'No team found for that student code.';
        } else {
            $_SESSION['pwreset_team_id']     = (int)$row['id'];
            $_SESSION['pwreset_lookup_code'] = $code;
            $_SESSION['pwreset_expires']     = time() + 600; // 10 min window
            header('Location: ' . BASE_URL . '/forgot_password.php'); exit;
        }
    }
}

// Stage 2 — set a new team password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset'])) {
    if (empty($_SESSION['pwreset_team_id']) || ($_SESSION['pwreset_expires'] ?? 0) < time()) {
        $err = 'Reset session expired. Please start again.';
        unset($_SESSION['pwreset_team_id'], $_SESSION['pwreset_lookup_code'], $_SESSION['pwreset_expires']);
    } else {
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (strlen($new) < 4) {
            $err = 'New password must be at least 4 characters.';
        } elseif ($new !== $confirm) {
            $err = 'The two passwords do not match.';
        } else {
            $tid       = (int)$_SESSION['pwreset_team_id'];
            $usedCode  = $_SESSION['pwreset_lookup_code'] ?? '';
            $up = db()->prepare('UPDATE teams SET password_hash = ? WHERE id = ?');
            $up->execute([password_hash($new, PASSWORD_DEFAULT), $tid]);
            log_activity($tid, 'student', $usedCode, 'password_reset',
                'Team password was reset via the forgot-password page using member code ' . $usedCode . '.');
            unset($_SESSION['pwreset_team_id'], $_SESSION['pwreset_lookup_code'], $_SESSION['pwreset_expires']);
            header('Location: ' . BASE_URL . '/result.php?reset=1'); exit;
        }
    }
}

// Decide which stage to render
$stage   = 'lookup';
$team    = null;
$members = [];
if (!empty($_SESSION['pwreset_team_id']) && ($_SESSION['pwreset_expires'] ?? 0) >= time()) {
    $tid = (int)$_SESSION['pwreset_team_id'];
    $st  = db()->prepare('SELECT id, team_name FROM teams WHERE id = ?');
    $st->execute([$tid]);
    $team = $st->fetch();
    if ($team) {
        $ms = db()->prepare('SELECT code, full_name, email, program FROM team_members WHERE team_id = ? ORDER BY id ASC');
        $ms->execute([$tid]);
        $members = $ms->fetchAll();
        $stage   = 'reset';
    } else {
        unset($_SESSION['pwreset_team_id'], $_SESSION['pwreset_lookup_code'], $_SESSION['pwreset_expires']);
    }
}

$pageTitle = 'Forgot Team Password';
include __DIR__ . '/partials/layout_top.php';
?>
<div class="card" style="max-width:640px;margin:30px auto">
  <h1>Forgot Team Password</h1>

  <?php if ($stage === 'lookup'): ?>
    <p class="muted">Enter the <b>student code</b> of any member of your team. We'll find your team and let you set a new password.</p>

    <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="lookup" value="1">
      <label>Student Code</label>
      <input name="code" required autofocus value="<?= htmlspecialchars($_POST['code'] ?? '') ?>">
      <p class="muted">Any teammate's code will work — it's only used to identify your team.</p>
      <div class="actions" style="justify-content:space-between">
        <a class="btn ghost" href="<?= BASE_URL ?>/result.php">← Back to sign in</a>
        <button class="btn" type="submit">Find My Team →</button>
      </div>
    </form>

  <?php else: ?>
    <p class="muted">Identified using member code <b><?= htmlspecialchars($_SESSION['pwreset_lookup_code'] ?? '') ?></b>. Confirm this is your team, then set a new password below.</p>

    <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="alert ok">
      <span class="body">
        <b>Team found:</b> <?= htmlspecialchars($team['team_name']) ?>
      </span>
    </div>

    <h3 style="margin-top:18px">Team Members</h3>
    <table>
      <tr><th>Student ID</th><th>Student Name</th><th>Email</th><th>Program</th></tr>
      <?php foreach ($members as $m): ?>
        <tr>
          <td><?= htmlspecialchars($m['code']) ?></td>
          <td><?= htmlspecialchars($m['full_name']) ?></td>
          <td><?= htmlspecialchars($m['email']) ?></td>
          <td><?= htmlspecialchars($m['program']) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <form method="post" autocomplete="off" style="margin-top:18px" id="resetForm">
      <input type="hidden" name="reset" value="1">
      <label>New Team Password</label>
      <input name="new_password" id="new_password" type="password" required minlength="4" autocomplete="new-password">
      <label>Confirm New Password</label>
      <input name="confirm_password" id="confirm_password" type="password" required minlength="4" autocomplete="new-password">
      <p class="muted">At least 4 characters. Share the new password with all teammates so they can sign in to check the team's result.</p>
      <div class="actions" style="justify-content:space-between">
        <a class="btn ghost" href="<?= BASE_URL ?>/forgot_password.php?cancel=1">Use a different code</a>
        <button class="btn ok" type="submit">Update Password</button>
      </div>
    </form>

    <script>
      (function(){
        var f = document.getElementById('resetForm');
        f.addEventListener('submit', function(e){
          var a = document.getElementById('new_password').value;
          var b = document.getElementById('confirm_password').value;
          if (a.length < 4) { e.preventDefault(); alert('Password must be at least 4 characters.'); return; }
          if (a !== b)      { e.preventDefault(); alert('The two passwords do not match.'); return; }
        });
      })();
    </script>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/partials/layout_bottom.php'; ?>
