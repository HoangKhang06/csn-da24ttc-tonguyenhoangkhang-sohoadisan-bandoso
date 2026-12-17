<?php
session_start();
require __DIR__ . '/../app/config.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?redirect=favorites.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("
    SELECT d.MaDiSan, d.TenDiSan, d.DiaChi, l.TenLoai, y.NgayTao,
           (SELECT h.DuongDan FROM HINH_ANH_DI_SAN h
            WHERE h.MaDiSan = d.MaDiSan
            ORDER BY h.LaAnhDaiDien DESC, h.ThuTuHienThi ASC LIMIT 1) AS Anh
    FROM YEU_THICH_DI_SAN y
    JOIN DI_SAN_VAN_HOA d ON d.MaDiSan = y.MaDiSan
    JOIN LOAI_DI_SAN l ON l.MaLoai = d.MaLoai
    WHERE y.MaNguoiDung = ? AND d.TrangThaiCho = 'cong_bo'
    ORDER BY y.NgayTao DESC
");
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

$totalPlaces = (int)$pdo->query("SELECT COUNT(*) FROM DI_SAN_VAN_HOA WHERE TrangThaiCho = 'cong_bo'")->fetchColumn();

$categories = [];
foreach ($items as $it) {
    $cat = trim((string)($it['TenLoai'] ?? ''));
    if ($cat !== '') {
        $categories[$cat] = ($categories[$cat] ?? 0) + 1;
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Di sản yêu thích | Di sản Vĩnh Long</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=20261220orb">
</head>
<body class="favorites-page ds-fav-page-v2">

<header class="navbar ds-detail-header">
  <div class="ds-events-header-wrap ds-detail-header-inner">
    <div class="ds-detail-top-left">
      <button type="button" class="ds-icon-btn ds-detail-drawer-trigger" id="openPublicNavDrawer" title="Mở menu điều hướng &amp; tiện ích" aria-label="Menu điều hướng">☰</button>
      <a class="navbar-brand fw-bold text-primary ds-detail-brand" href="index.php">
        <span class="ds-floating-orb" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span>
        <span><strong>DI SẢN VĨNH LONG</strong><small>Không gian văn hóa số</small></span>
      </a>
      <div class="ds-breadcrumb ds-detail-breadcrumb">
        <a href="index.php">Trang chủ</a>
        <b>/</b>
        <strong>Di sản yêu thích</strong>
      </div>
    </div>
    <div class="ds-detail-actions">
      <a class="ds-fav-home-btn" href="index.php" title="Quay về bản đồ trang chủ">
        <span class="ds-fav-home-ico" aria-hidden="true">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
        </span>
        <span class="ds-fav-home-text">Trang chủ</span>
      </a>
    </div>
  </div>
</header>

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
    <a class="ds-pub-link active" href="favorites.php">
      <span class="ds-pub-ico">♥</span>
      <span><b>Di sản yêu thích</b><small>Danh sách địa điểm đã lưu (<?= count($items) ?>)</small></span>
    </a>
    <a class="ds-pub-link" href="index.php?open_list=1">
      <span class="ds-pub-ico">🏛️</span>
      <span><b>Danh sách di sản (<?= $totalPlaces ?>)</b><small>Mở bảng danh sách địa điểm</small></span>
    </a>
  </div>

  <div class="ds-pub-drawer-divider"></div>

  <div class="ds-pub-drawer-section">
    <div class="ds-pub-section-label">TÀI KHOẢN</div>
    <div class="ds-pub-account-box">
      <span class="ds-user-avatar"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span>
      <div><b><?= e($_SESSION['user_name'] ?? 'Người dùng') ?></b><small>Tài khoản khách đã đăng nhập</small></div>
    </div>
    <a class="ds-pub-link text-danger" href="logout.php"><span class="ds-pub-ico">↪</span><span><b>Đăng xuất</b><small>Thoát tài khoản hiện tại</small></span></a>
  </div>
</aside>

<main class="container ds-fav-main">
  <header class="ds-fav-hero">
    <div class="ds-fav-hero-left">
      <span class="ds-fav-symbol" aria-hidden="true">♥</span>
      <div>
        <span class="eyebrow">KHÔNG GIAN CÁ NHÂN</span>
        <h1>Di sản yêu thích</h1>
        <p>Bộ sưu tập các di tích, đình chùa, bảo tàng và địa điểm văn hóa tại Vĩnh Long mà bạn đã lưu lại để tìm hiểu hoặc lên kế hoạch ghé thăm.</p>
      </div>
    </div>
    <div class="ds-fav-hero-stats">
      <div class="ds-fav-stat-box">
        <strong><?= count($items) ?></strong>
        <span>Địa điểm đã lưu</span>
      </div>
      <div class="ds-fav-stat-box">
        <strong><?= count($categories) ?></strong>
        <span>Loại hình di sản</span>
      </div>
    </div>
  </header>

  <?php if ($items): ?>
    <div class="ds-fav-toolbar">
      <div class="ds-fav-pills" id="favCategoryFilters">
        <button type="button" class="ds-fav-filter-btn is-active" data-cat="all">Tất cả (<?= count($items) ?>)</button>
        <?php foreach ($categories as $catName => $catCount): ?>
          <button type="button" class="ds-fav-filter-btn" data-cat="<?= e($catName) ?>"><?= e($catName) ?> (<?= $catCount ?>)</button>
        <?php endforeach; ?>
      </div>
      <div class="ds-fav-search-box">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="text" id="favSearchInput" placeholder="Tìm nhanh trong danh sách đã lưu..." aria-label="Tìm nhanh di sản yêu thích">
      </div>
    </div>

    <div class="row g-4" id="favCardsGrid">
      <?php foreach ($items as $item): ?>
        <div class="col-md-6 col-lg-4 ds-fav-col" data-cat="<?= e($item['TenLoai']) ?>" data-search="<?= e(mb_strtolower($item['TenDiSan'] . ' ' . ($item['DiaChi'] ?? '') . ' ' . $item['TenLoai'], 'UTF-8')) ?>">
          <article class="favorite-card ds-fav-card-v2">
            <a class="favorite-image-link" href="detail.php?id=<?= (int)$item['MaDiSan'] ?>">
              <?php if ($item['Anh']): ?>
                <img src="<?= e($item['Anh']) ?>" alt="<?= e($item['TenDiSan']) ?>" loading="lazy">
              <?php else: ?>
                <div class="favorite-placeholder ds-fav-placeholder-v2">
                  <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/></svg>
                  <span>DI SẢN VĨNH LONG</span>
                </div>
              <?php endif; ?>
              <span class="ds-fav-badge-type"><?= e($item['TenLoai']) ?></span>
            </a>

            <div class="favorite-content ds-fav-card-body">
              <h2><a href="detail.php?id=<?= (int)$item['MaDiSan'] ?>"><?= e($item['TenDiSan']) ?></a></h2>
              <p class="ds-fav-address">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <span><?= e($item['DiaChi'] ?: 'Tỉnh Vĩnh Long') ?></span>
              </p>

              <div class="favorite-actions ds-fav-card-actions">
                <a class="btn btn-primary ds-fav-btn-detail" href="detail.php?id=<?= (int)$item['MaDiSan'] ?>">Xem chi tiết</a>
                <form method="post" action="favorite_action.php" class="m-0">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="id" value="<?= (int)$item['MaDiSan'] ?>">
                  <input type="hidden" name="return" value="favorites.php">
                  <button class="btn ds-fav-btn-saved" title="Nhấn để bỏ khỏi danh sách yêu thích">♥ Đã lưu</button>
                </form>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="favorites-empty d-none mt-3" id="favFilterEmpty">
      <div class="empty-heart">⌕</div>
      <h2>Không tìm thấy địa điểm phù hợp</h2>
      <p>Thử chọn lại bộ lọc loại hình hoặc xóa từ khóa tìm kiếm để xem toàn bộ danh sách đã lưu.</p>
    </div>
  <?php else: ?>
    <section class="favorites-empty ds-fav-empty-v2">
      <div class="empty-heart">♡</div>
      <h2>Chưa có di sản nào được lưu</h2>
      <p>Khi bạn nhấn nút yêu thích tại một địa điểm trên bản đồ hoặc trang chi tiết, di sản đó sẽ xuất hiện tại đây.</p>
      <a class="btn btn-primary rounded-pill px-4 py-2" href="index.php">Khám phá bản đồ di sản</a>
    </section>
  <?php endif; ?>
</main>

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
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') setPublicNavOpen(false);
  });

  const filterBtns = document.querySelectorAll('#favCategoryFilters .ds-fav-filter-btn');
  const searchInput = document.getElementById('favSearchInput');
  const cols = document.querySelectorAll('#favCardsGrid .ds-fav-col');
  const emptyBox = document.getElementById('favFilterEmpty');
  let activeCat = 'all';

  function applyFavFilters() {
    if (!cols.length) return;
    const q = (searchInput?.value || '').trim().toLowerCase();
    let visible = 0;
    cols.forEach(col => {
      const matchCat = activeCat === 'all' || col.dataset.cat === activeCat;
      const matchText = !q || (col.dataset.search || '').includes(q);
      const show = matchCat && matchText;
      col.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    if (emptyBox) {
      emptyBox.classList.toggle('d-none', visible > 0);
    }
  }

  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      filterBtns.forEach(b => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      activeCat = btn.dataset.cat || 'all';
      applyFavFilters();
    });
  });

  searchInput?.addEventListener('input', applyFavFilters);
})();
</script>
</body>
</html>