<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = 'JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip';
$active = 'users';
$user = isset($_SESSION['full_name']) ? (string)$_SESSION['full_name'] : (isset($_SESSION['username']) ? (string)$_SESSION['username'] : '');
$role = isset($role) ? (string)$role : '';
$is_superadmin = $role === 'superadmin';
$users = isset($users) ? (array)$users : [];
$folders = isset($folders) ? (array)$folders : [];
$permissions = isset($permissions) ? (array)$permissions : [];
$error = isset($error) ? (string)$error : '';
$success = isset($success) ? (string)$success : '';
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';

$totalUsers = count($users);
$activeUsers = 0;
$inactiveUsers = 0;
$timUsers = 0;
foreach ($users as $u) {
    if ((int)($u['is_active'] ?? 0) === 1) { $activeUsers++; } else { $inactiveUsers++; }
    if (($u['role'] ?? '') === 'tim') { $timUsers++; }
}

ob_start();
?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="alert" style="background:#dcfce7;color:#166534;border:1px solid #86efac;"><?= e($success) ?></div>
<?php endif; ?>

<div class="kpi-strip">
  <div class="kpi-card">
    <div style="font-size:.8rem;color:var(--muted);font-weight:600;">Total Akun</div>
    <div style="font-size:1.6rem;font-weight:700;margin-top:4px;"><?= e((string)$totalUsers) ?></div>
  </div>
  <div class="kpi-card">
    <div style="font-size:.8rem;color:var(--muted);font-weight:600;">Aktif</div>
    <div style="font-size:1.6rem;font-weight:700;margin-top:4px;color:#166534;"><?= e((string)$activeUsers) ?></div>
  </div>
  <div class="kpi-card">
    <div style="font-size:.8rem;color:var(--muted);font-weight:600;">Nonaktif</div>
    <div style="font-size:1.6rem;font-weight:700;margin-top:4px;color:#991b1b;"><?= e((string)$inactiveUsers) ?></div>
  </div>
  <div class="kpi-card">
    <div style="font-size:.8rem;color:var(--muted);font-weight:600;">Akun Tim Kerja</div>
    <div style="font-size:1.6rem;font-weight:700;margin-top:4px;color:var(--primary);"><?= e((string)$timUsers) ?></div>
  </div>
</div>

<div class="tabs">
  <button type="button" class="tab active" data-tab="tab-list" onclick="switchJembarTab('tab-list', this)">Daftar Akun</button>
  <button type="button" class="tab" data-tab="tab-create" onclick="switchJembarTab('tab-create', this)">Buat Akun Baru</button>
  <button type="button" class="tab" data-tab="tab-perms" onclick="switchJembarTab('tab-perms', this)">Hak Akses Folder Tim</button>
</div>

