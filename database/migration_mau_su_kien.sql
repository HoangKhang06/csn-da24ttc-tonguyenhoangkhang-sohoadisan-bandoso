-- Chay sau migration_su_kien_doc_lap.sql tren database disan.
-- Cac mau duoi day duoc tao o trang thai nhap de quan tri vien xem va chinh sua.
-- Ngay bat dau/ket thuc de NULL vi ngay le tinh theo am lich va thay doi theo nam.
ALTER TABLE SU_KIEN_VAN_HOA MODIFY MaDiSan INT NULL;
ALTER TABLE SU_KIEN_VAN_HOA DROP FOREIGN KEY fk_sk_ds;
ALTER TABLE SU_KIEN_VAN_HOA
  ADD CONSTRAINT fk_sk_ds FOREIGN KEY (MaDiSan)
  REFERENCES DI_SAN_VAN_HOA(MaDiSan)
  ON UPDATE CASCADE ON DELETE SET NULL;

INSERT INTO SU_KIEN_VAN_HOA
(MaDiSan, TenSuKien, MoTa, NgayBatDau, NgayKetThuc, DiaDiemToChuc, GhiChu, TrangThai)
SELECT NULL, 'Lễ hội Ok Om Bok',
       'Lễ hội truyền thống của đồng bào Khmer, gắn với nghi thức cúng trăng và các hoạt động văn hóa cộng đồng.',
       NULL, NULL, 'Khu vực Ao Bà Om và các địa điểm tổ chức tại Trà Vinh',
       'Mẫu tham khảo. Cập nhật ngày tổ chức cụ thể theo thông báo từng năm.', 'nhap'
WHERE NOT EXISTS (SELECT 1 FROM SU_KIEN_VAN_HOA WHERE TenSuKien='Lễ hội Ok Om Bok');

INSERT INTO SU_KIEN_VAN_HOA
(MaDiSan, TenSuKien, MoTa, NgayBatDau, NgayKetThuc, DiaDiemToChuc, GhiChu, TrangThai)
SELECT NULL, 'Tết Chôl Chnăm Thmây',
       'Tết cổ truyền của đồng bào Khmer với các nghi lễ tại chùa và hoạt động sum họp cộng đồng.',
       NULL, NULL, 'Các chùa Khmer và cộng đồng Khmer tại tỉnh Vĩnh Long',
       'Mẫu tham khảo. Thời gian thường vào tháng 4 dương lịch; cần xác nhận lịch từng năm.', 'nhap'
WHERE NOT EXISTS (SELECT 1 FROM SU_KIEN_VAN_HOA WHERE TenSuKien='Tết Chôl Chnăm Thmây');

INSERT INTO SU_KIEN_VAN_HOA
(MaDiSan, TenSuKien, MoTa, NgayBatDau, NgayKetThuc, DiaDiemToChuc, GhiChu, TrangThai)
SELECT NULL, 'Lễ Sene Đolta',
       'Lễ tưởng nhớ tổ tiên của đồng bào Khmer, thường gắn với các nghi lễ tại chùa và sinh hoạt gia đình.',
       NULL, NULL, 'Các chùa Khmer và cộng đồng Khmer tại tỉnh Vĩnh Long',
       'Mẫu tham khảo. Cập nhật lịch cụ thể theo năm.', 'nhap'
WHERE NOT EXISTS (SELECT 1 FROM SU_KIEN_VAN_HOA WHERE TenSuKien='Lễ Sene Đolta');

INSERT INTO SU_KIEN_VAN_HOA
(MaDiSan, TenSuKien, MoTa, NgayBatDau, NgayKetThuc, DiaDiemToChuc, GhiChu, TrangThai)
SELECT NULL, 'Lễ hội Nghinh Ông',
       'Sinh hoạt tín ngưỡng dân gian của cộng đồng cư dân vùng biển, thể hiện sự tri ân và cầu mong bình an.',
       NULL, NULL, 'Khu vực Duyên Hải, tỉnh Vĩnh Long',
       'Mẫu tham khảo. Cần bổ sung địa điểm và lịch tổ chức chính thức của địa phương.', 'nhap'
WHERE NOT EXISTS (SELECT 1 FROM SU_KIEN_VAN_HOA WHERE TenSuKien='Lễ hội Nghinh Ông');
