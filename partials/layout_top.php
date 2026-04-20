<?php $profile = function_exists('current_staff') ? current_staff() : null; $studentCode = $_SESSION['student_code'] ?? null; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'VitalBits Hackathon') ?> · VitalBits Hackathon</title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: time() ?>">
</head>
<body>
<canvas id="three-bg"></canvas>
<script type="module" src="<?= BASE_URL ?>/assets/js/three-bg.js"></script>
<div class="shell">
  <div class="nav">
    <a class="brand" href="<?= BASE_URL ?>/index.php">
      <img src="<?= asset('asset-14.png') ?>" alt="VitalBits Hackathon" class="nav-logo" onerror="this.style.display='none'">
      <span class="brand-text">VitalBits <span>Hackathon</span></span>
    </a>
    <div class="links">
      <a href="<?= BASE_URL ?>/index.php">Register Team</a>
      <a href="<?= BASE_URL ?>/result.php">Check Result</a>
      <?php if ($profile): ?>
        <?php if (($profile['role'] ?? '') === 'professor'): ?><a href="<?= BASE_URL ?>/professor/dashboard.php">Review</a><?php endif; ?>
        <?php if (($profile['role'] ?? '') === 'admin'):     ?><a href="<?= BASE_URL ?>/admin/dashboard.php">Admin</a><?php endif; ?>
        <a href="<?= BASE_URL ?>/logout.php"><?= htmlspecialchars($profile['full_name']) ?> · Logout</a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/staff.php" class="staff">Staff</a>
      <?php endif; ?>
    </div>
  </div>
