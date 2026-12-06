<?php
// admin/staff.php - Manage Staff & Admin Accounts (Admin Only)
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin']);
$user = current_user();

// Fetch active offices for dropdowns
$offices = $pdo->query("SELECT id, office_code, office_name FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll();
$officeIds = array_column($offices, 'id');

// -------------------------------------------------------------
// POST HANDLERS
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf(base_url('admin/staff.php'));
    $action = $_POST['action'] ?? '';

    // 1. Add New Staff / Admin Account
    if ($action === 'add_staff') {
        $staffId  = strtoupper(trim($_POST['staff_id'] ?? ''));
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $role     = ($_POST['role'] ?? 'staff') === 'admin' ? 'admin' : 'staff';
        $officeId = $role === 'admin' ? null : (int)($_POST['office_id'] ?? 0);
        $contact  = trim($_POST['contact_number'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($staffId) || empty($fullName) || empty($email) || empty($password)) {
            set_flash('error', 'Please fill out all required fields.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid email address.');
        } elseif (strlen($password) < 6) {
            set_flash('error', 'Password must be at least 6 characters.');
        } elseif ($role === 'staff' && !in_array($officeId, $officeIds)) {
            set_flash('error', 'Please assign a valid department/office for the staff account.');
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE student_id_number = ? OR email = ? LIMIT 1");
            $chk->execute([$staffId, $email]);
            if ($chk->fetch()) {
                set_flash('error', 'A user with this Staff ID or Email already exists.');
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("
                    INSERT INTO users (student_id_number, full_name, email, password, role, office_id, contact_number)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$staffId, $fullName, $email, $hash, $role, $officeId, $contact ?: null]);
                set_flash('success', "Staff account '{$fullName}' ({$staffId}) created successfully.");
            }
        }
        redirect(base_url('admin/staff.php'));
    }

    // 2. Edit Staff / Admin Account
    if ($action === 'edit_staff') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $staffId  = strtoupper(trim($_POST['staff_id'] ?? ''));
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $role     = ($_POST['role'] ?? 'staff') === 'admin' ? 'admin' : 'staff';
        $officeId = $role === 'admin' ? null : (int)($_POST['office_id'] ?? 0);
        $contact  = trim($_POST['contact_number'] ?? '');
        $newPass  = $_POST['new_password'] ?? '';

        if ($targetId <= 0 || empty($staffId) || empty($fullName) || empty($email)) {
            set_flash('error', 'Please fill out all required fields.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid email address.');
        } elseif ($targetId === (int)$user['id'] && $role !== 'admin') {
            set_flash('error', 'You cannot change your own role away from Admin.');
        } elseif ($role === 'staff' && !in_array($officeId, $officeIds)) {
            set_flash('error', 'Please assign a valid department/office for the staff account.');
        } elseif (!empty($newPass) && strlen($newPass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE (student_id_number = ? OR email = ?) AND id != ? LIMIT 1");
            $chk->execute([$staffId, $email, $targetId]);
            if ($chk->fetch()) {
                set_flash('error', 'Another account already uses that Staff ID or Email.');
            } else {
                if (!empty($newPass)) {
                    $hash = password_hash($newPass, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET student_id_number = ?, full_name = ?, email = ?, role = ?, office_id = ?, contact_number = ?, password = ?
                        WHERE id = ? AND role IN ('staff', 'admin')
                    ");
                    $stmt->execute([$staffId, $fullName, $email, $role, $officeId, $contact ?: null, $hash, $targetId]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET student_id_number = ?, full_name = ?, email = ?, role = ?, office_id = ?, contact_number = ?
                        WHERE id = ? AND role IN ('staff', 'admin')
                    ");
                    $stmt->execute([$staffId, $fullName, $email, $role, $officeId, $contact ?: null, $targetId]);
                }

                // Refresh own session if editing self
                if ($targetId === (int)$user['id']) {
                    $_SESSION['student_id_number'] = $staffId;
                    $_SESSION['full_name']         = $fullName;
                    $_SESSION['email']             = $email;
                }

                set_flash('success', "Account '{$fullName}' updated successfully.");
            }
        }
        redirect(base_url('admin/staff.php'));
    }

    // 3. Delete Staff Account
    if ($action === 'delete_staff') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === (int)$user['id']) {
            set_flash('error', 'You cannot delete your own active admin account.');
        } elseif ($targetId > 0) {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role IN ('staff', 'admin')");
            $stmt->execute([$targetId]);
            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Staff account removed.');
            } else {
                set_flash('error', 'Account not found or cannot be deleted.');
            }
        }
        redirect(base_url('admin/staff.php'));
    }
}

