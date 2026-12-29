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
                ?>
                <tr>
                  <td style="font-weight:500;">
                    <?php if ($isDir): ?>
                      <a href="/folder/<?= e($current_folder_id) ?>?path=<?= e(rawurlencode($itemPath)) ?>" class="ellipsis-name" title="<?= e($itemName) ?>" style="color:var(--text);text-decoration:none;">📂 <?= e($itemName) ?></a>
                    <?php else: ?>
                      <span class="ellipsis-name" title="<?= e($itemName) ?>">📄 <?= e($itemName) ?></span>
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
                      <?php if ($can_write): ?>
                        <button type="button" class="btn" style="background:#fff3e0;color:#9a4d00;border:1px solid #fcd34d;padding:4px 10px;font-size:.8rem;margin-left:6px;" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="1" onclick="openRenameModal(this.dataset.name, this.dataset.path, '1')">Ubah Nama</button>
                      <?php endif; ?>
                    <?php else: ?>
                      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <a href="/download?folder_id=<?= e($current_folder_id) ?>&amp;path=<?= e(rawurlencode($itemPath)) ?>" class="btn" style="background:#eff6ff;color:#1d4ed8;text-decoration:none;padding:4px 10px;font-size:.8rem;">Unduh</a>
                        <?php if ($can_delete): ?>
                          <button type="button" class="btn btn-danger" style="padding:4px 10px;font-size:.8rem;" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="0" onclick="openDeleteModal(this.dataset.name, this.dataset.path)">Hapus</button>
                        <?php endif; ?>
                        <?php if ($can_write): ?>
                          <button type="button" class="btn" style="background:#fff3e0;color:#9a4d00;border:1px solid #fcd34d;padding:4px 10px;font-size:.8rem;" data-name="<?= e($itemName) ?>" data-path="<?= e($itemPath) ?>" data-isdir="0" onclick="openRenameModal(this.dataset.name, this.dataset.path, '0')">Ubah Nama</button>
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
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
