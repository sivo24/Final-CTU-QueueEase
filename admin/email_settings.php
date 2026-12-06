<?php
// admin/email_settings.php - Email Notification Configuration, Test Sender & Delivery Logs
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin']);
$user = current_user();

ensure_email_tables($pdo);

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf(base_url('admin/email_settings.php'));
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $current = get_email_settings($pdo);

        $isEnabled     = isset($_POST['is_enabled']) ? 1 : 0;
        $transportMode = in_array($_POST['transport_mode'] ?? '', ['smtp', 'phpmail', 'log_only'], true)
            ? $_POST['transport_mode']
            : 'log_only';
        $smtpHost      = trim($_POST['smtp_host'] ?? '');
        $smtpPort      = max(1, (int)($_POST['smtp_port'] ?? 587));
        $smtpEnc       = in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true)
            ? $_POST['smtp_encryption']
            : 'tls';
        $smtpUser      = trim($_POST['smtp_username'] ?? '');
        $newPass       = (string)($_POST['smtp_password'] ?? '');
        if (strcasecmp($smtpHost, 'smtp.gmail.com') === 0 && preg_match('/^[a-zA-Z]{4}(\s+[a-zA-Z]{4}){3}$/', trim($newPass))) {
            $newPass = preg_replace('/\s+/', '', $newPass);
        }
        $clearPass     = isset($_POST['clear_smtp_password']);
        $smtpPass      = $clearPass ? '' : ($newPass !== '' ? $newPass : ($current['smtp_password'] ?? ''));
        $fromEmail     = trim($_POST['from_email'] ?? '');
        $fromName      = trim($_POST['from_name'] ?? 'CTU QueueEase - Daanbantayan Campus');

        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid From Email address.');
            redirect(base_url('admin/email_settings.php'));
        }

        $upd = $pdo->prepare("
            UPDATE email_settings SET
                is_enabled = ?,
                transport_mode = ?,
                smtp_host = ?,
                smtp_port = ?,
                smtp_encryption = ?,
                smtp_username = ?,
                smtp_password = ?,
                from_email = ?,
                from_name = ?,
                notify_on_welcome = ?,
                notify_on_ticket_issued = ?,
                notify_on_ticket_called = ?,
                notify_on_ticket_completed = ?,
                notify_on_ticket_cancelled = ?,
                notify_on_request_submitted = ?,
                notify_on_request_updated = ?,
                notify_staff_on_request = ?
            WHERE id = 1
        ");
        $upd->execute([
            $isEnabled,
            $transportMode,
            $smtpHost ?: null,
            $smtpPort,
            $smtpEnc,
            $smtpUser ?: null,
            $smtpPass !== '' ? $smtpPass : null,
            $fromEmail,
            $fromName ?: 'CTU QueueEase',
            isset($_POST['notify_on_welcome']) ? 1 : 0,
            isset($_POST['notify_on_ticket_issued']) ? 1 : 0,
            isset($_POST['notify_on_ticket_called']) ? 1 : 0,
            isset($_POST['notify_on_ticket_completed']) ? 1 : 0,
            isset($_POST['notify_on_ticket_cancelled']) ? 1 : 0,
            isset($_POST['notify_on_request_submitted']) ? 1 : 0,
            isset($_POST['notify_on_request_updated']) ? 1 : 0,
            isset($_POST['notify_staff_on_request']) ? 1 : 0,
        ]);

        set_flash('success', 'Email notification settings saved.');
        redirect(base_url('admin/email_settings.php'));
    }

    if ($action === 'send_test') {
        $testEmail = trim($_POST['test_email'] ?? '');
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid recipient email for the test.');
            redirect(base_url('admin/email_settings.php'));
        }

        $rendered = render_email_template(
            'Test Email Notification',
            $user['full_name'],
            'This is a test email from CTU QueueEase to verify your email delivery configuration is working properly.',
            [
                'Triggered By' => $user['full_name'] . ' (' . $user['student_id_number'] . ')',
                'Sent At'      => date('F j, Y h:i:s A'),
                'Environment'  => $_SERVER['HTTP_HOST'] ?? 'localhost',
            ],
            ['text' => 'TEST OK', 'sublabel' => 'Email System Check', 'tone' => 'emerald'],
            'admin/email_settings.php',
            'Open Email Settings'
        );

        $res = send_system_email(
            $pdo,
            $testEmail,
            $user['full_name'],
            '[CTU QueueEase] Test Email Notification',
            $rendered['html'],
            $rendered['plain'],
            'test',
            (int)$user['id']
        );

        if ($res['status'] === 'sent') {
            set_flash('success', "Test email sent successfully to {$testEmail}!");
        } elseif ($res['status'] === 'logged') {
            set_flash('success', "Test email recorded in Delivery Logs (Log-Only mode active). Switch Transport Mode to SMTP to send externally.");
        } else {
            set_flash('error', 'Test email failed: ' . ($res['error'] ?? 'Unknown error'));
        }
        redirect(base_url('admin/email_settings.php'));
    }

    if ($action === 'clear_logs') {
        $pdo->exec("DELETE FROM email_logs");
        set_flash('success', 'Email delivery logs cleared.');
        redirect(base_url('admin/email_settings.php'));
    }
}

