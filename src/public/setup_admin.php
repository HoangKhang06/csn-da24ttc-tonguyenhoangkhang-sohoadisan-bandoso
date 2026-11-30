<?php
// CHAY MOT LAN TREN LOCALHOST, SAU DO XOA FILE NAY.
session_start();
require __DIR__ . '/../app/config.php';
$email = 'hkhang123@gmail.com';
$passwordHash = '$2y$12$oQnzgoDfys7oKLQNrpAunOAlDWrrqBvoiDLydt43bUjbF70Td/qZS';
$name = 'Quản trị viên';
try {
    $find = $pdo->prepare("SELECT MaTaiKhoan FROM TAI_KHOAN_QUAN_TRI WHERE Email = ? OR TenDangNhap = ? LIMIT 1");
    $find->execute([$email, $email]);
    $existing = $find->fetch();
    if ($existing) {
        $update = $pdo->prepare("UPDATE TAI_KHOAN_QUAN_TRI SET TenDangNhap=?, Email=?, MatKhau=?, HoTen=?, VaiTro='admin', TrangThai='hoat_dong' WHERE MaTaiKhoan=?");
        $update->execute([$email, $email, $passwordHash, $name, $existing['MaTaiKhoan']]);
    } else {
        $insert = $pdo->prepare("INSERT INTO TAI_KHOAN_QUAN_TRI (TenDangNhap, Email, MatKhau, HoTen, VaiTro, TrangThai) VALUES (?, ?, ?, ?, 'admin', 'hoat_dong')");
        $insert->execute([$email, $email, $passwordHash, $name]);
    }
    echo '<h2>Đã thiết lập tài khoản quản trị.</h2><p>Email đăng nhập: <b>' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</b></p><p>Hãy xóa ngay file <b>setup_admin.php</b> khỏi src/public sau khi thấy thông báo này.</p><p><a href="login.php">Đến trang đăng nhập quản trị</a></p>';
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Không thể thiết lập tài khoản. Kiểm tra bảng TAI_KHOAN_QUAN_TRI trong database disan.';
}
