<?php
require __DIR__ . '/lib/db.php';

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if (!staff_signin($email, $pass)) {
        $err = 'Invalid credentials.';
    } else {
        $role = $_SESSION['staff']['role'];
        header('Location: ' . BASE_URL . ($role === 'admin' ? '/admin/dashboard.php' : '/professor/dashboard.php'));
        exit;
    }
}

$pageTitle = 'Staff Sign in';
include __DIR__ . '/partials/layout_top.php';
?>
<div class="card" style="max-width:460px;margin:60px auto">
  <h1>Staff Sign in</h1>
  <p class="muted">Professors and administrators only.</p>
  <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <form method="post">
    <label>Email</label><input name="email" type="email" required>
    <label>Password</label><input name="password" type="password" required>
    <div class="actions" style="justify-content:flex-end">
      <button class="btn" type="submit">Sign in</button>
    </div>
  </form>
</div>
<?php include __DIR__ . '/partials/layout_bottom.php'; ?>
