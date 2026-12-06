<?php
// admin/chat.php - Staff & Admin Student Inquiry Chat Desk
require_once __DIR__ . '/../config/helpers.php';
require_login(['admin', 'staff']);

$user     = current_user();
$isAdmin  = $user['role'] === 'admin';
$offices  = $pdo->query("SELECT id, office_code, office_name FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Student Inquiries Chat';
require_once __DIR__ . '/layout_header.php';
?>

<div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
  <div>
    <h1 class="text-xl font-bold text-slate-800">Student Inquiries Chat</h1>
    <p class="text-xs text-slate-500">
      <?= $isAdmin ? 'Monitor and reply to student concerns across all campus offices' : 'Reply to student questions for ' . htmlspecialchars($assignedOfficeName) ?>
    </p>
  </div>

  <?php if ($isAdmin): ?>
    <div class="flex items-center space-x-2">
      <label class="text-xs font-bold text-slate-600">Filter Office:</label>
      <select id="adminOfficeFilter" onchange="loadConversations()"
        class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-ctu-blue">
        <option value="0">All Offices</option>
        <?php foreach ($offices as $off): ?>
          <option value="<?= $off['id'] ?>"><?= htmlspecialchars($off['office_code'] . ' — ' . $off['office_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden grid grid-cols-1 lg:grid-cols-12" style="height: calc(100vh - 230px); min-height: 500px;">

  <!-- Left: Student Conversations -->
  <div class="lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-200 flex flex-col bg-slate-50/60 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 bg-white flex items-center justify-between">
      <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Student Threads</h2>
      <span id="threadCount" class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">0</span>
    </div>
    <div id="convList" class="flex-1 overflow-y-auto divide-y divide-slate-100">
      <div class="p-6 text-center text-xs text-slate-400">Loading conversations...</div>
    </div>
  </div>

  <!-- Right: Chat Thread -->
  <div class="lg:col-span-8 flex flex-col overflow-hidden bg-white">
    <div id="chatHeader" class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between bg-white">
      <div class="flex items-center space-x-3">
        <div id="chatAvatar" class="w-9 h-9 rounded-full bg-slate-800 text-amber-400 font-bold text-xs flex items-center justify-center">
          <i class="fa-solid fa-user-graduate"></i>
        </div>
        <div>
          <h3 id="chatStudentName" class="text-sm font-bold text-slate-800">Select a Student</h3>
          <p id="chatStudentMeta" class="text-[11px] text-slate-400">Choose a conversation on the left to reply</p>
        </div>
      </div>
      <span id="chatOfficeTag" class="hidden px-2.5 py-1 rounded-md bg-amber-50 text-amber-900 border border-amber-200 text-[11px] font-bold"></span>
    </div>

    <div id="chatMessages" class="flex-1 overflow-y-auto p-5 space-y-3 bg-slate-50">
      <div class="h-full flex flex-col items-center justify-center text-center text-slate-400 px-6">
        <i class="fa-solid fa-inbox text-4xl mb-3 text-slate-300"></i>
        <p class="text-sm font-semibold text-slate-600">No conversation selected</p>
        <p class="text-xs mt-1">Student messages for your office will appear on the left.</p>
      </div>
    </div>

    <form id="chatForm" onsubmit="sendStaffReply(event)" class="p-3.5 border-t border-slate-200 bg-white flex items-center space-x-2.5">
      <input type="text" id="chatInput" disabled autocomplete="off"
        placeholder="Select a student conversation to reply..."
        class="flex-1 px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-ctu-blue/30 focus:border-ctu-blue transition disabled:opacity-60">
      <button type="submit" id="chatSendBtn" disabled
        class="px-5 py-2.5 bg-ctu-blue hover:bg-ctu-dark text-white text-xs font-bold rounded-xl transition flex items-center space-x-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
        <span>Reply</span>
        <i class="fa-solid fa-paper-plane"></i>
      </button>
    </form>
  </div>
</div>

<script>
  const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
  let activeStudentId = 0;
  let activeOfficeId  = 0;
  let convCache = [];
  let lastCount = -1;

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

  async function loadConversations() {
    try {
      const filterEl = document.getElementById('adminOfficeFilter');
      const officeParam = filterEl ? `&office_id=${filterEl.value}` : '';
      const res = await fetch(`../api/chat.php?action=conversations${officeParam}`);
      const data = await res.json();
      if (data.status !== 'success') return;

      convCache = data.conversations || [];
      document.getElementById('threadCount').textContent = convCache.length;
      renderConversations();
    } catch (e) {}
  }

  function renderConversations() {
    const el = document.getElementById('convList');
    if (convCache.length === 0) {
      el.innerHTML = `<div class="p-8 text-center text-xs text-slate-400">No student inquiries yet.</div>`;
      return;
    }

    el.innerHTML = convCache.map(c => {
      const sid = parseInt(c.student_id, 10);
      const oid = parseInt(c.office_id, 10);
      const isActive = sid === activeStudentId && oid === activeOfficeId;
      const unread = parseInt(c.unread_count || 0, 10);
      return `
        <button type="button" onclick="selectThread(${sid}, ${oid})"
          class="w-full text-left px-4 py-3.5 flex items-start justify-between transition ${isActive ? 'bg-amber-50 border-l-4 border-amber-500' : 'hover:bg-white'}">
          <div class="min-w-0 pr-2">
            <div class="flex items-center space-x-1.5">
              <span class="text-xs font-bold text-slate-800 truncate">${escapeHtml(c.student_name)}</span>
              ${isAdmin ? `<span class="px-1.5 py-0.5 rounded bg-slate-800 text-amber-300 text-[9px] font-bold">${escapeHtml(c.office_code)}</span>` : ''}
            </div>
            <p class="text-[10px] text-slate-400 font-mono">${escapeHtml(c.student_id_number)} • ${escapeHtml(c.course || 'Student')}</p>
            <p class="text-[11px] text-slate-600 truncate mt-1">${escapeHtml(c.last_message || '')}</p>
          </div>
          ${unread > 0 ? `<span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-bold">${unread}</span>` : ''}
        </button>
      `;
    }).join('');
  }

  function selectThread(studentId, officeId) {
    activeStudentId = parseInt(studentId, 10);
    activeOfficeId  = parseInt(officeId, 10);
    lastCount = -1;

    const c = convCache.find(x => parseInt(x.student_id, 10) === activeStudentId && parseInt(x.office_id, 10) === activeOfficeId);
    if (c) {
      document.getElementById('chatAvatar').textContent = (c.student_name || 'ST').substring(0, 2).toUpperCase();
      document.getElementById('chatStudentName').textContent = c.student_name;
      document.getElementById('chatStudentMeta').textContent = `${c.student_id_number} • ${c.course || 'Student'} ${c.year_level || ''}`;
      const tag = document.getElementById('chatOfficeTag');
      tag.textContent = `${c.office_code} — ${c.office_name}`;
      tag.classList.remove('hidden');
      document.getElementById('chatInput').disabled = false;
      document.getElementById('chatInput').placeholder = `Reply to ${c.student_name}...`;
      document.getElementById('chatSendBtn').disabled = false;
    }

    renderConversations();
    loadMessages(true);
  }

  async function loadMessages(forceScroll = false) {
    if (!activeStudentId || !activeOfficeId) return;
    try {
      const res = await fetch(`../api/chat.php?action=messages&student_id=${activeStudentId}&office_id=${activeOfficeId}`);
      const data = await res.json();
      if (data.status !== 'success') return;

      const msgs = data.messages || [];
      const box = document.getElementById('chatMessages');
      const shouldScroll = forceScroll || msgs.length !== lastCount;

      box.innerHTML = msgs.map(m => {
        const isStaff = m.sender_role !== 'student';
        return `
          <div class="flex ${isStaff ? 'justify-end' : 'justify-start'}">
            <div class="max-w-[78%] rounded-2xl px-4 py-2.5 shadow-sm ${isStaff ? 'bg-slate-900 text-white rounded-br-sm' : 'bg-white text-slate-800 border border-slate-200 rounded-bl-sm'}">
              <div class="flex items-center justify-between space-x-3 mb-1">
                <span class="text-[10px] font-bold ${isStaff ? 'text-amber-300' : 'text-ctu-blue'}">
                  ${isStaff ? escapeHtml(m.sender_name) : escapeHtml(m.sender_name) + ' (Student)'}
                </span>
                <span class="text-[10px] ${isStaff ? 'text-white/60' : 'text-slate-400'}">${formatTime(m.created_at)}</span>
              </div>
              <p class="text-xs leading-relaxed whitespace-pre-wrap break-words">${escapeHtml(m.message)}</p>
            </div>
          </div>
        `;
      }).join('');

      if (shouldScroll) {
        box.scrollTop = box.scrollHeight;
        lastCount = msgs.length;
      }
    } catch (e) {}
  }

  async function sendStaffReply(e) {
    e.preventDefault();
    const input = document.getElementById('chatInput');
    const text = input.value.trim();
    if (!text || !activeStudentId || !activeOfficeId) return;

    input.value = '';
    try {
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
      await fetch('../api/chat.php?action=send', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({
          student_id: activeStudentId,
          office_id: activeOfficeId,
          message: text
        })
      });
      await loadMessages(true);
      await loadConversations();
    } catch (err) {}
  }

  (async function init() {
    await loadConversations();
    setInterval(() => {
      loadConversations();
      loadMessages(false);
    }, 3000);
  })();
</script>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
