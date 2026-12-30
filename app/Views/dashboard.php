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
$recent_files = isset($recent_files) ? (array)$recent_files : [];
$folder_tree = isset($folder_tree) ? (array)$folder_tree : (isset($folderTree) ? (array)$folderTree : []);
$error = isset($error) ? (string)$error : '';
$success = isset($success) ? (string)$success : '';
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';
$is_adminish = in_array($role, ['superadmin', 'admin'], true);
$can_share = isset($can_share) && $can_share === true;
$share_restrictions = isset($share_restrictions) && is_array($share_restrictions) ? $share_restrictions : [];
$share_tim_users = isset($share_tim_users) && is_array($share_tim_users) ? $share_tim_users : [];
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
        $bln = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return date('d', (int)$raw) . ' ' . $bln[(int)date('n', (int)$raw) - 1] . ' ' . date('Y H:i', (int)$raw);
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
        echo '<li class="'.($nType === 'file' ? 'tree-file-node' : 'tree-dir-node').'" data-tree-key="' . e($folderId . ':' . $nPath) . '"><div class="win-tree-row">';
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
<style>
  .toast{padding:10px 14px;border-radius:6px;font-size:.9rem;margin-bottom:12px;display:flex;align-items:center;gap:10px;box-shadow:var(--shadow-soft,0 1px 3px rgba(0,0,0,.1))}
  .toast-error{background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
  .toast-success{background:#f0fdf4;border:1px solid #86efac;color:#166534}
  .btn-danger{background:#fee2e2;color:#b91c1c;border:1px solid #fecaca;border-radius:6px;padding:8px 14px;cursor:pointer;font-size:.9rem;font-weight:600}
  .btn-danger:hover{background:#fecaca}
  .btn-ghost{background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;border-radius:6px;padding:8px 14px;cursor:pointer;font-size:.9rem;font-weight:600}
  .btn-ghost:hover{background:#e2e8f0}
  .file-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:260px;display:inline-block;vertical-align:middle}
  .drop-zone{border:2px dashed var(--border-subtle,#cbd5e1);border-radius:8px;padding:24px;text-align:center;background:#f8fafc;cursor:pointer}
  .drop-zone:hover{border-color:var(--primary,#1d4ed8)}
  .progress{height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden;margin-top:10px}
  .progress-bar{height:100%;background:var(--primary,#1d4ed8);width:0%;transition:width .3s}
  .sortable{cursor:pointer;user-select:none}
  .sortable::after{content:' ↕';font-size:.75rem;opacity:.6}
  .ellipsis-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;overflow-wrap:normal;max-width:260px;display:inline-block;vertical-align:middle}
  .action-group{display:inline-flex;align-items:center;gap:6px;flex-wrap:nowrap}
  .act-btn{display:inline-flex;align-items:center;justify-content:center;padding:5px 10px;border-radius:6px;font-size:.8rem;font-weight:600;line-height:1.2;text-decoration:none;cursor:pointer;border:1px solid transparent;transition:background .15s,border-color .15s}
  .act-neutral{background:#f8fafc;color:#1e293b;border-color:#cbd5e1}
  .act-neutral:hover{background:#f1f5f9;border-color:#94a3b8}
  .act-primary{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
  .act-primary:hover{background:#dbeafe}
  .act-more{background:#fff;color:#475569;border-color:#cbd5e1;padding:5px 8px;font-weight:700;letter-spacing:1px}
  .act-more:hover{background:#f1f5f9;color:#0f172a}
  .act-more-wrap{position:relative;display:inline-block}
  .act-menu{position:absolute;right:0;top:calc(100% + 4px);min-width:170px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 10px 25px rgba(15,23,42,.12);padding:5px;z-index:60}
  .act-menu-item{display:block;width:100%;text-align:left;background:transparent;border:none;border-radius:6px;padding:7px 10px;font-size:.82rem;font-weight:500;color:#1e293b;cursor:pointer}
  .act-menu-item:hover{background:#f1f5f9}
  .act-menu-item.act-danger{color:#b91c1c}
  .act-menu-item.act-danger:hover{background:#fef2f2}
  .act-menu-sep{height:1px;background:#e2e8f0;margin:4px 0}
  .action-group{display:inline-flex;align-items:center;gap:6px;flex-wrap:nowrap}
  .act-btn{display:inline-flex;align-items:center;justify-content:center;padding:5px 10px;border-radius:6px;font-size:.8rem;font-weight:600;line-height:1.2;text-decoration:none;cursor:pointer;border:1px solid transparent;transition:background .15s,border-color .15s}
  .act-neutral{background:#f8fafc;color:#1e293b;border-color:#cbd5e1}
  .act-neutral:hover{background:#f1f5f9;border-color:#94a3b8}
  .act-primary{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
  .act-primary:hover{background:#dbeafe}
  .act-more{background:#fff;color:#475569;border-color:#cbd5e1;padding:5px 8px;font-weight:700;letter-spacing:1px}
  .act-more:hover{background:#f1f5f9;color:#0f172a}
  .act-more-wrap{position:relative;display:inline-block}
  .act-menu{position:fixed;min-width:176px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 10px 25px rgba(15,23,42,.14);padding:5px;z-index:9999}
  .act-menu-item{display:block;width:100%;text-align:left;background:transparent;border:none;border-radius:6px;padding:7px 10px;font-size:.82rem;font-weight:500;color:#1e293b;cursor:pointer}
  .act-menu-item:hover{background:#f1f5f9}
  .act-menu-item.act-danger{color:#b91c1c}
  .act-menu-item.act-danger:hover{background:#fef2f2}
  .act-menu-sep{height:1px;background:#e2e8f0;margin:4px 0}
</style>
<?php if ($error !== ''): ?>
  <div class="toast toast-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="toast toast-success" role="alert"><?= e($success) ?></div>
<?php endif; ?>

<?php if ($current_folder_id === ''): ?>
  <section style="margin-bottom:24px;">
    <div style="margin-bottom:14px;max-width:560px;"><div class="search-box"><input type="search" id="driveSearch" placeholder="Cari berkas/folder di semua folder..." autocomplete="off" role="combobox" aria-expanded="false" aria-controls="searchSuggest"><div id="searchSuggest" class="search-suggest" role="listbox" hidden></div></div></div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h2 style="font-size:1.05rem;font-weight:700;">Direktori Tim Kerja &amp; Arsip</h2>
      <span class="badge badge-active"><?= e((string)count($folders)) ?> Folder Tersedia</span>
    </div>
    <?php if (!empty($recent_files)): ?>
      <div class="recent-box">
        <h3 class="recent-title">Terakhir Anda unduh</h3>
        <div class="recent-list">
          <?php foreach ($recent_files as $rf): ?>
            <a class="recent-item" href="/folder/<?= e((string)$rf['folder_id']) ?>?path=<?= e(rawurlencode((string)$rf['parent'])) ?>&amp;hl=<?= e(rawurlencode((string)$rf['name'])) ?>">
              <span aria-hidden="true">📄</span>
              <span class="ri-main"><span class="ri-name"><?= e($rf['name']) ?></span><span class="ri-where"><?= e($rf['folder_name']) ?><?= $rf['parent'] !== '' ? ' / ' . e($rf['parent']) : '' ?></span></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>    <?php if (empty($folders)): ?>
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
        <div class="toolbar-right" style="display:flex;gap:8px;align-items:center;margin-left:auto;">
          <div class="search-box"><input type="search" id="driveSearch" placeholder="Cari berkas/folder di semua folder..." autocomplete="off" role="combobox" aria-expanded="false" aria-controls="searchSuggest"><div id="searchSuggest" class="search-suggest" role="listbox" hidden></div></div>
          <?php if ($can_write): ?>
            <div class="new-menu-wrap">
              <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:.85rem;white-space:nowrap;" onclick="toggleNewDriveMenu(event)">+ Baru ▾</button>
              <div id="newDriveMenu" class="new-menu-dropdown">
                <button type="button" onclick="closeNewDriveMenu();document.getElementById('mkdirModal').style.display='flex'">📁 Folder Baru</button>
                <button type="button" onclick="closeNewDriveMenu();document.getElementById('uploadModal').style.display='flex'">📤 Upload Berkas</button>
                <button type="button" onclick="closeNewDriveMenu();document.getElementById('folderUploadModal').style.display='flex'">📥 Upload Folder</button>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="table-wrap">
        <h2 style="font-size:1rem;font-weight:600;margin:0 0 10px 0;padding:0 14px;">Isi Folder: <?= e($activeFolderName !== '' ? $activeFolderName : ('#' . $current_folder_id)) ?><?= $current_path !== '' ? ' / ' . e($current_path) : '' ?></h2>
        <?php $items = array_merge($files, $subfolders); ?>
        <?php if (empty($items)): ?>
          <div style="padding:24px;text-align:center;color:var(--muted);"><?= $can_write ? 'Folder ini masih kosong. Klik + Baru untuk mengunggah.' : 'Folder ini masih kosong.' ?></div>
        <?php else: ?>
          <table id="driveTable">
            <thead>
              <tr>
                <th onclick="sortTable(0)" class="sortable" style="white-space:nowrap;">Nama Berkas / Folder</th>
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
                  $itemEffWrite = isset($item['eff_write']) ? $item['eff_write'] === true : $can_write;
                  $itemEffDelete = isset($item['eff_delete']) ? $item['eff_delete'] === true : $can_delete;
                  $isRestricted = $can_share && isset($share_restrictions[$itemPath]);
                ?>
                <tr>
                  <td style="font-weight:500;">
                    <?php if ($isDir): ?>
                      <a href="/folder/<?= e($current_folder_id) ?>?path=<?= e(rawurlencode($itemPath)) ?>" class="ellipsis-name" title="<?= e($itemName) ?>" style="color:var(--text);text-decoration:none;">📂 <?= e($itemName) ?></a>
                    <?php else: ?>
                      <span class="ellipsis-name" title="<?= e($itemName) ?>">📄 <?= e($itemName) ?></span>
                    <?php endif; ?>
                    <?php if ($isRestricted): ?>
                      <span class="badge" title="Akses item ini dibatasi hanya untuk tim terpilih (share Folder Bersama)" style="margin-left:6px;background:#fef3c7;color:#92400e;">🔒 Terbatas</span>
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
                      <div class="action-group">
                        <a href="/folder/<?= e($current_folder_id) ?>?path=<?= e(rawurlencode($itemPath)) ?>" class="act-btn act-primary">Buka</a>
                        <?php if ($itemEffWrite || $can_share): ?>
                          <div class="act-more-wrap">
                            <button type="button" class="act-btn act-more" aria-label="Aksi lainnya" onclick="toggleRowMenu(event, this)">⋯</button>
                            <div class="act-menu" hidden>
                              <?php if ($itemEffWrite): ?>
                                <button type="button" class="act-menu-item" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="1" onclick="closeAllRowMenus(); openRenameModal(this.dataset.name, this.dataset.path, '1')">Ubah Nama</button>
                              <?php endif; ?>
                              <?php if ($can_share): ?>
                                <button type="button" class="act-menu-item" data-path="<?= e($itemPath) ?>" onclick="closeAllRowMenus(); openShareModal(this.dataset.path)">🔗 Bagikan</button>
                              <?php endif; ?>
                            </div>
                          </div>
                        <?php endif; ?>
                      </div>
                    <?php else: ?>
                      <?php $hasMore = $itemEffWrite || $itemEffDelete || $can_share || strtolower($ext) === 'csv'; ?>
                      <div class="action-group">
                        <button type="button" class="act-btn act-neutral" data-folder-id="<?= e($current_folder_id) ?>" data-path="<?= e($itemPath) ?>" onclick="openDocPreview(this.dataset.folderId, this.dataset.path)">Lihat</button>
                        <a href="/download?folder_id=<?= e($current_folder_id) ?>&amp;path=<?= e(rawurlencode($itemPath)) ?>" class="act-btn act-primary">Unduh</a>
                        <?php if ($hasMore): ?>
                          <div class="act-more-wrap">
                            <button type="button" class="act-btn act-more" aria-label="Aksi lainnya" onclick="toggleRowMenu(event, this)">⋯</button>
                            <div class="act-menu" hidden>
                              <?php if (strtolower($ext) === 'csv'): ?>
                                <button type="button" class="act-menu-item" data-folder-id="<?= e($current_folder_id) ?>" data-path="<?= e($itemPath) ?>" onclick="closeAllRowMenus(); openCsvEditor(this.dataset.folderId, this.dataset.path)"><?= $itemEffWrite ? 'Edit CSV' : 'Lihat CSV' ?></button>
                              <?php endif; ?>
                              <?php if ($itemEffWrite && class_exists('WebDavController') && WebDavController::isOfficeEditable($itemName)): ?>
                                <button type="button" class="act-menu-item" data-folder-id="<?= e($current_folder_id) ?>" data-path="<?= e($itemPath) ?>" onclick="closeAllRowMenus(); openLocalEdit(this.dataset.folderId, this.dataset.path)">Edit Lokal (Office)</button>
                              <?php endif; ?>
                              <?php if ($itemEffWrite): ?>
                                <button type="button" class="act-menu-item" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="0" onclick="closeAllRowMenus(); openRenameModal(this.dataset.name, this.dataset.path, '0')">Ubah Nama</button>
                              <?php endif; ?>
                              <?php if ($itemEffDelete): ?>
                                <div class="act-menu-sep"></div>
                                <button type="button" class="act-menu-item act-danger" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="0" onclick="closeAllRowMenus(); openDeleteModal(this.dataset.name, this.dataset.path)">Hapus</button>
                              <?php endif; ?>
                              <?php if ($can_share): ?>
                                <button type="button" class="act-menu-item" data-path="<?= e($itemPath) ?>" onclick="closeAllRowMenus(); openShareModal(this.dataset.path)">🔗 Bagikan</button>
                              <?php endif; ?>
                            </div>
                          </div>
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
            <form action="/upload" method="post" enctype="multipart/form-data" id="uploadForm">
              <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
              <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
              <input type="hidden" name="sub_path" value="<?= e($current_path) ?>">
              <div class="form-group">
                <label for="upload_file">Pilih berkas (bebberapa diperbolehkan)</label>
                <div class="drop-zone" id="dropZone" onclick="document.getElementById('upload_file').click()">
                  <input type="file" id="upload_file" name="file[]" multiple required style="display:none;">
                  <p style="margin:0 0 8px 0;font-size:.9rem;color:var(--muted);">Seret berkas ke sini, atau klik untuk memilih</p>
                  <div id="selectedFileName" class="file-name">Belum ada berkas dipilih</div>
                </div>
              </div>
              <div id="uploadProgress" class="progress" style="display:none;"><div class="progress-bar"></div></div>
              <div id="uploadResult" style="margin-top:8px;font-size:.85rem;min-height:1.2em;"></div>
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn btn-ghost" onclick="closeUploadModal()">Batal</button>
                <button type="submit" id="uploadSubmitBtn" class="btn btn-primary">Upload Berkas</button>
              </div>
            </form>
          </div>
        </div>

        <div id="folderUploadModal" class="modal-backdrop">
          <div class="modal">
            <h3 style="margin:0 0 12px 0;font-size:1rem;">Upload Folder</h3>
            <p style="font-size:.88rem;color:var(--muted);margin-bottom:12px;">Pilih folder dari komputer Anda. Semua berkas dan sub-folder di dalamnya akan diunggah dengan struktur direktori yang sama.</p>
            <form id="folderUploadForm">
              <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
              <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
              <input type="hidden" name="sub_path" value="<?= e($current_path) ?>">
              <div class="form-group">
                <label for="folder_upload_input">Pilih folder</label>
                <div class="drop-zone" id="folderDropZone" onclick="document.getElementById('folder_upload_input').click()">
                  <input type="file" id="folder_upload_input" webkitdirectory directory multiple required style="display:none;">
                  <p style="margin:0 0 8px 0;font-size:.9rem;color:var(--muted);">Klik untuk memilih folder, atau seret folder ke sini</p>
                  <div id="selectedFolderName" class="file-name">Belum ada folder dipilih</div>
                </div>
              </div>
              <div id="folderUploadProgress" class="progress" style="display:none;"><div class="progress-bar"></div></div>
              <div id="folderUploadResult" style="margin-top:8px;font-size:.85rem;min-height:1.2em;"></div>
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn btn-ghost" onclick="closeFolderUploadModal()">Batal</button>
                <button type="button" id="folderUploadSubmitBtn" class="btn btn-primary">Upload Folder</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <div id="deleteModal" class="modal-backdrop modal-confirm">
        <div class="modal">
          <h3 style="margin:0 0 12px 0;font-size:1rem;">Hapus Berkas</h3>
          <p style="margin:0 0 16px 0;">Yakin ingin menghapus berkas <strong id="delFileName"></strong>? Berkas dipindahkan ke folder hapus dan dapat dipulihkan oleh administrator.</p>
          <form id="delForm" action="/delete" method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
            <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
            <input type="hidden" name="path" id="delFilePath">
          </form>
          <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <button type="button" class="btn btn-ghost" onclick="closeDeleteModal()">Batal</button>
            <button type="button" class="btn btn-danger" onclick="document.getElementById('delForm').submit()">Hapus</button>
          </div>
        </div>
      </div>

      <div id="renameModal" class="modal-backdrop modal-confirm">
        <div class="modal">
          <h3 style="margin:0 0 12px 0;font-size:1rem;">Ubah Nama Berkas / Folder</h3>
          <p style="margin:0 0 12px 0;">Masukkan nama baru untuk <strong id="renameFileName"></strong>:</p>
          <form id="renameForm" action="/rename" method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
            <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
            <input type="hidden" name="path" id="renameFilePath">
            <input type="hidden" name="old_name" id="renameOldName">
            <input type="hidden" name="is_dir" id="renameIsDir">
            <div class="form-group" style="margin-bottom:12px;">
              <label for="renameNewName">Nama baru</label>
              <input type="text" id="renameNewName" name="new_name" required maxlength="150">
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
              <button type="button" class="btn btn-ghost" onclick="closeRenameModal()">Batal</button>
              <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
          </form>
        </div>
      </div>

      <?php if ($can_share): ?>
      <div id="shareModal" class="modal-backdrop modal-confirm">
        <div class="modal" style="width:min(640px,95vw);max-height:88vh;overflow:auto;">
          <h3 style="margin:0 0 8px 0;font-size:1rem;">Bagikan Item (Folder Bersama)</h3>
          <p style="margin:0 0 8px 0;">Item: <strong id="shareItemPathLabel" style="word-break:break-all;"></strong></p>
          <p style="margin:0 0 12px 0;font-size:.82rem;color:var(--muted);">Centang tim yang <strong>boleh</strong> mengakses item ini beserta isinya (bila folder). Tim yang tidak dicentang tidak dapat melihat/mengakses item ini, meskipun memiliki izin Folder Bersama. Kosongkan semua centangan lalu Simpan untuk menghapus pembatasan (kembali mengikuti izin Folder Bersama). Admin/Superadmin selalu dapat mengakses.</p>
          <form id="shareForm" action="/share" method="post">
            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
            <input type="hidden" name="folder_id" value="<?= e($current_folder_id) ?>">
            <input type="hidden" name="path" id="shareItemPath">
            <div style="border:1px solid var(--border);border-radius:var(--radius);padding:8px 12px;max-height:46vh;overflow:auto;">
              <?php foreach ($share_tim_users as $tu): ?>
                <?php $tuid = (int)($tu['id'] ?? 0); if ($tuid <= 0) { continue; } ?>
                <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border);gap:10px;flex-wrap:wrap;">
                  <span><strong><?= e((string)($tu['full_name'] ?? $tu['username'] ?? '')) ?></strong> <span style="color:var(--muted);font-size:.82rem;">(<?= e((string)($tu['username'] ?? '')) ?>)</span></span>
                  <span style="display:flex;gap:12px;font-size:.85rem;">
                    <label><input type="checkbox" class="share-perm share-read" data-uid="<?= $tuid ?>" name="shares[<?= $tuid ?>][can_read]" value="1" onchange="syncSharePerm(this)"> Baca</label>
                    <label><input type="checkbox" class="share-perm share-write" data-uid="<?= $tuid ?>" name="shares[<?= $tuid ?>][can_write]" value="1" onchange="syncSharePerm(this)"> Tulis</label>
                    <label><input type="checkbox" class="share-perm share-delete" data-uid="<?= $tuid ?>" name="shares[<?= $tuid ?>][can_delete]" value="1" onchange="syncSharePerm(this)"> Hapus</label>
                  </span>
                </div>
              <?php endforeach; ?>
              <?php if (empty($share_tim_users)): ?>
                <p style="margin:8px 0;color:var(--muted);font-size:.85rem;">Belum ada akun tim aktif.</p>
              <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
              <button type="button" class="btn btn-ghost" onclick="closeShareModal()">Batal</button>
              <button type="submit" class="btn btn-primary">Simpan Share</button>
            </div>
          </form>
        </div>
      </div>
      <script>var JEMBAR_SHARES = <?= json_encode((object)$share_restrictions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?: '{}' ?>;</script>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>


  <div id="csvEditorModal" class="modal-backdrop" style="display:none;align-items:center;justify-content:center;padding:16px;">
    <div class="modal" style="width:min(1040px,95vw);max-width:95vw;max-height:88vh;display:flex;flex-direction:column;gap:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <h3 id="csvEditorTitle" style="margin:0;font-size:1.02rem;">Editor CSV</h3>
          <small id="csvEditorMeta" style="color:#64748b;"></small>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <label style="font-size:.82rem;color:#475569;">Pemisah:
            <select id="csvDelimiter" style="padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
              <option value=",">Koma (,)</option>
              <option value=";">Titik Koma (;)</option>
            </select>
          </label>
          <button type="button" id="csvAddRowBtn" class="btn btn-ghost" style="padding:5px 10px;font-size:.82rem;" onclick="csvAddRow()">+ Baris</button>
          <button type="button" id="csvAddColBtn" class="btn btn-ghost" style="padding:5px 10px;font-size:.82rem;" onclick="csvAddCol()">+ Kolom</button>
          <button type="button" id="csvSaveBtn" class="btn btn-primary" style="padding:6px 14px;font-size:.84rem;" onclick="saveCsvEditor()">Simpan CSV</button>
          <button type="button" class="btn btn-ghost" style="padding:6px 12px;font-size:.84rem;" onclick="closeCsvEditor()">Tutup</button>
        </div>
      </div>
      <div id="csvEditorTableWrap" style="overflow:auto;border:1px solid #e2e8f0;border-radius:8px;max-height:64vh;background:#fff;"></div>
      <div id="csvEditorStatus" style="font-size:.85rem;min-height:1.2em;"></div>
    </div>
  </div>

  <div id="docPreviewModal" class="modal-backdrop" style="display:none;align-items:center;justify-content:center;padding:16px;">
    <div class="modal" style="width:min(1040px,95vw);max-width:95vw;height:88vh;display:flex;flex-direction:column;gap:10px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <h3 id="docPreviewTitle" style="margin:0;font-size:1.02rem;word-break:break-word;overflow-wrap:anywhere;">Pratinjau Dokumen</h3>
          <small id="docPreviewMeta" style="color:#64748b;"></small>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
          <a id="docPreviewDownload" href="#" class="btn btn-primary" style="text-decoration:none;padding:6px 14px;font-size:.84rem;">Unduh</a>
          <button type="button" class="btn btn-ghost" style="padding:6px 12px;font-size:.84rem;" onclick="closeDocPreview()">Tutup</button>
        </div>
      </div>
      <div id="docPreviewBody" style="flex:1;overflow:auto;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;padding:14px;"></div>
    </div>
  </div>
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
(function () {
  var input = document.getElementById('driveSearch');
  var box = document.getElementById('searchSuggest');
  if (!input || !box) return;
  var items = [], active = -1, timer = null, seq = 0, curType = '';
  var TYPES = [['', 'Semua'], ['pdf', 'PDF'], ['excel', 'Excel'], ['word', 'Word'], ['ppt', 'PPT'], ['gambar', 'Gambar'], ['folder', 'Folder']];
  function chips() { return '<div class="search-chips">' + TYPES.map(function (t) { return '<button type="button" class="chip' + (t[0] === curType ? ' on' : '') + '" data-type="' + t[0] + '">' + t[1] + '</button>'; }).join('') + '</div>'; }
  var curFolder = <?= json_encode($current_folder_id) ?>;
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function hl(name, q) {
    var out = esc(name);
    q.toLowerCase().split(/\s+/).filter(Boolean).forEach(function (t) {
      var re = new RegExp('(' + t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/&/g,'') + ')', 'ig');
      out = out.replace(re, '<mark>$1</mark>');
    });
    return out;
  }
  function size(b) { if (b == null) return ''; if (b < 1024) return b + ' B'; if (b < 1048576) return (b/1024).toFixed(1).replace('.', ',') + ' KB'; return (b/1048576).toFixed(1).replace('.', ',') + ' MB'; }
  function url(it) {
    var base = '/folder/' + it.folder_id;
    if (it.type === 'dir') return base + (it.path ? '?path=' + encodeURIComponent(it.path) : '');
    return base + '?path=' + encodeURIComponent(it.parent || '') + '&hl=' + encodeURIComponent(it.name);
  }
  function close() { box.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; }
  function render(q) {
    if (!items.length) { box.innerHTML = chips() + '<div class="search-empty">Tidak ada berkas bernama "' + esc(q) + '"' + (curType ? ' pada tipe ini' : '') + '. Coba kata kunci lain, lebih singkat, atau pilih tipe "Semua".</div>'; }
    else {
      box.innerHTML = chips() + items.map(function (it, i) {
        var where = esc(it.folder_name) + (it.parent ? ' / ' + esc(it.parent) : '');
        return '<a href="' + esc(url(it)) + '" class="search-item" role="option" data-i="' + i + '"><span class="si-icon">' + (it.type === 'dir' ? '📁' : '📄') + '</span><span class="si-main"><span class="si-name">' + hl(it.name, q) + '</span><span class="si-where">' + where + (it.type === 'file' ? ' · ' + size(it.size) : '') + '</span>' + (it.snippet ? '<span class="si-snip">' + (it.match === 'isi' ? '<em>cocok di isi dokumen:</em> ' : '') + hl(it.snippet, q) + '</span>' : '') + '</span></a>';
      }).join('');
    }
    box.hidden = false; input.setAttribute('aria-expanded', 'true'); active = -1;
  }
  function setActive(n) {
    var els = box.querySelectorAll('.search-item'); if (!els.length) return;
    active = (n + els.length) % els.length;
    els.forEach(function (el, i) { el.classList.toggle('active', i === active); });
    els[active].scrollIntoView({block: 'nearest'});
  }
  function fetchSuggest(q) {
    var my = ++seq;
    fetch('/search?q=' + encodeURIComponent(q) + (curType ? '&type=' + encodeURIComponent(curType) : ''), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) { if (my !== seq) return; items = d.results || []; render(q); })
      .catch(function () { box.innerHTML = chips() + '<div class="search-empty">Pencarian gagal. Muat ulang halaman lalu coba lagi.</div>'; box.hidden = false; });
  }
  input.addEventListener('input', function () {
    var q = input.value.trim();
    // saring juga baris tabel yang sedang tampil
    var low = q.toLowerCase();
    document.querySelectorAll('#driveTable tbody tr').forEach(function (tr) {
      tr.style.display = tr.textContent.toLowerCase().includes(low) ? '' : 'none';
    });
    clearTimeout(timer);
    if (q.length < 2) { close(); return; }
    box.innerHTML = chips() + '<div class="search-empty">Mencari…</div>'; box.hidden = false;
    timer = setTimeout(function () { fetchSuggest(q); }, 200);
  });
  box.addEventListener('click', function (ev) {
    var b = ev.target.closest('.chip'); if (!b) return;
    ev.preventDefault(); curType = b.getAttribute('data-type'); input.focus();
    var q = input.value.trim(); if (q.length >= 2) { fetchSuggest(q); }
  });
  input.addEventListener('keydown', function (ev) {
    if (ev.key === 'ArrowDown') { ev.preventDefault(); setActive(active + 1); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); setActive(active - 1); }
    else if (ev.key === 'Escape') { close(); }
    else if (ev.key === 'Enter') {
      var els = box.querySelectorAll('.search-item');
      if (els.length) { ev.preventDefault(); window.location.href = els[active >= 0 ? active : 0].getAttribute('href'); }
    }
  });
  document.addEventListener('click', function (ev) { if (!box.contains(ev.target) && ev.target !== input) close(); });
  input.addEventListener('focus', function () { if (items.length && input.value.trim().length >= 2) { box.hidden = false; } });
  // sorot berkas hasil pencarian
  var m = location.search.match(/[?&]hl=([^&]+)/);
  if (m) {
    var want = decodeURIComponent(m[1].replace(/\+/g, ' '));
    document.querySelectorAll('#driveTable tbody tr').forEach(function (tr) {
      var td = tr.querySelector('td'); if (td && td.textContent.replace(/^[\s\S]*?\s/, '').trim() === want || (td && td.textContent.trim().endsWith(want))) {
        tr.classList.add('row-hl'); tr.scrollIntoView({block: 'center'});
      }
    });
  }
})();
function sortTable(idx) {
  var table = document.getElementById('driveTable');
  if (!table) return;
  var tbody = table.tBodies[0];
  if (!tbody) return;
  var rows = Array.prototype.slice.call(tbody.rows);
  var prev = table.getAttribute('data-sort-idx');
  var asc = prev === String(idx) ? table.getAttribute('data-sort-dir') !== 'asc' : true;
  rows.sort(function (a, b) {
    var ta = (a.cells[idx] ? a.cells[idx].textContent : '').trim().toLowerCase();
    var tb = (b.cells[idx] ? b.cells[idx].textContent : '').trim().toLowerCase();
    return asc ? ta.localeCompare(tb, 'id') : tb.localeCompare(ta, 'id');
  });
  rows.forEach(function (r) { tbody.appendChild(r); });
  table.setAttribute('data-sort-idx', idx);
  table.setAttribute('data-sort-dir', asc ? 'asc' : 'desc');
}
function openDeleteModal(name, path) {
  document.getElementById('delFileName').textContent = name;
  document.getElementById('delFilePath').value = path;
  document.getElementById('deleteModal').style.display = 'flex';
}
function closeDeleteModal() {
  document.getElementById('deleteModal').style.display = 'none';
}
function closeUploadModal() {
  document.getElementById('uploadModal').style.display = 'none';
}
function openRenameModal(name, path, isDir) {
  document.getElementById('renameFileName').textContent = name;
  document.getElementById('renameFilePath').value = path;
  document.getElementById('renameOldName').value = name;
  document.getElementById('renameIsDir').value = isDir;
  document.getElementById('renameNewName').value = name;
  document.getElementById('renameNewName').focus();
  document.getElementById('renameNewName').select();
  document.getElementById('renameModal').style.display = 'flex';
}
function closeRenameModal() {
  document.getElementById('renameModal').style.display = 'none';
}
function closeShareModal() {
  var m = document.getElementById('shareModal');
  if (m) { m.style.display = 'none'; }
}
function syncSharePerm(chk) {
  var uid = chk.getAttribute('data-uid');
  if (!uid) { return; }
  var read = document.querySelector('.share-read[data-uid="' + uid + '"]');
  var write = document.querySelector('.share-write[data-uid="' + uid + '"]');
  var del = document.querySelector('.share-delete[data-uid="' + uid + '"]');
  if (chk !== read && chk.checked && read) { read.checked = true; }
  if (chk === read && !chk.checked) { if (write) { write.checked = false; } if (del) { del.checked = false; } }
}
function openShareModal(path) {
  var modal = document.getElementById('shareModal');
  if (!modal) { return; }
  document.getElementById('shareItemPath').value = path;
  document.getElementById('shareItemPathLabel').textContent = path;
  document.querySelectorAll('.share-perm').forEach(function (c) { c.checked = false; });
  var cur = (window.JEMBAR_SHARES || {})[path] || {};
  Object.keys(cur).forEach(function (uid) {
    var f = cur[uid] || {};
    var r = document.querySelector('.share-read[data-uid="' + uid + '"]'); if (r && f.can_read) { r.checked = true; }
    var w = document.querySelector('.share-write[data-uid="' + uid + '"]'); if (w && f.can_write) { w.checked = true; }
    var d = document.querySelector('.share-delete[data-uid="' + uid + '"]'); if (d && f.can_delete) { d.checked = true; }
  });
  modal.style.display = 'flex';
}
  (function () {
    var zone = document.getElementById('dropZone');
    var input = document.getElementById('upload_file');
    var nameEl = document.getElementById('selectedFileName');
    var form = document.getElementById('uploadForm');
    var btn = document.getElementById('uploadSubmitBtn');
    var prog = document.getElementById('uploadProgress');
    var resultEl = document.getElementById('uploadResult');
    if (input && nameEl) {
      input.addEventListener('change', function () {
        var files = input.files || [];
        if (files.length === 1) {
          nameEl.textContent = files[0].name;
        } else if (files.length > 1) {
          nameEl.textContent = files.length + ' berkas dipilih';
        } else {
          nameEl.textContent = 'Belum ada berkas dipilih';
        }
      });
    }
    if (zone && input) {
      ['dragenter', 'dragover'].forEach(function (evName) {
        zone.addEventListener(evName, function (e) { e.preventDefault(); zone.style.borderColor = '#1d4ed8'; });
      });
      ['dragleave', 'drop'].forEach(function (evName) {
        zone.addEventListener(evName, function (e) { e.preventDefault(); zone.style.borderColor = ''; });
      });
      zone.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
          input.files = e.dataTransfer.files;
          var files = e.dataTransfer.files;
          if (files.length === 1) {
            nameEl.textContent = files[0].name;
          } else {
            nameEl.textContent = files.length + ' berkas dipilih';
          }
        }
      });
    }
    if (form && btn) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var files = input.files || [];
        if (files.length === 0) {
          if (resultEl) resultEl.textContent = 'Pilih paling tidak satu berkas.';
          return;
        }
        btn.disabled = true;
        btn.textContent = 'Mengunggah…';
        if (resultEl) resultEl.textContent = '';
        if (prog) {
          prog.style.display = 'block';
          var bar = prog.querySelector('.progress-bar');
          if (bar) bar.style.width = '0%';
        }
        var fd = new FormData(form);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', '/upload', true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.addEventListener('progress', function (ev) {
          if (ev.lengthComputable) {
            var pct = Math.round((ev.loaded / ev.total) * 100);
            if (prog) {
              var bar = prog.querySelector('.progress-bar');
              if (bar) bar.style.width = pct + '%';
            }
          }
        });
        xhr.onload = function () {
          var ok = false, msgs = [];
          try { var d = JSON.parse(xhr.responseText || '{}'); ok = d.ok === true; msgs.push(d.message || ''); if (d.uploaded && d.uploaded.length) msgs.push('Terunggah: ' + d.uploaded.map(function(u){return u.saved_as;}).join(', ')); if (d.errors && d.errors.length) msgs.push('Gagal: ' + d.errors.join('; ')); } catch (err) {}
          if (resultEl) {
            resultEl.style.color = ok ? '#166534' : '#991b1b';
            resultEl.textContent = msgs.filter(Boolean).join(' ') || (ok ? 'Selesai.' : 'Gagal mengunggah.');
          }
          if (prog) {
            var bar = prog.querySelector('.progress-bar');
            if (bar) bar.style.width = ok ? '100%' : '0%';
          }
          btn.disabled = false;
          btn.textContent = 'Upload Berkas';
          if (ok) {
            setTimeout(function () { closeUploadModal(); window.location.reload(); }, 800);
          }
        };
        xhr.onerror = function () {
          if (resultEl) { resultEl.style.color = '#991b1b'; resultEl.textContent = 'Koneksi upload gagal.'; }
          btn.disabled = false;
          btn.textContent = 'Upload Berkas';
        };
        xhr.send(fd);
      });
    }
  })();

  (function () {
    var fzone = document.getElementById('folderDropZone');
    var finput = document.getElementById('folder_upload_input');
    var fnameEl = document.getElementById('selectedFolderName');
    var fform = document.getElementById('folderUploadForm');
    var fbtn = document.getElementById('folderUploadSubmitBtn');
    var fprog = document.getElementById('folderUploadProgress');
    var fresultEl = document.getElementById('folderUploadResult');
    var selectedRelativePaths = [];

    if (finput && fnameEl) {
      finput.addEventListener('change', function () {
        var files = finput.files || [];
        if (files.length === 0) {
          fnameEl.textContent = 'Belum ada folder dipilih';
          selectedRelativePaths = [];
          return;
        }
        selectedRelativePaths = [];
        var topLevel = {};
        for (var i = 0; i < files.length; i++) {
          var rp = files[i].webkitRelativePath || files[i].name;
          selectedRelativePaths.push(rp);
          var top = rp.split('/')[0];
          topLevel[top] = true;
        }
        var count = Object.keys(topLevel).length;
        if (count === 1) {
          fnameEl.textContent = Object.keys(topLevel)[0] + ' (' + files.length + ' berkas)';
        } else {
          fnameEl.textContent = count + ' folder (' + files.length + ' berkas)';
        }
      });
    }
    if (fzone && finput) {
      ['dragenter', 'dragover'].forEach(function (evName) {
        fzone.addEventListener(evName, function (e) { e.preventDefault(); fzone.style.borderColor = '#1d4ed8'; });
      });
      ['dragleave', 'drop'].forEach(function (evName) {
        fzone.addEventListener(evName, function (e) { e.preventDefault(); fzone.style.borderColor = ''; });
      });
      fzone.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
          finput.files = e.dataTransfer.files;
          var files = e.dataTransfer.files;
          selectedRelativePaths = [];
          var topLevel = {};
          for (var i = 0; i < files.length; i++) {
            var rp = files[i].webkitRelativePath || files[i].name;
            selectedRelativePaths.push(rp);
            var top = rp.split('/')[0];
            topLevel[top] = true;
          }
          var count = Object.keys(topLevel).length;
          if (count === 1) {
            fnameEl.textContent = Object.keys(topLevel)[0] + ' (' + files.length + ' berkas)';
          } else {
            fnameEl.textContent = count + ' folder (' + files.length + ' berkas)';
          }
        }
      });
    }
    if (fform && fbtn) {
      fform.addEventListener('submit', function (e) {
        e.preventDefault();
        var files = finput.files || [];
        if (files.length === 0) {
          if (fresultEl) fresultEl.textContent = 'Pilih paling tidak satu folder.';
          return;
        }
        fbtn.disabled = true;
        fbtn.textContent = 'Mengunggah…';
        if (fresultEl) fresultEl.textContent = '';
        if (fprog) {
          fprog.style.display = 'block';
          var bar = fprog.querySelector('.progress-bar');
          if (bar) bar.style.width = '0%';
        }
        var fd = new FormData(fform);
        for (var i = 0; i < files.length; i++) {
          fd.append('file[]', files[i]);
        }
        fd.append('relative_paths', JSON.stringify(selectedRelativePaths));
        var xhr = new XMLHttpRequest();
        xhr.open('POST', '/upload-folder', true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.addEventListener('progress', function (ev) {
          if (ev.lengthComputable) {
            var pct = Math.round((ev.loaded / ev.total) * 100);
            if (fprog) {
              var bar = fprog.querySelector('.progress-bar');
              if (bar) bar.style.width = pct + '%';
            }
          }
        });
        xhr.onload = function () {
          var ok = false, msgs = [];
          try { var d = JSON.parse(xhr.responseText || '{}'); ok = d.ok === true; msgs.push(d.message || ''); if (d.uploaded && d.uploaded.length) msgs.push('Terunggah: ' + d.uploaded.map(function(u){return u.saved_as;}).join(', ')); if (d.errors && d.errors.length) msgs.push('Gagal: ' + d.errors.join('; ')); } catch (err) {}
          if (fresultEl) {
            fresultEl.style.color = ok ? '#166534' : '#991b1b';
            fresultEl.textContent = msgs.filter(Boolean).join(' ') || (ok ? 'Selesai.' : 'Gagal mengunggah.');
          }
          if (fprog) {
            var bar = fprog.querySelector('.progress-bar');
            if (bar) bar.style.width = ok ? '100%' : '0%';
          }
          fbtn.disabled = false;
          fbtn.textContent = 'Upload Folder';
          if (ok) {
            setTimeout(function () { closeFolderUploadModal(); window.location.reload(); }, 800);
          }
        };
        xhr.onerror = function () {
          if (fresultEl) { fresultEl.style.color = '#991b1b'; fresultEl.textContent = 'Koneksi upload gagal.'; }
          fbtn.disabled = false;
          fbtn.textContent = 'Upload Folder';
        };
        xhr.send(fd);
      });
    }
  })();

  function closeFolderUploadModal() {
    document.getElementById('folderUploadModal').style.display = 'none';
  }

  var csvState = { folderId: '', path: '', rows: [], canWrite: false };

  function closeCsvEditor() {
    var m = document.getElementById('csvEditorModal');
    if (m) m.style.display = 'none';
  }

  function renderCsvTable() {
    var wrap = document.getElementById('csvEditorTableWrap');
    if (!wrap) return;
    wrap.innerHTML = '';
    var rows = csvState.rows;
    var maxCols = rows.reduce(function (acc, r) { return Math.max(acc, r.length); }, 1);
    var table = document.createElement('table');
    table.style.cssText = 'width:100%;border-collapse:collapse;font-size:.85rem;';
    var tbody = document.createElement('tbody');

    rows.forEach(function (row, rIdx) {
      var tr = document.createElement('tr');
      if (rIdx === 0) tr.style.background = '#f8fafc';
      var tdIdx = document.createElement('td');
      tdIdx.style.cssText = 'padding:4px 8px;border:1px solid #e2e8f0;color:#64748b;text-align:center;width:40px;font-weight:600;';
      tdIdx.textContent = String(rIdx + 1);
      tr.appendChild(tdIdx);

      for (var cIdx = 0; cIdx < maxCols; cIdx++) {
        var td = document.createElement('td');
        td.style.cssText = 'padding:2px;border:1px solid #e2e8f0;min-width:110px;';
        var inp = document.createElement('input');
        inp.type = 'text';
        inp.value = (row[cIdx] !== undefined && row[cIdx] !== null) ? String(row[cIdx]) : '';
        inp.readOnly = !csvState.canWrite;
        inp.style.cssText = 'width:100%;border:none;padding:5px 7px;font-size:.84rem;background:transparent;' + (rIdx === 0 ? 'font-weight:600;' : '');
        (function (ri, ci, el) {
          el.addEventListener('input', function () {
            while (csvState.rows[ri].length <= ci) csvState.rows[ri].push('');
            csvState.rows[ri][ci] = el.value;
          });
        })(rIdx, cIdx, inp);
        td.appendChild(inp);
        tr.appendChild(td);
      }

      if (csvState.canWrite) {
        var tdAct = document.createElement('td');
        tdAct.style.cssText = 'padding:2px 6px;border:1px solid #e2e8f0;width:44px;text-align:center;';
        var delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.textContent = '×';
        delBtn.title = 'Hapus baris';
        delBtn.style.cssText = 'border:none;background:#fee2e2;color:#b91c1c;border-radius:4px;cursor:pointer;padding:2px 7px;font-weight:700;';
        (function (ri) {
          delBtn.addEventListener('click', function () {
            if (csvState.rows.length <= 1) return;
            csvState.rows.splice(ri, 1);
            renderCsvTable();
          });
        })(rIdx);
        tdAct.appendChild(delBtn);
        tr.appendChild(tdAct);
      }
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
  }

  function csvAddRow() {
    if (!csvState.canWrite) return;
    var cols = csvState.rows.reduce(function (acc, r) { return Math.max(acc, r.length); }, 1);
    var newRow = [];
    for (var i = 0; i < cols; i++) newRow.push('');
    csvState.rows.push(newRow);
    renderCsvTable();
  }

  function csvAddCol() {
    if (!csvState.canWrite) return;
    csvState.rows.forEach(function (r) { r.push(''); });
    renderCsvTable();
  }

  function openCsvEditor(folderId, filePath) {
    var modal = document.getElementById('csvEditorModal');
    var statusEl = document.getElementById('csvEditorStatus');
    var titleEl = document.getElementById('csvEditorTitle');
    var metaEl = document.getElementById('csvEditorMeta');
    if (statusEl) { statusEl.textContent = 'Memuat CSV...'; statusEl.style.color = '#475569'; }
    modal.style.display = 'flex';

    fetch('/csv-read?folder_id=' + encodeURIComponent(folderId) + '&path=' + encodeURIComponent(filePath))
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          statusEl.style.color = '#991b1b';
          statusEl.textContent = (data && data.error) ? data.error : 'Gagal memuat berkas CSV.';
          return;
        }
        csvState = {
          folderId: folderId,
          path: filePath,
          rows: Array.isArray(data.rows) ? data.rows : [['']],
          canWrite: data.can_write === true
        };
        titleEl.textContent = (csvState.canWrite ? 'Edit CSV: ' : 'Lihat CSV: ') + data.name;
        metaEl.textContent = csvState.rows.length + ' baris' + (csvState.canWrite ? '' : ' (Mode Baca Saja)');
        document.getElementById('csvDelimiter').value = data.delimiter || ',';
        document.getElementById('csvDelimiter').disabled = !csvState.canWrite;
        document.getElementById('csvAddRowBtn').style.display = csvState.canWrite ? 'inline-block' : 'none';
        document.getElementById('csvAddColBtn').style.display = csvState.canWrite ? 'inline-block' : 'none';
        document.getElementById('csvSaveBtn').style.display = csvState.canWrite ? 'inline-block' : 'none';
        statusEl.textContent = '';
        renderCsvTable();
      })
      .catch(function () {
        statusEl.style.color = '#991b1b';
        statusEl.textContent = 'Gagal memuat berkas CSV.';
      });
  }

  function saveCsvEditor() {
    if (!csvState.canWrite) return;
    var statusEl = document.getElementById('csvEditorStatus');
    var saveBtn = document.getElementById('csvSaveBtn');
    saveBtn.disabled = true;
    statusEl.style.color = '#475569';
    statusEl.textContent = 'Menyimpan...';

    var fd = new FormData();
    fd.append('csrf_token', <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    fd.append('folder_id', csvState.folderId);
    fd.append('path', csvState.path);
    fd.append('delimiter', document.getElementById('csvDelimiter').value || ',');
    fd.append('rows', JSON.stringify(csvState.rows));

    fetch('/csv-save', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        saveBtn.disabled = false;
        if (!data || !data.ok) {
          statusEl.style.color = '#991b1b';
          statusEl.textContent = (data && data.error) ? data.error : 'Gagal menyimpan CSV.';
          return;
        }
        statusEl.style.color = '#166534';
        statusEl.textContent = data.message || 'CSV berhasil disimpan.';
      })
      .catch(function () {
        saveBtn.disabled = false;
        statusEl.style.color = '#991b1b';
        statusEl.textContent = 'Koneksi gagal saat menyimpan CSV.';
      });
  }

  function showWebDavToast(msg, isError) {
    var existing = document.getElementById('webdavToast');
    if (existing) existing.remove();
    var div = document.createElement('div');
    div.id = 'webdavToast';
    div.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
    div.setAttribute('role', 'status');
    div.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:9999;max-width:460px;';
    div.textContent = msg;
    document.body.appendChild(div);
    setTimeout(function () { if (div && div.parentNode) div.remove(); }, 7000);
  }

  function openLocalEdit(folderId, filePath) {
    var fd = new FormData();
    fd.append('csrf_token', <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    fd.append('folder_id', folderId);
    fd.append('path', filePath);
    fetch('/webdav-url', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok || !data.uri) {
          showWebDavToast((data && data.error) ? data.error : 'Gagal menyiapkan tautan Edit Lokal.', true);
          return;
        }
        if (!data.is_https) {
          showWebDavToast('Membuka di Office lokal... Jika Office gagal membuka/menyimpan, akses JEMBAR lewat https://jembar.test.', false);
        } else {
          showWebDavToast('Membuka berkas di aplikasi Office lokal (Ctrl+S akan tersimpan langsung ke JEMBAR).', false);
        }
        window.location.href = data.uri;
      })
      .catch(function () {
        showWebDavToast('Gagal terhubung ke server untuk membuka Edit Lokal.', true);
      });
  }

  function closeDocPreview() {
    var m = document.getElementById('docPreviewModal');
    var b = document.getElementById('docPreviewBody');
    if (b) b.innerHTML = '';
    if (m) m.style.display = 'none';
  }

  function fmtPreviewBytes(n) {
    if (!n || n < 1024) return (n || 0) + ' B';
    if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
    return (n / 1048576).toFixed(1) + ' MB';
  }

  function openDocPreview(folderId, filePath) {
    var modal = document.getElementById('docPreviewModal');
    var titleEl = document.getElementById('docPreviewTitle');
    var metaEl = document.getElementById('docPreviewMeta');
    var bodyEl = document.getElementById('docPreviewBody');
    var dlEl = document.getElementById('docPreviewDownload');

    titleEl.textContent = 'Pratinjau: ' + filePath.split('/').pop();
    metaEl.textContent = 'Memuat pratinjau...';
    bodyEl.innerHTML = '';
    dlEl.href = '/download?folder_id=' + encodeURIComponent(folderId) + '&path=' + encodeURIComponent(filePath);
    modal.style.display = 'flex';

    fetch('/preview-data?folder_id=' + encodeURIComponent(folderId) + '&path=' + encodeURIComponent(filePath))
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) {
          metaEl.textContent = 'Gagal memuat';
          var errP = document.createElement('p');
          errP.style.color = '#991b1b';
          errP.textContent = (data && data.error) ? data.error : 'Berkas tidak dapat dipratinjau.';
          bodyEl.appendChild(errP);
          return;
        }
        titleEl.textContent = 'Pratinjau: ' + (data.name || '');
        metaEl.textContent = String((data.ext || '').toUpperCase()) + ' • ' + fmtPreviewBytes(data.size || 0);

        if (data.kind === 'pdf') {
          var ifr = document.createElement('iframe');
          ifr.src = '/preview?folder_id=' + encodeURIComponent(folderId) + '&path=' + encodeURIComponent(filePath);
          ifr.style.cssText = 'width:100%;height:100%;min-height:520px;border:none;border-radius:6px;background:#fff;';
          bodyEl.style.padding = '0';
          bodyEl.appendChild(ifr);
          return;
        }

        bodyEl.style.padding = '14px';
        if (data.kind === 'image') {
          bodyEl.style.textAlign = 'center';
          var img = document.createElement('img');
          img.src = '/preview?folder_id=' + encodeURIComponent(folderId) + '&path=' + encodeURIComponent(filePath);
          img.alt = data.name || 'Pratinjau gambar';
          img.style.cssText = 'max-width:100%;max-height:100%;border-radius:6px;box-shadow:0 2px 10px rgba(0,0,0,.08);';
          bodyEl.appendChild(img);
          return;
        }

        bodyEl.style.textAlign = 'left';
        if (data.kind === 'docx') {
          var page = document.createElement('div');
          page.style.cssText = 'max-width:860px;margin:0 auto;background:#fff;padding:28px 34px;border-radius:8px;border:1px solid #e2e8f0;box-shadow:0 1px 4px rgba(0,0,0,.04);color:#0f172a;line-height:1.6;font-size:.92rem;';
          var blocks = data.blocks || [];
          if (!blocks.length) {
            var emp = document.createElement('p');
            emp.textContent = '(Dokumen tidak memiliki teks yang dapat diekstrak)';
            page.appendChild(emp);
          }
          blocks.forEach(function (blk) {
            if (blk.type === 'table') {
              var dtbl = document.createElement('table');
              dtbl.style.cssText = 'width:100%;border-collapse:collapse;margin:14px 0;font-size:.86rem;';
              (blk.rows || []).forEach(function (r, rIdx) {
                var tr = document.createElement('tr');
                if (rIdx === 0) tr.style.background = '#f8fafc';
                (r || []).forEach(function (cellText) {
                  var td = document.createElement(rIdx === 0 ? 'th' : 'td');
                  td.style.cssText = 'border:1px solid #cbd5e1;padding:7px 10px;text-align:left;vertical-align:top;white-space:pre-wrap;';
                  td.textContent = cellText || '';
                  tr.appendChild(td);
                });
                dtbl.appendChild(tr);
              });
              page.appendChild(dtbl);
            } else {
              var el = document.createElement(blk.type === 'heading' ? 'h4' : 'p');
              el.style.cssText = blk.type === 'heading'
                ? 'margin:16px 0 8px 0;font-size:1.02rem;font-weight:700;color:#1e293b;'
                : 'margin:0 0 10px 0;';
              if (blk.align && blk.align !== 'justify') el.style.textAlign = blk.align;
              (blk.runs || []).forEach(function (run) {
                var span = document.createElement(run.bold ? 'strong' : (run.italic ? 'em' : 'span'));
                if (run.bold && run.italic) span.style.fontStyle = 'italic';
                span.textContent = run.text || '';
                el.appendChild(span);
              });
              page.appendChild(el);
            }
          });
          bodyEl.appendChild(page);
          return;
        }

        if (data.kind === 'text') {
          var pre = document.createElement('pre');
          pre.style.cssText = 'margin:0;white-space:pre-wrap;word-break:break-word;font-family:inherit;font-size:.9rem;line-height:1.55;background:#fff;padding:18px;border-radius:8px;border:1px solid #e2e8f0;color:#0f172a;';
          pre.textContent = data.text || '';
          bodyEl.appendChild(pre);
          if (data.truncated) {
            var note = document.createElement('p');
            note.style.cssText = 'color:#64748b;font-size:.82rem;margin-top:8px;';
            note.textContent = 'Pratinjau dibatasi 512 KB pertama. Gunakan tombol Unduh untuk berkas lengkap.';
            bodyEl.appendChild(note);
          }
          return;
        }

        if (data.kind === 'table') {
          var tbl = document.createElement('table');
          tbl.style.cssText = 'width:100%;border-collapse:collapse;font-size:.84rem;background:#fff;';
          (data.rows || []).forEach(function (row, idx) {
            var tr = document.createElement('tr');
            if (idx === 0) tr.style.background = '#f1f5f9';
            (row || []).forEach(function (cell) {
              var td = document.createElement(idx === 0 ? 'th' : 'td');
              td.style.cssText = 'border:1px solid #e2e8f0;padding:6px 10px;text-align:left;';
              td.textContent = (cell !== null && cell !== undefined) ? String(cell) : '';
              tr.appendChild(td);
            });
            tbl.appendChild(tr);
          });
          bodyEl.appendChild(tbl);
          return;
        }

        if (data.kind === 'slides') {
          var slides = data.slides || [];
          if (!slides.length) {
            var emptyS = document.createElement('p');
            emptyS.textContent = 'Presentasi tidak memiliki teks slide yang dapat diekstrak.';
            bodyEl.appendChild(emptyS);
            return;
          }
          slides.forEach(function (s) {
            var card = document.createElement('div');
            card.style.cssText = 'background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;margin-bottom:12px;';
            var h = document.createElement('div');
            h.style.cssText = 'font-weight:700;color:#1d4ed8;margin-bottom:6px;font-size:.88rem;';
            h.textContent = 'Slide ' + s.number;
            card.appendChild(h);
            (s.lines || []).forEach(function (ln) {
              var p = document.createElement('p');
              p.style.cssText = 'margin:4px 0;font-size:.88rem;color:#0f172a;';
              p.textContent = ln;
              card.appendChild(p);
            });
            bodyEl.appendChild(card);
          });
          return;
        }

        if (data.kind === 'zip') {
          var info = document.createElement('p');
          info.style.cssText = 'margin:0 0 10px 0;font-size:.86rem;color:#475569;';
          info.textContent = 'Total isi arsip: ' + (data.total || 0) + ' item';
          bodyEl.appendChild(info);
          var zTbl = document.createElement('table');
          zTbl.style.cssText = 'width:100%;border-collapse:collapse;font-size:.84rem;background:#fff;';
          (data.entries || []).forEach(function (ent) {
            var tr = document.createElement('tr');
            var td1 = document.createElement('td');
            td1.style.cssText = 'border:1px solid #e2e8f0;padding:6px 10px;';
            td1.textContent = ent.name || '';
            var td2 = document.createElement('td');
            td2.style.cssText = 'border:1px solid #e2e8f0;padding:6px 10px;width:110px;text-align:right;color:#64748b;';
            td2.textContent = fmtPreviewBytes(ent.size || 0);
            tr.appendChild(td1);
            tr.appendChild(td2);
            zTbl.appendChild(tr);
          });
          bodyEl.appendChild(zTbl);
          return;
        }

        var msgP = document.createElement('p');
        msgP.style.cssText = 'background:#fff;padding:16px;border-radius:8px;border:1px solid #e2e8f0;color:#334155;';
        msgP.textContent = data.message || 'Pratinjau tidak tersedia untuk format berkas ini.';
        bodyEl.appendChild(msgP);
      })
      .catch(function () {
        metaEl.textContent = 'Error';
        var p = document.createElement('p');
        p.style.color = '#991b1b';
        p.textContent = 'Gagal memuat pratinjau dokumen.';
        bodyEl.appendChild(p);
      });
  }

  function closeAllRowMenus() {
    document.querySelectorAll('.act-menu').forEach(function (m) { m.hidden = true; });
  }

  function toggleRowMenu(ev, btn) {
    ev.stopPropagation();
    var menu = btn.nextElementSibling;
    if (!menu) return;
    var wasHidden = menu.hidden;
    closeAllRowMenus();
    menu.hidden = !wasHidden;
  }

  document.addEventListener('click', function () {
    closeAllRowMenus();
  });

  function closeAllRowMenus() {
    document.querySelectorAll('.act-menu').forEach(function (m) { m.hidden = true; });
  }

  function toggleRowMenu(ev, btn) {
    ev.stopPropagation();
    var menu = btn.nextElementSibling;
    if (!menu) return;
    var wasHidden = menu.hidden;
    closeAllRowMenus();
    if (wasHidden) {
      var r = btn.getBoundingClientRect();
      menu.style.top = (r.bottom + 4) + 'px';
      menu.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
      menu.hidden = false;
    }
  }

  document.addEventListener('click', function () {
    closeAllRowMenus();
  });
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
