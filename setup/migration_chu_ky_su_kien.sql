-- Cập nhật cấu trúc bảng SU_KIEN_VAN_HOA: cho phép sự kiện độc lập & chọn loại lịch (Dương lịch / Âm lịch)
ALTER TABLE SU_KIEN_VAN_HOA MODIFY MaDiSan INT NULL;

ALTER TABLE SU_KIEN_VAN_HOA
  ADD COLUMN IF NOT EXISTS LoaiLich VARCHAR(20) NOT NULL DEFAULT 'duong_lich' AFTER NgayKetThuc;
