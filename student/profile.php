<?php
// student/profile.php
ob_start();
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);

$user = current_user();
$errors   = [];
$success  = '';

ensure_profile_photo_column($pdo);
ensure_email_tables($pdo);

// ─── Fetch fresh data from DB (contact_number not in session) ─────────────
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

// ─── POST: CSRF Verification ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf(base_url('student/profile.php'));
}

// ─── POST: Upload / Remove Profile Photo ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['upload_photo', 'remove_photo'], true)) {
    $photoErrors = handle_profile_photo_action($pdo, $user['id'], $profile['profile_photo'] ?? '', base_url('student/profile.php'));
    $errors = array_merge($errors, $photoErrors);
}

// ─── POST: Edit Profile ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $full_name      = trim($_POST['full_name']      ?? '');
    $email          = trim($_POST['email']          ?? '');
    $course         = trim($_POST['course']         ?? '');
    $year_level     = trim($_POST['year_level']     ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;

    // Validation
    if (empty($full_name))  $errors[] = 'Full name is required.';
    if (empty($email))      $errors[] = 'Email is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';

    // Check email uniqueness (allow own email)
    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $chk->execute([$email, $user['id']]);
        if ($chk->fetch()) $errors[] = 'That email is already in use by another account.';
    }

    if (empty($errors)) {
        $upd = $pdo->prepare("UPDATE users SET full_name=?, email=?, course=?, year_level=?, contact_number=?, email_notifications=? WHERE id=?");
        $upd->execute([$full_name, $email, $course, $year_level, $contact_number, $email_notifications, $user['id']]);

        // Refresh session
        $_SESSION['full_name']   = $full_name;
        $_SESSION['email']       = $email;
        $_SESSION['course']      = $course;
        $_SESSION['year_level']  = $year_level;

        set_flash('success', 'Profile updated successfully!');
        redirect(base_url('student/profile.php'));
    }
}

// ─── POST: Change Password ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password     = $_POST['new_password']     ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Verify current password
    $validCurrent = password_verify($current_password, $profile['password']);

    if (!$validCurrent)                              $errors[] = 'Current password is incorrect.';
    if (strlen($new_password) < 6)                   $errors[] = 'New password must be at least 6 characters.';
    if ($new_password !== $confirm_password)          $errors[] = 'New passwords do not match.';

    if (empty($errors)) {
        $hashed = password_hash($new_password, PASSWORD_BCRYPT);
        $upd = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
        $upd->execute([$hashed, $user['id']]);

        set_flash('success', 'Password changed successfully!');
        redirect(base_url('student/profile.php'));
    }
}

