<?php
session_start();
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/event_helpers.php';

ensureEventSchema($pdo);

$rawEvents = $pdo->query("
    SELECT s.*, d.TenDiSan
    FROM SU_KIEN_VAN_HOA s
    LEFT JOIN DI_SAN_VAN_HOA d ON d.MaDiSan = s.MaDiSan
")->fetchAll();

$today = new DateTimeImmutable('today');
$organized = sortAndGroupEventsByYear($rawEvents, $today);
$events = $organized['sorted'];
$yearGroups = $organized['grouped'];

$countUpcoming = 0;
$countOngoing = 0;
$countPast = 0;

foreach ($events as $ev) {
    $sk = $ev['_schedule']['status_key'];
    if ($sk === 'upcoming') {
        $countUpcoming++;
    } elseif ($sk === 'ongoing') {
        $countOngoing++;
    } elseif ($sk === 'past') {
        $countPast++;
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
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Sự kiện văn hóa | Di sản Vĩnh Long</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=20261220orb">
  <style>
    .ds-events-header-wrap {
      max-width: 1180px;
      margin: 0 auto;
      padding: 0 16px;
      width: 100%;
    }
    .ds-events-home-btn {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 8px 14px;
      border-radius: 22px;
      background: #eef5fc;
      color: #1765a3;
      text-decoration: none;
      font-size: 0.83rem;
      font-weight: 650;
      border: 1px solid #d6e7f7;
      transition: background 0.16s ease, color 0.16s ease;
    }
    .ds-events-home-btn:hover {
      background: #1769aa;
      color: #fff;
      border-color: #1769aa;
    }
    .ds-ev-filter-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 22px;
    }
    .ds-ev-pills {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .ds-ev-filter-btn {
      border: 1px solid #dce6ef;
      background: #fff;
      color: #365977;
      border-radius: 999px;
      padding: 6px 14px;
      font-size: 0.82rem;
      font-weight: 650;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.15s ease;
    }
    .ds-ev-filter-btn:hover {
      background: #f0f6fc;
      border-color: #b8d3ea;
    }
    .ds-ev-filter-btn.is-active {
      background: #1769aa;
      color: #fff;
      border-color: #1769aa;
    }
    .ds-ev-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      display: inline-block;
    }
    .ds-ev-dot.dot-warning { background: #f59e0b; }
    .ds-ev-dot.dot-success { background: #16a34a; }
    .ds-ev-dot.dot-dark    { background: #1e293b; }
    .ds-ev-year-section {
      margin-bottom: 32px;
    }
    .ds-ev-year-heading {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 10px 16px;
      background: #eaf3fb;
      border-left: 4px solid #1769aa;
      border-radius: 10px;
      margin-bottom: 16px;
    }
    .ds-ev-year-heading h3 {
      margin: 0;
      font-size: 1.05rem;
      font-weight: 800;
      color: #163a5f;
    }
    .ds-ev-year-heading span {
      font-size: 0.8rem;
      font-weight: 700;
      color: #1769aa;
      background: #fff;
      padding: 3px 10px;
      border-radius: 999px;
      border: 1px solid #d4e6f6;
    }
    .ds-event-badge {
      font-size: 0.75rem;
      font-weight: 700;
      padding: 5px 11px;
      border-radius: 999px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .ds-event-badge.tone-warning {
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #fcd34d;
    }
    .ds-event-badge.tone-success {
      background: #dcfce7;
      color: #166534;
      border: 1px solid #86efac;
    }
    .ds-event-badge.tone-dark {
      background: #1e293b;
      color: #ffffff;
    }
    .ds-event-badge.tone-secondary {
      background: #e2e8f0;
      color: #475569;
    }
    .ds-event-card.is-past {
      border-color: #cbd5e1;
      background: #fafbfc;
    }
    .ds-event-card.is-past h2 {
      color: #334155;
    }
    .ds-event-cal-tag {
      display: inline-block;
      font-size: 0.72rem;
      font-weight: 650;
      border-radius: 6px;
      padding: 2px 8px;
      margin-left: 6px;
    }
    .ds-event-cal-tag.is-lunar {
      color: #9a3412;
      background: #fff7ed;
      border: 1px solid #fed7aa;
    }
    .ds-event-cal-tag.is-solar {
      color: #0369a1;
      background: #f0f9ff;
      border: 1px solid #bae6fd;
    }
  </style>
</head>
<body class="ds-events-page">

<!-- Thanh đầu trang đồng bộ với trang chi tiết & trang chủ -->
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
        <strong>Sự kiện văn hóa</strong>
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

<!-- Ngăn kéo Menu điều hướng bên trái -->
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
    <a class="ds-pub-link active" href="events.php">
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
      <a class="ds-pub-link" href="register.php"><span class="ds-pub-ico">✨</span><span><b>Đăng ký tài khoản khách</b><small>Tạo tài khoản mới để lưu di sản</small></span></a>
    <?php endif; ?>
  </div>
</aside>

<main class="container ds-events-main">
  <header class="ds-events-hero">
    <span class="ds-events-symbol" aria-hidden="true">▦</span>
    <div>
      <span class="eyebrow">LỊCH VĂN HÓA VĨNH LONG</span>
      <h1>Sự kiện văn hóa</h1>
      <p>Theo dõi các lễ hội, hoạt động văn hóa và thời điểm tổ chức được cập nhật tự động theo thời gian thực.</p>
    </div>
  </header>

  <div class="ds-events-intro">
    <div>
      <h2>Lịch sự kiện</h2>
      <p>Màu vàng: Sắp diễn ra · Màu xanh: Đang diễn ra · Màu đen: Đã diễn ra.</p>
    </div>
    <span class="ds-events-count"><?= count($events) ?> sự kiện được công bố</span>
  </div>

  <?php if ($events): ?>
  <div class="ds-ev-filter-bar">
    <div class="ds-ev-pills" id="evStatusFilters">
      <button type="button" class="ds-ev-filter-btn is-active" data-filter="all">Tất cả (<?= count($events) ?>)</button>
      <button type="button" class="ds-ev-filter-btn" data-filter="warning"><span class="ds-ev-dot dot-warning"></span> Sắp diễn ra (<?= $countUpcoming ?>)</button>
      <button type="button" class="ds-ev-filter-btn" data-filter="success"><span class="ds-ev-dot dot-success"></span> Đang diễn ra (<?= $countOngoing ?>)</button>
      <button type="button" class="ds-ev-filter-btn" data-filter="dark"><span class="ds-ev-dot dot-dark"></span> Đã diễn ra (<?= $countPast ?>)</button>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($yearGroups): ?>
    <div id="dsEventsContainer">
      <?php foreach ($yearGroups as $grp): ?>
        <section class="ds-ev-year-section" data-year-section="1">
          <div class="ds-ev-year-heading">
            <h3>📅 <?= e($grp['label']) ?></h3>
            <span><?= count($grp['items']) ?> sự kiện</span>
          </div>
          <div class="ds-events-grid">
            <?php foreach ($grp['items'] as $ev): ?>
              <?php
                $sch = $ev['_schedule'];
                $tone = $sch['badge_tone'];
                $isPast = ($sch['status_key'] === 'past');
              ?>
              <article class="ds-event-card <?= $isPast ? 'is-past' : '' ?>" data-tone="<?= e($tone) ?>">
                <div class="ds-event-card-top">
                  <span class="ds-event-date-icon" aria-hidden="true">▣</span>
                  <span class="ds-event-badge tone-<?= e($tone) ?>">● <?= e($sch['status_text']) ?></span>
                </div>
                <div class="ds-event-card-body">
                  <div>
                    <span class="ds-event-kicker">SỰ KIỆN VĂN HÓA</span>
                    <span class="ds-event-cal-tag <?= $sch['calendar_type'] === 'am_lich' ? 'is-lunar' : 'is-solar' ?>">
                      <?= $sch['calendar_type'] === 'am_lich' ? '🌙' : '☀️' ?> <?= e($sch['calendar_label']) ?>
                    </span>
                  </div>
                  <h2><?= e($ev['TenSuKien']) ?></h2>
                  <p><?= e($ev['MoTa'] ?: 'Thông tin giới thiệu sự kiện đang được cập nhật.') ?></p>
                  <div class="ds-event-meta">
                    <div>
                      <span>Thời gian</span>
                      <b><?= e($sch['date_label']) ?></b>
                    </div>
                    <div>
                      <span>Địa điểm</span>
                      <b><?= e($ev['DiaDiemToChuc'] ?: $ev['TenDiSan'] ?: 'Đang cập nhật') ?></b>
                    </div>
                  </div>
                  <?php if (!empty($ev['TenDiSan'])): ?>
                    <a class="ds-event-related" href="detail.php?id=<?= (int)$ev['MaDiSan'] ?>">Xem di sản liên quan <span>→</span></a>
                  <?php endif; ?>
                  <?php if (!empty($ev['GhiChu'])): ?>
                    <details class="ds-event-note">
                      <summary>Thông tin bổ sung</summary>
                      <p><?= nl2br(e($ev['GhiChu'])) ?></p>
                    </details>
                  <?php endif; ?>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <section class="ds-events-grid">
      <div class="ds-events-empty">
        <span aria-hidden="true">▦</span>
        <h2>Chưa có sự kiện được công bố</h2>
        <p>Các sự kiện sẽ xuất hiện tại đây sau khi được quản trị viên cập nhật và công bố.</p>
        <a href="index.php">Khám phá bản đồ di sản</a>
      </div>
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

  // Lọc nhanh theo trạng thái màu (tự động ẩn nhóm năm không có sự kiện khớp)
  const filterBtns = document.querySelectorAll('#evStatusFilters .ds-ev-filter-btn');
  const yearSections = document.querySelectorAll('#dsEventsContainer [data-year-section="1"]');
  filterBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      filterBtns.forEach(b => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      const f = btn.dataset.filter;
      yearSections.forEach(sec => {
        let visibleInSec = 0;
        sec.querySelectorAll('.ds-event-card').forEach(card => {
          const show = (f === 'all' || card.dataset.tone === f);
          card.style.display = show ? '' : 'none';
          if (show) visibleInSec++;
        });
        sec.style.display = visibleInSec > 0 ? '' : 'none';
      });
    });
  });
})();
</script>
</body>
</html>
