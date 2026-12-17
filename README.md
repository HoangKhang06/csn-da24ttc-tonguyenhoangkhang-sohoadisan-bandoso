# Nền tảng số hóa di sản văn hóa tích hợp bản đồ số (Di sản Vĩnh Long)

Đồ án Cơ sở ngành — Trường Đại học Trà Vinh.  
Hệ thống web hỗ trợ số hóa, tra cứu, quản lý thông tin di sản văn hóa, sự kiện/lễ hội tại tỉnh Vĩnh Long và tích hợp bản đồ số trực quan (Leaflet/OpenStreetMap & định tuyến OSRM).

---

## 1. Thông tin tác giả & liên hệ
* **Sinh viên thực hiện:** Tô Nguyễn Hoàng Khang
* **MSSV:** 110124091
* **Lớp:** DA24TTC
* **Email:** khangto1710@gmail.com
* **Số điện thoại:** (Điền số điện thoại của bạn vào đây)
* **GitHub Repository:** `csn-da24ttc-tonguyenhoangkhang-sohoadisan-bandoso`

---

## 2. Cấu trúc thư mục dự án

```text
Di_san_Vinh_Long/
├── README.md                          # Hướng dẫn cài đặt, thông tin đồ án và liên hệ
├── compose.yaml                       # Cấu hình Docker Compose chạy nhanh ở thư mục gốc
├── docker/                            # Tập tin triển khai ứng dụng bằng Docker
│   ├── docker-compose.yml
│   └── dockerfile
├── setup/                             # Tập tin cài đặt CSDL và dữ liệu mẫu (.sql)
│   ├── init.sql                       # Khởi tạo cấu trúc bảng chính
│   ├── seed_124_xa_phuong_vinh_long.sql
│   ├── migration_chu_ky_su_kien.sql
│   ├── migration_dong_bo_csdl.sql
│   ├── migration_mau_su_kien.sql
│   ├── migration_su_kien_doc_lap.sql
│   └── migration_tai_khoan_yeu_thich.sql
├── src/                               # Mã nguồn chính của hệ thống
│   ├── app/
│   │   ├── config.php                 # Cấu hình kết nối CSDL
│   │   └── event_helpers.php          # Hàm xử lý sự kiện
│   └── public/                        # Giao diện người dùng & quản trị (Web Root)
│       ├── index.php                  # Trang chủ & bản đồ số
│       ├── detail.php                 # Trang chi tiết di sản & chỉ đường
│       ├── events.php                 # Trang sự kiện / lễ hội
│       ├── favorites.php              # Danh sách di sản yêu thích
│       ├── favorite_action.php        # Xử lý thêm/xóa yêu thích
│       ├── login.php                  # Đăng nhập dùng chung (Admin & User)
│       ├── register.php               # Đăng ký tài khoản người dùng
│       ├── logout.php                 # Đăng xuất người dùng
│       ├── admin.php                  # Trang quản trị hồ sơ di sản
│       ├── admin_catalog.php          # Quản lý danh mục khu vực/loại hình
│       ├── admin_events.php           # Quản lý sự kiện
│       ├── admin_login.php / admin_logout.php
│       ├── setup_admin.php            # Khởi tạo tài khoản quản trị lần đầu
│       └── assets/                    # CSS và hình ảnh di sản (assets/images/)
├── progress-report/                   # Báo cáo tiến độ hàng tuần (bắt buộc)
└── thesis/                            # Tài liệu báo cáo đồ án (bắt buộc)
    ├── doc/
    │   └── 110124091-bccsn-xdntshdsvhthbds-final.docx
    ├── pdf/
    ├── html/
    ├── abs/                           # Slide thuyết trình, video demo
    └── refs/                          # Tài liệu tham khảo
```

---

## 3. Công nghệ sử dụng
* **Backend:** PHP 8.2
* **Cơ sở dữ liệu:** MySQL 8.0 / 8.4 (Tên CSDL: `disan`)
* **Web Server:** Apache (XAMPP hoặc Docker container)
* **Frontend:** HTML, CSS (`src/public/assets/style.css`), JavaScript
* **Bản đồ & định tuyến:** Leaflet, OpenStreetMap, OSRM

---

## 4. Chức năng đã hoàn thiện
* **Trang chủ & Bản đồ số (`index.php`):**
  * Tìm kiếm theo từ khóa, lọc theo loại hình di sản.
  * Định vị GPS và tìm di sản gần theo bán kính Haversine *(GPS chỉ hoạt động khi người dùng cấp quyền trình duyệt và chạy trên `localhost` hoặc `HTTPS`)*.
  * Bản đồ Leaflet/OpenStreetMap hiển thị marker có biểu tượng theo loại hình; khi chọn địa điểm, marker chuyển sang màu đỏ.
  * Thanh tìm kiếm, bộ lọc, GPS, yêu thích và liên kết tài khoản nằm gọn trên cùng một thanh đầu trang.
