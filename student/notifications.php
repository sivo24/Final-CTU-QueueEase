<?php
// student/notifications.php - Student In-App Notifications
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);
$user = current_user();
ensure_email_tables($pdo);

// Handle Toggle Email Notifications
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_email') {
    require_valid_csrf(base_url('student/notifications.php'));
    $newVal = (int)($_POST['email_notifications'] ?? 0) === 1 ? 1 : 0;
    $upd = $pdo->prepare("UPDATE users SET email_notifications = ? WHERE id = ?");
    $upd->execute([$newVal, $user['id']]);
    set_flash('success', $newVal ? 'Email notifications enabled for ' . $user['email'] . '.' : 'Email notifications paused.');
    redirect(base_url('student/notifications.php'));
}

// Handle Mark All as Read
if (isset($_GET['action']) && $_GET['action'] === 'mark_read') {
    $markStmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $markStmt->execute([$user['id']]);
    set_flash('success', 'All notifications marked as read.');
    redirect(base_url('student/notifications.php'));
}

$pageTitle = 'My Notifications';
require_once __DIR__ . '/layout_header.php';

// Fetch user's email notification preference
$prefStmt = $pdo->prepare("SELECT email, email_notifications FROM users WHERE id = ? LIMIT 1");
$prefStmt->execute([$user['id']]);
$emailPref = $prefStmt->fetch(PDO::FETCH_ASSOC);
$emailOptIn = !isset($emailPref['email_notifications']) || (int)$emailPref['email_notifications'] === 1;
$emailAddress = $emailPref['email'] ?? $user['email'];
$mailSettings = get_email_settings($pdo);

// Fetch all notifications
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
?>

<div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Notifications</h1>
    <p class="text-xs text-slate-500">Real-time in-app and email alerts regarding your queue numbers and service requests.</p>
  </div>
  <?php if (!empty($notifications)): ?>
    <a href="notifications.php?action=mark_read" class="inline-flex items-center px-4 py-2 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-semibold border border-slate-200 shadow-sm transition">
      <i class="fa-solid fa-check-double mr-2 text-ctu-blue"></i> Mark All as Read
    </a>
  <?php endif; ?>
</div>

<!-- Email Alerts Preference Banner -->
<div class="mb-6 bg-white rounded-2xl p-4 sm:p-5 border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
  <div class="flex items-start space-x-3">
    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-lg flex-shrink-0 <?= $emailOptIn ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400' ?>">
      <i class="fa-solid <?= $emailOptIn ? 'fa-envelope-circle-check' : 'fa-envelope' ?>"></i>
    </div>
    <div>
      <div class="flex items-center space-x-2">
        <h2 class="text-sm font-bold text-slate-800">Email Notifications</h2>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase <?= $emailOptIn ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
          <?= $emailOptIn ? 'Active' : 'Paused' ?>
        </span>
      </div>
      <p class="text-xs text-slate-500 mt-0.5">
        Alerts are sent to <strong class="text-slate-700"><?= htmlspecialchars($emailAddress) ?></strong>.
        <a href="profile.php" class="text-ctu-blue hover:underline font-semibold ml-1">Change email</a>
        <?php if (empty($mailSettings['is_enabled'])): ?>
          <span class="block text-[11px] text-amber-600 mt-0.5"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Campus email dispatch is currently paused by administrator.</span>
        <?php endif; ?>
      </p>
    </div>
  </div>
  <form method="POST" action="notifications.php" class="flex-shrink-0">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="toggle_email">
    <input type="hidden" name="email_notifications" value="<?= $emailOptIn ? 0 : 1 ?>">
    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold border transition <?= $emailOptIn ? 'bg-slate-50 hover:bg-rose-50 text-slate-700 hover:text-rose-700 border-slate-200' : 'bg-ctu-blue hover:bg-ctu-dark text-white border-ctu-blue shadow-sm' ?>">
      <i class="fa-solid <?= $emailOptIn ? 'fa-bell-slash' : 'fa-bell' ?> mr-1.5"></i>
      <?= $emailOptIn ? 'Pause Email Alerts' : 'Enable Email Alerts' ?>
    </button>
  </form>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
  <?php if (empty($notifications)): ?>
    <div class="p-12 text-center">
      <div class="w-16 h-16 bg-slate-100 text-slate-400 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-3">
        <i class="fa-regular fa-bell-slash"></i>
      </div>
      <h3 class="font-bold text-slate-700 text-base">No Notifications</h3>
      <p class="text-xs text-slate-400 max-w-sm mx-auto mt-1">
        You're completely up to date. You will receive updates here whenever your ticket is called or your request status changes.
      </p>
    </div>
  <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($notifications as $n): ?>
        <div class="p-5 flex items-start space-x-4 transition <?= $n['is_read'] ? 'bg-white' : 'bg-blue-50/50' ?>">
          <div class="w-10 h-10 rounded-xl flex items-center justify-center text-lg flex-shrink-0 <?= $n['type'] === 'queue' ? 'bg-amber-100 text-amber-700' : ($n['type'] === 'request' ? 'bg-blue-100 text-ctu-blue' : 'bg-slate-100 text-slate-600') ?>">
            <i class="fa-solid <?= $n['type'] === 'queue' ? 'fa-ticket' : ($n['type'] === 'request' ? 'fa-file-lines' : 'fa-info') ?>"></i>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between mb-1">
              <h3 class="text-sm font-bold text-slate-800 truncate"><?= htmlspecialchars($n['title']) ?></h3>
              <span class="text-[11px] text-slate-400 ml-2 whitespace-nowrap"><?= time_ago($n['created_at']) ?></span>
            </div>
            <p class="text-xs text-slate-600 leading-relaxed"><?= htmlspecialchars($n['message']) ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