<section id="tab-list" class="jembar-tab-panel">
  <div class="toolbar">
    <input type="text" id="userSearch" placeholder="Cari username atau nama lengkap..." oninput="filterUsersTable()" aria-label="Cari username atau nama lengkap" style="flex:1;min-width:200px;">
    <select id="roleFilter" onchange="filterUsersTable()" aria-label="Filter role">
      <option value="">Semua Role</option>
      <option value="superadmin">superadmin</option>
      <option value="admin">admin</option>
      <option value="tim">tim</option>
      <option value="viewer">viewer</option>
    </select>
    <select id="statusFilter" onchange="filterUsersTable()" aria-label="Filter status">
      <option value="">Semua Status</option>
      <option value="1">Aktif</option>
      <option value="0">Nonaktif</option>
    </select>
    <label class="toggle-check"><input type="checkbox" id="hideInactive" onchange="filterUsersTable()"> Sembunyikan Nonaktif</label>
  </div>

  <div class="table-wrap">
    <table id="usersTable">
      <thead>
        <tr>
          <th style="white-space:nowrap;">Username</th>
          <th style="white-space:nowrap;">Nama Lengkap</th>
          <th style="white-space:nowrap;">Role</th>
          <th style="white-space:nowrap;">Status</th>
          <th style="white-space:nowrap;">Login Terakhir</th>
          <th style="white-space:nowrap;">Dibuat</th>
          <th style="white-space:nowrap;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <?php
            $uRole = (string)($u['role'] ?? 'tim');
            $uActive = (int)($u['is_active'] ?? 0);
            $canManage = $is_superadmin ? in_array($uRole, ['admin', 'tim', 'viewer'], true) : in_array($uRole, ['tim', 'viewer'], true);
            $fullName = trim((string)($u['full_name'] ?? ''));
            if ($fullName === '') { $fullName = trim((string)($u['username'] ?? '')); }
            $initials = '';
            if ($fullName !== '') {
                $parts = array_values(array_filter(preg_split('/\s+/', $fullName), function ($w) { return $w !== ''; }));
                if (count($parts) >= 2 && isset($parts[0][0]) && isset($parts[1][0])) {
                    $initials = strtoupper($parts[0][0] . $parts[1][0]);
                } elseif (isset($fullName[1])) {
                    $initials = strtoupper(substr($fullName, 0, 2));
                } elseif (isset($fullName[0])) {
                    $initials = strtoupper($fullName[0]);
                }
            }
            if ($initials === '') { $initials = 'U'; }
            ?>
            <tr data-search="<?= e(strtolower((string)($u['username'] ?? '') . ' ' . (string)($u['full_name'] ?? ''))) ?>"
                data-role="<?= e($uRole) ?>"
                data-status="<?= e((string)$uActive) ?>">
              <td style="font-weight:600;white-space:nowrap;"><?= e((string)($u['username'] ?? '')) ?></td>
              <td><div style="display:flex;align-items:center;gap:8px;"><span class="avatar-initials"><?= e($initials) ?></span><span><?= e((string)($u['full_name'] ?? '')) ?></span></div></td>
              <td style="white-space:nowrap;"><span class="badge badge-<?= e($uRole) ?>"><?= e($uRole) ?></span></td>
              <td style="white-space:nowrap;"><span class="status-dot <?= $uActive === 1 ? 'active' : 'inactive' ?>" style="margin-right:6px;"></span><span class="badge <?= $uActive === 1 ? 'badge-active' : 'badge-inactive' ?>"><?= $uActive === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td style="font-size:.82rem;color:var(--muted);white-space:nowrap;"><?= e(!empty($u['last_login_at']) ? date('d M Y H:i', strtotime((string)$u['last_login_at'])) : '-') ?></td>
              <td style="font-size:.82rem;color:var(--muted);white-space:nowrap;"><?= e(!empty($u['created_at']) ? date('d M Y H:i', strtotime((string)$u['created_at'])) : '-') ?></td>
            <td>
              <?php $isSelf = (int)($u['id'] ?? 0) === (int)($_SESSION['user_id'] ?? 0); ?>
              <div style="display:flex;gap:4px;flex-wrap:wrap;align-items:center;">
              <?php if ($canManage): ?>
                <button type="button" class="btn" style="background:#f1f5f9;color:#0f172a;border:1px solid var(--border);padding:4px 8px;font-size:.78rem;white-space:nowrap;"
                  data-id="<?= (int)($u['id'] ?? 0) ?>"
                  data-username="<?= e((string)($u['username'] ?? '')) ?>"
                  data-fullname="<?= e((string)($u['full_name'] ?? '')) ?>"
                  data-role="<?= e($uRole) ?>"
                  data-active="<?= $uActive ?>"
                  onclick="openEditModal(this)">Edit</button>
                <button type="button" class="btn" style="background:#fdeff0;color:#991b1b;border:1px solid #fecaca;padding:4px 8px;font-size:.78rem;white-space:nowrap;"
                  data-id="<?= (int)($u['id'] ?? 0) ?>"
                  data-username="<?= e((string)($u['username'] ?? '')) ?>"
                  onclick="openPasswordModal(this)">Ubah Password</button>
                <?php if ($uRole === 'tim'): ?>
                  <button type="button" class="btn" style="background:#eff6ff;color:#1d4ed8;padding:4px 8px;font-size:.78rem;white-space:nowrap;" onclick="switchJembarTab('tab-perms', document.querySelector('[data-tab=tab-perms]'))">Atur Izin</button>
                <?php endif; ?>
                <?php if ($is_superadmin && !$isSelf): ?>
                  <form action="/users/delete" method="post" style="display:inline;margin:0;" onsubmit="return confirm('Hapus akun ini secara permanen? Tindakan ini tidak dapat dibatalkan.');">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                    <input type="hidden" name="user_id" value="<?= e((string)($u['id'] ?? '')) ?>">
                    <button type="submit" class="btn" style="background:#dc2626;color:#fff;padding:4px 8px;font-size:.78rem;white-space:nowrap;">Hapus</button>
                  </form>
                <?php endif; ?>
              <?php elseif ($is_superadmin && $isSelf): ?>
                <button type="button" class="btn" style="background:#fdeff0;color:#991b1b;border:1px solid #fecaca;padding:4px 8px;font-size:.78rem;white-space:nowrap;"
                  data-id="<?= (int)($u['id'] ?? 0) ?>"
                  data-username="<?= e((string)($u['username'] ?? '')) ?>"
                  onclick="openPasswordModal(this)">Ubah Password</button>
              <?php else: ?>
                <span style="font-size:.8rem;color:var(--muted);white-space:nowrap;">Terkunci</span>
              <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Ubah Password -->
