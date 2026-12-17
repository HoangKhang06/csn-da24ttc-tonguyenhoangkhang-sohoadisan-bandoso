<?php
session_start();
require __DIR__ . '/../app/config.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: admin.php');
    exit;
}
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Phiên đăng nhập không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $loginId = trim($_POST['login_id'] ?? $_POST['email'] ?? '');
        $loginLower = strtolower($loginId);
        $password = $_POST['password'] ?? '';

        if ($loginId === '' || $password === '') {
            $error = 'Vui lòng nhập đầy đủ thông tin đăng nhập.';
        } else {
            // 1. Kiểm tra tài khoản quản trị trước (Role-based Redirect -> admin.php)
            $admin = null;
            try {
                $stAdmin = $pdo->prepare("
                    SELECT MaTaiKhoan, TenDangNhap, MatKhau, HoTen, VaiTro
                    FROM TAI_KHOAN_QUAN_TRI
                    WHERE (TenDangNhap = ? OR LOWER(Email) = ?) AND TrangThai = 'hoat_dong'
                    LIMIT 1
                ");
                $stAdmin->execute([$loginId, $loginLower]);
                $admin = $stAdmin->fetch();
            } catch (PDOException $e) {
                $admin = null;
            }

            if ($admin && password_verify($password, $admin['MatKhau'])) {
                unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$admin['MaTaiKhoan'];
                $_SESSION['admin_name'] = $admin['HoTen'];
                $_SESSION['role'] = $admin['VaiTro'] ?: 'admin';
                header('Location: admin.php');
                exit;
            }

            // 2. Kiểm tra tài khoản người dùng thường (Role-based Redirect -> index.php)
            try {
                $stUser = $pdo->prepare("
                    SELECT MaNguoiDung, HoTen, Email, MatKhau
                    FROM NGUOI_DUNG
                    WHERE LOWER(Email) = ? AND TrangThai = 'hoat_dong'
                    LIMIT 1
                ");
                $stUser->execute([$loginLower]);
                $user = $stUser->fetch();

                if ($user && password_verify($password, $user['MatKhau'])) {
                    unset($_SESSION['admin_id'], $_SESSION['admin_name']);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['MaNguoiDung'];
                    $_SESSION['user_name'] = $user['HoTen'];
                    $_SESSION['user_email'] = $user['Email'];
                    $_SESSION['role'] = 'user';
                    header('Location: index.php');
                    exit;
                }
                $error = 'Email/tên đăng nhập hoặc mật khẩu chưa chính xác.';
            } catch (PDOException $e) {
                $error = 'Email/tên đăng nhập hoặc mật khẩu chưa chính xác.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập | Di sản Vĩnh Long</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=20261220orb">
</head>
<body class="auth-page">
<!-- Lưới sóng cong góc màn hình đồng bộ giao diện mẫu -->
<svg class="auth-wave-top" viewBox="0 0 680 280" fill="none" preserveAspectRatio="none" aria-hidden="true">
  <path d="M0 0H680C530 35 370 115 245 190C150 245 65 268 0 280V0Z" fill="url(#waveTopA)" opacity="0.22"/>
  <path d="M0 0H540C390 42 255 102 150 165C82 206 34 228 0 240V0Z" fill="url(#waveTopB)"/>
  <defs>
    <linearGradient id="waveTopA" x1="0" y1="0" x2="640" y2="260" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1e40af"/>
      <stop offset="1" stop-color="#60a5fa"/>
    </linearGradient>
    <linearGradient id="waveTopB" x1="0" y1="0" x2="500" y2="220" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1d4ed8"/>
      <stop offset="0.6" stop-color="#2563eb"/>
      <stop offset="1" stop-color="#3b82f6"/>
    </linearGradient>
  </defs>
</svg>

<svg class="auth-wave-bottom" viewBox="0 0 1440 240" fill="none" preserveAspectRatio="none" aria-hidden="true">
  <path d="M0 130C260 215 580 205 920 120C1145 64 1315 22 1440 0V240H0V130Z" fill="url(#waveBotA)" opacity="0.32"/>
  <path d="M0 155C295 235 640 220 980 140C1195 90 1345 55 1440 36V240H0V155Z" fill="url(#waveBotB)"/>
  <defs>
    <linearGradient id="waveBotA" x1="0" y1="240" x2="1440" y2="20" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1e3a8a"/>
      <stop offset="0.55" stop-color="#3b82f6"/>
      <stop offset="1" stop-color="#93c5fd"/>
    </linearGradient>
    <linearGradient id="waveBotB" x1="0" y1="240" x2="1440" y2="40" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1d4ed8"/>
      <stop offset="0.5" stop-color="#2563eb"/>
      <stop offset="1" stop-color="#60a5fa"/>
    </linearGradient>
  </defs>
</svg>

<main class="auth-shell">
  <!-- Cột trái: Biểu tượng nhận diện & Tiêu đề hệ thống -->
  <section class="auth-showcase">
    <a href="index.php" class="auth-logo-orb" aria-label="Về trang chủ Di sản Vĩnh Long">
      <span class="orb-ring"></span>
      <div class="orb-core">
        <svg width="56" height="56" viewBox="0 0 64 64" fill="none" aria-hidden="true">
          <path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M17 23H47" stroke="#dbeafe" stroke-width="2.4" stroke-linecap="round"/>
          <path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3" stroke-linecap="round"/>
          <path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.2" stroke-linecap="round"/>
        </svg>
      </div>
      <span class="orb-spark orb-spark-1"></span>
      <span class="orb-spark orb-spark-2"></span>
    </a>
    <h2 class="auth-showcase-title">DI SẢN VĨNH LONG</h2>
    <p class="auth-showcase-sub">Hệ thống số hóa, tra cứu và lưu giữ giá trị di sản văn hóa Vĩnh Long</p>
  </section>

  <!-- Cột phải: Thẻ biểu mẫu đăng nhập -->
  <section class="auth-card">
    <h1 class="auth-card-title">Đăng nhập</h1>

    <?php if (isset($_GET['registered'])): ?>
      <div class="alert alert-success py-2 px-3 small mb-3">Tạo tài khoản thành công. Mời bạn đăng nhập.</div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger py-2 px-3 small mb-3"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="vstack gap-3">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <div>
        <label class="form-label">Tên đăng nhập</label>
        <input type="text" name="login_id" class="form-control" required autocomplete="username" placeholder="Nhập email hoặc tên đăng nhập" value="<?= e($_POST['login_id'] ?? $_POST['email'] ?? '') ?>">
      </div>
      <div>
        <label class="form-label">Mật khẩu</label>
        <div class="pw-wrap">
          <input type="password" id="loginPassword" name="password" class="form-control" required autocomplete="current-password" placeholder="Nhập mật khẩu">
          <button type="button" class="pw-toggle" data-target="loginPassword" aria-label="Hiện hoặc ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
            <svg class="icon-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="icon-eye-off d-none" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
          </button>
        </div>
      </div>
      <button class="btn btn-primary auth-submit-btn mt-1">Đăng nhập</button>
    </form>

    <div class="auth-card-links">
      <p class="mb-2">Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a></p>
      <a href="index.php" class="auth-back-link">Quay lại trang</a>
    </div>
  </section>
</main>

<script>
document.querySelectorAll('.pw-toggle').forEach(btn => {
  btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.target);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.querySelector('.icon-eye')?.classList.toggle('d-none', show);
    btn.querySelector('.icon-eye-off')?.classList.toggle('d-none', !show);
  });
});
</script>
</body>
</html>
