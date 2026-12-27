<?php
// ==========================================
// 1. KẾT NỐI DATABASE
// ==========================================
session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
require __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/event_helpers.php';
ensureEventSchema($pdo);

// ==========================================
// 2. LẤY MÃ DI SẢN TỪ URL
// ==========================================
$id = (int) ($_GET['id'] ?? 0);

// ==========================================
// 3. LẤY THÔNG TIN DI SẢN
// ==========================================
$sql = "
    SELECT
        d.*,
        l.TenLoai,
        x.TenXaPhuong,
        t.TenTinh
    FROM DI_SAN_VAN_HOA d
    JOIN LOAI_DI_SAN l
        ON l.MaLoai = d.MaLoai
    LEFT JOIN XA_PHUONG x
        ON x.MaXaPhuong = d.MaXaPhuong
    LEFT JOIN TINH_THANH t
        ON t.MaTinh = x.MaTinh
    WHERE
        d.MaDiSan = ?
        AND d.TrangThaiCho = 'cong_bo'
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    http_response_code(404);
    exit('Không tìm thấy di sản hoặc hồ sơ chưa được công bố.');
}

// ==========================================
// 4. LẤY HÌNH ẢNH DI SẢN
// ==========================================
$imgs = $pdo->prepare("
    SELECT *
    FROM HINH_ANH_DI_SAN
    WHERE MaDiSan = ?
    ORDER BY LaAnhDaiDien DESC, ThuTuHienThi ASC
");
$imgs->execute([$id]);
$allImages = $imgs->fetchAll();

// ==========================================
// 5. LẤY TƯ LIỆU DI SẢN
// ==========================================
$docs = $pdo->prepare("
    SELECT *
    FROM TU_LIEU_DI_SAN
    WHERE MaDiSan = ?
    ORDER BY ThuTuHienThi
");
$docs->execute([$id]);
$docRows = $docs->fetchAll();

// ==========================================
// 6. LẤY NGUỒN THAM KHẢO
// ==========================================
$sources = $pdo->prepare("
    SELECT *
    FROM NGUON_THAM_KHAO
    WHERE MaDiSan = ?
    ORDER BY MaNguon DESC
");
$sources->execute([$id]);
$sourceRows = $sources->fetchAll();

// ==========================================
// 7. LẤY SỰ KIỆN VĂN HÓA LIÊN QUAN
// ==========================================
$events = $pdo->prepare("
    SELECT *
    FROM SU_KIEN_VAN_HOA
    WHERE MaDiSan = ?
    ORDER BY NgayBatDau ASC
");
$events->execute([$id]);
$eventRows = $events->fetchAll();

// ==========================================
// 8. TÌM DI SẢN GẦN ĐÓ BẰNG HAVERSINE
// ==========================================
$nearby = [];
if ($p['ViDo'] !== null && $p['KinhDo'] !== null) {
    $latitude = (float)$p['ViDo'];
    $longitude = (float)$p['KinhDo'];

    $nearbySql = "
        SELECT
            d2.MaDiSan,
            d2.TenDiSan,
            d2.DiaChi,
            d2.ViDo,
            d2.KinhDo,
            l2.TenLoai AS TenLoaiLanCan,
            x2.TenXaPhuong,
            t2.TenTinh,
            (
                SELECT h2.DuongDan
                FROM HINH_ANH_DI_SAN h2
                WHERE h2.MaDiSan = d2.MaDiSan
                ORDER BY h2.LaAnhDaiDien DESC, h2.ThuTuHienThi ASC
                LIMIT 1
            ) AS AnhLanCan,
            (
                6371 * 2 * ASIN(
                    SQRT(
                        POWER(SIN(RADIANS(d2.ViDo - ?) / 2), 2)
                        + COS(RADIANS(?)) * COS(RADIANS(d2.ViDo))
                        * POWER(SIN(RADIANS(d2.KinhDo - ?) / 2), 2)
                    )
                )
            ) AS KhoangCach
        FROM DI_SAN_VAN_HOA d2
        LEFT JOIN LOAI_DI_SAN l2 ON l2.MaLoai = d2.MaLoai
        LEFT JOIN XA_PHUONG x2 ON x2.MaXaPhuong = d2.MaXaPhuong
        LEFT JOIN TINH_THANH t2 ON t2.MaTinh = x2.MaTinh
        WHERE
            d2.MaDiSan <> ?
            AND d2.TrangThaiCho = 'cong_bo'
            AND d2.ViDo IS NOT NULL
            AND d2.KinhDo IS NOT NULL
        HAVING KhoangCach <= 5
        ORDER BY KhoangCach ASC
        LIMIT 24
    ";
    $stmt = $pdo->prepare($nearbySql);
    $stmt->execute([$latitude, $latitude, $longitude, $id]);
    $nearby = $stmt->fetchAll();
}

$videoDocs = array_values(array_filter($docRows, function($doc) {
    $type = strtolower((string)($doc['LoaiTuLieu'] ?? ''));
    $url = strtolower((string)($doc['DuongDan'] ?? ''));
    return str_contains($type, 'video') || preg_match('/\.(mp4|webm|ogg)(?:\?.*)?$/i', $url);
}));

// Video chỉ hiển thị trong thư viện Hình ảnh & Video, không lặp lại ở Tư liệu liên quan.
$docRows = array_values(array_filter($docRows, function($doc) {
    $type = strtolower((string)($doc['LoaiTuLieu'] ?? ''));
    $url = strtolower((string)($doc['DuongDan'] ?? ''));
    return !str_contains($type, 'video') && !preg_match('/\.(mp4|webm|ogg|mov|mkv)(?:\?.*)?$/i', $url);
}));

$isFavorited = false;
if (!empty($_SESSION['user_id'])) {
    try {
        $favCheck = $pdo->prepare("SELECT 1 FROM YEU_THICH_DI_SAN WHERE MaNguoiDung = ? AND MaDiSan = ? LIMIT 1");
        $favCheck->execute([(int)$_SESSION['user_id'], $id]);
        $isFavorited = (bool)$favCheck->fetchColumn();
    } catch (PDOException $e) {
        $isFavorited = false;
    }
}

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

$totalPlaces = (int)$pdo->query("SELECT COUNT(*) FROM DI_SAN_VAN_HOA WHERE TrangThaiCho = 'cong_bo'")->fetchColumn();

$cover = null;
if (!empty($allImages)) {
    foreach ($allImages as $candidate) {
        if (!empty($candidate['LaAnhDaiDien'])) { $cover = $candidate; break; }
    }
    if (!$cover) $cover = $allImages[0];
}

function detailTypeIcon(string $type): string {
    $name = mb_strtolower($type, 'UTF-8');
    if (str_contains($name, 'lễ hội')) return '🎉';
    if (str_contains($name, 'làng nghề')) return '🧺';
    if (str_contains($name, 'bảo tàng')) return '🏛️';
    if (str_contains($name, 'đình') || str_contains($name, 'chùa')) return '🛕';
    if (str_contains($name, 'kiến trúc')) return '🏯';
    if (str_contains($name, 'lịch sử')) return '🏺';
    return '📍';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($p['TenDiSan']) ?> | Di sản Vĩnh Long</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/style.css?v=20261225gmap">
</head>
<body class="detail-page ds-detail-v2">

<!-- Header đồng bộ phong cách xanh biển hiện đại của trang chủ -->
<header class="navbar ds-detail-header">
 <div class="ds-detail-header-inner">
  <div class="ds-detail-top-left">
   <button type="button" class="ds-icon-btn ds-detail-drawer-trigger" id="openPublicNavDrawer" title="Mở menu điều hướng &amp; tiện ích" aria-label="Menu điều hướng">☰</button>
   <a class="navbar-brand fw-bold text-primary ds-detail-brand" href="index.php">
    <span class="ds-floating-orb" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span>
    <span><strong>DI SẢN VĨNH LONG</strong><small>Không gian văn hóa số</small></span>
   </a>
   <div class="ds-breadcrumb ds-detail-breadcrumb">
    <a href="index.php">Trang chủ</a>
    <b>/</b>
    <strong><?= htmlspecialchars($p['TenDiSan']) ?></strong>
   </div>
  </div>
  <div class="ds-detail-actions">
   <a class="ds-fav-home-btn" href="index.php" title="Quay về bản đồ trang chủ">
        <span class="ds-fav-home-ico" aria-hidden="true">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
        </span>
        <span class="ds-fav-home-text">Trang chủ</span>
      </a>
   <?php if (!empty($_SESSION['admin_id'])): ?>
    <a class="ds-detail-admin" href="admin.php?edit=<?= (int)$p['MaDiSan'] ?>">✎ Sửa hồ sơ</a>
    <a class="ds-detail-logout" href="admin_logout.php">Đăng xuất</a>
   <?php elseif (!empty($_SESSION['user_id'])): ?>
    <a class="ds-detail-admin" href="favorites.php">♡ Yêu thích</a>
    <a class="ds-detail-logout" href="logout.php">Đăng xuất</a>
   <?php else: ?>
    <a class="ds-detail-admin" href="login.php">Đăng nhập</a>
    <a class="ds-detail-logout" href="register.php">Đăng ký</a>
   <?php endif; ?>
  </div>
 </div>
</header>

<!-- Ngăn kéo Menu điều hướng bên trái (đồng bộ với trang chủ) -->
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
  <a class="ds-pub-link" href="index.php">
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
  <a class="ds-pub-link" href="index.php?open_list=1">
   <span class="ds-pub-ico">🏛️</span>
   <span><b>Danh sách di sản (<?= $totalPlaces ?>)</b><small>Mở bảng danh sách địa điểm</small></span>
  </a>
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

<main class="container detail-wrap py-4 py-lg-5">
 <!-- Breadcrumb điều hướng -->
 <nav class="ds-detail-breadcrumb mb-3" aria-label="Breadcrumb">
  <a href="index.php">Trang chủ</a>
  <span>/</span>
  <a href="index.php?type=<?= (int)$p['MaLoai'] ?>"><?= e($p['TenLoai']) ?></a>
  <span>/</span>
  <span class="current"><?= e($p['TenDiSan']) ?></span>
 </nav>

 <!-- Hero Banner cân đối 2 cột: Trái là Thông tin định danh & Tác vụ nhanh, Phải là Ảnh đại diện nổi bật -->
 <section class="ds-detail-hero mb-4">
  <div class="row g-4 align-items-stretch">
   <div class="col-lg-6 d-flex flex-column justify-content-between">
    <div>
     <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <span class="ds-detail-badge">
       <span><?= detailTypeIcon($p['TenLoai']) ?></span>
       <span><?= e($p['TenLoai']) ?></span>
      </span>
      <?php if (!empty($p['TenTinh'])): ?>
       <span class="ds-detail-location-pill">📍 <?= e($p['TenXaPhuong'] ? $p['TenXaPhuong'] . ', ' : '') ?><?= e($p['TenTinh']) ?></span>
      <?php endif; ?>
     </div>

     <h1 class="ds-detail-main-title mb-3"><?= e($p['TenDiSan']) ?></h1>

     <p class="ds-detail-address mb-3">
      <span class="ico">⌖</span>
      <span><?= e($p['DiaChi'] ?: 'Địa chỉ đang được cập nhật trên hệ thống') ?></span>
     </p>

     <!-- Thẻ tóm tắt nhanh -->
     <div class="ds-detail-quick-stats mb-4" style="grid-template-columns: 1fr;">
      <div class="ds-qstat-item">
       <span class="ds-qstat-label">Thời gian mở cửa</span>
       <strong class="ds-qstat-val"><?= e($p['ThoiGianMoCua'] ?: 'Mở cửa tự do / Theo lịch') ?></strong>
      </div>
     </div>
    </div>

    <!-- Thanh nút hành động nhanh -->
    <div class="ds-detail-hero-actions">
     <?php if ($p['ViDo'] !== null && $p['KinhDo'] !== null): ?>
      <a href="#mapSection" class="btn btn-primary ds-btn-hero-primary">
       <span>🧭</span> Xem vị trí &amp; Chỉ đường
      </a>
     <?php endif; ?>

     <?php if (!empty($_SESSION['user_id'])): ?>
      <form method="post" action="favorite_action.php" class="d-inline js-detail-fav-form">
       <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
       <input type="hidden" name="id" value="<?= (int)$p['MaDiSan'] ?>">
       <input type="hidden" name="return" value="detail.php?id=<?= (int)$p['MaDiSan'] ?>">
       <button type="submit" id="detailFavBtn" class="btn ds-btn-hero-fav <?= $isFavorited ? 'is-favorited' : '' ?>" aria-pressed="<?= $isFavorited ? 'true' : 'false' ?>">
        <?= $isFavorited ? '♥ Đã lưu yêu thích' : '♡ Lưu yêu thích' ?>
       </button>
      </form>
     <?php else: ?>
      <a href="login.php?redirect=detail.php?id=<?= (int)$p['MaDiSan'] ?>" class="btn ds-btn-hero-fav">
       ♡ Lưu yêu thích
      </a>
     <?php endif; ?>

    </div>
   </div>

   <div class="col-lg-6">
    <div class="ds-detail-hero-media">
     <?php if ($cover): ?>
      <img src="<?= e($cover['DuongDan']) ?>" alt="<?= e($cover['MoTaAnh'] ?? $p['TenDiSan']) ?>" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="photos" style="cursor:pointer">
      <div class="ds-detail-media-caption">
       <span><?= e($cover['MoTaAnh'] ?: $p['TenDiSan']) ?></span>
       <?php if (count($allImages) > 1): ?>
        <button type="button" class="btn btn-sm btn-light rounded-pill fw-bold" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="all">
         ⊞ Xem tất cả
        </button>
       <?php endif; ?>
      </div>
     <?php else: ?>
      <div class="ds-detail-hero-placeholder">
       <span>🏛️</span>
       <p>Hình ảnh di sản đang được cập nhật</p>
      </div>
     <?php endif; ?>
    </div>
   </div>
  </div>
 </section>

 <!-- Thanh điều hướng neo (Sticky Tabs) đồng bộ màu xanh thương hiệu -->
 <nav class="detail-tabs ds-detail-tabs" aria-label="Điều hướng nội dung chi tiết">
  <a href="#overviewSection" class="active">📖 Giới thiệu</a>
  <a href="#mediaSection">🖼️ Thư viện ảnh &amp; video </a>
  <a href="#mapSection">🗺️ Bản đồ </a>
  <?php if ($eventRows): ?>
   <a href="#eventsSection">📅 Sự kiện </a>
  <?php endif; ?>
  <a href="#documentsSection">
    📚 Tư liệu liên quan 
</a>

<a href="#sourcesSection">
    🔗 Nguồn tham khảo 
</a>
 </nav>

 <!-- Bố cục nội dung 2 cột cân đối: Cột trái 8 phần, Cột phải 4 phần dính (sticky) -->
 <div class="row g-4 align-items-start">
  <div class="col-lg-8">
   <!-- 1. Giới thiệu di sản -->
   <section class="detail-panel mb-4" id="overviewSection">
    <div class="ds-panel-head">
     <span class="ds-panel-icon">📖</span>
     <div>
      <h2 class="detail-section-title mb-0">Giới thiệu</h2>
      <small class="text-secondary">Thông tin tổng quan lịch sử, kiến trúc và văn hóa</small>
     </div>
    </div>
    
<div class="ds-detail-prose">
<?php
$introText = trim((string)($p['MoTa'] ?? ''));

if ($introText === '') {
    echo '<p class="ds-intro-paragraph">Thông tin giới thiệu chi tiết về di sản này đang được ban quản trị tiếp tục bổ sung và hoàn thiện.</p>';
} else {
    $lines = preg_split('/\R/u', $introText);
    $paragraphLines = [];

    // Xuất nội dung thành đoạn văn
    $flushParagraph = static function () use (&$paragraphLines): void {
        if (!$paragraphLines) return;

        echo '<p class="ds-intro-paragraph">';
        echo nl2br(e(implode("\n", $paragraphLines)));
        echo '</p>';

        $paragraphLines = [];
    };

    foreach ($lines as $line) {
        $line = trim($line);

        // Dòng trống kết thúc một đoạn văn
        if ($line === '') {
            $flushParagraph();
            continue;
        }

        // Nhận diện tiêu đề: 1. Tổng quan, 2. Lịch sử...
        if (preg_match('/^((?:\d{1,2}(?:\.\d{1,2})*|[IVXLCDM]{1,8}))[.)]\s+(.+)$/iu', $line, $matches)) {
            $flushParagraph();

            echo '<h3 class="ds-intro-subheading">';
            echo '<span class="ds-intro-number">' . e($matches[1]) . '</span>';
            echo '<span class="ds-intro-heading-text">' . e($matches[2]) . '</span>';
            echo '</h3>';
        } else {
            $paragraphLines[] = $line;
        }
    }

    // Xuất đoạn cuối cùng
    $flushParagraph();
}
?>
</div>

   </section>

   <!-- 2. Thư viện ảnh & video -->
   <section class="detail-panel mb-4" id="mediaSection">
    <div class="ds-panel-head justify-content-between">
     <div class="d-flex align-items-center gap-3">
      <span class="ds-panel-icon">🖼️</span>
      <div>
       <h2 class="detail-section-title mb-0">Thư viện ảnh và video</h2>
       <small class="text-secondary">Tư liệu hình ảnh thực tế tại địa điểm</small>
      </div>
     </div>
     <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="all">
      Mở toàn bộ thư viện
     </button>
    </div>

    <div class="media-summary">
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="all">
      <?php if (!empty($allImages[0]['DuongDan'])): ?><img src="<?= e($allImages[0]['DuongDan']) ?>" alt="Tất cả tư liệu"><?php endif; ?>
      <span>Tất cả tư liệu<br><small class="media-count"><?= count($allImages) + count($videoDocs) ?> mục</small></span>
     </button>
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="photos">
      <?php if (!empty($allImages[1]['DuongDan'] ?? $allImages[0]['DuongDan'] ?? '')): ?><img src="<?= e($allImages[1]['DuongDan'] ?? $allImages[0]['DuongDan']) ?>" alt="Hình ảnh di sản"><?php endif; ?>
      <span>Hình ảnh<br><small class="media-count"><?= count($allImages) ?> ảnh chụp</small></span>
     </button>
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="videos">
      <span>▶ Video tư liệu<br><small class="media-count"><?= count($videoDocs) ?> video</small></span>
     </button>
    </div>
   </section>

   <!-- 3. Bản đồ và chỉ đường -->
   <section class="detail-panel mb-4" id="mapSection">
    <div class="ds-panel-head justify-content-between">
     <div class="d-flex align-items-center gap-3">
      <span class="ds-panel-icon">🗺️</span>
      <div>
       <h2 class="detail-section-title mb-0">Vị trí bản đồ &amp; Chỉ đường</h2>
       <small class="text-secondary">Định vị tọa độ thực tế và dẫn đường từ vị trí của bạn</small>
      </div>
     </div>
     <?php if ($p['ViDo'] !== null && $p['KinhDo'] !== null): ?>
      <div class="d-flex align-items-center gap-2">
       <button type="button" id="detailBtnNavStart" class="nav-hud-btn nav-hud-start">▶ Bắt đầu</button>
       <button type="button" id="detailBtnNavStop" class="nav-hud-btn nav-hud-stop" style="display:none;">■ Dừng</button>
      </div>
     <?php endif; ?>
    </div>

    <?php if ($p['ViDo'] !== null && $p['KinhDo'] !== null): ?>
     <div id="detailMap"></div>
<span id="detailNavHudText" class="nav-hud-text" style="display:none;"></span>

     <div id="detailRouteStatus" aria-live="polite"></div>
     <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top small text-secondary">
      <span>Tọa độ GPS: <strong><?= e(rtrim(rtrim((string)$p['ViDo'], '0'), '.')) ?>, <?= e(rtrim(rtrim((string)$p['KinhDo'], '0'), '.')) ?></strong></span>
      <a href="https://www.openstreetmap.org/?mlat=<?= urlencode((string)$p['ViDo']) ?>&mlon=<?= urlencode((string)$p['KinhDo']) ?>#map=17/<?= urlencode((string)$p['ViDo']) ?>/<?= urlencode((string)$p['KinhDo']) ?>" target="_blank" rel="noopener" class="fw-semibold text-decoration-none">Mở trên OpenStreetMap ↗</a>
     </div>
    <?php else: ?>
     <div class="p-4 text-center bg-light rounded-4 text-secondary">
      Di sản này chưa cập nhật tọa độ trên bản đồ số.
     </div>
    <?php endif; ?>
   </section>

   <!-- 4. Sự kiện văn hóa gắn với di sản (nếu có) -->
   <?php if ($eventRows): ?>
   <section class="detail-panel mb-4" id="eventsSection">
    <div class="ds-panel-head">
     <span class="ds-panel-icon">📅</span>
     <div>
      <h2 class="detail-section-title mb-0">Sự kiện &amp; Lễ hội tại di sản</h2>
      <small class="text-secondary">Các hoạt động văn hóa tiêu biểu được tổ chức tại đây</small>
     </div>
    </div>
    <div class="row g-3">
     <?php $evSorted = sortAndGroupEventsByYear($eventRows, new DateTimeImmutable('today'))['sorted']; ?>
     <?php foreach ($evSorted as $ev): ?>
      <?php $sch = $ev['_schedule']; ?>
      <div class="col-md-6">
       <div class="ds-detail-event-card">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-1">
         <span class="small fw-bold text-primary">🗓️ <?= e($sch['date_label']) ?> <span class="text-secondary fw-normal">(<?= e($sch['calendar_label']) ?>)</span></span>
         <span class="badge rounded-pill <?= $sch['badge_tone'] === 'warning' ? 'bg-warning text-dark' : ($sch['badge_tone'] === 'success' ? 'bg-success' : ($sch['badge_tone'] === 'dark' ? 'bg-dark' : 'bg-secondary')) ?>"><?= e($sch['status_text']) ?></span>
        </div>
        <h3 class="h6 fw-bold mb-1"><?= e($ev['TenSuKien']) ?></h3>
        <p class="small text-secondary mb-0"><?= e($ev['MoTa'] ?: 'Sự kiện văn hóa truyền thống tại địa phương.') ?></p>
       </div>
      </div>
     <?php endforeach; ?>
    </div>
   </section>
   <?php endif; ?>
  </div>

  <!-- Cột phải: Thông tin hồ sơ + Tư liệu + Nguồn tham khảo -->
  <aside class="col-lg-4 ds-detail-sticky-aside">
   <section class="detail-panel mb-4">
    <div class="ds-panel-head">
     <span class="ds-panel-icon">📋</span>
     <div>
      <h2 class="detail-section-title mb-0">Thông tin hồ sơ</h2>
      <small class="text-secondary">Dữ liệu phân loại hành chính</small>
     </div>
    </div>

    <div class="ds-info-list">
     <div class="ds-info-row">
      <span class="ds-info-lbl">Loại hình di sản</span>
      <strong class="ds-info-val"><?= detailTypeIcon($p['TenLoai']) ?> <?= e($p['TenLoai']) ?></strong>
     </div>
     <div class="ds-info-row">
      <span class="ds-info-lbl">Đơn vị hành chính</span>
      <strong class="ds-info-val"><?= e($p['TenXaPhuong'] ?? 'Đang cập nhật') ?><?= !empty($p['TenTinh']) ? ', ' . e($p['TenTinh']) : '' ?></strong>
     </div>
     <div class="ds-info-row">
      <span class="ds-info-lbl">Địa chỉ cụ thể</span>
      <strong class="ds-info-val"><?= e($p['DiaChi'] ?: 'Đang cập nhật') ?></strong>
     </div>
     <div class="ds-info-row">
      <span class="ds-info-lbl">Giờ mở cửa</span>
      <strong class="ds-info-val"><?= e($p['ThoiGianMoCua'] ?: 'Theo quy định địa phương') ?></strong>
     </div>
     <?php if (!empty($p['TinhTrangBaoTon'])): ?>
     <div class="ds-info-row">
      <span class="ds-info-lbl">Tình trạng bảo tồn</span>
      <strong class="ds-info-val text-success"><?= e($p['TinhTrangBaoTon']) ?></strong>
     </div>
     <?php endif; ?>
    </div>
   </section>

   <section class="detail-panel mb-4" id="documentsSection">
    <div class="ds-panel-head">
     <span class="ds-panel-icon">📚</span>
     <div>
      <h2 class="detail-section-title mb-0">Tư liệu liên quan</h2>
      <small class="text-secondary">Văn bản, sách và tài liệu nghiên cứu</small>
     </div>
    </div>
    <?php foreach ($docRows as $doc): ?>
     <div class="detail-source">
      <div class="d-flex justify-content-between align-items-start gap-2">
       <strong><?= e($doc['TenTuLieu']) ?></strong>
       <?php if (!empty($doc['LoaiTuLieu'])): ?>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= e($doc['LoaiTuLieu']) ?></span>
       <?php endif; ?>
      </div>
      <?php if (!empty($doc['MoTa'])): ?><div class="detail-meta mt-1"><?= e($doc['MoTa']) ?></div><?php endif; ?>
      <?php if (!empty($doc['DuongDan'])): ?><a class="d-inline-block mt-1 fw-semibold small text-decoration-none" href="<?= e($doc['DuongDan']) ?>" target="_blank" rel="noopener noreferrer">Mở xem tư liệu ↗</a><?php endif; ?>
     </div>
    <?php endforeach; ?>
    <?php if (!$docRows): ?><p class="text-secondary small mb-0">Chưa có tư liệu đính kèm cho hồ sơ này.</p><?php endif; ?>
   </section>

   <section class="detail-panel mb-4" id="sourcesSection">
    <div class="ds-panel-head">
     <span class="ds-panel-icon">🔗</span>
     <div>
      <h2 class="detail-section-title mb-0">Nguồn tham khảo</h2>
      <small class="text-secondary">Căn cứ biên soạn nội dung số</small>
     </div>
    </div>
    <?php foreach ($sourceRows as $src): ?>
     <div class="detail-source">
      <strong><?= e($src['TenNguon']) ?></strong>
      <?php if (!empty($src['DonViCungCap'])): ?><div class="detail-meta mt-1"><?= e($src['DonViCungCap']) ?></div><?php endif; ?>
      <?php if (!empty($src['DuongDanNguon'])): ?><a class="d-inline-block mt-1 fw-semibold small text-decoration-none" href="<?= e($src['DuongDanNguon']) ?>" target="_blank" rel="noopener noreferrer">Truy cập trang nguồn ↗</a><?php endif; ?>
     </div>
    <?php endforeach; ?>
    <?php if (!$sourceRows): ?><p class="text-secondary small mb-0">Chưa có nguồn tham khảo được liệt kê.</p><?php endif; ?>
   </section>
  </aside>
 </div>

 <!-- Khu vực Di sản lân cận có ảnh thumbnail + mũi tên trượt -->
 <section class="mt-4 pt-3 nearby-section">
  <div class="d-flex justify-content-between align-items-end mb-3 gap-3">
   <div>
    <span class="eyebrow">KHÁM PHÁ LÂN CẬN · BÁN KÍNH 5 KM</span>
    <h2 class="detail-section-title mb-0 mt-1">Di sản gần địa điểm này</h2>
   </div>
   <?php if (count($nearby) > 4): ?>
    <div class="nearby-controls d-flex gap-2">
     <button type="button" id="nearbyPrev" aria-label="Lùi danh sách">‹</button>
     <button type="button" id="nearbyNext" aria-label="Xem thêm">›</button>
    </div>
   <?php endif; ?>
  </div>

  <?php if ($nearby): ?>
   <div class="nearby-viewport">
    <div class="nearby-track" id="nearbyTrack">
     <?php foreach ($nearby as $n): ?>
      <div class="nearby-slide">
       <article class="nearby-card ds-nearby-card-v2">
        <a href="detail.php?id=<?= (int)$n['MaDiSan'] ?>" class="ds-nearby-thumb">
         <?php if (!empty($n['AnhLanCan'])): ?>
          <img src="<?= e($n['AnhLanCan']) ?>" alt="<?= e($n['TenDiSan']) ?>">
         <?php else: ?>
          <span>🏛️</span>
         <?php endif; ?>
         <span class="ds-nearby-dist-badge"><?= number_format((float)$n['KhoangCach'], 1) ?> km</span>
        </a>
        <div class="ds-nearby-body">
         <span class="ds-nearby-cat"><?= e($n['TenLoaiLanCan'] ?? 'Di sản văn hóa') ?></span>
         <h3 class="h6 fw-bold mb-1"><a href="detail.php?id=<?= (int)$n['MaDiSan'] ?>" class="text-decoration-none text-dark"><?= e($n['TenDiSan']) ?></a></h3>
         <p class="detail-meta small mb-3"><?= e($n['DiaChi'] ?: ($n['TenXaPhuong'] ?? 'Vĩnh Long')) ?></p>
         <a href="detail.php?id=<?= (int)$n['MaDiSan'] ?>" class="btn btn-sm btn-outline-primary w-100 rounded-pill fw-bold">Khám phá chi tiết</a>
        </div>
       </article>
      </div>
     <?php endforeach; ?>
    </div>
   </div>
  <?php else: ?>
   <div class="detail-panel text-secondary small">Chưa ghi nhận di sản nào khác trong bán kính 5 km quanh địa điểm này.</div>
  <?php endif; ?>
 </section>
</main>

<!-- Modal thư viện ảnh & video -->
<div class="modal fade media-modal" id="mediaModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
  <div class="modal-content">
   <div class="modal-header">
    <div>
     <h5 class="modal-title fw-bold">Thư viện ảnh &amp; video · <?= e($p['TenDiSan']) ?></h5>
     <small class="text-secondary">Bấm vào ảnh để xem kích thước gốc</small>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
   </div>
   <div class="modal-body">
    <ul class="nav nav-pills gap-2 mb-3" role="tablist">
     <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#mediaAll" type="button">Tất cả (<?= count($allImages) + count($videoDocs) ?>)</button></li>
     <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#mediaPhotos" type="button">Ảnh (<?= count($allImages) ?>)</button></li>
     <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#mediaVideos" type="button">Video (<?= count($videoDocs) ?>)</button></li>
    </ul>
    <div class="tab-content">
     <div class="tab-pane fade show active" id="mediaAll">
      <div class="media-grid">
       <?php foreach ($allImages as $im): ?>
        <a href="<?= e($im['DuongDan']) ?>" target="_blank" rel="noopener"><img src="<?= e($im['DuongDan']) ?>" alt="<?= e($im['MoTaAnh'] ?? $p['TenDiSan']) ?>"></a>
       <?php endforeach; ?>
      </div>
      <?php if ($videoDocs): ?>
       <hr>
       <div class="row g-3">
        <?php foreach ($videoDocs as $video): ?>
         <div class="col-md-6"><div class="media-video-card"><strong><?= e($video['TenTuLieu']) ?></strong><div class="small text-secondary mb-2"><?= e($video['MoTa'] ?? '') ?></div><?php if (!empty($video['DuongDan'])): ?><a href="<?= e($video['DuongDan']) ?>" target="_blank" rel="noopener">Mở video ↗</a><?php endif; ?></div></div>
        <?php endforeach; ?>
       </div>
      <?php endif; ?>
      <?php if (!$allImages && !$videoDocs): ?><p class="text-secondary">Chưa có ảnh hoặc video.</p><?php endif; ?>
     </div>
     <div class="tab-pane fade" id="mediaPhotos">
      <div class="media-grid">
       <?php foreach ($allImages as $im): ?>
        <a href="<?= e($im['DuongDan']) ?>" target="_blank" rel="noopener"><img src="<?= e($im['DuongDan']) ?>" alt="<?= e($im['MoTaAnh'] ?? $p['TenDiSan']) ?>"></a>
       <?php endforeach; ?>
      </div>
      <?php if (!$allImages): ?><p class="text-secondary">Chưa có hình ảnh.</p><?php endif; ?>
     </div>
     <div class="tab-pane fade" id="mediaVideos">
      <div class="row g-3">
       <?php foreach ($videoDocs as $video): ?>
        <div class="col-md-6"><div class="media-video-card"><strong><?= e($video['TenTuLieu']) ?></strong><?php if (preg_match('/\.(mp4|webm|ogg)(?:\?.*)?$/i',(string)$video['DuongDan'])): ?><video class="media-video mt-2" controls preload="metadata" src="<?= e($video['DuongDan']) ?>"></video><?php elseif (!empty($video['DuongDan'])): ?><a class="btn btn-outline-primary btn-sm mt-2" href="<?= e($video['DuongDan']) ?>" target="_blank" rel="noopener">Xem video ↗</a><?php endif; ?><?php if (!empty($video['MoTa'])): ?><p class="small text-secondary mt-2 mb-0"><?= e($video['MoTa']) ?></p><?php endif; ?></div></div>
       <?php endforeach; ?>
      </div>
      <?php if (!$videoDocs): ?><p class="text-secondary">Chưa có video được cập nhật.</p><?php endif; ?>
     </div>
    </div>
   </div>
  </div>
 </div>
</div>

<footer class="ds-project-footer">
  <div class="container ds-footer-inner">
    <div class="ds-footer-grid">
      <div class="ds-footer-col ds-footer-brand-col">
        <a href="index.php" class="ds-footer-brand">
          <span class="ds-floating-orb ds-orb-footer" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span>
          <span><strong>HỆ THỐNG SỐ HÓA &amp; TRA CỨU DI SẢN VĂN HÓA VĨNH LONG</strong></span>
        </a>
        <p class="ds-footer-desc">Không gian văn hóa số phục vụ lưu trữ, quản lý, tra cứu trực quan trên bản đồ và quảng bá các giá trị di sản lịch sử - văn hóa tỉnh Vĩnh Long.</p>
      </div>

      <div class="ds-footer-col">
        <h3 class="ds-footer-heading">KHÁM PHÁ</h3>
        <ul class="ds-footer-links">
          <li><a href="index.php">Bản đồ di sản số</a></li>
          <li><a href="index.php?open_list=1">Danh sách di sản</a></li>
          <li><a href="events.php">Sự kiện văn hóa</a></li>
          <li><a href="favorites.php">Di sản yêu thích</a></li>
          <li><a href="login.php">Đăng nhập hệ thống</a></li>
        </ul>
      </div>

      <div class="ds-footer-col">
        <h3 class="ds-footer-heading">THÔNG TIN ĐỒ ÁN</h3>
        <ul class="ds-footer-info">
          <li><strong>Đồ án Cơ sở ngành</strong></li>
          <li>GVHD: ThS. Nguyễn Ngọc Đan Thanh</li>
          <li>SVTH: Tô Nguyễn Hoàng Khang</li>
          <li>MSSV: 110124091</li>
          <li>Lớp: DA24TTC</li>
        </ul>
      </div>

      <div class="ds-footer-col">
        <h3 class="ds-footer-heading">LIÊN HỆ</h3>
        <ul class="ds-footer-contact">
          <li>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
            <span>Hẻm 523, Dương Quang Đông, Phường Trà Vinh, Tỉnh Vĩnh Long</span>
          </li>
          <li>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            <a href="tel:0969787454">0969787454</a>
          </li>
          <li>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            <a href="mailto:Khangto1710@gmail.com">Khangto1710@gmail.com</a>
          </li>
        </ul>
      </div>
    </div>
    <div class="ds-footer-bottom">
      <span>© 2026 Di sản Vĩnh Long · Không gian văn hóa số</span>
      <span>Thực hiện bởi Tô Nguyễn Hoàng Khang · DA24TTC</span>
    </div>
  </div>
</footer>

<?php if ($p['ViDo'] !== null && $p['KinhDo'] !== null): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const lat=<?= json_encode((float)$p['ViDo']) ?>, lng=<?= json_encode((float)$p['KinhDo']) ?>;
const detailMap=L.map('detailMap').setView([lat,lng],16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(detailMap);
L.marker([lat,lng]).addTo(detailMap).bindPopup(<?= json_encode($p['TenDiSan'],JSON_UNESCAPED_UNICODE) ?>).openPopup();
let detailRoute=null, detailOriginMarker=null;
const routeStatus=document.getElementById('detailRouteStatus');
document.getElementById('detailStartRoute')?.addEventListener('click',()=>{
 const routeButton=document.getElementById('detailStartRoute');
 if(detailRoute){
  detailMap.removeLayer(detailRoute);detailRoute=null;
  if(detailOriginMarker){detailMap.removeLayer(detailOriginMarker);detailOriginMarker=null;}
  routeStatus.textContent='Đã xóa đường đi.';
  routeButton.textContent='↗ Tìm đường đi';
  return;
 }
 routeStatus.textContent='Đang kết nối GPS để tìm đường...';
 if(!navigator.geolocation){routeStatus.textContent='Thiết bị hoặc trình duyệt chưa hỗ trợ GPS.';return;}
 navigator.geolocation.getCurrentPosition(async pos=>{
  const start={lat:pos.coords.latitude,lng:pos.coords.longitude};
  try{
   const url=`https://router.project-osrm.org/route/v1/driving/${start.lng},${start.lat};${lng},${lat}?overview=full&geometries=geojson&steps=true`;
   const res=await fetch(url);if(!res.ok)throw new Error('Dịch vụ tìm đường không phản hồi.');
   const data=await res.json();if(data.code!=='Ok'||!data.routes?.length)throw new Error('Không tìm được tuyến đường phù hợp.');
   const route=data.routes[0];
   if(detailRoute)detailMap.removeLayer(detailRoute);if(detailOriginMarker)detailMap.removeLayer(detailOriginMarker);
   detailRoute=L.geoJSON(route.geometry,{style:{color:'#1769aa',weight:6,opacity:.9}}).addTo(detailMap);
   routeButton.textContent='× Xóa đường đi';
   detailOriginMarker=L.circleMarker([start.lat,start.lng],{radius:8,color:'#fff',weight:3,fillColor:'#16834a',fillOpacity:1}).addTo(detailMap).bindPopup('Vị trí của bạn');
   detailMap.fitBounds(detailRoute.getBounds(),{padding:[30,30]});
   routeStatus.textContent=`Đường đi khoảng ${(route.distance/1000).toFixed(1)} km · ${Math.max(1,Math.round(route.duration/60))} phút (ước tính)`;
  }catch(err){routeStatus.textContent=err.message||'Không thể tạo tuyến đường.';}
 },(err)=>{routeStatus.textContent=err.code===1?'Bạn chưa cấp quyền GPS. Vui lòng bật vị trí rồi thử lại.':'Chưa lấy được GPS. Vui lòng bật dịch vụ vị trí.';},{enableHighAccuracy:true,timeout:15000,maximumAge:15000});
});
</script>
<?php endif; ?>

<script>


(() => {
    const nav = document.querySelector('.ds-detail-tabs');
    if (!nav) return;

    const links = [...nav.querySelectorAll('a[href^="#"]')];

    // Cập nhật trạng thái nút được chọn
    function setActive(sectionId) {
        links.forEach(link => {
            const active = link.hash === `#${sectionId}`;

            link.classList.toggle('active', active);

            if (active) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    // Xử lý thao tác nhấn nút
    links.forEach(link => {
        link.addEventListener('click', event => {
            const sectionId = decodeURIComponent(
                link.hash.slice(1)
            );

            const target = document.getElementById(sectionId);

            if (!target) return;

            event.preventDefault();

            // Chỉ kích hoạt nút người dùng vừa nhấn
            setActive(target.id);

            // Xóa hiệu ứng cũ
            document.querySelectorAll(
                '.detail-panel.is-nav-target'
            ).forEach(panel => {
                panel.classList.remove('is-nav-target');
            });

            // Làm nổi bật nội dung đích
            target.classList.remove('is-nav-target');
            void target.offsetWidth;
            target.classList.add('is-nav-target');

            // Cuộn đến nội dung
            const reduceMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)'
            ).matches;

            target.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'start'
            });

            history.replaceState(null, '', link.hash);
        });
    });

    // Khôi phục trạng thái khi mở trang có đường dẫn neo
    const initialSectionId = decodeURIComponent(
        window.location.hash.replace(/^#/, '')
    );

    if (links.some(link => link.hash === `#${initialSectionId}`)) {
        setActive(initialSectionId);
    }
})();

(() => {
 const track=document.getElementById('nearbyTrack');
 if(!track) return;
 const slides=[...track.children]; let start=0;
 const visible=()=>window.innerWidth<576?1:window.innerWidth<992?2:4;
 const step=()=>slides[0]?.getBoundingClientRect().width+(parseFloat(getComputedStyle(track).gap)||16);
 const prev=document.getElementById('nearbyPrev'), next=document.getElementById('nearbyNext');
 function render(){const max=Math.max(0,slides.length-visible());start=Math.min(start,max);track.style.transform=`translateX(${-start*step()}px)`;if(prev)prev.disabled=start===0;if(next)next.disabled=start>=max;}
 prev?.addEventListener('click',()=>{start=Math.max(0,start-1);render()});
 next?.addEventListener('click',()=>{start=Math.min(slides.length-visible(),start+1);render()});
 window.addEventListener('resize',render);render();
})();
document.getElementById('copyDetailLinkBtn')?.addEventListener('click', async function() {
 try {
  await navigator.clipboard.writeText(window.location.href);
  const orig = this.innerHTML;
  this.innerHTML = '✓ Đã sao chép link';
  setTimeout(() => { this.innerHTML = orig; }, 2000);
 } catch (e) {}
});
document.querySelector('.js-detail-fav-form')?.addEventListener('submit', async (ev) => {
 ev.preventDefault();
 const form = ev.currentTarget;
 const btn = document.getElementById('detailFavBtn');
 if (!btn || btn.dataset.loading === '1') return;
 btn.dataset.loading = '1';
 const wasFav = btn.classList.contains('is-favorited');
 const setFavState = (state) => {
  btn.classList.toggle('is-favorited', state);
  btn.setAttribute('aria-pressed', state ? 'true' : 'false');
  btn.textContent = state ? '♥ Đã lưu yêu thích' : '♡ Lưu yêu thích';
 };
 setFavState(!wasFav);
 try {
  const res = await fetch(form.getAttribute('action') || 'favorite_action.php', {
   method: 'POST',
   headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
   body: new FormData(form)
  });
  if (res.status === 401) { window.location.href = 'login.php'; return; }
  const data = await res.json();
  if (res.ok && data.success) setFavState(Boolean(data.favorited));
  else setFavState(wasFav);
 } catch (e) {
  setFavState(wasFav);
 } finally {
  delete btn.dataset.loading;
 }
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('mediaModal')?.addEventListener('show.bs.modal',event=>{
 const tab=event.relatedTarget?.dataset.mediaTab;
 const target=tab==='photos'?'#mediaPhotos':tab==='videos'?'#mediaVideos':'#mediaAll';
 const button=document.querySelector(`[data-bs-target="${target}"]`);
 if(button) bootstrap.Tab.getOrCreateInstance(button).show();
});
</script>
<script>
(() => {
 const pubNavDrawer = document.getElementById('publicNavDrawer');
 const pubNavBackdrop = document.getElementById('publicNavBackdrop');
 const openPubNavBtn = document.getElementById('openPublicNavDrawer');
 const closePubNavBtn = document.getElementById('closePublicNavDrawer');
 function setPublicNavOpen(open) {
  pubNavDrawer?.classList.toggle('is-open', open);
  pubNavBackdrop?.classList.toggle('is-visible', open);
  pubNavDrawer?.setAttribute('aria-hidden', open ? 'false' : 'true');
 }
 openPubNavBtn?.addEventListener('click', () => setPublicNavOpen(true));
 closePubNavBtn?.addEventListener('click', () => setPublicNavOpen(false));
 pubNavBackdrop?.addEventListener('click', () => setPublicNavOpen(false));
 document.addEventListener('keydown', e => { if (e.key === 'Escape') setPublicNavOpen(false); });
})();

/* === Chế độ dẫn đường trực tiếp GPS trên trang chi tiết === */
let detailNavWatchId = null;
let detailUserDot = null;
let detailAccuracyCircle = null;
const detailBtnStart = document.getElementById('detailBtnNavStart');
const detailBtnStop = document.getElementById('detailBtnNavStop');
const detailNavText = document.getElementById('detailNavHudText');

function detailDistKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLon / 2) * Math.sin(dLon / 2);
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function stopDetailNavigation(msg = '') {
  if (detailNavWatchId !== null && navigator.geolocation) {
    navigator.geolocation.clearWatch(detailNavWatchId);
    detailNavWatchId = null;
  }
  if (detailAccuracyCircle && typeof detailMap !== 'undefined') {
    detailMap.removeLayer(detailAccuracyCircle);
    detailAccuracyCircle = null;
  }
  if (detailUserDot && typeof detailMap !== 'undefined') {
    detailMap.removeLayer(detailUserDot);
    detailUserDot = null;
  }
  if (detailBtnStart) detailBtnStart.style.display = 'inline-flex';
  if (detailBtnStop) detailBtnStop.style.display = 'none';
  if (detailNavText) detailNavText.textContent = msg;
  if (typeof detailRoute !== 'undefined' && detailRoute && typeof detailMap !== 'undefined' && detailRoute.getBounds) {
    detailMap.fitBounds(detailRoute.getBounds().pad(0.18));
  }
}

function startDetailNavigation() {
  if (!navigator.geolocation) {
    if (detailNavText) detailNavText.textContent = 'Trình duyệt không hỗ trợ GPS.';
    return;
  }
  if (detailBtnStart) detailBtnStart.style.display = 'none';
  if (detailBtnStop) detailBtnStop.style.display = 'inline-flex';
  if (detailNavText) detailNavText.textContent = 'Đang dò tín hiệu GPS...';

  let routeDrawn = false;
  detailNavWatchId = navigator.geolocation.watchPosition(
    async (pos) => {
      const uLat = pos.coords.latitude;
      const uLng = pos.coords.longitude;
      const acc = pos.coords.accuracy || 20;
      const latlng = [uLat, uLng];

      if (!detailUserDot) {
        detailUserDot = L.circleMarker(latlng, {
          radius: 9, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1
        }).addTo(detailMap).bindTooltip('Vị trí của bạn', { direction: 'top' });
      } else {
        detailUserDot.setLatLng(latlng);
      }

      if (!detailAccuracyCircle) {
        detailAccuracyCircle = L.circle(latlng, {
          radius: acc, color: '#1a73e8', weight: 1, fillColor: '#1a73e8', fillOpacity: 0.14
        }).addTo(detailMap);
      } else {
        detailAccuracyCircle.setLatLng(latlng).setRadius(acc);
      }

      if (!routeDrawn && !detailRoute) {
        routeDrawn = true;
        try {
          const url = `https://router.project-osrm.org/route/v1/driving/${uLng},${uLat};${lng},${lat}?overview=full&geometries=geojson`;
          const res = await fetch(url);
          const data = await res.json();
          if (data.code === 'Ok' && data.routes?.length) {
            detailRoute = L.geoJSON(data.routes[0].geometry, {
              style: { color: '#1a73e8', weight: 6, opacity: 0.9 }
            }).addTo(detailMap);
          }
        } catch (e) {}
      }

      detailMap.flyTo(latlng, Math.max(detailMap.getZoom(), 17), { duration: 0.7 });

      const dKm = detailDistKm(uLat, uLng, lat, lng);
      const mins = Math.max(1, Math.round((dKm / 30) * 60));
      if (dKm < 0.05) {
        stopDetailNavigation('Bạn đã đến điểm di sản!');
      } else if (detailNavText) {
        detailNavText.textContent = `Còn khoảng ${dKm.toFixed(2)} km (~${mins} phút) • sai số ~${Math.round(acc)}m`;
      }
    },
    () => stopDetailNavigation('Không lấy được GPS. Hãy bật quyền vị trí.'),
    { enableHighAccuracy: true, maximumAge: 1000, timeout: 10000 }
  );
}

async function autoLoadDefaultRoute() {
  if (!navigator.geolocation || typeof detailMap === 'undefined' || typeof lat === 'undefined' || typeof lng === 'undefined') return;
  navigator.geolocation.getCurrentPosition(
    async (pos) => {
      const uLat = pos.coords.latitude;
      const uLng = pos.coords.longitude;
      const acc = pos.coords.accuracy || 20;
      const latlng = [uLat, uLng];

      if (!detailUserDot) {
        detailUserDot = L.circleMarker(latlng, {
          radius: 9, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1
        }).addTo(detailMap).bindTooltip('Vị trí của bạn', { direction: 'top' });
      } else {
        detailUserDot.setLatLng(latlng);
      }

      if (!detailAccuracyCircle) {
        detailAccuracyCircle = L.circle(latlng, {
          radius: acc, color: '#1a73e8', weight: 1, fillColor: '#1a73e8', fillOpacity: 0.14
        }).addTo(detailMap);
      } else {
        detailAccuracyCircle.setLatLng(latlng).setRadius(acc);
      }

      if (!detailRoute) {
        try {
          const url = `https://router.project-osrm.org/route/v1/driving/${uLng},${uLat};${lng},${lat}?overview=full&geometries=geojson`;
          const res = await fetch(url);
          const data = await res.json();
          if (data.code === 'Ok' && data.routes?.length) {
            detailRoute = L.geoJSON(data.routes[0].geometry, {
              style: { color: '#1a73e8', weight: 6, opacity: 0.9 }
            }).addTo(detailMap);
            const group = L.featureGroup([detailRoute, L.marker([lat, lng]), L.marker(latlng)]);
            detailMap.fitBounds(group.getBounds().pad(0.18));
          }
        } catch (e) {}
      }
    },
    () => {},
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
  );
}

autoLoadDefaultRoute();

if (detailBtnStart) detailBtnStart.addEventListener('click', startDetailNavigation);
if (detailBtnStop) detailBtnStop.addEventListener('click', () => stopDetailNavigation(''));

</script>
</body>
</html>
