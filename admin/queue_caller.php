<?php
// admin/queue_caller.php - Digital Queue Calling Desk
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin', 'staff']);
$user = current_user();

// Determine active office for this desk
$allOffices = $pdo->query("SELECT * FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll();

if ($user['role'] === 'staff' && !empty($user['office_id'])) {
    $activeOfficeId = (int)$user['office_id'];
} else {
    $activeOfficeId = (int)($_GET['office_id'] ?? ($allOffices[0]['id'] ?? 1));
}

// Fetch active office details
$offStmt = $pdo->prepare("SELECT * FROM offices WHERE id = ?");
$offStmt->execute([$activeOfficeId]);
$office = $offStmt->fetch();

if (!$office) {
    die("Office not found.");
}

// ==========================================
// HANDLE ACTIONS
// ==========================================

// Action 1: Call Next Ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'call_next') {
    require_valid_csrf(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));

    $nextTicket = null;
    $pdo->beginTransaction();
    try {
        // If there is an existing 'Now Serving' ticket, automatically complete it
        $prevServingStmt = $pdo->prepare("
            UPDATE queue_tickets 
            SET status = 'Completed', completed_at = NOW() 
            WHERE office_id = ? AND queue_date = CURDATE() AND status = 'Now Serving'
        ");
        $prevServingStmt->execute([$activeOfficeId]);

        // Find the next waiting ticket (locked for update to prevent concurrent double-call)
        $nextStmt = $pdo->prepare("
            SELECT q.id, q.ticket_number, q.student_id, s.service_name
            FROM queue_tickets q
            JOIN services s ON q.service_id = s.id
            WHERE q.office_id = ? AND q.queue_date = CURDATE() AND q.status = 'Waiting' 
            ORDER BY q.queue_order ASC LIMIT 1 FOR UPDATE
        ");
        $nextStmt->execute([$activeOfficeId]);
        $nextTicket = $nextStmt->fetch();

        if ($nextTicket) {
            $updateStmt = $pdo->prepare("
                UPDATE queue_tickets 
                SET status = 'Now Serving', called_at = NOW() 
                WHERE id = ? AND office_id = ?
            ");
            $updateStmt->execute([$nextTicket['id'], $activeOfficeId]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CTUQueueEase] call_next error: ' . $e->getMessage());
        set_flash('error', 'Could not advance the queue. Please try again.');
        redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
    }

    if ($nextTicket) {
        // Push notification + email to the student
        notify_user_with_email(
            $pdo,
            $nextTicket['student_id'],
            'NOW SERVING: ' . $nextTicket['ticket_number'],
            'Your number ' . $nextTicket['ticket_number'] . ' is NOW BEING SERVED at ' . $office['office_name'] . ' (' . $office['location'] . '). Please proceed immediately to the counter!',
            'queue',
            'notify_on_ticket_called',
            [
                'subject'   => '[CTU QueueEase] NOW SERVING: ' . $nextTicket['ticket_number'] . ' (' . $office['office_code'] . ')',
                'meta'      => [
                    'Ticket Number' => $nextTicket['ticket_number'],
                    'Office'        => $office['office_name'],
                    'Location'      => $office['location'],
                    'Service'       => $nextTicket['service_name'] ?? '',
                    'Status'        => 'Now Serving',
                ],
                'badge'     => ['text' => $nextTicket['ticket_number'], 'sublabel' => 'Now Serving at Counter', 'tone' => 'emerald'],
                'cta_path'  => 'student/queue.php',
                'cta_label' => 'View Queue Status',
            ]
        );

        set_flash('success', 'Called Ticket ' . $nextTicket['ticket_number'] . ' successfully!');
    } else {
        set_flash('info', 'There are no students waiting in line for ' . htmlspecialchars($office['office_name']) . '.');
    }
    redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
}

// Action 2: Serve Specific Ticket Directly
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'serve_specific') {
    require_valid_csrf(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    if ($ticketId > 0) {
        $target = null;
        $pdo->beginTransaction();
        try {
            $tStmt = $pdo->prepare("
                SELECT q.ticket_number, q.student_id, s.service_name
                FROM queue_tickets q
                JOIN services s ON q.service_id = s.id
                WHERE q.id = ? AND q.office_id = ? AND q.status = 'Waiting'
                FOR UPDATE
            ");
            $tStmt->execute([$ticketId, $activeOfficeId]);
            $target = $tStmt->fetch();

            if ($target) {
                // Complete previous only if target ticket is valid for this office
                $pdo->prepare("UPDATE queue_tickets SET status = 'Completed', completed_at = NOW() WHERE office_id = ? AND queue_date = CURDATE() AND status = 'Now Serving'")
                    ->execute([$activeOfficeId]);

                $pdo->prepare("UPDATE queue_tickets SET status = 'Now Serving', called_at = NOW() WHERE id = ? AND office_id = ?")
                    ->execute([$ticketId, $activeOfficeId]);
            }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[CTUQueueEase] serve_specific error: ' . $e->getMessage());
            set_flash('error', 'Could not serve the selected ticket. Please try again.');
            redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
        }

        if ($target) {
            notify_user_with_email(
                $pdo,
                $target['student_id'],
                'NOW SERVING: ' . $target['ticket_number'],
                'Your number ' . $target['ticket_number'] . ' is NOW BEING SERVED at ' . $office['office_name'] . ' (' . $office['location'] . '). Please proceed to the counter!',
                'queue',
                'notify_on_ticket_called',
                [
                    'subject'   => '[CTU QueueEase] NOW SERVING: ' . $target['ticket_number'] . ' (' . $office['office_code'] . ')',
                    'meta'      => [
                        'Ticket Number' => $target['ticket_number'],
                        'Office'        => $office['office_name'],
                        'Location'      => $office['location'],
                        'Service'       => $target['service_name'] ?? '',
                        'Status'        => 'Now Serving',
                    ],
                    'badge'     => ['text' => $target['ticket_number'], 'sublabel' => 'Now Serving at Counter', 'tone' => 'emerald'],
                    'cta_path'  => 'student/queue.php',
                    'cta_label' => 'View Queue Status',
                ]
            );
            set_flash('success', 'Now serving ' . $target['ticket_number'] . '!');
        } else {
            set_flash('error', 'Ticket not found or no longer waiting.');
        }
    }
    redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
}

// Action 3: Mark Current Ticket as Completed
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_completed') {
    require_valid_csrf(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $tStmt = $pdo->prepare("
        SELECT q.student_id, q.ticket_number, s.service_name
        FROM queue_tickets q
        JOIN services s ON q.service_id = s.id
        WHERE q.id = ? AND q.office_id = ?
    ");
    $tStmt->execute([$ticketId, $activeOfficeId]);
    $tRow = $tStmt->fetch();

    $upd = $pdo->prepare("UPDATE queue_tickets SET status = 'Completed', completed_at = NOW() WHERE id = ? AND office_id = ? AND status = 'Now Serving'");
    $upd->execute([$ticketId, $activeOfficeId]);

    if ($tRow && $upd->rowCount() > 0) {
        notify_user_with_email(
            $pdo,
            $tRow['student_id'],
            'Transaction Completed: ' . $tRow['ticket_number'],
            'Your transaction for ticket ' . $tRow['ticket_number'] . ' has been completed at ' . $office['office_name'] . '. Thank you!',
            'queue',
            'notify_on_ticket_completed',
            [
                'subject'   => '[CTU QueueEase] Transaction Completed: ' . $tRow['ticket_number'],
                'meta'      => [
                    'Ticket Number' => $tRow['ticket_number'],
                    'Office'        => $office['office_name'],
                    'Service'       => $tRow['service_name'] ?? '',
                    'Status'        => 'Completed',
                ],
                'badge'     => ['text' => $tRow['ticket_number'], 'sublabel' => 'Transaction Completed', 'tone' => 'blue'],
                'cta_path'  => 'student/queue.php',
                'cta_label' => 'View Queue History',
            ]
        );
        set_flash('success', 'Ticket marked as Completed.');
    }
    redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
}

// Action 4: Mark as Cancelled / No-Show
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_cancelled') {
    require_valid_csrf(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $tStmt = $pdo->prepare("
        SELECT q.student_id, q.ticket_number, s.service_name
        FROM queue_tickets q
        JOIN services s ON q.service_id = s.id
        WHERE q.id = ? AND q.office_id = ?
    ");
    $tStmt->execute([$ticketId, $activeOfficeId]);
    $tRow = $tStmt->fetch();

    $upd = $pdo->prepare("UPDATE queue_tickets SET status = 'Cancelled' WHERE id = ? AND office_id = ? AND status IN ('Waiting', 'Now Serving')");
    $upd->execute([$ticketId, $activeOfficeId]);

    if ($tRow && $upd->rowCount() > 0) {
        notify_user_with_email(
            $pdo,
            $tRow['student_id'],
            'Ticket Cancelled: ' . $tRow['ticket_number'],
            'Your ticket was marked as cancelled/no-show at ' . $office['office_name'] . '.',
            'queue',
            'notify_on_ticket_cancelled',
            [
                'subject'   => '[CTU QueueEase] Ticket Cancelled (No-Show): ' . $tRow['ticket_number'],
                'meta'      => [
                    'Ticket Number' => $tRow['ticket_number'],
                    'Office'        => $office['office_name'],
                    'Service'       => $tRow['service_name'] ?? '',
                    'Status'        => 'Cancelled / No-Show',
                ],
                'badge'     => ['text' => $tRow['ticket_number'], 'sublabel' => 'Ticket Cancelled', 'tone' => 'rose'],
                'cta_path'  => 'student/queue.php',
                'cta_label' => 'Get New Ticket',
            ]
        );
        set_flash('warning', 'Ticket marked as Cancelled (No-show).');
    }
    redirect(base_url('admin/queue_caller.php?office_id=' . $activeOfficeId));
}

// ==========================================
// FETCH CURRENT DESK DATA
// ==========================================

// Currently Serving Ticket
$servingStmt = $pdo->prepare("
    SELECT q.*, s.service_name, u.full_name, u.student_id_number, u.course, u.year_level, u.contact_number
    FROM queue_tickets q
    JOIN services s ON q.service_id = s.id
    JOIN users u ON q.student_id = u.id
    WHERE q.office_id = ? AND q.queue_date = CURDATE() AND q.status = 'Now Serving'
    ORDER BY q.called_at DESC LIMIT 1
");
$servingStmt->execute([$activeOfficeId]);
$currentServing = $servingStmt->fetch();

// Waiting Tickets List
$waitingStmt = $pdo->prepare("
    SELECT q.*, s.service_name, s.estimated_minutes, u.full_name, u.student_id_number, u.course, u.year_level
    FROM queue_tickets q
    JOIN services s ON q.service_id = s.id
    JOIN users u ON q.student_id = u.id
    WHERE q.office_id = ? AND q.queue_date = CURDATE() AND q.status = 'Waiting'
    ORDER BY q.queue_order ASC
");
$waitingStmt->execute([$activeOfficeId]);
$waitingList = $waitingStmt->fetchAll();

// Completed Tickets Today (Last 5)
$completedStmt = $pdo->prepare("
    SELECT q.*, s.service_name, u.full_name, u.student_id_number
    FROM queue_tickets q
    JOIN services s ON q.service_id = s.id
    JOIN users u ON q.student_id = u.id
    WHERE q.office_id = ? AND q.queue_date = CURDATE() AND q.status = 'Completed'
    ORDER BY q.completed_at DESC LIMIT 5
");
$completedStmt->execute([$activeOfficeId]);
$completedList = $completedStmt->fetchAll();

$pageTitle = 'Queue Calling Desk';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Desk Header & Office Selector -->
<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
  <div class="flex items-center space-x-3">
    <?php if ($office['office_code'] === 'SAO'): ?>
      <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO Logo" class="h-12 w-12 object-contain bg-white rounded-xl p-1 shadow border border-slate-200">
    <?php elseif ($office['office_code'] === 'CLN'): ?>
      <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic Logo" class="h-12 w-12 object-contain bg-white rounded-xl p-1 shadow border border-slate-200">
    <?php elseif ($office['office_code'] === 'SSG'): ?>
      <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG Logo" class="h-12 w-12 object-contain bg-white rounded-xl p-1 shadow border border-slate-200">
    <?php else: ?>
      <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Logo" class="h-12 w-12 object-contain bg-white rounded-xl p-1 shadow border border-slate-200">
    <?php endif; ?>
    <div>
      <h1 class="text-2xl font-black text-slate-800">
        <?= htmlspecialchars($office['office_name']) ?> — Calling Desk
      </h1>
      <p class="text-xs text-slate-500">
        <i class="fa-solid fa-location-dot mr-1 text-slate-400"></i> <?= htmlspecialchars($office['location']) ?> 
        • Prefix: <strong class="text-ctu-blue"><?= htmlspecialchars($office['counter_prefix']) ?></strong>
      </p>
    </div>
  </div>

  <?php if ($user['role'] === 'admin'): ?>
    <!-- Admin can switch between offices -->
    <div class="flex items-center space-x-2">
      <span class="text-xs font-bold text-slate-500">Switch Counter:</span>
      <select onchange="window.location.href='queue_caller.php?office_id=' + this.value" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-ctu-blue shadow-sm">
        <?php foreach ($allOffices as $o): ?>
          <option value="<?= $o['id'] ?>" <?= ($activeOfficeId == $o['id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($o['office_name']) ?> (<?= htmlspecialchars($o['office_code']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
</div>

<!-- Main Desk Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">

  <!-- Left 1 Col: NOW SERVING Counter Box -->
  <div class="lg:col-span-1">
    <div class="bg-white rounded-3xl p-6 sm:p-7 border-2 <?= $currentServing ? 'border-amber-400 shadow-xl' : 'border-slate-200 shadow-sm' ?> sticky top-20 text-center">
      
      <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 border border-amber-300 mb-4">
        <span class="w-2 h-2 rounded-full bg-amber-500 mr-2 animate-ping"></span>
        NOW SERVING AT COUNTER
      </span>

      <?php if ($office['office_code'] === 'SAO'): ?>
        <div class="mb-4 flex justify-center">
          <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO Logo" class="h-9 object-contain">
        </div>
      <?php elseif ($office['office_code'] === 'CLN'): ?>
        <div class="mb-4 flex justify-center">
          <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic Logo" class="h-9 object-contain">
        </div>
      <?php elseif ($office['office_code'] === 'SSG'): ?>
        <div class="mb-4 flex justify-center">
          <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG Logo" class="h-9 object-contain">
        </div>
      <?php else: ?>
        <div class="mb-4 flex justify-center">
          <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Logo" class="h-9 object-contain">
        </div>
      <?php endif; ?>

      <?php if ($currentServing): ?>
        <!-- Big Ticket Display -->
        <div class="py-6 px-4 bg-slate-900 rounded-2xl text-white shadow-inner mb-5 relative overflow-hidden">
          <div class="absolute -right-4 -bottom-4 w-24 h-24 bg-amber-500/20 rounded-full blur-xl"></div>
          <span class="text-xs text-amber-300 font-mono font-bold uppercase tracking-widest block">TICKET NUMBER</span>
          <h2 class="text-5xl font-black tracking-tight text-white mt-1 mb-2 font-mono">
            <?= htmlspecialchars($currentServing['ticket_number']) ?>
          </h2>
          <span class="inline-block px-3 py-1 bg-emerald-500/20 text-emerald-300 rounded-lg text-xs font-semibold border border-emerald-500/30">
            Called at <?= date('h:i A', strtotime($currentServing['called_at'])) ?>
          </span>
        </div>

        <!-- Student Info Card -->
        <div class="bg-slate-50 rounded-2xl p-4 text-left border border-slate-200 mb-6 text-xs space-y-2">
          <div class="flex justify-between items-center pb-2 border-b border-slate-200">
            <span class="text-slate-500">Student:</span>
            <strong class="text-slate-800 text-sm"><?= htmlspecialchars($currentServing['full_name']) ?></strong>
          </div>
          <div class="flex justify-between items-center">
            <span class="text-slate-500">ID Number:</span>
            <span class="font-mono font-bold text-ctu-blue"><?= htmlspecialchars($currentServing['student_id_number']) ?></span>
          </div>
          <div class="flex justify-between items-center">
            <span class="text-slate-500">Program:</span>
            <span class="text-slate-700"><?= htmlspecialchars($currentServing['course'] ?: 'N/A') ?> (<?= htmlspecialchars($currentServing['year_level'] ?: '') ?>)</span>
          </div>
          <div class="flex justify-between items-center pt-1 border-t border-slate-200">
            <span class="text-slate-500">Service:</span>
            <strong class="text-amber-800"><?= htmlspecialchars($currentServing['service_name']) ?></strong>
          </div>
        </div>

        <!-- Re-announce Voice Button -->
        <button type="button" onclick="announceCurrent()" class="w-full py-2 px-3 mb-3 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold border border-slate-300 transition flex items-center justify-center space-x-1.5">
          <i class="fa-solid fa-volume-high text-amber-600"></i>
          <span>Re-announce Call (Voice)</span>
        </button>

        <!-- Current Serving Actions -->
        <div class="grid grid-cols-2 gap-3 mb-4">
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_completed">
            <input type="hidden" name="ticket_id" value="<?= $currentServing['id'] ?>">
            <button type="submit" class="w-full py-2.5 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow transition flex items-center justify-center space-x-1.5">
              <i class="fa-solid fa-circle-check"></i>
              <span>Complete</span>
            </button>
          </form>

          <form method="POST" onsubmit="return confirm('Mark this student as No-Show / Cancelled?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_cancelled">
            <input type="hidden" name="ticket_id" value="<?= $currentServing['id'] ?>">
            <button type="submit" class="w-full py-2.5 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold transition flex items-center justify-center space-x-1.5">
              <i class="fa-solid fa-ban"></i>
              <span>No-Show</span>
            </button>
          </form>
        </div>

      <?php else: ?>
        <div class="py-12 px-4 bg-slate-50 rounded-2xl border-2 border-dashed border-slate-200 mb-6 text-slate-400">
          <i class="fa-solid fa-hand-holding-hand text-3xl mb-2"></i>
          <p class="text-sm font-bold text-slate-600">Counter is Idle</p>
          <p class="text-xs text-slate-400 mt-1">Ready to serve next student</p>
        </div>
      <?php endif; ?>

      <!-- Big Call Next Button -->
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="call_next">
        <button type="submit" class="w-full py-3.5 px-4 bg-ctu-blue hover:bg-ctu-dark text-white font-black text-sm rounded-2xl shadow-lg hover:shadow-xl transition flex items-center justify-center space-x-2 border-b-4 border-amber-400 active:translate-y-0.5">
          <i class="fa-solid fa-bullhorn text-amber-300 text-base"></i>
          <span>CALL NEXT TICKET</span>
        </button>
      </form>

      <p class="text-[11px] text-slate-400 mt-3">
        <?= count($waitingList) ?> student(s) currently waiting in this office
      </p>

    </div>
  </div>

  <!-- Right 2 Cols: Waiting Line & Finished Queue -->
  <div class="lg:col-span-2 space-y-8">
    
    <!-- Waiting Queue Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="p-5 border-b border-slate-100 flex items-center justify-between">
        <div>
          <h2 class="text-base font-bold text-slate-800">Waiting Line Queue</h2>
          <p class="text-xs text-slate-500">Students queued for <?= htmlspecialchars($office['office_name']) ?></p>
        </div>
        <span class="px-3 py-1 bg-amber-100 text-amber-800 rounded-full font-bold text-xs">
          <?= count($waitingList) ?> In Line
        </span>
      </div>

      <?php if (empty($waitingList)): ?>
        <div class="p-10 text-center text-slate-400">
          <i class="fa-regular fa-face-smile text-3xl mb-2 text-slate-300"></i>
          <p class="text-sm font-semibold text-slate-600">Waiting line is empty!</p>
          <p class="text-xs text-slate-400 mt-1">All queued students have been attended to.</p>
        </div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th class="py-3 px-4">Order</th>
                <th class="py-3 px-4">Ticket</th>
                <th class="py-3 px-4">Student</th>
                <th class="py-3 px-4">Service</th>
                <th class="py-3 px-4">Wait Time</th>
                <th class="py-3 px-4 text-right">Direct Call</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-xs">
              <?php $i = 1; foreach ($waitingList as $w): ?>
                <tr class="hover:bg-slate-50 transition">
                  <td class="py-3.5 px-4 font-bold text-slate-400">
                    #<?= $i++ ?>
                  </td>
                  <td class="py-3.5 px-4 font-mono font-black text-ctu-blue whitespace-nowrap text-sm">
                    <?= htmlspecialchars($w['ticket_number']) ?>
                  </td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <span class="font-bold text-slate-800 block"><?= htmlspecialchars($w['full_name']) ?></span>
                    <span class="text-[11px] text-slate-400"><?= htmlspecialchars($w['student_id_number']) ?> • <?= htmlspecialchars($w['course'] ?: '') ?></span>
                  </td>
                  <td class="py-3.5 px-4">
                    <span class="font-medium text-slate-700"><?= htmlspecialchars($w['service_name']) ?></span>
                  </td>
                  <td class="py-3.5 px-4 text-slate-500 whitespace-nowrap">
                    <?= time_ago($w['created_at']) ?>
                  </td>
                  <td class="py-3.5 px-4 text-right whitespace-nowrap">
                    <form method="POST" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="serve_specific">
                      <input type="hidden" name="ticket_id" value="<?= $w['id'] ?>">
                      <button type="submit" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-amber-300 font-bold text-xs rounded-lg shadow-sm transition">
                        <i class="fa-solid fa-play mr-1 text-[10px]"></i> Call This
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Completed Today Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="p-5 border-b border-slate-100 flex items-center justify-between">
        <h2 class="text-base font-bold text-slate-800">Recently Completed Today</h2>
        <span class="text-xs text-slate-500"><?= count($completedList) ?> recent</span>
      </div>

      <?php if (empty($completedList)): ?>
        <div class="p-8 text-center text-xs text-slate-400">No completed tickets yet today.</div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th class="py-3 px-4">Ticket</th>
                <th class="py-3 px-4">Student</th>
                <th class="py-3 px-4">Service</th>
                <th class="py-3 px-4 text-right">Finished At</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-xs">
              <?php foreach ($completedList as $c): ?>
                <tr class="hover:bg-slate-50 transition">
                  <td class="py-3 px-4 font-mono font-bold text-slate-600"><?= htmlspecialchars($c['ticket_number']) ?></td>
                  <td class="py-3 px-4 font-medium text-slate-800"><?= htmlspecialchars($c['full_name']) ?></td>
                  <td class="py-3 px-4 text-slate-600"><?= htmlspecialchars($c['service_name']) ?></td>
                  <td class="py-3 px-4 text-right text-slate-500"><?= date('h:i A', strtotime($c['completed_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

  </div>

</div>

<script>
  function announceCurrent() {
    <?php if ($currentServing): ?>
      if ('speechSynthesis' in window) {
        const ticketNum = "<?= addslashes($currentServing['ticket_number']) ?>";
        const officeName = "<?= addslashes($office['office_name']) ?>";
        const formatted = ticketNum.replace('-', ' ').split('').join(' ');
        const utter = new SpeechSynthesisUtterance(`Now serving ticket ${formatted} at ${officeName}`);
        utter.rate = 0.95;
        window.speechSynthesis.speak(utter);
      }
    <?php else: ?>
      alert('No ticket is currently being served.');
    <?php endif; ?>
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

