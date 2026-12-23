# Báo cáo khảo sát triển khai MTBUYBACK

Ngày khảo sát: 23/12/2026

## Hiện trạng repository

- Backend nằm trong `backend/`, là Laravel Framework **13.49.0**, chạy trên PHP 8.4 theo cấu hình dự án. Sanctum **4.5.0** đã có trong Composer; Pest **5.5.0** là runner test. Không cần đổi framework hoặc thêm dependency để bắt đầu phần API.
- Frontend nằm trong repository riêng `IMEIWEB/`, dùng Next.js **16.2.12**, React **19.2.4**, TypeScript và App Router. Package manager hiện có `package-lock.json`; các lệnh là `npm run dev`, `npm run lint`, `npm run build`.
- Backend hiện dùng SQLite theo `.env.example`, queue và session database. Không có cấu hình PKD hay Telegram trong `.env.example`. Không ghi hoặc đọc giá trị secret từ `.env` trong báo cáo này.
- Backend mới chỉ có migration users/session/password reset, cache, jobs và personal access tokens. `User` chưa dùng `HasApiTokens`, chưa có role/permission, migration nghiệp vụ, service hay controller MTBUYBACK.
- API hiện chỉ có `GET /api/user` yêu cầu `auth:sanctum`. Chưa có endpoint đăng nhập/đăng xuất, PKD, đơn thu mua hay webhook.
- Frontend hiện có màn hình thu mua và dữ liệu danh mục/bảng giá cục bộ trong `src/lib/seeds/`; có API route Next gửi Telegram trực tiếp. Đây là luồng hiện tại cần chuyển dần sang Laravel để đáp ứng quy tắc backend làm nguồn nghiệp vụ, không được để browser/Next gọi PKD trực tiếp và Telegram phải qua queue Laravel.
- Chưa tìm thấy tài liệu đặc tả PKD API, base URL, cách xác thực, cấu trúc catalog/quote hoặc mapping giữa các trường trong dữ liệu cục bộ và API PKD. Vì vậy tích hợp PKD thực không thể được xác nhận cho tới khi có đặc tả và cấu hình môi trường.

## Kiểm tra đã chạy

- `php artisan --version` — Laravel Framework 13.49.0.
- `composer show --direct` — xác nhận phiên bản package như trên.
- `php artisan route:list --path=api` — hiện chỉ liệt kê `GET api/user`.
- `php artisan test --compact` — đạt, 2 tests, 2 assertions.

## Cách chạy hiện tại

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Chạy test: `php artisan test --compact`. Chạy queue worker: `php artisan queue:work` (sau khi cấu hình queue phù hợp).

### Frontend

```bash
cd IMEIWEB
npm ci
npm run dev
```

Lint bằng `npm run lint`; build bằng `npm run build`.

## Điều chỉnh thứ tự tích hợp

1. Giữ Laravel 13 và Sanctum 4; không hạ cấp về Laravel 12.
2. Hoàn thành nền tảng auth, schema, model và permission trong backend trước khi nối frontend.
3. Tạo lớp PKD backend sau khi xác định được hợp đồng API; không dùng seed hiện tại làm nguồn giá chính thức hoặc fallback khi PKD lỗi.
4. Dời việc tạo đơn, lưu snapshot và gửi thông báo sang Laravel; frontend gọi API backend. Giữ các màn hình Next hiện có và chuyển từng luồng để không phá trang khác.
5. Thiết kế đăng nhập Sanctum theo domain/deployment thực tế. Hiện chưa có thông tin domain triển khai, nên cần chọn cookie/session hay bearer token sau khi xác nhận topology; không suy đoán cơ chế lưu token phía frontend.
6. Các hạng mục còn thiếu trong backend gần như toàn bộ Task 02–20; frontend hiện tại chưa đáp ứng Task 21–26. Task 09 và các luồng phụ thuộc catalog/giá PKD cần đặc tả PKD. Cấu hình Telegram/webhook thực tế cần bot, group và URL triển khai nhưng automated test có thể dùng fake.

## Rủi ro và thông tin còn thiếu

- Không có tài liệu PKD API hoặc endpoint/schema mẫu. Không thể viết adapter đúng hoặc kiểm chứng quote/catalog nếu thiếu hợp đồng API.
- Chưa có deployment topology/domain giữa Next.js và Laravel; ảnh hưởng cấu hình Sanctum cookie/CORS/CSRF.
- `.env.example` hiện chưa khai báo biến PKD/Telegram. Cần bổ sung tên biến không có giá trị secret khi hợp đồng tích hợp được chốt.
- Dữ liệu bảng giá seed ở frontend chứa nội dung nghiệp vụ cũ. Cần coi đây là dữ liệu legacy cần đối chiếu, không tự import thành nguồn giá độc lập.
