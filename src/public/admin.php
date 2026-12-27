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

function adminFilterQuery(array $extra = []): string {
    $params = [];
    $kw = trim((string)($_REQUEST['keyword'] ?? ''));
    $tf = (int)($_REQUEST['type_filter'] ?? 0);
    $sf = trim((string)($_REQUEST['status_filter'] ?? ''));
    if ($kw !== '') $params['keyword'] = $kw;
    if ($tf > 0) $params['type_filter'] = $tf;
    if ($sf !== '') $params['status_filter'] = $sf;
    foreach ($extra as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return $params ? ('?' . http_build_query($params)) : '';
}

$msg = '';
$err = '';

$uploadDir = __DIR__ . '/assets/images/';
$uploadUrl = 'assets/images/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

$videoUploadDir = __DIR__ . '/assets/videos/';
$videoUploadUrl = 'assets/videos/';

if (!is_dir($videoUploadDir)) {
    mkdir($videoUploadDir, 0775, true);
}

/**
 * Xử lý upload danh sách ảnh cho di sản $heritageId
 */
function handleHeritageImageUploads(PDO $pdo, int $heritageId, string $uploadDir, string $uploadUrl, array $files, array $descriptions = [], ?int $coverIndex = null): int {
    if (!isset($files['name']) || !is_array($files['name'])) {
        return 0;
    }

    $allowedTypes = [
        'image/jpeg',
        'image/jpg',
        'image/pjpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/avif',
        'image/bmp',
        'image/x-ms-bmp',
    ];

    $hasCoverStmt = $pdo->prepare("SELECT COUNT(*) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? AND LaAnhDaiDien = 1");
    $hasCoverStmt->execute([$heritageId]);
    $hasCover = (int)$hasCoverStmt->fetchColumn() > 0;

    $maxOrderStmt = $pdo->prepare("SELECT COALESCE(MAX(ThuTuHienThi), -1) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ?");
    $maxOrderStmt->execute([$heritageId]);
    $nextOrder = (int)$maxOrderStmt->fetchColumn() + 1;

    $added = 0;
    foreach ($files['tmp_name'] as $i => $tmpName) {
        $errCode = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($errCode === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($errCode !== UPLOAD_ERR_OK) {
            $errMsg = match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ảnh vượt quá dung lượng tối đa máy chủ cho phép.',
                UPLOAD_ERR_PARTIAL => 'Ảnh tải lên bị gián đoạn, vui lòng thử lại.',
                UPLOAD_ERR_NO_TMP_DIR => 'Máy chủ thiếu thư mục tạm để nhận ảnh.',
                UPLOAD_ERR_CANT_WRITE => 'Máy chủ không có quyền ghi file tạm.',
                default => 'Lỗi tải ảnh lên (mã lỗi: ' . $errCode . ').',
            };
            throw new RuntimeException($errMsg);
        }
        if (!is_uploaded_file($tmpName)) {
            continue;
        }
        if (($files['size'][$i] ?? 0) > 15 * 1024 * 1024) {
            throw new RuntimeException('Ảnh "' . ($files['name'][$i] ?? '') . '" vượt quá 15 MB.');
        }

        $mime = function_exists('mime_content_type') ? mime_content_type($tmpName) : ($files['type'][$i] ?? '');
        if (!in_array($mime, $allowedTypes, true)) {
            throw new RuntimeException('Định dạng ảnh "' . ($files['name'][$i] ?? '') . '" (' . $mime . ') chưa được hỗ trợ. Hãy chọn JPG, PNG, WEBP, GIF hoặc AVIF.');
        }

        $extension = match ($mime) {
            'image/jpeg', 'image/jpg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/avif' => 'avif',
            'image/bmp', 'image/x-ms-bmp' => 'bmp',
            default => null
        };
        if (!$extension) {
            continue;
        }

        $fileName = 'disan_' . $heritageId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $target = $uploadDir . $fileName;

        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }
        if (!is_writable($uploadDir)) {
            @chmod($uploadDir, 0777);
        }
        if (!move_uploaded_file($tmpName, $target)) {
            throw new RuntimeException('Không thể lưu ảnh vào thư mục ' . $uploadUrl . ' (kiểm tra quyền ghi thư mục assets/images).');
        }

        $desc = trim($descriptions[$i] ?? '');
        $isCover = 0;

        if ($coverIndex !== null && $coverIndex === (int)$i) {
            $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 0 WHERE MaDiSan = ?")->execute([$heritageId]);
            $isCover = 1;
            $hasCover = true;
        } elseif (!$hasCover && $added === 0) {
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

    return $added;
}

/**
 * Upload video tư liệu cho một di sản và lưu metadata vào TU_LIEU_DI_SAN.
 */
function handleHeritageVideoUploads(
    PDO $pdo,
    int $heritageId,
    string $videoDir,
    string $videoUrl,
    array $files,
    array $titles = [],
    array $descriptions = []
): array {
    if (empty($files['name']) || !is_array($files['name'])) {
        return [];
    }

    $allowedExtensions = ['mp4', 'webm', 'ogg', 'mov', 'mkv'];

    if (!is_dir($videoDir)) {
        @mkdir($videoDir, 0777, true);
    }
    if (!is_writable($videoDir)) {
        @chmod($videoDir, 0777);
    }
    if (!is_dir($videoDir) || !is_writable($videoDir)) {
        throw new RuntimeException('Thư mục assets/videos chưa có quyền ghi (hãy cấp chmod 777).');
    }

    $orderStmt = $pdo->prepare(
        "SELECT COALESCE(MAX(ThuTuHienThi), -1) + 1 FROM TU_LIEU_DI_SAN WHERE MaDiSan = ?"
    );
    $orderStmt->execute([$heritageId]);
    $nextOrder = (int)$orderStmt->fetchColumn();

    $uploaded = [];

    foreach ($files['tmp_name'] as $i => $tmpName) {
        $errorCode = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $originalName = basename((string)($files['name'][$i] ?? 'video.mp4'));
        if ($errorCode !== UPLOAD_ERR_OK) {
            $message = match ($errorCode) {
                UPLOAD_ERR_INI_SIZE => 'Video vượt quá upload_max_filesize trong php.ini.',
                UPLOAD_ERR_FORM_SIZE => 'Video vượt quá giới hạn form.',
                UPLOAD_ERR_PARTIAL => 'Video tải lên bị gián đoạn.',
                UPLOAD_ERR_NO_TMP_DIR => 'Máy chủ thiếu thư mục tạm.',
                UPLOAD_ERR_CANT_WRITE => 'Máy chủ không thể ghi tệp video.',
                default => 'Lỗi tải video (mã ' . $errorCode . ').',
            };
            throw new RuntimeException($originalName . ': ' . $message);
        }

        if (!is_uploaded_file($tmpName)) {
            throw new RuntimeException($originalName . ': Tệp tải lên không hợp lệ.');
        }

        $size = (int)($files['size'][$i] ?? 0);
        if ($size <= 0 || $size > 200 * 1024 * 1024) {
            throw new RuntimeException($originalName . ': Video phải nhỏ hơn 200 MB.');
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException($originalName . ': Chỉ hỗ trợ video MP4, WEBM, OGG, MOV, MKV.');
        }

        $title = trim((string)($titles[$i] ?? ''));
        if ($title === '') {
            $title = pathinfo($originalName, PATHINFO_FILENAME);
        }
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 200) : substr($title, 0, 200);
        $description = trim((string)($descriptions[$i] ?? ''));

        $fileName = 'disan_' . $heritageId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $targetPath = rtrim($videoDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;

        if (!move_uploaded_file($tmpName, $targetPath)) {
            throw new RuntimeException($originalName . ': Không thể lưu video vào ' . $videoUrl);
        }

        $relativePath = rtrim($videoUrl, '/') . '/' . $fileName;

        try {
            $insert = $pdo->prepare("
                INSERT INTO TU_LIEU_DI_SAN
                    (MaDiSan, TenTuLieu, LoaiTuLieu, DuongDan, MoTa, ThuTuHienThi)
                VALUES (?, ?, 'Video', ?, ?, ?)
            ");
            $insert->execute([
                $heritageId,
                $title,
                $relativePath,
                $description !== '' ? $description : null,
                $nextOrder
            ]);

            $uploaded[] = [
                'MaTuLieu' => (int)$pdo->lastInsertId(),
                'TenTuLieu' => $title,
                'LoaiTuLieu' => 'Video',
                'DuongDan' => $relativePath,
                'MoTa' => $description,
                'ThuTuHienThi' => $nextOrder
            ];
            $nextOrder++;
        } catch (Throwable $e) {
            if (is_file($targetPath)) {
                @unlink($targetPath);
            }
            throw $e;
        }
    }

    return $uploaded;
}

function format_coord($val): string {
    if ($val === null || $val === '') {
        return '';
    }
    return rtrim(rtrim((string)$val, '0'), '.');
}

// =====================================
// BẮT LỖI KHI FILE UPLOAD VƯỢT QUÁ post_max_size CỦA PHP
// =====================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    empty($_POST) &&
    empty($_FILES) &&
    (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
) {
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(413);
    echo json_encode([
        'ok' => false,
        'message' => 'File quá nặng so với post_max_size của PHP. Hãy tăng upload_max_filesize và post_max_size trong php.ini.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =====================================
// AJAX: QUẢN LÝ ẢNH & VIDEO TỨC THÌ
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_image_action'] ?? '') !== '') {
    ini_set('display_errors', '0');
    ob_start();
    header('Content-Type: application/json; charset=utf-8');
    $ajaxAct = $_POST['ajax_image_action'];
    $heritageId = (int)($_POST['heritage_id'] ?? 0);

    try {
        if ($heritageId <= 0) {
            throw new RuntimeException('Vui lòng lưu thông tin cơ bản của di sản mới trước khi tải ảnh/video tức thì.');
        }

        $chkSt = $pdo->prepare("SELECT COUNT(*) FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
        $chkSt->execute([$heritageId]);
        if ((int)$chkSt->fetchColumn() === 0) {
            throw new RuntimeException('Không tìm thấy hồ sơ di sản #' . $heritageId . '.');
        }

        $message = '';

        if ($ajaxAct === 'upload') {
            $newImageDescs = $_POST['new_image_desc'] ?? [];
            $newCoverIdx = isset($_POST['new_cover_index']) && $_POST['new_cover_index'] !== ''
                ? (int)$_POST['new_cover_index']
                : null;

            $addedImages = 0;
            if (!empty($_FILES['images']) && is_array($_FILES['images']['name'] ?? null)) {
                $addedImages = handleHeritageImageUploads(
                    $pdo,
                    $heritageId,
                    $uploadDir,
                    $uploadUrl,
                    $_FILES['images'],
                    $newImageDescs,
                    $newCoverIdx
                );
            }

            $uploadedVideos = handleHeritageVideoUploads(
                $pdo,
                $heritageId,
                $videoUploadDir,
                $videoUploadUrl,
                $_FILES['videos'] ?? [],
                $_POST['new_video_title'] ?? [],
                $_POST['new_video_desc'] ?? []
            );

            if ($addedImages <= 0 && count($uploadedVideos) === 0) {
                throw new RuntimeException('Vui lòng chọn ít nhất một ảnh hoặc video hợp lệ.');
            }

            $message = "Đã tải lên {$addedImages} ảnh và " . count($uploadedVideos) . " video thành công.";
        } elseif ($ajaxAct === 'update_existing') {
            $deleteImageIds = array_map('intval', $_POST['delete_image_ids'] ?? []);
            $existingDescs = $_POST['existing_image_desc'] ?? [];
            $coverImageId = (int)($_POST['cover_image_id'] ?? 0);

            foreach ($existingDescs as $imgId => $imgDesc) {
                $imgId = (int)$imgId;
                if ($imgId > 0 && !in_array($imgId, $deleteImageIds, true)) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET MoTaAnh = ? WHERE MaHinhAnh = ? AND MaDiSan = ?")
                        ->execute([trim((string)$imgDesc), $imgId, $heritageId]);
                }
            }

            if ($coverImageId > 0 && !in_array($coverImageId, $deleteImageIds, true)) {
                $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 0 WHERE MaDiSan = ?")->execute([$heritageId]);
                $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$coverImageId, $heritageId]);
            }

            $deletedCount = 0;
            foreach ($deleteImageIds as $delImgId) {
                if ($delImgId <= 0) continue;
                $imgRowSt = $pdo->prepare("SELECT DuongDan FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?");
                $imgRowSt->execute([$delImgId, $heritageId]);
                $imgRow = $imgRowSt->fetch();
                if ($imgRow) {
                    $pdo->prepare("DELETE FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$delImgId, $heritageId]);
                    $filePath = __DIR__ . '/' . $imgRow['DuongDan'];
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                    $deletedCount++;
                }
            }

            $checkCover = $pdo->prepare("SELECT COUNT(*) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? AND LaAnhDaiDien = 1");
            $checkCover->execute([$heritageId]);
            if ((int)$checkCover->fetchColumn() === 0) {
                $firstImg = $pdo->prepare("SELECT MaHinhAnh FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? ORDER BY ThuTuHienThi ASC, MaHinhAnh ASC LIMIT 1");
                $firstImg->execute([$heritageId]);
                $firstId = (int)$firstImg->fetchColumn();
                if ($firstId > 0) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ?")->execute([$firstId]);
                }
            }

            $message = $deletedCount > 0
                ? "Đã xóa {$deletedCount} ảnh và cập nhật danh sách ảnh thành công."
                : "Đã cập nhật chú thích và ảnh đại diện thành công.";
        } elseif ($ajaxAct === 'delete_video') {
            $delVideoId = (int)($_POST['video_id'] ?? 0);
            if ($delVideoId <= 0) {
                throw new RuntimeException('Mã video không hợp lệ.');
            }

            $videoRowSt = $pdo->prepare("SELECT DuongDan FROM TU_LIEU_DI_SAN WHERE MaTuLieu = ? AND MaDiSan = ? AND LOWER(LoaiTuLieu) = 'video'");
            $videoRowSt->execute([$delVideoId, $heritageId]);
            $videoRow = $videoRowSt->fetch(PDO::FETCH_ASSOC);
            if (!$videoRow) {
                throw new RuntimeException('Không tìm thấy video cần xóa.');
            }

            $pdo->prepare("DELETE FROM TU_LIEU_DI_SAN WHERE MaTuLieu = ? AND MaDiSan = ? AND LOWER(LoaiTuLieu) = 'video'")
                ->execute([$delVideoId, $heritageId]);

            // Chỉ xóa tệp vật lý do hệ thống tải lên trong assets/videos; không đụng tới URL bên ngoài.
            $videoPath = (string)($videoRow['DuongDan'] ?? '');
            if (preg_match('#^assets/videos/disan_\d+_[a-f0-9]{16}\.(?:mp4|webm|ogg|mov|mkv)$#i', $videoPath)) {
                $fullVideoPath = __DIR__ . '/' . $videoPath;
                if (is_file($fullVideoPath)) {
                    @unlink($fullVideoPath);
                }
            }

            $message = 'Đã xóa video thành công.';
        } elseif ($ajaxAct === 'delete_single') {
            $delImgId = (int)($_POST['image_id'] ?? 0);
            if ($delImgId <= 0) {
                throw new RuntimeException('Mã hình ảnh không hợp lệ.');
            }
            $imgRowSt = $pdo->prepare("SELECT DuongDan FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?");
            $imgRowSt->execute([$delImgId, $heritageId]);
            $imgRow = $imgRowSt->fetch();
            if ($imgRow) {
                $pdo->prepare("DELETE FROM HINH_ANH_DI_SAN WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$delImgId, $heritageId]);
                $filePath = __DIR__ . '/' . $imgRow['DuongDan'];
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }
            $checkCover = $pdo->prepare("SELECT COUNT(*) FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? AND LaAnhDaiDien = 1");
            $checkCover->execute([$heritageId]);
            if ((int)$checkCover->fetchColumn() === 0) {
                $firstImg = $pdo->prepare("SELECT MaHinhAnh FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? ORDER BY ThuTuHienThi ASC, MaHinhAnh ASC LIMIT 1");
                $firstImg->execute([$heritageId]);
                $firstId = (int)$firstImg->fetchColumn();
                if ($firstId > 0) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ?")->execute([$firstId]);
                }
            }
            $message = 'Đã xóa hình ảnh thành công.';
        } else {
            throw new RuntimeException('Thao tác ảnh không hợp lệ.');
        }

        $imgStmt = $pdo->prepare("SELECT MaHinhAnh, DuongDan, MoTaAnh, LaAnhDaiDien FROM HINH_ANH_DI_SAN WHERE MaDiSan = ? ORDER BY LaAnhDaiDien DESC, ThuTuHienThi ASC, MaHinhAnh ASC");
        $imgStmt->execute([$heritageId]);
        $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

        ob_clean();
        echo json_encode([
            'ok' => true,
            'message' => $message,
            'images' => $images,
            'videos' => $uploadedVideos ?? [],
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(400);
        ob_clean();
        echo json_encode([
            'ok' => false,
            'message' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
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
                (($latRaw = trim($_POST['lat'] ?? '')) !== '' ? rtrim(rtrim($latRaw, '0'), '.') : null),
                (($lngRaw = trim($_POST['lng'] ?? '')) !== '' ? rtrim(rtrim($lngRaw, '0'), '.') : null),
                trim($_POST['description'] ?? ''),
                trim($_POST['hours'] ?? ''),
                trim($_POST['conservation'] ?? ''),
                (($_POST['status'] ?? 'an') === 'cong_bo' ? 'cong_bo' : 'an'),
                $name
            ];

            $isUpdate = ($id > 0);

            if ($isUpdate) {
                $oldSt = $pdo->prepare("SELECT TrangThaiCho FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
                $oldSt->execute([$id]);
                $rawPrevStatus = $oldSt->fetchColumn();
                $prevStatus = ($rawPrevStatus === false) ? false : ($rawPrevStatus === 'cong_bo' ? 'cong_bo' : 'an');

                $sql = "
                    UPDATE DI_SAN_VAN_HOA
                    SET MaXaPhuong = ?,
                        MaLoai = ?,
                        DiaChi = ?,
                        ViDo = ?,
                        KinhDo = ?,
                        MoTa = ?,
                        ThoiGianMoCua = ?,
                        TinhTrangBaoTon = ?,
                        TrangThaiCho = ?,
                        TenDiSan = ?,
                        MaTaiKhoan = ?
                    WHERE MaDiSan = ?
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([...$data, $_SESSION['admin_id'], $id]);

                $newStatus = (($_POST['status'] ?? 'an') === 'cong_bo' ? 'cong_bo' : 'an');
                if ($prevStatus !== false && $prevStatus !== $newStatus) {
                    $logSt = $pdo->prepare("INSERT INTO LICH_SU_KIEM_DUYET (MaDiSan, MaTaiKhoan, TrangThaiTruoc, TrangThaiSau) VALUES (?, ?, ?, ?)");
                    $logSt->execute([$id, $_SESSION['admin_id'], $prevStatus, $newStatus]);
                }
            } else {
                $sql = "
                    INSERT INTO DI_SAN_VAN_HOA
                    (MaXaPhuong, MaLoai, DiaChi, ViDo, KinhDo,
                     MoTa, ThoiGianMoCua, TinhTrangBaoTon, TrangThaiCho, TenDiSan, MaTaiKhoan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([...$data, $_SESSION['admin_id']]);
                $id = (int)$pdo->lastInsertId();

                $newStatus = (($_POST['status'] ?? 'an') === 'cong_bo' ? 'cong_bo' : 'an');
                $logSt = $pdo->prepare("INSERT INTO LICH_SU_KIEM_DUYET (MaDiSan, MaTaiKhoan, TrangThaiTruoc, TrangThaiSau) VALUES (?, ?, NULL, ?)");
                $logSt->execute([$id, $_SESSION['admin_id'], $newStatus]);
            }

            if ($isUpdate) {
                $deleteImageIds = array_map('intval', $_POST['delete_image_ids'] ?? []);
                $existingDescs = $_POST['existing_image_desc'] ?? [];
                $coverImageId = (int)($_POST['cover_image_id'] ?? 0);

                foreach ($existingDescs as $imgId => $imgDesc) {
                    $imgId = (int)$imgId;
                    if ($imgId > 0 && !in_array($imgId, $deleteImageIds, true)) {
                        $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET MoTaAnh = ? WHERE MaHinhAnh = ? AND MaDiSan = ?")
                            ->execute([trim((string)$imgDesc), $imgId, $id]);
                    }
                }

                if ($coverImageId > 0 && !in_array($coverImageId, $deleteImageIds, true)) {
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 0 WHERE MaDiSan = ?")->execute([$id]);
                    $pdo->prepare("UPDATE HINH_ANH_DI_SAN SET LaAnhDaiDien = 1 WHERE MaHinhAnh = ? AND MaDiSan = ?")->execute([$coverImageId, $id]);
                }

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

            $addedImages = 0;
            if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
                $newImageDescs = $_POST['new_image_desc'] ?? [];
                $newCoverIdx = isset($_POST['new_cover_index']) && $_POST['new_cover_index'] !== ''
                    ? (int)$_POST['new_cover_index']
                    : null;
                $addedImages = handleHeritageImageUploads($pdo, $id, $uploadDir, $uploadUrl, $_FILES['images'], $newImageDescs, $newCoverIdx);
            }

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
                $isLocalUploadedVideo = (
                    strtolower($dType) === 'video' &&
                    preg_match(
                        '#^assets/videos/disan_\d+_[a-f0-9]{16}\.(?:mp4|webm|ogg|mov|mkv)$#i',
                        $dUrl
                    ) === 1
                );

                if ($dUrl !== '' && !filter_var($dUrl, FILTER_VALIDATE_URL) && !$isLocalUploadedVideo) {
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
                    $removedDocs = $pdo->prepare(
                        "SELECT DuongDan FROM TU_LIEU_DI_SAN
                         WHERE MaDiSan = ? AND (LoaiTuLieu IS NULL OR LOWER(LoaiTuLieu) <> 'video') AND MaTuLieu NOT IN ($placeholders)"
                    );
                    $removedDocs->execute([$id, ...$keptDocIds]);
                    foreach ($removedDocs->fetchAll(PDO::FETCH_COLUMN) as $removedPath) {
                        if (
                            is_string($removedPath) &&
                            preg_match('#^assets/videos/disan_\d+_[a-f0-9]{16}\.(?:mp4|webm|ogg|mov|mkv)$#i', $removedPath)
                        ) {
                            $fullPath = __DIR__ . '/' . $removedPath;
                            if (is_file($fullPath)) {
                                @unlink($fullPath);
                            }
                        }
                    }

                    $delDoc = $pdo->prepare(
                        "DELETE FROM TU_LIEU_DI_SAN
                         WHERE MaDiSan = ? AND (LoaiTuLieu IS NULL OR LOWER(LoaiTuLieu) <> 'video') AND MaTuLieu NOT IN ($placeholders)"
                    );
                    $delDoc->execute([$id, ...$keptDocIds]);
                } else {
                    $removedDocs = $pdo->prepare("SELECT DuongDan FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND LOWER(LoaiTuLieu) = 'video'");
                    $removedDocs->execute([$id]);
                    foreach ($removedDocs->fetchAll(PDO::FETCH_COLUMN) as $removedPath) {
                        if (
                            is_string($removedPath) &&
                            preg_match('#^assets/videos/disan_\d+_[a-f0-9]{16}\.(?:mp4|webm|ogg|mov|mkv)$#i', $removedPath)
                        ) {
                            $fullPath = __DIR__ . '/' . $removedPath;
                            if (is_file($fullPath)) {
                                @unlink($fullPath);
                            }
                        }
                    }
                    $pdo->prepare("DELETE FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND (LoaiTuLieu IS NULL OR LOWER(LoaiTuLieu) <> 'video')")->execute([$id]);
                }
            }

            $uploadedVideos = handleHeritageVideoUploads(
                $pdo,
                $id,
                $videoUploadDir,
                $videoUploadUrl,
                $_FILES['videos'] ?? [],
                $_POST['new_video_title'] ?? [],
                $_POST['new_video_desc'] ?? []
            );

            $extraParts = [];
            if ($addedImages > 0) $extraParts[] = $addedImages . ' hình ảnh';
            if (count($uploadedVideos) > 0) $extraParts[] = count($uploadedVideos) . ' video';
            $extraNote = $extraParts ? ' (đã tải thêm ' . implode(', ', $extraParts) . ')' : '';

            $msg = ($isUpdate ? 'Đã cập nhật hồ sơ di sản' : 'Đã thêm hồ sơ di sản mới') . $extraNote . '.';

            if ($isUpdate) {
                header('Location: admin.php' . adminFilterQuery(['edit' => $id, 'saved' => 1]));
                exit;
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);

            $imgSt = $pdo->prepare("SELECT DuongDan FROM HINH_ANH_DI_SAN WHERE MaDiSan = ?");
            $imgSt->execute([$id]);
            foreach ($imgSt->fetchAll() as $im) {
                $fp = __DIR__ . '/' . $im['DuongDan'];
                if (is_file($fp) && str_starts_with(basename($fp), 'disan_')) {
                    @unlink($fp);
                }
            }

            $videoSt = $pdo->prepare("SELECT DuongDan FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND LOWER(LoaiTuLieu) = 'video'");
            $videoSt->execute([$id]);
            foreach ($videoSt->fetchAll(PDO::FETCH_COLUMN) as $videoPath) {
                if (
                    is_string($videoPath) &&
                    preg_match('#^assets/videos/disan_\d+_[a-f0-9]{16}\.(?:mp4|webm|ogg|mov|mkv)$#i', $videoPath)
                ) {
                    $fullVideoPath = __DIR__ . '/' . $videoPath;
                    if (is_file($fullVideoPath)) {
                        @unlink($fullVideoPath);
                    }
                }
            }

            $stmt = $pdo->prepare("DELETE FROM DI_SAN_VAN_HOA WHERE MaDiSan = ?");
            $stmt->execute([$id]);

            $msg = 'Đã xóa hồ sơ di sản.';
        } elseif ($action === 'add_type') {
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

$edit = null;
$editImages = [];
$editSources = [];
$editDocs = [];
$editVideos = [];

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

        $docStmt = $pdo->prepare("SELECT * FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND (LoaiTuLieu IS NULL OR LOWER(LoaiTuLieu) <> 'video') ORDER BY ThuTuHienThi ASC, MaTuLieu ASC");
        $docStmt->execute([$editId]);
        $editDocs = $docStmt->fetchAll();

        $videoStmt = $pdo->prepare("SELECT * FROM TU_LIEU_DI_SAN WHERE MaDiSan = ? AND LOWER(LoaiTuLieu) = 'video' ORDER BY ThuTuHienThi ASC, MaTuLieu ASC");
        $videoStmt->execute([$editId]);
        $editVideos = $videoStmt->fetchAll();
    }
}

$types = $pdo->query("SELECT * FROM LOAI_DI_SAN ORDER BY TenLoai COLLATE utf8mb4_unicode_ci ASC")->fetchAll();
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
           (SELECT COUNT(*) FROM TU_LIEU_DI_SAN tl WHERE tl.MaDiSan = d.MaDiSan AND (tl.LoaiTuLieu IS NULL OR LOWER(tl.LoaiTuLieu) <> 'video')) AS SoTaiLieu
    FROM DI_SAN_VAN_HOA d
    LEFT JOIN LOAI_DI_SAN l ON d.MaLoai = l.MaLoai
    LEFT JOIN XA_PHUONG x ON d.MaXaPhuong = x.MaXaPhuong
    LEFT JOIN TINH_THANH t ON x.MaTinh = t.MaTinh
    WHERE d.TenDiSan COLLATE utf8mb4_unicode_ci LIKE ? COLLATE utf8mb4_unicode_ci
      AND (? = 0 OR d.MaLoai = ?)
      AND (
          ? = ''
          OR (? = 'cong_bo' AND d.TrangThaiCho = 'cong_bo')
          OR (? = 'an' AND d.TrangThaiCho IN ('an', 'nhap'))
      )
    ORDER BY d.TenDiSan COLLATE utf8mb4_unicode_ci ASC, d.MaDiSan ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['%' . $keyword . '%', $typeFilter, $typeFilter, $statusFilter, $statusFilter, $statusFilter]);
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
    <link rel="stylesheet" href="assets/style.css?v=20261220orb">
    <style>
        .admin-edit-modal { border: none; background: #ffffff; }
        .admin-page .admin-edit-modal > .card-header {
            background: linear-gradient(135deg, #0f4c81 0%, #1b6ca8 100%) !important;
            color: #ffffff !important; border-bottom: none; padding: 15px 22px;
        }
        .admin-page .admin-edit-modal > .card-header .btn-close-modal {
            background: rgba(255, 255, 255, 0.16); color: #ffffff !important;
            border: 1px solid rgba(255, 255, 255, 0.28); border-radius: 999px;
            padding: 5px 14px; font-size: .84rem; font-weight: 600; transition: all .18s ease;
        }
        .admin-page .admin-edit-modal > .card-header .btn-close-modal:hover {
            background: rgba(255, 255, 255, 0.28); color: #ffffff !important;
        }
        .admin-edit-modal .card-body { padding: 20px 22px 0; background: #f4f8fc; }
        .form-section-box {
            background: #ffffff; border: 1px solid #dce7f2; border-radius: 14px;
            padding: 18px 20px; box-shadow: 0 2px 10px rgba(15, 52, 86, 0.04);
        }
        .form-section-title {
            font-size: .98rem; font-weight: 700; color: #124874; margin-bottom: 14px;
            padding-bottom: 10px; border-bottom: 1px solid #e6eef6;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;
        }
        .admin-edit-modal .form-label { font-size: .84rem; font-weight: 600; color: #334e68; margin-bottom: 5px; }
        .admin-edit-modal .form-control, .admin-edit-modal .form-select {
            border-color: #d3e0ec; border-radius: 10px; font-size: .92rem; padding: 8px 12px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .admin-edit-modal .form-control:focus, .admin-edit-modal .form-select:focus {
            border-color: #1b6ca8; box-shadow: 0 0 0 3px rgba(27, 108, 168, 0.14);
        }
        .existing-img-card {
            background: #ffffff; border: 1.5px solid #dce6f0; border-radius: 12px; padding: 10px;
            transition: all .2s ease; position: relative; box-shadow: 0 2px 6px rgba(16, 42, 67, 0.03);
        }
        .existing-img-card:hover { border-color: #b4cde4; box-shadow: 0 6px 16px rgba(16, 42, 67, 0.07); }
        .existing-img-thumb-wrap { position: relative; border-radius: 9px; overflow: hidden; margin-bottom: 9px; background: #eef4fa; }
        .existing-img-thumb-wrap img { width: 100%; height: 145px; object-fit: cover; display: block; transition: transform .25s ease, filter .2s ease; }
        .existing-img-card:hover .existing-img-thumb-wrap img { transform: scale(1.02); }
        .existing-img-card.marked-delete { border-color: #ef4444; background: #fff5f5; }
        .existing-img-card.marked-delete .existing-img-thumb-wrap img { opacity: .42; filter: grayscale(45%); }
        .img-card-actions { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding-top: 2px; }
        .img-pill-toggle {
            display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px;
            font-size: .79rem; font-weight: 600; cursor: pointer; user-select: none;
            border: 1px solid #d5e2ee; background: #f8fbff; color: #334e68; transition: all .16s ease; margin: 0;
        }
        .img-pill-toggle:hover { background: #eef5fc; border-color: #b6cee4; }
        .img-pill-toggle input[type="radio"], .img-pill-toggle input[type="checkbox"] { margin: 0; cursor: pointer; }
        .img-pill-cover:has(input:checked) { background: #e6f2ff; border-color: #1b6ca8; color: #0f4c81; }
        .img-pill-delete { color: #b91c1c; border-color: #f3d1d1; background: #fffafa; }
        .img-pill-delete:hover { background: #fee2e2; border-color: #fca5a5; }
        .img-pill-delete:has(input:checked) { background: #dc2626; border-color: #dc2626; color: #ffffff; }
        .img-pill-delete:has(input:checked) input[type="checkbox"] { accent-color: #ffffff; }
        .repeater-row {
            background: #f9fbfd; border: 1px solid #dce6f0; border-radius: 12px; padding: 12px;
            transition: border-color .15s ease, background .15s ease;
        }
        .repeater-row:hover { background: #ffffff; border-color: #bdd3e7; }
        .admin-modal-footer {
            position: sticky; bottom: 0; z-index: 3; background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(8px); border-top: 1px solid #dce7f2; margin: 18px -22px 0;
            padding: 14px 22px; display: flex; justify-content: flex-end; align-items: center; gap: 10px;
        }
        .admin-modal-footer .btn { border-radius: 10px; font-weight: 600; padding: 9px 20px; }
    </style>
</head>
<body class="admin-page">

    <header class="ds-admin-topbar">
      <div class="ds-admin-top-left">
        <button class="ds-icon-btn" type="button" id="adminMenuToggle" aria-label="Mở menu quản trị" aria-expanded="false">☰</button>
        <a class="ds-admin-brand" href="admin.php"><span class="ds-floating-orb" aria-hidden="true"><span class="ds-orb-ring"></span><span class="ds-orb-core"><svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M12 24L32 12L52 24" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M17 23H47" stroke="#dbeafe" stroke-width="2.6" stroke-linecap="round"/><path d="M21 28V44M28.3 28V44M35.7 28V44M43 28V44" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/><path d="M15 44H49M12 50H52" stroke="#ffffff" stroke-width="3.6" stroke-linecap="round"/></svg></span><span class="ds-orb-spark ds-orb-spark-1"></span><span class="ds-orb-spark ds-orb-spark-2"></span></span><span><strong>DI SẢN VĨNH LONG</strong><small>Không gian quản trị số</small></span></a>
        <div class="ds-breadcrumb"><span>Trang chủ</span><b>/</b><strong>Quản lý di sản</strong></div>
      </div>
      <div class="ds-admin-top-actions">
        <a class="ds-fav-home-btn" href="index.php" title="Quay về bản đồ trang chủ">
            <span class="ds-fav-home-ico" aria-hidden="true">
              <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
            </span>
            <span class="ds-fav-home-text">Trang chủ</span>
          </a>
      </div>
    </header>
    <div class="ds-admin-backdrop" id="adminMenuBackdrop"></div>
    <aside class="ds-admin-drawer" id="adminDrawer" aria-hidden="true">
      <div class="ds-drawer-head"><div><strong>Không gian quản trị</strong><small>Các chức năng hệ thống</small></div><button type="button" class="ds-drawer-close" id="adminMenuClose" aria-label="Đóng menu">×</button></div>
      <a class="ds-drawer-link active_main" href="admin.php"><span>▦</span><span><b>Quản lý di sản</b><small>Hồ sơ, hình ảnh và tư liệu</small></span></a>
      <a class="ds-drawer-link " href="admin_catalog.php"><span>⌘</span><span><b>Quản lý danh mục</b><small>Loại hình và địa giới</small></span></a>
      <a class="ds-drawer-link " href="admin_events.php"><span>▣</span><span><b>Sự kiện văn hóa</b><small>Thêm và cập nhật sự kiện</small></span></a>
      <div class="ds-drawer-divider"></div>
      <a class="ds-drawer-link" href="index.php"><span>◎</span><span><b>Xem website</b><small>Trở về bản đồ di sản công khai</small></span></a>
      <div class="ds-drawer-account"><span class="ds-avatar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 16.5a4.5 4.5 0 0 1 7 0"/></svg></span><div><b><?= e($_SESSION['admin_name'] ?? 'Quản trị viên') ?></b><small>Đang đăng nhập</small></div></div>
      <a class="ds-drawer-logout" href="admin_logout.php">↪ Đăng xuất</a>
    </aside>
    <script>
    (function(){const drawer=document.getElementById('adminDrawer'),backdrop=document.getElementById('adminMenuBackdrop'),toggle=document.getElementById('adminMenuToggle'),close=document.getElementById('adminMenuClose');function openMenu(){drawer.classList.add('is-open');backdrop.classList.add('is-visible');drawer.setAttribute('aria-hidden','false');toggle.setAttribute('aria-expanded','true')}function closeMenu(){drawer.classList.remove('is-open');backdrop.classList.remove('is-visible');drawer.setAttribute('aria-hidden','true');toggle.setAttribute('aria-expanded','false')}toggle?.addEventListener('click',openMenu);close?.addEventListener('click',closeMenu);backdrop?.addEventListener('click',closeMenu);document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMenu()});})();
    </script>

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

        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card">Tổng hồ sơ<div class="h2"><?= $count ?></div></div></div>
            <div class="col-md-4"><div class="stat-card">Đã công bố<div class="h2"><?= $published ?></div></div></div>
            <div class="col-md-4"><div class="stat-card">Ẩn<div class="h2"><?= $unpublished ?></div></div></div>
        </div>

        <?php if ($edit || isset($_GET['add'])): ?>
        <section class="card mb-4 admin-edit-modal">
            <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                <span class="d-flex align-items-center gap-2">
                    <span><?= $edit ? 'Sửa hồ sơ di sản #' . (int)$edit['MaDiSan'] : 'Thêm di sản mới' ?></span>
                </span>
                <a class="btn btn-sm btn-close-modal ms-auto js-keep-scroll" href="admin.php<?= e(adminFilterQuery()) ?>" aria-label="Đóng">Đóng ✕</a>
            </div>

            <div class="card-body">
                <form method="post" enctype="multipart/form-data" class="row g-3">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= e((string)($edit['MaDiSan'] ?? '')) ?>">
                    <input type="hidden" name="keyword" value="<?= e((string)($_GET['keyword'] ?? '')) ?>">
                    <input type="hidden" name="type_filter" value="<?= (int)($_GET['type_filter'] ?? 0) ?>">
                    <input type="hidden" name="status_filter" value="<?= e((string)($_GET['status_filter'] ?? '')) ?>">

                    <!-- PHẦN 1: THÔNG TIN CƠ BẢN -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title"><span>1. Thông tin chung &amp; tọa độ</span></div>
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
                                            <option value="<?= $t['MaLoai'] ?>" <?= ($edit['MaLoai'] ?? '') == $t['MaLoai'] ? 'selected' : '' ?>><?= e($t['TenLoai']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Trạng thái</label>
                                    <select name="status" class="form-select">
                                        <?php
                                        $currentStatus = ($edit['TrangThaiCho'] ?? 'an') === 'cong_bo' ? 'cong_bo' : 'an';
                                        foreach (['cong_bo' => 'Công bố', 'an' => 'Ẩn'] as $key => $value):
                                        ?>
                                            <option value="<?= $key ?>" <?= $currentStatus === $key ? 'selected' : '' ?>><?= $value ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Tỉnh / thành</label>
                                    <select name="province" id="province" class="form-select">
                                        <option value="">Chọn tỉnh/thành</option>
                                        <?php foreach ($provinces as $province): ?>
                                            <option value="<?= $province['MaTinh'] ?>" <?= (string)$editProvince === (string)$province['MaTinh'] ? 'selected' : '' ?>><?= e($province['TenTinh']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Xã / phường</label>
                                    <select name="commune" id="commune" class="form-select">
                                        <option value="">Chọn xã/phường</option>
                                        <?php foreach ($communes as $commune): ?>
                                            <option value="<?= $commune['MaXaPhuong'] ?>" data-province="<?= $commune['MaTinh'] ?>" <?= (string)($edit['MaXaPhuong'] ?? '') === (string)$commune['MaXaPhuong'] ? 'selected' : '' ?>><?= e($commune['TenXaPhuong']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Địa chỉ cụ thể</label>
                                    <input name="address" class="form-control" value="<?= e($edit['DiaChi'] ?? '') ?>" placeholder="Ví dụ: Khu 1, đường Nguyễn Huệ...">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Vĩ độ</label>
                                    <input name="lat" type="number" step="any" min="-90" max="90" class="form-control" value="<?= e(format_coord($edit['ViDo'] ?? '')) ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Kinh độ</label>
                                    <input name="lng" type="number" step="any" min="-180" max="180" class="form-control" value="<?= e(format_coord($edit['KinhDo'] ?? '')) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Thời gian mở cửa</label>
                                    <input name="hours" class="form-control" placeholder="VD: 07:00 - 17:00 hằng ngày" value="<?= e($edit['ThoiGianMoCua'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Tình trạng bảo tồn</label>
                                    <select name="conservation" class="form-select">
                                        <?php
                                        $conservationOptions = ['' => 'Chưa cập nhật', 'Tốt' => 'Tốt', 'Khá tốt' => 'Khá tốt', 'Trung bình' => 'Trung bình', 'Xuống cấp' => 'Xuống cấp', 'Đang trùng tu' => 'Đang trùng tu', 'Có nguy cơ mai một' => 'Có nguy cơ mai một'];
                                        $currentConservation = (string)($edit['TinhTrangBaoTon'] ?? '');
                                        foreach ($conservationOptions as $value => $label):
                                        ?>
                                            <option value="<?= e($value) ?>" <?= $currentConservation === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Mô tả chi tiết</label>
                                    <textarea name="description" rows="4" class="form-control"><?= e($edit['MoTa'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PHẦN 2: HÌNH ẢNH & VIDEO -->
                    <div class="col-12">
                        <div class="form-section-box" id="heritageImageManager" data-heritage-id="<?= (int)($edit['MaDiSan'] ?? 0) ?>">
                            <div class="form-section-title">
                                <span>2. Hình ảnh &amp; Video di sản</span>
                                <small class="text-secondary fw-normal">Ảnh tối đa 15 MB/ảnh · Video tối đa 200 MB/video</small>
                            </div>

                            <div id="imageAjaxAlert" class="alert py-2 px-3 small d-none mb-3" role="alert"></div>

                            <div id="existingImagesWrapper" class="mb-3 <?= empty($editImages) ? 'd-none' : '' ?>">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                    <div class="small fw-semibold text-secondary">Hình ảnh hiện có (<span id="existingImagesCount"><?= count($editImages) ?></span>)</div>
                                    <?php if (!empty($edit['MaDiSan'])): ?>
                                    <button type="button" id="confirmExistingImagesBtn" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">✓ Xác nhận</button>
                                    <?php endif; ?>
                                </div>
                                <div id="existingImagesGrid" class="row g-3">
                                    <?php foreach ($editImages as $img): ?>
                                        <div class="col-md-4 existing-img-col" data-img-id="<?= (int)$img['MaHinhAnh'] ?>">
                                            <div class="existing-img-card h-100" id="imgCard_<?= (int)$img['MaHinhAnh'] ?>">
                                                <div class="existing-img-thumb-wrap"><img src="<?= e($img['DuongDan']) ?>" alt=""></div>
                                                <input type="text" name="existing_image_desc[<?= (int)$img['MaHinhAnh'] ?>]" class="form-control form-control-sm mb-2 existing-desc-input" data-img-id="<?= (int)$img['MaHinhAnh'] ?>" value="<?= e($img['MoTaAnh'] ?? '') ?>" placeholder="Chú thích hình ảnh">
                                                <div class="img-card-actions">
                                                    <label class="img-pill-toggle img-pill-cover">
                                                        <input type="radio" name="cover_image_id" value="<?= (int)$img['MaHinhAnh'] ?>" class="form-check-input" <?= !empty($img['LaAnhDaiDien']) ? 'checked' : '' ?>>
                                                        <span>Ảnh đại diện</span>
                                                    </label>
                                                    <label class="img-pill-toggle img-pill-delete">
                                                        <input type="checkbox" name="delete_image_ids[]" value="<?= (int)$img['MaHinhAnh'] ?>" class="form-check-input toggle-delete-img" data-card="imgCard_<?= (int)$img['MaHinhAnh'] ?>">
                                                        <span>Chọn xóa</span>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <?php if (!empty($editVideos)): ?>
                                <div class="mb-3" id="existingVideosWrapper">
                                    <label class="form-label fw-semibold">Video đã tải lên</label>
                                    <div class="row g-2">
                                        <?php foreach ($editVideos as $video): ?>
                                            <div class="col-md-6 existing-video-col" data-video-id="<?= (int)$video['MaTuLieu'] ?>">
                                                <div class="border rounded-3 p-2 h-100">
                                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                                        <div class="fw-semibold small"><?= e($video['TenTuLieu']) ?></div>
                                                        <button type="button" class="btn btn-sm btn-outline-danger delete-existing-video-btn" data-video-id="<?= (int)$video['MaTuLieu'] ?>">Xóa video</button>
                                                    </div>
                                                    <?php if (!empty($video['DuongDan'])): ?>
                                                        <video controls preload="metadata" class="w-100 mt-2 rounded" style="max-height:180px;background:#111" src="<?= e($video['DuongDan']) ?>"></video>
                                                    <?php endif; ?>
                                                    <?php if (!empty($video['MoTa'])): ?><div class="small text-secondary mt-1"><?= e($video['MoTa']) ?></div><?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div>
                                <label class="form-label fw-semibold">Chọn hình ảnh và video từ máy tính</label>
                                <input type="file" id="heritageMediaPicker" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/bmp,video/mp4,video/webm,video/ogg,video/quicktime,.jpg,.jpeg,.png,.webp,.gif,.avif,.bmp,.mp4,.webm,.ogg,.mov,.mkv" multiple>
                                <input type="file" id="heritageImagesInput" name="images[]" multiple hidden>
                                <input type="file" id="heritageVideosInput" name="videos[]" multiple hidden>
                                <small class="text-secondary d-block mt-2">
                                    Ảnh: JPG, PNG, WEBP, GIF, AVIF, BMP (tối đa 15 MB/ảnh).
                                    Video: MP4, WEBM, OGG, MOV, MKV (tối đa 200 MB/video).
                                </small>

                                <div id="newImagesPreview" class="row g-2 mt-2"></div>

                                <div id="newImagesActionBar" class="d-none mt-3 p-2 bg-white border rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <span class="small text-secondary" id="newImagesSelectedInfo">Đã chọn 0 ảnh và 0 video</span>
                                    <div class="d-flex gap-2">
                                        <button type="button" id="clearSelectedNewImagesBtn" class="btn btn-sm btn-outline-secondary">Hủy chọn</button>
                                        <?php if (!empty($edit['MaDiSan'])): ?>
                                        <button type="button" id="confirmUploadNewImagesBtn" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold">✓ Xác nhận tải lên</button>
                                        <?php else: ?>
                                        <span class="small text-primary align-self-center fw-medium">Ảnh và video sẽ được lưu khi bấm "Lưu".</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PHẦN 3: NGUỒN THAM KHẢO -->
                    <div class="col-12">
                        <div class="form-section-box">
                            <div class="form-section-title">
                                <span>3. Nguồn tham khảo</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="addSourceRowBtn">+ Thêm nguồn</button>
                            </div>
                            <div id="sourcesContainer" class="vstack gap-2">
                                <?php
                                $sourceList = !empty($editSources) ? $editSources : [['MaNguon' => '', 'TenNguon' => '', 'DonViCungCap' => '', 'DuongDanNguon' => '', 'GhiChu' => '']];
                                foreach ($sourceList as $src):
                                ?>
                                <div class="repeater-row source-row">
                                    <input type="hidden" name="source_id[]" value="<?= e((string)($src['MaNguon'] ?? '')) ?>">
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-4"><input type="text" name="source_name[]" class="form-control form-control-sm" placeholder="Tên nguồn (VD: Cổng TTĐT Vĩnh Long, Wikipedia...)" value="<?= e($src['TenNguon'] ?? '') ?>"></div>
                                        <div class="col-md-3"><input type="text" name="source_org[]" class="form-control form-control-sm" placeholder="Đơn vị cung cấp / Tác giả" value="<?= e($src['DonViCungCap'] ?? '') ?>"></div>
                                        <div class="col-md-4"><input type="url" name="source_url[]" class="form-control form-control-sm" placeholder="Đường dẫn nguồn (https://...)" value="<?= e($src['DuongDanNguon'] ?? '') ?>"></div>
                                        <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button></div>
                                        <div class="col-12"><input type="text" name="source_note[]" class="form-control form-control-sm" placeholder="Ghi chú nguồn / bản quyền sử dụng" value="<?= e($src['GhiChu'] ?? '') ?>"></div>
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
                                        <div class="col-md-4"><input type="text" name="doc_name[]" class="form-control form-control-sm" placeholder="Tên tài liệu / Sách / Quyết định xếp hạng..." value="<?= e($doc['TenTuLieu'] ?? '') ?>"></div>
                                        <div class="col-md-3"><input type="text" name="doc_type[]" class="form-control form-control-sm" placeholder="Loại tài liệu (VD: Sách, Văn bản, Bài báo)" value="<?= e($doc['LoaiTuLieu'] ?? '') ?>"></div>
                                        <div class="col-md-4"><input type="text" name="doc_url[]" class="form-control form-control-sm" placeholder="Link tài liệu (https://...)" value="<?= e($doc['DuongDan'] ?? '') ?>"></div>
                                        <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button></div>
                                        <div class="col-12"><input type="text" name="doc_desc[]" class="form-control form-control-sm" placeholder="Mô tả tóm tắt nội dung tài liệu tham khảo" value="<?= e($doc['MoTa'] ?? '') ?>"></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="admin-modal-footer">
                            <a class="btn btn-outline-secondary js-keep-scroll" href="admin.php<?= e(adminFilterQuery()) ?>">Đóng</a>
                            <button type="submit" class="btn btn-primary px-4 shadow-sm">Lưu</button>
                        </div>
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
                                <option value="<?= (int)$t['MaLoai'] ?>" <?= $typeFilter === (int)$t['MaLoai'] ? 'selected' : '' ?>><?= e($t['TenLoai']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <select name="status_filter" class="form-select">
                            <option value="">Tất cả trạng thái</option>
                            <option value="cong_bo" <?= $statusFilter === 'cong_bo' ? 'selected' : '' ?>>Công bố</option>
                            <option value="an" <?= in_array($statusFilter, ['an', 'nhap'], true) ? 'selected' : '' ?>>Ẩn</option>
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
                                    <?= match ($r['TrangThaiCho']) {
                                        'cong_bo' => '<span class="badge bg-success">Công bố</span>',
                                        default => '<span class="badge bg-secondary">Ẩn</span>'
                                    } ?>
                                </td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary js-keep-scroll" href="admin.php<?= e(adminFilterQuery(['edit' => (int)$r['MaDiSan']])) ?>">Sửa</a>
                                    <form method="post" action="admin.php<?= e(adminFilterQuery()) ?>" class="d-inline js-keep-scroll-form" onsubmit="return confirm('Xóa hồ sơ này?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $r['MaDiSan'] ?>">
                                        <input type="hidden" name="keyword" value="<?= e((string)($keyword ?? '')) ?>">
                                        <input type="hidden" name="type_filter" value="<?= (int)($typeFilter ?? 0) ?>">
                                        <input type="hidden" name="status_filter" value="<?= e((string)($statusFilter ?? '')) ?>">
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
    (() => {
        const input = document.querySelector('input[name="keyword"]');
        const tableBody = document.querySelector('.table-responsive tbody');
        const clearButton = document.querySelector('.admin-search-clear');
        if (!input || !tableBody) return;

        const normalize = value => String(value || '').toLocaleLowerCase('vi')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/\s+/g, ' ').trim();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-heritage-row]'));
        const rowEntries = rows.map((row, index) => ({ row, index, name: normalize(row.dataset.heritageName || '') }));
        const emptyRow = document.getElementById('adminNoResults');

        function filterRows() {
            const query = normalize(input.value);
            const terms = query.split(' ').filter(Boolean);
            const matchedEntries = rowEntries.filter(entry =>
                terms.length === 0 || terms.every(term => entry.name.includes(term))
            );
            matchedEntries.sort((a, b) => {
                if (!query) return a.index - b.index;
                const score = name => name === query ? 0 : name.startsWith(query) ? 1 : name.includes(query) ? 2 : 3;
                return score(a.name) - score(b.name) || a.name.localeCompare(b.name, 'vi');
            });

            rows.forEach(row => { row.hidden = true; });
            matchedEntries.forEach(entry => {
                entry.row.hidden = false;
                tableBody.insertBefore(entry.row, emptyRow);
            });

            if (emptyRow) {
                emptyRow.hidden = matchedEntries.length > 0;
                emptyRow.querySelector('td').textContent = query ? 'Không tìm thấy di sản phù hợp.' : 'Chưa có hồ sơ di sản.';
            }
        }

        input.addEventListener('input', filterRows);
        filterRows();
        clearButton?.addEventListener('click', () => { input.value = ''; filterRows(); input.focus(); });
    })();

    const provinceSelect = document.getElementById('province');
    const communeSelect = document.getElementById('commune');
    if (provinceSelect && communeSelect) {
        function filterCommunes() {
            const provinceId = provinceSelect.value;
            const hasProvince = provinceId !== '';
            communeSelect.querySelectorAll('option').forEach(option => {
                if (option.value === '') {
                    option.hidden = false;
                    option.textContent = hasProvince ? 'Chọn xã/phường' : 'Chọn tỉnh/thành trước';
                    return;
                }
                option.hidden = !hasProvince || option.dataset.province !== provinceId;
            });
            communeSelect.disabled = !hasProvince;
            const selected = communeSelect.selectedOptions[0];
            if (!hasProvince || (selected && selected.hidden)) communeSelect.value = '';
        }
        provinceSelect.addEventListener('change', filterCommunes);
        filterCommunes();
    }

    (() => {
        const manager = document.getElementById('heritageImageManager');
        const heritageId = parseInt(manager?.dataset.heritageId || '0', 10);
        const alertBox = document.getElementById('imageAjaxAlert');
        const existingWrapper = document.getElementById('existingImagesWrapper');
        const existingGrid = document.getElementById('existingImagesGrid');
        const existingCountEl = document.getElementById('existingImagesCount');
        const confirmExistingBtn = document.getElementById('confirmExistingImagesBtn');

        const mediaPicker = document.getElementById('heritageMediaPicker');
        const imgInput = document.getElementById('heritageImagesInput');
        const videoInput = document.getElementById('heritageVideosInput');
        const previewBox = document.getElementById('newImagesPreview');
        const actionBar = document.getElementById('newImagesActionBar');
        const selectedInfo = document.getElementById('newImagesSelectedInfo');
        const clearSelectedBtn = document.getElementById('clearSelectedNewImagesBtn');
        const confirmUploadBtn = document.getElementById('confirmUploadNewImagesBtn');

        let selectedFiles = [];
        let previewObjectUrls = [];

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        }

        function showImageAlert(message, isSuccess = true) {
            if (!alertBox) return;
            alertBox.textContent = message;
            alertBox.className = 'alert py-2 px-3 small mb-3 ' + (isSuccess ? 'alert-success' : 'alert-danger');
            alertBox.classList.remove('d-none');
        }

        async function parseJsonSafe(res) {
            const rawText = await res.text();
            try {
                return JSON.parse(rawText);
            } catch {
                const clean = rawText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                throw new Error('Server trả về lỗi HTML: ' + (clean.slice(0, 220) || 'Không rõ lỗi'));
            }
        }

        function bindExistingCardEvents() {
            document.querySelectorAll('.toggle-delete-img').forEach(cb => {
                cb.onchange = () => {
                    const card = document.getElementById(cb.dataset.card);
                    if (card) card.classList.toggle('marked-delete', cb.checked);
                };
            });
        }

        function renderExistingImages(images) {
            if (!existingGrid || !existingWrapper) return;
            if (existingCountEl) existingCountEl.textContent = String(images.length);
            if (images.length === 0) {
                existingWrapper.classList.add('d-none');
                existingGrid.innerHTML = '';
                return;
            }
            existingWrapper.classList.remove('d-none');
            existingGrid.innerHTML = images.map(img => {
                const id = parseInt(img.MaHinhAnh, 10);
                const checked = Number(img.LaAnhDaiDien) === 1 ? 'checked' : '';
                return `
                    <div class="col-md-4 existing-img-col" data-img-id="${id}">
                        <div class="existing-img-card h-100" id="imgCard_${id}">
                            <div class="existing-img-thumb-wrap"><img src="${escapeHtml(img.DuongDan)}" alt=""></div>
                            <input type="text" name="existing_image_desc[${id}]" class="form-control form-control-sm mb-2 existing-desc-input" data-img-id="${id}" value="${escapeHtml(img.MoTaAnh || '')}" placeholder="Chú thích hình ảnh">
                            <div class="img-card-actions">
                                <label class="img-pill-toggle img-pill-cover">
                                    <input type="radio" name="cover_image_id" value="${id}" class="form-check-input" ${checked}>
                                    <span>Ảnh đại diện</span>
                                </label>
                                <label class="img-pill-toggle img-pill-delete">
                                    <input type="checkbox" name="delete_image_ids[]" value="${id}" class="form-check-input toggle-delete-img" data-card="imgCard_${id}">
                                    <span>Chọn xóa</span>
                                </label>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
            bindExistingCardEvents();
        }

        function getMediaKind(file) {
            const ext = String(file.name || '').split('.').pop().toLowerCase();
            if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'bmp'].includes(ext)) return 'image';
            if (['mp4', 'webm', 'ogg', 'mov', 'mkv'].includes(ext)) return 'video';
            return '';
        }

        function syncFileInput() {
            const imageFiles = selectedFiles.filter(file => getMediaKind(file) === 'image');
            const videoFiles = selectedFiles.filter(file => getMediaKind(file) === 'video');
            const imageData = new DataTransfer();
            imageFiles.forEach(file => imageData.items.add(file));
            const videoData = new DataTransfer();
            videoFiles.forEach(file => videoData.items.add(file));
            if (imgInput) imgInput.files = imageData.files;
            if (videoInput) videoInput.files = videoData.files;
            return { imageFiles, videoFiles };
        }

        function clearPreviewObjectUrls() {
            previewObjectUrls.forEach(url => URL.revokeObjectURL(url));
            previewObjectUrls = [];
        }

        function renderNewImagesPreview() {
            if (!previewBox) return;
            clearPreviewObjectUrls();
            previewBox.innerHTML = '';
            if (selectedFiles.length === 0) {
                actionBar?.classList.add('d-none');
                return;
            }
            actionBar?.classList.remove('d-none');

            const imageFiles = selectedFiles.filter(file => getMediaKind(file) === 'image');
            const videoFiles = selectedFiles.filter(file => getMediaKind(file) === 'video');
            if (selectedInfo) selectedInfo.textContent = `Đã chọn ${imageFiles.length} ảnh và ${videoFiles.length} video mới`;

            const hasExistingCover = !!document.querySelector('input[name="cover_image_id"]:checked');
            let imageIndex = 0;
            let videoIndex = 0;

            selectedFiles.forEach((file, selectedIndex) => {
                const kind = getMediaKind(file);
                const url = URL.createObjectURL(file);
                previewObjectUrls.push(url);
                const col = document.createElement('div');
                col.className = 'col-md-4';

                if (kind === 'image') {
                    const idx = imageIndex++;
                    col.innerHTML = `
                        <div class="existing-img-card h-100">
                            <div class="existing-img-thumb-wrap"><img src="${url}" alt="" style="width:100%;height:130px;object-fit:cover"></div>
                            <input type="text" name="new_image_desc[${idx}]" class="form-control form-control-sm mb-2 new-img-desc-input" data-idx="${idx}" placeholder="Chú thích hình ảnh">
                            <div class="d-flex justify-content-between align-items-center gap-2 small">
                                <label class="form-check-label d-flex align-items-center gap-1" style="cursor:pointer">
                                    <input type="radio" name="new_cover_index" value="${idx}" class="form-check-input mt-0" ${!hasExistingCover && idx === 0 ? 'checked' : ''}>
                                    <span>Đặt làm ảnh đại diện</span>
                                </label>
                                <button type="button" class="btn btn-sm btn-outline-danger remove-pending-media-btn" data-selected-index="${selectedIndex}">Xóa</button>
                            </div>
                        </div>
                    `;
                } else if (kind === 'video') {
                    const idx = videoIndex++;
                    const defaultTitle = escapeHtml(file.name.replace(/\.[^.]+$/, ''));
                    col.innerHTML = `
                        <div class="existing-img-card h-100">
                            <video src="${url}" controls muted preload="metadata" class="w-100 rounded mb-2" style="height:130px;object-fit:cover;background:#111"></video>
                            <span class="badge bg-primary mb-2">VIDEO</span>
                            <input type="text" name="new_video_title[${idx}]" class="form-control form-control-sm mb-2 new-video-title-input" data-idx="${idx}" value="${defaultTitle}" maxlength="200" placeholder="Tên video">
                            <textarea name="new_video_desc[${idx}]" class="form-control form-control-sm mb-2 new-video-desc-input" data-idx="${idx}" rows="2" placeholder="Mô tả video"></textarea>
                            <button type="button" class="btn btn-sm btn-outline-danger remove-pending-media-btn" data-selected-index="${selectedIndex}">Xóa video</button>
                        </div>
                    `;
                }
                previewBox.appendChild(col);
            });

            previewBox.querySelectorAll('.remove-pending-media-btn').forEach(btn => {
                btn.onclick = () => {
                    const rmIdx = parseInt(btn.dataset.selectedIndex || '-1', 10);
                    if (rmIdx >= 0) {
                        selectedFiles.splice(rmIdx, 1);
                        syncFileInput();
                        renderNewImagesPreview();
                    }
                };
            });
        }

        if (mediaPicker) {
            mediaPicker.addEventListener('change', () => {
                const incomingFiles = [...mediaPicker.files];
                const fileKey = file => `${file.name}|${file.size}|${file.lastModified}`;
                const existingKeys = new Set(selectedFiles.map(fileKey));
                incomingFiles.forEach(file => {
                    if (!getMediaKind(file)) {
                        showImageAlert(`Không hỗ trợ định dạng tệp: ${file.name}`, false);
                        return;
                    }
                    const key = fileKey(file);
                    if (!existingKeys.has(key)) {
                        selectedFiles.push(file);
                        existingKeys.add(key);
                    }
                });
                mediaPicker.value = '';
                syncFileInput();
                renderNewImagesPreview();
            });
        }

        clearSelectedBtn?.addEventListener('click', () => {
            selectedFiles = [];
            syncFileInput();
            renderNewImagesPreview();
        });


        confirmUploadBtn?.addEventListener('click', async () => {
            if (!heritageId) return;
            const { imageFiles, videoFiles } = syncFileInput();
            if (imageFiles.length === 0 && videoFiles.length === 0) {
                showImageAlert('Vui lòng chọn ít nhất một ảnh hoặc video trước khi xác nhận.', false);
                return;
            }

            const origText = confirmUploadBtn.innerHTML;
            confirmUploadBtn.disabled = true;
            confirmUploadBtn.textContent = 'Đang tải ảnh/video lên...';

            const fd = new FormData();
            fd.append('ajax_image_action', 'upload');
            fd.append('heritage_id', String(heritageId));

            imageFiles.forEach((file, idx) => {
                fd.append('images[]', file, file.name);
                const descEl = previewBox?.querySelector(`.new-img-desc-input[data-idx="${idx}"]`);
                fd.append(`new_image_desc[${idx}]`, descEl ? descEl.value : '');
            });

            const checkedNewCover = previewBox?.querySelector('input[name="new_cover_index"]:checked');
            if (checkedNewCover) fd.append('new_cover_index', checkedNewCover.value);

            videoFiles.forEach((file, idx) => {
                fd.append('videos[]', file, file.name);
                const titleEl = previewBox?.querySelector(`.new-video-title-input[data-idx="${idx}"]`);
                const descEl = previewBox?.querySelector(`.new-video-desc-input[data-idx="${idx}"]`);
                fd.append(`new_video_title[${idx}]`, titleEl ? titleEl.value : '');
                fd.append(`new_video_desc[${idx}]`, descEl ? descEl.value : '');
            });

            try {
                const res = await fetch('admin.php', { method: 'POST', body: fd });
                const data = await parseJsonSafe(res);
                if (!res.ok || !data.ok) throw new Error(data.message || 'Tải ảnh/video thất bại.');

                selectedFiles = [];
                syncFileInput();
                renderNewImagesPreview();
                renderExistingImages(data.images || []);
                showImageAlert(data.message, true);
            } catch (err) {
                showImageAlert(err.message || 'Có lỗi xảy ra khi tải ảnh/video lên.', false);
            } finally {
                confirmUploadBtn.disabled = false;
                confirmUploadBtn.innerHTML = origText;
            }
        });

        confirmExistingBtn?.addEventListener('click', async () => {
            if (!heritageId) return;
            const checkedDeletes = [...document.querySelectorAll('.toggle-delete-img:checked')];
            if (checkedDeletes.length > 0 && !confirm(`Xác nhận xóa ${checkedDeletes.length} ảnh đã chọn và cập nhật danh sách ảnh?`)) {
                return;
            }

            const origText = confirmExistingBtn.innerHTML;
            confirmExistingBtn.disabled = true;
            confirmExistingBtn.textContent = 'Đang xử lý...';

            const fd = new FormData();
            fd.append('ajax_image_action', 'update_existing');
            fd.append('heritage_id', String(heritageId));

            document.querySelectorAll('.existing-desc-input').forEach(inp => {
                const imgId = inp.dataset.imgId;
                if (imgId) fd.append(`existing_image_desc[${imgId}]`, inp.value);
            });
            const coverRadio = document.querySelector('input[name="cover_image_id"]:checked');
            if (coverRadio) fd.append('cover_image_id', coverRadio.value);
            checkedDeletes.forEach(cb => fd.append('delete_image_ids[]', cb.value));

            try {
                const res = await fetch('admin.php', { method: 'POST', body: fd });
                const data = await parseJsonSafe(res);
                if (!res.ok || !data.ok) throw new Error(data.message || 'Không thể cập nhật danh sách ảnh.');

                renderExistingImages(data.images || []);
                showImageAlert(data.message, true);
            } catch (err) {
                showImageAlert(err.message || 'Có lỗi xảy ra khi cập nhật ảnh.', false);
            } finally {
                confirmExistingBtn.disabled = false;
                confirmExistingBtn.innerHTML = origText;
            }
        });

        document.querySelectorAll('.delete-existing-video-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const videoId = btn.dataset.videoId;
                if (!videoId || !confirm('Bạn có chắc chắn muốn xóa video này không?')) return;

                const originalText = btn.textContent;
                btn.disabled = true;
                btn.textContent = 'Đang xóa...';
                const fd = new FormData();
                fd.append('ajax_image_action', 'delete_video');
                fd.append('heritage_id', String(heritageId));
                fd.append('video_id', videoId);

                try {
                    const res = await fetch('admin.php', { method: 'POST', body: fd });
                    const data = await parseJsonSafe(res);
                    if (!res.ok || !data.ok) throw new Error(data.message || 'Không thể xóa video.');
                    btn.closest('.existing-video-col')?.remove();
                    const remainingVideos = document.querySelectorAll('.existing-video-col').length;
                    if (remainingVideos === 0) {
                        document.getElementById('existingVideosWrapper')?.remove();
                    }
                    showImageAlert(data.message || 'Đã xóa video thành công.', true);
                } catch (err) {
                    showImageAlert(err.message || 'Có lỗi xảy ra khi xóa video.', false);
                    btn.disabled = false;
                    btn.textContent = originalText;
                }
            });
        });

        bindExistingCardEvents();
    })();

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

    const docsContainer = document.getElementById('docsContainer');
    document.getElementById('addDocRowBtn')?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'repeater-row doc-row';
        row.innerHTML = `
            <input type="hidden" name="doc_id[]" value="">
            <div class="row g-2 align-items-center">
                <div class="col-md-4"><input type="text" name="doc_name[]" class="form-control form-control-sm" placeholder="Tên tài liệu / Sách / Quyết định xếp hạng..."></div>
                <div class="col-md-3"><input type="text" name="doc_type[]" class="form-control form-control-sm" placeholder="Loại tài liệu (VD: Sách, Văn bản, Bài báo)"></div>
                <div class="col-md-4"><input type="text" name="doc_url[]" class="form-control form-control-sm" placeholder="Link tài liệu (https://...)"></div>
                <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-repeater-row" title="Xóa dòng này">✕</button></div>
                <div class="col-12"><input type="text" name="doc_desc[]" class="form-control form-control-sm" placeholder="Mô tả tóm tắt nội dung tài liệu tham khảo"></div>
            </div>
        `;
        docsContainer.appendChild(row);
    });

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-repeater-row');
        if (!btn) return;
        const row = btn.closest('.repeater-row');
        const parent = row?.parentElement;
        if (!row || !parent) return;
        if (parent.children.length > 1) row.remove();
        else row.querySelectorAll('input').forEach(inp => inp.value = '');
    });

    (() => {
        const SCROLL_KEY = 'admin_heritage_scroll_y';
        const KW_KEY = 'admin_heritage_quick_kw';

        const savedY = sessionStorage.getItem(SCROLL_KEY);
        if (savedY !== null) {
            sessionStorage.removeItem(SCROLL_KEY);
            const y = parseInt(savedY, 10);
            if (!Number.isNaN(y) && y > 0) {
                requestAnimationFrame(() => window.scrollTo({ top: y, behavior: 'instant' }));
            }
        }

        const kwInput = document.querySelector('input[name="keyword"]');
        const savedKw = sessionStorage.getItem(KW_KEY);
        if (kwInput && savedKw !== null && !kwInput.value) {
            kwInput.value = savedKw;
            kwInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (savedKw !== null) sessionStorage.removeItem(KW_KEY);

        function persistViewState() {
            sessionStorage.setItem(SCROLL_KEY, String(window.scrollY || window.pageYOffset || 0));
            if (kwInput && kwInput.value.trim() !== '') sessionStorage.setItem(KW_KEY, kwInput.value);
        }

        document.addEventListener('click', (e) => { if (e.target.closest('.js-keep-scroll')) persistViewState(); });
        document.addEventListener('submit', (e) => { if (e.target.closest('.js-keep-scroll-form, .admin-edit-modal form')) persistViewState(); });
    })();
    </script>
</body>
</html>