<?php
require __DIR__ . '/../lib/db.php';
require_login('professor');

$me = current_staff();

// Assigned teams + member count (single query).
$st = db()->prepare(
    'SELECT t.id, t.team_name, t.description, t.video_url, t.template_url,
            t.status, t.created_at, t.reviewed_at,
            (SELECT COUNT(*) FROM team_members m WHERE m.team_id = t.id) AS member_count,
            (SELECT COUNT(*) FROM team_messages g WHERE g.team_id = t.id) AS message_count,
            (SELECT COUNT(*) FROM team_professors tp WHERE tp.team_id = t.id) AS assigned_count
       FROM teams t
       JOIN team_professors me_tp ON me_tp.team_id = t.id
      WHERE me_tp.professor_id = ?
      ORDER BY FIELD(t.status,"needs_info","reviewing","pending","approved","rejected"), t.created_at DESC'
);
$st->execute([$me['id']]);
$teams = $st->fetchAll();

// Per-status counts for the top summary strip.
$counts = ['all' => count($teams), 'pending' => 0, 'reviewing' => 0, 'needs_info' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($teams as $t) { $counts[$t['status']] = ($counts[$t['status']] ?? 0) + 1; }

$pageTitle = 'Assigned Teams';
include __DIR__ . '/../partials/layout_top.php';
?>
<div class="card">
  <h1>Assigned Teams</h1>
  <p class="muted">Welcome, <?= htmlspecialchars($me['full_name']) ?>. You are supervising <b><?= (int)$counts['all'] ?></b> team<?= $counts['all']===1?'':'s' ?>. Open a team to review its submission, chat with members, and record your decision.</p>

  <div class="stat-strip">
    <div class="stat"><div class="n"><?= (int)$counts['all'] ?></div><div class="k">Total</div></div>
    <div class="stat s-pending"><div class="n"><?= (int)$counts['pending'] ?></div><div class="k">Pending</div></div>
    <div class="stat s-reviewing"><div class="n"><?= (int)$counts['reviewing'] ?></div><div class="k">Reviewing</div></div>
    <div class="stat s-needs_info"><div class="n"><?= (int)$counts['needs_info'] ?></div><div class="k">Needs Info</div></div>
    <div class="stat s-approved"><div class="n"><?= (int)$counts['approved'] ?></div><div class="k">Approved</div></div>
    <div class="stat s-rejected"><div class="n"><?= (int)$counts['rejected'] ?></div><div class="k">Rejected</div></div>
  </div>

  <?php if (!$teams): ?>
    <p class="muted" style="margin-top:18px">No teams assigned to you yet. When an admin assigns a team, it will appear here.</p>
  <?php else: ?>
    <div class="team-grid">
      <?php foreach ($teams as $t): $p = team_progress($t); ?>
        <a class="team-card" href="<?= BASE_URL ?>/professor/team.php?id=<?= (int)$t['id'] ?>">
          <div class="team-card-head">
            <h3><?= htmlspecialchars($t['team_name']) ?></h3>
            <span class="badge <?= $t['status'] ?>"><?= str_replace('_',' ', strtoupper($t['status'])) ?></span>
          </div>
          <p class="muted team-desc"><?= htmlspecialchars(mb_strimwidth($t['description'] ?? '', 0, 140, '…')) ?></p>
          <div class="mini-bar"><span style="width:<?= (int)$p['percent'] ?>%"></span></div>
          <div class="team-meta">
            <span>👥 <?= (int)$t['member_count'] ?> member<?= $t['member_count']==1?'':'s' ?></span>
            <span>💬 <?= (int)$t['message_count'] ?></span>
            <?php if (!empty($t['template_url'])): ?><span title="Template uploaded">📄</span><?php endif; ?>
            <?php if (!empty($t['video_url'])):    ?><span title="Video link">▶</span><?php endif; ?>
            <span class="when">· <?= htmlspecialchars(date('M j', strtotime($t['created_at']))) ?></span>
          </div>
          <span class="team-open">Open team →</span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../partials/layout_bottom.php'; ?>
