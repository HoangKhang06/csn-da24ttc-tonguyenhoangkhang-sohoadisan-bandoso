
<?php

// ==========================================
// 1. KẾT NỐI DATABASE
// ==========================================

session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
require __DIR__ . '/../app/config.php';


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


// Nếu không tìm thấy di sản hoặc chưa công bố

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


// ==========================================
// 7. LẤY SỰ KIỆN VĂN HÓA
// ==========================================

$events = $pdo->prepare("
    SELECT *
    FROM SU_KIEN_VAN_HOA
    WHERE MaDiSan = ?
    ORDER BY NgayBatDau
");

$events->execute([$id]);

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
            x2.TenXaPhuong,
            t2.TenTinh,

            (
                6371 * 2 * ASIN(
                    SQRT(
                        POWER(
                            SIN(RADIANS(d2.ViDo - ?) / 2),
                            2
                        )
                        +
                        COS(RADIANS(?))
                        * COS(RADIANS(d2.ViDo))
                        * POWER(
                            SIN(RADIANS(d2.KinhDo - ?) / 2),
                            2
                        )
                    )
                )
            ) AS KhoangCach

        FROM DI_SAN_VAN_HOA d2

        LEFT JOIN XA_PHUONG x2
            ON x2.MaXaPhuong = d2.MaXaPhuong

        LEFT JOIN TINH_THANH t2
            ON t2.MaTinh = x2.MaTinh

        WHERE
            d2.MaDiSan <> ?
            AND d2.TrangThaiCho = 'cong_bo'
            AND d2.ViDo IS NOT NULL
            AND d2.KinhDo IS NOT NULL
        HAVING KhoangCach <= 5
        ORDER BY KhoangCach ASC
        LIMIT 50
    ";

    $stmt = $pdo->prepare($nearbySql);

    $stmt->execute([
        $latitude,
        $latitude,
        $longitude,
        $id
    ]);

    $nearby = $stmt->fetchAll();
}
$allImages = $imgs->fetchAll();
$docRows = $docs->fetchAll();
$sourceRows = $sources->fetchAll();
$videoDocs = array_values(array_filter($docRows, function($doc) {
    $type = strtolower((string)($doc['LoaiTuLieu'] ?? ''));
    $url = strtolower((string)($doc['DuongDan'] ?? ''));
    return str_contains($type, 'video') || preg_match('/\\.(mp4|webm|ogg)(?:\\?.*)?$/i', $url);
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
?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($p['TenDiSan']) ?> | Di sản Vĩnh Long</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/style.css?v=20261130route2">
<style>
.detail-page{background:#f5f7f4;color:#26372e;font-family:Inter,"Segoe UI",Arial,sans-serif}
.detail-nav{background:#fff;border-bottom:1px solid #e4ebe5}
.detail-wrap{max-width:1180px}
.detail-crumb{font-size:.82rem;color:#78867d}
.detail-title{font-size:clamp(2rem,4vw,3.1rem);font-weight:800;letter-spacing:-.04em;color:#1d3d2e;line-height:1.12}
.detail-panel{background:#fff;border:1px solid #e5ebe6;border-radius:18px;padding:24px;box-shadow:0 5px 24px #1d49300b}
.detail-section-title{font-size:1.25rem;font-weight:800;color:#244633;margin-bottom:16px}
.detail-hero-image{width:100%;height:430px;object-fit:cover;border-radius:16px;background:#e7eee8}
.detail-gallery{width:100%;height:190px;object-fit:cover;border-radius:12px}
.detail-meta{color:#6c7b71;font-size:.92rem}
.detail-chip{display:inline-block;background:#eaf2ec;color:#2e6a49;border-radius:30px;padding:6px 12px;font-size:.78rem;font-weight:700}
.detail-source{padding:13px 0;border-bottom:1px solid #edf1ed}
.detail-source:last-child{border:0}
.detail-page a{color:#246344}
#detailMap{height:390px;border-radius:14px;z-index:1}
.nearby-card{height:100%;border:1px solid #dfe8f2;border-radius:14px;padding:17px;background:#fff}
.nearby-viewport{overflow:hidden;width:100%}.nearby-track{display:flex;gap:16px;transition:transform .35s ease;will-change:transform}.nearby-slide{flex:0 0 calc(25% - 12px);min-width:0}.nearby-controls button{width:38px;height:38px;border-radius:50%;border:1px solid #cbd8e6;background:#fff;color:#1769aa;font-size:1.2rem}.nearby-controls button:disabled{opacity:.35;cursor:not-allowed}

.detail-tabs{position:sticky;top:0;z-index:30;background:rgba(255,255,255,.96);backdrop-filter:blur(12px);border:1px solid #e1e9f1;border-radius:15px;padding:9px;display:flex;gap:8px;overflow-x:auto;margin-bottom:22px;box-shadow:0 8px 24px rgba(24,67,105,.06)}
.detail-tabs a{white-space:nowrap;text-decoration:none;border-radius:10px;padding:10px 15px;color:#456078;font-weight:700;font-size:.88rem}
.detail-tabs a:hover,.detail-tabs a.active{background:#eaf3fb;color:#1769aa}
.detail-action-row{display:flex;flex-wrap:wrap;gap:9px;margin-top:18px}
.detail-action-row .btn{border-radius:11px;padding:10px 15px;font-weight:700}
.media-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.media-tile{position:relative;border:0;border-radius:15px;overflow:hidden;min-height:145px;background:#e7eef5;padding:0;text-align:left;color:#fff}
.media-tile img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .25s}
.media-tile:hover img{transform:scale(1.04)}
.media-tile:after{content:"";position:absolute;inset:0;background:linear-gradient(transparent 25%,rgba(5,17,30,.78))}
.media-tile span{position:absolute;z-index:1;left:14px;bottom:13px;font-weight:800;font-size:1rem}
.media-tile .media-count{font-size:.76rem;opacity:.9;font-weight:600}
.media-modal .modal-content{border:0;border-radius:18px;overflow:hidden}
.media-modal .modal-header{border-bottom:1px solid #e7edf3}
.media-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.media-grid img{width:100%;height:190px;object-fit:cover;border-radius:12px}
.media-video{width:100%;border-radius:12px;background:#101820;max-height:260px}
.media-video-card{border:1px solid #e3eaf1;border-radius:13px;padding:10px}
#detailRouteStatus{margin-top:12px;padding:12px 14px;border-radius:12px;background:#edf5fc;color:#31516d;font-size:.9rem}
#detailRouteStatus:empty{display:none}
.detail-page #detailMap{height:380px}
@media(max-width:575px){.media-summary{gap:8px}.media-tile{min-height:112px}.media-tile span{left:10px;bottom:10px;font-size:.85rem}.media-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.media-grid img{height:130px}.detail-tabs a{padding:9px 11px}}
@media(max-width:991px){.nearby-slide{flex-basis:calc(50% - 8px)}}@media(max-width:575px){.nearby-slide{flex-basis:88%}}
@media(max-width:767px){.detail-panel{padding:17px}.detail-hero-image{height:270px}#detailMap{height:300px}}
</style>
</head>
<body class="detail-page">
<nav class="navbar detail-nav py-3">
 <div class="container detail-wrap">
  <a class="navbar-brand fw-bold text-primary" href="index.php">DS · DI SẢN VĨNH LONG</a>
  <div class="d-flex align-items-center gap-2">
   <?php if (!empty($_SESSION['admin_id'])): ?>
    <span class="small text-primary d-none d-md-inline">Quản trị: <strong><?= e($_SESSION['admin_name'] ?? 'Admin') ?></strong></span>
    <a class="btn btn-dark rounded-pill btn-sm px-3" href="admin.php">Trang quản trị</a>
    <a class="btn btn-outline-secondary rounded-pill btn-sm px-3" href="admin_logout.php">Đăng xuất</a>
   <?php elseif (!empty($_SESSION['user_id'])): ?>
    <span class="small text-primary d-none d-md-inline">Xin chào, <?= e($_SESSION['user_name'] ?? 'Người dùng') ?></span>
    <a class="btn btn-outline-primary rounded-pill btn-sm px-3" href="favorites.php">♡ Yêu thích</a>
    <a class="btn btn-outline-primary rounded-pill btn-sm px-3" href="logout.php">Đăng xuất</a>
   <?php else: ?>
    <a class="btn btn-outline-primary rounded-pill btn-sm px-3" href="login.php">Đăng nhập</a>
    <a class="btn btn-primary rounded-pill btn-sm px-3" href="register.php">Đăng ký</a>
   <?php endif; ?>
   <a class="btn btn-primary rounded-pill btn-sm px-3" href="index.php">← Bản đồ</a>
  </div>
 </div>
</nav>
<main class="container detail-wrap py-4 py-lg-5">
 <div class="detail-crumb mb-3"><a href="index.php" class="text-decoration-none">Trang chủ</a> / Hồ sơ di sản</div>
 <nav class="detail-tabs" aria-label="Điều hướng thông tin di sản">
  <a href="#overviewSection" class="active">Tổng quan</a>
  <a href="#mediaSection">Ảnh & video</a>
  <a href="#mapSection">Bản đồ</a>
  <a href="#documentsSection">Tư liệu</a>
  <a href="#sourcesSection">Nguồn tham khảo</a>
 </nav>
 <div class="mb-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
   <span class="detail-chip"><?= e($p['TenLoai']) ?></span>
   <?php if (!empty($_SESSION['user_id'])): ?>
    <form method="post" action="favorite_action.php" class="d-inline js-detail-fav-form">
     <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
     <input type="hidden" name="id" value="<?= (int)$p['MaDiSan'] ?>">
     <input type="hidden" name="return" value="index.php">
     <button type="submit" id="detailFavBtn" class="btn btn-sm rounded-pill px-3 btn-fav-toggle <?= $isFavorited ? 'is-favorited' : '' ?>" aria-pressed="<?= $isFavorited ? 'true' : 'false' ?>"><?= $isFavorited ? '♥ Đã yêu thích' : '♡ Thêm yêu thích' ?></button>
    </form>
   <?php endif; ?>
  </div>
  <h1 class="detail-title mt-3 mb-3"><?= e($p['TenDiSan']) ?></h1>
  <div class="detail-meta">
   <span>⌖ <?= e($p['DiaChi'] ?: 'Chưa cập nhật địa chỉ') ?></span>
   <?php if (!empty($p['TenXaPhuong']) || !empty($p['TenTinh'])): ?>
    <span class="mx-2">•</span><?= e($p['TenXaPhuong'] ?? '') ?><?= !empty($p['TenTinh']) ? ', '.e($p['TenTinh']) : '' ?>
   <?php endif; ?>
  </div>
 </div>

 <div class="row g-4">
  <div class="col-lg-8">
   <section class="detail-panel mb-4" id="overviewSection">
    <?php if (!empty($allImages)): ?>
     <?php $cover = null; foreach ($allImages as $candidate) { if (!empty($candidate['LaAnhDaiDien'])) { $cover=$candidate; break; } } ?>
     <?php if (!$cover) { $cover=$allImages[0]; } ?>
     <?php if ($cover): ?>
      <img class="detail-hero-image mb-3" src="<?= e($cover['DuongDan']) ?>" alt="<?= e($cover['MoTaAnh'] ?? $p['TenDiSan']) ?>">
      <?php if (!empty($cover['MoTaAnh'])): ?><div class="detail-meta mb-3"><?= e($cover['MoTaAnh']) ?></div><?php endif; ?>
     <?php endif; ?>
    <?php else: ?>
     <div class="detail-hero-image d-grid place-items-center text-secondary" style="display:grid;place-items:center">Chưa có hình ảnh</div>
    <?php endif; ?>
    <h2 class="detail-section-title mt-3">Giới thiệu di sản</h2>
    <div class="lh-lg"><?= nl2br(e($p['MoTa'] ?: 'Thông tin giới thiệu đang được cập nhật.')) ?></div>
    <?php if (!empty($p['TinhTrangBaoTon'])): ?>
     <div class="mt-3"><strong>Tình trạng bảo tồn:</strong> <?= e($p['TinhTrangBaoTon']) ?></div>
    <?php endif; ?>
    <?php if (!empty($p['ThoiGianMoCua'])): ?>
     <div class="mt-2"><strong>Thời gian mở cửa:</strong> <?= e($p['ThoiGianMoCua']) ?></div>
    <?php endif; ?>
   </section>

   <section class="detail-panel mb-4" id="mediaSection">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
     <div><h2 class="detail-section-title mb-1">Ảnh và video</h2><p class="detail-meta mb-0">Khám phá hình ảnh và tư liệu đa phương tiện về địa điểm này</p></div>
    </div>
    <div class="media-summary">
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="all">
      <?php if (!empty($allImages[0]['DuongDan'])): ?><img src="<?= e($allImages[0]['DuongDan']) ?>" alt="Tất cả hình ảnh"><?php endif; ?>
      <span>Tất cả<br><small class="media-count"><?= count($allImages) + count($videoDocs) ?> mục</small></span>
     </button>
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="photos">
      <?php if (!empty($allImages[1]['DuongDan'] ?? $allImages[0]['DuongDan'] ?? '')): ?><img src="<?= e($allImages[1]['DuongDan'] ?? $allImages[0]['DuongDan']) ?>" alt="Ảnh di sản"><?php endif; ?>
      <span>Ảnh<br><small class="media-count"><?= count($allImages) ?> hình ảnh</small></span>
     </button>
     <button type="button" class="media-tile" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="videos">
      <span>▶ Video<br><small class="media-count"><?= count($videoDocs) ?> video</small></span>
     </button>
    </div>
    <div class="detail-action-row"><button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mediaModal" data-media-tab="all">Xem tất cả ảnh và video</button></div>
   </section>
   <div class="modal fade media-modal" id="mediaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
     <div class="modal-header"><div><h5 class="modal-title fw-bold">Ảnh và video · <?= e($p['TenDiSan']) ?></h5><small class="text-secondary">Thư viện tư liệu của di sản</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
     <div class="modal-body">
      <ul class="nav nav-pills gap-2 mb-3" role="tablist">
       <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#mediaAll" type="button">Tất cả</button></li>
       <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#mediaPhotos" type="button">Ảnh (<?= count($allImages) ?>)</button></li>
       <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#mediaVideos" type="button">Video (<?= count($videoDocs) ?>)</button></li>
      </ul>
      <div class="tab-content">
       <div class="tab-pane fade show active" id="mediaAll"><div class="media-grid"><?php foreach ($allImages as $im): ?><a href="<?= e($im['DuongDan']) ?>" target="_blank" rel="noopener"><img src="<?= e($im['DuongDan']) ?>" alt="<?= e($im['MoTaAnh'] ?? $p['TenDiSan']) ?>"></a><?php endforeach; ?></div>
        <?php if ($videoDocs): ?><hr><div class="row g-3"><?php foreach ($videoDocs as $video): ?><div class="col-md-6"><div class="media-video-card"><strong><?= e($video['TenTuLieu']) ?></strong><div class="small text-secondary mb-2"><?= e($video['MoTa'] ?? '') ?></div><?php if (!empty($video['DuongDan'])): ?><a href="<?= e($video['DuongDan']) ?>" target="_blank" rel="noopener">Mở video ↗</a><?php endif; ?></div></div><?php endforeach; ?></div><?php endif; ?>
        <?php if (!$allImages && !$videoDocs): ?><p class="text-secondary">Chưa có ảnh hoặc video.</p><?php endif; ?>
       </div>
       <div class="tab-pane fade" id="mediaPhotos"><div class="media-grid"><?php foreach ($allImages as $im): ?><a href="<?= e($im['DuongDan']) ?>" target="_blank" rel="noopener"><img src="<?= e($im['DuongDan']) ?>" alt="<?= e($im['MoTaAnh'] ?? $p['TenDiSan']) ?>"></a><?php endforeach; ?></div><?php if (!$allImages): ?><p class="text-secondary">Chưa có hình ảnh.</p><?php endif; ?></div>
       <div class="tab-pane fade" id="mediaVideos"><div class="row g-3"><?php foreach ($videoDocs as $video): ?><div class="col-md-6"><div class="media-video-card"><strong><?= e($video['TenTuLieu']) ?></strong><?php if (preg_match('/\\.(mp4|webm|ogg)(?:\\?.*)?$/i',(string)$video['DuongDan'])): ?><video class="media-video mt-2" controls preload="metadata" src="<?= e($video['DuongDan']) ?>"></video><?php elseif (!empty($video['DuongDan'])): ?><a class="btn btn-outline-primary btn-sm mt-2" href="<?= e($video['DuongDan']) ?>" target="_blank" rel="noopener">Xem video ↗</a><?php endif; ?><?php if (!empty($video['MoTa'])): ?><p class="small text-secondary mt-2 mb-0"><?= e($video['MoTa']) ?></p><?php endif; ?></div></div><?php endforeach; ?></div><?php if (!$videoDocs): ?><p class="text-secondary">Chưa có video được cập nhật.</p><?php endif; ?></div>
      </div>
     </div>
    </div></div>
   </div>

   <section class="detail-panel mb-4" id="mapSection">
    <h2 class="detail-section-title">Bản đồ và chỉ đường</h2>
    <?php if ($p['ViDo'] !== null && $p['KinhDo'] !== null): ?>
     <div id="detailMap"></div>
     <div class="detail-action-row"><button type="button" class="btn btn-primary" id="detailStartRoute">↗ Chỉ đường</button></div>
     <div id="detailRouteStatus" aria-live="polite"></div>
     <div class="detail-meta mt-2">Tọa độ: <?= e($p['ViDo']) ?>, <?= e($p['KinhDo']) ?></div>
    <?php else: ?><p class="text-secondary mb-0">Di sản chưa có tọa độ bản đồ.</p><?php endif; ?>
   </section>
  </div>

  <aside class="col-lg-4">
   <section class="detail-panel mb-4">
    <h2 class="detail-section-title">Thông tin hồ sơ</h2>
    <div class="detail-source"><div class="detail-meta">Loại hình</div><strong><?= e($p['TenLoai']) ?></strong></div>
    <div class="detail-source"><div class="detail-meta">Địa chỉ</div><strong><?= e($p['DiaChi'] ?: 'Đang cập nhật') ?></strong></div>
    <div class="detail-source"><div class="detail-meta">Khu vực</div><strong><?= e($p['TenXaPhuong'] ?? 'Đang cập nhật') ?><?= !empty($p['TenTinh']) ? ', '.e($p['TenTinh']) : '' ?></strong></div>
   </section>
   <section class="detail-panel mb-4" id="sourcesSection">
    <h2 class="detail-section-title">Nguồn tham khảo</h2>
    <?php foreach ($sourceRows as $src): ?>
     <div class="detail-source">
      <strong><?= e($src['TenNguon']) ?></strong>
      <?php if (!empty($src['DonViCungCap'])): ?><div class="detail-meta"><?= e($src['DonViCungCap']) ?></div><?php endif; ?>
      <?php if (!empty($src['DuongDanNguon'])): ?><a href="<?= e($src['DuongDanNguon']) ?>" target="_blank" rel="noopener noreferrer">Mở trang nguồn ↗</a><?php endif; ?>
     </div>
    <?php endforeach; ?>
    <?php if (!$sourceRows): ?><p class="text-secondary mb-0">Chưa có nguồn tham khảo.</p><?php endif; ?>
   </section>
   <section class="detail-panel mb-4" id="documentsSection">
    <h2 class="detail-section-title">Tư liệu liên quan</h2>
    <?php foreach ($docRows as $doc): ?>
     <div class="detail-source"><strong><?= e($doc['TenTuLieu']) ?></strong>
      <?php if (!empty($doc['LoaiTuLieu'])): ?> <span class="badge bg-light text-secondary border"><?= e($doc['LoaiTuLieu']) ?></span><?php endif; ?>
      <?php if (!empty($doc['MoTa'])): ?><div class="detail-meta"><?= e($doc['MoTa']) ?></div><?php endif; ?>
      <?php if (!empty($doc['DuongDan'])): ?><a href="<?= e($doc['DuongDan']) ?>" target="_blank" rel="noopener noreferrer">Mở tư liệu ↗</a><?php endif; ?>
     </div>
    <?php endforeach; ?>
    <?php if (!$docRows): ?><p class="text-secondary mb-0">Chưa có tư liệu liên quan.</p><?php endif; ?>
   </section>
  </aside>
 </div>

 <section class="mt-4 nearby-section">
  <div class="d-flex justify-content-between align-items-end mb-3 gap-3"><div><span class="eyebrow">TRONG BÁN KÍNH 5 KM</span><h2 class="detail-section-title mb-0 mt-1">Di sản lân cận</h2><small class="text-secondary">Các địa điểm gần di sản này</small></div>
   <?php if (count($nearby) > 4): ?><div class="nearby-controls d-flex gap-2"><button type="button" id="nearbyPrev" aria-label="Lùi danh sách">‹</button><button type="button" id="nearbyNext" aria-label="Xem thêm">›</button></div><?php endif; ?>
  </div>
  <?php if ($nearby): ?>
   <div class="nearby-viewport"><div class="nearby-track" id="nearbyTrack">
    <?php foreach ($nearby as $n): ?>
     <div class="nearby-slide"><article class="nearby-card">
      <h3 class="h6 fw-bold"><?= e($n['TenDiSan']) ?></h3>
      <p class="detail-meta mb-2"><?= e($n['TenXaPhuong'] ?? '') ?><?= !empty($n['TenTinh']) ? ', '.e($n['TenTinh']) : '' ?></p>
      <p class="small"><?= e($n['DiaChi'] ?? '') ?></p>
      <div class="d-flex justify-content-between align-items-center"><strong class="text-primary small"><?= number_format((float)$n['KhoangCach'],2) ?> km</strong><a href="detail.php?id=<?= (int)$n['MaDiSan'] ?>" class="btn btn-sm btn-outline-primary">Xem chi tiết</a></div>
     </article></div>
    <?php endforeach; ?>
   </div></div>
  <?php else: ?><p class="text-secondary">Không có di sản nào có tọa độ trong bán kính 5 km.</p><?php endif; ?>
 </section>
</main>
<footer class="site-footer">Không gian văn hóa số · Di sản Vĩnh Long</footer>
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
  routeButton.textContent='↗ Chỉ đường';
  return;
 }
 routeStatus.textContent='Đang kết nối GPS để tìm đường...';
 if(!navigator.geolocation){routeStatus.textContent='Thiết bị hoặc trình duyệt chưa hỗ trợ GPS. Vui lòng bật dịch vụ vị trí.';return;}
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
 },(err)=>{routeStatus.textContent=err.code===1?'Bạn chưa cấp quyền GPS. Vui lòng bật/kết nối vị trí và cho phép website truy cập GPS rồi thử lại.':'Chưa lấy được GPS. Vui lòng bật dịch vụ vị trí, kiểm tra kết nối và thử lại trên localhost hoặc HTTPS.';},{enableHighAccuracy:true,timeout:15000,maximumAge:15000});
});
</script>
<?php endif; ?>
<script>
(() => {
 document.querySelectorAll('.detail-tabs a[href^="#"]').forEach(link => {
  link.addEventListener('click', event => {
   const target = document.querySelector(link.getAttribute('href'));
   if (!target) return;
   event.preventDefault();
   target.scrollIntoView({behavior:'smooth', block:'start'});
   history.replaceState(null, '', link.getAttribute('href'));
   document.querySelectorAll('.detail-tabs a').forEach(a=>a.classList.toggle('active',a===link));
  });
 });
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
</script>
<script>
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
  btn.textContent = state ? '♥ Đã yêu thích' : '♡ Thêm yêu thích';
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
document.querySelectorAll('.detail-tabs a').forEach(link=>link.addEventListener('click',()=>{
 document.querySelectorAll('.detail-tabs a').forEach(item=>item.classList.remove('active'));link.classList.add('active');
}));
document.getElementById('mediaModal')?.addEventListener('show.bs.modal',event=>{
 const tab=event.relatedTarget?.dataset.mediaTab;
 const target=tab==='photos'?'#mediaPhotos':tab==='videos'?'#mediaVideos':'#mediaAll';
 const button=document.querySelector(`[data-bs-target="${target}"]`);
 if(button) bootstrap.Tab.getOrCreateInstance(button).show();
});
</script>
</body>
</html>
