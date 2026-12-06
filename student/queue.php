<?php
// student/queue.php - Digital Queue Ticket Generation & Live Status
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);
$user = current_user();

$selectedOfficeId = (int)($_GET['office_id'] ?? 0);

// Handle Ticket Generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_ticket') {
    require_valid_csrf(base_url('student/queue.php'));

    $officeId  = (int)($_POST['office_id'] ?? 0);
    $serviceId = (int)($_POST['service_id'] ?? 0);

    if ($officeId <= 0 || $serviceId <= 0) {
        set_flash('error', 'Please choose both an office and a service.');
    } else {
        // Fetch office & service info for ticket prefix and email details
        $offStmt = $pdo->prepare("SELECT counter_prefix, office_name, location FROM offices WHERE id = ? AND is_active = 1");
        $offStmt->execute([$officeId]);
        $office = $offStmt->fetch();

        $servStmt = $pdo->prepare("SELECT service_name, estimated_minutes FROM services WHERE id = ? AND office_id = ? AND is_active = 1");
        $servStmt->execute([$serviceId, $officeId]);
        $service = $servStmt->fetch();

        if (!$office || !$service) {
            set_flash('error', 'Selected office or service does not exist or is inactive.');
        } else {
            $ticketNumber = null;
            $duplicateTicket = null;
            $pdo->beginTransaction();
            try {
                // Lock active check & sequence generation inside transaction
                $activeCheck = $pdo->prepare("
                    SELECT id, ticket_number FROM queue_tickets 
                    WHERE student_id = ? AND office_id = ? AND queue_date = CURDATE() AND status IN ('Waiting', 'Now Serving')
                    LIMIT 1 FOR UPDATE
                ");
                $activeCheck->execute([$user['id'], $officeId]);
                $duplicateTicket = $activeCheck->fetch();

                if (!$duplicateTicket) {
                    $seqStmt = $pdo->prepare("
                        SELECT COALESCE(MAX(queue_order), 0) + 1 AS next_order 
                        FROM queue_tickets 
                        WHERE office_id = ? AND queue_date = CURDATE()
                        FOR UPDATE
                    ");
                    $seqStmt->execute([$officeId]);
                    $nextOrder = (int)$seqStmt->fetchColumn();

                    // Format ticket number (e.g. REG-001, CSH-015)
                    $ticketNumber = sprintf('%s-%03d', $office['counter_prefix'], $nextOrder);

                    $insertStmt = $pdo->prepare("
                        INSERT INTO queue_tickets (ticket_number, student_id, office_id, service_id, queue_date, queue_order, status)
                        VALUES (?, ?, ?, ?, CURDATE(), ?, 'Waiting')
                    ");
                    $insertStmt->execute([$ticketNumber, $user['id'], $officeId, $serviceId, $nextOrder]);
                }
                $pdo->commit();
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[CTUQueueEase] generate_ticket error: ' . $e->getMessage());
                set_flash('error', 'Could not generate queue ticket right now. Please try again.');
                redirect(base_url('student/queue.php'));
            }

            if ($duplicateTicket) {
                set_flash('error', 'You already have an active ticket (' . htmlspecialchars($duplicateTicket['ticket_number']) . ') in this office. Please wait for it to be completed or cancel it first.');
            } elseif ($ticketNumber) {
                // Also create a notification + send email to the student
                notify_user_with_email(
                    $pdo,
                    $user['id'],
                    'Queue Ticket Issued: ' . $ticketNumber,
                    'You have taken ticket ' . $ticketNumber . ' for ' . $office['office_name'] . '. We will notify you when your number is called.',
                    'queue',
                    'notify_on_ticket_issued',
                    [
                        'subject'   => '[CTU QueueEase] Queue Ticket Issued: ' . $ticketNumber,
                        'meta'      => [
                            'Ticket Number' => $ticketNumber,
                            'Office'        => $office['office_name'],
                            'Location'      => $office['location'] ?? '',
                            'Service'       => $service['service_name'],
                            'Date'          => date('F j, Y'),
                        ],
                        'badge'     => ['text' => $ticketNumber, 'sublabel' => 'Your Queue Ticket', 'tone' => 'blue'],
                        'cta_path'  => 'student/queue.php',
                        'cta_label' => 'Track Live Queue',
                    ]
                );

                set_flash('success', 'Ticket ' . $ticketNumber . ' generated successfully! Monitor your status below.');
                redirect(base_url('student/queue.php'));
            }
        }
    }
}

// Handle Cancel Ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_ticket') {
    require_valid_csrf(base_url('student/queue.php'));
    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $tInfoStmt = $pdo->prepare("
        SELECT q.ticket_number, o.office_name, s.service_name
        FROM queue_tickets q
        JOIN offices o ON q.office_id = o.id
        JOIN services s ON q.service_id = s.id
        WHERE q.id = ? AND q.student_id = ? AND q.status = 'Waiting'
    ");
    $tInfoStmt->execute([$ticketId, $user['id']]);
    $tInfo = $tInfoStmt->fetch();

    $cancelStmt = $pdo->prepare("
        UPDATE queue_tickets SET status = 'Cancelled' 
        WHERE id = ? AND student_id = ? AND status = 'Waiting'
    ");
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
        set_flash('success', 'Your queue ticket has been cancelled.');
    } else {
        set_flash('error', 'Unable to cancel ticket.');
    }
    redirect(base_url('student/queue.php'));
}

// Fetch all active offices
$offices = $pdo->query("SELECT * FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll();

// Fetch all services grouped by office for dynamic dropdown
$servicesStmt = $pdo->query("SELECT id, office_id, service_name, estimated_minutes FROM services WHERE is_active = 1 ORDER BY service_name ASC");
$servicesList = $servicesStmt->fetchAll();

$pageTitle = 'Digital Queue Management';
require_once __DIR__ . '/layout_header.php';

// Fetch today's tickets for this student
$myTicketsStmt = $pdo->prepare("
    SELECT q.*, o.office_name, o.office_code, o.location, s.service_name,
    (SELECT ticket_number FROM queue_tickets cur WHERE cur.office_id = q.office_id AND cur.queue_date = CURDATE() AND cur.status = 'Now Serving' ORDER BY cur.called_at DESC LIMIT 1) as current_serving,
    (SELECT COUNT(*) FROM queue_tickets w WHERE w.office_id = q.office_id AND w.queue_date = CURDATE() AND w.status = 'Waiting' AND w.id < q.id) as ahead_count
    FROM queue_tickets q
    JOIN offices o ON q.office_id = o.id
    JOIN services s ON q.service_id = s.id
    WHERE q.student_id = ? AND q.queue_date = CURDATE()
    ORDER BY q.id DESC
");
$myTicketsStmt->execute([$user['id']]);
$myTickets = $myTicketsStmt->fetchAll();
?>

<!-- Header -->
<div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Digital Queue Management</h1>
    <p class="text-xs text-slate-500">Generate a queue number, view real-time serving updates, and manage your tickets.</p>
  </div>
  <a href="../display.php" target="_blank" class="inline-flex items-center px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-semibold shadow transition">
    <i class="fa-solid fa-tv mr-2 text-ctu-gold"></i> Open TV Queue Display
  </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
  
  <!-- Column 1: Get Ticket Form -->
  <div class="lg:col-span-1">
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm sticky top-20">
      <div class="flex items-center space-x-3 mb-5 pb-4 border-b border-slate-100">
        <div class="w-10 h-10 rounded-xl bg-blue-50 text-ctu-blue flex items-center justify-center text-lg">
          <i class="fa-solid fa-plus"></i>
        </div>
        <div>
          <h2 class="text-base font-bold text-slate-800">Get Queue Ticket</h2>
          <p class="text-xs text-slate-400">Select department and service</p>
        </div>
      </div>

      <form action="queue.php" method="POST" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate_ticket">

        <div>
          <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
            Campus Office *
          </label>
          <select id="officeSelect" name="office_id" required onchange="filterServices()"
            class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition">
            <option value="">-- Choose Office --</option>
            <?php foreach ($offices as $off): ?>
              <option value="<?= $off['id'] ?>" <?= ($selectedOfficeId == $off['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($off['office_name']) ?> (<?= htmlspecialchars($off['office_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
            Service Required *
          </label>
          <select id="serviceSelect" name="service_id" required
            class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition">
            <option value="">-- First Select an Office --</option>
          </select>
          <p id="estTimeNotice" class="text-[11px] text-slate-400 mt-1 hidden">
            <i class="fa-regular fa-clock mr-1"></i> Estimated transaction: <span id="estMinutes" class="font-bold text-slate-600"></span> mins
          </p>
        </div>

        <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800 leading-relaxed">
          <i class="fa-solid fa-circle-info mr-1 text-amber-600"></i>
          Your queue number is tied to your Student ID. Please ensure you are within campus proximity when your number is called.
        </div>

        <button type="submit" class="w-full py-3 px-4 bg-ctu-blue hover:bg-ctu-dark text-white font-bold text-sm rounded-xl shadow-md transition flex items-center justify-center space-x-2">
          <i class="fa-solid fa-ticket-simple"></i>
          <span>Generate Queue Number</span>
        </button>
      </form>
    </div>
  </div>

  <!-- Column 2 & 3: Today's Queue Tickets List & Live Status -->
  <div class="lg:col-span-2 space-y-6">
    <div class="flex items-center justify-between">
      <h2 class="text-lg font-bold text-slate-800">Today's Queue Tickets</h2>
      <span class="text-xs text-slate-500"><?= date('F j, Y') ?></span>
    </div>

    <?php if (empty($myTickets)): ?>
      <div class="bg-white rounded-2xl p-10 border border-slate-200 text-center">
        <div class="w-16 h-16 bg-slate-100 text-slate-400 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-3">
          <i class="fa-solid fa-ticket-simple"></i>
        </div>
        <h3 class="font-bold text-slate-700 text-base">No Queue Tickets for Today</h3>
        <p class="text-xs text-slate-400 max-w-sm mx-auto mt-1">
          You have not generated any queue tickets today. Choose an office on the left to get in line.
        </p>
      </div>
    <?php else: ?>
      <div class="space-y-4">
        <?php foreach ($myTickets as $ticket): ?>
          <div class="bg-white rounded-2xl p-5 sm:p-6 border-2 <?= $ticket['status'] === 'Now Serving' ? 'border-emerald-500 ring-4 ring-emerald-50' : 'border-slate-200' ?> shadow-sm transition">
            
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-100">
              <div class="flex items-center space-x-4">
                <?php if ($ticket['office_code'] === 'SAO'): ?>
                  <div class="w-14 h-14 rounded-2xl bg-white border-2 <?= $ticket['status'] === 'Now Serving' ? 'border-emerald-500 animate-pulse' : 'border-slate-200' ?> flex items-center justify-center shadow p-1 flex-shrink-0">
                    <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO" class="max-h-full max-w-full object-contain">
                  </div>
                <?php elseif ($ticket['office_code'] === 'CLN'): ?>
                  <div class="w-14 h-14 rounded-2xl bg-white border-2 <?= $ticket['status'] === 'Now Serving' ? 'border-emerald-500 animate-pulse' : 'border-slate-200' ?> flex items-center justify-center shadow p-1 flex-shrink-0">
                    <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic" class="max-h-full max-w-full object-contain">
                  </div>
                <?php elseif ($ticket['office_code'] === 'SSG'): ?>
                  <div class="w-14 h-14 rounded-2xl bg-white border-2 <?= $ticket['status'] === 'Now Serving' ? 'border-emerald-500 animate-pulse' : 'border-slate-200' ?> flex items-center justify-center shadow p-1 flex-shrink-0">
                    <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG" class="max-h-full max-w-full object-contain">
                  </div>
                <?php else: ?>
                  <div class="w-14 h-14 rounded-2xl bg-white border-2 <?= $ticket['status'] === 'Now Serving' ? 'border-emerald-500 animate-pulse' : 'border-slate-200' ?> flex items-center justify-center shadow p-1 flex-shrink-0">
                    <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU" class="max-h-full max-w-full object-contain">
                  </div>
                <?php endif; ?>
                <div>
                  <div class="flex items-center space-x-2">
                    <span class="font-bold text-base text-slate-800"><?= htmlspecialchars($ticket['office_name']) ?></span>
                    <?= render_status_badge($ticket['status']) ?>
                  </div>
                  <p class="text-xs text-slate-500 mt-0.5">
                    <i class="fa-solid fa-tag mr-1 text-slate-400"></i> <?= htmlspecialchars($ticket['service_name']) ?>
                  </p>
                  <p class="text-[11px] text-slate-400">
                    <i class="fa-solid fa-location-dot mr-1 text-slate-400"></i> <?= htmlspecialchars($ticket['location']) ?>
                  </p>
                </div>
              </div>

              <!-- Ticket Action / Now Serving Callout -->
              <div class="flex items-center space-x-2">
                <a href="ticket_slip.php?id=<?= $ticket['id'] ?>" target="_blank" class="px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 transition flex items-center">
                  <i class="fa-solid fa-print mr-1 text-ctu-blue"></i> Slip
                </a>
                <?php if ($ticket['status'] === 'Waiting'): ?>
                  <form method="POST" onsubmit="return confirm('Do you really want to cancel this ticket?');" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel_ticket">
                    <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                    <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition">
                      <i class="fa-solid fa-ban mr-1"></i> Cancel
                    </button>
                  </form>
                <?php elseif ($ticket['status'] === 'Now Serving'): ?>
                  <div class="px-4 py-1.5 bg-emerald-500 text-white font-bold text-xs rounded-xl shadow animate-bounce text-center">
                    <i class="fa-solid fa-bullhorn mr-1"></i> Serving!
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Queue Metrics Footer -->
            <div class="mt-4 pt-1 grid grid-cols-2 sm:grid-cols-4 gap-3 text-center text-xs">
              <div class="p-2 bg-slate-50 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Queue Status</span>
                <span class="font-bold text-slate-700"><?= htmlspecialchars($ticket['status']) ?></span>
              </div>
              <div class="p-2 bg-slate-50 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Counter Serving</span>
                <span class="font-black text-ctu-blue"><?= htmlspecialchars($ticket['current_serving'] ?: 'None') ?></span>
              </div>
              <div class="p-2 bg-slate-50 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Ahead of You</span>
                <span class="font-bold <?= $ticket['status'] === 'Waiting' ? 'text-amber-600' : 'text-slate-500' ?>">
                  <?= $ticket['status'] === 'Waiting' ? $ticket['ahead_count'] . ' student(s)' : '—' ?>
                </span>
              </div>
              <div class="p-2 bg-slate-50 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-slate-400 block">Issued At</span>
                <span class="font-medium text-slate-600"><?= date('h:i A', strtotime($ticket['created_at'])) ?></span>
              </div>
            </div>

          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<!-- Client-side services data -->
<script>
  const allServices = <?= json_encode($servicesList) ?>;

  function filterServices() {
    const officeId = document.getElementById('officeSelect').value;
    const serviceSelect = document.getElementById('serviceSelect');
    const estNotice = document.getElementById('estTimeNotice');
    const estMinutes = document.getElementById('estMinutes');

    serviceSelect.innerHTML = '<option value="">-- Choose Service --</option>';
    estNotice.classList.add('hidden');

    if (!officeId) {
      serviceSelect.innerHTML = '<option value="">-- First Select an Office --</option>';
      return;
    }

    const filtered = allServices.filter(s => s.office_id == officeId);
    filtered.forEach(s => {
      const opt = document.createElement('option');
      opt.value = s.id;
      opt.textContent = s.service_name;
      opt.dataset.minutes = s.estimated_minutes;
      serviceSelect.appendChild(opt);
    });

    serviceSelect.onchange = function() {
      const selected = serviceSelect.options[serviceSelect.selectedIndex];
      if (selected && selected.dataset.minutes) {
        estMinutes.textContent = selected.dataset.minutes;
        estNotice.classList.remove('hidden');
      } else {
        estNotice.classList.add('hidden');
      }
    };
  }

  // Pre-filter if office pre-selected from URL
  document.addEventListener('DOMContentLoaded', () => {
    filterServices();
  });
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

