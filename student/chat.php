<?php
// student/chat.php - Live Office Chat for Students
require_once __DIR__ . '/../config/helpers.php';
require_login(['student']);

$user = current_user();
$preselectOffice = (int)($_GET['office_id'] ?? 0);

$pageTitle = 'Ask an Office (Live Chat)';
require_once __DIR__ . '/layout_header.php';
?>

<div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
  <div>
    <h1 class="text-xl font-bold text-slate-800">Office Live Chat</h1>
    <p class="text-xs text-slate-500">Ask any campus office about requirements or concerns before submitting a request</p>
  </div>
  <a href="requests.php" class="px-4 py-2 bg-ctu-gold hover:bg-amber-500 text-slate-950 text-xs font-bold rounded-xl shadow-sm transition inline-flex items-center space-x-2 self-start sm:self-auto">
    <i class="fa-solid fa-file-signature"></i>
    <span>Go to Service Requests</span>
  </a>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden grid grid-cols-1 lg:grid-cols-12" style="height: calc(100vh - 230px); min-height: 500px;">

  <!-- Left: 6 Offices List -->
  <div class="lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-200 flex flex-col bg-slate-50/60 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 bg-white">
      <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Campus Offices</h2>
    </div>
    <div id="officeList" class="flex-1 overflow-y-auto divide-y divide-slate-100">
      <div class="p-6 text-center text-xs text-slate-400">Loading offices...</div>
    </div>
  </div>

  <!-- Right: Chat Thread -->
  <div class="lg:col-span-8 flex flex-col overflow-hidden bg-white">
    <!-- Chat Header -->
    <div id="chatHeader" class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-white">
      <div class="flex items-center space-x-3">
        <div id="chatHeaderAvatar" class="w-9 h-9 rounded-full bg-ctu-blue text-white font-bold text-xs flex items-center justify-center">
          <i class="fa-solid fa-comments"></i>
        </div>
        <div>
          <h3 id="chatOfficeName" class="text-sm font-bold text-slate-800">Select an Office</h3>
          <p id="chatOfficeLoc" class="text-[11px] text-slate-400">Choose a department on the left to start chatting</p>
        </div>
      </div>
      <span id="chatOnlineBadge" class="hidden px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold border border-emerald-200">
        <span class="inline-block w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1"></span>Office Desk Connected
      </span>
    </div>

    <!-- Messages Area -->
    <div id="chatMessages" class="flex-1 overflow-y-auto p-5 space-y-3 bg-slate-50">
      <div class="h-full flex flex-col items-center justify-center text-center text-slate-400 px-6">
        <i class="fa-solid fa-comments text-4xl mb-3 text-slate-300"></i>
        <p class="text-sm font-semibold text-slate-600">Have a question before submitting a request?</p>
        <p class="text-xs mt-1">Select SAO, Registrar, Clinic, MIS, Cashier, or SSG to ask their staff directly.</p>
      </div>
    </div>

    <!-- Input Bar -->
    <form id="chatForm" onsubmit="sendChatMessage(event)" class="p-3.5 border-t border-slate-200 bg-white flex items-center space-x-2.5">
      <input type="text" id="chatInput" disabled autocomplete="off"
        placeholder="Select an office first..."
        class="flex-1 px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition disabled:opacity-60">
      <button type="submit" id="chatSendBtn" disabled
        class="px-5 py-2.5 bg-ctu-blue hover:bg-ctu-dark text-white text-xs font-bold rounded-xl transition flex items-center space-x-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
        <span>Send</span>
        <i class="fa-solid fa-paper-plane"></i>
      </button>
    </form>
  </div>
</div>

