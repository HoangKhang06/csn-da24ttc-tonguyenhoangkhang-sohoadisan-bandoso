<?php
session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
require __DIR__ . '/../app/config.php';

// Nhận điều kiện lọc
$q = trim($_GET['q'] ?? '');
$type = (int)($_GET['type'] ?? 0);
$province = (int)($_GET['province'] ?? 0);
$commune = (int)($_GET['commune'] ?? 0);
$address = trim($_GET['address'] ?? '');

// Truy vấn di sản đã công bố
$sql = "
    SELECT
        d.*,
        l.TenLoai,
        x.TenXaPhuong,
        t.TenTinh,
        (
            SELECT h.DuongDan
            FROM HINH_ANH_DI_SAN h
            WHERE h.MaDiSan = d.MaDiSan
            ORDER BY h.LaAnhDaiDien DESC, h.ThuTuHienThi
            LIMIT 1
        ) AS Anh
    FROM DI_SAN_VAN_HOA d
    JOIN LOAI_DI_SAN l ON l.MaLoai = d.MaLoai
    LEFT JOIN XA_PHUONG x ON x.MaXaPhuong = d.MaXaPhuong
    LEFT JOIN TINH_THANH t ON t.MaTinh = x.MaTinh
    WHERE d.TrangThaiCho = 'cong_bo'
";

$args = [];

// Từ khóa $q chỉ dùng để tìm & zoom trên bản đồ phía client, không cắt danh sách trong khung bên trái

// Lọc loại
if ($type > 0) {
    $sql .= " AND d.MaLoai = ?";
    $args[] = $type;
}

// Lọc tỉnh/thành
if ($province > 0) {
    $sql .= " AND x.MaTinh = ?";
    $args[] = $province;
}

// Lọc xã/phường
if ($commune > 0) {
    $sql .= " AND d.MaXaPhuong = ?";
    $args[] = $commune;
}

// Lọc địa chỉ
if ($address !== '') {
    $sql .= " AND d.DiaChi LIKE ?";
    $args[] = "%$address%";
}

$sql .= " ORDER BY d.TenDiSan";

$stmt = $pdo->prepare($sql);
$stmt->execute($args);
$places = $stmt->fetchAll();

