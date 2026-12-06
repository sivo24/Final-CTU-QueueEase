<?php
// display.php - Public TV / Kiosk Live Queue Monitor Screen
require_once __DIR__ . '/config/helpers.php';

$stmt = $pdo->query("
    SELECT 
        o.id as office_id,
        o.office_code,
        o.office_name,
        o.location,
        (SELECT ticket_number FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Now Serving' ORDER BY q.called_at DESC LIMIT 1) as current_serving,
        (SELECT COUNT(*) FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Waiting') as waiting_count
    FROM offices o
    WHERE o.is_active = 1
    ORDER BY o.id ASC
");
$offices = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Live Queue Board - CTU Daanbantayan Campus</title>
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
            }
          }
        }
      }
    }
  </script>
</head>
<body class="bg-slate-950 text-white min-h-screen flex flex-col font-sans select-none overflow-x-hidden">

  <!-- Header -->
  <header class="bg-slate-900 border-b-4 border-amber-500 px-6 sm:px-10 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-2xl">
    <div class="flex items-center space-x-4">
      <div class="w-14 h-14 bg-white rounded-2xl flex items-center justify-center p-1 shadow-lg">
        <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="max-h-full max-w-full object-contain">
      </div>
      <div>
        <h1 class="text-xl sm:text-2xl font-black tracking-tight text-white flex items-center">
          Cebu Technological University
          <span class="ml-3 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40 uppercase tracking-widest">
            Live Display
          </span>
        </h1>
        <p class="text-xs sm:text-sm text-amber-400 font-semibold tracking-wide">
          Daanbantayan Campus • Student Services &amp; Digital Queue Status
        </p>
      </div>
    </div>

    <!-- Live Clock & Audio Toggle -->
    <div class="flex items-center space-x-6">
      <button id="soundToggle" onclick="toggleSound()" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-white/10 hover:bg-white/20 text-amber-300 border border-white/15 transition flex items-center">
        <i id="soundIcon" class="fa-solid fa-volume-high mr-2"></i> Sound Alerts: ON
      </button>
      <div class="text-right">
        <div id="liveClock" class="text-2xl sm:text-3xl font-black font-mono tracking-tight text-amber-300">--:--:-- --</div>
        <div id="liveDate" class="text-xs text-slate-400 font-medium">--</div>
      </div>
    </div>
  </header>

  <!-- Live Counter Grid -->
  <main class="flex-1 p-6 sm:p-10 max-w-7xl mx-auto w-full flex flex-col justify-center">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" id="officesGrid">
      <?php foreach ($offices as $off): ?>
        <div class="office-card bg-slate-900/90 rounded-3xl p-6 border-2 <?= $off['current_serving'] ? 'border-amber-400/80 shadow-amber-500/10' : 'border-slate-800' ?> shadow-2xl relative overflow-hidden transition-all duration-300" id="card-<?= $off['office_id'] ?>">
          
          <!-- Office Header -->
          <div class="flex items-start justify-between mb-4">
            <div class="flex items-start space-x-3">
              <?php if ($off['office_code'] === 'SAO'): ?>
                <img src="<?= base_url('assets/images/sao_logo.png') ?>" alt="SAO Logo" class="h-11 w-11 object-contain bg-white rounded-xl p-1 shadow border border-amber-400/40 flex-shrink-0">
              <?php elseif ($off['office_code'] === 'CLN'): ?>
                <img src="<?= base_url('assets/images/clinic_logo.png') ?>" alt="Clinic Logo" class="h-11 w-11 object-contain bg-white rounded-xl p-1 shadow border border-blue-400/40 flex-shrink-0">
              <?php elseif ($off['office_code'] === 'SSG'): ?>
                <img src="<?= base_url('assets/images/ssg_logo.png') ?>" alt="SSG Logo" class="h-11 w-11 object-contain bg-white rounded-xl p-1 shadow border border-amber-400/40 flex-shrink-0">
              <?php else: ?>
                <img src="<?= base_url('assets/images/ctu_logo.png') ?>" alt="CTU Seal" class="h-11 w-11 object-contain bg-white rounded-xl p-1 shadow border border-amber-400/40 flex-shrink-0">
              <?php endif; ?>
              <div>
                <span class="px-2.5 py-1 bg-amber-400/20 text-amber-300 font-mono font-black text-xs rounded-lg border border-amber-400/30">
                  <?= htmlspecialchars($off['office_code']) ?>
                </span>
                <h2 class="text-lg font-bold text-white mt-2 leading-tight"><?= htmlspecialchars($off['office_name']) ?></h2>
                <p class="text-xs text-slate-400 mt-0.5"><i class="fa-solid fa-location-dot mr-1 text-slate-500"></i> <?= htmlspecialchars($off['location']) ?></p>
              </div>
            </div>
            <div class="text-right">
              <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">In Line</span>
              <span class="text-base font-black text-slate-300" id="waiting-<?= $off['office_id'] ?>">
                <?= $off['waiting_count'] ?>
              </span>
            </div>
          </div>

          <!-- Serving Big Box -->
          <div class="bg-slate-950/90 rounded-2xl p-5 border border-slate-800 text-center relative overflow-hidden">
            <span class="text-[10px] font-bold tracking-widest uppercase text-slate-400 block mb-1">
              CURRENTLY SERVING
            </span>
            <div class="text-4xl sm:text-5xl font-black font-mono tracking-tight <?= $off['current_serving'] ? 'text-amber-400' : 'text-slate-600' ?>" id="serving-<?= $off['office_id'] ?>">
              <?= $off['current_serving'] ?: '----' ?>
            </div>
          </div>

        </div>
      <?php endforeach; ?>
    </div>
  </main>

  <!-- Public Ticker Footer -->
  <footer class="bg-slate-900 border-t border-slate-800 py-3 px-6 text-xs text-slate-400 flex flex-col sm:flex-row items-center justify-between gap-2">
    <div class="flex items-center space-x-2">
      <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
      <span class="font-bold text-slate-300">Live Queue System Active</span>
      <span class="text-slate-600">•</span>
      <span>Auto-refreshing every 4 seconds</span>
    </div>
    <div class="text-slate-500">
      Please present your Student ID and transaction slip when your number is called.
    </div>
  </footer>

  <script>
    // Live Clock
    function updateClock() {
      const now = new Date();
      const timeStr = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
      const dateStr = now.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
      document.getElementById('liveClock').textContent = timeStr;
      document.getElementById('liveDate').textContent = dateStr;
    }
    setInterval(updateClock, 1000);
    updateClock();

    // Sound alert generator using Web Audio API (no external MP3 file needed!)
    let soundEnabled = true;
    let audioCtx = null;

    function getAudioContext() {
      if (!audioCtx) {
        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      }
      if (audioCtx.state === 'suspended') {
        audioCtx.resume();
      }
      return audioCtx;
    }

    // Auto-unlock audio context on first user click anywhere on screen
    document.addEventListener('click', function unlockAudio() {
      getAudioContext();
    }, { once: false });

    function playChime() {
      if (!soundEnabled) return;
      try {
        const ctx = getAudioContext();
        
        // Note 1
        const osc1 = ctx.createOscillator();
        const gain1 = ctx.createGain();
        osc1.type = 'sine';
        osc1.frequency.setValueAtTime(587.33, ctx.currentTime); // D5
        gain1.gain.setValueAtTime(0.15, ctx.currentTime);
        gain1.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.5);
        osc1.connect(gain1);
        gain1.connect(ctx.destination);
        osc1.start();
        osc1.stop(ctx.currentTime + 0.5);

        // Note 2 (Chime)
        setTimeout(() => {
          if (!audioCtx) return;
          const osc2 = ctx.createOscillator();
          const gain2 = ctx.createGain();
          osc2.type = 'sine';
          osc2.frequency.setValueAtTime(880, ctx.currentTime); // A5
          gain2.gain.setValueAtTime(0.2, ctx.currentTime);
          gain2.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.7);
          osc2.connect(gain2);
          gain2.connect(ctx.destination);
          osc2.start();
          osc2.stop(ctx.currentTime + 0.7);
        }, 200);
      } catch (e) {
        console.log('Audio error:', e);
      }
    }

    function toggleSound() {
      soundEnabled = !soundEnabled;
      const btn = document.getElementById('soundToggle');
      if (soundEnabled) {
        getAudioContext();
        btn.innerHTML = '<i class="fa-solid fa-volume-high mr-2"></i> Sound Alerts: ON';
        btn.classList.replace('text-slate-400', 'text-amber-300');
        playChime();
      } else {
        btn.innerHTML = '<i class="fa-solid fa-volume-xmark mr-2"></i> Sound Alerts: OFF';
        btn.classList.replace('text-amber-300', 'text-slate-400');
        if ('speechSynthesis' in window) {
          window.speechSynthesis.cancel();
        }
      }
    }

    // State cache to detect newly called numbers
    const lastServing = {};

    function speakTicket(ticketNumber, officeName) {
      if (!soundEnabled || !('speechSynthesis' in window)) return;
      window.speechSynthesis.cancel();
      const formatted = ticketNumber.replace('-', ' ').split('').join(' ');
      const utterance = new SpeechSynthesisUtterance(`Now serving ticket ${formatted} at ${officeName}`);
      utterance.rate = 0.92;
      utterance.pitch = 1.05;
      window.speechSynthesis.speak(utterance);
    }

    async function pollQueue() {
      try {
        const res = await fetch('api/queue_status.php');
        const data = await res.json();
        if (data.status === 'success' && data.offices) {
          data.offices.forEach(off => {
            const servingEl = document.getElementById(`serving-${off.office_id}`);
            const waitingEl = document.getElementById(`waiting-${off.office_id}`);
            const cardEl = document.getElementById(`card-${off.office_id}`);

            if (waitingEl) waitingEl.textContent = off.waiting_count;

            const newNum = off.current_serving || '----';
            if (servingEl) {
              // Check if newly called
              if (lastServing[off.office_id] && lastServing[off.office_id] !== newNum && newNum !== '----') {
                playChime();
                setTimeout(() => speakTicket(newNum, off.office_name), 600);
                if (cardEl) {
                  cardEl.classList.add('ring-4', 'ring-amber-400');
                  setTimeout(() => cardEl.classList.remove('ring-4', 'ring-amber-400'), 5000);
                }
              }
              lastServing[off.office_id] = newNum;
              servingEl.textContent = newNum;
              if (newNum !== '----') {
                servingEl.classList.remove('text-slate-600');
                servingEl.classList.add('text-amber-400');
              } else {
                servingEl.classList.remove('text-amber-400');
                servingEl.classList.add('text-slate-600');
              }
            }
          });
        }
      } catch (err) {
        console.error('Polling error:', err);
      }
    }

    setInterval(pollQueue, 4000);
  </script>
</body>
</html>

