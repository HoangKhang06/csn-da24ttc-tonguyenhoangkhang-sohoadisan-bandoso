<?php
session_start();
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/event_helpers.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

ensureEventSchema($pdo);

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($a === 'save') {
            $name = trim($_POST['name'] ?? '');
            $heritageRaw = trim((string)($_POST['heritage'] ?? '0'));
            $heritage = ($heritageRaw !== '' && (int)$heritageRaw > 0) ? (int)$heritageRaw : null;
            $start = !empty($_POST['start']) ? $_POST['start'] : null;
            $end = !empty($_POST['end']) ? $_POST['end'] : null;
            $calType = ($_POST['cal_type'] ?? 'duong_lich') === 'am_lich' ? 'am_lich' : 'duong_lich';
            $place = trim($_POST['place'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $note = trim($_POST['note'] ?? '');

            if ($name === '') {
                throw new RuntimeException('Vui lòng nhập tên sự kiện.');
            }
            if ($start && $end && $end < $start) {
                throw new RuntimeException('Ngày kết thúc không được nhỏ hơn ngày bắt đầu.');
            }

            if ($heritage !== null) {
                $chk = $pdo->prepare('SELECT 1 FROM DI_SAN_VAN_HOA WHERE MaDiSan = ? LIMIT 1');
                $chk->execute([$heritage]);
                if (!$chk->fetchColumn()) {
                    $heritage = null;
                }
            }

            $data = [
                $heritage,
                $name,
                $desc !== '' ? $desc : null,
                $start,
                $end,
                $calType,
                $place !== '' ? $place : null,
                $note !== '' ? $note : null,
            ];

            if ($id > 0) {
                $pdo->prepare('UPDATE SU_KIEN_VAN_HOA SET MaDiSan=?, TenSuKien=?, MoTa=?, NgayBatDau=?, NgayKetThuc=?, LoaiLich=?, DiaDiemToChuc=?, GhiChu=? WHERE MaSuKien=?')
                    ->execute([...$data, $id]);
                $msg = 'Đã cập nhật sự kiện.';
            } else {
                $pdo->prepare('INSERT INTO SU_KIEN_VAN_HOA (MaDiSan, TenSuKien, MoTa, NgayBatDau, NgayKetThuc, LoaiLich, DiaDiemToChuc, GhiChu) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute($data);
                $msg = 'Đã thêm sự kiện mới.';
            }
        } elseif ($a === 'delete' && $id > 0) {
            $pdo->prepare('DELETE FROM SU_KIEN_VAN_HOA WHERE MaSuKien=?')->execute([$id]);
            $msg = 'Đã xóa sự kiện.';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM SU_KIEN_VAN_HOA WHERE MaSuKien=?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch();
}

$heritages = $pdo->query("
    SELECT MIN(d.MaDiSan) AS MaDiSan, d.TenDiSan, MAX(x.TenXaPhuong) AS TenXaPhuong
    FROM DI_SAN_VAN_HOA d
    LEFT JOIN XA_PHUONG x ON x.MaXaPhuong = d.MaXaPhuong
    GROUP BY d.TenDiSan
    ORDER BY d.TenDiSan ASC
")->fetchAll();

if ($edit && !empty($edit['MaDiSan'])) {
    $foundInList = false;
    foreach ($heritages as $h) {
        if ((int)$h['MaDiSan'] === (int)$edit['MaDiSan']) {
            $foundInList = true;
            break;
        }
    }
    if (!$foundInList) {
        $stH = $pdo->prepare('SELECT MaDiSan, TenDiSan, NULL AS TenXaPhuong FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?');
        $stH->execute([(int)$edit['MaDiSan']]);
        if ($extraH = $stH->fetch()) {
            array_unshift($heritages, $extraH);
        }
    }
}

$rawEvents = $pdo->query('SELECT s.*, d.TenDiSan FROM SU_KIEN_VAN_HOA s LEFT JOIN DI_SAN_VAN_HOA d ON d.MaDiSan = s.MaDiSan')->fetchAll();

$today = new DateTimeImmutable('today');
$organized = sortAndGroupEventsByYear($rawEvents, $today);
$events = $organized['sorted'];
$yearGroups = $organized['grouped'];

$totalEvents = count($events);
$upcomingOrOngoing = 0;
$linkedEvents = 0;
foreach ($events as $item) {
    if (!empty($item['MaDiSan'])) {
        $linkedEvents++;
    }
    if (in_array($item['_schedule']['status_key'], ['upcoming', 'ongoing'], true)) {
        $upcomingOrOngoing++;
    }
}

function v($r, $k, $default = '') {
    $val = $r[$k] ?? $default;
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Quản lý sự kiện văn hóa | Di sản Vĩnh Long</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=20261220orb">
  <style>
    .events-admin-page {
      background: #f5f8fc;
      color: #1e293b;
    }
    .events-admin-wrap {
      max-width: 1320px;
    }
    .ev-page-head {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 22px;
    }
    .ev-kicker {
      display: inline-block;
      font-size: 0.74rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #2563eb;
      background: #eaf2ff;
      padding: 4px 10px;
      border-radius: 999px;
      margin-bottom: 8px;
    }
    .ev-page-head h1 {
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      color: #163a5f;
      margin: 0 0 4px;
    }
    .ev-page-head p {
      color: #64748b;
      margin: 0;
      font-size: 0.94rem;
    }
    .ev-stats-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 22px;
    }
    .ev-stat-box {
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 16px 20px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      box-shadow: 0 4px 14px rgba(15, 39, 68, 0.03);
    }
    .ev-stat-box span {
      display: block;
      font-size: 0.84rem;
      color: #64748b;
      font-weight: 500;
    }
    .ev-stat-box strong {
      display: block;
      font-size: 1.55rem;
      font-weight: 800;
      color: #163a5f;
      line-height: 1.2;
      margin-top: 2px;
    }
    .ev-stat-badge {
      width: 40px;
      height: 40px;
      border-radius: 11px;
      background: #eff6ff;
      color: #2563eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 1rem;
      flex-shrink: 0;
    }
    .ev-layout-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.15fr);
      gap: 22px;
      align-items: start;
    }
    .ev-panel {
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 6px 24px rgba(15, 39, 68, 0.045);
      overflow: hidden;
    }
    .ev-panel-head {
      padding: 17px 22px;
      border-bottom: 1px solid #eef2f6;
      background: linear-gradient(180deg, #ffffff 0%, #f9fbfd 100%);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }
    .ev-panel-title {
      margin: 0;
      font-size: 1.04rem;
      font-weight: 700;
      color: #163a5f;
    }
    .ev-panel-body {
      padding: 22px;
    }
    .ev-section-block {
      background: #f8fafc;
      border: 1px solid #e8eef5;
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 16px;
    }
    .ev-section-label {
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #475569;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .ev-section-label::before {
      content: "";
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #2563eb;
      display: inline-block;
    }
    .events-admin-page .form-label {
      font-size: 0.86rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }
    .events-admin-page .form-control,
    .events-admin-page .form-select {
      border-color: #cbd5e1;
      border-radius: 10px;
      min-height: 42px;
      font-size: 0.93rem;
      background-color: #fff;
      transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }
    .events-admin-page .form-control::placeholder {
      color: #94a3b8;
    }
    .events-admin-page .form-control:focus,
    .events-admin-page .form-select:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }
    .ev-picker-wrap {
      position: relative;
    }
    .ev-picker-display {
      width: 100%;
      min-height: 42px;
      background: #fff;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      padding: 8px 36px 8px 12px;
      text-align: left;
      font-size: 0.93rem;
      color: #1e293b;
      position: relative;
      cursor: pointer;
      transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }
    .ev-picker-display:hover,
    .ev-picker-display:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
      outline: none;
    }
    .ev-picker-display::after {
      content: "▾";
      position: absolute;
      right: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: #64748b;
      font-size: 0.9rem;
    }
    .ev-picker-menu {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      right: 0;
      background: #fff;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.14);
      z-index: 50;
      display: none;
      overflow: hidden;
    }
    .ev-picker-menu.is-open {
      display: block;
    }
    .ev-picker-search-box {
      padding: 8px 10px;
      border-bottom: 1px solid #eef2f6;
      background: #f8fafc;
    }
    .ev-picker-search-box input {
      width: 100%;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      padding: 6px 10px;
      font-size: 0.87rem;
      outline: none;
    }
    .ev-picker-search-box input:focus {
      border-color: #2563eb;
    }
    .ev-picker-list {
      max-height: 230px;
      overflow-y: auto;
      padding: 4px;
    }
    .ev-picker-item {
      width: 100%;
      border: none;
      background: transparent;
      text-align: left;
      padding: 8px 10px;
      border-radius: 8px;
      font-size: 0.89rem;
      color: #1e293b;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      cursor: pointer;
    }
    .ev-picker-item:hover {
      background: #eff6ff;
      color: #1d4ed8;
    }
    .ev-picker-item.is-selected {
      background: #2563eb;
      color: #fff;
      font-weight: 600;
    }
    .ev-picker-item.is-selected small {
      color: rgba(255,255,255,0.85);
    }
    .ev-picker-item small {
      color: #64748b;
      font-size: 0.77rem;
      white-space: nowrap;
    }
    .ev-cal-toggle {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 8px;
    }
    .ev-cal-option {
      position: relative;
    }
    .ev-cal-option input {
      position: absolute;
      opacity: 0;
      pointer-events: none;
    }
    .ev-cal-option label {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      min-height: 40px;
      margin: 0 !important;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      background: #fff;
      font-size: 0.87rem;
      font-weight: 600;
      color: #475569;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .ev-cal-option input:checked + label {
      background: #eff6ff;
      border-color: #2563eb;
      color: #1d4ed8;
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
    }
    .ev-form-actions {
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 10px;
      padding-top: 6px;
    }
    .ev-btn-save {
      background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
      border: none;
      color: #fff;
      font-weight: 600;
      padding: 10px 22px;
      border-radius: 10px;
      box-shadow: 0 4px 14px rgba(37, 99, 235, 0.24);
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .ev-btn-save:hover {
      color: #fff;
      transform: translateY(-1px);
      box-shadow: 0 6px 18px rgba(37, 99, 235, 0.32);
    }
    .ev-btn-cancel {
      background: #fff;
      border: 1px solid #cbd5e1;
      color: #475569;
      font-weight: 600;
      padding: 9px 18px;
      border-radius: 10px;
      text-decoration: none;
    }
    .ev-btn-cancel:hover {
      background: #f1f5f9;
      color: #1e293b;
    }
    .ev-search-box {
      max-width: 250px;
      min-height: 36px !important;
      font-size: 0.86rem !important;
      padding: 6px 12px;
    }
    .ev-count-pill {
      background: #eaf2ff;
      color: #1d4ed8;
      font-size: 0.78rem;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 999px;
    }
    .ev-list-table {
      margin: 0;
      vertical-align: middle;
    }
    .ev-list-table thead th {
      background: #f8fafc;
      color: #64748b;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      padding: 12px 16px;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }
    .ev-year-divider-row td {
      background: #eef4fb !important;
      color: #163a5f;
      font-size: 0.8rem;
      font-weight: 800;
      letter-spacing: 0.03em;
      text-transform: uppercase;
      padding: 8px 16px !important;
      border-top: 1px solid #d8e5f3;
      border-bottom: 1px solid #d8e5f3;
    }
    .ev-list-table tbody td {
      padding: 14px 16px;
      border-bottom: 1px solid #f1f5f9;
      font-size: 0.9rem;
    }
    .ev-list-table tbody tr:hover {
      background: #f8fbff;
    }
    .ev-list-table tbody tr.is-editing {
      background: #eff6ff;
    }
    .ev-item-title {
      font-weight: 700;
      color: #0f172a;
      display: block;
      margin-bottom: 3px;
    }
    .ev-item-sub {
      font-size: 0.81rem;
      color: #64748b;
      display: block;
    }
    .ev-tag-heritage {
      display: inline-block;
      font-size: 0.76rem;
      font-weight: 600;
      color: #1d4ed8;
      background: #eff6ff;
      border: 1px solid #dbeafe;
      padding: 2px 8px;
      border-radius: 6px;
      margin-top: 4px;
    }
    .ev-tag-independent {
      display: inline-block;
      font-size: 0.76rem;
      font-weight: 600;
      color: #475569;
      background: #f1f5f9;
      padding: 2px 8px;
      border-radius: 6px;
      margin-top: 4px;
    }
    .ev-tag-cal {
      display: inline-block;
      font-size: 0.74rem;
      font-weight: 600;
      padding: 2px 8px;
      border-radius: 6px;
      margin-top: 4px;
    }
    .ev-tag-cal.is-lunar {
      color: #9a3412;
      background: #fff7ed;
      border: 1px solid #fed7aa;
    }
    .ev-tag-cal.is-solar {
      color: #0369a1;
      background: #f0f9ff;
      border: 1px solid #bae6fd;
    }
    .ev-date-pill {
      display: inline-block;
      font-size: 0.81rem;
      font-weight: 600;
      color: #334155;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 4px 9px;
      border-radius: 8px;
    }
    .ev-status-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-size: 0.74rem;
      font-weight: 700;
      padding: 3px 9px;
      border-radius: 999px;
      margin-top: 5px;
    }
    .ev-status-pill.tone-warning {
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #fcd34d;
    }
    .ev-status-pill.tone-success {
      background: #dcfce7;
      color: #166534;
      border: 1px solid #86efac;
    }
    .ev-status-pill.tone-dark {
      background: #1e293b;
      color: #f8fafc;
    }
    .ev-status-pill.tone-secondary {
      background: #e2e8f0;
      color: #475569;
    }
    .ev-empty {
      text-align: center;
      padding: 42px 20px;
      color: #64748b;
    }
    @media (max-width: 992px) {
      .ev-layout-grid {
        grid-template-columns: 1fr;
      }
      .ev-stats-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body class="admin-page events-admin-page">
<header class="ds-admin-topbar">
  <div class="ds-admin-top-left">
    <button class="ds-icon-btn" type="button" id="adminMenuToggle" aria-label="Mở menu quản trị" aria-expanded="false">☰</button>
    <a class="ds-admin-brand" href="admin.php"><span class="ds-floating-orb" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span><span><strong>DI SẢN VĨNH LONG</strong><small>Không gian quản trị số</small></span></a>
    <div class="ds-breadcrumb"><span>Trang chủ</span><b>/</b><strong>Sự kiện văn hóa</strong></div>
  </div>
  <div class="ds-admin-top-actions">
    <a class="ds-fav-home-btn" href="index.php" title="Quay về bản đồ trang chủ">
        <span class="ds-fav-home-ico" aria-hidden="true">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
        </span>
        <span class="ds-fav-home-text">Trang chủ</span>
      </a>
  </div>
</header>
<div class="ds-admin-backdrop" id="adminMenuBackdrop"></div>
<aside class="ds-admin-drawer" id="adminDrawer" aria-hidden="true">
  <div class="ds-drawer-head"><div><strong>Không gian quản trị</strong><small>Các chức năng hệ thống</small></div><button type="button" class="ds-drawer-close" id="adminMenuClose" aria-label="Đóng menu">×</button></div>
  <a class="ds-drawer-link " href="admin.php"><span>▦</span><span><b>Quản lý di sản</b><small>Hồ sơ, hình ảnh và tư liệu</small></span></a>
  <a class="ds-drawer-link " href="admin_catalog.php"><span>⌘</span><span><b>Quản lý danh mục</b><small>Loại hình và địa giới</small></span></a>
  <a class="ds-drawer-link active_events" href="admin_events.php"><span>▣</span><span><b>Sự kiện văn hóa</b><small>Thêm và cập nhật sự kiện</small></span></a>
  <div class="ds-drawer-divider"></div>
  <a class="ds-drawer-link" href="index.php"><span>◎</span><span><b>Xem website</b><small>Trở về bản đồ di sản công khai</small></span></a>
  <div class="ds-drawer-account"><span class="ds-avatar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16.5a4.5 4.5 0 0 1 7 0"/></svg></span><div><b><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></b><small>Đang đăng nhập</small></div></div>
  <a class="ds-drawer-logout" href="admin_logout.php">↪　Đăng xuất</a>
</aside>
<script>
(function(){const drawer=document.getElementById('adminDrawer'),backdrop=document.getElementById('adminMenuBackdrop'),toggle=document.getElementById('adminMenuToggle'),close=document.getElementById('adminMenuClose');function openMenu(){drawer.classList.add('is-open');backdrop.classList.add('is-visible');drawer.setAttribute('aria-hidden','false');toggle.setAttribute('aria-expanded','true')}function closeMenu(){drawer.classList.remove('is-open');backdrop.classList.remove('is-visible');drawer.setAttribute('aria-hidden','true');toggle.setAttribute('aria-expanded','false')}toggle?.addEventListener('click',openMenu);close?.addEventListener('click',closeMenu);backdrop?.addEventListener('click',closeMenu);document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMenu()});const pb=document.getElementById('adminProfileToggle'),pop=document.getElementById('adminProfilePop');pb?.addEventListener('click',e=>{e.stopPropagation();pop.classList.toggle('show')});document.addEventListener('click',e=>{if(pop&&!pop.contains(e.target)&&e.target!==pb)pop.classList.remove('show')})})();
</script>

<main class="container events-admin-wrap py-4">
  <div class="ev-page-head">
    <div>
      <span class="ev-kicker">LỊCH VĂN HÓA &amp; LỄ HỘI</span>
      <h1>Quản lý sự kiện văn hóa</h1>
      <p>Thêm mới và cập nhật lịch sự kiện trên địa bàn.</p>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="alert alert-success mb-3"><?= v(['m' => $msg], 'm') ?></div>
  <?php endif; ?>
  <?php if ($err): ?>
    <div class="alert alert-danger mb-3"><?= v(['m' => $err], 'm') ?></div>
  <?php endif; ?>

  <div class="ev-stats-grid">
    <div class="ev-stat-box">
      <div>
        <span>Tổng số sự kiện</span>
        <strong><?= $totalEvents ?></strong>
      </div>
      <span class="ev-stat-badge">▣</span>
    </div>
    <div class="ev-stat-box">
      <div>
        <span>Sắp / đang diễn ra</span>
        <strong><?= $upcomingOrOngoing ?></strong>
      </div>
      <span class="ev-stat-badge">◷</span>
    </div>
    <div class="ev-stat-box">
      <div>
        <span>Gắn với di sản</span>
        <strong><?= $linkedEvents ?></strong>
      </div>
      <span class="ev-stat-badge">◈</span>
    </div>
  </div>

  <div class="ev-layout-grid">
    <!-- CỘT TRÁI: BIỂU MẪU THÊM / SỬA -->
    <section class="ev-panel">
      <div class="ev-panel-head">
        <h2 class="ev-panel-title"><?= $edit ? 'Chỉnh sửa sự kiện #' . (int)$edit['MaSuKien'] : 'Thêm sự kiện mới' ?></h2>
        <?php if ($edit): ?>
          <a class="ev-btn-cancel btn-sm" href="admin_events.php">+ Tạo mới</a>
        <?php endif; ?>
      </div>

      <div class="ev-panel-body">
        <form method="post">
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int)($edit['MaSuKien'] ?? 0) ?>">

          <div class="ev-section-block">
            <div class="ev-section-label">Thông tin chung</div>
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label" for="evName">Tên sự kiện <span class="text-danger">*</span></label>
                <input id="evName" class="form-control" name="name" required placeholder="Nhập tên sự kiện..." value="<?= v($edit ?? [], 'TenSuKien') ?>">
              </div>
              <div class="col-12">
                <label class="form-label" for="evHeritageDisplay">Di sản liên quan</label>
                <?php
                  $selectedHeritageId = (int)($edit['MaDiSan'] ?? 0);
                  $selectedHeritageLabel = 'Sự kiện độc lập';
                  foreach ($heritages as $h) {
                      if ((int)$h['MaDiSan'] === $selectedHeritageId) {
                          $selectedHeritageLabel = $h['TenDiSan'] . (!empty($h['TenXaPhuong']) ? ' (' . $h['TenXaPhuong'] . ')' : '');
                          break;
                      }
                  }
                ?>
                <div class="ev-picker-wrap" id="heritagePicker">
                  <input type="hidden" name="heritage" id="evHeritageValue" value="<?= $selectedHeritageId ?>">
                  <button type="button" class="ev-picker-display" id="evHeritageDisplay" aria-expanded="false">
                    <?= e($selectedHeritageLabel) ?>
                  </button>
                  <div class="ev-picker-menu" id="evHeritageMenu">
                    <div class="ev-picker-search-box">
                      <input type="text" id="evHeritageSearch" placeholder="Tìm di sản...">
                    </div>
                    <div class="ev-picker-list" id="evHeritageList">
                      <button type="button" class="ev-picker-item <?= $selectedHeritageId === 0 ? 'is-selected' : '' ?>" data-value="0" data-label="Sự kiện độc lập">
                        <span>Sự kiện độc lập</span>
                      </button>
                      <?php foreach ($heritages as $h): ?>
                        <?php
                          $hId = (int)$h['MaDiSan'];
                          $hSub = !empty($h['TenXaPhuong']) ? $h['TenXaPhuong'] : '';
                          $hFull = $h['TenDiSan'] . ($hSub !== '' ? ' (' . $hSub . ')' : '');
                        ?>
                        <button type="button" class="ev-picker-item <?= $selectedHeritageId === $hId ? 'is-selected' : '' ?>" data-value="<?= $hId ?>" data-label="<?= e($hFull) ?>">
                          <span><?= e($h['TenDiSan']) ?></span>
                          <?php if ($hSub !== ''): ?><small><?= e($hSub) ?></small><?php endif; ?>
                        </button>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="ev-section-block">
            <div class="ev-section-label">Thời gian &amp; Địa điểm</div>
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label">Loại lịch</label>
                <?php $curCal = ($edit['LoaiLich'] ?? 'duong_lich') === 'am_lich' ? 'am_lich' : 'duong_lich'; ?>
                <div class="ev-cal-toggle">
                  <div class="ev-cal-option">
                    <input type="radio" name="cal_type" id="calSolar" value="duong_lich" <?= $curCal === 'duong_lich' ? 'checked' : '' ?>>
                    <label for="calSolar">☀️ Dương lịch</label>
                  </div>
                  <div class="ev-cal-option">
                    <input type="radio" name="cal_type" id="calLunar" value="am_lich" <?= $curCal === 'am_lich' ? 'checked' : '' ?>>
                    <label for="calLunar">🌙 Âm lịch</label>
                  </div>
                </div>
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="evStart">Ngày bắt đầu</label>
                <input id="evStart" class="form-control" type="date" name="start" value="<?= v($edit ?? [], 'NgayBatDau') ?>">
              </div>
              <div class="col-sm-6">
                <label class="form-label" for="evEnd">Ngày kết thúc</label>
                <input id="evEnd" class="form-control" type="date" name="end" value="<?= v($edit ?? [], 'NgayKetThuc') ?>">
              </div>
              <div class="col-12">
                <label class="form-label" for="evPlace">Địa điểm tổ chức</label>
                <input id="evPlace" class="form-control" name="place" placeholder="Nhập địa điểm..." value="<?= v($edit ?? [], 'DiaDiemToChuc') ?>">
              </div>
            </div>
          </div>

          <div class="ev-section-block mb-3">
            <div class="ev-section-label">Nội dung chi tiết</div>
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label" for="evDesc">Mô tả sự kiện</label>
                <textarea id="evDesc" class="form-control" rows="3" name="description" placeholder="Nhập mô tả..."><?= v($edit ?? [], 'MoTa') ?></textarea>
              </div>
              <div class="col-12">
                <label class="form-label" for="evNote">Ghi chú bổ sung</label>
                <textarea id="evNote" class="form-control" rows="2" name="note" placeholder="Nhập ghi chú (ví dụ ngày âm lịch, lưu ý)..."><?= v($edit ?? [], 'GhiChu') ?></textarea>
              </div>
            </div>
          </div>

          <div class="ev-form-actions">
            <?php if ($edit): ?>
              <a class="ev-btn-cancel" href="admin_events.php">Hủy chỉnh sửa</a>
            <?php endif; ?>
            <button type="submit" class="btn ev-btn-save">
              <?= $edit ? 'Cập nhật sự kiện' : 'Lưu sự kiện' ?>
            </button>
          </div>
        </form>
      </div>
    </section>

    <!-- CỘT PHẢI: DANH SÁCH SỰ KIỆN -->
    <section class="ev-panel">
      <div class="ev-panel-head">
        <div class="d-flex align-items-center gap-2">
          <h2 class="ev-panel-title">Danh sách sự kiện</h2>
          <span class="ev-count-pill"><?= $totalEvents ?></span>
        </div>
        <input type="search" id="eventSearchInput" class="form-control ev-search-box" placeholder="Tìm nhanh tên, địa điểm...">
      </div>

      <?php if ($yearGroups): ?>
        <div class="table-responsive">
          <table class="table ev-list-table" id="eventsTable">
            <thead>
              <tr>
                <th>Sự kiện &amp; Địa điểm</th>
                <th>Thời gian &amp; Trạng thái</th>
                <th class="text-end">Thao tác</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($yearGroups as $grp): ?>
                <tr class="ev-year-divider-row" data-year-header="1">
                  <td colspan="3">📅 <?= e($grp['label']) ?> (<?= count($grp['items']) ?> sự kiện)</td>
                </tr>
                <?php foreach ($grp['items'] as $ev): ?>
                  <?php
                    $isEditing = $edit && (int)$edit['MaSuKien'] === (int)$ev['MaSuKien'];
                    $sch = $ev['_schedule'];
                  ?>
                  <tr class="<?= $isEditing ? 'is-editing' : '' ?>" data-event-row="1">
                    <td>
                      <span class="ev-item-title"><?= e($ev['TenSuKien']) ?></span>
                      <span class="ev-item-sub"><?= e($ev['DiaDiemToChuc'] ?: 'Chưa cập nhật địa điểm') ?></span>
                      <div class="d-flex flex-wrap gap-1">
                        <?php if (!empty($ev['TenDiSan'])): ?>
                          <span class="ev-tag-heritage"><?= e($ev['TenDiSan']) ?></span>
                        <?php else: ?>
                          <span class="ev-tag-independent">Sự kiện độc lập</span>
                        <?php endif; ?>
                        <span class="ev-tag-cal <?= $sch['calendar_type'] === 'am_lich' ? 'is-lunar' : 'is-solar' ?>">
                          <?= $sch['calendar_type'] === 'am_lich' ? '🌙' : '☀️' ?> <?= e($sch['calendar_label']) ?>
                        </span>
                      </div>
                    </td>
                    <td>
                      <span class="ev-date-pill d-block"><?= e($sch['date_label']) ?></span>
                      <span class="ev-status-pill tone-<?= e($sch['badge_tone']) ?>">● <?= e($sch['status_text']) ?></span>
                    </td>
                    <td class="text-end text-nowrap">
                      <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int)$ev['MaSuKien'] ?>">Sửa</a>
                      <form method="post" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn xóa sự kiện này?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$ev['MaSuKien'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="ev-empty">
          <p class="fw-semibold mb-1">Chưa có sự kiện nào</p>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>

<script>
(function () {
  const input = document.getElementById('eventSearchInput');
  const table = document.getElementById('eventsTable');
  if (input && table) {
    input.addEventListener('input', function () {
      const q = this.value.trim().toLowerCase();
      const rows = Array.from(table.querySelectorAll('tbody tr'));
      rows.forEach(row => {
        if (row.dataset.eventRow === '1') {
          const text = row.textContent.toLowerCase();
          row.style.display = text.includes(q) ? '' : 'none';
        }
      });
      for (let i = 0; i < rows.length; i++) {
        if (rows[i].dataset.yearHeader === '1') {
          let hasVisible = false;
          for (let j = i + 1; j < rows.length && rows[j].dataset.yearHeader !== '1'; j++) {
            if (rows[j].style.display !== 'none') {
              hasVisible = true;
              break;
            }
          }
          rows[i].style.display = hasVisible ? '' : 'none';
        }
      }
    });
  }

  const picker = document.getElementById('heritagePicker');
  const displayBtn = document.getElementById('evHeritageDisplay');
  const menu = document.getElementById('evHeritageMenu');
  const searchInput = document.getElementById('evHeritageSearch');
  const hiddenVal = document.getElementById('evHeritageValue');
  const list = document.getElementById('evHeritageList');

  if (picker && displayBtn && menu && searchInput && hiddenVal && list) {
    function openPicker() {
      menu.classList.add('is-open');
      displayBtn.setAttribute('aria-expanded', 'true');
      searchInput.value = '';
      filterItems('');
      setTimeout(() => searchInput.focus(), 10);
    }
    function closePicker() {
      menu.classList.remove('is-open');
      displayBtn.setAttribute('aria-expanded', 'false');
    }
    function filterItems(q) {
      const needle = q.trim().toLowerCase();
      list.querySelectorAll('.ev-picker-item').forEach(btn => {
        const txt = btn.textContent.toLowerCase();
        btn.style.display = txt.includes(needle) ? '' : 'none';
      });
    }

    displayBtn.addEventListener('click', () => {
      if (menu.classList.contains('is-open')) closePicker();
      else openPicker();
    });

    searchInput.addEventListener('input', () => filterItems(searchInput.value));

    list.addEventListener('click', e => {
      const item = e.target.closest('.ev-picker-item');
      if (!item) return;
      hiddenVal.value = item.dataset.value || '0';
      displayBtn.textContent = item.dataset.label || '';
      list.querySelectorAll('.ev-picker-item').forEach(b => b.classList.remove('is-selected'));
      item.classList.add('is-selected');
      closePicker();
    });

    document.addEventListener('click', e => {
      if (!picker.contains(e.target)) closePicker();
    });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') closePicker();
    });
  }
})();
</script>
</body>
</html>