// Danh sách tên di sản đã công bố dùng cho gợi ý tìm kiếm tức thì
$searchSuggestions = $pdo->query("
    SELECT MaDiSan, TenDiSan
    FROM DI_SAN_VAN_HOA
    WHERE TrangThaiCho = 'cong_bo'
    ORDER BY TenDiSan
")->fetchAll();


// Lấy loại di sản từ database
$types = $pdo->query("
    SELECT MaLoai, TenLoai
    FROM LOAI_DI_SAN
    ORDER BY TenLoai
")->fetchAll();

// Lấy tỉnh/thành
$provinces = $pdo->query("
    SELECT MaTinh, TenTinh
    FROM TINH_THANH
    ORDER BY TenTinh
")->fetchAll();

// Lấy xã/phường
$communes = $pdo->query("
    SELECT MaXaPhuong, MaTinh, TenXaPhuong
    FROM XA_PHUONG
    ORDER BY TenXaPhuong
")->fetchAll();

// Dữ liệu có tọa độ để hiển thị bản đồ
$mapRows = array_values(array_filter(
    $places,
    fn($p) => $p['ViDo'] !== null && $p['KinhDo'] !== null
));
// Lấy danh sách mã di sản đã yêu thích của người dùng hiện tại
$favoriteIds = [];
if (!empty($_SESSION['user_id'])) {
    try {
        $favStmt = $pdo->prepare("SELECT MaDiSan FROM YEU_THICH_DI_SAN WHERE MaNguoiDung = ?");
        $favStmt->execute([(int)$_SESSION['user_id']]);
        $favoriteIds = array_map('intval', $favStmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        $favoriteIds = [];
    }
}
$favoriteMap = array_flip($favoriteIds);
function diSanIcon(string $type): string {
    $name = mb_strtolower($type, 'UTF-8');
    if (str_contains($name, 'lễ hội')) return '🎉';
    if (str_contains($name, 'làng nghề')) return '🧺';
    if (str_contains($name, 'bảo tàng')) return '🏛️';
    if (str_contains($name, 'đình') || str_contains($name, 'chùa')) return '🛕';
    if (str_contains($name, 'kiến trúc')) return '🏯';
    if (str_contains($name, 'lịch sử')) return '🏺';
    return '📍';
}

function diSanTheme(string $type): string {
    $name = mb_strtolower($type, 'UTF-8');
    if (str_contains($name, 'bảo tàng')) return 'museum';
    if (str_contains($name, 'lịch sử')) return 'history';
    if (str_contains($name, 'đình') || str_contains($name, 'chùa')) return 'temple';
    if (str_contains($name, 'kiến trúc')) return 'arch';
    if (str_contains($name, 'lễ hội')) return 'festival';
    if (str_contains($name, 'làng nghề')) return 'craft';
    return 'default';
}

function diSanLocationLabel(array $p): string {
    $parts = [];
    $diaChi = trim((string)($p['DiaChi'] ?? ''));
    $xa = trim((string)($p['TenXaPhuong'] ?? ''));
    $tinh = trim((string)($p['TenTinh'] ?? ''));
    if ($diaChi !== '') $parts[] = $diaChi;
    if ($xa !== '') $parts[] = $xa;
    if ($tinh !== '') $parts[] = $tinh;
    return $parts ? implode(', ', $parts) : 'Chưa cập nhật địa chỉ';
}

?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Di sản Vĩnh Long | Khám phá bản đồ văn hóa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=20261225gmap3">

<style>
.popup-actions {
  display: flex !important;
  flex-wrap: wrap !important;
  align-items: center !important;
  gap: 8px !important;
  margin-top: 10px !important;
}
.popup-actions .popup-btn-detail {
  flex: 1 1 100% !important;
  width: 100% !important;
  padding: 8px 12px !important;
  font-size: 13px !important;
  font-weight: 700 !important;
  line-height: 1.2 !important;
  text-align: center !important;
  white-space: nowrap !important;
  border-radius: 999px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  cursor: pointer !important;
  text-decoration: none !important;
  box-sizing: border-box !important;
}
.popup-actions .popup-route-toggle,
.popup-actions .popup-btn-start {
  flex: 1 1 calc(50% - 4px) !important;
  min-width: 0 !important;
  padding: 7px 10px !important;
  font-size: 12.5px !important;
  font-weight: 700 !important;
  line-height: 1.2 !important;
  text-align: center !important;
  white-space: nowrap !important;
  border-radius: 999px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  gap: 4px !important;
  cursor: pointer !important;
  text-decoration: none !important;
  box-sizing: border-box !important;
}
.popup-actions .popup-btn-start {
  border: 0 !important;
  background: #1a73e8 !important;
  color: #fff !important;
}
.popup-actions .popup-btn-start:hover {
  background: #1558b0 !important;
}

/* Nút GPS nằm trong bản đồ, ngay phía trên nút + / - */
.gmaps-map-locate-wrap {
  position: absolute;
  right: 10px;
  bottom: 100px;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
}
.gmaps-map-locate-wrap .gmaps-circle-icon-btn {
  width: 44px;
  height: 44px;
  min-width: 44px;
  padding: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  box-shadow: 0 1px 5px rgba(0,0,0,.35);
}
</style>
</head>
<body class="explorer-page gmaps-mode">

<!-- Giao diện bản đồ toàn màn hình kiểu Google Maps -->
<div class="gmaps-viewport" id="explore">
 <!-- Bản đồ nền toàn màn hình -->
 <div id="map"></div>

 <!-- Nút định vị đặt ngay phía trên cụm phóng to/thu nhỏ của Leaflet -->
 <div class="gmaps-map-locate-wrap">
   <button type="button" id="publicLocateQuick" class="gmaps-circle-icon-btn is-gps-unavailable" title="Chưa xác định vị trí" aria-label="Chưa xác định vị trí" data-gps="unavailable">
    <!-- Chưa lấy được GPS: vòng nét đứt có gạch chéo -->
    <svg class="gps-state-icon gps-unavailable-icon" width="28" height="28" viewBox="0 0 32 32" fill="none" aria-hidden="true">
     <circle cx="16" cy="16" r="11.5" stroke="currentColor" stroke-width="2.5" stroke-dasharray="4.2 4.2" opacity=".8"/>
     <path d="M10 10L22 22" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/>
    </svg>
    <!-- Đã lấy được GPS: biểu tượng định vị -->
    <svg class="gps-state-icon gps-available-icon" width="28" height="28" viewBox="0 0 32 32" fill="none" aria-hidden="true" style="display:none">
     <circle cx="16" cy="16" r="12" stroke="currentColor" stroke-width="2.2"/>
     <path d="M22.5 8.5L18.5 18.5L8.5 22.5L12.5 12.5L22.5 8.5Z" fill="currentColor" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
     <circle cx="16" cy="16" r="2" fill="currentColor"/>
    </svg>
   </button>
 </div>


 <!-- Lớp phủ giao diện nổi phía trên bản đồ -->
 <div class="gmaps-overlay-top">
  <!-- Cụm bên trái: Thanh tìm kiếm kiểu Google Maps + Nút Bộ lọc + Chips loại hình -->
  <div class="gmaps-left-cluster">
   <form method="get" class="gmaps-search-pill nav-search-tools" id="gmapsSearchForm">
    <button type="button" class="gmaps-drawer-btn" id="openPublicNavDrawer" title="Mở menu điều hướng & tiện ích" aria-label="Menu điều hướng">☰</button>
    <a class="gmaps-mini-brand" href="index.php" title="Di sản Vĩnh Long"><span class="ds-floating-orb ds-orb-mini" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span></a>
    <div class="gmaps-input-wrap">
     <input id="searchKeyword" name="q" value="<?= e($q) ?>" class="gmaps-keyword-input" placeholder="Tìm di sản, địa điểm trên bản đồ..." aria-label="Tìm di sản" autocomplete="off">
     <div id="publicSearchSuggestions" class="heritage-suggestions" role="listbox" aria-label="Gợi ý di sản"></div>
    </div>
    <button type="submit" class="gmaps-icon-action" title="Tìm kiếm" aria-label="Tìm kiếm">⌕</button>
    <span class="gmaps-pill-divider" aria-hidden="true"></span>
    <button type="button" class="gmaps-filter-trigger <?= ($type > 0 || $province > 0 || $commune > 0 || $address !== '') ? 'has-active' : '' ?>" id="toggleFilterPopover" aria-expanded="false" title="Bộ lọc nâng cao">
     <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
     <span>Bộ lọc</span>
    </button>

    <!-- Popover Bộ lọc gom gọn toàn bộ các trường lọc -->
    <div class="gmaps-filter-popover" id="gmapsFilterPopover" role="dialog" aria-label="Bộ lọc tìm kiếm di sản">
     <div class="gmaps-filter-head">
      <strong>Bộ lọc tìm kiếm &amp; Lân cận</strong>
      <button type="button" class="gmaps-filter-close" id="closeFilterPopover" aria-label="Đóng bộ lọc">✕</button>
     </div>
     <div class="gmaps-filter-grid">
      <div class="gmaps-filter-field">
       <label for="filterType">Loại hình di sản</label>
       <select id="filterType" name="type" class="form-select form-select-sm">
        <option value="0">Tất cả loại hình</option>
        <?php foreach ($types as $t): ?><option value="<?= $t['MaLoai'] ?>" <?= $type === (int)$t['MaLoai'] ? 'selected' : '' ?>><?= e($t['TenLoai']) ?></option><?php endforeach; ?>
       </select>
      </div>
      <div class="gmaps-filter-field">
       <label for="filterProvince">Tỉnh / Thành phố</label>
       <select id="filterProvince" name="province" class="form-select form-select-sm">
        <option value="0">Tất cả tỉnh / thành</option>
        <?php foreach ($provinces as $p): ?><option value="<?= $p['MaTinh'] ?>" <?= $province === (int)$p['MaTinh'] ? 'selected' : '' ?>><?= e($p['TenTinh']) ?></option><?php endforeach; ?>
       </select>
      </div>
      <div class="gmaps-filter-field">
       <label for="filterCommune">Xã / Phường</label>
       <select id="filterCommune" name="commune" class="form-select form-select-sm">
        <option value="0">Chọn khu vực trước</option>
        <?php foreach ($communes as $c): ?><option value="<?= $c['MaXaPhuong'] ?>" data-province="<?= $c['MaTinh'] ?>" <?= $commune === (int)$c['MaXaPhuong'] ? 'selected' : '' ?>><?= e($c['TenXaPhuong']) ?></option><?php endforeach; ?>
       </select>
      </div>
      <div class="gmaps-filter-field">
       <label for="filterAddress">Địa chỉ cụ thể</label>
       <input id="filterAddress" name="address" value="<?= e($address) ?>" class="form-control form-control-sm" placeholder="Nhập tên đường, ấp, khóm...">
      </div>
     </div>

     <div class="gmaps-filter-nearby-box">
      <label for="radiusSelect">Tìm di sản quanh vị trí đã chọn</label>
      <div class="d-flex gap-2 align-items-center">
       <select id="radiusSelect" class="form-select form-select-sm" style="max-width:105px" aria-label="Bán kính">
        <option value="2000">2 km</option>
        <option value="5000" selected>5 km</option>
        <option value="10000">10 km</option>
        <option value="20000">20 km</option>
       </select>
       <button type="button" id="nearbyButton" class="btn btn-sm btn-outline-primary flex-fill">Quét gần tôi</button>
       <button type="button" id="resetNearby" class="btn btn-sm btn-light border" title="Đặt lại bộ lọc">↺ Đặt lại</button>
      </div>
     </div>

     <div class="gmaps-filter-footer">
      <a href="index.php" class="btn btn-sm btn-light border">Xóa tất cả</a>
      <button type="submit" class="btn btn-sm btn-primary px-3">Áp dụng lọc</button>
     </div>
    </div>
   </form>

   <!-- Dải chips loại hình di sản nằm ngang có nút mũi tên cuộn trái/phải -->
   <div class="gmaps-chips-shell" id="gmapsChipsShell">
    <button type="button" class="gmaps-chip-arrow is-hidden" id="chipScrollPrev" title="Xem loại hình trước" aria-label="Cuộn trái">‹</button>
    <div class="heritage-category-filters gmaps-category-chips" id="heritageCategoryFilters" aria-label="Lọc nhanh theo loại hình di sản">
     <button type="button" class="heritage-filter-chip <?= $type === 0 ? 'active' : '' ?>" data-type-id="0"><span class="filter-chip-icon">✦</span><span>Tất cả</span></button>
     <?php foreach ($types as $t): ?>
      <button type="button" class="heritage-filter-chip <?= $type === (int)$t['MaLoai'] ? 'active' : '' ?>" data-type-id="<?= (int)$t['MaLoai'] ?>"><span class="filter-chip-icon"><?= diSanIcon($t['TenLoai']) ?></span><span><?= e($t['TenLoai']) ?></span></button>
     <?php endforeach; ?>
    </div>
    <button type="button" class="gmaps-chip-arrow" id="chipScrollNext" title="Xem thêm loại hình" aria-label="Cuộn phải">›</button>
   </div>
  </div>

  <!-- Cụm bên phải ngang hàng thanh đầu: Icon Vị trí + Yêu thích + Quản trị viên (giữ nguyên) -->
  <div class="gmaps-right-cluster">
   <?php if (!empty($_SESSION['user_id'])): ?>
    <a class="gmaps-circle-icon-btn" id="navFavLink" href="favorites.php" title="Di sản yêu thích" aria-label="Di sản yêu thích">♡</a>
   <?php endif; ?>

   <button type="button" id="locateMe" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>

   <!-- Giữ nguyên menu Quản trị viên / Tài khoản -->
   <div class="ds-user-menu gmaps-user-card">
    <?php if (!empty($_SESSION['admin_id'])): ?>
     <button type="button" class="ds-user-trigger" id="publicAccountToggle" aria-expanded="false"><span class="ds-user-avatar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16.5a4.5 4.5 0 0 1 7 0"/></svg></span><span class="ds-user-label"><b><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></b><small>Quản trị viên</small></span><span class="ds-user-arrow">⌄</span></button>
     <div class="ds-user-popover" id="publicAccountPopover"><div class="ds-user-pop-head"><span class="ds-user-avatar large"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16.5a4.5 4.5 0 0 1 7 0"/></svg></span><span><b><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></b><small>Tài khoản quản trị</small></span></div><a href="admin.php">⚙　Vào trang quản trị</a><a class="logout" href="admin_logout.php">↪　Đăng xuất</a></div>
    <?php elseif (!empty($_SESSION['user_id'])): ?>
     <button type="button" class="ds-user-trigger" id="publicAccountToggle" aria-expanded="false"><span class="ds-user-avatar"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><span class="ds-user-label"><b><?= e($_SESSION['user_name'] ?? 'Người dùng') ?></b><small>Tài khoản người dùng</small></span><span class="ds-user-arrow">⌄</span></button>
     <div class="ds-user-popover" id="publicAccountPopover"><div class="ds-user-pop-head"><span class="ds-user-avatar large"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><span><b><?= e($_SESSION['user_name'] ?? 'Người dùng') ?></b><small>Tài khoản người dùng</small></span></div><a href="favorites.php">♡　Di sản yêu thích</a><a class="logout" href="logout.php">↪　Đăng xuất</a></div>
    <?php else: ?>
     <a class="ds-login-link" href="login.php">Đăng nhập</a>
     <a class="ds-register-link" href="register.php">Đăng ký</a>
    <?php endif; ?>
   </div>
  </div>
 </div>

 <!-- Ngăn kéo Menu điều hướng bên trái (mở từ nút ☰ trên thanh tìm kiếm) -->
 <div class="ds-public-backdrop" id="publicNavBackdrop"></div>
 <aside class="ds-public-nav-drawer" id="publicNavDrawer" aria-hidden="true" aria-label="Menu điều hướng chính">
  <div class="ds-pub-drawer-head">
   <a class="ds-pub-brand" href="index.php">
    <span class="ds-floating-orb" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span>
    <span><strong>DI SẢN VĨNH LONG</strong><small>Không gian văn hóa số</small></span>
   </a>
   <button type="button" class="ds-drawer-close" id="closePublicNavDrawer" aria-label="Đóng menu">×</button>
  </div>

  <div class="ds-pub-drawer-section">
   <div class="ds-pub-section-label">KHÁM PHÁ &amp; TIỆN ÍCH</div>
   <a class="ds-pub-link active" href="index.php">
    <span class="ds-pub-ico">🗺️</span>
    <span><b>Bản đồ di sản số</b><small>Tra cứu trực quan toàn tỉnh</small></span>
   </a>
   <a class="ds-pub-link" href="events.php">
    <span class="ds-pub-ico">📅</span>
    <span><b>Sự kiện</b><small>Lịch lễ hội &amp; hoạt động văn hóa</small></span>
   </a>
   <?php if (!empty($_SESSION['user_id'])): ?>
    <a class="ds-pub-link" href="favorites.php">
     <span class="ds-pub-ico">♥</span>
     <span><b>Di sản yêu thích</b><small>Danh sách địa điểm đã lưu (<?= count($favoriteIds) ?>)</small></span>
    </a>
   <?php else: ?>
    <a class="ds-pub-link" href="login.php?redirect=favorites.php" title="Đăng nhập để xem danh sách yêu thích">
     <span class="ds-pub-ico">♡</span>
     <span><b>Di sản yêu thích</b><small>Đăng nhập tài khoản khách để lưu &amp; xem</small></span>
    </a>
   <?php endif; ?>
   <button type="button" class="ds-pub-link w-100 text-start border-0 bg-transparent" id="drawerOpenPlaceListBtn">
    <span class="ds-pub-ico">🏛️</span>
    <span><b>Danh sách di sản (<?= count($places) ?>)</b><small>Mở bảng danh sách địa điểm</small></span>
   </button>
  </div>

  <div class="ds-pub-drawer-divider"></div>

  <div class="ds-pub-drawer-section">
   <div class="ds-pub-section-label">TÀI KHOẢN</div>
   <?php if (!empty($_SESSION['admin_id'])): ?>
    <div class="ds-pub-account-box">
     <span class="ds-user-avatar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16.5a4.5 4.5 0 0 1 7 0"/></svg></span>
     <div><b><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></b><small>Đang đăng nhập quản trị</small></div>
    </div>
    <a class="ds-pub-link" href="admin.php"><span class="ds-pub-ico">⚙</span><span><b>Không gian quản trị</b><small>Quản lý hồ sơ, danh mục &amp; sự kiện</small></span></a>
    <a class="ds-pub-link text-danger" href="admin_logout.php"><span class="ds-pub-ico">↪</span><span><b>Đăng xuất</b><small>Thoát phiên quản trị</small></span></a>
   <?php elseif (!empty($_SESSION['user_id'])): ?>
    <div class="ds-pub-account-box">
     <span class="ds-user-avatar"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span>
     <div><b><?= e($_SESSION['user_name'] ?? 'Người dùng') ?></b><small>Tài khoản khách đã đăng nhập</small></div>
    </div>
    <a class="ds-pub-link text-danger" href="logout.php"><span class="ds-pub-ico">↪</span><span><b>Đăng xuất</b><small>Thoát tài khoản hiện tại</small></span></a>
   <?php else: ?>
    <a class="ds-pub-link" href="login.php"><span class="ds-pub-ico">🔑</span><span><b>Đăng nhập</b><small>Truy cập danh sách yêu thích của bạn</small></span></a>
    <a class="ds-pub-link" href="register.php"><span class="ds-pub-ico">✨</span><span><b>Đăng ký tài khoản khách</b><small>Tạo tài khoản miễn phí để lưu di sản</small></span></a>
   <?php endif; ?>
  </div>
 </aside>

 <!-- Bảng danh sách di sản nổi bên trái kiểu Google Maps (có thể thu gọn) -->
 <aside class="place-sidebar gmaps-side-drawer" id="gmapsSideDrawer" aria-label="Danh sách di sản">
  <div class="sidebar-heading">
   <div class="sidebar-heading-info">
    <div class="sidebar-title-row">
     <strong>Danh sách di sản</strong>
    </div>
    <small>Nhấn vào thẻ để định vị trên bản đồ</small>
   </div>
   <button type="button" class="gmaps-drawer-close" id="closeSidebarBtn" title="Thu gọn danh sách" aria-label="Thu gọn danh sách">◀</button>
  </div>

  <!-- Thanh tìm kiếm nhanh trong danh sách -->
  <div class="sidebar-quick-filter">
   <div class="sidebar-quick-search">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
    <input type="search" id="sidebarQuickSearch" placeholder="Lọc nhanh tên di sản, xã/phường..." autocomplete="off" aria-label="Lọc nhanh trong danh sách">
    <button type="button" class="sidebar-quick-clear" id="sidebarQuickClear" title="Xóa từ khóa" aria-label="Xóa từ khóa" hidden>×</button>
   </div>
  </div>

  <div id="placeList" class="place-list">
   <?php foreach ($places as $p): ?>
    <?php
      $theme = diSanTheme($p['TenLoai']);
      $icon = diSanIcon($p['TenLoai']);
      $locLabel = diSanLocationLabel($p);
      $isFav = !empty($_SESSION['user_id']) && isset($favoriteMap[(int)$p['MaDiSan']]);
    ?>
    <article class="place-item theme-<?= e($theme) ?>" data-id="<?= (int)$p['MaDiSan'] ?>" data-type-id="<?= (int)$p['MaLoai'] ?>" data-search="<?= e(mb_strtolower(($p['TenDiSan'] ?? '') . ' ' . $locLabel . ' ' . ($p['TenLoai'] ?? ''), 'UTF-8')) ?>" title="Nhấn để xem trên bản đồ">
     <div class="place-thumb <?= $p['Anh'] ? 'has-img' : 'is-placeholder theme-' . e($theme) ?>">
      <?php if ($p['Anh']): ?>
       <img src="<?= e($p['Anh']) ?>" alt="<?= e($p['TenDiSan']) ?>" loading="lazy">
      <?php else: ?>
       <div class="place-thumb-placeholder">
        <span class="thumb-placeholder-ico"><?= $icon ?></span>
        <span class="thumb-placeholder-txt"><?= e($p['TenLoai']) ?></span>
       </div>
      <?php endif; ?>
     </div>

     <div class="place-item-content">
      <div class="place-item-top">
       <span class="place-type badge-<?= e($theme) ?>">
        <span class="place-type-icon"><?= $icon ?></span>
        <span class="place-type-label"><?= e($p['TenLoai']) ?></span>
       </span>

       <?php if (!empty($_SESSION['user_id'])): ?>
        <form method="post" action="favorite_action.php" class="d-inline js-favorite-form" data-id="<?= (int)$p['MaDiSan'] ?>">
         <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
         <input type="hidden" name="id" value="<?= (int)$p['MaDiSan'] ?>">
         <input type="hidden" name="return" value="index.php">
         <button type="submit" class="btn-fav-compact <?= $isFav ? 'is-favorited' : '' ?>" data-fav-btn="<?= (int)$p['MaDiSan'] ?>" data-fav-mode="icon" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" title="<?= $isFav ? 'Bỏ yêu thích' : 'Thêm yêu thích' ?>"><?= $isFav ? '♥' : '♡' ?></button>
        </form>
       <?php endif; ?>
      </div>

      <h3 class="place-item-title"><?= e($p['TenDiSan']) ?></h3>

      <div class="place-item-bottom">
       <p class="place-item-addr" title="<?= e($locLabel) ?>">
        <span class="addr-pin" aria-hidden="true">📍</span>
        <span><?= e($locLabel) ?></span>
       </p>
       <a class="place-detail-link" href="detail.php?id=<?= (int)$p['MaDiSan'] ?>" title="Xem hồ sơ chi tiết">
        <span>Chi tiết</span>
       </a>
      </div>
     </div>
    </article>
   <?php endforeach; ?>
   <?php if (!$places): ?>
    <div class="empty-state">Chưa có di sản phù hợp với điều kiện tìm kiếm.</div>
   <?php else: ?>
    <div class="empty-state sidebar-search-empty" id="sidebarSearchEmpty" hidden>Không tìm thấy di sản khớp từ khóa.</div>
   <?php endif; ?>
  </div>
 </aside>

 <!-- Nút mở lại danh sách khi đang thu gọn -->
 <button type="button" class="gmaps-reopen-drawer" id="reopenSidebarBtn" title="Mở danh sách di sản">
  <span>☰ Danh sách di sản</span>
 </button>

 <div id="navHud" class="nav-hud" aria-label="Điều khiển dẫn đường" style="display:none;">
  <div class="nav-hud-info">
    <strong id="navHudTitle">Dẫn đường trực tiếp</strong>
    <span id="navHudMeta"></span>
  </div>
  <div class="nav-hud-actions">
    <button type="button" id="btnNavStop" class="nav-hud-btn nav-hud-stop">■ Dừng</button>
  </div>
</div>

 <!-- Chú thích & thông báo chỉ đường nổi phía dưới bản đồ -->
 <div class="gmaps-bottom-bar">
  
  <div id="mapFeedback" class="map-feedback gmaps-feedback-card" aria-live="polite"></div>
 </div>
</div>

<script>
(function(){
 const account=document.getElementById('publicAccountToggle'),pop=document.getElementById('publicAccountPopover');
 account?.addEventListener('click',e=>{e.stopPropagation();const open=pop.classList.toggle('is-visible');account.setAttribute('aria-expanded',open?'true':'false')});
 document.addEventListener('click',e=>{if(pop&&!pop.contains(e.target)&&!account?.contains(e.target)){pop.classList.remove('is-visible');account?.setAttribute('aria-expanded','false')}});
 document.getElementById('publicLocateQuick')?.addEventListener('click',()=>document.getElementById('locateMe')?.click());

 // Đóng/mở Popover Bộ lọc
 const filterBtn=document.getElementById('toggleFilterPopover');
 const filterPop=document.getElementById('gmapsFilterPopover');
 const closeFilterBtn=document.getElementById('closeFilterPopover');
 filterBtn?.addEventListener('click',e=>{
  e.stopPropagation();
  const isOpen=filterPop.classList.toggle('is-open');
  filterBtn.setAttribute('aria-expanded',isOpen?'true':'false');
 });
 closeFilterBtn?.addEventListener('click',()=>{
  filterPop?.classList.remove('is-open');
  filterBtn?.setAttribute('aria-expanded','false');
 });
 document.addEventListener('click',e=>{
  if(filterPop && !filterPop.contains(e.target) && !filterBtn?.contains(e.target)){
   filterPop.classList.remove('is-open');
   filterBtn?.setAttribute('aria-expanded','false');
  }
 });

 // Đóng/mở Menu điều hướng bên trái (nút ☰ trên thanh tìm kiếm)
 const pubNavDrawer=document.getElementById('publicNavDrawer');
 const pubNavBackdrop=document.getElementById('publicNavBackdrop');
 const openPubNavBtn=document.getElementById('openPublicNavDrawer');
 const closePubNavBtn=document.getElementById('closePublicNavDrawer');
 function setPublicNavOpen(open){
  pubNavDrawer?.classList.toggle('is-open',open);
  pubNavBackdrop?.classList.toggle('is-visible',open);
  pubNavDrawer?.setAttribute('aria-hidden',open?'false':'true');
 }
 openPubNavBtn?.addEventListener('click',()=>setPublicNavOpen(true));
 closePubNavBtn?.addEventListener('click',()=>setPublicNavOpen(false));
 pubNavBackdrop?.addEventListener('click',()=>setPublicNavOpen(false));
 document.addEventListener('keydown',e=>{if(e.key==='Escape')setPublicNavOpen(false);});

 // Đóng/mở Drawer danh sách di sản bên trái
 const drawer=document.getElementById('gmapsSideDrawer');
 const closeDrawer=document.getElementById('closeSidebarBtn');
 const reopenDrawer=document.getElementById('reopenSidebarBtn');
 const drawerOpenPlaceListBtn=document.getElementById('drawerOpenPlaceListBtn');
 function setDrawerCollapsed(collapsed){
  drawer?.classList.toggle('is-collapsed',collapsed);
  reopenDrawer?.classList.toggle('is-visible',collapsed);
 }
 closeDrawer?.addEventListener('click',()=>setDrawerCollapsed(true));
 reopenDrawer?.addEventListener('click',()=>setDrawerCollapsed(false));
 drawerOpenPlaceListBtn?.addEventListener('click',()=>{
  setPublicNavOpen(false);
  setDrawerCollapsed(false);
 });
 if (new URLSearchParams(window.location.search).get('open_list') === '1') {
  setDrawerCollapsed(false);
 }

 // Mũi tên cuộn ngang cho dải chips loại hình di sản
 const chipsTrack=document.getElementById('heritageCategoryFilters');
 const chipPrev=document.getElementById('chipScrollPrev');
 const chipNext=document.getElementById('chipScrollNext');
 function updateChipArrows(){
  if(!chipsTrack||!chipPrev||!chipNext)return;
  const maxScroll=chipsTrack.scrollWidth-chipsTrack.clientWidth;
  if(maxScroll<=4){
   chipPrev.classList.add('is-hidden');
   chipNext.classList.add('is-hidden');
   return;
  }
  chipPrev.classList.toggle('is-hidden',chipsTrack.scrollLeft<=4);
  chipNext.classList.toggle('is-hidden',chipsTrack.scrollLeft>=maxScroll-4);
 }
 chipPrev?.addEventListener('click',()=>chipsTrack?.scrollBy({left:-220,behavior:'smooth'}));
 chipNext?.addEventListener('click',()=>chipsTrack?.scrollBy({left:220,behavior:'smooth'}));
 chipsTrack?.addEventListener('scroll',updateChipArrows,{passive:true});
 window.addEventListener('resize',updateChipArrows);
 setTimeout(updateChipArrows,80);
})();
</script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const places = <?= json_encode($mapRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const map = L.map('map', {scrollWheelZoom: true, zoomControl: false}).setView([10.25,105.95], 9);
L.control.zoom({position: 'bottomright'}).addTo(map);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
const markers = new Map();
let currentPosition = null;
let searchOrigin = null;
let userMarker = null;
let nearbyCircle = null;
const listItems = [...document.querySelectorAll('.place-item')];
const statusEl = document.getElementById('mapFeedback');
function esc(value){return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
const isLoggedIn = <?= !empty($_SESSION['user_id']) ? 'true' : 'false' ?>;
const csrfToken = <?= json_encode($_SESSION['csrf_token']) ?>;
const favoriteIds = new Set(<?= json_encode(array_values($favoriteIds)) ?>.map(Number));
const searchSuggestions = <?= json_encode($searchSuggestions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function iconForPlace(place, selected=false){
 const type=String(place.TenLoai||'').toLowerCase();
 const symbol=type.includes('lễ hội')?'🎉':type.includes('làng nghề')?'🧺':type.includes('bảo tàng')?'🏛️':(type.includes('đình')||type.includes('chùa'))?'🛕':type.includes('kiến trúc')?'🏯':type.includes('lịch sử')?'🏺':'📍';
 return L.divIcon({className:'heritage-marker-wrap',html:`<span class="heritage-marker ${selected?'selected':''}">${symbol}</span>`,iconSize:selected?[36,36]:[32,32],iconAnchor:selected?[18,18]:[16,16]});
}
let selectedPlaceId = null;
let routeLayer = null;
let routeStartMarker = null;
let selectedRouteTarget = null;
function setSelectedMarker(id){
 selectedPlaceId=Number(id);
 markers.forEach((marker, markerId)=>{const place=places.find(p=>Number(p.MaDiSan)===markerId);if(place)marker.setIcon(iconForPlace(place,markerId===selectedPlaceId));});
 listItems.forEach(el=>{
  const isAct = Number(el.dataset.id)===selectedPlaceId;
  el.classList.toggle('active', isAct);
  if(isAct && !el.classList.contains('type-hidden') && !el.classList.contains('search-hidden')){
   el.scrollIntoView({behavior:'smooth', block:'nearest'});
  }
 });
}


function updateFavoriteButtons(heritageId, isFavorited, totalCount) {
 const idNum = Number(heritageId);
 if (isFavorited) {
  favoriteIds.add(idNum);
 } else {
  favoriteIds.delete(idNum);
 }

 document.querySelectorAll(`[data-fav-btn="${idNum}"]`).forEach(btn => {
  btn.classList.toggle('is-favorited', isFavorited);
  btn.setAttribute('aria-pressed', isFavorited ? 'true' : 'false');
  btn.title = isFavorited ? 'Bỏ yêu thích' : 'Thêm yêu thích';
  if (btn.dataset.favMode === 'label') {
   btn.textContent = isFavorited ? '♥ Đã thích' : '♡ Yêu thích';
  } else {
   btn.textContent = isFavorited ? '♥' : '♡';
  }
 });

 const navFavLink = document.getElementById('navFavLink');
 if (navFavLink) {
  const hasAny = typeof totalCount === 'number' ? totalCount > 0 : favoriteIds.size > 0;
  navFavLink.classList.toggle('has-favorites', hasAny);
  navFavLink.textContent = hasAny ? '♥' : '♡';
 }
}

document.addEventListener('submit', async (ev) => {
 const form = ev.target.closest('.js-favorite-form');
 if (!form) return;
 ev.preventDefault();
 ev.stopPropagation();

 const id = Number(form.dataset.id || form.querySelector('input[name="id"]')?.value || 0);
 if (!id) return;

 const btn = form.querySelector('button');
 if (btn?.dataset.loading === '1') return;
 if (btn) btn.dataset.loading = '1';

 const wasFavorited = favoriteIds.has(id);
 // Cập nhật giao diện ngay lập tức để phản hồi mượt mà
 updateFavoriteButtons(id, !wasFavorited);

 try {
  const res = await fetch(form.getAttribute('action') || 'favorite_action.php', {
   method: 'POST',
   headers: {
    'X-Requested-With': 'XMLHttpRequest',
    'Accept': 'application/json'
   },
   body: new FormData(form)
  });

  if (res.status === 401) {
   window.location.href = 'login.php';
   return;
  }

  const data = await res.json();
  if (res.ok && data.success) {
   updateFavoriteButtons(id, Boolean(data.favorited), Number(data.count));
   // Cập nhật lại nội dung popup nếu marker đang mở
   const marker = markers.get(id);
   const place = places.find(item => Number(item.MaDiSan) === id);
   if (marker && place) {
    marker.setPopupContent(popupHtml(place));
   }
  } else {
   updateFavoriteButtons(id, wasFavorited);
   if (data?.message) alert(data.message);
  }
 } catch (err) {
  updateFavoriteButtons(id, wasFavorited);
 } finally {
  if (btn) delete btn.dataset.loading;
 }
});

function formatPlaceLocation(p){
 const parts = [p.DiaChi, p.TenXaPhuong, p.TenTinh].map(v => String(v ?? '').trim()).filter(Boolean);
 return parts.length ? parts.join(', ') : 'Chưa cập nhật địa chỉ';
}
function popupHtml(p){
 const lat=Number(p.ViDo), lng=Number(p.KinhDo);
 const id=Number(p.MaDiSan);
 const isFav=favoriteIds.has(id);
 const locText=formatPlaceLocation(p);
 return `<div class="heritage-popup">${p.Anh?`<img src="${esc(p.Anh)}" alt="">`:''}<span>${esc(p.TenLoai)}</span><h3>${esc(p.TenDiSan)}</h3><p>${esc(locText)}</p><div class="popup-actions"><a class="popup-btn-detail" href="detail.php?id=${id}">Xem chi tiết</a><button type="button" class="popup-route-toggle" data-route-id="${id}" onclick="startRouteTo(${lat},${lng},${JSON.stringify(String(p.TenDiSan)).replace(/"/g,'&quot;')})">${(typeof routeLayer!=='undefined'&&routeLayer&&typeof selectedRouteTarget!=='undefined'&&selectedRouteTarget&&Math.abs(selectedRouteTarget.lat-Number(lat))<0.000001&&Math.abs(selectedRouteTarget.lng-Number(lng))<0.000001)?'× Xóa':'↗ Đường đi'}</button><button type="button" class="popup-btn-start" onclick="startNavigationFromPopup(${lat},${lng},${JSON.stringify(String(p.TenDiSan)).replace(/"/g,'&quot;')})">▶ Bắt đầu</button>${isLoggedIn?`<form method="post" action="favorite_action.php" class="js-favorite-form" data-id="${id}"><input type="hidden" name="csrf_token" value="${csrfToken}"><input type="hidden" name="id" value="${id}"><input type="hidden" name="return" value="index.php"><button type="submit" class="btn-fav-toggle ${isFav?'is-favorited':''}" data-fav-btn="${id}" data-fav-mode="label" aria-pressed="${isFav?'true':'false'}">${isFav?'♥ Đã thích':'♡ Yêu thích'}</button></form>`:''}</div></div>`;
}
places.forEach(p=>{
 const lat=Number(p.ViDo), lng=Number(p.KinhDo);
 if(!Number.isFinite(lat)||!Number.isFinite(lng)) return;
 const marker=L.marker([lat,lng],{icon:iconForPlace(p),title:p.TenDiSan}).addTo(map).bindPopup(popupHtml(p),{maxWidth:290});
 marker.on('click',()=>{searchOrigin={lat,lng,label:p.TenDiSan,id:Number(p.MaDiSan)};setSelectedMarker(p.MaDiSan);});
 markers.set(Number(p.MaDiSan),marker);
});

function focusPlace(id){
 const marker=markers.get(Number(id)); if(!marker)return;
 const ll=marker.getLatLng();
 map.flyTo(ll,17,{duration:1.1});
 marker.openPopup();
 setSelectedMarker(id);
 const selected=places.find(p=>Number(p.MaDiSan)===Number(id));
 if(selected){searchOrigin={lat:Number(selected.ViDo),lng:Number(selected.KinhDo),label:selected.TenDiSan,id:Number(id)};selectedRouteTarget={lat:Number(selected.ViDo),lng:Number(selected.KinhDo),label:selected.TenDiSan};}
}
document.querySelectorAll('.focus-place').forEach(btn=>btn.addEventListener('click',()=>focusPlace(btn.dataset.id)));
listItems.forEach(el=>el.addEventListener('click',ev=>{if(!ev.target.closest('a,button'))focusPlace(el.dataset.id);}));
document.getElementById('resetMap')?.addEventListener('click',()=>{
 listItems.forEach(el=>el.classList.remove('active'));
 selectedPlaceId=null;markers.forEach((marker,id)=>{const place=places.find(p=>Number(p.MaDiSan)===id);if(place)marker.setIcon(iconForPlace(place));});selectedRouteTarget=null;
 resetNearby('Đang hiển thị các di sản thuộc bộ lọc hiện tại.');
});
function clearRoute(showMessage=true){
 if(routeLayer){map.removeLayer(routeLayer);routeLayer=null;}
 if(routeStartMarker){map.removeLayer(routeStartMarker);routeStartMarker=null;}
 selectedRouteTarget=null;
 document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
 if(showMessage) statusEl.textContent='Đã xóa đường đi.';
}
function getCurrentGps(){
 return new Promise((resolve,reject)=>{
  if(!navigator.geolocation){
   const e=new Error('Trình duyệt không hỗ trợ định vị. Vui lòng dùng trình duyệt hỗ trợ GPS.');
   e.code=0; reject(e); return;
  }
  navigator.geolocation.getCurrentPosition(
   pos=>resolve({lat:pos.coords.latitude,lng:pos.coords.longitude}),
   err=>{
    let message='Chưa lấy được vị trí hiện tại. Hãy kiểm tra dịch vụ vị trí của thiết bị và thử lại.';
    if(err.code===1) message='Website chưa được cấp quyền vị trí. Hãy cho phép quyền vị trí trong trình duyệt.';
    else if(err.code===2) message='Thiết bị hiện chưa xác định được vị trí. Hãy bật dịch vụ vị trí/GPS rồi thử lại.';
    else if(err.code===3) message='Thiết bị mất quá nhiều thời gian để xác định vị trí. Hãy thử lại hoặc bấm nút vị trí trước khi chỉ đường.';
    const e=new Error(message); e.code=err.code; reject(e);
   },
   {enableHighAccuracy:false,timeout:30000,maximumAge:60000}
  );
 });
}
async function startRouteTo(lat,lng,label){
 const targetLat=Number(lat), targetLng=Number(lng), targetLabel=String(label||'Địa điểm đã chọn');
 if(routeLayer && selectedRouteTarget && Math.abs(selectedRouteTarget.lat-targetLat)<0.000001 && Math.abs(selectedRouteTarget.lng-targetLng)<0.000001){
  clearRoute();
  return false;
 }
 // Ưu tiên tọa độ GPS đã được nút vị trí xác định trước đó.
 // Nếu chưa có tọa độ trong phiên hiện tại thì mới yêu cầu trình duyệt lấy GPS.
 statusEl.textContent='Đang kiểm tra vị trí GPS để tìm đường...';
 let origin;
 try{
  origin=currentPosition || await getCurrentGps();
  currentPosition=origin;
  setGpsButtonState(true);
 }catch(err){
  // Không xóa trạng thái/vị trí đã có chỉ vì một lần lấy GPS mới bị timeout.
  if(err.code===1 || err.code===2 || err.code===3) {
   if(err.code===1) setGpsButtonState(false);
  }
  selectedRouteTarget=null;
  document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
  statusEl.textContent=(err.message||'Bạn cần bật GPS và cho phép website truy cập vị trí để sử dụng chức năng chỉ đường.')+' Bản đồ và các chức năng xem di sản vẫn sử dụng bình thường.';
  return false;
 }
 selectedRouteTarget={lat:targetLat,lng:targetLng,label:targetLabel};
 document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
 const activeButton=document.querySelector(`.popup-route-toggle[data-route-id="${[...places].find(p=>Number(p.ViDo)===targetLat && Number(p.KinhDo)===targetLng)?.MaDiSan || ''}"]`);
 if(activeButton) activeButton.textContent='× Xóa';
 statusEl.textContent='Đã xác định GPS. Đang tìm đường...';
 try{
  const url=`https://router.project-osrm.org/route/v1/driving/${origin.lng},${origin.lat};${targetLng},${targetLat}?overview=full&geometries=geojson&steps=true`;
  const response=await fetch(url);
  if(!response.ok) throw new Error('Dịch vụ tìm đường hiện không phản hồi. Vui lòng thử lại sau.');
  const data=await response.json();
  if(data.code!=='Ok'||!data.routes?.length) throw new Error('Không tìm được tuyến đường phù hợp đến địa điểm này.');
  const route=data.routes[0];
  if(routeLayer){map.removeLayer(routeLayer);routeLayer=null;}
  if(routeStartMarker){map.removeLayer(routeStartMarker);routeStartMarker=null;}
  routeLayer=L.geoJSON(route.geometry,{style:{color:'#1769aa',weight:6,opacity:.88}}).addTo(map);
  routeStartMarker=L.circleMarker([origin.lat,origin.lng],{radius:8,color:'#fff',weight:3,fillColor:'#16834a',fillOpacity:1}).addTo(map).bindPopup('Vị trí xuất phát của bạn');
  document.querySelectorAll('.popup-route-toggle').forEach(btn=>{
   const p=places.find(item=>String(item.MaDiSan)===btn.dataset.routeId);
   if(p && Math.abs(Number(p.ViDo)-targetLat)<0.000001 && Math.abs(Number(p.KinhDo)-targetLng)<0.000001) btn.textContent='× Xóa đường đi';
  });
  map.fitBounds(routeLayer.getBounds(),{padding:[35,35]});
  const km=(route.distance/1000).toFixed(1);
  const mins=Math.max(1,Math.round(route.duration/60));
  const steps=(route.legs||[]).flatMap(leg=>leg.steps||[]).filter(s=>s.maneuver&&s.maneuver.type!=='arrive').slice(0,8).map(s=>s.name||'Tiếp tục di chuyển');
  statusEl.innerHTML=`<strong>Tuyến đến ${esc(targetLabel)}</strong><br>Quãng đường khoảng ${km} km · Thời gian ước tính ${mins} phút <details><summary>Xem các chặng đường</summary><ol>${steps.map(s=>`<li>${esc(s)}</li>`).join('')}</ol></details><small>Tuyến đường ô tô tham khảo từ OpenStreetMap/OSRM.</small>`;
  return true;
 }catch(err){
  if(routeLayer){map.removeLayer(routeLayer);routeLayer=null;}
  if(routeStartMarker){map.removeLayer(routeStartMarker);routeStartMarker=null;}
  selectedRouteTarget=null;
  document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
  statusEl.textContent=err.message||'Không thể tạo tuyến đường.';
  return false;
 }
}
window.startRouteTo=startRouteTo;
// Gợi ý & phóng to di sản trên bản đồ khi tìm ở thanh tìm kiếm bên trên (tách biệt hoàn toàn với lọc trong khung danh sách)
(() => {
 const form=document.getElementById('gmapsSearchForm');
 const input=document.getElementById('searchKeyword');
 const box=document.getElementById('publicSearchSuggestions');
 if(!input || !box) return;
 const normalize=value=>String(value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/đ/g,'d').replace(/Đ/g,'D').toLowerCase();

 function zoomToMatchedPlace(placeId, keywordText) {
  const idNum = Number(placeId || 0);
  let target = idNum ? places.find(p => Number(p.MaDiSan) === idNum) : null;
  if (!target && keywordText) {
   const nq = normalize(keywordText.trim());
   if (nq) {
    const candidates = places
     .map(p => {
      const name = normalize(p.TenDiSan);
      const addr = normalize(formatPlaceLocation(p));
      const score = name === nq ? 0 : name.startsWith(nq) ? 1 : name.includes(nq) ? 2 : addr.includes(nq) ? 3 : 9;
      return { place: p, score };
     })
     .filter(x => x.score < 9)
     .sort((a, b) => a.score - b.score || String(a.place.TenDiSan).localeCompare(String(b.place.TenDiSan), 'vi'));
    if (candidates.length) target = candidates[0].place;
   }
  }
  if (!target) {
   if (statusEl) statusEl.textContent = 'Không tìm thấy di sản có tọa độ khớp từ khóa trên bản đồ.';
   return false;
  }
  const targetId = Number(target.MaDiSan);
  const marker = markers.get(targetId);
  if (marker && !map.hasLayer(marker)) {
   marker.addTo(map);
  }
  focusPlace(targetId);
  if (statusEl) statusEl.textContent = `Đã định vị: ${target.TenDiSan}`;
  return true;
 }

 function render(){
  const q=input.value.trim();
  box.innerHTML='';
  if(q.length<1){box.classList.remove('show');return;}
  const nq=normalize(q);
  const matches=searchSuggestions.map(item=>({...item,score:(normalize(item.TenDiSan).startsWith(nq)?0:normalize(item.TenDiSan).includes(nq)?1:2)}))
   .filter(item=>item.score<2)
   .sort((a,b)=>a.score-b.score || String(a.TenDiSan).localeCompare(String(b.TenDiSan),'vi'))
   .slice(0,8);
  if(!matches.length){box.classList.remove('show');return;}
  matches.forEach(item=>{
   const a=document.createElement('a');
   a.href='#';
   a.className='heritage-suggestion-item';
   a.textContent=item.TenDiSan;
   a.addEventListener('click', e => {
    e.preventDefault();
    input.value = item.TenDiSan;
    box.classList.remove('show');
    zoomToMatchedPlace(item.MaDiSan, item.TenDiSan);
   });
   box.appendChild(a);
  });
  box.classList.add('show');
 }

 if (form) {
  form.addEventListener('submit', e => {
   const hasAdvancedFilter =
    Number(document.getElementById('filterType')?.value || 0) > 0 ||
    Number(document.getElementById('filterProvince')?.value || 0) > 0 ||
    Number(document.getElementById('filterCommune')?.value || 0) > 0 ||
    (document.getElementById('filterAddress')?.value || '').trim() !== '';
   if (!hasAdvancedFilter) {
    e.preventDefault();
    box.classList.remove('show');
    const q = input.value.trim();
    if (!q) {
     if (markers.size) {
      const visible = [...markers.values()].filter(m => map.hasLayer(m));
      if (visible.length) map.fitBounds(L.featureGroup(visible).getBounds().pad(.12));
     }
     return;
    }
    zoomToMatchedPlace(0, q);
   }
  });
 }

 input.addEventListener('input',render);
 input.addEventListener('focus',render);
 document.addEventListener('click',e=>{if(!e.target.closest('.nav-search-tools'))box.classList.remove('show');});
 input.addEventListener('keydown',e=>{if(e.key==='Escape')box.classList.remove('show');});

 // Nếu mở trang kèm tham số ?q= thì tự động zoom tới di sản khớp trên bản đồ
 const initialQ = input.value.trim();
 if (initialQ) {
  setTimeout(() => zoomToMatchedPlace(0, initialQ), 250);
 }
})();

function setOrigin(lat,lng,label){
 searchOrigin={lat,lng,label};
 if(userMarker)map.removeLayer(userMarker);
 userMarker=L.marker([lat,lng],{title:label}).addTo(map).bindPopup(`<strong>${esc(label)}</strong>`);
 map.flyTo([lat,lng],15,{duration:1});
 userMarker.openPopup();
 if(nearbyCircle)map.removeLayer(nearbyCircle);
}
// Chỉ cập nhật giao diện nút GPS; không thay đổi luồng định vị hiện có.
const publicLocateQuick = document.getElementById('publicLocateQuick');
function setGpsButtonState(available){
 const unavailableIcon = publicLocateQuick?.querySelector('.gps-unavailable-icon');
 const availableIcon = publicLocateQuick?.querySelector('.gps-available-icon');
 if(!publicLocateQuick) return;
 publicLocateQuick.dataset.gps = available ? 'available' : 'unavailable';
 publicLocateQuick.classList.toggle('is-gps-available', available);
 publicLocateQuick.classList.toggle('is-gps-unavailable', !available);
 if(unavailableIcon) unavailableIcon.style.display = available ? 'none' : 'block';
 if(availableIcon) availableIcon.style.display = available ? 'block' : 'none';
 const label = available ? 'Đã xác định vị trí GPS' : 'Chưa xác định vị trí';
 publicLocateQuick.title = label;
 publicLocateQuick.setAttribute('aria-label', label);
}
// Nếu trình duyệt đã cấp quyền từ trước, cập nhật đúng biểu tượng ngay khi mở trang.
if(navigator.permissions?.query){
 navigator.permissions.query({name:'geolocation'}).then(permission=>{
  setGpsButtonState(permission.state === 'granted');
  permission.addEventListener?.('change',()=>setGpsButtonState(permission.state === 'granted'));
 }).catch(()=>{});
}
document.getElementById('locateMe').addEventListener('click',()=>{
 if(!navigator.geolocation){statusEl.textContent='Trình duyệt không hỗ trợ định vị GPS.';return;}
 statusEl.textContent='Đang xác định vị trí hiện tại...';
 navigator.geolocation.getCurrentPosition(pos=>{
  currentPosition={lat:pos.coords.latitude,lng:pos.coords.longitude};
  setGpsButtonState(true);
  setOrigin(currentPosition.lat,currentPosition.lng,'Vị trí hiện tại của bạn');
  statusEl.textContent='Đã xác định vị trí hiện tại.';
 },err=>{setGpsButtonState(false);statusEl.textContent='Không lấy được GPS. Hãy cho phép trình duyệt truy cập vị trí và dùng localhost hoặc HTTPS.';},{enableHighAccuracy:true,timeout:12000,maximumAge:30000});
});
function haversine(a,b){
 const R=6371000, rad=x=>x*Math.PI/180;
 const dLat=rad(b.lat-a.lat),dLon=rad(b.lng-a.lng);
 const x=Math.sin(dLat/2)**2+Math.cos(rad(a.lat))*Math.cos(rad(b.lat))*Math.sin(dLon/2)**2;
 return 2*R*Math.atan2(Math.sqrt(x),Math.sqrt(1-x));
}
function resetNearby(message='Đã đặt lại bộ lọc lân cận. Tất cả di sản có tọa độ đang được hiển thị.') {
 listItems.forEach(el=>el.classList.remove('nearby-hidden'));
 listItems.forEach(el=>el.classList.toggle('type-hidden', activeHeritageType !== 0 && Number(el.dataset.typeId) !== activeHeritageType));
 document.querySelector('.nearby-empty')?.remove();
 if(nearbyCircle){map.removeLayer(nearbyCircle);nearbyCircle=null;}
 markers.forEach(marker=>{const ll=marker.getLatLng(); marker.closePopup();});
 if(markers.size){const visible=[...markers.values()].filter(marker=>map.hasLayer(marker));if(visible.length){const group=L.featureGroup(visible);map.fitBounds(group.getBounds().pad(.12));}}
 statusEl.textContent=message;
}
document.getElementById('resetNearby').addEventListener('click',()=>resetNearby());
document.getElementById('nearbyButton').addEventListener('click',()=>{
 document.querySelector('.nearby-empty')?.remove();
 if(!searchOrigin){statusEl.textContent='Trước tiên hãy chọn “Vị trí hiện tại” hoặc chọn một di sản trên bản đồ.';return;}
 const radius=Number(document.getElementById('radiusSelect').value);
 const results=places.filter(p=>p.ViDo!==null && p.KinhDo!==null).map(p=>({...p,_distance:haversine(searchOrigin,{lat:Number(p.ViDo),lng:Number(p.KinhDo)})}))
  .filter(p=>Number.isFinite(p._distance) && p._distance<=radius && Number(p.MaDiSan)!==Number(searchOrigin.id||0))
  .sort((a,b)=>a._distance-b._distance);
 if(nearbyCircle)map.removeLayer(nearbyCircle);
 nearbyCircle=L.circle([searchOrigin.lat,searchOrigin.lng],{radius,color:'#247657',fillColor:'#65b995',fillOpacity:.08,weight:2}).addTo(map);
 listItems.forEach(el=>{const found=results.some(p=>Number(p.MaDiSan)===Number(el.dataset.id));el.classList.toggle('nearby-hidden',!found);});
 if(results.length){
  const bounds=nearbyCircle.getBounds();map.fitBounds(bounds,{padding:[25,25]});
  statusEl.textContent=`Tìm thấy ${results.length} di sản trong bán kính ${(radius/1000).toLocaleString('vi-VN')} km tính từ ${searchOrigin.label}.`;
  const first=results[0], marker=markers.get(Number(first.MaDiSan));
  if(marker) marker.bindPopup(popupHtml(first)+`<p class="distance-label">Cách điểm tìm kiếm ${(first._distance/1000).toFixed(2)} km</p>`).openPopup();
 } else {
  map.flyTo([searchOrigin.lat,searchOrigin.lng],14,{duration:.8});
  statusEl.textContent=`Không tìm thấy di sản nào trong bán kính ${(radius/1000).toLocaleString('vi-VN')} km. Hãy tăng bán kính hoặc nhấn “Đặt lại tìm gần đây” để xem lại tất cả.`;
  const list=document.getElementById('placeList');
  if(!list.querySelector('.nearby-empty')){const empty=document.createElement('div');empty.className='empty-state nearby-empty';empty.textContent='Không có di sản trong bán kính đã chọn.';list.appendChild(empty);}
 }
});
// Bộ lọc loại hình: chỉ hiển thị đúng nhóm di sản được chọn.
let activeHeritageType = <?= (int)$type ?>;
function applyHeritageTypeFilter(typeId) {
 activeHeritageType = Number(typeId || 0);
 document.querySelectorAll('.heritage-filter-chip').forEach(button => {
  button.classList.toggle('active', Number(button.dataset.typeId) === activeHeritageType);
  button.setAttribute('aria-pressed', Number(button.dataset.typeId) === activeHeritageType ? 'true' : 'false');
 });
 listItems.forEach(item => {
  const matchesType = activeHeritageType === 0 || Number(item.dataset.typeId) === activeHeritageType;
  item.classList.toggle('type-hidden', !matchesType);
 });
 markers.forEach((marker, id) => {
  const place = places.find(p => Number(p.MaDiSan) === id);
  const matchesType = activeHeritageType === 0 || Number(place?.MaLoai) === activeHeritageType;
  if (matchesType && !map.hasLayer(marker)) marker.addTo(map);
  if (!matchesType && map.hasLayer(marker)) marker.closePopup().remove();
 });
 const shown = [...markers.values()].filter(marker => map.hasLayer(marker));
 if (shown.length > 0) map.fitBounds(L.featureGroup(shown).getBounds().pad(.12));
}
const sidebarQuickSearch = document.getElementById('sidebarQuickSearch');
const sidebarQuickClear = document.getElementById('sidebarQuickClear');
const sidebarSearchEmpty = document.getElementById('sidebarSearchEmpty');

function normalizeText(str) {
 return String(str || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
}

// Lọc độc lập chỉ trong khung danh sách di sản bên trái (không làm thay đổi marker hay zoom bản đồ)
function updateSidebarVisibility() {
 const kw = normalizeText(sidebarQuickSearch ? sidebarQuickSearch.value.trim() : '');
 if (sidebarQuickClear) sidebarQuickClear.hidden = kw === '';
 let visibleCount = 0;
 listItems.forEach(item => {
  const matchesType = activeHeritageType === 0 || Number(item.dataset.typeId) === activeHeritageType;
  const hay = normalizeText(item.dataset.search || item.textContent);
  const matchesSearch = !kw || hay.includes(kw);
  item.classList.toggle('type-hidden', !matchesType);
  item.classList.toggle('search-hidden', !matchesSearch);
  if (matchesType && matchesSearch && !item.classList.contains('nearby-hidden')) {
   visibleCount++;
  }
 });
 if (sidebarSearchEmpty) sidebarSearchEmpty.hidden = visibleCount > 0 || listItems.length === 0;
}

if (sidebarQuickSearch) {
 sidebarQuickSearch.addEventListener('input', updateSidebarVisibility);
}
if (sidebarQuickClear && sidebarQuickSearch) {
 sidebarQuickClear.addEventListener('click', () => {
  sidebarQuickSearch.value = '';
  updateSidebarVisibility();
  sidebarQuickSearch.focus();
 });
}

document.querySelectorAll('.heritage-filter-chip').forEach(button => {
 button.addEventListener('click', () => {
  applyHeritageTypeFilter(button.dataset.typeId);
  updateSidebarVisibility();
 });
});
applyHeritageTypeFilter(activeHeritageType);
updateSidebarVisibility();

const province=document.getElementById('filterProvince'), commune=document.getElementById('filterCommune');
function filterCommunes(){
 const provinceId=province.value;
 const hasProvince=provinceId && provinceId!=='0';
 const defaultOpt=commune.querySelector('option[value="0"]');
 if(defaultOpt){
  defaultOpt.textContent=hasProvince ? 'Tất cả xã/phường' : 'Chọn khu vực trước';
 }
 [...commune.options].forEach(option=>{
  if(option.value==='0'){
   option.hidden=false;
  } else {
   option.hidden=!hasProvince || option.dataset.province!==provinceId;
  }
 });
 commune.disabled=!hasProvince;
 if(!hasProvince || commune.selectedOptions[0]?.hidden){
  commune.value='0';
 }
}
province.addEventListener('change',filterCommunes);filterCommunes();
if(markers.size){const visible=[...markers.values()].filter(marker=>map.hasLayer(marker));if(visible.length){const group=L.featureGroup(visible);map.fitBounds(group.getBounds().pad(.12));}}

/* === Chế độ dẫn đường trực tiếp kiểu Google Maps (Bắt đầu / Dừng) === */
let navWatchId = null;
let navUserDot = null;
let navAccuracyCircle = null;
let navStartedWithoutRoute = false;
const btnNavStart = document.getElementById('btnNavStart');
const btnNavStop = document.getElementById('btnNavStop');
const navHudTitle = document.getElementById('navHudTitle');
const navHudMeta = document.getElementById('navHudMeta');

function calcDistKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLon / 2) * Math.sin(dLon / 2);
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function removeNavCircles() {
  if (navAccuracyCircle && typeof map !== 'undefined') {
    map.removeLayer(navAccuracyCircle);
    navAccuracyCircle = null;
  }
  if (navUserDot && typeof map !== 'undefined') {
    map.removeLayer(navUserDot);
    navUserDot = null;
  }
}

function stopLiveNavigation(msg = '') {
  if (navWatchId !== null && navigator.geolocation) {
    navigator.geolocation.clearWatch(navWatchId);
    navWatchId = null;
  }
  removeNavCircles();
  const navHudEl = document.getElementById('navHud');
  if (navHudEl) navHudEl.style.display = 'none';
  if (navHudMeta) navHudMeta.textContent = msg;

  if (navStartedWithoutRoute) {
    navStartedWithoutRoute = false;
    if (typeof clearRoute === 'function') {
      clearRoute();
    } else if (typeof routeLayer !== 'undefined' && routeLayer && typeof map !== 'undefined') {
      map.removeLayer(routeLayer);
      routeLayer = null;
    }
  } else if (typeof routeLayer !== 'undefined' && routeLayer && typeof map !== 'undefined' && routeLayer.getBounds) {
    map.fitBounds(routeLayer.getBounds().pad(0.16));
  }
}

function startLiveNavigation() {
  if (!navigator.geolocation) {
    if (navHudMeta) navHudMeta.textContent = 'Trình duyệt không hỗ trợ GPS.';
    return;
  }

  const hasExistingRoute = (typeof routeLayer !== 'undefined' && routeLayer !== null);
  navStartedWithoutRoute = !hasExistingRoute;

  const navHudEl = document.getElementById('navHud');
  if (navHudEl) navHudEl.style.display = 'flex';
  if (btnNavStop) btnNavStop.style.display = 'inline-flex';
  if (navHudTitle) {
    navHudTitle.textContent = (typeof selectedRouteTarget !== 'undefined' && selectedRouteTarget)
      ? selectedRouteTarget.label
      : 'Dẫn đường trực tiếp';
  }
  if (navHudMeta) navHudMeta.textContent = '';

  navWatchId = navigator.geolocation.watchPosition(
    (pos) => {
      const lat = pos.coords.latitude;
      const lng = pos.coords.longitude;
      const acc = pos.coords.accuracy || 20;
      const latlng = [lat, lng];
      currentPosition = { lat, lng };

      if (!navUserDot) {
        navUserDot = L.circleMarker(latlng, {
          radius: 9, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1
        }).addTo(map).bindTooltip('Vị trí của bạn', { direction: 'top' });
      } else {
        navUserDot.setLatLng(latlng);
      }

      if (!navAccuracyCircle) {
        navAccuracyCircle = L.circle(latlng, {
          radius: acc, color: '#1a73e8', weight: 1, fillColor: '#1a73e8', fillOpacity: 0.14
        }).addTo(map);
      } else {
        navAccuracyCircle.setLatLng(latlng).setRadius(acc);
      }

      if (navStartedWithoutRoute && typeof selectedRouteTarget !== 'undefined' && selectedRouteTarget && typeof routeLayer !== 'undefined' && !routeLayer) {
        if (typeof startRouteTo === 'function') {
          startRouteTo(selectedRouteTarget.lat, selectedRouteTarget.lng, selectedRouteTarget.label);
        }
      }

      map.flyTo(latlng, Math.max(map.getZoom(), 17), { duration: 0.7 });

      if (typeof selectedRouteTarget !== 'undefined' && selectedRouteTarget) {
        const dKm = calcDistKm(lat, lng, selectedRouteTarget.lat, selectedRouteTarget.lng);
        const mins = Math.max(1, Math.round((dKm / 30) * 60));
        if (dKm < 0.05) {
          stopLiveNavigation('Bạn đã đến gần điểm di sản!');
        } else if (navHudMeta) {
          navHudMeta.textContent = `Còn khoảng ${dKm.toFixed(2)} km (~${mins} phút) • sai số ~${Math.round(acc)}m`;
        }
      }
    },
    () => stopLiveNavigation(''),
    { enableHighAccuracy: true, maximumAge: 1000, timeout: 10000 }
  );
}


async function startNavigationFromPopup(lat, lng, label) {
  const targetLat = Number(lat), targetLng = Number(lng), targetLabel = String(label || 'Địa điểm đã chọn');
  const alreadyRouted = (typeof routeLayer !== 'undefined' && routeLayer && typeof selectedRouteTarget !== 'undefined' && selectedRouteTarget && Math.abs(selectedRouteTarget.lat - targetLat) < 0.000001 && Math.abs(selectedRouteTarget.lng - targetLng) < 0.000001);
  if (!alreadyRouted) {
    const routeCreated = await startRouteTo(targetLat, targetLng, targetLabel);
    if (!routeCreated) return;
  }
  selectedRouteTarget = { lat: targetLat, lng: targetLng, label: targetLabel };
  if (typeof map !== 'undefined') map.closePopup();
  startLiveNavigation();
}

if (btnNavStart) btnNavStart.addEventListener('click', startLiveNavigation);
if (btnNavStop) btnNavStop.addEventListener('click', () => stopLiveNavigation(''));

if (typeof map !== 'undefined') {
  map.on('popupopen', function() {
    if (typeof routeLayer !== 'undefined' && routeLayer && typeof selectedRouteTarget !== 'undefined' && selectedRouteTarget) {
      const targetPlace = [...places].find(p => Math.abs(Number(p.ViDo) - selectedRouteTarget.lat) < 0.000001 && Math.abs(Number(p.KinhDo) - selectedRouteTarget.lng) < 0.000001);
      if (targetPlace) {
        const activeBtn = document.querySelector(`.popup-route-toggle[data-route-id="${targetPlace.MaDiSan}"]`);
        if (activeBtn) activeBtn.textContent = '× Xóa';
      }
    }
  });
}


</script>
</body>
</html>
