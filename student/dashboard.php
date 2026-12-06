<?php
// student/dashboard.php - Student Home Dashboard
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);
$user = current_user();

// Handle Cancel Ticket action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_ticket') {
    require_valid_csrf(base_url('student/dashboard.php'));
    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    if ($ticketId > 0) {
        $tInfoStmt = $pdo->prepare("
            SELECT q.ticket_number, o.office_name, s.service_name
            FROM queue_tickets q
            JOIN offices o ON q.office_id = o.id
            JOIN services s ON q.service_id = s.id
            WHERE q.id = ? AND q.student_id = ? AND q.status = 'Waiting'
        ");
        $tInfoStmt->execute([$ticketId, $user['id']]);
        $tInfo = $tInfoStmt->fetch();

        $cancelStmt = $pdo->prepare("UPDATE queue_tickets SET status = 'Cancelled' WHERE id = ? AND student_id = ? AND status = 'Waiting'");
        $cancelStmt->execute([$ticketId, $user['id']]);
        if ($cancelStmt->rowCount() > 0) {
            $tNum = $tInfo['ticket_number'] ?? ('#' . $ticketId);
            notify_user_with_email(
                $pdo,
                $user['id'],
                'Queue Ticket Cancelled: ' . $tNum,
                'Your queue ticket ' . $tNum . ' was cancelled. You can generate another ticket whenever ready.',
                'queue',
                'notify_on_ticket_cancelled',
                [
                    'subject'   => '[CTU QueueEase] Queue Ticket Cancelled: ' . $tNum,
                    'meta'      => [
                        'Ticket Number' => $tNum,
                        'Office'        => $tInfo['office_name'] ?? '',
                        'Service'       => $tInfo['service_name'] ?? '',
                        'Status'        => 'Cancelled',
                    ],
                    'badge'     => ['text' => $tNum, 'sublabel' => 'Ticket Cancelled', 'tone' => 'rose'],
                    'cta_path'  => 'student/queue.php',
                    'cta_label' => 'Get New Ticket',
                ]
            );
            set_flash('success', 'Your queue ticket has been cancelled successfully.');
        } else {
            set_flash('error', 'Unable to cancel ticket (it may already be serving or completed).');
        }
        redirect(base_url('student/dashboard.php'));
    }
}

$pageTitle = 'Student Dashboard';
require_once __DIR__ . '/layout_header.php';

