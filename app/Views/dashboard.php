<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$active = 'dashboard';
$user = isset($full_name) ? (string)$full_name : '';
$role = isset($role) ? (string)$role : '';
$folders = isset($folders) ? (array)$folders : [];
$files = isset($files) ? (array)$files : [];
$subfolders = isset($subfolders) ? (array)$subfolders : [];
$can_write = isset($can_write) && $can_write === true;
$can_delete = isset($can_delete) && $can_delete === true;
$current_folder_id = isset($current_folder_id) ? (string)$current_folder_id : '';
$current_path = isset($current_path) ? (string)$current_path : '';
$recent_logs = isset($recent_logs) ? (array)$recent_logs : [];
$folder_tree = isset($folder_tree) ? (array)$folder_tree : (isset($folderTree) ? (array)$folderTree : []);
$error = isset($error) ? (string)$error : '';
$success = isset($success) ? (string)$success : '';
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';
$is_adminish = in_array($role, ['superadmin', 'admin'], true);
$activeFolderName = '';
foreach ($folders as $f) {
    if ((string)($f['id'] ?? '') === $current_folder_id) {
        $activeFolderName = (string)($f['display_name'] ?? $f['physical_name'] ?? '');
        break;
    }
}
if ($activeFolderName === '' && $current_folder_id !== '') {
    $activeFolderName = '#' . $current_folder_id;
}
$title = 'JEMBAR / Dashboard' . ($current_folder_id !== '' ? ' / ' . $activeFolderName : '');

function formatDriveSize($v) {
    if ($v === '' || $v === null || $v === '-') {
        return '-';
    }
    $b = (float)$v;
    if ($b < 1024) {
        return number_format($b, 0, ',', '.') . ' B';
    }
    if ($b < 1048576) {
        return number_format($b / 1024, 1, ',', '.') . ' KB';
    }
    return number_format($b / 1048576, 1, ',', '.') . ' MB';
}

function formatDriveTime($item) {
    $raw = $item['mtime'] ?? $item['modified'] ?? '-';
    if ($raw === '' || $raw === '-') {
        return '-';
    }
    if (is_numeric($raw)) {
        return date('d M Y H:i', (int)$raw);
    }
    return (string)$raw;
}

function renderDriveSubTree(array $nodes, string $folderId, string $currentPath): void {
    if (empty($nodes)) { return; }
    echo '<ul>';
    foreach ($nodes as $node) {
        $nName = (string)($node['name'] ?? '');
        $nPath = (string)($node['path'] ?? '');
        $nType = (string)($node['type'] ?? 'dir');
        $children = (!empty($node['children']) && is_array($node['children'])) ? $node['children'] : [];
        $hasChildren = !empty($children);
        $isActive = ($nType === 'dir' && $nPath !== '' && $nPath === $currentPath);
        $icon = $nType === 'dir' ? ($isActive ? '📂' : '📁') : '📄';
        $cls = 'tree-item' . ($isActive ? ' active' : '');
        $href = $nType === 'dir'
            ? ('/folder/' . e($folderId) . '?path=' . e(rawurlencode($nPath)))
            : ('/download?folder_id=' . e($folderId) . '&path=' . e(rawurlencode($nPath)));
        echo '<li class="' . ($nType === 'file' ? 'tree-file-node' : 'tree-dir-node') . '" data-tree-key="' . e($folderId . ':' . $nPath) . '"><div class="win-tree-row">';
        if ($hasChildren) {
            echo '<button type="button" class="tree-toggle" onclick="toggleWinTree(this)" aria-label="Toggle">-</button>';
        } else {
            echo '<span class="tree-spacer"></span>';
        }
        echo '<a href="' . $href . '" class="' . e($cls) . '" title="' . e($nName) . '"><span class="icon" aria-hidden="true">' . $icon . '</span>' . e($nName) . '</a></div>';
        if ($hasChildren) {
            renderDriveSubTree($children, $folderId, $currentPath);
        }
        echo '</li>';
    }
    echo '</ul>';
}