// ─── Re-fetch after potential update ─────────────────────────────────────
$stmt->execute([$user['id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

$pageTitle = 'My Profile';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Page Header -->
<div class="mb-6 flex items-center space-x-3">
  <div class="w-10 h-10 bg-ctu-blue rounded-full flex items-center justify-center shadow">
    <i class="fa-solid fa-user text-white text-sm"></i>
  </div>
  <div>
    <h1 class="text-xl font-bold text-slate-800">My Profile</h1>
    <p class="text-xs text-slate-500">View and manage your account information</p>
  </div>
</div>

<!-- Error messages (validation, not from redirect) -->
<?php if (!empty($errors)): ?>
  <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
    <div class="flex items-start space-x-2">
      <i class="fa-solid fa-circle-exclamation text-rose-500 mt-0.5"></i>
      <ul class="list-disc list-inside space-y-0.5">
        <?php foreach ($errors as $e): ?>
          <li><?= htmlspecialchars($e) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

  <!-- ── Left: Profile Card ───────────────────────────────────────────── -->
  <div class="xl:col-span-1 space-y-5">

    <!-- Avatar Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
      <div class="bg-gradient-to-br from-ctu-blue to-ctu-dark p-6 text-center">
        <!-- Photo or Initials Avatar -->
        <?php if (!empty($profile['profile_photo'])): ?>
          <img src="<?= base_url($profile['profile_photo']) ?>" alt="Profile Photo"
            class="w-24 h-24 rounded-full object-cover mx-auto shadow-lg ring-4 ring-white/25 mb-3 bg-white">
        <?php else: ?>
          <div class="w-24 h-24 rounded-full bg-amber-400 text-slate-900 font-black text-2xl flex items-center justify-center mx-auto shadow-lg ring-4 ring-white/20 mb-3">
            <?= strtoupper(substr($profile['full_name'], 0, 2)) ?>
          </div>
        <?php endif; ?>
        <h2 class="text-white font-bold text-base leading-tight"><?= htmlspecialchars($profile['full_name']) ?></h2>
        <p class="text-amber-300 text-xs font-mono mt-0.5"><?= htmlspecialchars($profile['student_id_number']) ?></p>
        <span class="inline-block mt-2 px-3 py-0.5 rounded-full bg-amber-400 text-slate-900 text-[11px] font-bold uppercase tracking-wide">
          <?= htmlspecialchars(ucfirst($profile['role'])) ?>
        </span>

        <!-- Change Photo Controls -->
        <form method="POST" action="profile.php" enctype="multipart/form-data" class="mt-4 pt-3 border-t border-white/15">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="upload_photo">
          <label class="inline-flex items-center space-x-1.5 px-3 py-1.5 bg-white/15 hover:bg-white/25 text-white text-xs font-semibold rounded-lg cursor-pointer transition">
            <i class="fa-solid fa-camera text-amber-300"></i>
            <span>Change Photo</span>
            <input type="file" name="profile_photo" accept="image/*" class="hidden" onchange="this.form.submit()">
          </label>
        </form>
        <?php if (!empty($profile['profile_photo'])): ?>
          <form method="POST" action="profile.php" class="mt-1.5">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_photo">
            <button type="submit" class="text-[11px] text-rose-200 hover:text-white underline">Remove photo</button>
          </form>
        <?php endif; ?>
      </div>

      <!-- Info List -->
      <div class="divide-y divide-slate-100">
        <?php
        $infoRows = [
          ['fa-id-badge',      'Student ID',    $profile['student_id_number']],
          ['fa-graduation-cap','Course',         $profile['course'] ?: '—'],
          ['fa-layer-group',   'Year Level',     $profile['year_level'] ?: '—'],
          ['fa-envelope',      'Email',          $profile['email']],
          ['fa-bell',          'Email Alerts',   (!isset($profile['email_notifications']) || (int)$profile['email_notifications'] === 1) ? 'Enabled' : 'Paused'],
          ['fa-phone',         'Contact',        $profile['contact_number'] ?: '—'],
          ['fa-calendar-plus', 'Member Since',   date('M j, Y', strtotime($profile['created_at']))],
        ];
        foreach ($infoRows as [$icon, $label, $value]): ?>
          <div class="px-4 py-3 flex items-start space-x-3">
            <span class="mt-0.5 w-7 h-7 bg-slate-100 rounded-lg flex items-center justify-center flex-shrink-0">
              <i class="fa-solid <?= $icon ?> text-ctu-blue text-xs"></i>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] text-slate-400 uppercase font-semibold tracking-wide"><?= $label ?></p>
              <p class="text-xs text-slate-800 font-medium truncate"><?= htmlspecialchars($value) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div>

  <!-- ── Right: Edit Forms ─────────────────────────────────────────────── -->
  <div class="xl:col-span-2 space-y-6">

    <!-- Edit Profile Form -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100">
      <div class="px-6 py-4 border-b border-slate-100 flex items-center space-x-2">
        <i class="fa-solid fa-pen-to-square text-ctu-blue text-sm"></i>
        <h3 class="font-bold text-slate-800 text-sm">Edit Profile</h3>
      </div>
      <form method="POST" action="profile.php" class="p-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <!-- Full Name -->
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">
              Full Name <span class="text-rose-500">*</span>
            </label>
            <input type="text" name="full_name" required
              value="<?= htmlspecialchars($profile['full_name']) ?>"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition">
          </div>

          <!-- Email -->
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">
              Email Address <span class="text-rose-500">*</span>
            </label>
            <input type="email" name="email" required
              value="<?= htmlspecialchars($profile['email']) ?>"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition">
          </div>

          <!-- Course -->
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Course / Program</label>
            <input type="text" name="course" placeholder="e.g. BSIT"
              value="<?= htmlspecialchars($profile['course'] ?? '') ?>"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition">
          </div>

          <!-- Year Level -->
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Year Level</label>
            <select name="year_level"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition bg-white">
              <option value="">— Select Year —</option>
              <?php foreach (['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate'] as $yr): ?>
                <option value="<?= $yr ?>" <?= ($profile['year_level'] ?? '') === $yr ? 'selected' : '' ?>>
                  <?= $yr ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Contact -->
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Contact Number</label>
            <input type="text" name="contact_number" placeholder="e.g. 09171234567"
              value="<?= htmlspecialchars($profile['contact_number'] ?? '') ?>"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition">
          </div>

          <!-- Read-only: Student ID -->
          <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">Student ID Number
              <span class="text-slate-400 font-normal">(cannot be changed)</span>
            </label>
            <input type="text" disabled value="<?= htmlspecialchars($profile['student_id_number']) ?>"
              class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-400 bg-slate-50 cursor-not-allowed">
          </div>

          <!-- Email Notification Preference -->
          <div class="sm:col-span-2">
            <label class="flex items-start space-x-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer hover:bg-slate-100/70 transition">
              <input type="checkbox" name="email_notifications" value="1"
                <?= (!isset($profile['email_notifications']) || (int)$profile['email_notifications'] === 1) ? 'checked' : '' ?>
                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-ctu-blue focus:ring-ctu-blue">
              <div>
                <span class="text-xs font-bold text-slate-800 block">Receive Email Notifications</span>
                <span class="text-[11px] text-slate-500">Get emailed when your queue ticket is called, completed, or when your service request status changes.</span>
              </div>
            </label>
          </div>
        </div>

        <div class="pt-2 flex justify-end">
          <button type="submit"
            class="px-5 py-2.5 bg-ctu-blue hover:bg-ctu-dark text-white text-sm font-bold rounded-xl transition flex items-center space-x-2 shadow-sm">
            <i class="fa-solid fa-floppy-disk"></i>
            <span>Save Changes</span>
          </button>
        </div>
      </form>
    </div>

    <!-- Change Password Form -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100">
      <div class="px-6 py-4 border-b border-slate-100 flex items-center space-x-2">
        <i class="fa-solid fa-lock text-amber-500 text-sm"></i>
        <h3 class="font-bold text-slate-800 text-sm">Change Password</h3>
      </div>
      <form method="POST" action="profile.php" class="p-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">

        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1.5">
            Current Password <span class="text-rose-500">*</span>
          </label>
          <div class="relative">
            <input type="password" name="current_password" required
              placeholder="Enter your current password"
              class="w-full pl-3.5 pr-10 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-400/40 focus:border-amber-400 transition">
            <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
              class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-ctu-blue focus:outline-none">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">
              New Password <span class="text-rose-500">*</span>
            </label>
            <div class="relative">
              <input type="password" name="new_password" required minlength="6"
                placeholder="Min. 6 characters"
                class="w-full pl-3.5 pr-10 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-400/40 focus:border-amber-400 transition">
              <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
                class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-ctu-blue focus:outline-none">
                <i class="fa-solid fa-eye"></i>
              </button>
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1.5">
              Confirm New Password <span class="text-rose-500">*</span>
            </label>
            <div class="relative">
              <input type="password" name="confirm_password" required
                placeholder="Repeat new password"
                class="w-full pl-3.5 pr-10 py-2.5 border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-400/40 focus:border-amber-400 transition">
              <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
                class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-ctu-blue focus:outline-none">
                <i class="fa-solid fa-eye"></i>
              </button>
            </div>
          </div>
        </div>

        <div class="pt-2 flex justify-end">
          <button type="submit"
            class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white text-sm font-bold rounded-xl transition flex items-center space-x-2 shadow-sm">
            <i class="fa-solid fa-key"></i>
            <span>Update Password</span>
          </button>
        </div>
      </form>
    </div>

  </div><!-- /right col -->
</div><!-- /grid -->

<?php require_once __DIR__ . '/layout_footer.php'; ?>