// -------------------------------------------------------------
// FETCH STAFF & ADMIN ACCOUNTS
// -------------------------------------------------------------
$filterOffice = $_GET['office'] ?? 'all';
$sql = "
    SELECT u.*, o.office_code, o.office_name
    FROM users u
    LEFT JOIN offices o ON u.office_id = o.id
    WHERE u.role IN ('staff', 'admin')
";
$params = [];
if ($filterOffice === 'admin') {
    $sql .= " AND u.role = 'admin'";
} elseif (ctype_digit((string)$filterOffice) && (int)$filterOffice > 0) {
    $sql .= " AND u.office_id = ?";
    $params[] = (int)$filterOffice;
}
$sql .= " ORDER BY u.role ASC, u.office_id ASC, u.full_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$staffList = $stmt->fetchAll();

$pageTitle = 'Manage Staff Accounts';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Page Header -->
<div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
  <div>
    <h1 class="text-xl font-bold text-slate-800">Staff &amp; Admin Accounts</h1>
    <p class="text-xs text-slate-500">Create and assign staff accounts to specific campus departments</p>
  </div>
  <button type="button" onclick="openAddModal()"
    class="px-4 py-2.5 bg-ctu-blue hover:bg-ctu-dark text-white text-xs font-bold rounded-xl shadow-sm transition inline-flex items-center space-x-2 self-start sm:self-auto">
    <i class="fa-solid fa-user-plus"></i>
    <span>Create Staff Account</span>
  </button>
</div>