// 1. Fetch Student's active queue ticket for today
$ticketStmt = $pdo->prepare("
    SELECT q.*, o.office_name, o.office_code, o.location, s.service_name 
    FROM queue_tickets q
    JOIN offices o ON q.office_id = o.id
    JOIN services s ON q.service_id = s.id
    WHERE q.student_id = ? AND q.queue_date = CURDATE() AND q.status IN ('Waiting', 'Now Serving')
    ORDER BY q.id DESC
    LIMIT 1
");
$ticketStmt->execute([$user['id']]);
$activeTicket = $ticketStmt->fetch();

$aheadCount = 0;
$currentServing = 'None';
if ($activeTicket) {
    // Count people ahead in line
    if ($activeTicket['status'] === 'Waiting') {
        $aheadStmt = $pdo->prepare("
            SELECT COUNT(*) FROM queue_tickets 
            WHERE office_id = ? AND queue_date = CURDATE() AND status = 'Waiting' AND id < ?
        ");
        $aheadStmt->execute([$activeTicket['office_id'], $activeTicket['id']]);
        $aheadCount = $aheadStmt->fetchColumn();
    }

    // Current serving ticket in this office
    $servingStmt = $pdo->prepare("
        SELECT ticket_number FROM queue_tickets 
        WHERE office_id = ? AND queue_date = CURDATE() AND status = 'Now Serving' 
        ORDER BY called_at DESC LIMIT 1
    ");
    $servingStmt->execute([$activeTicket['office_id']]);
    $servingTicket = $servingStmt->fetch();
    if ($servingTicket) {
        $currentServing = $servingTicket['ticket_number'];
    }
}

// 2. Fetch all active campus offices & services count
$officesStmt = $pdo->query("
    SELECT o.*, 
    (SELECT COUNT(*) FROM services s WHERE s.office_id = o.id AND s.is_active = 1) as services_count,
    (SELECT COUNT(*) FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Waiting') as waiting_count,
    (SELECT ticket_number FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Now Serving' ORDER BY called_at DESC LIMIT 1) as current_serving
    FROM offices o 
    WHERE o.is_active = 1 
    ORDER BY o.id ASC
");
$offices = $officesStmt->fetchAll();

// 3. Fetch Student's Service Requests
$reqStmt = $pdo->prepare("
    SELECT r.*, o.office_name, s.service_name 
    FROM service_requests r
    JOIN offices o ON r.office_id = o.id
    JOIN services s ON r.service_id = s.id
    WHERE r.student_id = ?
    ORDER BY r.id DESC
    LIMIT 5
");
$reqStmt->execute([$user['id']]);
$serviceRequests = $reqStmt->fetchAll();

// Counts for stat badges
$reqCountStmt = $pdo->prepare("SELECT COUNT(*) FROM service_requests WHERE student_id = ? AND status IN ('Pending', 'Processing')");
$reqCountStmt->execute([$user['id']]);
$pendingReqCount = $reqCountStmt->fetchColumn();
?>

<!-- Welcome Banner -->
<div class="bg-gradient-to-r from-ctu-blue to-blue-900 rounded-2xl p-6 sm:p-8 text-white shadow-lg mb-8 relative overflow-hidden">
  <div class="absolute -right-6 -bottom-8 w-44 h-44 bg-ctu-gold/20 rounded-full blur-2xl"></div>
  <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
      <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-white/10 text-amber-300 border border-white/20 mb-3">
        <i class="fa-solid fa-calendar-day mr-1.5"></i> <?= date('l, F j, Y') ?>
      </span>
      <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">
        Welcome back, <?= htmlspecialchars($user['full_name']) ?>! 👋
      </h1>
      <p class="text-slate-200 text-sm mt-1 max-w-xl">
        Student ID: <span class="font-mono font-semibold text-amber-300"><?= htmlspecialchars($user['student_id_number']) ?></span> • 
        <?= htmlspecialchars($user['course'] ?: 'Undergraduate') ?> (<?= htmlspecialchars($user['year_level'] ?: 'Student') ?>)
      </p>
    </div>
    <div class="flex items-center gap-3">
      <a href="queue.php" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-ctu-gold hover:bg-amber-600 text-slate-900 shadow-md transition">
        <i class="fa-solid fa-ticket mr-2"></i> Get Queue Number
      </a>
      <a href="requests.php" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-white/10 hover:bg-white/20 text-white border border-white/20 transition">
        <i class="fa-solid fa-paper-plane mr-2"></i> Submit Request
      </a>
    </div>
  </div>
</div>

<!-- Quick Stats Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
  <!-- Card 1: Active Ticket -->
  <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex items-center justify-between">
    <div>
      <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Active Queue Ticket</p>
      <h3 class="text-2xl font-black text-slate-800 mt-1">
        <?= $activeTicket ? htmlspecialchars($activeTicket['ticket_number']) : '<span class="text-slate-400 text-lg font-normal">None</span>' ?>
      </h3>
      <p class="text-xs text-slate-500 mt-1">
        <?= $activeTicket ? htmlspecialchars($activeTicket['status']) : 'No queue in progress' ?>
      </p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-blue-50 text-ctu-blue flex items-center justify-center text-xl">
      <i class="fa-solid fa-ticket-simple"></i>
    </div>
  </div>

  <!-- Card 2: Pending Requests -->
  <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex items-center justify-between">
    <div>
      <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pending Requests</p>
      <h3 class="text-2xl font-black text-slate-800 mt-1"><?= $pendingReqCount ?></h3>
      <p class="text-xs text-slate-500 mt-1">Being reviewed by offices</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl">
      <i class="fa-solid fa-clock-rotate-left"></i>
    </div>
  </div>

  <!-- Card 3: Available Offices -->
  <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex items-center justify-between">
    <div>
      <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Campus Offices</p>
      <h3 class="text-2xl font-black text-slate-800 mt-1"><?= count($offices) ?></h3>
      <p class="text-xs text-slate-500 mt-1">Integrated online services</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl">
      <i class="fa-solid fa-building-columns"></i>
    </div>
  </div>

  <!-- Card 4: Unread Alerts -->
  <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex items-center justify-between">
    <div>
      <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Unread Alerts</p>
      <h3 class="text-2xl font-black text-slate-800 mt-1"><?= $unreadCount ?></h3>
      <p class="text-xs text-slate-500 mt-1">Status notifications</p>
    </div>
    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl">
      <i class="fa-solid fa-bell"></i>
    </div>
  </div>
</div>

<!-- Active Ticket Live Display Card (If Any) -->
<?php if ($activeTicket): ?>
<div class="bg-white rounded-2xl p-6 sm:p-7 border-2 <?= $activeTicket['status'] === 'Now Serving' ? 'border-emerald-500 ring-4 ring-emerald-100' : 'border-ctu-blue/30' ?> shadow-lg mb-8 relative">
  <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
    <div class="flex items-start space-x-4">
      <?php if ($activeTicket['office_code'] === 'SAO'): ?>
        <div class="w-16 h-16 rounded-2xl bg-white border-2 <?= $activeTicket['status'] === 'Now Serving' ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200' ?> flex items-center justify-center shadow-md p-1.5 flex-shrink-0">
          <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO Logo" class="max-h-full max-w-full object-contain">
        </div>
      <?php elseif ($activeTicket['office_code'] === 'CLN'): ?>
        <div class="w-16 h-16 rounded-2xl bg-white border-2 <?= $activeTicket['status'] === 'Now Serving' ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200' ?> flex items-center justify-center shadow-md p-1.5 flex-shrink-0">
          <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic Logo" class="max-h-full max-w-full object-contain">
        </div>
      <?php elseif ($activeTicket['office_code'] === 'SSG'): ?>
        <div class="w-16 h-16 rounded-2xl bg-white border-2 <?= $activeTicket['status'] === 'Now Serving' ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200' ?> flex items-center justify-center shadow-md p-1.5 flex-shrink-0">
          <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG Logo" class="max-h-full max-w-full object-contain">
        </div>
      <?php else: ?>
        <div class="w-16 h-16 rounded-2xl bg-white border-2 <?= $activeTicket['status'] === 'Now Serving' ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200' ?> flex items-center justify-center shadow-md p-1.5 flex-shrink-0">
          <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
        </div>
      <?php endif; ?>
      <div>
        <div class="flex items-center space-x-2">
          <?= render_status_badge($activeTicket['status']) ?>
          <span class="text-xs text-slate-500">Issued today at <?= date('h:i A', strtotime($activeTicket['created_at'])) ?></span>
        </div>
        <h2 class="text-lg font-bold text-slate-800 mt-1">
          <?= htmlspecialchars($activeTicket['office_name']) ?>
        </h2>
        <p class="text-xs font-medium text-slate-600">
          <i class="fa-solid fa-briefcase text-slate-400 mr-1"></i> <?= htmlspecialchars($activeTicket['service_name']) ?>
          <span class="mx-2">•</span>
          <i class="fa-solid fa-location-dot text-slate-400 mr-1"></i> <?= htmlspecialchars($activeTicket['location']) ?>
        </p>
      </div>
    </div>

    <!-- Live Position & Action -->
    <div class="w-full md:w-auto flex flex-col sm:flex-row items-center gap-4 border-t md:border-t-0 pt-4 md:pt-0 border-slate-100">
      <div class="text-center px-4 py-2 bg-slate-50 rounded-xl border border-slate-200 min-w-[130px]">
        <p class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Now Serving</p>
        <p class="text-xl font-black text-ctu-blue"><?= htmlspecialchars($currentServing) ?></p>
      </div>

      <?php if ($activeTicket['status'] === 'Waiting'): ?>
        <div class="text-center px-4 py-2 bg-amber-50 rounded-xl border border-amber-200 min-w-[130px]">
          <p class="text-[10px] uppercase font-bold text-amber-700 tracking-wider">Ahead in Line</p>
          <p class="text-xl font-black text-amber-800"><?= $aheadCount ?> <?= $aheadCount == 1 ? 'person' : 'people' ?></p>
        </div>

        <div class="flex items-center space-x-2">
          <!-- Print Slip Button -->
          <a href="ticket_slip.php?id=<?= $activeTicket['id'] ?>" target="_blank" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 transition flex items-center">
            <i class="fa-solid fa-print mr-1.5 text-ctu-blue"></i> Print Slip
          </a>

          <!-- Cancel Ticket Button -->
          <form method="POST" onsubmit="return confirm('Are you sure you want to cancel your queue ticket?');" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_ticket">
            <input type="hidden" name="ticket_id" value="<?= $activeTicket['id'] ?>">
            <button type="submit" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition">
              <i class="fa-solid fa-ban mr-1"></i> Cancel
            </button>
          </form>
        </div>
      <?php else: ?>
        <div class="flex items-center space-x-2">
          <a href="ticket_slip.php?id=<?= $activeTicket['id'] ?>" target="_blank" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 transition flex items-center">
            <i class="fa-solid fa-print mr-1.5 text-ctu-blue"></i> Print Slip
          </a>
          <div class="px-5 py-2.5 bg-emerald-500 text-white rounded-xl shadow font-bold text-sm flex items-center animate-pulse">
            <i class="fa-solid fa-bullhorn mr-2"></i> Please proceed to counter!
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Main 2-Column Section: Available Offices & Recent Requests -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
  
  <!-- Left 2 Cols: School Offices & Services -->
  <div class="lg:col-span-2 space-y-6">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-lg font-bold text-slate-800">Campus Offices &amp; Services</h2>
        <p class="text-xs text-slate-500">Select an office to get a queue number or submit documents</p>
      </div>
      <a href="queue.php" class="text-xs font-bold text-ctu-blue hover:underline">View All &rarr;</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <?php foreach ($offices as $office): ?>
        <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm hover:border-ctu-blue/40 transition flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between mb-3">
              <div class="flex items-center space-x-2">
                <?php if ($office['office_code'] === 'SAO'): ?>
                  <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO" class="h-6 w-auto object-contain">
                <?php elseif ($office['office_code'] === 'CLN'): ?>
                  <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic" class="h-6 w-auto object-contain">
                <?php elseif ($office['office_code'] === 'SSG'): ?>
                  <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG" class="h-6 w-auto object-contain">
                <?php else: ?>
                  <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU" class="h-6 w-auto object-contain">
                <?php endif; ?>
                <span class="px-2.5 py-1 bg-blue-50 text-ctu-blue font-mono font-bold text-xs rounded-lg border border-blue-100">
                  <?= htmlspecialchars($office['office_code']) ?>
                </span>
              </div>
              <span class="text-xs text-slate-500 flex items-center">
                <i class="fa-solid fa-users text-slate-400 mr-1.5"></i> 
                <strong><?= $office['waiting_count'] ?></strong> in queue
              </span>
            </div>
            <h3 class="font-bold text-slate-800 text-base leading-snug"><?= htmlspecialchars($office['office_name']) ?></h3>
            <p class="text-xs text-slate-500 mt-1 line-clamp-2"><?= htmlspecialchars($office['description']) ?></p>
            <p class="text-xs text-slate-400 mt-2">
              <i class="fa-solid fa-location-dot mr-1"></i> <?= htmlspecialchars($office['location']) ?>
            </p>
          </div>

          <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
            <span class="text-xs font-medium text-slate-600">
              Serving: <strong class="text-ctu-blue"><?= $office['current_serving'] ?: 'None' ?></strong>
            </span>
            <a href="queue.php?office_id=<?= $office['id'] ?>" class="px-3 py-1.5 bg-ctu-blue hover:bg-ctu-dark text-white rounded-lg text-xs font-semibold shadow-sm transition">
              Get Ticket
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Right 1 Col: Recent Service Requests -->
  <div class="space-y-6">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-lg font-bold text-slate-800">My Service Requests</h2>
        <p class="text-xs text-slate-500">Document &amp; application status</p>
      </div>
      <a href="requests.php" class="text-xs font-bold text-ctu-blue hover:underline">View All &rarr;</a>
    </div>

    <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
      <?php if (empty($serviceRequests)): ?>
        <div class="text-center py-8">
          <div class="w-12 h-12 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center text-xl mx-auto mb-2">
            <i class="fa-regular fa-folder-open"></i>
          </div>
          <p class="text-xs font-semibold text-slate-600">No requests submitted yet</p>
          <p class="text-[11px] text-slate-400 mt-1">Need a transcript, certificate, or clearance?</p>
          <a href="requests.php" class="mt-3 inline-block px-3 py-1.5 bg-ctu-blue text-white text-xs font-semibold rounded-lg shadow-sm">
            Submit a Request
          </a>
        </div>
      <?php else: ?>
        <div class="space-y-4">
          <?php foreach ($serviceRequests as $req): ?>
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
              <div class="flex items-center justify-between mb-1.5">
                <span class="text-xs font-mono font-bold text-ctu-blue"><?= htmlspecialchars($req['tracking_code']) ?></span>
                <?= render_status_badge($req['status']) ?>
              </div>
              <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($req['service_name']) ?></p>
              <p class="text-[11px] text-slate-500"><?= htmlspecialchars($req['office_name']) ?></p>

              <?php if (!empty($req['admin_remarks'])): ?>
                <div class="mt-2 p-2 bg-white rounded-lg border border-slate-200 text-[11px] text-slate-600">
                  <strong class="text-slate-700">Remarks:</strong> <?= htmlspecialchars($req['admin_remarks']) ?>
                </div>
              <?php endif; ?>

              <div class="mt-2 text-[10px] text-slate-400 flex items-center justify-between">
                <span>Submitted <?= time_ago($req['submitted_at']) ?></span>
                <a href="requests.php" class="text-ctu-blue hover:underline font-semibold">Details</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

