<<<<<<< HEAD
# Nền tảng số hóa di sản văn hóa Vĩnh Long

Dự án hợp nhất từ bộ khung Docker `Di san.zip` và giao diện/thiết kế `Do_an_CSN(1).zip`.

## Chạy bằng Docker
1. Cài và mở Docker Desktop.
2. Giải nén thư mục dự án.
3. Mở terminal tại thư mục có `compose.yaml`.
4. Chạy `docker compose up -d --build`.
5. Mở `http://localhost:8080`.
6. Trang quản trị thử nghiệm: `http://localhost:8080/admin.php`.

## Dừng
`docker compose down`

## Lưu ý database
- MySQL chạy trong container `db`, database `disan`.
- Cấu trúc bảng được khởi tạo lần đầu từ `database/init.sql`.
- MySQL chỉ tự chạy file init khi volume dữ liệu còn mới. Nếu đã chạy trước đó và muốn tạo lại database từ đầu (sẽ xóa dữ liệu volume), dùng `docker compose down -v` rồi `docker compose up -d --build`.
- Không chạy lệnh xóa volume nếu có dữ liệu cần giữ.

## Chức năng đã có trong bản khởi đầu nâng cấp
- Trang công khai lấy dữ liệu công bố từ MySQL.
- Tìm kiếm theo từ khóa, lọc loại hình.
- Bản đồ Leaflet/OpenStreetMap hiển thị marker từ tọa độ database.
- Trang chi tiết di sản, hình ảnh, tư liệu, sự kiện, nguồn tham khảo.
- Trang quản trị thử nghiệm: thêm/sửa/xóa hồ sơ, chọn khu vực/loại hình, trạng thái công bố.

## Cần hoàn thiện trước khi dùng thật
- Bảo vệ trang quản trị bằng đăng nhập, phân quyền và CSRF.
- Hoàn thiện CRUD riêng cho hình ảnh, tư liệu, nguồn tham khảo, sự kiện.
- Kiểm tra, bổ sung chính xác các cột theo ERD đã được giảng viên duyệt.
- Thay dữ liệu mẫu bằng dữ liệu có nguồn xác minh.
- Bổ sung kiểm thử, sao lưu và chính sách bảo mật.

## Tài khoản và mật khẩu
Bản này chưa tạo tài khoản đăng nhập quản trị. Trang `admin.php` hiện chỉ là màn hình quản trị dùng cho môi trường phát triển cục bộ. Không đưa lên máy chủ công khai trước khi bổ sung xác thực và bảo vệ.

## Nâng cấp metadata hình ảnh và nguồn tham khảo

Trước khi dùng phần quản lý nguồn ảnh mới, sao lưu database hiện tại trong phpMyAdmin (Export), sau đó chọn database `disan` > Import và chạy file `database/migration_nguon_hinh_anh.sql`. Migration bổ sung người chụp, ngày chụp, ghi chú quyền sử dụng và liên kết hình ảnh với nguồn tham khảo. Không chạy lặp lại file migration vì các cột/khóa đã tồn tại sẽ báo lỗi.

Trang chủ mới có tìm kiếm/lọc, bản đồ chọn điểm để zoom gần, nút xem chi tiết/chỉ đường, định vị GPS và tìm di sản gần theo bán kính Haversine. GPS chỉ hoạt động khi người dùng cấp quyền trình duyệt và trang chạy trên localhost hoặc HTTPS.


## Cập nhật tài khoản và yêu thích
- Không sử dụng `database/migration_nguon_hinh_anh.sql`; file này đã bị loại khỏi bản cập nhật vì cấu trúc ảnh không cần MaNguon.
- Với database đã có sẵn, chạy `database/migration_tai_khoan_yeu_thich.sql` một lần để tạo bảng NGUOI_DUNG và YEU_THICH_DI_SAN.
- Tạo tài khoản quản trị đầu tiên tại `setup_admin.php` khi bảng TAI_KHOAN_QUAN_TRI chưa có tài khoản. Sau khi tạo xong, xóa ngay file `src/public/setup_admin.php`.
- Đăng nhập dùng chung tại `login.php` (hệ thống tự động phân quyền: tài khoản quản trị chuyển thẳng vào `admin.php`, tài khoản người dùng chuyển về `index.php`); người dùng mới đăng ký tại `register.php`.
- Không chạy lại `init.sql` trên database đang có dữ liệu. Sao lưu database trước khi chạy migration.


## Cập nhật tài khoản và giao diện (28/11/2026)
- Mở `http://localhost/Di_san_Vinh_Long/src/public/setup_admin.php` một lần để thiết lập tài khoản quản trị theo email đã cấu hình trong file. Sau khi thành công, xóa `src/public/setup_admin.php`.
- Đăng nhập dùng chung tại `login.php` (tự động chuyển vào `admin.php` nếu là tài khoản quản trị hoặc `index.php` nếu là người dùng).
- Đăng ký chỉ chấp nhận email `@gmail.com`; mật khẩu tối thiểu 6 ký tự và ký tự đầu viết hoa.
- Thanh tìm kiếm, bộ lọc, GPS, yêu thích và liên kết tài khoản nằm cùng một thanh đầu trang, không cố định khi cuộn.
- Trang chi tiết chỉ gợi ý di sản trong 5 km; carousel hiển thị 4 thẻ desktop, 2 tablet, 1 mobile và chuyển từng thẻ bằng mũi tên.


## Nâng cấp bản đồ và trang chi tiết (30/11/2026)
- Marker bản đồ hiển thị biểu tượng theo loại hình di sản; khi chọn địa điểm, marker chuyển đỏ.
- Đã bỏ dòng ghi chú nằm phía trên khu vực bản đồ.
- Tích hợp xem tuyến đường ngay trên website từ vị trí GPS đến di sản bằng Leaflet và dịch vụ định tuyến OSRM dựa trên dữ liệu OpenStreetMap; không chuyển sang Google Maps.
- Trang chi tiết có thanh điều hướng đến Tổng quan, Ảnh & video, Bản đồ & chỉ đường, Tư liệu và Nguồn tham khảo.
- Thư viện ảnh/video được thu gọn thành các mục Tất cả, Ảnh, Video; danh sách mở trong cửa sổ thư viện.
- Tính năng chỉ đường hiện dùng tuyến ô tô tham khảo; cần kết nối Internet và cấp quyền GPS trên localhost hoặc HTTPS. Dịch vụ OSRM công cộng có thể giới hạn lưu lượng hoặc tạm thời không phản hồi.
- Video được nhận diện từ `TU_LIEU_DI_SAN.LoaiTuLieu` có chữ `video` hoặc đường dẫn có đuôi `.mp4`, `.webm`, `.ogg`. Liên kết video ngoài được mở ở tab mới.
=======
# csn-da24ttc-tonguyenhoangkhang-sohaodisan-bandoso
>>>>>>> 2d26e7e4abe439b7d2d89a8fe5ceea3a56ec9393
