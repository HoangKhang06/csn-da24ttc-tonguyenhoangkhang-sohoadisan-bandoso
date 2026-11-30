<?php
// ==========================================
// 1. KẾT NỐI DATABASE & XÁC THỰC QUẢN TRỊ
// ==========================================
session_start();
require __DIR__ . '/../app/config.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$msg = '';
$err = '';

$uploadDir = __DIR__ . '/assets/images/';
$uploadUrl = 'assets/images/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

/**
 * Xử lý upload danh sách ảnh cho di sản $heritageId
 */
function handleHeritageImageUploads(PDO $pdo, int $heritageId, string $uploadDir, string $uploadUrl, array $files, array $descriptions = [], ?int $coverIndex = null): int {
    if (!isset($files['name']) || !is_array($files['name'])) {
        return 0;
    }

    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

    // Kiểm tra xem di sản đã có ảnh đại diện chưa
    $hasCoverStmt = $pdo->prepare("SELECT COUNT(*) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? AND LaAnhDaiDien = 1");
    $hasCoverStmt->execute([$heritageId]);
    $hasCover = (int)$hasCoverStmt->fetchColumn() > 0;

    $maxOrderStmt = $pdo->prepare("SELECT COALESCE(MAX(ThuTuHienThi), -1) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ?");
    $maxOrderStmt->execute([$heritageId]);
    $nextOrder = (int)$maxOrderStmt->fetchColumn() + 1;

    $added = 0;
    foreach ($files['tmp_name'] as $i => $tmpName) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }
        if (!is_uploaded_file($tmpName)) {
            continue;
        }
        if (($files['size'][$i] ?? 0) > 5 * 1024 * 1024) {
            continue;
        }

        $mime = mime_content_type($tmpName);
        if (!in_array($mime, $allowedTypes, true)) {
            continue;
        }

        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null
        };
        if (!$extension) {
            continue;
        }

        $fileName = 'disan_' . $heritageId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $target = $uploadDir . $fileName;

        if (move_uploaded_file($tmpName, $target)) {
            $desc = trim($descriptions[$i] ?? '');
            $isCover = 0;

            if ($coverIndex !== null && $coverIndex === (int)$i) {
                $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 0 WHERE MaDiSan = ?")->execute([$heritageId]);
                $isCover = 1;
                $hasCover = true;
            } elseif (!$hasCover && $added === 0) {
                // Tự động chọn ảnh đầu tiên làm ảnh đại diện nếu chưa có
                $isCover = 1;
                $hasCover = true;
            }

            $stmt = $pdo->prepare("
                INSERT INTO HINH_ANH_DI_SAN
                (MaDiSan, DuongDan, MoTaAnh, LaAnhDaiDien, ThuTuHienThi)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $heritageId,
                $uploadUrl . $fileName,
                $desc,
                $isCover,
                $nextOrder++
            ]);
            $added++;
        }
    }

    return $added;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // =====================================
        // 1. LƯU HỒ SƠ DI SẢN (THÔNG TIN + ẢNH + NGUỒN + TÀI LIỆU THAM KHẢO)
        // =====================================
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $type = (int)($_POST['type'] ?? 0);
            $commune = (int)($_POST['commune'] ?? 0);

            if ($name === '' || $type < 1) {
                throw new RuntimeException('Vui lòng nhập tên và chọn loại di sản.');
            }

            $data = [
                $commune ?: null,
                $type,
                trim($_POST['address'] ?? ''),
                trim($_POST['lat'] ?? '') ?: null,
                trim($_POST['lng'] ?? '') ?: null,
                trim($_POST['description'] ?? ''),
                trim($_POST['hours'] ?? ''),
                trim($_POST['status'] ?? 'nhap'),
                $name
            ];

            $isUpdate = ($id > 0);

            if ($isUpdate) {
                $oldSt = $pdo->prepare("SELECT TrangThaiCho FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
                $oldSt->execute([$id]);
                $prevStatus = $oldSt->fetchColumn();

                $sql = "
                    UPDATE DI_SAN_VAN_HOA
                    SET MaXaPhuong = ?,
                        MaLoai = ?,
                        DiaChi = ?,
                        ViDo = ?,
                        KinhDo = ?,
                        MoTa = ?,
                        ThoiGianMoCua = ?,
                        TrangThaiCho = ?,
                        TenDiSan = ?,
                        MaTaiKhoan = ?
                    WHERE MaDiSan = ?
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([...$data, $_SESSION['admin_id'], $id]);

                $newStatus = trim($_POST['status'] ?? 'nhap');
                if ($prevStatus !== false && $prevStatus !== $newStatus) {
                    $logSt = $pdo->prepare("INSERT INTO LICH_SU_KIEM_DUYET (MaDiSan, MaTaiKhoan, TrangThaiTruoc, TrangThaiSau) VALUES (?, ?, ?, ?)");
                    $logSt->execute([$id, $_SESSION['admin_id'], $prevStatus, $newStatus]);
                }
            } else {
                $sql = "
                    INSERT INTO DI_SAN_VAN_HOA
                    (MaXaPhuong, MaLoai, DiaChi, ViDo, KinhDo,
                     MoTa, ThoiGianMoCua, TrangThaiCho, TenDiSan, MaTaiKhoan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([...$data, $_SESSION['admin_id']]);
                $id = (int)$pdo->lastInsertId();

                $newStatus = trim($_POST['status'] ?? 'nhap');
                $logSt = $pdo->prepare("INSERT INTO LICH_SU_KIEM_DUYET (MaDiSan, MaTaiKhoan, TrangThaiTruoc, TrangThaiSau) VALUES (?, ?, NULL, ?)");
                $logSt->execute([$id, $_SESSION['admin_id'], $newStatus]);
            }

            // A. Xử lý ảnh hiện có khi sửa (cập nhật chú thích, chọn ảnh đại diện, xóa ảnh đánh dấu xóa)
            if ($isUpdate) {
                $deleteImageIds = array_map('intval', $_POST['delete_image_ids'] ?? []);
                $existingDescs = $_POST['existing_image_desc'] ?? [];
                $coverImageId = (int)($_POST['cover_image_id'] ?? 0);

                // Cập nhật chú thích từng ảnh
                foreach ($existingDescs as $imgId => $imgDesc) {
                    $imgId = (int)$imgId;
                    if ($imgId > 0 && !in_array($imgId, $deleteImageIds, true)) {
                        $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET MoTaAnh = ? WHERE MaHinhAnh = ? AND MaDiSan = ?")
                            ->execute([trim((string)$imgDesc), $imgId, $id]);
                    }
                }

                // Đặt ảnh đại diện nếu người dùng chọn
                if ($coverImageId > 0 && !in_array($coverImageId, $deleteImageIds, true)) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 0 WHERE MaDiSan = ?")->execute([$id]);
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$coverImageId, $id]);
                }

                // Xóa các ảnh được đánh dấu xóa
                foreach ($deleteImageIds as $delImgId) {
                    if ($delImgId <= 0) continue;
                    $imgRowSt = $pdo->prepare("SELECT DuongDan FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?");
                    $imgRowSt->execute([$delImgId, $id]);
                    $imgRow = $imgRowSt->fetch();
                    if ($imgRow) {
                        $pdo->prepare("DELETE FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$delImgId, $id]);
                        $filePath = __DIR__ . '/' . $imgRow['DuongDan'];
                        if (is_file($filePath)) {
                            @unlink($filePath);
                        }
                    }
                }
            }

            // B. Upload hình ảnh mới (nếu có chọn file)
            $addedImages = 0;
            if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
                $newImageDescs = $_POST['new_image_desc'] ?? [];
                $newCoverIdx = isset($_POST['new_cover_index']) && $_POST['new_cover_index'] !== ''
                    ? (int)$_POST['new_cover_index']
                    : null;
                $addedImages = handleHeritageImageUploads($pdo, $id, $uploadDir, $uploadUrl, $_FILES['images'], $newImageDescs, $newCoverIdx);
            }

            // Đảm bảo luôn có ít nhất 1 ảnh đại diện nếu di sản còn ảnh
            $checkCover = $pdo->prepare("SELECT COUNT(*) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? AND LaAnhDaiDien = 1");
            $checkCover->execute([$id]);
            if ((int)$checkCover->fetchColumn() === 0) {
                $firstImg = $pdo->prepare("SELECT MaHinhAnh FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? ORDER BY ThuTuHienThi ASC, MaHinhAnh ASC LIMIT 1");
                $firstImg->execute([$id]);
                $firstId = (int)$firstImg->fetchColumn();
                if ($firstId > 0) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ?")->execute([$firstId]);
                }
            }

            // C. Đồng bộ Nguồn tham khảo (NGUON_THAM_KHAO)
            $srcIds = $_POST['source_id'] ?? [];
            $srcNames = $_POST['source_name'] ?? [];
            $srcOrgs = $_POST['source_org'] ?? [];
            $srcUrls = $_POST['source_url'] ?? [];
            $srcNotes = $_POST['source_note'] ?? [];
            $keptSourceIds = [];

            $rowCountSrc = max(count($srcNames), count($srcIds));
            for ($i = 0; $i < $rowCountSrc; $i++) {
                $sId = (int)($srcIds[$i] ?? 0);
                $sName = trim((string)($srcNames[$i] ?? ''));
                $sOrg = trim((string)($srcOrgs[$i] ?? ''));
                $sUrl = trim((string)($srcUrls[$i] ?? ''));
                $sNote = trim((string)($srcNotes[$i] ?? ''));

                if ($sName === '' && $sOrg === '' && $sUrl === '' && $sNote === '') {
                    continue;
                }
                if ($sName === '') {
                    throw new RuntimeException('Vui lòng nhập Tên nguồn tham khảo cho các dòng nguồn đã điền.');
                }
                if ($sUrl !== '' && !filter_var($sUrl, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException("Đường dẫn nguồn tham khảo không hợp lệ: {$sUrl}");
                }

                if ($sId > 0) {
                    $updSrc = $pdo->prepare("
                        UPDATE NGUON_THAM_KHAO
                        SET TenNguon = ?, DonViCungCap = ?, DuongDanNguon = ?, GhiChu = ?
                        WHERE MaNguon = ? AND MaDiSan = ?
                    ");
                    $updSrc->execute([$sName, $sOrg ?: null, $sUrl ?: null, $sNote ?: null, $sId, $id]);
                    $keptSourceIds[] = $sId;
                } else {
                    $insSrc = $pdo->prepare("
                        INSERT INTO NGUON_THAM_KHAO (MaDiSan, TenNguon, DonViCungCap, DuongDanNguon, NgayTruyCap, GhiChu)
                        VALUES (?, ?, ?, ?, CURDATE(), ?)
                    ");
                    $insSrc->execute([$id, $sName, $sOrg ?: null, $sUrl ?: null, $sNote ?: null]);
                    $keptSourceIds[] = (int)$pdo->lastInsertId();
                }
            }

            if ($isUpdate) {
                if (!empty($keptSourceIds)) {
                    $placeholders = implode(',', array_fill(0, count($keptSourceIds), '?'));
                    $delSrc = $pdo->prepare("DELETE FROM NGUON_THAM_KHAO WHERE MaDiSan = ? AND MaNguon NOT IN ($placeholders)");
                    $delSrc->execute([$id, ...$keptSourceIds]);
                } else {
                    $pdo->prepare("DELETE FROM NGUON_THAM_KHAO WHERE MaDiSan = ?")->execute([$id]);
                }
            }

            // D. Đồng bộ Tài liệu tham khảo / Tư liệu liên quan (TU_LIEU_DI_SAN)
            $docIds = $_POST['doc_id'] ?? [];
            $docNames = $_POST['doc_name'] ?? [];
            $docTypes = $_POST['doc_type'] ?? [];
            $docUrls = $_POST['doc_url'] ?? [];
            $docDescs = $_POST['doc_desc'] ?? [];
            $keptDocIds = [];

            $rowCountDoc = max(count($docNames), count($docIds));
            $docOrder = 0;
            for ($i = 0; $i < $rowCountDoc; $i++) {
                $dId = (int)($docIds[$i] ?? 0);
                $dName = trim((string)($docNames[$i] ?? ''));
                $dType = trim((string)($docTypes[$i] ?? ''));
                $dUrl = trim((string)($docUrls[$i] ?? ''));
                $dDesc = trim((string)($docDescs[$i] ?? ''));

                if ($dName === '' && $dType === '' && $dUrl === '' && $dDesc === '') {
                    continue;
                }
                if ($dName === '') {
                    throw new RuntimeException('Vui lòng nhập Tên tài liệu tham khảo cho các dòng tài liệu đã điền.');
                }
                if ($dUrl !== '' && !filter_var($dUrl, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException("Đường dẫn tài liệu tham khảo không hợp lệ: {$dUrl}");
                }

                if ($dId > 0) {
                    $updDoc = $pdo->prepare("
                        UPDATE TU_LIEU_DI_SAN
                        SET TenTuLieu = ?, LoaiTuLieu = ?, DuongDan = ?, MoTa = ?, ThuTuHienThi = ?
                        WHERE MaTuLieu = ? AND MaDiSan = ?
                    ");
                    $updDoc->execute([$dName, $dType ?: null, $dUrl ?: null, $dDesc ?: null, $docOrder++, $dId, $id]);
                    $keptDocIds[] = $dId;
                } else {
                    $insDoc = $pdo->prepare("
                        INSERT INTO TU_LIEU_DI_SAN (MaDiSan, TenTuLieu, LoaiTuLieu, DuongDan, MoTa, ThuTuHienThi)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insDoc->execute([$id, $dName, $dType ?: null, $dUrl ?: null, $dDesc ?: null, $docOrder++]);
                    $keptDocIds[] = (int)$pdo->lastInsertId();
                }
            }

            if ($isUpdate) {
                if (!empty($keptDocIds)) {
                    $placeholders = implode(',', array_fill(0, count($keptDocIds), '?'));
                    $delDoc = $pdo->prepare("DELETE FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND MaTuLieu NOT IN ($placeholders)");
                    $delDoc->execute([$id, ...$keptDocIds]);
                } else {
                    $pdo->prepare("DELETE FROM TU_LIEU_DI_SAN WHERE MaDiSan = ?")->execute([$id]);
                }
            }

            $extraNote = $addedImages > 0 ? " (đã tải thêm {$addedImages} hình ảnh)" : '';
            $msg = ($isUpdate ? 'Đã cập nhật hồ sơ di sản' : 'Đã thêm hồ sơ di sản mới') . $extraNote . '.';

            // Giữ lại dữ liệu mới nhất nếu đang ở chế độ sửa
            if ($isUpdate) {
                header('Location: admin.php?edit=' . $id . '&saved=1');
                exit;
            }
        }

        // =====================================
        // 2. XÓA DI SẢN
        // =====================================
        elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);

            // Xóa file ảnh vật lý trên ổ đĩa trước khi xóa record
            $imgSt = $pdo->prepare("SELECT DuongDan FROM HINH_ANH_DI_SAN WHERE MaDiSan = ?");
            $imgSt->execute([$id]);
            foreach ($imgSt->fetchAll() as $im) {
                $fp = __DIR__ . '/' . $im['DuongDan'];
                if (is_file($fp) && str_starts_with(basename($fp), 'disan_')) {
                    @unlink($fp);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
            $stmt->execute([$id]);

            $msg = 'Đã xóa hồ sơ di sản.';
        }

        // =====================================
        // 3. THÊM LOẠI DI SẢN
        // =====================================
        elseif ($action === 'add_type') {
            $typeName = trim($_POST['type_name'] ?? '');
            $typeDescription = trim($_POST['type_description'] ?? '');

            if ($typeName === '') {
                throw new RuntimeException('Vui lòng nhập tên loại di sản.');
            }

            $stmt = $pdo->prepare("INSERT INTO LOAI_DI_SAN (TenLoai, MoTaLoai) VALUES (?, ?)");
            $stmt->execute([$typeName, $typeDescription]);

            $msg = 'Đã thêm loại di sản mới.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = $e->getMessage();
    }
}

if (isset($_GET['saved']) && $_GET['saved'] === '1' && $msg === '') {
    $msg = 'Đã lưu đầy đủ thông tin hồ sơ di sản, hình ảnh và nguồn/tài liệu tham khảo.';
}

// =====================================
// 4. LẤY DỮ LIỆU CHO FORM & DANH SÁCH
// =====================================
$edit = null;
$editImages = [];
$editSources = [];
$editDocs = [];

if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
    $stmt->execute([$editId]);
    $edit = $stmt->fetch();

    if ($edit) {
        $imgStmt = $pdo->prepare("SELECT * FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? ORDER BY LaAnhDaiDien DESC, ThuTuHienThi ASC, MaHinhAnh ASC");
        $imgStmt->execute([$editId]);
        $editImages = $imgStmt->fetchAll();

        $srcStmt = $pdo->prepare("SELECT * FROM NGUON_THAM_KHAO WHERE MaDiSan = ? ORDER BY MaNguon ASC");
        $srcStmt->execute([$editId]);
        $editSources = $srcStmt->fetchAll();

        $docStmt = $pdo->prepare("SELECT * FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? ORDER BY ThuTuHienThi ASC, MaTuLieu ASC");
        $docStmt->execute([$editId]);
        $editDocs = $docStmt->fetchAll();
    }
}

$types = $pdo->query("SELECT * FROM LOAI_DI_SAN ORDER BY TenLoai")->fetchAll();
$provinces = $pdo->query("SELECT * FROM TINH_THANH ORDER BY TenTinh")->fetchAll();
$communes = $pdo->query("SELECT * FROM XA_PHUONG ORDER BY TenXaPhuong")->fetchAll();

$editProvince = null;
if (!empty($edit['MaXaPhuong'])) {
    $stmt = $pdo->prepare("SELECT MaTinh FROM XA_PHUONG WHERE MaXaPhuong = ?");
    $stmt->execute([$edit['MaXaPhuong']]);
    $editProvince = $stmt->fetchColumn();
}

$keyword = trim($_GET['keyword'] ?? '');
$typeFilter = (int)($_GET['type_filter'] ?? 0);
$statusFilter = trim($_GET['status_filter'] ?? '');

$sql = "
    SELECT d.*, l.TenLoai, x.TenXaPhuong, t.TenTinh,
           (SELECT COUNT(*) FROM HINH_ANH_DI_SAN h WHERE h.MaDiSan = d.MaDiSan) AS SoAnh,
           (SELECT COUNT(*) FROM NGUON_THAM_KHAO n WHERE n.MaDiSan = d.MaDiSan) AS SoNguon,
           (SELECT COUNT(*) FROM TU_LIEU_DI_SAN tl WHERE tl.MaDiSan = d.MaDiSan) AS SoTaiLieu
    FROM DI_SAN_VAN_HOA d
    LEFT JOIN LOAI_DI_SAN l ON d.MaLoai = l.MaLoai
    LEFT JOIN XA_PHUONG x ON d.MaXaPhuong = x.MaXaPhuong
    LEFT JOIN TINH_THANH t ON x.MaTinh = t.MaTinh
    WHERE d.TenDiSan COLLATE utf8mb4_unicode_ci LIKE ? COLLATE utf8mb4_unicode_ci
      AND (? = 0 OR d.MaLoai = ?)
      AND (? = '' OR d.TrangThaiCho = ?)
    ORDER BY d.MaDiSan DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['%' . $keyword . '%', $typeFilter, $typeFilter, $statusFilter, $statusFilter]);
$rows = $stmt->fetchAll();



$count = count($rows);
$published = count(array_filter($rows, fn($r) => $r['TrangThaiCho'] === 'cong_bo'));
$unpublished = $count - $published;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản trị di sản</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=20261130admin4">
    <style>
        .form-section-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
        }
        .form-section-title {
            font-size: .95rem;
            font-weight: 700;
            color: #173c5c;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .existing-img-card {
            background: #fff;
            border: 1px solid #dce5ed;
            border-radius: 10px;
            padding: 10px;
            transition: opacity .2s, border-color .2s;
        }
        .existing-img-card.marked-delete {
            opacity: .48;
            border-color: #dc3545;
            background: #fff5f5;
        }
        .repeater-row {
            background: #fff;
            border: 1px solid #dce5ed;
            border-radius: 10px;
            padding: 12px;
        }
    </style>
</head>
<body class="admin-page">

    <header class="admin-topbar-wrap">
        <nav class="navbar navbar-dark admin-nav">
            <div class="container-fluid px-3 px-lg-4">
                <a class="navbar-brand d-flex align-items-center gap-2" href="admin.php">
                    <span class="admin-brand-badge">DS</span>
                    <span class="d-flex flex-column lh-sm">
                        <strong class="admin-brand-title">Di sản Vĩnh Long</strong>
                        <small class="admin-brand-sub">Hệ thống quản trị văn hóa số</small>
                    </span>
                </a>
                <div class="admin-nav-actions">
                    <span class="admin-user-pill">
                        <span class="admin-status-dot"></span>
                        <span><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></span>
                    </span>
                    <a class="btn admin-btn-ghost" href="admin_catalog.php">Quản lý danh mục</a>
                    <a class="btn admin-btn-ghost" href="admin_events.php">Quản lý sự kiện</a>
                    <a class="btn admin-btn-ghost" href="index.php">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        <span>Xem website</span>
                    </a>
                    <a class="btn admin-btn-logout" href="admin_logout.php">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Đăng xuất</span>
                    </a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container py-4">
        <div class="admin-page-heading">
            <div>
                <span class="admin-heading-kicker">KHÔNG GIAN QUẢN TRỊ</span>
                <h1 class="h3 mb-1">Quản lý hồ sơ di sản</h1>
                <p class="text-secondary mb-0">Theo dõi, tìm kiếm và cập nhật thông tin di sản tại một nơi.</p>
            </div>
            <a class="btn btn-primary admin-add-main" href="admin.php?add=1">＋ Thêm di sản mới</a>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-success"><?= e($msg) ?></div>
        <?php endif; ?>

        <?php if ($err): ?>
            <div class="alert alert-danger"><?= e($err) ?></div>
        <?php endif; ?>

        <!-- THỐNG KÊ HỒ SƠ -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    Tổng hồ sơ
                    <div class="h2"><?= $count ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    Đã công bố
                    <div class="h2"><?= $published ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    Bản nháp/ẩn
                    <div class="h2"><?= $unpublished ?></div>
                </div>
            </div>
        </div>

        <!-- BIỂU MẪU TÍCH HỢP: THÊM / SỬA DI SẢN + HÌNH ẢNH + NGUỒN & TÀI LIỆU THAM KHẢO -->
        <?php if ($edit || isset($_GET['add'])): ?>
        <section class="card mb-4 admin-edit-modal">
            <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                <span><?= $edit ? 'Sửa hồ sơ di sản #' . (int)$edit['MaDiSan'] : 'Thêm di sản mới' ?></span>
                <a class="btn btn-sm btn-light ms-auto" href="admin.php" aria-label="Đóng">Đóng ✕</a>
            </div>

            <div class="card-body">
                <form method="post" enctype="multipart/form-data" class="row g-3">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= e((string)($edit['MaDiSan'] ?? '')) ?>">

                    <!-- PHẦN 1: THÔNG TIN CƠ BẢN -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title">
                                <span>1. Thông tin chung &amp; tọa độ</span>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Tên di sản *</label>
                                    <input required name="name" class="form-control" value="<?= e($edit['TenDiSan'] ?? '') ?>">
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Loại hình *</label>
                                    <select required name="type" class="form-select">
                                        <option value="">Chọn loại</option>
                                        <?php foreach ($types as $t): ?>
                                            <option value="<?= $t['MaLoai'] ?>" <?= ($edit['MaLoai'] ?? '') == $t['MaLoai'] ? 'selected' : '' ?>>
                                                <?= e($t['TenLoai']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Trạng thái</label>
                                    <select name="status" class="form-select">
                                        <?php
                                        $statuses = [
                                            'nhap' => 'Bản nháp',
                                            'cong_bo' => 'Công bố',
                                            'an' => 'Ẩn'
                                        ];
                                        ?>
                                        <?php foreach ($statuses as $key => $value): ?>
                                            <option value="<?= $key ?>" <?= ($edit['TrangThaiCho'] ?? 'nhap') === $key ? 'selected' : '' ?>>
                                                <?= $value ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Tỉnh / thành</label>
                                    <select name="province" id="province" class="form-select">
                                        <option value="">Chọn tỉnh/thành</option>
                                        <?php foreach ($provinces as $province): ?>
                                            <option value="<?= $province['MaTinh'] ?>" <?= (string)$editProvince === (string)$province['MaTinh'] ? 'selected' : '' ?>>
                                                <?= e($province['TenTinh']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Xã / phường</label>
                                    <select name="commune" id="commune" class="form-select">
                                        <option value="">Chọn xã/phường</option>
                                        <?php foreach ($communes as $commune): ?>
                                            <option value="<?= $commune['MaXaPhuong'] ?>" data-province="<?= $commune['MaTinh'] ?>" <?= (string)($edit['MaXaPhuong'] ?? '') === (string)$commune['MaXaPhuong'] ? 'selected' : '' ?>>
                                                <?= e($commune['TenXaPhuong']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Địa chỉ cụ thể</label>
                                    <input name="address" class="form-control" value="<?= e($edit['DiaChi'] ?? '') ?>" placeholder="Ví dụ: Khu 1, đường Nguyễn Huệ...">
                                    <div class="form-text">Ghi khu phố/ấp, tên đường hoặc vị trí cụ thể. Xã/phường và tỉnh/thành được chọn riêng ở phía trên.</div>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Vĩ độ</label>
                                    <input name="lat" type="number" step="any" min="-90" max="90" class="form-control" value="<?= e((string)($edit['ViDo'] ?? '')) ?>">
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Kinh độ</label>
                                    <input name="lng" type="number" step="any" min="-180" max="180" class="form-control" value="<?= e((string)($edit['KinhDo'] ?? '')) ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Thời gian mở cửa</label>
                                    <input name="hours" class="form-control" placeholder="VD: 07:00 - 17:00 hằng ngày" value="<?= e($edit['ThoiGianMoCua'] ?? '') ?>">
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Mô tả chi tiết</label>
                                    <textarea name="description" rows="4" class="form-control"><?= e($edit['MoTa'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PHẦN 2: HÌNH ẢNH DI SẢN -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title">
                                <span>2. Hình ảnh di sản</span>
                                <small class="text-secondary fw-normal">Hỗ trợ JPG, PNG, WEBP (tối đa 5 MB/ảnh)</small>
                            </div>

                            <?php if (!empty($editImages)): ?>
                                <div class="mb-3">
                                    <div class="small fw-semibold text-secondary mb-2">Hình ảnh hiện có (chỉnh chú thích, chọn ảnh đại diện hoặc đánh dấu xóa rồi bấm Lưu):</div>
                                    <div class="row g-2">
                                        <?php foreach ($editImages as $img): ?>
                                            <div class="col-md-4">
                                                <div class="existing-img-card h-100" id="imgCard_<?= (int)$img['MaHinhAnh'] ?>">
                                                    <img src="<?= e($img['DuongDan']) ?>" alt="" class="img-fluid rounded mb-2" style="width:100%;height:140px;object-fit:cover">
                                                    <input type="text"
                                                           name="existing_image_desc[<?= (int)$img['MaHinhAnh'] ?>]"
                                                           class="form-control form-control-sm mb-2"
                                                           value="<?= e($img['MoTaAnh'] ?? '') ?>"
                                                           placeholder="Chú thích hình ảnh">
                                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 small">
                                                        <label class="form-check-label d-flex align-items-center gap-1" style="cursor:pointer">
                                                            <input type="radio"
                                                                   name="cover_image_id"
                                                                   value="<?= (int)$img['MaHinhAnh'] ?>"
                                                                   class="form-check-input mt-0"
                                                                   <?= !empty($img['LaAnhDaiDien']) ? 'checked' : '' ?>>
                                                            <span>Ảnh đại diện</span>
                                                        </label>
                                                        <label class="form-check-label text-danger d-flex align-items-center gap-1" style="cursor:pointer">
                                                            <input type="checkbox"
                                                                   name="delete_image_ids[]"
                                                                   value="<?= (int)$img['MaHinhAnh'] ?>"
                                                                   class="form-check-input mt-0 toggle-delete-img"
                                                                   data-card="imgCard_<?= (int)$img['MaHinhAnh'] ?>">
                                                            <span>Xóa ảnh</span>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div>
                                <label class="form-label"><?= !empty($editImages) ? 'Thêm hình ảnh mới (có thể chọn nhiều ảnh cùng lúc)' : 'Chọn hình ảnh tải lên (có thể chọn nhiều ảnh)' ?></label>
                                <input type="file" id="heritageImagesInput" name="images[]" class="form-control" accept=".jpg,.jpeg,.png,.webp" multiple>
                                <div id="newImagesPreview" class="row g-2 mt-2"></div>
                            </div>
                        </div>
                    </div>

                    <!-- PHẦN 3: NGUỒN THAM KHẢO -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title">
                                <span>3. Nguồn tham khảo</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="addSourceRowBtn">+ Thêm dòng nguồn</button>
                            </div>
                            <div id="sourcesContainer" class="vstack gap-2">
                                <?php
                                $sourceList = !empty($editSources) ? $editSources : [['MaNguon' => '', 'TenNguon' => '', 'DonViCungCap' => '', 'DuongDanNguon' => '', 'GhiChu' => '']];
                                foreach ($sourceList as $src):
                                ?>
                                <div class="repeater-row source-row">
                                    <input type="hidden" name="source_id[]" value="<?= e((string)($src['MaNguon'] ?? '')) ?>">
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-4">
                                            <input type="text" name="source_name[]" class="form-control form-control-sm" placeholder="Tên nguồn (VD: Cổng TTĐT Vĩnh Long, Wikipedia...)" value="<?= e($src['TenNguon'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <input type="text" name="source_org[]" class="form-control form-control-sm" placeholder="Đơn vị cung cấp / Tác giả" value="<?= e($src['DonViCungCap'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <input type="url" name="source_url[]" class="form-control form-control-sm" placeholder="Đường dẫn nguồn (https://...)" value="<?= e($src['DuongDanNguon'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-1 text-end">
                                            <button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button>
                                        </div>
                                        <div class="col-12">
                                            <input type="text" name="source_note[]" class="form-control form-control-sm" placeholder="Ghi chú nguồn / bản quyền sử dụng" value="<?= e($src['GhiChu'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- PHẦN 4: TÀI LIỆU THAM KHẢO / TƯ LIỆU LIÊN QUAN -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title">
                                <span>4. Tài liệu tham khảo / Tư liệu liên quan</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="addDocRowBtn">+ Thêm tài liệu</button>
                            </div>
                            <div id="docsContainer" class="vstack gap-2">
                                <?php
                                $docList = !empty($editDocs) ? $editDocs : [['MaTuLieu' => '', 'TenTuLieu' => '', 'LoaiTuLieu' => '', 'DuongDan' => '', 'MoTa' => '']];
                                foreach ($docList as $doc):
                                ?>
                                <div class="repeater-row doc-row">
                                    <input type="hidden" name="doc_id[]" value="<?= e((string)($doc['MaTuLieu'] ?? '')) ?>">
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-4">
                                            <input type="text" name="doc_name[]" class="form-control form-control-sm" placeholder="Tên tài liệu / Sách / Quyết định xếp hạng..." value="<?= e($doc['TenTuLieu'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <input type="text" name="doc_type[]" class="form-control form-control-sm" placeholder="Loại tài liệu (VD: Sách, Văn bản, Bài báo)" value="<?= e($doc['LoaiTuLieu'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <input type="url" name="doc_url[]" class="form-control form-control-sm" placeholder="Link tài liệu (https://...)" value="<?= e($doc['DuongDan'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-1 text-end">
                                            <button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button>
                                        </div>
                                        <div class="col-12">
                                            <input type="text" name="doc_desc[]" class="form-control form-control-sm" placeholder="Mô tả tóm tắt nội dung tài liệu tham khảo" value="<?= e($doc['MoTa'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- NÚT THAO TÁC -->
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-primary px-4">Lưu toàn bộ hồ sơ</button>
                        <a class="btn btn-outline-secondary" href="admin.php">Hủy / Đóng</a>
                    </div>
                </form>
            </div>
        </section>
        <?php endif; ?>

        <!-- DANH SÁCH HỒ SƠ -->
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <strong>Danh sách hồ sơ di sản</strong>
                <span class="text-secondary small">Danh sách và trạng thái hồ sơ</span>
            </div>

            <div class="p-3 pb-0">
                <form method="GET" class="row g-2 mb-3">
                    <div class="col-lg-5 admin-search-wrap">
                        <div class="admin-search-field">
                            <span class="admin-search-icon" aria-hidden="true">⌕</span>
                            <input type="search" name="keyword" class="form-control admin-search-input" autocomplete="off" placeholder="Nhập tên di sản để tìm..." value="<?= e($keyword) ?>" aria-label="Tìm tên di sản">
                            <button type="button" class="admin-search-clear" aria-label="Xóa nội dung tìm kiếm" title="Xóa nội dung">×</button>
                        </div>
                        
                    </div>
                    <div class="col-lg-3">
                        <select name="type_filter" class="form-select">
                            <option value="0">Tất cả loại hình</option>
                            <?php foreach ($types as $t): ?>
                                <option value="<?= (int)$t['MaLoai'] ?>" <?= $typeFilter === (int)$t['MaLoai'] ? 'selected' : '' ?>>
                                    <?= e($t['TenLoai']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <select name="status_filter" class="form-select">
                            <option value="">Tất cả trạng thái</option>
                            <option value="cong_bo" <?= $statusFilter === 'cong_bo' ? 'selected' : '' ?>>Công bố</option>
                            <option value="nhap" <?= $statusFilter === 'nhap' ? 'selected' : '' ?>>Bản nháp</option>
                            <option value="an" <?= $statusFilter === 'an' ? 'selected' : '' ?>>Ẩn</option>
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Lọc</button>
                        <a href="admin.php" class="btn btn-light">Xóa</a>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>STT</th>
                            <th>Tên di sản</th>
                            <th>Loại</th>
                            <th>Dữ liệu đính kèm</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $rowIndex => $r): ?>
                            <tr data-heritage-row data-heritage-name="<?= e($r['TenDiSan']) ?>">
                                <td><?= $rowIndex + 1 ?></td>
                                <td><?= e($r['TenDiSan']) ?></td>
                                <td><?= e($r['TenLoai']) ?></td>
                                <td class="small text-secondary">
                                    <?= (int)$r['SoAnh'] ?> ảnh · <?= (int)$r['SoNguon'] ?> nguồn · <?= (int)$r['SoTaiLieu'] ?> tài liệu
                                </td>
                                <td>
                                    <?php
                                    $stLabel = match ($r['TrangThaiCho']) {
                                        'cong_bo' => '<span class="badge bg-success">Công bố</span>',
                                        'an' => '<span class="badge bg-secondary">Ẩn</span>',
                                        default => '<span class="badge bg-warning text-dark">Bản nháp</span>'
                                    };
                                    echo $stLabel;
                                    ?>
                                </td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $r['MaDiSan'] ?>">Sửa</a>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Xóa hồ sơ này?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $r['MaDiSan'] ?>">
                                        <button class="btn btn-sm btn-outline-danger">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <tr id="adminNoResults" hidden>
                            <td colspan="6" class="text-center py-4">Không tìm thấy di sản phù hợp.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
    // Lọc trực tiếp bảng danh sách khi gõ, không hiển thị danh sách gợi ý.
    (() => {
        const input = document.querySelector('input[name="keyword"]');
        const tableBody = document.querySelector('.table-responsive tbody');
        const clearButton = document.querySelector('.admin-search-clear');
        if (!input || !tableBody) return;

        const normalize = value => String(value || '').toLocaleLowerCase('vi')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/\s+/g, ' ')
            .trim();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-heritage-row]'));
        const rowEntries = rows.map((row, index) => ({ row, index, name: normalize(row.dataset.heritageName || '') }));
        const emptyRow = document.getElementById('adminNoResults');

        function filterRows() {
            const query = normalize(input.value);
            const terms = query.split(' ').filter(Boolean);
            const matchedEntries = rowEntries.filter(entry =>
                terms.length === 0 || terms.every(term => entry.name.includes(term))
            );
            const visibleCount = matchedEntries.length;

            matchedEntries.sort((a, b) => {
                if (!query) return a.index - b.index;
                const score = name => name === query ? 0 : name.startsWith(query) ? 1 : name.includes(query) ? 2 : 3;
                return score(a.name) - score(b.name)
                    || a.name.localeCompare(b.name, 'vi');
            });

            rows.forEach(row => { row.hidden = true; });
            matchedEntries.forEach(entry => {
                entry.row.hidden = false;
                tableBody.insertBefore(entry.row, emptyRow);
            });

            if (emptyRow) {
                emptyRow.hidden = visibleCount > 0;
                emptyRow.querySelector('td').textContent = query ? 'Không tìm thấy di sản phù hợp.' : 'Chưa có hồ sơ di sản.';
            }
        }

        input.addEventListener('input', filterRows);
        filterRows();

        clearButton?.addEventListener('click', () => {
            input.value = '';
            filterRows();
            input.focus();
        });
    })();

    // Lọc xã/phường theo tỉnh/thành
    const provinceSelect = document.getElementById('province');
    const communeSelect = document.getElementById('commune');
    if (provinceSelect && communeSelect) {
        function filterCommunes() {
            const provinceId = provinceSelect.value;
            const hasProvince = provinceId !== '';
            const options = communeSelect.querySelectorAll('option');
            options.forEach(option => {
                if (option.value === '') {
                    option.hidden = false;
                    option.textContent = hasProvince ? 'Chọn xã/phường' : 'Chọn tỉnh/thành trước';
                    return;
                }
                option.hidden = !hasProvince || option.dataset.province !== provinceId;
            });
            communeSelect.disabled = !hasProvince;
            const selected = communeSelect.selectedOptions[0];
            if (!hasProvince || (selected && selected.hidden)) {
                communeSelect.value = '';
            }
        }
        provinceSelect.addEventListener('change', filterCommunes);
        filterCommunes();
    }

    // Đánh dấu card ảnh sắp xóa
    document.querySelectorAll('.toggle-delete-img').forEach(cb => {
        cb.addEventListener('change', () => {
            const card = document.getElementById(cb.dataset.card);
            if (card) card.classList.toggle('marked-delete', cb.checked);
        });
    });

    // Xem trước các ảnh mới chọn + nhập chú thích từng ảnh
    const imgInput = document.getElementById('heritageImagesInput');
    const previewBox = document.getElementById('newImagesPreview');
    if (imgInput && previewBox) {
        imgInput.addEventListener('change', () => {
            previewBox.innerHTML = '';
            const hasExistingCover = !!document.querySelector('input[name="cover_image_id"]:checked');
            [...imgInput.files].forEach((file, idx) => {
                const col = document.createElement('div');
                col.className = 'col-md-4';
                const url = URL.createObjectURL(file);
                col.innerHTML = `
                    <div class="existing-img-card h-100">
                        <img src="${url}" alt="" class="img-fluid rounded mb-2" style="width:100%;height:130px;object-fit:cover">
                        <input type="text" name="new_image_desc[${idx}]" class="form-control form-control-sm mb-2" placeholder="Chú thích cho ảnh này">
                        <label class="form-check-label small d-flex align-items-center gap-1" style="cursor:pointer">
                            <input type="radio" name="new_cover_index" value="${idx}" class="form-check-input mt-0" ${!hasExistingCover && idx === 0 ? 'checked' : ''}>
                            <span>Đặt làm ảnh đại diện</span>
                        </label>
                    </div>
                `;
                previewBox.appendChild(col);
            });
        });
    }

    // Thêm / xóa dòng Nguồn tham khảo
    const sourcesContainer = document.getElementById('sourcesContainer');
    document.getElementById('addSourceRowBtn')?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'repeater-row source-row';
        row.innerHTML = `
            <input type="hidden" name="source_id[]" value="">
            <div class="row g-2 align-items-center">
                <div class="col-md-4"><input type="text" name="source_name[]" class="form-control form-control-sm" placeholder="Tên nguồn (VD: Cổng TTĐT Vĩnh Long, Wikipedia...)"></div>
                <div class="col-md-3"><input type="text" name="source_org[]" class="form-control form-control-sm" placeholder="Đơn vị cung cấp / Tác giả"></div>
                <div class="col-md-4"><input type="url" name="source_url[]" class="form-control form-control-sm" placeholder="Đường dẫn nguồn (https://...)"></div>
                <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button></div>
                <div class="col-12"><input type="text" name="source_note[]" class="form-control form-control-sm" placeholder="Ghi chú nguồn / bản quyền sử dụng"></div>
            </div>
        `;
        sourcesContainer.appendChild(row);
    });

    // Thêm / xóa dòng Tài liệu tham khảo
    const docsContainer = document.getElementById('docsContainer');
    document.getElementById('addDocRowBtn')?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'repeater-row doc-row';
        row.innerHTML = `
            <input type="hidden" name="doc_id[]" value="">
            <div class="row g-2 align-items-center">
                <div class="col-md-4"><input type="text" name="doc_name[]" class="form-control form-control-sm" placeholder="Tên tài liệu / Sách / Quyết định xếp hạng..."></div>
                <div class="col-md-3"><input type="text" name="doc_type[]" class="form-control form-control-sm" placeholder="Loại tài liệu (VD: Sách, Văn bản, Bài báo)"></div>
                <div class="col-md-4"><input type="url" name="doc_url[]" class="form-control form-control-sm" placeholder="Link tài liệu (https://...)"></div>
                <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button></div>
                <div class="col-12"><input type="text" name="doc_desc[]" class="form-control form-control-sm" placeholder="Mô tả tóm tắt nội dung tài liệu tham khảo"></div>
            </div>
        `;
        docsContainer.appendChild(row);
    });

    // Xóa dòng repeater (nếu chỉ còn 1 dòng thì xóa trắng input)
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-repeater-row');
        if (!btn) return;
        const row = btn.closest('.repeater-row');
        const parent = row?.parentElement;
        if (!row || !parent) return;
        if (parent.children.length > 1) {
            row.remove();
        } else {
            row.querySelectorAll('input').forEach(inp => inp.value = '');
        }
    });
    </script>
</body>
</html>