$settings = get_email_settings($pdo);

// Fetch recent email logs & summary counts
$counts = [
    'total'  => (int)$pdo->query("SELECT COUNT(*) FROM email_logs")->fetchColumn(),
    'sent'   => (int)$pdo->query("SELECT COUNT(*) FROM email_logs WHERE status = 'sent'")->fetchColumn(),
    'logged' => (int)$pdo->query("SELECT COUNT(*) FROM email_logs WHERE status = 'logged'")->fetchColumn(),
    'failed' => (int)$pdo->query("SELECT COUNT(*) FROM email_logs WHERE status = 'failed'")->fetchColumn(),
];

$logsStmt = $pdo->query("SELECT * FROM email_logs ORDER BY id DESC LIMIT 50");
$logs = $logsStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Email Notifications & SMTP';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Header -->
<div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Email Notification Settings</h1>
    <p class="text-xs text-slate-500">Configure SMTP delivery, toggle automated alerts for queue &amp; service requests, and inspect delivery logs.</p>
  </div>
  <div class="flex items-center space-x-2">
    <span class="px-3 py-1.5 rounded-xl text-xs font-bold border <?= !empty($settings['is_enabled']) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-300' ?>">
      <i class="fa-solid <?= !empty($settings['is_enabled']) ? 'fa-envelope-circle-check' : 'fa-envelope-open' ?> mr-1.5"></i>
      Emails <?= !empty($settings['is_enabled']) ? 'Enabled' : 'Disabled' ?>
      (<?= strtoupper(htmlspecialchars($settings['transport_mode'])) ?>)
    </span>
  </div>
</div>

<?php if (($settings['transport_mode'] ?? 'log_only') === 'log_only'): ?>
  <div class="mb-6 p-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 text-xs flex items-start space-x-3 shadow-sm">
    <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base mt-0.5"></i>
    <div>
      <strong class="block text-sm font-bold">Log-Only Mode Active — Emails Are Not Sent to External Inboxes Yet</strong>
      <p class="mt-0.5 leading-relaxed">
        Notifications are currently saved locally in the <strong>Delivery Logs</strong> table below for testing. To deliver real emails to student Gmail/campus inboxes, change <strong>Transport Mode</strong> to <strong>SMTP Server</strong>, enter your SMTP username and App Password, click <strong>Save Email Settings</strong>, and test with <strong>Send Test Email Now</strong>.
      </p>
    </div>
  </div>
