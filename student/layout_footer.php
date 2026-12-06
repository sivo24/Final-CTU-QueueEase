      </div> <!-- /p-4 sm:p-6 lg:p-8 -->
      
      <!-- Footer -->
      <footer class="mt-auto bg-white border-t border-slate-200 px-6 py-4 text-center text-xs text-slate-500">
        <p>&copy; <?= date('Y') ?> Cebu Technological University - Daanbantayan Campus • Student Services &amp; Queue Management</p>
      </footer>
    </main>
  </div>

  <!-- Mobile Sidebar Overlay & Script -->
  <div id="sidebarOverlay" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden backdrop-blur-sm"></div>

  <!-- Real-time Serving Notification Modal for Student -->
  <div id="servingAlertModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-md hidden">
    <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border-4 border-emerald-500 overflow-hidden text-center p-6 sm:p-8 animate-bounce">
      <div class="w-16 h-16 bg-emerald-500 text-white rounded-full flex items-center justify-center text-3xl mx-auto mb-4 shadow-lg animate-pulse">
        <i class="fa-solid fa-bullhorn"></i>
      </div>
      <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-black bg-emerald-100 text-emerald-800 uppercase tracking-widest mb-2">
        NOW SERVING AT COUNTER
      </span>
      <h2 class="text-4xl font-black font-mono text-slate-900 my-2" id="alertTicketNumber">REG-000</h2>
      <img id="alertOfficeLogo" class="h-10 mx-auto my-2 object-contain hidden" alt="Office Logo">
      <p class="text-sm font-bold text-slate-800" id="alertOfficeName">Office</p>
      <p class="text-xs text-slate-500 mt-1 mb-6 leading-relaxed">
        Your number is now being served! Please proceed immediately to the counter with your Student ID.
      </p>
      <div class="flex items-center justify-center space-x-3">
        <button onclick="dismissServingAlert()" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-md transition">
          I'm on My Way!
        </button>
      </div>
    </div>
  </div>

  <script>
    const mobileBtn = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('closeSidebarBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (mobileBtn && sidebar) {
      mobileBtn.addEventListener('click', () => {
        sidebar.classList.remove('-translate-x-full');
        overlay.classList.remove('hidden');
      });
    }

    function closeSidebar() {
      if (sidebar) sidebar.classList.add('-translate-x-full');
      if (overlay) overlay.classList.add('hidden');
    }

    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    // Live Student Ticket Status Polling
    const currentStudentId = <?= (int)($user['id'] ?? 0) ?>;
    let hasAlertedForTicket = sessionStorage.getItem('alerted_ticket_id');

    function playAlertSound() {
      try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'triangle';
        osc.frequency.setValueAtTime(800, audioCtx.currentTime);
        gain.gain.setValueAtTime(0.3, audioCtx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.8);
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.start();
        osc.stop(audioCtx.currentTime + 0.8);
      } catch (e) {}
    }

    function dismissServingAlert() {
      document.getElementById('servingAlertModal').classList.add('hidden');
    }

    async function checkStudentQueue() {
      if (!currentStudentId) return;
      try {
        const res = await fetch(`../api/queue_status.php?student_id=${currentStudentId}`);
        const data = await res.json();
        if (data.status === 'success') {
          const t = data.student_ticket;
          if (!t || t.status !== 'Now Serving') {
            dismissServingAlert();
            return;
          }
          if (hasAlertedForTicket != t.id) {
            hasAlertedForTicket = t.id;
            sessionStorage.setItem('alerted_ticket_id', t.id);
            document.getElementById('alertTicketNumber').textContent = t.ticket_number;
            document.getElementById('alertOfficeName').textContent = t.office_name;
            const logoEl = document.getElementById('alertOfficeLogo');
            if (logoEl) {
              if (t.office_name.includes('Student Affairs') || t.ticket_number.startsWith('SAO')) {
                logoEl.src = '<?= base_url('assets/images/sao_logo.png') ?>';
                logoEl.classList.remove('hidden');
              } else if (t.office_name.includes('Clinic') || t.ticket_number.startsWith('CLN')) {
                logoEl.src = '<?= base_url('assets/images/clinic_logo.png') ?>';
                logoEl.classList.remove('hidden');
              } else if (t.office_name.includes('Supreme Student Government') || t.ticket_number.startsWith('SSG')) {
                logoEl.src = '<?= base_url('assets/images/ssg_logo.png') ?>';
                logoEl.classList.remove('hidden');
              } else {
                logoEl.src = '<?= base_url('assets/images/ctu_logo.png') ?>';
                logoEl.classList.remove('hidden');
              }
            }
            document.getElementById('servingAlertModal').classList.remove('hidden');
            playAlertSound();
            if ('speechSynthesis' in window) {
              const utter = new SpeechSynthesisUtterance(`Your ticket number ${t.ticket_number} is now being served at ${t.office_name}`);
              window.speechSynthesis.speak(utter);
            }
          }
        }
      } catch (e) {}
    }

    setInterval(checkStudentQueue, 5000);

    // Poll unread office chat messages for sidebar & widget badge
    async function pollStudentChatUnread() {
      try {
        const res = await fetch('../api/chat.php?action=unread_count');
        const data = await res.json();
        if (data.status === 'success') {
          const count = parseInt(data.unread || 0, 10);
          ['sidebarChatUnread', 'widgetChatBadge'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            if (count > 0) {
              el.textContent = count;
              el.classList.remove('hidden');
            } else {
              el.classList.add('hidden');
            }
          });
        }
      } catch (e) {}
    }
    pollStudentChatUnread();
    setInterval(pollStudentChatUnread, 5000);
  </script>

  <?php if (basename($_SERVER['PHP_SELF']) !== 'chat.php'): ?>
  <!-- Floating Office Chat Box Widget -->
  <div id="officeChatWidget" class="fixed bottom-5 right-5 z-40">
    <!-- Chat Panel -->
    <div id="widgetChatPanel" class="hidden mb-3 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col" style="height: 440px;">
      <div class="bg-ctu-blue text-white px-4 py-3 flex items-center justify-between border-b-2 border-ctu-gold">
        <div class="flex items-center space-x-2">
          <i class="fa-solid fa-comments text-amber-300"></i>
          <div>
            <p class="text-xs font-bold leading-tight">Ask an Office</p>
            <p class="text-[10px] text-amber-200">Chat before submitting a request</p>
          </div>
        </div>
        <div class="flex items-center space-x-2">
          <a href="chat.php" title="Open Full Chat" class="text-white/80 hover:text-white text-xs"><i class="fa-solid fa-expand"></i></a>
          <button type="button" onclick="toggleWidgetChat()" class="text-white/80 hover:text-white text-sm"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>

      <!-- Office Selector -->
      <div class="px-3 py-2 bg-slate-50 border-b border-slate-200">
        <select id="widgetOfficeSelect" onchange="loadWidgetMessages(true)"
          class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-ctu-blue">
          <option value="">Loading offices...</option>
        </select>
      </div>

      <!-- Messages -->
      <div id="widgetMessages" class="flex-1 overflow-y-auto p-3 space-y-2.5 bg-slate-50 text-xs">
        <div class="text-center text-slate-400 py-8">Select an office above to start chatting.</div>
      </div>

      <!-- Input -->
      <form onsubmit="sendWidgetMessage(event)" class="p-2.5 bg-white border-t border-slate-200 flex items-center space-x-2">
        <input type="text" id="widgetChatInput" autocomplete="off" placeholder="Type your concern..."
          class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-ctu-blue/30">
        <button type="submit" class="px-3.5 py-2 bg-ctu-blue hover:bg-ctu-dark text-white rounded-xl text-xs font-bold transition">
          <i class="fa-solid fa-paper-plane"></i>
        </button>
      </form>
    </div>

    <!-- Toggle Button -->
    <button type="button" onclick="toggleWidgetChat()"
      class="ml-auto flex items-center space-x-2 px-4 py-3 bg-ctu-blue hover:bg-ctu-dark text-white rounded-full shadow-xl border-2 border-ctu-gold transition transform hover:scale-105">
      <i class="fa-solid fa-comments text-amber-300 text-base"></i>
      <span class="text-xs font-bold">Ask an Office</span>
      <span id="widgetChatBadge" class="hidden px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black">0</span>
    </button>
  </div>

  <script>
    let widgetOpen = false;
    let widgetLoadedOffices = false;
    let widgetTimer = null;

    function escWidget(str) {
      const d = document.createElement('div');
      d.textContent = str ?? '';
      return d.innerHTML;
    }

    async function toggleWidgetChat() {
      const panel = document.getElementById('widgetChatPanel');
      widgetOpen = !widgetOpen;
      if (widgetOpen) {
        panel.classList.remove('hidden');
        if (!widgetLoadedOffices) {
          await loadWidgetOffices();
        }
        await loadWidgetMessages(true);
        widgetTimer = setInterval(() => loadWidgetMessages(false), 3000);
      } else {
        panel.classList.add('hidden');
        if (widgetTimer) clearInterval(widgetTimer);
      }
    }

    async function loadWidgetOffices() {
      try {
        const res = await fetch('../api/chat.php?action=offices');
        const data = await res.json();
        if (data.status === 'success' && data.offices.length) {
          const sel = document.getElementById('widgetOfficeSelect');
          sel.innerHTML = data.offices.map(o =>
            `<option value="${o.id}">${escWidget(o.office_code)} — ${escWidget(o.office_name)}${o.unread_count > 0 ? ' (' + o.unread_count + ' new)' : ''}</option>`
          ).join('');
          widgetLoadedOffices = true;
        }
      } catch (e) {}
    }

    async function loadWidgetMessages(scrollBottom = false) {
      const officeId = document.getElementById('widgetOfficeSelect').value;
      if (!officeId || !widgetOpen) return;
      try {
        const res = await fetch(`../api/chat.php?action=messages&office_id=${officeId}`);
        const data = await res.json();
        if (data.status !== 'success') return;
        const box = document.getElementById('widgetMessages');
        const msgs = data.messages || [];
        if (!msgs.length) {
          box.innerHTML = `<div class="text-center text-slate-400 py-10">Ask this office about requirements or concerns before requesting.</div>`;
        } else {
          box.innerHTML = msgs.map(m => {
            const isMe = m.sender_role === 'student';
            return `
              <div class="flex ${isMe ? 'justify-end' : 'justify-start'}">
                <div class="max-w-[82%] rounded-xl px-3 py-2 shadow-sm ${isMe ? 'bg-ctu-blue text-white' : 'bg-white text-slate-800 border border-slate-200'}">
                  <div class="text-[9px] font-bold mb-0.5 ${isMe ? 'text-amber-300' : 'text-ctu-blue'}">${isMe ? 'You' : escWidget(m.sender_name)}</div>
                  <div class="whitespace-pre-wrap break-words">${escWidget(m.message)}</div>
                </div>
              </div>
            `;
          }).join('');
        }
        if (scrollBottom) box.scrollTop = box.scrollHeight;
        pollStudentChatUnread();
      } catch (e) {}
    }

    async function sendWidgetMessage(e) {
      e.preventDefault();
      const officeId = document.getElementById('widgetOfficeSelect').value;
      const input = document.getElementById('widgetChatInput');
      const text = input.value.trim();
      if (!officeId || !text) return;
      input.value = '';
      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        await fetch('../api/chat.php?action=send', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({ office_id: officeId, message: text })
        });
        await loadWidgetMessages(true);
      } catch (e) {}
    }
  </script>
  <?php endif; ?>
  <script src="<?= base_url('assets/js/password-toggle.js') ?>"></script>
</body>
</html>

