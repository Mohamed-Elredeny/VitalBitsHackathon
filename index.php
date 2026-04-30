<?php
require __DIR__ . '/lib/db.php';

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teamPassword = $_POST['team_password'] ?? '';
    $team = [
        'team_name'    => trim($_POST['team_name'] ?? ''),
        'description'  => trim($_POST['description'] ?? ''),
        'video_url'    => trim($_POST['video_url'] ?? ''),
        'template_url' => '',
    ];

    // Required file upload — completed registration template
    if (!empty($_FILES['template_file']['name']) && $_FILES['template_file']['error'] === UPLOAD_ERR_OK) {
        $tf = $_FILES['template_file'];
        $maxTplBytes = 20 * 1024 * 1024; // 20 MB
        $allowedTpl = ['doc','docx','pdf'];
        $tExt = strtolower(pathinfo($tf['name'], PATHINFO_EXTENSION));
        if ($tf['size'] > $maxTplBytes) {
            $err = 'Template file is larger than 20 MB.';
        } elseif (!in_array($tExt, $allowedTpl, true)) {
            $err = 'Template must be a .doc, .docx, or .pdf file.';
        } else {
            $dir = __DIR__ . '/assets/uploads';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $tName = bin2hex(random_bytes(8)) . '.' . $tExt;
            if (!move_uploaded_file($tf['tmp_name'], $dir . '/' . $tName)) {
                $err = 'Failed to save uploaded template.';
            } else {
                $team['template_url'] = BASE_URL . '/assets/uploads/' . $tName;
            }
        }
    }

    $codes  = $_POST['code']     ?? [];
    $names  = $_POST['m_name']   ?? [];
    $emails = $_POST['email']    ?? [];
    $progs  = $_POST['program']  ?? [];
    $allowedProgs = ['CS','CE','AIS','AIE'];

    if (!$team['team_name'] || !$team['description']) {
        $err = 'Team name and project description are required.';
    } elseif (strlen($teamPassword) < 4) {
        $err = 'Set a team password (at least 4 characters).';
    } elseif (empty($team['template_url'])) {
        $err = $err ?: 'Upload the completed registration template (.docx / .pdf).';
    } elseif (empty($team['video_url']) || !filter_var($team['video_url'], FILTER_VALIDATE_URL)) {
        $err = 'Paste a valid YouTube or Google Drive link to your pitch video.';
    } elseif (empty($_POST['agree_rules'])) {
        $err = 'You must read and agree to the competition rules and policies.';
    } else {
        $members = [];
        for ($i = 0; $i < count($codes) && $i < 5; $i++) {
            $c = trim($codes[$i]);
            if ($c === '') continue;
            $email = trim($emails[$i] ?? '');
            $prog  = trim($progs[$i] ?? '');
            $name  = trim($names[$i] ?? '');
            if ($name === '')                               { $err = 'Every member needs a full name.'; break; }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/@aiu\.edu\.eg$/i', $email)) {
                $err = 'Every member needs a valid @aiu.edu.eg email.'; break;
            }
            if (!in_array($prog, $allowedProgs, true))      { $err = 'Pick a valid program (CS, CE, AIS, AIE).'; break; }
            $members[] = [
                'code'      => $c,
                'full_name' => trim($names[$i] ?? ''),
                'email'     => $email,
                'program'   => $prog,
            ];
        }
        if (!$err && count($members) < 3) $err = 'A team must have between 3 and 5 members.';
        if (!$err) {
            $seen = array_column($members, 'code');
            if (count($seen) !== count(array_unique($seen))) $err = 'Duplicate student codes in this team.';
        }

        if (!$err) {
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $ins = $pdo->prepare('INSERT INTO teams (team_name, description, video_url, template_url, password_hash) VALUES (?,?,?,?,?)');
                $ins->execute([
                    $team['team_name'], $team['description'],
                    $team['video_url'] ?: null,
                    $team['template_url'] ?: null,
                    password_hash($teamPassword, PASSWORD_DEFAULT),
                ]);
                $teamId = (int)$pdo->lastInsertId();
                $mIns = $pdo->prepare('INSERT INTO team_members (team_id, code, full_name, email, program) VALUES (?,?,?,?,?)');
                foreach ($members as $m) {
                    $mIns->execute([$teamId, $m['code'], $m['full_name'], $m['email'], $m['program']]);
                }
                $pdo->commit();
                log_activity($teamId, 'system', null, 'team_created',
                    'Team "' . $team['team_name'] . '" registered with ' . count($members) . ' member(s).');
                header('Location: ' . BASE_URL . '/result.php?registered=1'); exit;
            } catch (PDOException $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[vitalbits] register_team failed: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $err = 'A student code in this team is already used by another team.';
                } else {
                    $err = 'Database error: ' . $e->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'Register Your Team';
include __DIR__ . '/partials/layout_top.php';
?>
<div class="card hero">
  <div class="hero-head">
    <div>
      <h1>VitalBits Hackathon — Team Registration</h1>
      <p class="muted">Organized by the IEEE Student Branch at Alamein International University (AIU) — Health Promotion Activity.</p>
    </div>
  </div>
  <p class="muted">Register your team below. Each member will use their <b>student code</b> and the <b>password</b> you set here to check their result later.</p>

  <details class="info-block" open>
    <summary><b>Event Description</b></summary>
    <p>VitalBits Hackathon is a one-day competitive event organized by the IEEE Student Branch at Alamein International University (AIU), held as part of <b>Health Promotion Activity</b>. The event challenges student teams to identify real-world health problems and develop innovative, practical, tech-related solutions within a limited timeframe.</p>
    <p>Participants will submit a <b>3-minute video</b> explaining their idea. Accepted teams will deliver a <b>live presentation</b> before a judging panel of faculty members and teaching assistants. The event promotes interdisciplinary thinking, teamwork, and applied problem-solving across health-related domains.</p>
    <p><b>Bonus marks up to 10 pts</b></p>
  </details>

  <details class="info-block">
    <summary><b>Demo Video Requirements &amp; Policy</b></summary>
    <ul>
      <li><b>Duration:</b> Maximum 3 minutes (180 seconds).</li>
      <li><b>Format:</b> YouTube link (public or unlisted) <b>or</b> Google Drive link (view access enabled).</li>
      <li><b>Content:</b> Demonstration of the proposed solution — walkthrough, prototype, or concept visualization.</li>
      <li>Videos exceeding 3 minutes will be <b>automatically filtered and excluded</b> from scoring.</li>
    </ul>
  </details>

  <details class="info-block">
    <summary><b>Competition Rules</b></summary>
    <h3 class="rules-h">General Rules</h3>
    <ul>
      <li>Teams must adhere strictly to their submitted and approved Proposal.</li>
      <li>Minor pivots are allowed, but completely changing the core idea is prohibited.</li>
      <li>Each team works exclusively on their own assigned devices.</li>
      <li>Pre-built complete projects from previous work are strictly forbidden.</li>
      <li>All team members must be present for the presentation.</li>
      <li>Respectful conduct towards participants, judges, and organizers is mandatory.</li>
    </ul>
    <h3 class="rules-h">Technical Rules</h3>
    <ul>
      <li>Use of AI tools and assistants is fully permitted (see AI Usage Policy).</li>
      <li>Open-source libraries and frameworks are permitted.</li>
      <li>There must be clear, attributable contribution from each team member.</li>
      <li>Code must be version-controlled on GitHub with a real commit history.</li>
      <li>Teams may use any programming language, framework, or platform.</li>
      <li>External APIs and cloud services are permitted if accessible at the venue.</li>
    </ul>
  </details>
  <div id="alerts">
    <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  </div>

  <div class="steps">
    <div class="step active" data-s="1"></div>
    <div class="step" data-s="2"></div>
    <div class="step" data-s="3"></div>
  </div>

  <form method="post" id="wizard" enctype="multipart/form-data" novalidate>
    <div class="wizard-stage active" data-stage="1">
      <h2>1. Team Members</h2>
      <p class="muted">Between 3 and 5 members. Each row: student ID, student name, student email, and program.</p>
      <div id="members">
        <div class="row member">
          <div><label>Student ID</label><input name="code[]"></div>
          <div><label>Student Name</label><input name="m_name[]"></div>
          <div><label>Student Email (@aiu.edu.eg)</label><input name="email[]" type="text" autocomplete="off" placeholder="name@aiu.edu.eg"></div>
          <div><label>Program</label>
            <select name="program[]">
              <option value="">—</option>
              <option value="CS">CS</option>
              <option value="CE">CE</option>
              <option value="AIS">AIS</option>
              <option value="AIE">AIE</option>
            </select>
          </div>
          <div class="del"><button type="button" class="btn ghost sm" onclick="delMember(this)">×</button></div>
        </div>
      </div>
      <button type="button" class="btn ghost sm" id="addBtn" onclick="addMember()">+ Add member</button>
    </div>

    <div class="wizard-stage" data-stage="2">
      <h2>2. Team &amp; Project</h2>
      <div class="template-box">
        <div>
          <b>Work on the official template</b>
          <p class="muted">Download the IEEE Hackathon Registration Form, fill in your project details, then upload the completed file below.</p>
        </div>
        <a class="btn ok" href="<?= BASE_URL ?>/IEEE_Hackathon_Registration_Form.docx" download>
          Download Template (.docx)
        </a>
      </div>
      <label style="margin-top:18px">Upload completed template (.docx / .doc / .pdf) <span style="color:#c00">*</span></label>
      <input name="template_file" type="file" required accept=".doc,.docx,.pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf">
      <p class="muted"><b>Required.</b> You must upload the filled-in registration template before continuing.</p>
      <label>Team name</label><input name="team_name">
      <label>Team password</label><input name="team_password" type="password" autocomplete="new-password">
      <p class="muted">You will use this password to check your form status. Share it with your teammates so any member can sign in with their student ID and this team password to track the team's result.</p>
      <label>Project description</label><textarea name="description" placeholder="Explain your idea, target users, and impact..."></textarea>
    </div>

    <div class="wizard-stage" data-stage="3">
      <h2>3. Pitch Video</h2>
      <p class="muted"><b>Required.</b> Paste a YouTube or Google Drive link to your 3-minute pitch video.</p>

      <label>YouTube / Drive Access <span style="color:#c00">*</span></label>
      <input name="video_url" type="url" required placeholder="https://youtube.com/... or https://drive.google.com/...">
      <p class="muted"><b>Please check the link access before submitting.</b> YouTube videos must be <b>Public</b> or <b>Unlisted</b>, and Google Drive files must have sharing set to <b>"Anyone with the link — Viewer"</b>. Private or restricted links will be rejected.</p>

      <label class="agree-row" style="margin-top:22px;text-transform:none;letter-spacing:0;color:var(--text);font-weight:500">
        <input type="checkbox" name="agree_rules" value="1" style="width:auto;margin-right:10px;vertical-align:middle">
        I confirm that our team has read and agrees to the <b>Event Description</b>, <b>Demo Video Policy</b>, and <b>Competition Rules</b> stated above.
      </label>
    </div>

    <div class="actions">
      <button type="button" class="btn ghost" id="prevBtn" onclick="step(-1)">← Back</button>
      <button type="button" class="btn"       id="nextBtn" onclick="step(1)">Next →</button>
      <button type="submit"  class="btn ok"   id="subBtn"  style="display:none">Register Team</button>
    </div>
  </form>
</div>

<script>
let cur = 1;
const stages = document.querySelectorAll('.wizard-stage');
const dots   = document.querySelectorAll('.step');
function validateStage(s){
  if (s === 1){
    const rows = document.querySelectorAll('#members .member');
    if (rows.length < 3) return 'A team must have between 3 and 5 members.';
    for (let i = 0; i < rows.length; i++){
      const r = rows[i];
      const name  = r.querySelector('[name="m_name[]"]').value.trim();
      const email = r.querySelector('[name="email[]"]').value.trim();
      const code  = r.querySelector('[name="code[]"]').value.trim();
      const prog  = r.querySelector('[name="program[]"]').value;
      if (!name)  return `Member ${i+1}: full name is required.`;
      if (!/^[^\s@]+@aiu\.edu\.eg$/i.test(email)) return `Member ${i+1}: email must be a valid @aiu.edu.eg address.`;
      if (!code)  return `Member ${i+1}: student code is required.`;
      if (!prog)  return `Member ${i+1}: pick a program (CS, CE, AIS, AIE).`;
    }
    const codes = [...rows].map(r => r.querySelector('[name="code[]"]').value.trim());
    if (new Set(codes).size !== codes.length) return 'Duplicate student codes in this team.';
  }
  if (s === 2){
    if (!document.querySelector('[name="team_name"]').value.trim())   return 'Team name is required.';
    if (document.querySelector('[name="team_password"]').value.length < 4) return 'Team password must be at least 4 characters.';
    if (!document.querySelector('[name="description"]').value.trim()) return 'Project description is required.';
    const tpl = document.querySelector('[name="template_file"]').files[0];
    if (!tpl) return 'Upload the completed registration template (.docx / .pdf).';
    const tplExt = tpl.name.split('.').pop().toLowerCase();
    if (!['doc','docx','pdf'].includes(tplExt)) return 'Template must be a .doc, .docx, or .pdf file.';
    if (tpl.size > 20 * 1024 * 1024) return 'Template file must be under 20 MB.';
  }
  if (s === 3){
    const url = document.querySelector('[name="video_url"]').value.trim();
    if (!url) return 'Paste your YouTube or Google Drive link before submitting.';
    try { new URL(url); } catch(e) { return 'Enter a valid URL (YouTube or Google Drive).'; }
    if (!/youtube\.com|youtu\.be|drive\.google\.com/i.test(url)) {
      return 'Link must be a YouTube or Google Drive URL.';
    }
    if (!document.querySelector('[name="agree_rules"]').checked) return 'You must agree to the competition rules and policies before submitting.';
  }
  return null;
}
// Also block submit if stage 3 is incomplete
document.getElementById('wizard').addEventListener('submit', function(e){
  const err = validateStage(3);
  if (err){ e.preventDefault(); showStageError(err); }
});
const ALERT_TIMEOUT = 6000;
function dismissAlert(el){
  if (!el || el.classList.contains('fade-out')) return;
  el.classList.add('fade-out');
  setTimeout(() => el.remove(), 360);
}
function decorateAlert(el){
  if (el.querySelector('.close')) return;
  // Wrap existing text content in a .body span if not already done
  if (!el.querySelector('.body')) {
    const body = document.createElement('span');
    body.className = 'body';
    while (el.firstChild) body.appendChild(el.firstChild);
    el.appendChild(body);
  }
  const btn = document.createElement('button');
  btn.type = 'button'; btn.className = 'close'; btn.setAttribute('aria-label','Dismiss');
  btn.innerHTML = '&times;';
  btn.onclick = () => dismissAlert(el);
  el.appendChild(btn);
  // Success messages fade automatically; errors stay until the user closes them.
  if (!el.classList.contains('err')) {
    setTimeout(() => dismissAlert(el), ALERT_TIMEOUT);
  }
}
function clearAlerts(){
  document.querySelectorAll('#alerts .alert').forEach(a => a.remove());
}
function showStageError(msg){
  clearAlerts();
  const box = document.createElement('div');
  box.className = 'alert err';
  const body = document.createElement('span');
  body.className = 'body';
  body.textContent = msg;
  box.appendChild(body);
  document.getElementById('alerts').appendChild(box);
  decorateAlert(box);
  box.scrollIntoView({behavior:'smooth', block:'center'});
}
function clearStageError(){ clearAlerts(); }
document.querySelectorAll('#alerts .alert').forEach(decorateAlert);
function step(d){
  const n = cur + d;
  if (n < 1 || n > stages.length) return;
  if (d > 0){
    const err = validateStage(cur);
    if (err){ showStageError(err); return; }
  }
  clearStageError();
  cur = n;
  stages.forEach(s => s.classList.toggle('active', +s.dataset.stage === cur));
  dots.forEach(s   => s.classList.toggle('active', +s.dataset.s     <= cur));
  prevBtn.style.visibility = cur === 1 ? 'hidden' : 'visible';
  nextBtn.style.display    = cur === stages.length ? 'none' : 'inline-flex';
  subBtn.style.display     = cur === stages.length ? 'inline-flex' : 'none';
}
function addMember(){
  const list = document.getElementById('members');
  if (list.children.length >= 5) return;
  const row = list.children[0].cloneNode(true);
  row.querySelectorAll('input').forEach(i => i.value = '');
  list.appendChild(row);
  toggleAdd();
}
function delMember(btn){
  const list = document.getElementById('members');
  if (list.children.length <= 3) return;
  btn.closest('.member').remove();
  toggleAdd();
}
function toggleAdd(){
  document.getElementById('addBtn').style.display =
    document.getElementById('members').children.length >= 5 ? 'none' : 'inline-flex';
}
while (document.getElementById('members').children.length < 3) addMember();
step(0);
</script>
<?php include __DIR__ . '/partials/layout_bottom.php'; ?>