* **Trang chi tiết di sản (`detail.php`):**
  * Thanh điều hướng nhanh đến các mục: **Tổng quan**, **Ảnh & video**, **Bản đồ & chỉ đường**, **Tư liệu** và **Nguồn tham khảo**.
  * Tích hợp xem tuyến đường ô tô tham khảo ngay trên website từ vị trí GPS đến di sản bằng Leaflet và dịch vụ định tuyến OSRM (OpenStreetMap). *Cần kết nối Internet; dịch vụ OSRM công cộng có thể giới hạn lưu lượng hoặc tạm thời không phản hồi.*
  * Thư viện ảnh/video thu gọn thành các mục **Tất cả**, **Ảnh**, **Video** (mở xem trong cửa sổ thư viện; video được nhận diện từ `TU_LIEU_DI_SAN.LoaiTuLieu` có chữ `video` hoặc đuôi `.mp4`, `.webm`, `.ogg`, liên kết ngoài mở ở tab mới).
  * Gợi ý di sản trong bán kính **5 km** dưới dạng carousel (hiển thị 4 thẻ trên desktop, 2 thẻ trên tablet, 1 thẻ trên mobile).
* **Tài khoản & Yêu thích:**
  * Đăng nhập dùng chung tại `login.php` (hệ thống tự động phân quyền: tài khoản quản trị chuyển thẳng vào `admin.php`, tài khoản người dùng chuyển về `index.php`).
  * Đăng ký tại `register.php`: chỉ chấp nhận email `@gmail.com`, mật khẩu tối thiểu 6 ký tự và ký tự đầu viết hoa.
  * Lưu và quản lý danh sách di sản yêu thích (`favorites.php`, `favorite_action.php`).
* **Trang quản trị (`admin.php`, `admin_catalog.php`, `admin_events.php`):**
  * Thêm/sửa/xóa hồ sơ di sản, chọn khu vực/loại hình, trạng thái công bố và quản lý sự kiện/lễ hội.

---

## 5. Hướng dẫn cài đặt và chạy chương trình

### Cách 1: Chạy bằng Docker (Khuyên dùng)
1. Cài đặt và mở **Docker Desktop**.
2. Mở Terminal tại thư mục gốc `Di_san_Vinh_Long/` (nơi có `compose.yaml`) và chạy:
   ```bash
   docker compose up -d --build
   ```
   *(Hoặc chạy cấu hình trong thư mục `docker/`: `docker compose -f docker/docker-compose.yml up -d --build`)*
3. Chờ container `db` khởi tạo xong — các file `.sql` trong thư mục `setup/` sẽ tự động được nạp vào CSDL `disan`.
4. Truy cập trên trình duyệt:
   * **Trang chủ:** `http://localhost:8080` *(hoặc `http://localhost:8088` nếu dùng `docker/docker-compose.yml`)*
   * **Trang quản trị:** `http://localhost:8080/admin.php`
   * **phpMyAdmin:** `http://localhost:8081` *(khi dùng `docker/docker-compose.yml`)*
5. Dừng hệ thống:
   ```bash
   docker compose down
   ```

### Cách 2: Chạy bằng XAMPP (Windows)
1. Copy thư mục `Di_san_Vinh_Long` vào `C:\xampp\htdocs\`.
2. Mở **XAMPP Control Panel**, nhấn **Start** cho **Apache** và **MySQL**.
3. Mở **phpMyAdmin** tại `http://localhost/phpmyadmin`:
   * Tạo mới cơ sở dữ liệu tên **`disan`** (bảng mã `utf8mb4_unicode_ci`).
   * Vào tab **Import**, nạp file `setup/init.sql` trước, sau đó nạp `setup/seed_124_xa_phuong_vinh_long.sql`.
   * Với database đã có sẵn dữ liệu cũ, sao lưu (Export) trước rồi mới chạy các file `setup/migration_*.sql` tương ứng (không chạy lặp lại migration).
4. Kiểm tra lại thông tin kết nối MySQL trong `src/app/config.php` (mặc định XAMPP: host `localhost`, user `root`, mật khẩu để trống).
5. Truy cập trang web tại: `http://localhost/Di_san_Vinh_Long/src/public/`

---

## 6. Lưu ý về Database & Tài khoản quản trị
* **Database:** MySQL chạy trong container `db`, tên CSDL là `disan`. Cấu trúc bảng được khởi tạo lần đầu từ `setup/init.sql`. MySQL chỉ tự chạy init khi volume dữ liệu còn mới; nếu muốn tạo lại database từ đầu (**sẽ xóa toàn bộ dữ liệu cũ**), dùng `docker compose down -v` rồi `docker compose up -d --build`.
* **Khởi tạo tài khoản quản trị:** Khi bảng `TAI_KHOAN_QUAN_TRI` chưa có tài khoản, mở `http://localhost/Di_san_Vinh_Long/src/public/setup_admin.php` (hoặc `http://localhost:8080/setup_admin.php` với Docker) một lần để tạo tài khoản quản trị đầu tiên theo email đã cấu hình trong file. **Sau khi tạo xong, nên xóa ngay file `src/public/setup_admin.php`.**
* **Không sử dụng** file `migration_nguon_hinh_anh.sql` (đã loại bỏ khỏi dự án vì cấu trúc ảnh không cần `MaNguon`).
* Các báo cáo tiến độ hàng tuần sẽ được cập nhật liên tục trong thư mục `progress-report/`.