<?php
// admin/services.php - Manage Offices and Campus Services (CRUD)
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin']);
$user = current_user();

// -------------------------------------------------------------
// POST HANDLERS
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf(base_url('admin/services.php'));
}

// 1. Add Office
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_office') {
    $code     = strtoupper(trim($_POST['office_code'] ?? ''));
    $name     = trim($_POST['office_name'] ?? '');
    $desc     = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $prefix   = strtoupper(trim($_POST['counter_prefix'] ?? ''));

    if (empty($code) || empty($name) || empty($location) || empty($prefix)) {
        set_flash('error', 'Please fill out all required office fields.');
    } else {
        $check = $pdo->prepare("SELECT id FROM offices WHERE office_code = ?");
        $check->execute([$code]);
        if ($check->fetch()) {
            set_flash('error', 'An office with this code already exists.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO offices (office_code, office_name, description, location, counter_prefix, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->execute([$code, $name, $desc, $location, $prefix]);
            set_flash('success', "Office '{$name}' created successfully.");
        }
    }
    redirect(base_url('admin/services.php'));
}

// 2. Edit Office
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_office') {
    $id       = (int)($_POST['office_id'] ?? 0);
    $code     = strtoupper(trim($_POST['office_code'] ?? ''));
    $name     = trim($_POST['office_name'] ?? '');
    $desc     = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $prefix   = strtoupper(trim($_POST['counter_prefix'] ?? ''));
    $active   = isset($_POST['is_active']) ? 1 : 0;

    if ($id > 0 && !empty($code) && !empty($name)) {
        $stmt = $pdo->prepare("UPDATE offices SET office_code = ?, office_name = ?, description = ?, location = ?, counter_prefix = ?, is_active = ? WHERE id = ?");
        $stmt->execute([$code, $name, $desc, $location, $prefix, $active, $id]);
        set_flash('success', "Office '{$name}' updated successfully.");
    }
    redirect(base_url('admin/services.php'));
}

// 3. Add Service
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_service') {
    $officeId     = (int)($_POST['office_id'] ?? 0);
    $serviceName  = trim($_POST['service_name'] ?? '');
    $serviceCode  = strtoupper(trim($_POST['service_code'] ?? ''));
    $desc         = trim($_POST['description'] ?? '');
    $requirements = trim($_POST['requirements'] ?? '');
    $estMinutes   = (int)($_POST['estimated_minutes'] ?? 10);

    if ($officeId <= 0 || empty($serviceName)) {
        set_flash('error', 'Please choose an office and specify a service name.');
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO services (office_id, service_name, service_code, description, requirements, estimated_minutes, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 1)
        ");
        $stmt->execute([$officeId, $serviceName, $serviceCode, $desc, $requirements, $estMinutes]);
        set_flash('success', "Service '{$serviceName}' added successfully.");
    }
    redirect(base_url('admin/services.php?office_id=' . $officeId));
}

// 4. Edit Service
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_service') {
    $id           = (int)($_POST['service_id'] ?? 0);
    $officeId     = (int)($_POST['office_id'] ?? 0);
    $serviceName  = trim($_POST['service_name'] ?? '');
    $serviceCode  = strtoupper(trim($_POST['service_code'] ?? ''));
    $desc         = trim($_POST['description'] ?? '');
    $requirements = trim($_POST['requirements'] ?? '');
    $estMinutes   = (int)($_POST['estimated_minutes'] ?? 10);
    $active       = isset($_POST['is_active']) ? 1 : 0;

    if ($id > 0 && !empty($serviceName)) {
        $stmt = $pdo->prepare("
            UPDATE services 
            SET office_id = ?, service_name = ?, service_code = ?, description = ?, requirements = ?, estimated_minutes = ?, is_active = ?
            WHERE id = ?
        ");
        $stmt->execute([$officeId, $serviceName, $serviceCode, $desc, $requirements, $estMinutes, $active, $id]);
        set_flash('success', "Service '{$serviceName}' updated successfully.");
    }
    redirect(base_url('admin/services.php?office_id=' . $officeId));
}

// 5. Toggle Service Status Quick Action
if (isset($_GET['toggle_service'])) {
    $servId = (int)$_GET['toggle_service'];
    $stmt = $pdo->prepare("UPDATE services SET is_active = IF(is_active=1, 0, 1) WHERE id = ?");
    $stmt->execute([$servId]);
    set_flash('success', 'Service status updated.');
    redirect(base_url('admin/services.php'));
}

