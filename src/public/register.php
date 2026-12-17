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

function ensureUserTables(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS NGUOI_DUNG (
            MaNguoiDung INT AUTO_INCREMENT PRIMARY KEY,
            HoTen VARCHAR(120) NOT NULL,
            Email VARCHAR(190) NOT NULL UNIQUE,
            MatKhau VARCHAR(255) NOT NULL,
            TrangThai VARCHAR(20) NOT NULL DEFAULT 'hoat_dong',
            NgayTao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS YEU_THICH_DI_SAN (
            MaYeuThich INT AUTO_INCREMENT PRIMARY KEY,
            MaNguoiDung INT NOT NULL,
            MaDiSan INT NOT NULL,
            NgayTao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_heritage (MaNguoiDung, MaDiSan),
            CONSTRAINT fk_yt_user FOREIGN KEY (MaNguoiDung)
                REFERENCES NGUOI_DUNG(MaNguoiDung) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_yt_heritage FOREIGN KEY (MaDiSan)
                REFERENCES DI_SAN_VAN_HOA(MaDiSan) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = 'Phiên đăng ký không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Vui lòng nhập họ tên và email hợp lệ.';
        } elseif (!str_ends_with($email, '@gmail.com')) {
            $error = 'Chỉ chấp nhận địa chỉ email có đuôi @gmail.com.';
        } elseif (strlen($password) < 6 || !preg_match('/^[A-Z]/', $password)) {
            $error = 'Mật khẩu phải có ít nhất 6 ký tự và ký tự đầu tiên viết hoa.';
        } elseif ($password !== $confirm) {
            $error = 'Mật khẩu xác nhận chưa trùng khớp.';
        } else {
            try {
                ensureUserTables($pdo);
                $chkAdmin = $pdo->prepare("SELECT 1 FROM TAI_KHOAN_QUAN_TRI WHERE LOWER(Email) = ? OR LOWER(TenDangNhap) = ? LIMIT 1");
                $chkAdmin->execute([$email, $email]);
                if ($chkAdmin->fetchColumn()) {
                    $error = 'Email này đã được sử dụng.';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO NGUOI_DUNG (HoTen, Email, MatKhau, TrangThai) VALUES (?, ?, ?, 'hoat_dong')");
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                    header('Location: login.php?registered=1');
                    exit;
                }
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000') {
                    $error = 'Email này đã được đăng ký.';
                } else {
                    $error = 'Không thể tạo tài khoản (' . $e->getMessage() . ').';
                }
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
<title>Đăng ký | Di sản Vĩnh Long</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=20261220orb">
</head>
<body class="auth-page auth-page-register">
<!-- Lưới sóng cong góc màn hình đồng bộ giao diện mẫu -->
<svg class="auth-wave-top" viewBox="0 0 680 280" fill="none" preserveAspectRatio="none" aria-hidden="true">
  <path d="M0 0H680C530 35 370 115 245 190C150 245 65 268 0 280V0Z" fill="url(#waveTopA2)" opacity="0.22"/>
  <path d="M0 0H540C390 42 255 102 150 165C82 206 34 228 0 240V0Z" fill="url(#waveTopB2)"/>
  <defs>
    <linearGradient id="waveTopA2" x1="0" y1="0" x2="640" y2="260" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1e40af"/>
      <stop offset="1" stop-color="#60a5fa"/>
    </linearGradient>
    <linearGradient id="waveTopB2" x1="0" y1="0" x2="500" y2="220" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1d4ed8"/>
      <stop offset="0.6" stop-color="#2563eb"/>
      <stop offset="1" stop-color="#3b82f6"/>
    </linearGradient>
  </defs>
</svg>

<svg class="auth-wave-bottom" viewBox="0 0 1440 240" fill="none" preserveAspectRatio="none" aria-hidden="true">
  <path d="M0 130C260 215 580 205 920 120C1145 64 1315 22 1440 0V240H0V130Z" fill="url(#waveBotA2)" opacity="0.32"/>
  <path d="M0 155C295 235 640 220 980 140C1195 90 1345 55 1440 36V240H0V155Z" fill="url(#waveBotB2)"/>
  <defs>
    <linearGradient id="waveBotA2" x1="0" y1="240" x2="1440" y2="20" gradientUnits="userSpaceOnUse">
      <stop stop-color="#1e3a8a"/>
      <stop offset="0.55" stop-color="#3b82f6"/>
      <stop offset="1" stop-color="#93c5fd"/>
    </linearGradient>
    <linearGradient id="waveBotB2" x1="0" y1="240" x2="1440" y2="40" gradientUnits="userSpaceOnUse">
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
    <p class="auth-showcase-sub">Tham gia không gian văn hóa số để lưu trữ và khám phá di sản địa phương</p>
  </section>

  <!-- Cột phải: Thẻ biểu mẫu đăng ký -->
  <section class="auth-card auth-card-register">
    <h1 class="auth-card-title">Đăng ký tài khoản</h1>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 px-3 small mb-3"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="vstack gap-3">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <div>
        <label class="form-label">Họ và tên</label>
        <input name="name" class="form-control" required maxlength="120" placeholder="Nhập họ và tên đầy đủ" value="<?= e($_POST['name'] ?? '') ?>">
      </div>
      <div>
        <label class="form-label">Email (@gmail.com)</label>
        <input type="email" name="email" class="form-control" required placeholder="Nhập địa chỉ Gmail" value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <div>
        <label class="form-label">Mật khẩu</label>
        <div class="pw-wrap">
          <input type="password" id="regPassword" name="password" class="form-control" required minlength="6" pattern="[A-Z].{5,}" autocomplete="new-password" placeholder="Tối thiểu 6 ký tự, chữ đầu viết hoa">
          <button type="button" class="pw-toggle" data-target="regPassword" aria-label="Hiện hoặc ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
            <svg class="icon-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="icon-eye-off d-none" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
          </button>
        </div>
      </div>
      <div>
        <label class="form-label">Nhập lại mật khẩu</label>
        <div class="pw-wrap">
          <input type="password" id="regConfirmPassword" name="confirm_password" class="form-control" required minlength="6" pattern="[A-Z].{5,}" autocomplete="new-password" placeholder="Nhập lại mật khẩu để xác nhận">
          <button type="button" class="pw-toggle" data-target="regConfirmPassword" aria-label="Hiện hoặc ẩn mật khẩu xác nhận" title="Hiện/ẩn mật khẩu">
            <svg class="icon-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="icon-eye-off d-none" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
          </button>
        </div>
      </div>
      <button class="btn btn-primary auth-submit-btn mt-1">Tạo tài khoản</button>
    </form>

    <div class="auth-card-links">
      <p class="mb-2">Đã có tài khoản? <a href="login.php">Đăng nhập</a></p>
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