<?php elseif ($settings['transport_mode'] === 'smtp' && (empty($settings['smtp_username']) || empty($settings['smtp_password']))): ?>
  <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-300 text-rose-900 text-xs flex items-start space-x-3 shadow-sm">
    <i class="fa-solid fa-circle-exclamation text-rose-600 text-base mt-0.5"></i>
    <div>
      <strong class="block text-sm font-bold">SMTP Credentials Incomplete</strong>
      <p class="mt-0.5">SMTP mode is selected, but SMTP Username or Password is missing. Enter both below and save before sending emails.</p>
    </div>
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">

  <!-- Left 2 Cols: Configuration Form -->
  <div class="xl:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center space-x-2.5">
        <div class="w-9 h-9 rounded-xl bg-blue-50 text-ctu-blue flex items-center justify-center">
          <i class="fa-solid fa-sliders"></i>
        </div>
        <div>
          <h2 class="text-sm font-bold text-slate-800">Mail Transport &amp; Triggers</h2>
          <p class="text-[11px] text-slate-400">Supports Gmail App Passwords, Outlook/Office 365, Mailtrap, PHP mail(), or Log-Only testing</p>
        </div>
      </div>

      <!-- Quick Presets -->
      <div class="flex items-center space-x-1.5 text-[11px]">
        <span class="text-slate-400 font-semibold mr-1">Presets:</span>
        <button type="button" onclick="applyPreset('gmail')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">Gmail</button>
        <button type="button" onclick="applyPreset('outlook')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">Outlook</button>
        <button type="button" onclick="applyPreset('mailpit')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">Local 1025</button>
      </div>
    </div>

    <form method="POST" action="email_settings.php" class="p-6 space-y-6">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_settings">

      <!-- Master & Transport -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-slate-50 rounded-xl border border-slate-200">
        <label class="flex items-start space-x-3 cursor-pointer">
          <input type="checkbox" name="is_enabled" value="1" <?= !empty($settings['is_enabled']) ? 'checked' : '' ?>
            class="mt-1 h-4 w-4 rounded border-slate-300 text-ctu-blue focus:ring-ctu-blue">
          <div>
            <span class="text-xs font-bold text-slate-800 block">Enable Email Notifications</span>
            <span class="text-[11px] text-slate-500">Master toggle for all automated email alerts.</span>
          </div>
        </label>

        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Transport Mode</label>
          <select id="transportMode" name="transport_mode"
            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue">
            <option value="smtp" <?= ($settings['transport_mode'] === 'smtp') ? 'selected' : '' ?>>SMTP Server (Recommended)</option>
            <option value="phpmail" <?= ($settings['transport_mode'] === 'phpmail') ? 'selected' : '' ?>>PHP mail() Function</option>
            <option value="log_only" <?= ($settings['transport_mode'] === 'log_only') ? 'selected' : '' ?>>Log Only (Testing / No External Send)</option>
          </select>
        </div>
      </div>

      <!-- Sender Identity -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">From Email *</label>
          <input type="email" name="from_email" required value="<?= htmlspecialchars($settings['from_email'] ?? 'no-reply@ctu.edu.ph') ?>"
            class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">From Display Name</label>
          <input type="text" name="from_name" value="<?= htmlspecialchars($settings['from_name'] ?? 'CTU QueueEase - Daanbantayan Campus') ?>"
            class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
      </div>

      <!-- SMTP Credentials -->
      <div class="pt-4 border-t border-slate-100">
        <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">SMTP Server Settings</h3>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
          <div class="sm:col-span-1">
            <label class="block text-xs font-semibold text-slate-600 mb-1">SMTP Host</label>
            <input id="smtpHost" type="text" name="smtp_host" placeholder="smtp.gmail.com"
              value="<?= htmlspecialchars($settings['smtp_host'] ?? '') ?>"
              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Port</label>
            <input id="smtpPort" type="number" name="smtp_port" min="1" max="65535"
              value="<?= (int)($settings['smtp_port'] ?? 587) ?>"
              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Encryption</label>
            <select id="smtpEnc" name="smtp_encryption"
              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
              <option value="tls" <?= ($settings['smtp_encryption'] === 'tls') ? 'selected' : '' ?>>STARTTLS (Port 587)</option>
              <option value="ssl" <?= ($settings['smtp_encryption'] === 'ssl') ? 'selected' : '' ?>>SSL/TLS (Port 465)</option>
              <option value="none" <?= ($settings['smtp_encryption'] === 'none') ? 'selected' : '' ?>>None (Port 25/1025)</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">SMTP Username / Email</label>
            <input type="text" name="smtp_username" autocomplete="off" placeholder="your-account@gmail.com"
              value="<?= htmlspecialchars($settings['smtp_username'] ?? '') ?>"
              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">
              SMTP Password / App Password
              <?php if (!empty($settings['smtp_password'])): ?>
                <span class="text-emerald-600 font-bold">(Saved)</span>
              <?php endif; ?>
            </label>
            <div class="relative">
              <input type="password" name="smtp_password" autocomplete="new-password"
                placeholder="<?= !empty($settings['smtp_password']) ? 'Leave blank to keep existing password' : 'Enter SMTP password / app password' ?>"
                class="w-full pl-3.5 pr-10 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
              <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
                class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-ctu-blue focus:outline-none">
                <i class="fa-solid fa-eye"></i>
              </button>
            </div>
            <?php if (!empty($settings['smtp_password'])): ?>
              <label class="inline-flex items-center space-x-1.5 mt-1.5 text-[11px] text-slate-500 cursor-pointer">
                <input type="checkbox" name="clear_smtp_password" value="1" class="rounded border-slate-300">
                <span>Clear saved password</span>
              </label>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Notification Event Toggles -->
      <div class="pt-4 border-t border-slate-100">
        <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">Notification Triggers</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
          <?php
          $triggers = [
            ['notify_on_ticket_called',     'Queue Ticket Called (Now Serving)',   'Urgent alert when student number is called at counter'],
            ['notify_on_ticket_issued',     'Queue Ticket Issued',                 'Confirmation email with ticket number and office'],
            ['notify_on_ticket_completed',  'Queue Transaction Completed',         'Receipt notice when counter marks ticket completed'],
            ['notify_on_ticket_cancelled',  'Queue Ticket Cancelled / No-Show',    'Alert when ticket is cancelled by student or staff'],
            ['notify_on_request_submitted', 'Service Request Submitted',           'Tracking code confirmation when student submits request'],
            ['notify_on_request_updated',   'Service Request Status Updated',      'Alert when status changes or staff adds remarks'],
            ['notify_staff_on_request',     'Staff Alert on New Request',          'Notify assigned office staff when new request arrives'],
            ['notify_on_welcome',           'Student Registration Welcome',        'Welcome email when a new student registers'],
          ];
          foreach ($triggers as [$key, $label, $desc]): ?>
            <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition">
              <input type="checkbox" name="<?= $key ?>" value="1" <?= !empty($settings[$key]) ? 'checked' : '' ?>
                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-ctu-blue focus:ring-ctu-blue">
              <div>
                <span class="font-bold text-slate-800 block"><?= htmlspecialchars($label) ?></span>
                <span class="text-[11px] text-slate-500"><?= htmlspecialchars($desc) ?></span>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="pt-2 flex justify-end">
        <button type="submit" class="px-5 py-2.5 bg-ctu-blue hover:bg-ctu-dark text-white text-xs font-bold rounded-xl shadow transition flex items-center space-x-2">
          <i class="fa-solid fa-floppy-disk text-amber-300"></i>
          <span>Save Email Settings</span>
        </button>
      </div>
    </form>
  </div>

  <!-- Right 1 Col: Test Email & Delivery Summary -->
  <div class="xl:col-span-1 space-y-6">
    <!-- Send Test Email -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
      <div class="flex items-center space-x-2.5 mb-4 pb-3 border-b border-slate-100">
        <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
          <i class="fa-solid fa-paper-plane"></i>
        </div>
        <div>
          <h2 class="text-sm font-bold text-slate-800">Send Test Email</h2>
          <p class="text-[11px] text-slate-400">Verify transport and template</p>
        </div>
      </div>

      <form method="POST" action="email_settings.php" class="space-y-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="send_test">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Recipient Email *</label>
          <input type="email" name="test_email" required value="<?= htmlspecialchars($user['email']) ?>"
            class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <button type="submit" class="w-full py-2.5 px-4 bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs rounded-xl shadow transition flex items-center justify-center space-x-2">
          <i class="fa-solid fa-paper-plane"></i>
          <span>Send Test Email Now</span>
        </button>
      </form>

      <div class="mt-4 p-3 rounded-xl bg-blue-50 border border-blue-200 text-[11px] text-slate-600 leading-relaxed">
        <strong class="text-ctu-blue block mb-1"><i class="fa-solid fa-circle-info mr-1"></i> Gmail Setup Guide</strong>
        1. Click the <strong>Gmail</strong> preset button.<br>
        2. Set both <strong>From Email</strong> and <strong>SMTP Username</strong> to your Gmail address.<br>
        3. Turn on 2-Step Verification in your Google Account and generate a 16-character <strong>App Password</strong> for the SMTP Password field (without spaces).
      </div>
    </div>

    <!-- Delivery Summary -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
      <h2 class="text-sm font-bold text-slate-800 mb-4">Delivery Summary</h2>
      <div class="grid grid-cols-2 gap-3 text-center">
        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
          <span class="text-[10px] font-bold uppercase text-slate-400 block">Total</span>
          <span class="text-xl font-black text-slate-800"><?= $counts['total'] ?></span>
        </div>
        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
          <span class="text-[10px] font-bold uppercase text-emerald-700 block">Sent</span>
          <span class="text-xl font-black text-emerald-700"><?= $counts['sent'] ?></span>
        </div>
        <div class="p-3 rounded-xl bg-blue-50 border border-blue-200">
          <span class="text-[10px] font-bold uppercase text-blue-700 block">Logged</span>
          <span class="text-xl font-black text-blue-700"><?= $counts['logged'] ?></span>
        </div>
        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200">
          <span class="text-[10px] font-bold uppercase text-rose-700 block">Failed</span>
          <span class="text-xl font-black text-rose-700"><?= $counts['failed'] ?></span>
        </div>
      </div>
    </div>
  </div>

