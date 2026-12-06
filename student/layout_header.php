<?php
// student/layout_header.php
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);

$user = current_user();

// Fetch unread notification count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user['id']]);
$unreadCount = $stmt->fetchColumn();

// Active page indicator helper
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - ' : '' ?>CTU Student Portal</title>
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
<body class="bg-slate-100 min-h-screen flex flex-col font-sans">

  <!-- Mobile Top Nav -->
  <header class="bg-ctu-blue text-white shadow-md lg:hidden sticky top-0 z-40 border-b-2 border-ctu-gold">
    <div class="px-4 py-3 flex items-center justify-between">
      <div class="flex items-center space-x-2.5">
        <div class="w-8 h-8 bg-white rounded-full flex items-center justify-center p-0.5 shadow">
          <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
        </div>
        <div>
          <span class="font-bold text-sm leading-tight block">CTU Daanbantayan</span>
          <span class="text-[10px] text-amber-300 block">Student Services Portal</span>
        </div>
      </div>
      <div class="flex items-center space-x-3">
        <a href="notifications.php" class="relative text-white/90 hover:text-white p-1">
          <i class="fa-solid fa-bell text-lg"></i>
          <?php if ($unreadCount > 0): ?>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-rose-500 text-white rounded-full text-[10px] font-bold flex items-center justify-center animate-pulse">
              <?= $unreadCount ?>
            </span>
          <?php endif; ?>
        </a>
        <button id="mobileMenuBtn" class="text-white text-xl p-1 focus:outline-none">
          <i class="fa-solid fa-bars"></i>
        </button>
      </div>
    </div>
  </header>

  <div class="flex-1 flex">
    <!-- Sidebar Navigation -->
    <aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-ctu-blue text-white transform -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen transition-transform duration-200 ease-in-out flex flex-col shadow-xl flex-shrink-0">
      <!-- Sidebar Brand -->
      <div class="p-5 border-b border-white/10 flex items-center justify-between">
        <div class="flex items-center space-x-3">
          <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center p-0.5 shadow flex-shrink-0">
            <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
          </div>
          <div>
            <h1 class="text-sm font-bold leading-tight">CTU Portal</h1>
            <p class="text-[11px] text-amber-300 font-medium">Daanbantayan Campus</p>
          </div>
        </div>
        <button id="closeSidebarBtn" class="lg:hidden text-white/70 hover:text-white text-lg">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <!-- Student Mini Profile -->
      <div class="p-3.5 mx-3 my-3 bg-white/10 rounded-xl border border-white/10">
        <div class="flex items-center space-x-3">
          <?php if (!empty($user['profile_photo'])): ?>
            <img src="<?= base_url($user['profile_photo']) ?>" alt="Avatar" class="w-10 h-10 rounded-full object-cover shadow ring-2 ring-amber-400/60 bg-white flex-shrink-0">
          <?php else: ?>
            <div class="w-10 h-10 rounded-full bg-amber-400 text-slate-900 font-bold flex items-center justify-center text-sm shadow flex-shrink-0">
              <?= strtoupper(substr($user['full_name'], 0, 2)) ?>
            </div>
          <?php endif; ?>
          <div class="min-w-0 flex-1">
            <h2 class="text-xs font-bold truncate text-white"><?= htmlspecialchars($user['full_name']) ?></h2>
            <p class="text-[10px] text-amber-200 font-mono truncate"><?= htmlspecialchars($user['student_id_number']) ?></p>
            <p class="text-[10px] text-slate-300 truncate"><?= htmlspecialchars($user['course'] ?: 'Student') ?><?= !empty($user['year_level']) ? ' • ' . htmlspecialchars($user['year_level']) : '' ?></p>
          </div>
        </div>
      </div>

      <!-- Navigation Links -->
      <nav class="flex-1 px-3 pb-3 space-y-1 overflow-y-auto">
        <div class="px-3 pt-1 pb-1">
          <span class="text-[10px] font-bold uppercase tracking-wider text-white/45">Student Services</span>
        </div>

        <a href="dashboard.php" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'dashboard.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-gauge-high text-sm"></i></span>
          <span>Dashboard</span>
        </a>

        <a href="queue.php" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'queue.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-ticket-simple text-sm"></i></span>
          <span>Get Queue Ticket</span>
        </a>

        <a href="requests.php" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'requests.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-file-signature text-sm"></i></span>
          <span>Service Requests</span>
        </a>

        <a href="chat.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'chat.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <div class="flex items-center min-w-0">
            <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-comments text-sm"></i></span>
            <span class="truncate">Ask an Office</span>
          </div>
          <span id="sidebarChatUnread" class="hidden px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-500 text-white">0</span>
        </a>

        <a href="notifications.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'notifications.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <div class="flex items-center min-w-0">
            <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-bell text-sm"></i></span>
            <span class="truncate">Notifications</span>
          </div>
          <?php if ($unreadCount > 0): ?>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black <?= $currentPage === 'notifications.php' ? 'bg-slate-900 text-amber-300' : 'bg-rose-500 text-white' ?>">
              <?= $unreadCount ?>
            </span>
          <?php endif; ?>
        </a>

        <div class="pt-3 pb-1 border-t border-white/10 !mt-3">
          <span class="px-3 text-[10px] font-bold uppercase tracking-wider text-white/45">Account &amp; Tools</span>
        </div>

        <a href="profile.php" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold transition <?= $currentPage === 'profile.php' ? 'bg-ctu-gold text-slate-900 shadow-md font-bold' : 'text-slate-200 hover:bg-white/10 hover:text-white' ?>">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-user text-sm"></i></span>
          <span>My Profile</span>
        </a>

        <a href="../display.php" target="_blank" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold text-slate-200 hover:bg-white/10 hover:text-white transition">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-tv text-sm text-amber-300"></i></span>
          <span>Public Queue TV Board</span>
          <i class="fa-solid fa-arrow-up-right-from-square ml-auto text-[10px] text-white/40"></i>
        </a>
      </nav>

      <!-- Logout -->
      <div class="p-3 border-t border-white/10">
        <a href="../logout.php" class="flex items-center px-3 py-2.5 rounded-xl text-xs font-semibold text-rose-200 hover:bg-rose-500/20 hover:text-white transition">
          <span class="w-5 h-5 inline-flex items-center justify-center flex-shrink-0 mr-2.5"><i class="fa-solid fa-arrow-right-from-bracket text-sm"></i></span>
          <span>Sign Out</span>
        </a>
      </div>
    </aside>

    <!-- Main Content Area -->
    <main class="flex-1 min-w-0 bg-slate-50 min-h-screen flex flex-col">
      <!-- Desktop Top bar -->
      <div class="hidden lg:flex items-center justify-between bg-white border-b border-slate-200 px-8 py-3.5 shadow-sm sticky top-0 z-30">
        <div>
          <h2 class="text-sm font-bold text-slate-800"><?= htmlspecialchars($pageTitle ?? 'Student Dashboard') ?></h2>
          <p class="text-xs text-slate-500">CTU Daanbantayan Campus Online Services</p>
        </div>
        <div class="flex items-center space-x-4">
          <a href="../display.php" target="_blank" class="text-xs text-slate-600 hover:text-ctu-blue flex items-center font-medium bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-lg transition">
            <i class="fa-solid fa-tv mr-1.5 text-ctu-gold"></i> Live Display
          </a>
          <a href="notifications.php" class="relative p-2 text-slate-500 hover:text-ctu-blue transition">
            <i class="fa-solid fa-bell text-lg"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="absolute top-1 right-1 w-4 h-4 bg-rose-500 text-white rounded-full text-[10px] font-bold flex items-center justify-center animate-pulse">
                <?= $unreadCount ?>
              </span>
            <?php endif; ?>
          </a>
          <div class="h-6 w-px bg-slate-200"></div>
          <div class="flex items-center space-x-2 text-xs">
            <span class="font-bold text-slate-700"><?= htmlspecialchars($user['full_name']) ?></span>
            <span class="px-2 py-0.5 bg-blue-100 text-ctu-blue font-bold rounded-md"><?= htmlspecialchars($user['student_id_number']) ?></span>
          </div>
        </div>
      </div>

      <div class="p-4 sm:p-6 lg:p-8 flex-1">
        <!-- Flash notifications if any -->
        <?php $flash = get_flash(); if ($flash): ?>
          <div class="mb-6 p-4 rounded-xl text-sm font-medium <?= $flash['type'] === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200' ?> flex items-center justify-between">
            <div class="flex items-center">
              <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-rose-600' ?> text-lg mr-2.5"></i>
              <span><?= htmlspecialchars($flash['message']) ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-slate-400 hover:text-slate-600">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>
        <?php endif; ?>