<div id="passwordModal" class="modal-backdrop">
  <div class="modal">
    <h3 style="margin:0 0 12px 0;font-size:1rem;">Ubah Password</h3>
    <form action="/users/password" method="post" style="margin:0;">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <input type="hidden" name="user_id" id="modalUserId" value="">
      <div class="form-group">
        <label id="modalTargetLabel" style="display:block;margin-bottom:6px;font-size:.85rem;font-weight:600;">Nama/username target</label>
        <input type="password" name="new_password" minlength="10" required placeholder="Masukkan password baru (min. 10 karakter)">
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
        <button type="button" class="btn" style="background:var(--border);color:var(--text);width:auto;" onclick="closePasswordModal()">Batal</button>
      </div>
    </form>
  </div>
</div>

<section id="tab-create" class="jembar-tab-panel" style="display:none;">
  <div class="bento-card" style="max-width:720px;">
    <h2 style="font-size:1.05rem;font-weight:700;margin-bottom:14px;">Buat Akun Baru</h2>
    <form action="/users/create" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required>
      </div>
      <div class="form-group">
        <label for="full_name">Nama Lengkap</label>
        <input type="text" id="full_name" name="full_name" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required minlength="10" placeholder="Min. 10 karakter">
      </div>
      <div class="form-group">
        <label for="role">Role</label>
        <select id="role" name="role" onchange="toggleCreateFolderPerms()">
          <option value="tim">tim</option>
          <option value="viewer">viewer</option>
          <?php if ($is_superadmin): ?>
            <option value="admin">admin</option>
          <?php endif; ?>
        </select>
      </div>
      <fieldset id="createFolderPermsFieldset" style="border:1px solid var(--border);border-radius:var(--radius);padding:12px;margin-bottom:14px;">
        <legend style="font-size:.85rem;font-weight:600;padding:0 6px;">Hak Akses Folder Awal (khusus role tim)</legend>
        <?php foreach ($folders as $f): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--border);gap:10px;flex-wrap:wrap;">
            <strong style="font-size:.88rem;"><?= e((string)($f['display_name'] ?? $f['slug'] ?? '')) ?></strong>
            <div style="display:flex;gap:12px;font-size:.85rem;">
              <label><input type="checkbox" name="folder_permissions[<?= e((string)$f['id']) ?>][can_read]" value="1"> Baca</label>
              <label><input type="checkbox" name="folder_permissions[<?= e((string)$f['id']) ?>][can_write]" value="1"> Tulis</label>
              <label><input type="checkbox" name="folder_permissions[<?= e((string)$f['id']) ?>][can_delete]" value="1"> Hapus</label>
            </div>
          </div>
        <?php endforeach; ?>
      </fieldset>
      <button type="submit" class="btn btn-primary">Simpan Akun Baru</button>
    </form>
  </div>
</section>

<section id="tab-perms" class="jembar-tab-panel" style="display:none;">
  <div class="bento-card">
    <h2 style="font-size:1.05rem;font-weight:700;margin-bottom:14px;">Matriks Hak Akses Folder (Pengguna Tim)</h2>
    <form action="/users/permissions" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <div class="bento-grid" style="margin-bottom:16px;">
        <?php foreach ($users as $u): ?>
          <?php if (($u['role'] ?? '') !== 'tim') continue; ?>
          <?php $uid = (int)$u['id']; ?>
          <div class="bento-card" style="background:#f8fafc;">
            <div style="display:flex;flex-direction:column;align-items:flex-start;gap:4px;min-height:76px;"><div style="font-weight:700;"><?= e((string)($u['full_name'] ?? $u['username'])) ?> <span class="badge badge-tim"><?= e((string)$u['username']) ?></span></div></div>
            <input type="hidden" name="permissions[<?= e((string)$uid) ?>][user_id]" value="<?= e((string)$uid) ?>">
            <?php foreach ($folders as $f): ?>
              <?php
                $fid = (int)$f['id'];
                $p = $permissions[$uid][$fid] ?? [];
                $cRead = !empty($p['can_read']);
                $cWrite = !empty($p['can_write']);
                $cDelete = !empty($p['can_delete']);
              ?>
              <div style="padding:6px 0;border-bottom:1px solid var(--border);font-size:.82rem;">
                <div style="font-weight:600;margin-bottom:3px;"><?= e((string)($f['display_name'] ?? $f['slug'])) ?></div>
                <div style="display:flex;gap:10px;">
                  <label><input type="checkbox" name="permissions[<?= e((string)$uid) ?>][folder_permissions][<?= e((string)$fid) ?>][can_read]" value="1" <?= $cRead ? 'checked' : '' ?>> Baca</label>
                  <label><input type="checkbox" name="permissions[<?= e((string)$uid) ?>][folder_permissions][<?= e((string)$fid) ?>][can_write]" value="1" <?= $cWrite ? 'checked' : '' ?>> Tulis</label>
                  <label><input type="checkbox" name="permissions[<?= e((string)$uid) ?>][folder_permissions][<?= e((string)$fid) ?>][can_delete]" value="1" <?= $cDelete ? 'checked' : '' ?>> Hapus</label>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="position:sticky;bottom:12px;background:var(--surface);padding:12px 16px;border:1px solid var(--border);border-radius:var(--radius);box-shadow:var(--shadow);z-index:10;"><button type="submit" class="btn btn-primary">Simpan Perubahan Izin</button></div>
    </form>
  </div>
