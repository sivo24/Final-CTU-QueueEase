<?php
// login.php - Universal Login for Students and Administrators
require_once __DIR__ . '/config/helpers.php';

if (is_logged_in()) {
    $user = current_user();
    if ($user['role'] === 'student') {
        header('Location: ' . base_url('student/dashboard.php'));
    } else {
        header('Location: ' . base_url('admin/dashboard.php'));
    }
    exit;
}

$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf(base_url('login.php'));
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = trim($_POST['password'] ?? '');

    if (empty($identifier) || empty($password)) {
        $error = 'Please enter your Student ID Number / Email and Password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE student_id_number = ? OR email = ? LIMIT 1");
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        // Strict bcrypt password verification
        $validPassword = $user && password_verify($password, $user['password']);

        if ($user && $validPassword) {
            session_regenerate_id(true);
            $_SESSION['user_id']           = $user['id'];
            $_SESSION['student_id_number'] = $user['student_id_number'];
            $_SESSION['full_name']         = $user['full_name'];
            $_SESSION['email']             = $user['email'];
            $_SESSION['role']              = $user['role'];
            $_SESSION['office_id']         = $user['office_id'];
            $_SESSION['course']            = $user['course'];
            $_SESSION['year_level']        = $user['year_level'];
            $_SESSION['profile_photo']     = $user['profile_photo'] ?? '';

            set_flash('success', 'Welcome back, ' . htmlspecialchars($user['full_name']) . '!');

            if ($user['role'] === 'student') {
                header('Location: ' . base_url('student/dashboard.php'));
            } else {
                header('Location: ' . base_url('admin/dashboard.php'));
            }
            exit;
        } else {
            $error = 'Invalid Student ID / Email or incorrect password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - CTU Daanbantayan Student Services &amp; Queue System</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="<?= base_url('assets/css/style.css') ?>">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            ctu: {
              blue: '#991b1b',
              dark: '#7f1d1d',
              gold: '#f59e0b',
              accent: '#0f294a'
            }
          }
        }
      }
    }
  </script>
</head>
<body class="min-h-screen flex flex-col justify-center items-center py-10 px-4 font-sans relative bg-slate-900 bg-cover bg-center bg-fixed" style="background-image: url('<?= base_url('assets/images/ctu_campus_bg.jpg') ?>');">
  <!-- Subtle dark/blue overlay for readability -->
  <div class="fixed inset-0 bg-gradient-to-br from-slate-900/65 via-ctu-dark/55 to-slate-900/70 backdrop-blur-[2px] pointer-events-none"></div>

  <!-- Card Container -->
  <div class="relative z-10 max-w-md w-full bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-white/30 overflow-hidden">
    
    <!-- CTU Header Branding -->
    <div class="bg-ctu-blue px-6 py-6 text-center text-white relative border-b-4 border-ctu-gold">
      <div class="w-16 h-16 bg-white rounded-full flex items-center justify-center p-1 mx-auto shadow-md mb-2">
        <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
      </div>
      <h2 class="text-xl font-black tracking-tight">CTU Daanbantayan Campus</h2>
      <p class="text-xs text-amber-300 font-medium tracking-wide">Integrated Student Services &amp; Queue System</p>
    </div>

    <div class="p-6 sm:p-8">

      <!-- Flash Notification -->
      <?php if ($flash): ?>
        <div class="mb-5 p-3 rounded-xl text-sm font-medium <?= $flash['type'] === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200' ?>">
          <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-rose-600' ?> mr-1.5"></i>
          <?= htmlspecialchars($flash['message']) ?>
        </div>
      <?php endif; ?>

      <!-- Error Alert -->
      <?php if ($error): ?>
        <div class="mb-5 p-3 rounded-xl text-sm font-medium bg-rose-50 text-rose-800 border border-rose-200">
          <i class="fa-solid fa-circle-exclamation text-rose-600 mr-1.5"></i>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <!-- Sign In Form -->
      <form action="login.php" method="POST" class="space-y-4">
        <?= csrf_field() ?>
        <div>
          <label for="identifier" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
            Student ID No. / Staff ID / Email
          </label>
          <div class="relative">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">
              <i class="fa-solid fa-user"></i>
            </span>
            <input type="text" id="identifier" name="identifier" required
              value="<?= isset($_POST['identifier']) ? htmlspecialchars($_POST['identifier']) : '' ?>"
              placeholder="e.g. 2024-00101 or admin@ctu.edu.ph"
              class="w-full pl-10 pr-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-ctu-blue focus:border-transparent transition">
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between mb-1">
            <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
              Password
            </label>
          </div>
          <div class="relative">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">
              <i class="fa-solid fa-lock"></i>
            </span>
            <input type="password" id="password" name="password" required
              placeholder="••••••••"
              class="w-full pl-10 pr-10 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-ctu-blue focus:border-transparent transition">
            <button type="button" data-toggle-password aria-label="Show password" title="Show password" aria-pressed="false"
              class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-ctu-blue focus:outline-none">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="w-full py-3 px-4 bg-ctu-blue hover:bg-ctu-dark text-white font-bold text-sm rounded-xl shadow-md hover:shadow-lg transition flex items-center justify-center space-x-2">
          <span>Sign In to Portal</span>
          <i class="fa-solid fa-arrow-right text-xs"></i>
        </button>
      </form>

      <div class="mt-6 pt-5 border-t border-slate-200 text-center text-xs text-slate-500">
        Don't have a student account? 
        <a href="register.php" class="font-bold text-ctu-blue hover:underline">Register here</a>
      </div>

    </div>
  </div>

  <div class="relative z-10 mt-6 text-center">
    <a href="index.php" class="text-xs font-medium text-white/90 hover:text-white drop-shadow flex items-center justify-center space-x-1 transition">
      <i class="fa-solid fa-arrow-left mr-1"></i>
      <span>Back to Home</span>
    </a>
  </div>

  <script src="<?= base_url('assets/js/password-toggle.js') ?>"></script>
</body>
</html>