<script>
  const preselectOffice = <?= $preselectOffice ?>;
  let activeOfficeId = preselectOffice > 0 ? preselectOffice : 0;
  let officesCache = [];
  let lastRenderedCount = -1;

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
  }

  function formatTime(dt) {
    if (!dt) return '';
    const d = new Date(dt.replace(' ', 'T'));
    if (isNaN(d)) return dt;
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  async function loadOffices() {
    try {
      const res = await fetch('../api/chat.php?action=offices');
      const data = await res.json();
      if (data.status !== 'success') return;
      officesCache = data.offices;

      if (!activeOfficeId && officesCache.length > 0) {
        activeOfficeId = parseInt(officesCache[0].id, 10);
      }
      renderOfficeList();
      if (activeOfficeId) {
        const selected = officesCache.find(o => parseInt(o.id, 10) === activeOfficeId);
        if (selected) updateHeader(selected);
      }
    } catch (e) {}
  }

  function renderOfficeList() {
    const list = document.getElementById('officeList');
    if (!officesCache.length) return;
    list.innerHTML = officesCache.map(o => {
      const isActive = parseInt(o.id, 10) === activeOfficeId;
      const unread = parseInt(o.unread_count || 0, 10);
      return `
        <button type="button" onclick="selectOffice(${o.id})"
          class="w-full text-left px-4 py-3.5 flex items-start justify-between transition ${isActive ? 'bg-blue-50/90 border-l-4 border-ctu-blue' : 'hover:bg-white'}">
          <div class="min-w-0 pr-2">
            <div class="flex items-center space-x-2">
              <span class="px-2 py-0.5 rounded bg-ctu-blue text-white text-[10px] font-bold">${escapeHtml(o.office_code)}</span>
              <span class="text-xs font-bold text-slate-800 truncate">${escapeHtml(o.office_name)}</span>
            </div>
            <p class="text-[11px] text-slate-500 truncate mt-1">
              ${o.last_message ? escapeHtml(o.last_message) : escapeHtml(o.location)}
            </p>
          </div>
          ${unread > 0 ? `<span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-bold">${unread}</span>` : ''}
        </button>
      `;
    }).join('');
  }

  function updateHeader(office) {
    document.getElementById('chatHeaderAvatar').textContent = office.office_code;
    document.getElementById('chatOfficeName').textContent = office.office_name;
    document.getElementById('chatOfficeLoc').textContent = office.location;
    document.getElementById('chatOnlineBadge').classList.remove('hidden');
    document.getElementById('chatInput').disabled = false;
    document.getElementById('chatInput').placeholder = `Ask ${office.office_code} staff about your concern...`;
    document.getElementById('chatSendBtn').disabled = false;
  }

  function selectOffice(officeId) {
    activeOfficeId = parseInt(officeId, 10);
    lastRenderedCount = -1;
    const office = officesCache.find(o => parseInt(o.id, 10) === activeOfficeId);
    if (office) updateHeader(office);
    renderOfficeList();
    loadMessages(true);
  }

  async function loadMessages(forceScroll = false) {
    if (!activeOfficeId) return;
    try {
      const res = await fetch(`../api/chat.php?action=messages&office_id=${activeOfficeId}`);
      const data = await res.json();
      if (data.status !== 'success') return;

      const msgs = data.messages || [];
      const box = document.getElementById('chatMessages');
      const shouldScroll = forceScroll || msgs.length !== lastRenderedCount;

      if (msgs.length === 0) {
        box.innerHTML = `
          <div class="h-full flex flex-col items-center justify-center text-center text-slate-400 px-6">
            <i class="fa-regular fa-comment-dots text-3xl mb-2 text-slate-300"></i>
            <p class="text-xs font-semibold text-slate-600">No messages with this office yet.</p>
            <p class="text-[11px] mt-1">Type your question below — office staff will reply here.</p>
          </div>
        `;
      } else {
        box.innerHTML = msgs.map(m => {
          const isMe = m.sender_role === 'student';
          return `
            <div class="flex ${isMe ? 'justify-end' : 'justify-start'}">
              <div class="max-w-[78%] rounded-2xl px-4 py-2.5 shadow-sm ${isMe ? 'bg-ctu-blue text-white rounded-br-sm' : 'bg-white text-slate-800 border border-slate-200 rounded-bl-sm'}">
                <div class="flex items-center justify-between space-x-3 mb-1">
                  <span class="text-[10px] font-bold ${isMe ? 'text-amber-300' : 'text-ctu-blue'}">
                    ${isMe ? 'You' : escapeHtml(m.sender_name)}
                  </span>
                  <span class="text-[10px] ${isMe ? 'text-white/60' : 'text-slate-400'}">${formatTime(m.created_at)}</span>
                </div>
                <p class="text-xs leading-relaxed whitespace-pre-wrap break-words">${escapeHtml(m.message)}</p>
              </div>
            </div>
          `;
        }).join('');
      }

      if (shouldScroll) {
        box.scrollTop = box.scrollHeight;
        lastRenderedCount = msgs.length;
      }
    } catch (e) {}
  }

  async function sendChatMessage(e) {
    e.preventDefault();
    const input = document.getElementById('chatInput');
    const text = input.value.trim();
    if (!text || !activeOfficeId) return;

    input.value = '';
    try {
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
      await fetch('../api/chat.php?action=send', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ office_id: activeOfficeId, message: text })
      });
      await loadMessages(true);
      await loadOffices();
    } catch (err) {}
  }

  (async function init() {
    await loadOffices();
    await loadMessages(true);
    setInterval(() => {
      loadOffices();
      loadMessages(false);
    }, 3000);
  })();
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
