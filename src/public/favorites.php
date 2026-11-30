<?php
session_start();
require __DIR__ . '/../app/config.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$stmt = $pdo->prepare("SELECT d.MaDiSan,d.TenDiSan,d.DiaChi,l.TenLoai,
 (SELECT h.DuongDan FROM HINH_ANH_DI_SAN h WHERE h.MaDiSan=d.MaDiSan ORDER BY h.LaAnhDaiDien DESC,h.ThuTuHienThi LIMIT 1) AS Anh
 FROM YEU_THICH_DI_SAN y JOIN DI_SAN_VAN_HOA d ON d.MaDiSan=y.MaDiSan
 JOIN LOAI_DI_SAN l ON l.MaLoai=d.MaLoai
 WHERE y.MaNguoiDung=? AND d.TrangThaiCho='cong_bo' ORDER BY y.NgayTao DESC");
$stmt->execute([$_SESSION['user_id']]); $items=$stmt->fetchAll();
?>
<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Di sản yêu thích | Di sản Vĩnh Long</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="assets/style.css?v=20261130favorites2"></head>
<body class="favorites-page">
<nav class="navbar bg-white border-bottom py-3"><div class="container"><a class="navbar-brand fw-bold text-primary" href="index.php">DS · DI SẢN VĨNH LONG</a><a class="btn btn-outline-primary rounded-pill px-3" href="index.php">← Khám phá di sản</a></div></nav>
<main class="container favorites-wrap py-4 py-lg-5">
 <div class="favorites-heading"><div><span class="eyebrow">KHÔNG GIAN CÁ NHÂN</span><h1>Di sản yêu thích</h1><p>Lưu lại những địa điểm bạn muốn tìm hiểu hoặc ghé thăm.</p></div><div class="favorites-count"><strong><?= count($items) ?></strong><span>địa điểm đã lưu</span></div></div>
 <?php if ($items): ?><div class="row g-4"><?php foreach($items as $item): ?><div class="col-md-6 col-lg-4"><article class="favorite-card">
  <a class="favorite-image-link" href="detail.php?id=<?= (int)$item['MaDiSan'] ?>"><?php if($item['Anh']): ?><img src="<?= e($item['Anh']) ?>" alt="<?= e($item['TenDiSan']) ?>"><?php else: ?><div class="favorite-placeholder">DI SẢN VĨNH LONG</div><?php endif; ?></a>
  <div class="favorite-content"><span class="favorite-type"><?= e($item['TenLoai']) ?></span><h2><?= e($item['TenDiSan']) ?></h2><p><?= e($item['DiaChi'] ?: 'Chưa cập nhật địa chỉ') ?></p><div class="favorite-actions"><a class="btn btn-primary" href="detail.php?id=<?= (int)$item['MaDiSan'] ?>">Xem chi tiết</a><form method="post" action="favorite_action.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int)$item['MaDiSan'] ?>"><input type="hidden" name="return" value="favorites.php"><button class="btn btn-light" title="Bỏ yêu thích">♥ Đã lưu</button></form></div></div>
 </article></div><?php endforeach; ?></div><?php else: ?>
 <section class="favorites-empty"><div class="empty-heart">♡</div><h2>Chưa có di sản nào được lưu</h2><p>Khi bạn chọn biểu tượng yêu thích tại một địa điểm, nơi đó sẽ xuất hiện ở đây.</p><a class="btn btn-primary rounded-pill px-4" href="index.php">Khám phá bản đồ</a></section><?php endif; ?>
</main></body></html>
