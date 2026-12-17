-- Script đồng bộ cấu trúc CSDL `disan` hiện có với phiên bản web mới nhất.
-- Lưu ý: Nên sao lưu (Export) CSDL trước khi chạy trên phpMyAdmin.

USE disan;

-- 1. Xóa ràng buộc và cột MaKhuVuc cũ trong DI_SAN_VAN_HOA (nếu còn tồn tại)
SET @fk_kv := (
  SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'DI_SAN_VAN_HOA' AND COLUMN_NAME = 'MaKhuVuc' AND REFERENCED_TABLE_NAME IS NOT NULL
  LIMIT 1
);
SET @sql_drop_fk := IF(@fk_kv IS NOT NULL, CONCAT('ALTER TABLE DI_SAN_VAN_HOA DROP FOREIGN KEY ', @fk_kv), 'SELECT 1');
PREPARE stmt FROM @sql_drop_fk; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE DI_SAN_VAN_HOA DROP COLUMN IF EXISTS MaKhuVuc;
DROP TABLE IF EXISTS KHU_VUC;

-- 2. Gỡ bỏ các cột dư thừa trong TU_LIEU_DI_SAN (nếu còn tồn tại)
ALTER TABLE TU_LIEU_DI_SAN
  DROP COLUMN IF EXISTS NguonDuLieu,
  DROP COLUMN IF EXISTS QuyenSuDung;

-- 3. Cập nhật bảng SU_KIEN_VAN_HOA hỗ trợ sự kiện độc lập & loại lịch
ALTER TABLE SU_KIEN_VAN_HOA MODIFY MaDiSan INT NULL;
ALTER TABLE SU_KIEN_VAN_HOA
  ADD COLUMN IF NOT EXISTS LoaiLich VARCHAR(20) NOT NULL DEFAULT 'duong_lich' AFTER NgayKetThuc;

-- 4. Đảm bảo bảng NGUOI_DUNG và YEU_THICH_DI_SAN tồn tại
CREATE TABLE IF NOT EXISTS NGUOI_DUNG (
  MaNguoiDung INT AUTO_INCREMENT PRIMARY KEY,
  HoTen VARCHAR(120) NOT NULL,
  Email VARCHAR(190) NOT NULL UNIQUE,
  MatKhau VARCHAR(255) NOT NULL,
  TrangThai VARCHAR(20) NOT NULL DEFAULT 'hoat_dong',
  NgayTao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Chuẩn hóa trạng thái di sản từ 'nhap' sang 'an' (chỉ dùng 'cong_bo' và 'an')
ALTER TABLE DI_SAN_VAN_HOA MODIFY TrangThaiCho VARCHAR(30) NOT NULL DEFAULT 'an';
UPDATE DI_SAN_VAN_HOA SET TrangThaiCho = 'an' WHERE TrangThaiCho = 'nhap' OR TrangThaiCho IS NULL OR TrangThaiCho = '';
UPDATE LICH_SU_KIEM_DUYET SET TrangThaiTruoc = 'an' WHERE TrangThaiTruoc = 'nhap';
UPDATE LICH_SU_KIEM_DUYET SET TrangThaiSau = 'an' WHERE TrangThaiSau = 'nhap';