</div>

<!-- Email Delivery Logs -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-base font-bold text-slate-800">Recent Email Delivery Logs</h2>
      <p class="text-xs text-slate-500">Latest 50 outgoing email notifications and simulated previews</p>
    </div>
    <?php if (!empty($logs)): ?>
      <form method="POST" action="email_settings.php" onsubmit="return confirm('Clear all email delivery logs?');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear_logs">
        <button type="submit" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold transition">
          <i class="fa-solid fa-trash-can mr-1"></i> Clear Logs
        </button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (empty($logs)): ?>
    <div class="p-10 text-center text-slate-400">
      <i class="fa-regular fa-envelope text-3xl mb-2 text-slate-300"></i>
      <p class="text-sm font-semibold text-slate-600">No Email Logs Yet</p>
      <p class="text-xs text-slate-400 mt-1">Send a test email or trigger a queue/request notification to view logs here.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
            <th class="py-3 px-4">Time</th>
            <th class="py-3 px-4">Recipient</th>
            <th class="py-3 px-4">Event</th>
            <th class="py-3 px-4">Subject</th>
            <th class="py-3 px-4">Status</th>
            <th class="py-3 px-4 text-right">Preview</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-xs">
          <?php foreach ($logs as $idx => $log): ?>
            <tr class="hover:bg-slate-50 transition">
              <td class="py-3 px-4 text-slate-500 whitespace-nowrap">
                <?= date('M d, h:i A', strtotime($log['created_at'])) ?>
              </td>
              <td class="py-3 px-4 whitespace-nowrap">
                <span class="font-bold text-slate-800 block"><?= htmlspecialchars($log['recipient_name'] ?: 'User') ?></span>
                <span class="text-[11px] text-slate-500"><?= htmlspecialchars($log['recipient_email']) ?></span>
              </td>
              <td class="py-3 px-4 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">
                  <?= htmlspecialchars($log['event_type']) ?>
                </span>
              </td>
              <td class="py-3 px-4 max-w-xs">
                <span class="font-semibold text-slate-800 block truncate"><?= htmlspecialchars($log['subject']) ?></span>
                <?php if (!empty($log['error_message'])): ?>
                  <span class="text-[10px] text-slate-500 block truncate" title="<?= htmlspecialchars($log['error_message']) ?>">
                    <?= htmlspecialchars($log['error_message']) ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="py-3 px-4 whitespace-nowrap">
                <?php
                $badgeCls = match ($log['status']) {
                    'sent'    => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                    'logged'  => 'bg-blue-100 text-blue-800 border-blue-300',
                    'failed'  => 'bg-rose-100 text-rose-800 border-rose-300',
                    default   => 'bg-slate-100 text-slate-700 border-slate-300',
                };
                ?>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold border uppercase <?= $badgeCls ?>">
                  <?= htmlspecialchars($log['status']) ?>
                </span>
              </td>
              <td class="py-3 px-4 text-right whitespace-nowrap">
                <button type="button" onclick='previewEmail(<?= json_encode($log['subject']) ?>, <?= json_encode($log['body_html']) ?>)'
                  class="px-3 py-1 bg-slate-800 hover:bg-slate-900 text-amber-300 font-bold text-[11px] rounded-lg transition">
                  <i class="fa-solid fa-eye mr-1"></i> View
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Email HTML Preview Modal -->
<div id="emailPreviewModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[90vh]">
    <div class="bg-slate-900 px-5 py-4 text-white flex items-center justify-between border-b-2 border-amber-400">
      <div class="min-w-0 pr-4">
        <span class="text-[10px] uppercase tracking-wider text-amber-300 font-bold block">Email Preview</span>
        <h3 id="previewSubject" class="font-bold text-sm truncate"></h3>
      </div>
      <button type="button" onclick="document.getElementById('emailPreviewModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <iframe id="previewFrame" class="w-full h-[520px] bg-slate-100 border-0" sandbox=""></iframe>
  </div>
</div>

<script>
  function applyPreset(type) {
    const mode = document.getElementById('transportMode');
    const host = document.getElementById('smtpHost');
    const port = document.getElementById('smtpPort');
    const enc  = document.getElementById('smtpEnc');
    mode.value = 'smtp';
    if (type === 'gmail') {
      host.value = 'smtp.gmail.com';
      port.value = 587;
      enc.value  = 'tls';
    } else if (type === 'outlook') {
      host.value = 'smtp.office365.com';
      port.value = 587;
      enc.value  = 'tls';
    } else if (type === 'mailpit') {
      host.value = '127.0.0.1';
      port.value = 1025;
      enc.value  = 'none';
    }
  }

  function previewEmail(subject, html) {
    document.getElementById('previewSubject').textContent = subject;
    document.getElementById('previewFrame').srcdoc = html;
    document.getElementById('emailPreviewModal').classList.remove('hidden');
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
