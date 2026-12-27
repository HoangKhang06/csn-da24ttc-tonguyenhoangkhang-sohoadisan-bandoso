# Nền tảng số hóa di sản văn hóa tích hợp bản đồ số – Di sản Vĩnh Long

> Đồ án Cơ sở ngành – Đại học Trà Vinh  
> Hệ thống web hỗ trợ số hóa, tra cứu và quản lý thông tin di sản văn hóa, sự kiện/lễ hội tại tỉnh Vĩnh Long, tích hợp bản đồ số trực quan.

## 1. Giới thiệu

**Di sản Vĩnh Long** là nền tảng web hỗ trợ lưu trữ, quản lý và giới thiệu thông tin về các di sản văn hóa, địa điểm và sự kiện/lễ hội trên địa bàn tỉnh Vĩnh Long. Hệ thống kết hợp bản đồ số để người dùng tra cứu vị trí, khám phá địa điểm và tham khảo tuyến đường ngay trên website.

## 2. Thông tin đồ án

| Nội dung | Thông tin |
|---|---|
| Sinh viên thực hiện | Tô Nguyễn Hoàng Khang |
| MSSV | 110124091 |
| Lớp | DA24TTC |
| Trường | Đại học Trà Vinh |
| Đồ án | Cơ sở ngành |
| GitHub | `csn-da24ttc-tonguyenhoangkhang-sohoadisan-bandoso` |

## 3. Chức năng chính

### 3.1. Trang chủ và bản đồ số
- Hiển thị các địa điểm di sản trên bản đồ Leaflet/OpenStreetMap.
- Tìm kiếm di sản theo từ khóa và lọc theo loại hình.
- Hiển thị thông tin địa điểm qua các dấu vị trí trên bản đồ.
- Hỗ trợ định vị GPS và tìm các di sản ở gần vị trí người dùng theo khoảng cách Haversine.
- Hỗ trợ truy cập trang chi tiết và danh sách di sản yêu thích.

### 3.2. Trang chi tiết di sản
- Hiển thị thông tin tổng quan, hình ảnh, video, tư liệu và nguồn tham khảo.
- Có các liên kết điều hướng nhanh đến từng phần nội dung.
- Hiển thị vị trí di sản trên bản đồ.
- Hỗ trợ tham khảo tuyến đường ô tô từ vị trí GPS của người dùng đến di sản thông qua OSRM.
- Gợi ý các di sản trong bán kính 5 km.

### 3.3. Tài khoản và danh sách yêu thích
- Đăng ký, đăng nhập và đăng xuất tài khoản người dùng.
- Phân quyền truy cập giữa tài khoản quản trị và tài khoản người dùng.
- Thêm hoặc xóa di sản khỏi danh sách yêu thích.
- Xem danh sách các di sản đã lưu.

### 3.4. Quản trị hệ thống
- Thêm, sửa và xóa hồ sơ di sản.
- Quản lý khu vực và loại hình di sản.
- Quản lý hình ảnh, tư liệu và thông tin liên quan theo các chức năng được triển khai.
- Quản lý sự kiện và lễ hội.
- Theo dõi trạng thái công bố của hồ sơ di sản.

## 4. Công nghệ sử dụng

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.2 |
| Cơ sở dữ liệu | MySQL 8.0 / 8.4 |
| Web server | Apache |
| Frontend | HTML, CSS, JavaScript |
| Bản đồ số | Leaflet, OpenStreetMap |
| Định tuyến | OSRM |
| Môi trường triển khai | Docker Compose hoặc XAMPP |

## 5. Cấu trúc thư mục

```text
Di_san_Vinh_Long/
├── README.md
├── compose.yaml
├── docker/
│   ├── docker-compose.yml
│   └── dockerfile
├── setup/
│   ├── init.sql
│   ├── seed_124_xa_phuong_vinh_long.sql
│   └── migration_*.sql
├── src/
│   ├── app/
│   │   ├── config.php
│   │   └── event_helpers.php
│   └── public/
│       ├── index.php
│       ├── detail.php
│       ├── events.php
│       ├── favorites.php
│       ├── favorite_action.php
│       ├── login.php
│       ├── register.php
│       ├── logout.php
│       ├── admin.php
│       ├── admin_catalog.php
│       ├── admin_events.php
│       ├── setup_admin.php
│       └── assets/
├── progress-report/
└── thesis/
    ├── doc/
    ├── pdf/
    ├── html/
    ├── abs/
    └── refs/
```

## 6. Cài đặt và chạy chương trình

### Cách 1: Sử dụng Docker Compose

**Yêu cầu:** Docker Desktop đã được cài đặt và đang chạy.

1. Tải hoặc clone repository về máy.
2. Mở Terminal tại thư mục gốc dự án, nơi chứa `compose.yaml`.
3. Khởi động hệ thống:

   ```bash
   docker compose up -d --build
   ```