function renderDriveRootTree(array $folders, string $activeId, string $currentPath, array $folderTree): void {
    foreach ($folders as $folder) {
        $id = (string)($folder['id'] ?? '');
        $name = (string)($folder['display_name'] ?? $folder['name'] ?? $folder['physical_name'] ?? '');
        $isRootOpen = ($id === $activeId);
        $isHighlight = ($isRootOpen && $currentPath === '');
        $hasChildren = ($isRootOpen && !empty($folderTree));
        $icon = $isRootOpen ? '📂' : '📁';
        $cls = 'tree-item' . ($isHighlight ? ' active' : '');
        echo '<li class="tree-dir-node" data-tree-key="' . e($id . ':') . '"><div class="win-tree-row">';
        if ($hasChildren) {
            echo '<button type="button" class="tree-toggle" onclick="toggleWinTree(this)" aria-label="Toggle">-</button>';
        } else {
            echo '<span class="tree-spacer"></span>';
        }
        echo '<a href="/folder/' . e($id) . '" class="' . e($cls) . '" title="' . e($name) . '"><span class="icon" aria-hidden="true">' . $icon . '</span>' . e($name) . '</a></div>';
        if ($hasChildren) {
            renderDriveSubTree($folderTree, $id, $currentPath);
        }
        echo '</li>';
    }
}

ob_start();
?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="alert" style="background:#dcfce7;color:#166534;border:1px solid #86efac;"><?= e($success) ?></div>
<?php endif; ?>

<nav class="breadcrumb" style="margin:0 0 14px 0;flex-wrap:wrap;" aria-label="breadcrumb">
  <span style="white-space:nowrap;font-weight:600;">JEMBAR</span>
  <span style="opacity:.5;">/</span>
  <?php if ($current_folder_id === ''): ?>
    <span class="crumb-current" style="white-space:nowrap;">Dashboard</span>
  <?php else: ?>
    <a href="/dashboard" style="white-space:nowrap;">Dashboard</a>
    <span style="opacity:.5;">/</span>
    <span class="crumb-current" style="white-space:nowrap;" title="Isi Folder"><?= e($activeFolderName) ?></span>
    <?php if ($current_path !== ''): ?>
      <span style="opacity:.5;">/</span>
      <span class="crumb-current" style="white-space:nowrap;"><?= e($current_path) ?></span>
    <?php endif; ?>
  <?php endif; ?>
</nav>

