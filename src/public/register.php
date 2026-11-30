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
<link rel="stylesheet" href="assets/style.css?v=20261130admin4">
</head>
<body class="auth-page">
<main class="auth-card">
 <a class="auth-brand" href="index.php">DS · DI SẢN VĨNH LONG</a>
 <span class="eyebrow">TẠO TÀI KHOẢN</span>
 <h1>Tham gia không gian văn hóa số</h1>
 <p class="text-secondary">Tạo tài khoản để sử dụng các tiện ích.</p>
 <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
 <form method="post" class="vstack gap-3">
  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
  <div>
   <label class="form-label">Họ và tên</label>
   <input name="name" class="form-control form-control-lg" required maxlength="120" placeholder="Nhập họ và tên đầy đủ" value="<?= e($_POST['name'] ?? '') ?>">
  </div>
  <div>
   <label class="form-label">Email</label>
   <input type="email" name="email" class="form-control form-control-lg" required placeholder="Nhập email" value="<?= e($_POST['email'] ?? '') ?>">
  </div>
  <div>
   <label class="form-label">Mật khẩu</label>
   <div class="pw-wrap">
    <input type="password" id="regPassword" name="password" class="form-control form-control-lg" required minlength="6" pattern="[A-Z].{5,}" autocomplete="new-password" placeholder="Nhập mật khẩu">
    <button type="button" class="pw-toggle" data-target="regPassword" aria-label="Hiện hoặc ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
     <svg class="icon-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
     <svg class="icon-eye-off d-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
    </button>
   </div>
  </div>
  <div>
   <label class="form-label">Nhập lại mật khẩu</label>
   <div class="pw-wrap">
    <input type="password" id="regConfirmPassword" name="confirm_password" class="form-control form-control-lg" required minlength="6" pattern="[A-Z].{5,}" autocomplete="new-password" placeholder="Nhập lại mật khẩu để xác nhận">
    <button type="button" class="pw-toggle" data-target="regConfirmPassword" aria-label="Hiện hoặc ẩn mật khẩu xác nhận" title="Hiện/ẩn mật khẩu">
     <svg class="icon-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
     <svg class="icon-eye-off d-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
    </button>
   </div>
  </div>
  <button class="btn btn-primary btn-lg">Tạo tài khoản</button>
 </form>
 <p class="text-center mt-4 mb-0">Đã có tài khoản? <a href="login.php">Đăng nhập</a></p>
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