4. Chờ các container khởi động và cơ sở dữ liệu hoàn tất quá trình khởi tạo.
5. Truy cập website:

   - Trang chủ: `http://localhost:8080`
   - Trang quản trị: `http://localhost:8080/admin.php`

Nếu sử dụng cấu hình `docker/docker-compose.yml` thay vì `compose.yaml` ở thư mục gốc, chạy:

```bash
docker compose -f docker/docker-compose.yml up -d --build
```

Theo cấu hình trong README hiện tại, website dùng cổng `8088` và phpMyAdmin dùng cổng `8081` khi chạy theo cấu hình này.

Dừng hệ thống:

```bash
docker compose down
```

### Cách 2: Sử dụng XAMPP trên Windows

**Yêu cầu:** XAMPP có Apache, PHP và MySQL.

1. Đặt thư mục dự án vào `C:\xampp\htdocs\Di_san_Vinh_Long`.
2. Mở XAMPP Control Panel và khởi động **Apache** cùng **MySQL**.
3. Mở phpMyAdmin tại `http://localhost/phpmyadmin`.
4. Tạo cơ sở dữ liệu tên `disan`, sử dụng bộ mã `utf8mb4_unicode_ci`.
5. Import các tập tin SQL trong thư mục `setup/` theo thứ tự:
   - `init.sql`
   - `seed_124_xa_phuong_vinh_long.sql`
   - Các tập tin migration tương ứng nếu cơ sở dữ liệu cần cập nhật.
6. Kiểm tra thông tin kết nối trong `src/app/config.php`.
7. Truy cập:

   `http://localhost/Di_san_Vinh_Long/src/public/`

> **Lưu ý:** Nếu cơ sở dữ liệu đã có dữ liệu, hãy sao lưu trước khi chạy migration. Không chạy lặp lại các migration nếu chưa kiểm tra nội dung và trạng thái cơ sở dữ liệu.

## 7. Cơ sở dữ liệu và tài khoản quản trị

- Tên cơ sở dữ liệu: `disan`.
- Hệ quản trị cơ sở dữ liệu: MySQL.
- Cấu trúc ban đầu được khởi tạo từ `setup/init.sql`.
- Với Docker, các tập tin SQL khởi tạo chỉ được tự động nạp khi volume cơ sở dữ liệu được tạo mới.
- Muốn tạo lại dữ liệu Docker từ đầu có thể dùng:

  ```bash
  docker compose down -v
  docker compose up -d --build
  ```

  **Cảnh báo:** Lệnh `docker compose down -v` xóa volume, đồng nghĩa dữ liệu cơ sở dữ liệu đang lưu trong volume sẽ bị xóa.

Nếu hệ thống chưa có tài khoản quản trị, có thể sử dụng trang khởi tạo quản trị theo cấu hình dự án:

- XAMPP: `http://localhost/Di_san_Vinh_Long/src/public/setup_admin.php`
- Docker: `http://localhost:8080/setup_admin.php`

Sau khi tạo tài khoản quản trị thành công, nên xóa hoặc vô hiệu hóa `setup_admin.php` để tránh việc khởi tạo tài khoản ngoài ý muốn.

## 8. Lưu ý khi sử dụng

- GPS yêu cầu người dùng cấp quyền truy cập vị trí cho trình duyệt. Geolocation thường chỉ hoạt động trên `localhost` hoặc website sử dụng HTTPS.
- Bản đồ nền OpenStreetMap và dịch vụ định tuyến OSRM cần kết nối Internet.
- Dịch vụ OSRM công cộng có thể giới hạn lưu lượng hoặc tạm thời không phản hồi.
- Không đưa mật khẩu, thông tin kết nối cơ sở dữ liệu hoặc tập tin `.env` chứa thông tin bí mật lên repository công khai.
- Nên sao lưu cơ sở dữ liệu trước khi cập nhật cấu trúc hoặc dữ liệu.

## 9. Tài liệu đồ án

Các tài liệu phục vụ quá trình thực hiện và trình bày đồ án được sắp xếp trong thư mục `thesis/`:

- `doc/`: Báo cáo đồ án.
- `pdf/`: Báo cáo định dạng PDF.
- `html/`: Tài liệu HTML (nếu có).
- `abs/`: Tài liệu trình bày, slide và video demo.
- `refs/`: Tài liệu tham khảo.

Báo cáo tiến độ được lưu trong thư mục `progress-report/`.

## 10. Tác giả

**Tô Nguyễn Hoàng Khang**  
Lớp: DA24TTC – Đại học Trà Vinh  
Email: `khangto1710@gmail.com`

---

*Đồ án được thực hiện với mục tiêu ứng dụng công nghệ web và bản đồ số vào việc số hóa, lưu trữ, tra cứu và quảng bá giá trị di sản văn hóa tại tỉnh Vĩnh Long.*