</section>

<!-- Modal Edit Akun -->
<div id="editModal" class="modal-backdrop" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);align-items:center;justify-content:center;z-index:60;">
  <div class="modal bento-card" style="width:100%;max-width:420px;margin:16px;">
    <h3 style="font-size:1rem;font-weight:700;margin-bottom:6px;">Edit Data Akun</h3>
    <p id="editTargetLabel" style="font-size:.85rem;color:var(--muted);margin-bottom:12px;"></p>
    <form action="/users/update" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <input type="hidden" name="user_id" id="editUserId" value="">
      <div class="form-group">
        <label for="editFullName">Nama Lengkap</label>
        <input type="text" id="editFullName" name="full_name" required>
      </div>
      <div class="form-group">
        <label for="editRole">Role</label>
        <select id="editRole" name="role">
          <option value="tim">tim</option>
          <option value="viewer">viewer</option>
          <?php if ($is_superadmin): ?>
            <option value="admin">admin</option>
          <?php endif; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="editIsActive">Status</label>
        <select id="editIsActive" name="is_active">
          <option value="1">Aktif</option>
          <option value="0">Nonaktif</option>
        </select>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" style="background:#f1f5f9;color:#334155;" onclick="closeEditModal()">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
function switchJembarTab(panelId, btn) {
  document.querySelectorAll('.jembar-tab-panel').forEach(function (el) { el.style.display = 'none'; });
  document.querySelectorAll('.tabs .tab').forEach(function (el) { el.classList.remove('active'); });
  var target = document.getElementById(panelId);
  if (target) target.style.display = 'block';
  if (btn) btn.classList.add('active');
}
function filterUsersTable() {
  var q = (document.getElementById('userSearch').value || '').toLowerCase();
  var role = document.getElementById('roleFilter').value;
  var status = document.getElementById('statusFilter').value;
  var hideInactive = document.getElementById('hideInactive').checked;
  document.querySelectorAll('#usersTable tbody tr').forEach(function (tr) {
    var matchQ = !q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1;
    var matchR = !role || tr.getAttribute('data-role') === role;
    var matchS = (status === '' || tr.getAttribute('data-status') === status) && (!hideInactive || tr.getAttribute('data-status') === '1');
    tr.style.display = (matchQ && matchR && matchS) ? '' : 'none';
  });
}
function openPasswordModal(btn) {
  document.getElementById('modalUserId').value = btn.getAttribute('data-id') || '';
  document.getElementById('modalTargetLabel').textContent = 'Ubah password untuk ' + (btn.getAttribute('data-username') || '');
  document.getElementById('passwordModal').style.display = 'flex';
}
function closePasswordModal() {
  document.getElementById('passwordModal').style.display = 'none';
}
document.getElementById('passwordModal').addEventListener('click', function (e) {
  if (e.target === this) closePasswordModal();
});
function openEditModal(btn) {
  document.getElementById('editUserId').value = btn.getAttribute('data-id') || '';
  document.getElementById('editTargetLabel').textContent = 'Edit akun: ' + (btn.getAttribute('data-username') || '');
  document.getElementById('editFullName').value = btn.getAttribute('data-fullname') || '';
  document.getElementById('editRole').value = btn.getAttribute('data-role') || 'tim';
  document.getElementById('editIsActive').value = btn.getAttribute('data-active') || '1';
  document.getElementById('editModal').style.display = 'flex';
}
function closeEditModal() {
  document.getElementById('editModal').style.display = 'none';
}
var editModalEl = document.getElementById('editModal');
if (editModalEl) {
  editModalEl.addEventListener('click', function (e) {
    if (e.target === editModalEl) closeEditModal();
  });
}
function toggleCreateFolderPerms() {
  var roleSel = document.getElementById('role');
  var fs = document.getElementById('createFolderPermsFieldset');
  if (roleSel && fs) {
    fs.style.display = roleSel.value === 'tim' ? '' : 'none';
  }
}
toggleCreateFolderPerms();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
