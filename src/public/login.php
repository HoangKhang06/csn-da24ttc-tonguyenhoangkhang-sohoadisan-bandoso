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
<link rel="stylesheet" href="assets/style.css?v=20261129final">
</head>
<body class="auth-page">
<main class="auth-card">
 <a class="auth-brand" href="index.php"> DS · DI SẢN VĨNH LONG</a>
 <span class="eyebrow"> CHÀO MỪNG TRỞ LẠI</span>
 <h1>Đăng nhập</h1>
 <p class="text-secondary">Đăng nhập tài khoản.</p>
 <?php if (isset($_GET['registered'])): ?><div class="alert alert-success">Tạo tài khoản thành công. Mời bạn đăng nhập.</div><?php endif; ?>
 <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
 <form method="post" class="vstack gap-3">
  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
  <div>
   <label class="form-label">Email hoặc Tên đăng nhập</label>
   <input type="text" name="login_id" class="form-control form-control-lg" required autocomplete="username" placeholder="Nhập email hoặc tên đăng nhập" value="<?= e($_POST['login_id'] ?? $_POST['email'] ?? '') ?>">
  </div>
  <div>
   <label class="form-label">Mật khẩu</label>
   <div class="pw-wrap">
    <input type="password" id="loginPassword" name="password" class="form-control form-control-lg" required autocomplete="current-password" placeholder="Nhập mật khẩu">
    <button type="button" class="pw-toggle" data-target="loginPassword" aria-label="Hiện hoặc ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
     <svg class="icon-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
     <svg class="icon-eye-off d-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
    </button>
   </div>
  </div>
  <button class="btn btn-primary btn-lg">Đăng nhập</button>
 </form>
 <p class="text-center mt-4 mb-0">Chưa có tài khoản? <a href="register.php">Đăng ký</a></p>
 <p class="small text-secondary mt-3 mb-0"><a href="index.php">← Quay lại trang khám phá</a></p>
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