// -------------------------------------------------------------
// FETCH DATA
// -------------------------------------------------------------
$offices = $pdo->query("
    SELECT o.*,
    (SELECT COUNT(*) FROM services s WHERE s.office_id = o.id) as total_services
    FROM offices o
    ORDER BY o.id ASC
")->fetchAll();

$selectedOfficeId = (int)($_GET['office_id'] ?? 0);
if ($selectedOfficeId > 0) {
    $servicesStmt = $pdo->prepare("
        SELECT s.*, o.office_name, o.office_code 
        FROM services s 
        JOIN offices o ON s.office_id = o.id 
        WHERE s.office_id = ? 
        ORDER BY s.id ASC
    ");
    $servicesStmt->execute([$selectedOfficeId]);
    $servicesList = $servicesStmt->fetchAll();
} else {
    $servicesList = $pdo->query("
        SELECT s.*, o.office_name, o.office_code 
        FROM services s 
        JOIN offices o ON s.office_id = o.id 
        ORDER BY o.id ASC, s.id ASC
    ")->fetchAll();
}

$pageTitle = 'Manage Offices & Services';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Header -->
<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-black text-slate-800">Campus Offices &amp; Services Management</h1>
    <p class="text-xs text-slate-500">Configure school departments, counter codes, service catalog, and document requirements.</p>
  </div>
  <div class="flex items-center space-x-2">
    <button onclick="document.getElementById('addOfficeModal').classList.remove('hidden')" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-amber-300 rounded-xl text-xs font-bold shadow transition flex items-center">
      <i class="fa-solid fa-building-columns mr-1.5"></i> Add Office
    </button>
    <button onclick="document.getElementById('addServiceModal').classList.remove('hidden')" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 rounded-xl text-xs font-bold shadow transition flex items-center">
      <i class="fa-solid fa-plus mr-1.5"></i> Add Service
    </button>
  </div>
</div>

<!-- Tabs / Office Cards Overview -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
  <?php foreach ($offices as $off): ?>
    <div class="bg-white rounded-2xl p-4 border <?= ($selectedOfficeId == $off['id']) ? 'border-amber-500 ring-2 ring-amber-100' : 'border-slate-200' ?> shadow-sm flex flex-col justify-between">
      <div>
        <div class="flex items-center justify-between mb-2">
          <div class="flex items-center space-x-1.5">
            <?php if ($off['office_code'] === 'SAO'): ?>
              <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO Logo" class="h-5 w-auto object-contain">
            <?php elseif ($off['office_code'] === 'CLN'): ?>
              <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic Logo" class="h-5 w-auto object-contain">
            <?php elseif ($off['office_code'] === 'SSG'): ?>
              <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG Logo" class="h-5 w-auto object-contain">
            <?php else: ?>
              <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="h-5 w-auto object-contain">
            <?php endif; ?>
            <span class="px-2 py-0.5 bg-slate-100 text-slate-800 font-mono font-bold text-[11px] rounded border border-slate-200">
              <?= htmlspecialchars($off['office_code']) ?>
            </span>
          </div>
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= $off['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
            <?= $off['is_active'] ? 'Active' : 'Inactive' ?>
          </span>
        </div>
        <h3 class="text-xs font-bold text-slate-800 leading-snug truncate" title="<?= htmlspecialchars($off['office_name']) ?>">
          <?= htmlspecialchars($off['office_name']) ?>
        </h3>
        <p class="text-[11px] text-slate-400 mt-1 truncate"><?= htmlspecialchars($off['location']) ?></p>
        <p class="text-[11px] text-slate-500 mt-2 font-medium">
          <i class="fa-solid fa-list-check mr-1 text-slate-400"></i> <?= $off['total_services'] ?> services
        </p>
      </div>

      <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
        <a href="services.php?office_id=<?= $off['id'] ?>" class="text-ctu-blue hover:underline font-bold text-[11px]">
          Filter List &rarr;
        </a>
        <button onclick='openEditOfficeModal(<?= json_encode($off) ?>)' class="text-slate-400 hover:text-slate-700">
          <i class="fa-solid fa-pen-to-square"></i>
        </button>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Services Catalog Table -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div>
      <h2 class="text-base font-bold text-slate-800">
        Campus Services Catalog
        <?php if ($selectedOfficeId > 0): ?>
          <span class="text-xs font-normal text-slate-500">(Filtered by Office)</span>
        <?php endif; ?>
      </h2>
      <p class="text-xs text-slate-500">Official transactions students can queue for or request online</p>
    </div>
    <?php if ($selectedOfficeId > 0): ?>
      <a href="services.php" class="text-xs font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 px-3 py-1.5 rounded-lg transition self-start sm:self-auto">
        <i class="fa-solid fa-xmark mr-1"></i> Clear Filter
      </a>
    <?php endif; ?>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-left border-collapse">
      <thead>
        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
          <th class="py-3 px-5">Office</th>
          <th class="py-3 px-4">Service Name &amp; Code</th>
          <th class="py-3 px-4">Requirements</th>
          <th class="py-3 px-4 text-center">Est. Time</th>
          <th class="py-3 px-4 text-center">Status</th>
          <th class="py-3 px-5 text-right">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 text-xs">
        <?php foreach ($servicesList as $s): ?>
          <tr class="hover:bg-slate-50 transition">
            <td class="py-3.5 px-5 whitespace-nowrap">
              <span class="font-bold text-slate-800 block"><?= htmlspecialchars($s['office_name']) ?></span>
              <span class="font-mono text-[10px] text-slate-400"><?= htmlspecialchars($s['office_code']) ?></span>
            </td>
            <td class="py-3.5 px-4">
              <span class="font-bold text-slate-800 block"><?= htmlspecialchars($s['service_name']) ?></span>
              <?php if ($s['service_code']): ?>
                <span class="font-mono text-[10px] text-ctu-blue bg-blue-50 px-1.5 py-0.5 rounded border border-blue-100 font-bold"><?= htmlspecialchars($s['service_code']) ?></span>
              <?php endif; ?>
              <?php if ($s['description']): ?>
                <p class="text-[11px] text-slate-500 mt-1"><?= htmlspecialchars($s['description']) ?></p>
              <?php endif; ?>
            </td>
            <td class="py-3.5 px-4 max-w-xs text-slate-600 text-[11px]">
              <?= htmlspecialchars($s['requirements'] ?: 'None specified') ?>
            </td>
            <td class="py-3.5 px-4 text-center whitespace-nowrap font-medium text-slate-600">
              <i class="fa-regular fa-clock mr-1 text-slate-400"></i> <?= $s['estimated_minutes'] ?> mins
            </td>
            <td class="py-3.5 px-4 text-center whitespace-nowrap">
              <a href="services.php?toggle_service=<?= $s['id'] ?>" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold <?= $s['is_active'] ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>" title="Click to toggle active/inactive">
                <?= $s['is_active'] ? 'Active' : 'Inactive' ?>
              </a>
            </td>
            <td class="py-3.5 px-5 text-right whitespace-nowrap">
              <button onclick='openEditServiceModal(<?= json_encode($s) ?>)' class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-lg transition">
                <i class="fa-solid fa-pen-to-square mr-1"></i> Edit
              </button>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal 1: Add Office -->
<div id="addOfficeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-slate-900 p-5 text-white flex items-center justify-between border-b-2 border-amber-400">
      <h3 class="font-bold text-base"><i class="fa-solid fa-building-columns text-amber-300 mr-2"></i> Add Campus Office</h3>
      <button onclick="document.getElementById('addOfficeModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form action="services.php" method="POST" class="p-6 space-y-4 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_office">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Office Code *</label>
          <input type="text" name="office_code" required placeholder="e.g. LIB" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Queue Prefix *</label>
          <input type="text" name="counter_prefix" required placeholder="e.g. LIB" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Office Name *</label>
        <input type="text" name="office_name" required placeholder="e.g. Campus Library" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Building &amp; Room Location *</label>
        <input type="text" name="location" required placeholder="e.g. Admin Building, 2nd Floor" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Description</label>
        <textarea name="description" rows="2" placeholder="Brief description of functions..." class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue"></textarea>
      </div>
      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('addOfficeModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 font-bold hover:bg-slate-100">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold rounded-xl shadow">Save Office</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 2: Edit Office -->
<div id="editOfficeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-slate-900 p-5 text-white flex items-center justify-between border-b-2 border-amber-400">
      <h3 class="font-bold text-base"><i class="fa-solid fa-pen-to-square text-amber-300 mr-2"></i> Edit Campus Office</h3>
      <button onclick="document.getElementById('editOfficeModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form action="services.php" method="POST" class="p-6 space-y-4 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_office">
      <input type="hidden" id="editOffId" name="office_id" value="">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Office Code *</label>
          <input type="text" id="editOffCode" name="office_code" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Queue Prefix *</label>
          <input type="text" id="editOffPrefix" name="counter_prefix" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Office Name *</label>
        <input type="text" id="editOffName" name="office_name" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Building &amp; Room Location *</label>
        <input type="text" id="editOffLocation" name="location" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Description</label>
        <textarea id="editOffDesc" name="description" rows="2" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue"></textarea>
      </div>
      <div class="flex items-center space-x-2 pt-1">
        <input type="checkbox" id="editOffActive" name="is_active" value="1" class="w-4 h-4 rounded text-ctu-blue focus:ring-ctu-blue">
        <label for="editOffActive" class="font-bold text-slate-700">Office is Active &amp; Accepting Queues</label>
      </div>
      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('editOfficeModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 font-bold hover:bg-slate-100">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl shadow">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 3: Add Service -->
<div id="addServiceModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-slate-900 p-5 text-white flex items-center justify-between border-b-2 border-amber-400">
      <h3 class="font-bold text-base"><i class="fa-solid fa-plus text-amber-300 mr-2"></i> Add Campus Service</h3>
      <button onclick="document.getElementById('addServiceModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form action="services.php" method="POST" class="p-6 space-y-4 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_service">
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Target Department / Office *</label>
        <select name="office_id" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
          <option value="">-- Choose Office --</option>
          <?php foreach ($offices as $o): ?>
            <option value="<?= $o['id'] ?>" <?= ($selectedOfficeId == $o['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($o['office_name']) ?> (<?= htmlspecialchars($o['office_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block font-bold text-slate-700 uppercase mb-1">Service Name *</label>
          <input type="text" name="service_name" required placeholder="e.g. Certificate of Registration" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Code</label>
          <input type="text" name="service_code" placeholder="e.g. REG-COR" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Document Requirements (Optional)</label>
        <input type="text" name="requirements" placeholder="e.g. Valid Student ID, Clearance Slip, 2x2 Picture" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Est. Minutes *</label>
          <input type="number" name="estimated_minutes" value="10" min="1" max="180" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Description (Optional)</label>
          <input type="text" name="description" placeholder="Brief notes..." class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('addServiceModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 font-bold hover:bg-slate-100">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold rounded-xl shadow">Save Service</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 4: Edit Service -->
<div id="editServiceModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-slate-900 p-5 text-white flex items-center justify-between border-b-2 border-amber-400">
      <h3 class="font-bold text-base"><i class="fa-solid fa-pen-to-square text-amber-300 mr-2"></i> Edit Service</h3>
      <button onclick="document.getElementById('editServiceModal').classList.add('hidden')" class="text-white/70 hover:text-white text-lg"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form action="services.php" method="POST" class="p-6 space-y-4 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_service">
      <input type="hidden" id="editServId" name="service_id" value="">
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Department / Office *</label>
        <select id="editServOfficeId" name="office_id" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
          <?php foreach ($offices as $o): ?>
            <option value="<?= $o['id'] ?>">
              <?= htmlspecialchars($o['office_name']) ?> (<?= htmlspecialchars($o['office_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block font-bold text-slate-700 uppercase mb-1">Service Name *</label>
          <input type="text" id="editServName" name="service_name" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Code</label>
          <input type="text" id="editServCode" name="service_code" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-700 uppercase mb-1">Document Requirements</label>
        <input type="text" id="editServReq" name="requirements" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Est. Minutes *</label>
          <input type="number" id="editServMinutes" name="estimated_minutes" required min="1" max="180" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
        <div>
          <label class="block font-bold text-slate-700 uppercase mb-1">Description</label>
          <input type="text" id="editServDesc" name="description" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-ctu-blue">
        </div>
      </div>
      <div class="flex items-center space-x-2 pt-1">
        <input type="checkbox" id="editServActive" name="is_active" value="1" class="w-4 h-4 rounded text-ctu-blue focus:ring-ctu-blue">
        <label for="editServActive" class="font-bold text-slate-700">Service is Active &amp; Available to Students</label>
      </div>
      <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('editServiceModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 font-bold hover:bg-slate-100">Cancel</button>
        <button type="submit" class="px-5 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl shadow">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openEditOfficeModal(data) {
    document.getElementById('editOffId').value = data.id;
    document.getElementById('editOffCode').value = data.office_code;
    document.getElementById('editOffPrefix').value = data.counter_prefix;
    document.getElementById('editOffName').value = data.office_name;
    document.getElementById('editOffLocation').value = data.location;
    document.getElementById('editOffDesc').value = data.description || '';
    document.getElementById('editOffActive').checked = (data.is_active == 1);
    document.getElementById('editOfficeModal').classList.remove('hidden');
  }

  function openEditServiceModal(data) {
    document.getElementById('editServId').value = data.id;
    document.getElementById('editServOfficeId').value = data.office_id;
    document.getElementById('editServName').value = data.service_name;
    document.getElementById('editServCode').value = data.service_code || '';
    document.getElementById('editServReq').value = data.requirements || '';
    document.getElementById('editServMinutes').value = data.estimated_minutes || 10;
    document.getElementById('editServDesc').value = data.description || '';
    document.getElementById('editServActive').checked = (data.is_active == 1);
    document.getElementById('editServiceModal').classList.remove('hidden');
  }
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>