<!-- Department Filter Tabs -->
<div class="mb-6 flex flex-wrap gap-2">
  <a href="staff.php"
    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $filterOffice === 'all' ? 'bg-ctu-blue text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
    All Accounts
  </a>
  <a href="staff.php?office=admin"
    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $filterOffice === 'admin' ? 'bg-slate-800 text-amber-400 shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
    System Admins
  </a>
  <?php foreach ($offices as $off): ?>
    <a href="staff.php?office=<?= $off['id'] ?>"
      class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= (string)$filterOffice === (string)$off['id'] ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
      <?= htmlspecialchars($off['office_code']) ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Staff Table -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse">
      <thead>
        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
          <th class="px-5 py-3.5">Staff ID</th>
          <th class="px-5 py-3.5">Name &amp; Contact</th>
          <th class="px-5 py-3.5">Email</th>
          <th class="px-5 py-3.5">Role</th>
          <th class="px-5 py-3.5">Assigned Department</th>
          <th class="px-5 py-3.5 text-right">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 text-sm">
        <?php if (empty($staffList)): ?>
          <tr>
            <td colspan="6" class="px-5 py-10 text-center text-slate-400 text-xs">
              No staff accounts found for this filter.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($staffList as $s): ?>
            <tr class="hover:bg-slate-50/70 transition">
              <td class="px-5 py-3.5 font-mono text-xs font-bold text-ctu-blue whitespace-nowrap">
                <?= htmlspecialchars($s['student_id_number']) ?>
              </td>
              <td class="px-5 py-3.5">
                <div class="font-bold text-slate-800 text-xs"><?= htmlspecialchars($s['full_name']) ?></div>
                <?php if (!empty($s['contact_number'])): ?>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars($s['contact_number']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3.5 text-xs text-slate-600">
                <?= htmlspecialchars($s['email']) ?>
              </td>
              <td class="px-5 py-3.5 whitespace-nowrap">
                <?php if ($s['role'] === 'admin'): ?>
                  <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-800 text-amber-400">Admin</span>
                <?php else: ?>
                  <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-blue-100 text-ctu-blue">Staff</span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3.5 text-xs">
                <?php if ($s['role'] === 'admin'): ?>
                  <span class="text-slate-500 italic">All Campus Offices</span>
                <?php else: ?>
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-900 border border-amber-200 font-semibold text-[11px]">
                    <?= htmlspecialchars(($s['office_code'] ?? '') . ' — ' . ($s['office_name'] ?? 'Unassigned')) ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3.5 text-right whitespace-nowrap space-x-1.5">
                <button type="button"
                  onclick='openEditModal(<?= json_encode([
                    "id" => (int)$s["id"],
                    "staff_id" => $s["student_id_number"],
                    "full_name" => $s["full_name"],
                    "email" => $s["email"],
                    "role" => $s["role"],
                    "office_id" => $s["office_id"] ? (int)$s["office_id"] : "",
                    "contact_number" => $s["contact_number"] ?? ""
                  ]) ?>)'
                  class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold transition">
                  <i class="fa-solid fa-pen-to-square mr-1"></i>Edit
                </button>

                <?php if ((int)$s['id'] !== (int)$user['id']): ?>
                  <form method="POST" action="staff.php" class="inline" onsubmit="return confirm('Delete account <?= htmlspecialchars(addslashes($s['full_name'])) ?>?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_staff">
                    <input type="hidden" name="user_id" value="<?= (int)$s['id'] ?>">
                    <button type="submit" class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-lg text-xs font-semibold transition">
                      <i class="fa-solid fa-trash-can"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Add Staff Modal ─────────────────────────────────────────────────── -->
