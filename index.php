<?php
// index.php - Main entry & landing portal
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CTU Daanbantayan - Integrated Student Services & Queue System</title>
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
<body class="bg-slate-50 min-h-screen flex flex-col font-sans">

  <!-- Header / Navigation -->
  <header class="bg-ctu-blue text-white shadow-md sticky top-0 z-50 border-b-4 border-ctu-gold">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex justify-between items-center">
      <div class="flex items-center space-x-3">
        <div class="w-11 h-11 bg-white rounded-full flex items-center justify-center p-0.5 shadow">
          <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
        </div>
        <div>
          <h1 class="text-base sm:text-lg font-bold tracking-tight leading-tight">Cebu Technological University</h1>
          <p class="text-xs text-amber-300 font-medium tracking-wide">Daanbantayan Campus • Student Services Portal</p>
        </div>
      </div>
      <div class="flex items-center space-x-3">
        <a href="display.php" target="_blank" class="hidden sm:inline-flex items-center px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white/10 hover:bg-white/20 text-white transition border border-white/20">
          <i class="fa-solid fa-tv mr-2 text-amber-300"></i> Public Display Board
        </a>
        <a href="login.php" class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold bg-ctu-gold hover:bg-amber-600 text-slate-900 shadow transition">
          <i class="fa-solid fa-right-to-bracket mr-2"></i> Sign In
        </a>
      </div>
    </div>
  </header>

  <!-- Hero Section -->
  <main class="flex-grow flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-4xl w-full">
      
      <div class="text-center mb-10">
        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-ctu-blue mb-4 border border-blue-200">
          <i class="fa-solid fa-bolt-lightning text-ctu-gold mr-1.5"></i> Fast, Online & Queue-Free Campus Services
        </span>
        <h2 class="text-3xl sm:text-5xl font-black text-slate-900 tracking-tight leading-tight">
          Integrated Student Services &amp; <br class="hidden sm:block">
          <span class="text-ctu-blue">Queue Management System</span>
        </h2>
        <p class="mt-4 text-base sm:text-lg text-slate-600 max-w-2xl mx-auto">
          Access school offices online, generate digital queue tickets, track your serving status live, and submit documents without standing in long physical lines.
        </p>
      </div>

      <!-- Action Cards Grid -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-12">
        <!-- Student Card -->
        <div class="bg-white rounded-2xl p-7 shadow-lg border border-slate-200 hover:border-ctu-blue/50 transition relative overflow-hidden group">
          <div class="absolute top-0 right-0 w-28 h-28 bg-blue-50 rounded-bl-full -z-0 transition-transform group-hover:scale-110"></div>
          <div class="relative z-10">
            <div class="w-12 h-12 bg-blue-100 text-ctu-blue rounded-xl flex items-center justify-center text-xl mb-4">
              <i class="fa-solid fa-user-graduate"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800">Student Access</h3>
            <p class="text-slate-500 text-sm mt-2 mb-6 leading-relaxed">
              Log in to get queue numbers for SAO, Registrar, Clinic, MIS, Cashier, or SSG. Track service requests and receive notifications.
            </p>
            <div class="flex flex-col sm:flex-row gap-3">
              <a href="login.php" class="flex-1 text-center py-2.5 px-4 bg-ctu-blue hover:bg-ctu-dark text-white text-sm font-semibold rounded-xl shadow transition">
                Student Login
              </a>
              <a href="register.php" class="flex-1 text-center py-2.5 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold rounded-xl transition">
                Create Account
              </a>
            </div>
          </div>
        </div>

        <!-- Office Staff & Admin Card -->
        <div class="bg-white rounded-2xl p-7 shadow-lg border border-slate-200 hover:border-amber-400/50 transition relative overflow-hidden group">
          <div class="absolute top-0 right-0 w-28 h-28 bg-amber-50 rounded-bl-full -z-0 transition-transform group-hover:scale-110"></div>
          <div class="relative z-10">
            <div class="w-12 h-12 bg-amber-100 text-amber-700 rounded-xl flex items-center justify-center text-xl mb-4">
              <i class="fa-solid fa-headset"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800">Office Staff &amp; Admin</h3>
            <p class="text-slate-500 text-sm mt-2 mb-6 leading-relaxed">
              Access the departmental Queue Calling Desk, advance ticket numbers, update student service request statuses, and manage office services.
            </p>
            <div class="flex flex-col sm:flex-row gap-3">
              <a href="login.php" class="w-full text-center py-2.5 px-4 bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold rounded-xl shadow transition">
                Staff &amp; Admin Portal
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- Campus Offices Coverage -->
      <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider text-center mb-4">
          Integrated Campus Departments
        </h4>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-center">
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 flex flex-col items-center justify-center">
            <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO" class="h-7 object-contain mb-1">
            <p class="text-xs font-semibold text-slate-700">SAO</p>
          </div>
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
            <i class="fa-solid fa-file-lines text-ctu-blue text-lg mb-1"></i>
            <p class="text-xs font-semibold text-slate-700">Registrar</p>
          </div>
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 flex flex-col items-center justify-center">
            <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic" class="h-7 object-contain mb-1">
            <p class="text-xs font-semibold text-slate-700">Clinic</p>
          </div>
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
            <i class="fa-solid fa-laptop-code text-ctu-blue text-lg mb-1"></i>
            <p class="text-xs font-semibold text-slate-700">MIS</p>
          </div>
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
            <i class="fa-solid fa-cash-register text-ctu-blue text-lg mb-1"></i>
            <p class="text-xs font-semibold text-slate-700">Cashier</p>
          </div>
          <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 flex flex-col items-center justify-center">
            <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG" class="h-7 object-contain mb-1">
            <p class="text-xs font-semibold text-slate-700">SSG</p>
          </div>
        </div>
      </div>

    </div>
  </main>

  <!-- Footer -->
  <footer class="bg-white border-t border-slate-200 py-6 text-center text-xs text-slate-500">
    <div class="max-w-7xl mx-auto px-4">
      <p>&copy; <?= date('Y') ?> Cebu Technological University - Daanbantayan Campus. All Rights Reserved.</p>
      <p class="mt-1 text-slate-400">Integrated Student Services and Queue Management System</p>
    </div>
  </footer>

</body>
</html>

