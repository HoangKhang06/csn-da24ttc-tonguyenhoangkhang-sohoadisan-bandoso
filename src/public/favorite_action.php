<?php
session_start();
require __DIR__ . '/../app/config.php';

$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
    || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

function respondFavoriteJson(int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    if ($isAjax) {
        respondFavoriteJson(401, [
            'success' => false,
            'message' => 'Vui lòng đăng nhập để sử dụng tính năng yêu thích.',
            'redirect' => 'login.php',
        ]);
    }
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    if ($isAjax) {
        respondFavoriteJson(400, [
            'success' => false,
            'message' => 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.',
        ]);
    }
    http_response_code(400);
    exit('Yêu cầu không hợp lệ.');
}

$id = (int)($_POST['id'] ?? 0);
$return = ($_POST['return'] ?? '') === 'favorites.php' ? 'favorites.php' : 'index.php';
$userId = (int)$_SESSION['user_id'];
$favorited = false;

try {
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

    if ($id > 0) {
        $check = $pdo->prepare("SELECT MaDiSan FROM DI_SAN_VAN_HOA WHERE MaDiSan=? AND TrangThaiCho='cong_bo'");
        $check->execute([$id]);
        if ($check->fetch()) {
            $exists = $pdo->prepare("SELECT 1 FROM YEU_THICH_DI_SAN WHERE MaNguoiDung=? AND MaDiSan=?");
            $exists->execute([$userId, $id]);
            if ($exists->fetchColumn()) {
                $del = $pdo->prepare("DELETE FROM YEU_THICH_DI_SAN WHERE MaNguoiDung=? AND MaDiSan=?");
                $del->execute([$userId, $id]);
                $favorited = false;
            } else {
                $add = $pdo->prepare("INSERT IGNORE INTO YEU_THICH_DI_SAN (MaNguoiDung,MaDiSan) VALUES (?,?)");
                $add->execute([$userId, $id]);
                $favorited = true;
            }
        } elseif ($isAjax) {
            respondFavoriteJson(404, [
                'success' => false,
                'message' => 'Không tìm thấy di sản hoặc hồ sơ chưa được công bố.',
            ]);
        }
    } elseif ($isAjax) {
        respondFavoriteJson(400, [
            'success' => false,
            'message' => 'Mã di sản không hợp lệ.',
        ]);
    }

    if ($isAjax) {
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM YEU_THICH_DI_SAN WHERE MaNguoiDung = ?");
        $cntStmt->execute([$userId]);
        $totalCount = (int)$cntStmt->fetchColumn();

        respondFavoriteJson(200, [
            'success' => true,
            'id' => $id,
            'favorited' => $favorited,
            'count' => $totalCount,
        ]);
    }
} catch (PDOException $e) {
    if ($isAjax) {
        respondFavoriteJson(500, [
            'success' => false,
            'message' => 'Không thể cập nhật danh sách yêu thích lúc này.',
        ]);
    }
}

header('Location: ' . $return);
exit;