<div id="addModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
  <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden">
    <div class="bg-ctu-blue px-6 py-4 text-white flex items-center justify-between border-b-2 border-ctu-gold">
      <h3 class="font-bold text-sm flex items-center space-x-2">
        <i class="fa-solid fa-user-plus text-amber-300"></i>
        <span>Create Staff / Admin Account</span>
      </h3>
      <button type="button" onclick="closeAddModal()" class="text-white/70 hover:text-white">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form method="POST" action="staff.php" class="p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_staff">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Staff ID <span class="text-rose-500">*</span></label>
          <input type="text" name="staff_id" required placeholder="e.g. STAFF-SAO-02"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm uppercase focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Role <span class="text-rose-500">*</span></label>
          <select name="role" id="addRole" onchange="toggleOfficeSelect('addRole', 'addOfficeWrap', 'addOffice')"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
            <option value="staff">Department Staff</option>
            <option value="admin">System Administrator</option>
          </select>
        </div>
      </div>

      <div id="addOfficeWrap">
        <label class="block text-xs font-bold text-slate-600 mb-1">Assigned Department / Office <span class="text-rose-500">*</span></label>
        <select name="office_id" id="addOffice" required
          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
          <option value="">— Select Department —</option>
          <?php foreach ($offices as $off): ?>
            <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['office_code'] . ' — ' . $off['office_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Full Name <span class="text-rose-500">*</span></label>
        <input type="text" name="full_name" required placeholder="e.g. Juan Dela Cruz"
          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Email <span class="text-rose-500">*</span></label>
          <input type="email" name="email" required placeholder="staff@ctu.edu.ph"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Contact Number</label>
          <input type="text" name="contact_number" placeholder="09171234567"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Initial Password <span class="text-rose-500">*</span></label>
        <div class="relative">
          <input type="password" name="password" required minlength="6" placeholder="Min. 6 characters"
            class="w-full pl-3 pr-10 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
          <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
            class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-ctu-blue focus:outline-none">
            <i class="fa-solid fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="pt-2 flex justify-end space-x-2">
        <button type="button" onclick="closeAddModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-ctu-blue hover:bg-ctu-dark text-white text-xs font-bold rounded-xl transition">Create Account</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Edit Staff Modal ────────────────────────────────────────────────── -->
<div id="editModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
  <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden">
    <div class="bg-slate-900 px-6 py-4 text-white flex items-center justify-between border-b-2 border-amber-500">
      <h3 class="font-bold text-sm flex items-center space-x-2">
        <i class="fa-solid fa-pen-to-square text-amber-400"></i>
        <span>Edit Staff Account</span>
      </h3>
      <button type="button" onclick="closeEditModal()" class="text-white/70 hover:text-white">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form method="POST" action="staff.php" class="p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_staff">
      <input type="hidden" name="user_id" id="editUserId">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Staff ID <span class="text-rose-500">*</span></label>
          <input type="text" name="staff_id" id="editStaffId" required
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm uppercase focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Role <span class="text-rose-500">*</span></label>
          <select name="role" id="editRole" onchange="toggleOfficeSelect('editRole', 'editOfficeWrap', 'editOffice')"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
            <option value="staff">Department Staff</option>
            <option value="admin">System Administrator</option>
          </select>
        </div>
      </div>

      <div id="editOfficeWrap">
        <label class="block text-xs font-bold text-slate-600 mb-1">Assigned Department / Office <span class="text-rose-500">*</span></label>
        <select name="office_id" id="editOffice"
          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-ctu-blue outline-none">
          <option value="">— Select Department —</option>
          <?php foreach ($offices as $off): ?>
            <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['office_code'] . ' — ' . $off['office_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Full Name <span class="text-rose-500">*</span></label>
        <input type="text" name="full_name" id="editFullName" required
          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Email <span class="text-rose-500">*</span></label>
          <input type="email" name="email" id="editEmail" required
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Contact Number</label>
          <input type="text" name="contact_number" id="editContact"
            class="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-slate-600 mb-1">Reset Password <span class="text-slate-400 font-normal">(leave blank to keep current)</span></label>
        <div class="relative">
          <input type="password" name="new_password" minlength="6" placeholder="Min. 6 characters"
            class="w-full pl-3 pr-10 py-2 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-ctu-blue outline-none">
          <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
            class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-ctu-blue focus:outline-none">
            <i class="fa-solid fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="pt-2 flex justify-end space-x-2">
        <button type="button" onclick="closeEditModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold rounded-xl transition">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
  function toggleOfficeSelect(roleId, wrapId, selectId) {
    const isAdmin = document.getElementById(roleId).value === 'admin';
    document.getElementById(wrapId).style.display = isAdmin ? 'none' : 'block';
    document.getElementById(selectId).required = !isAdmin;
  }

  function openAddModal() {
    toggleOfficeSelect('addRole', 'addOfficeWrap', 'addOffice');
    const m = document.getElementById('addModal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  }
  function closeAddModal() {
    const m = document.getElementById('addModal');
    m.classList.add('hidden');
    m.classList.remove('flex');
  }

  function openEditModal(data) {
    document.getElementById('editUserId').value = data.id;
    document.getElementById('editStaffId').value = data.staff_id;
    document.getElementById('editFullName').value = data.full_name;
    document.getElementById('editEmail').value = data.email;
    document.getElementById('editRole').value = data.role;
    document.getElementById('editOffice').value = data.office_id;
    document.getElementById('editContact').value = data.contact_number;
    toggleOfficeSelect('editRole', 'editOfficeWrap', 'editOffice');
    const m = document.getElementById('editModal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  }
  function closeEditModal() {
    const m = document.getElementById('editModal');
    m.classList.add('hidden');
    m.classList.remove('flex');
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
