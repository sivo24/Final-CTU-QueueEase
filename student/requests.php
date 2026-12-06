<?php
// student/requests.php - Online Service Request Submission & Tracking
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);
$user = current_user();

// Handle Service Request Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_request') {
    require_valid_csrf(base_url('student/requests.php'));
    $officeId       = (int)($_POST['office_id'] ?? 0);
    $serviceId      = (int)($_POST['service_id'] ?? 0);
    $requestDetails = trim($_POST['request_details'] ?? '');

    if ($officeId <= 0 || $serviceId <= 0 || empty($requestDetails)) {
        set_flash('error', 'Please fill out all required fields.');
    } else {
        // Generate unique tracking code e.g. REQ-2026-1042
        $randomNum = rand(1000, 9999);
        $trackingCode = 'REQ-' . date('Y') . '-' . $randomNum;

        // Ensure unique
        $check = $pdo->prepare("SELECT id FROM service_requests WHERE tracking_code = ?");
        $check->execute([$trackingCode]);
        if ($check->fetch()) {
            $trackingCode = 'REQ-' . date('Y') . '-' . rand(10000, 99999);
        }

        $stmt = $pdo->prepare("
            INSERT INTO service_requests (tracking_code, student_id, office_id, service_id, request_details, status)
            VALUES (?, ?, ?, ?, ?, 'Pending')
        ");
        $success = $stmt->execute([$trackingCode, $user['id'], $officeId, $serviceId, $requestDetails]);

        if ($success) {
            $metaStmt = $pdo->prepare("
                SELECT o.office_name, s.service_name
                FROM offices o
                JOIN services s ON s.office_id = o.id
                WHERE o.id = ? AND s.id = ?
                LIMIT 1
            ");
            $metaStmt->execute([$officeId, $serviceId]);
            $reqMeta = $metaStmt->fetch();
            $officeName  = $reqMeta['office_name'] ?? 'Campus Office';
            $serviceName = $reqMeta['service_name'] ?? 'Service Request';

            // Notification + Email to student
            notify_user_with_email(
                $pdo,
                $user['id'],
                'Request Submitted: ' . $trackingCode,
                'Your service request has been received. Our staff will review your application shortly.',
                'request',
                'notify_on_request_submitted',
                [
                    'subject'   => '[CTU QueueEase] Service Request Received: ' . $trackingCode,
                    'meta'      => [
                        'Tracking Code' => $trackingCode,
                        'Office'        => $officeName,
                        'Service'       => $serviceName,
                        'Status'        => 'Pending',
                    ],
                    'badge'     => ['text' => $trackingCode, 'sublabel' => 'Tracking Code', 'tone' => 'blue'],
                    'cta_path'  => 'student/requests.php',
                    'cta_label' => 'Track Service Request',
                ]
            );

            // Email assigned office staff
            notify_office_staff_new_request(
                $pdo,
                $officeId,
                $trackingCode,
                $user['full_name'],
                $user['student_id_number'],
                $serviceName,
                $officeName,
                $requestDetails
            );

            set_flash('success', 'Service request ' . $trackingCode . ' submitted successfully!');
            redirect(base_url('student/requests.php'));
        } else {
            set_flash('error', 'Failed to submit request. Please try again.');
        }
    }
}

// Fetch offices and services
$offices = $pdo->query("SELECT * FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll();
$servicesList = $pdo->query("SELECT id, office_id, service_name, requirements FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll();

$pageTitle = 'Service Request Tracking';
require_once __DIR__ . '/layout_header.php';

// Filter by status if requested
$filter = trim($_GET['status'] ?? 'All');
$query = "
    SELECT r.*, o.office_name, o.office_code, s.service_name, s.requirements
    FROM service_requests r
    JOIN offices o ON r.office_id = o.id
    JOIN services s ON r.service_id = s.id
    WHERE r.student_id = ?
";
$params = [$user['id']];
if (in_array($filter, ['Pending', 'Processing', 'Approved', 'Rejected'])) {
    $query .= " AND r.status = ?";
    $params[] = $filter;
}
$query .= " ORDER BY r.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$requests = $stmt->fetchAll();
?>

<!-- Header -->
<div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Service Request Tracking</h1>
    <p class="text-xs text-slate-500">Apply for documents, certifications, clearances, and monitor processing status.</p>
  </div>
  <button onclick="document.getElementById('newRequestModal').classList.remove('hidden')" class="inline-flex items-center px-4 py-2 bg-ctu-blue hover:bg-ctu-dark text-white rounded-xl text-xs font-bold shadow-md transition">
    <i class="fa-solid fa-plus mr-2"></i> Submit New Request
  </button>
</div>

<!-- Status Filter Tabs -->
<div class="flex items-center space-x-2 overflow-x-auto pb-2 mb-6">
  <?php 
    $tabs = ['All', 'Pending', 'Processing', 'Approved', 'Rejected'];
    foreach ($tabs as $tab):
      $active = ($filter === $tab);
  ?>
    <a href="requests.php<?= $tab !== 'All' ? '?status=' . $tab : '' ?>" class="px-4 py-2 rounded-xl text-xs font-semibold whitespace-nowrap transition <?= $active ? 'bg-ctu-blue text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
      <?= $tab ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Requests Table / Cards -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
  <?php if (empty($requests)): ?>
    <div class="p-12 text-center">
      <div class="w-16 h-16 bg-slate-100 text-slate-400 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-3">
        <i class="fa-regular fa-folder-open"></i>
      </div>
      <h3 class="font-bold text-slate-700 text-base">No Service Requests Found</h3>
      <p class="text-xs text-slate-400 max-w-sm mx-auto mt-1 mb-4">
        <?= $filter !== 'All' ? "No requests with status '{$filter}'." : "You have not submitted any service requests yet." ?>
      </p>
      <button onclick="document.getElementById('newRequestModal').classList.remove('hidden')" class="px-4 py-2 bg-ctu-blue text-white rounded-xl text-xs font-bold shadow transition">
        Submit Your First Request
      </button>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
            <th class="py-3.5 px-4 sm:px-6">Tracking Code</th>
            <th class="py-3.5 px-4">Office &amp; Service</th>
            <th class="py-3.5 px-4">Details / Purpose</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-4">Staff Remarks</th>
            <th class="py-3.5 px-4 sm:px-6">Date Submitted</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-xs">
          <?php foreach ($requests as $req): ?>
            <tr class="hover:bg-slate-50/70 transition">
              <td class="py-4 px-4 sm:px-6 font-mono font-bold text-ctu-blue whitespace-nowrap">
                <?= htmlspecialchars($req['tracking_code']) ?>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <span class="font-bold text-slate-800 block"><?= htmlspecialchars($req['service_name']) ?></span>
                <span class="text-[11px] text-slate-500"><?= htmlspecialchars($req['office_name']) ?></span>
              </td>
              <td class="py-4 px-4 max-w-xs">
                <p class="text-slate-600 line-clamp-2"><?= htmlspecialchars($req['request_details']) ?></p>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <?= render_status_badge($req['status']) ?>
              </td>
              <td class="py-4 px-4 max-w-xs">
                <?php if (!empty($req['admin_remarks'])): ?>
                  <span class="text-[11px] text-slate-700 font-medium block bg-slate-100 p-2 rounded-lg border border-slate-200">
                    <?= htmlspecialchars($req['admin_remarks']) ?>
                  </span>
                <?php else: ?>
                  <span class="text-slate-400 italic text-[11px]">No remarks yet</span>
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 sm:px-6 text-slate-500 whitespace-nowrap">
                <?= date('M d, Y h:i A', strtotime($req['submitted_at'])) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal: Submit Service Request -->
<div id="newRequestModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
    
    <div class="bg-ctu-blue p-5 text-white flex items-center justify-between border-b-2 border-ctu-gold">
      <div class="flex items-center space-x-2.5">
        <i class="fa-solid fa-file-signature text-amber-300 text-lg"></i>
        <h3 class="font-bold text-base">Submit Service Request</h3>
      </div>
      <button onclick="document.getElementById('newRequestModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form action="requests.php" method="POST" class="p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="submit_request">

      <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
          Target Office *
        </label>
        <select id="modalOfficeSelect" name="office_id" required onchange="filterModalServices()"
          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition">
          <option value="">-- Choose Office --</option>
          <?php foreach ($offices as $off): ?>
            <option value="<?= $off['id'] ?>">
              <?= htmlspecialchars($off['office_name']) ?> (<?= htmlspecialchars($off['office_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
          Service Type *
        </label>
        <select id="modalServiceSelect" name="service_id" required onchange="updateRequirements()"
          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition">
          <option value="">-- First Select an Office --</option>
        </select>
      </div>

      <!-- Requirements notice box -->
      <div id="requirementsBox" class="p-3 bg-blue-50 rounded-xl border border-blue-200 text-xs text-slate-700 hidden">
        <strong class="text-ctu-blue block mb-1"><i class="fa-solid fa-clipboard-list mr-1"></i> Document Requirements:</strong>
        <p id="requirementsText" class="text-slate-600"></p>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
          Purpose &amp; Additional Details *
        </label>
        <textarea name="request_details" rows="3" required placeholder="Specify why you need this document or specific instructions (e.g. for scholarship, employment, board exam)..."
          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition"></textarea>
      </div>

      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('newRequestModal').classList.add('hidden')" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
          Cancel
        </button>
        <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-ctu-blue hover:bg-ctu-dark text-white shadow-md transition">
          Submit Request
        </button>
      </div>
    </form>

  </div>
</div>

<script>
  const modalServices = <?= json_encode($servicesList) ?>;

  function filterModalServices() {
    const offId = document.getElementById('modalOfficeSelect').value;
    const servSelect = document.getElementById('modalServiceSelect');
    const reqBox = document.getElementById('requirementsBox');

    servSelect.innerHTML = '<option value="">-- Choose Service --</option>';
    reqBox.classList.add('hidden');

    if (!offId) {
      servSelect.innerHTML = '<option value="">-- First Select an Office --</option>';
      return;
    }

    const filtered = modalServices.filter(s => s.office_id == offId);
    filtered.forEach(s => {
      const opt = document.createElement('option');
      opt.value = s.id;
      opt.textContent = s.service_name;
      opt.dataset.req = s.requirements || 'No specific document requirements listed.';
      servSelect.appendChild(opt);
    });
  }

  function updateRequirements() {
    const servSelect = document.getElementById('modalServiceSelect');
    const reqBox = document.getElementById('requirementsBox');
    const reqText = document.getElementById('requirementsText');

    const selected = servSelect.options[servSelect.selectedIndex];
    if (selected && selected.dataset.req) {
      reqText.textContent = selected.dataset.req;
      reqBox.classList.remove('hidden');
    } else {
      reqBox.classList.add('hidden');
    }
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