<?php if ($current_folder_id === ''): ?>
  <section style="margin-bottom:24px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h2 style="font-size:1.05rem;font-weight:700;">Direktori Tim Kerja &amp; Arsip</h2>
      <span class="badge badge-active"><?= e((string)count($folders)) ?> Folder Tersedia</span>
    </div>
    <?php if (empty($folders)): ?>
      <div class="bento-card"><p style="color:var(--muted);">Belum ada folder yang dapat diakses untuk akun Anda.</p></div>
    <?php else: ?>
      <div class="bento-grid">
        <?php foreach ($folders as $folder): ?>
          <?php $isCurrent = (string)($folder['id'] ?? '') === $current_folder_id; ?>
          <a href="/folder/<?= e((string)$folder['id']) ?>" class="bento-card" style="text-decoration:none;color:inherit;border-color:<?= $isCurrent ? 'var(--primary)' : 'var(--border)' ?>;background:<?= $isCurrent ? '#eff6ff' : 'var(--surface)' ?>;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
              <span style="font-size:1.4rem;">📁</span>
              <span class="badge <?= $isCurrent ? 'badge-admin' : 'badge-tim' ?>"><?= e((string)($folder['physical_name'] ?? '')) ?></span>
            </div>
            <div style="margin-top:10px;font-weight:600;font-size:.95rem;"><?= e((string)($folder['display_name'] ?? $folder['name'] ?? '')) ?></div>
            <div style="margin-top:4px;font-size:.8rem;color:#475569;"><?= $isCurrent ? 'Sedang dibuka' : 'Klik untuk membuka' ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($is_adminish && !empty($recent_logs)): ?>
    <section>
      <h2 style="font-size:1.05rem;font-weight:700;margin-bottom:12px;">Log Aktivitas Terbaru (15 Terakhir)</h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th style="white-space:nowrap;">Waktu</th>
              <th style="white-space:nowrap;">Pengguna</th>
              <th style="white-space:nowrap;">Aksi</th>
              <th style="white-space:nowrap;">Target</th>
              <th style="white-space:nowrap;">Detail</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recent_logs as $log): ?>
              <?php $act = (string)($log['action'] ?? ''); ?>
              <tr>
                <td style="white-space:nowrap;font-size:.82rem;color:var(--muted);"><?= e((string)($log['created_at'] ?? '')) ?></td>
                <td><?= e((string)($log['username'] ?? '-')) ?></td>
                <td style="white-space:nowrap;"><span class="badge <?= $act === 'denied' ? 'badge-inactive' : 'badge-active' ?>"><?= e($act) ?></span></td>
                <td style="font-size:.85rem;"><?= e((string)($log['target_path'] ?? '-')) ?></td>
                <td style="font-size:.85rem;color:var(--muted);"><?= e((string)($log['detail'] ?? '-')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

<?php else: ?>
  <?php
  $parentHref = '/dashboard';
  if ($current_path !== '') {
      $parts = array_values(array_filter(explode('/', trim($current_path, '/')), function ($p) { return $p !== ''; }));
      array_pop($parts);
      $parentPath = implode('/', $parts);
      $parentHref = $parentPath !== ''
          ? ('/folder/' . e($current_folder_id) . '?path=' . e(rawurlencode($parentPath)))
          : ('/folder/' . e($current_folder_id));
  }
  $crumbSegments = [];
  $crumbSegments[] = ['label' => 'Drive Saya', 'href' => '/dashboard'];
  if ($activeFolderName !== '') {
      $crumbSegments[] = ['label' => $activeFolderName, 'href' => '/folder/' . e($current_folder_id)];
  }
  if ($current_path !== '') {
      $parts = explode('/', trim($current_path, '/'));
      $acc = '';
      foreach ($parts as $seg) {
          if ($seg === '') { continue; }
          $acc = $acc !== '' ? ($acc . '/' . $seg) : $seg;
          $crumbSegments[] = ['label' => $seg, 'href' => '/folder/' . e($current_folder_id) . '?path=' . e(rawurlencode($acc))];
      }
  }
  ?>
  <div class="drive-split">
    <aside class="drive-tree" aria-label="Pohon Folder Tim">
      <div class="drive-tree-head">
        <strong>Struktur Folder</strong>
        <label style="display:inline-flex;align-items:center;gap:4px;cursor:pointer;white-space:nowrap;">
          <input type="checkbox" id="toggleTreeFiles" onchange="toggleShowTreeFiles(this.checked)">
          <span>File</span>
        </label>
      </div>
      <ul id="jembarWinTree" class="win-tree hide-tree-files">
        <?php renderDriveRootTree($folders, $current_folder_id, $current_path, $folder_tree); ?>
      </ul>
    </aside>
    <div class="drive-panel">
      <div class="drive-toolbar">
        <button type="button" class="btn-nav" onclick="history.back()">← Kembali</button>
        <button type="button" class="btn-nav" onclick="history.forward()">Maju →</button>
        <a href="<?= e($parentHref) ?>" class="btn-nav">↑ Naik ke Induk</a>
        <div class="drive-crumbs" style="margin:0 12px;">
          <?php $lastIdx = count($crumbSegments) - 1; ?>
          <?php foreach ($crumbSegments as $i => $seg): ?>
            <?php if ($i > 0): ?><span class="crumb-sep" style="opacity:.5;">›</span><?php endif; ?>
            <?php if ($i === $lastIdx): ?>
              <span class="crumb-current" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px;display:inline-block;vertical-align:middle;"><?= e($seg['label']) ?></span>
            <?php else: ?>
              <a href="<?= e($seg['href']) ?>" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:200px;display:inline-block;vertical-align:middle;"><?= e($seg['label']) ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
        <input type="search" id="driveSearch" placeholder="Cari berkas/folder...">
        <?php if ($can_write): ?>
          <div class="new-menu-wrap">
            <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:.85rem;white-space:nowrap;" onclick="toggleNewDriveMenu(event)">+ Baru ▾</button>
            <div id="newDriveMenu" class="new-menu-dropdown">
              <button type="button" onclick="closeNewDriveMenu();document.getElementById('mkdirModal').style.display='flex'">📁 Folder Baru</button>
              <button type="button" onclick="closeNewDriveMenu();document.getElementById('uploadModal').style.display='flex'">📤 Upload Berkas</button>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="table-wrap">
        <h2 style="font-size:1rem;font-weight:600;margin:0 0 10px 0;padding:0 14px;">Isi Folder: <?= e($activeFolderName !== '' ? $activeFolderName : ('#' . $current_folder_id)) ?><?= $current_path !== '' ? ' / ' . e($current_path) : '' ?></h2>
        <?php $items = array_merge($files, $subfolders); ?>
        <?php if (empty($items)): ?>
          <div style="padding:24px;text-align:center;color:var(--muted);">Folder ini masih kosong.</div>
        <?php else: ?>
          <table id="driveTable">
            <thead>
              <tr>
                <th style="white-space:nowrap;">Nama Berkas / Folder</th>
                <th style="white-space:nowrap;">Tipe</th>
                <th style="white-space:nowrap;">Ukuran</th>
                <th style="white-space:nowrap;">Diubah</th>
                <th style="white-space:nowrap;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <?php
                  $itemName = (string)($item['name'] ?? '');
                  $itemType = (string)($item['type'] ?? 'file');
                  $itemPath = $current_path !== '' ? ($current_path . '/' . $itemName) : $itemName;
                  $ext = strtolower((string)pathinfo($itemName, PATHINFO_EXTENSION));
                  $isDir = $itemType === 'dir';
                ?>
                <tr>
                  <td style="font-weight:500;white-space:nowrap;">
                    <?php if ($isDir): ?>
                      <a href="/folder/<?= e($current_folder_id) ?>?path=<?= e(rawurlencode($itemPath)) ?>" style="color:var(--text);text-decoration:none;">📂 <?= e($itemName) ?></a>
                    <?php else: ?>
                      📄 <?= e($itemName) ?>
                    <?php endif; ?>
                  </td>
                  <td style="white-space:nowrap;">
                    <span class="badge <?= $isDir ? 'badge-admin' : 'badge-tim' ?>">
                      <?= e($isDir ? 'FOLDER' : ($ext !== '' ? strtoupper($ext) : 'FILE')) ?>
                    </span>
                  </td>
                  <td style="white-space:nowrap;"><?= e($isDir ? '-' : formatDriveSize($item['size'] ?? '-')) ?></td>
                  <td style="white-space:nowrap;"><?= e(formatDriveTime($item)) ?></td>
                  <td style="white-space:nowrap;">
                    <?php if ($isDir): ?>
                      <a href="/folder/<?= e($current_folder_id) ?>?path=<?= e(rawurlencode($itemPath)) ?>" class="btn" style="background:#f1f5f9;color:#334155;text-decoration:none;padding:4px 10px;font-size:.8rem;">Buka</a>
                    <?php else: ?>
                      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <a href="/download?folder_id=<?= e($current_folder_id) ?>&amp;path=<?= e(rawurlencode($itemPath)) ?>" class="btn" style="background:#eff6ff;color:#1d4ed8;text-decoration:none;padding:4px 10px;font-size:.8rem;">Unduh</a>
                        <?php if ($can_delete): ?>
                          <form action="/delete" method="post" style="display:inline;" onsubmit="return confirm('Hapus berkas ini secara permanen?');">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                            <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
                            <input type="hidden" name="path" value="<?= e($itemPath) ?>">
                            <button type="submit" class="btn" style="background:#fee2e2;color:#b91c1c;padding:4px 10px;font-size:.8rem;">Hapus</button>
                          </form>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <?php if ($can_write): ?>
        <div id="mkdirModal" class="modal-backdrop">
          <div class="modal">
            <h3 style="margin:0 0 12px 0;font-size:1rem;">Buat Folder Baru</h3>
            <form action="/mkdir" method="post">
              <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
              <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
              <input type="hidden" name="sub_path" value="<?= e($current_path) ?>">
              <div class="form-group">
                <label for="mkdir_folder_name">Nama folder</label>
                <input type="text" id="mkdir_folder_name" name="folder_name" placeholder="Contoh: Rapat-Evaluasi-2026" required>
              </div>
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn" style="background:#f1f5f9;color:#334155;" onclick="document.getElementById('mkdirModal').style.display='none'">Batal</button>
                <button type="submit" class="btn btn-primary">Buat Folder</button>
              </div>
            </form>
          </div>
        </div>
        <div id="uploadModal" class="modal-backdrop">
          <div class="modal">
            <h3 style="margin:0 0 12px 0;font-size:1rem;">Upload Berkas</h3>
            <form action="/upload" method="post" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
              <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
              <input type="hidden" name="sub_path" value="<?= e($current_path) ?>">
              <div class="form-group">
                <label for="upload_file">Pilih berkas</label>
                <input type="file" id="upload_file" name="file" required>
              </div>
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn" style="background:#f1f5f9;color:#334155;" onclick="document.getElementById('uploadModal').style.display='none'">Batal</button>
                <button type="submit" class="btn btn-primary">Upload Berkas</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<script>
function getTreeCollapsedMap() {
  try { return JSON.parse(localStorage.getItem('jembar_tree_collapsed') || '{}') || {}; }
  catch (e) { return {}; }
}
function toggleWinTree(btn) {
  var li = btn.closest('li');
  if (!li) return;
  li.classList.toggle('collapsed');
  var isCol = li.classList.contains('collapsed');
  btn.textContent = isCol ? '+' : '-';
  var key = li.getAttribute('data-tree-key');
  if (key) {
    var map = getTreeCollapsedMap();
    if (isCol) { map[key] = 1; } else { delete map[key]; }
    localStorage.setItem('jembar_tree_collapsed', JSON.stringify(map));
  }
}
function toggleShowTreeFiles(show) {
  var tree = document.getElementById('jembarWinTree');
  if (!tree) return;
  if (show) { tree.classList.remove('hide-tree-files'); } else { tree.classList.add('hide-tree-files'); }
  localStorage.setItem('jembar_tree_show_files', show ? '1' : '0');
}
function toggleNewDriveMenu(ev) {
  ev.stopPropagation();
  var menu = document.getElementById('newDriveMenu');
  if (menu) menu.classList.toggle('open');
}
function closeNewDriveMenu() {
  var menu = document.getElementById('newDriveMenu');
  if (menu) menu.classList.remove('open');
}
document.addEventListener('click', function () { closeNewDriveMenu(); });
(function () {
  var showFiles = localStorage.getItem('jembar_tree_show_files') === '1';
  var cb = document.getElementById('toggleTreeFiles');
  if (cb) { cb.checked = showFiles; toggleShowTreeFiles(showFiles); }
  var map = getTreeCollapsedMap();
  document.querySelectorAll('#jembarWinTree li[data-tree-key]').forEach(function (li) {
    var key = li.getAttribute('data-tree-key');
    if (key && map[key]) {
      li.classList.add('collapsed');
      var btn = li.querySelector(':scope > .win-tree-row > .tree-toggle');
      if (btn) btn.textContent = '+';
    }
  });
})();
document.querySelectorAll('.modal-backdrop').forEach(function (bg) {
  bg.addEventListener('click', function (ev) {
    if (ev.target === bg) { bg.style.display = 'none'; }
  });
});
var driveSearch = document.getElementById('driveSearch');
if (driveSearch) {
  driveSearch.addEventListener('input', function () {
    var q = driveSearch.value.toLowerCase();
    document.querySelectorAll('#driveTable tbody tr').forEach(function (tr) {
      tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
  });
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
