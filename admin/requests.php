<?php
// admin/requests.php - Process Student Service Requests
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin', 'staff']);
$user = current_user();

// Handle Status & Remarks Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    require_valid_csrf(base_url('admin/requests.php'));
    $requestId = (int)($_POST['request_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');
    $remarks   = trim($_POST['admin_remarks'] ?? '');

    $validStatuses = ['Pending', 'Processing', 'Approved', 'Rejected'];
    if ($requestId > 0 && in_array($newStatus, $validStatuses)) {
        $updateStmt = $pdo->prepare("
            UPDATE service_requests 
            SET status = ?, admin_remarks = ? 
            WHERE id = ?
        ");
        $updateStmt->execute([$newStatus, $remarks, $requestId]);

        // Fetch request info for notification
        $infoStmt = $pdo->prepare("
            SELECT r.tracking_code, r.student_id, s.service_name, o.office_name
            FROM service_requests r
            JOIN services s ON r.service_id = s.id
            JOIN offices o ON r.office_id = o.id
            WHERE r.id = ?
        ");
        $infoStmt->execute([$requestId]);
        $req = $infoStmt->fetch();

        $emailRes = null;
        if ($req) {
            $msg = "Your request {$req['tracking_code']} ({$req['service_name']}) status was changed to: {$newStatus}.";
            if (!empty($remarks)) {
                $msg .= " Remarks: {$remarks}";
            }
            $toneMap = [
                'Approved'   => 'emerald',
                'Rejected'   => 'rose',
                'Processing' => 'blue',
                'Pending'    => 'amber',
            ];
            $emailRes = notify_user_with_email(
                $pdo,
                $req['student_id'],
                "Request Status Updated: {$newStatus}",
                $msg,
                'request',
                'notify_on_request_updated',
                [
                    'subject'   => "[CTU QueueEase] Request {$req['tracking_code']} is now {$newStatus}",
                    'meta'      => [
                        'Tracking Code' => $req['tracking_code'],
                        'Office'        => $req['office_name'],
                        'Service'       => $req['service_name'],
                        'New Status'    => $newStatus,
                        'Staff Remarks' => $remarks ?: 'None',
                    ],
                    'badge'     => ['text' => $newStatus, 'sublabel' => $req['tracking_code'], 'tone' => $toneMap[$newStatus] ?? 'blue'],
                    'cta_path'  => 'student/requests.php',
                    'cta_label' => 'View Request Details',
                ]
            );
        }

        $flashMsg = "Request {$req['tracking_code']} updated to '{$newStatus}' successfully.";
        if ($emailRes && $emailRes['status'] === 'sent') {
            $flashMsg .= ' Email notification sent to student.';
        } elseif ($emailRes && $emailRes['status'] === 'logged') {
            $flashMsg .= ' In-app alert sent (external email is in Log-Only mode — configure SMTP in Email Notifications).';
        } elseif ($emailRes && $emailRes['status'] === 'failed') {
            $flashMsg .= ' In-app alert sent, but email delivery failed: ' . ($emailRes['error'] ?? 'Unknown error');
        }
        set_flash('success', $flashMsg);
        redirect(base_url('admin/requests.php'));
    } else {
        set_flash('error', 'Invalid update request.');
    }
}

// Office and Status Filters
$selectedOffice = (int)($_GET['office_id'] ?? ($user['office_id'] ?? 0));
$selectedStatus = trim($_GET['status'] ?? '');

$query = "
    SELECT r.*, o.office_name, o.office_code, s.service_name, s.requirements,
           u.full_name, u.student_id_number, u.course, u.year_level, u.contact_number
    FROM service_requests r
    JOIN offices o ON r.office_id = o.id
    JOIN services s ON r.service_id = s.id
    JOIN users u ON r.student_id = u.id
    WHERE 1=1
";
$params = [];

if ($selectedOffice > 0) {
    $query .= " AND r.office_id = ?";
    $params[] = $selectedOffice;
}
if (!empty($selectedStatus) && in_array($selectedStatus, ['Pending', 'Processing', 'Approved', 'Rejected'])) {
    $query .= " AND r.status = ?";
    $params[] = $selectedStatus;
}

$query .= " ORDER BY FIELD(r.status, 'Pending', 'Processing', 'Approved', 'Rejected'), r.submitted_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$requestsList = $stmt->fetchAll();

$allOffices = $pdo->query("SELECT * FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll();

$pageTitle = 'Service Requests Desk';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Header -->
<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold text-slate-800">Student Service Requests</h1>
    <p class="text-xs text-slate-500">Review online applications, approve credentials, and issue status remarks.</p>
  </div>
</div>

<!-- Filters Bar -->
<div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm mb-6 flex flex-wrap items-center gap-4">
  <div class="flex items-center space-x-2">
    <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Office:</label>
    <select onchange="applyFilters()" id="filterOffice" class="px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-ctu-blue">
      <option value="0">All Offices</option>
      <?php foreach ($allOffices as $o): ?>
        <option value="<?= $o['id'] ?>" <?= ($selectedOffice == $o['id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($o['office_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="flex items-center space-x-2">
    <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Status:</label>
    <select onchange="applyFilters()" id="filterStatus" class="px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-ctu-blue">
      <option value="">All Statuses</option>
      <option value="Pending" <?= ($selectedStatus === 'Pending') ? 'selected' : '' ?>>Pending</option>
      <option value="Processing" <?= ($selectedStatus === 'Processing') ? 'selected' : '' ?>>Processing</option>
      <option value="Approved" <?= ($selectedStatus === 'Approved') ? 'selected' : '' ?>>Approved</option>
      <option value="Rejected" <?= ($selectedStatus === 'Rejected') ? 'selected' : '' ?>>Rejected</option>
    </select>
  </div>

  <span class="text-xs text-slate-400 ml-auto"><?= count($requestsList) ?> request(s) found</span>
</div>

<!-- Requests Table -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <?php if (empty($requestsList)): ?>
    <div class="p-12 text-center text-slate-400">
      <i class="fa-regular fa-folder-open text-4xl mb-3 text-slate-300"></i>
      <p class="text-base font-semibold text-slate-700">No Service Requests</p>
      <p class="text-xs text-slate-400 mt-1">No applications matching the selected criteria.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
            <th class="py-3.5 px-4 sm:px-6">Tracking Code</th>
            <th class="py-3.5 px-4">Student Info</th>
            <th class="py-3.5 px-4">Office &amp; Service</th>
            <th class="py-3.5 px-4">Application Details</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-4">Remarks</th>
            <th class="py-3.5 px-4 sm:px-6 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-xs">
          <?php foreach ($requestsList as $req): ?>
            <tr class="hover:bg-slate-50 transition">
              <td class="py-4 px-4 sm:px-6 font-mono font-bold text-ctu-blue whitespace-nowrap">
                <?= htmlspecialchars($req['tracking_code']) ?>
                <span class="block text-[10px] text-slate-400 font-normal"><?= time_ago($req['submitted_at']) ?></span>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <span class="font-bold text-slate-800 block"><?= htmlspecialchars($req['full_name']) ?></span>
                <span class="text-[11px] text-slate-500"><?= htmlspecialchars($req['student_id_number']) ?></span>
                <span class="text-[10px] text-slate-400 block"><?= htmlspecialchars($req['course'] ?: '') ?> (<?= htmlspecialchars($req['year_level'] ?: '') ?>)</span>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <span class="font-bold text-slate-800 block"><?= htmlspecialchars($req['service_name']) ?></span>
                <span class="text-[11px] text-slate-500"><?= htmlspecialchars($req['office_name']) ?></span>
              </td>
              <td class="py-4 px-4 max-w-xs">
                <p class="text-slate-600 line-clamp-3"><?= htmlspecialchars($req['request_details']) ?></p>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <?= render_status_badge($req['status']) ?>
              </td>
              <td class="py-4 px-4 max-w-xs">
                <?php if (!empty($req['admin_remarks'])): ?>
                  <span class="text-[11px] text-slate-700 bg-slate-100 p-2 rounded-lg border border-slate-200 block">
                    <?= htmlspecialchars($req['admin_remarks']) ?>
                  </span>
                <?php else: ?>
                  <span class="text-slate-400 italic text-[11px]">No remarks yet</span>
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 sm:px-6 text-right whitespace-nowrap">
                <button onclick='openActionModal(<?= json_encode($req) ?>)' class="px-3.5 py-1.5 bg-slate-800 hover:bg-slate-900 text-amber-300 font-bold text-xs rounded-xl shadow-sm transition">
                  <i class="fa-solid fa-pen-to-square mr-1"></i> Update
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal: Update Request Status -->
<div id="updateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
    <div class="bg-slate-900 p-5 text-white flex items-center justify-between border-b-2 border-amber-400">
      <div>
        <h3 class="font-bold text-base">Update Service Request</h3>
        <p id="modalTrackingCode" class="text-xs text-amber-300 font-mono"></p>
      </div>
      <button onclick="document.getElementById('updateModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form action="requests.php" method="POST" class="p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_status">
      <input type="hidden" id="modalReqId" name="request_id" value="">

      <div>
        <span class="text-xs font-semibold text-slate-400 block mb-1">Applicant:</span>
        <p id="modalStudentName" class="text-sm font-bold text-slate-800"></p>
        <p id="modalServiceName" class="text-xs text-slate-600 mt-0.5"></p>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
          Set Request Status *
        </label>
        <select id="modalStatusSelect" name="status" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm font-semibold text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition">
          <option value="Pending">Pending (Waiting for review)</option>
          <option value="Processing">Processing (Under document preparation)</option>
          <option value="Approved">Approved (Ready for pickup / Released)</option>
          <option value="Rejected">Rejected (Declined / Incomplete requirements)</option>
        </select>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
          Official Remarks / Instructions for Student
        </label>
        <textarea id="modalRemarksText" name="admin_remarks" rows="3" placeholder="e.g. Document signed. Please bring 2x2 picture and claim at Window 1 on Monday..."
          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:ring-2 focus:ring-ctu-blue outline-none transition"></textarea>
      </div>

      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('updateModal').classList.add('hidden')" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition">
          Cancel
        </button>
        <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-600 text-slate-950 shadow transition">
          Save Status &amp; Notify Student
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  function applyFilters() {
    const off = document.getElementById('filterOffice').value;
    const st = document.getElementById('filterStatus').value;
    let url = 'requests.php?';
    if (off > 0) url += 'office_id=' + off + '&';
    if (st) url += 'status=' + encodeURIComponent(st);
    window.location.href = url;
  }

  function openActionModal(data) {
    document.getElementById('modalReqId').value = data.id;
    document.getElementById('modalTrackingCode').textContent = data.tracking_code;
    document.getElementById('modalStudentName').textContent = data.full_name + ' (' + data.student_id_number + ')';
    document.getElementById('modalServiceName').textContent = data.office_name + ' — ' + data.service_name;
    document.getElementById('modalStatusSelect').value = data.status;
    document.getElementById('modalRemarksText').value = data.admin_remarks || '';
    document.getElementById('updateModal').classList.remove('hidden');
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

