# Xác thực API

Backend sử dụng Laravel Sanctum personal access token. Frontend hiện tại gọi Laravel từ Next.js Server Actions và giữ bearer token trong cookie `httpOnly`; API không trả token cho component chạy trên browser. Lựa chọn này giữ tương thích với cách frontend đang vận hành. Nếu sau này chuyển sang gọi API trực tiếp từ browser, cần cấu hình Sanctum SPA cookie, domain, CORS và CSRF theo topology triển khai trước khi đổi client.

## Endpoint

- `POST /api/auth/login`: nhận `email`, `password` và `device_name` tùy chọn; trả `data.access_token`, `data.token_type` và `data.user`.
- `GET /api/auth/me`: cần `Authorization: Bearer <token>`; trả user trong `data.user`.
- `POST /api/auth/logout`: cần bearer token; thu hồi token hiện tại.
- `GET /api/user` vẫn được giữ để tương thích với route khởi tạo Sanctum; yêu cầu bearer token.

Đăng nhập bị giới hạn 5 lần/phút trên mỗi IP. Mật khẩu sai trả lỗi validation chung, không tiết lộ email có tồn tại hay không. Sanctum lưu hash token trong `personal_access_tokens`; chỉ giá trị token thô được trả đúng một lần khi đăng nhập.

Tài khoản `is_active = false` bị từ chối đăng nhập với HTTP 403 và bị chặn ở các endpoint API đã xác thực. Các route nghiệp vụ cần áp dụng middleware `permission:<permission-name>` hoặc Laravel policy; thao tác với đơn phải kiểm tra quyền trên từng bản ghi.

## Frontend

Đặt `API_BACKEND_URL` trong môi trường runtime của Next.js Server Actions, ví dụ địa chỉ Laravel kèm `/api`. Không dùng `NEXT_PUBLIC_*` cho backend credentials. Cookie token phải tiếp tục là `httpOnly`, `secure` trong production, `sameSite=lax` và `path=/`. Không lưu token trong localStorage hoặc gửi token xuống client component.

## Cấp tài khoản

Chưa có endpoint đăng ký công khai. Tạo user qua quy trình quản trị tin cậy cho tới khi Task 03 và Task 26 triển khai quản lý nhân viên. Không cấp quyền dựa trên dữ liệu do người đăng nhập tự gửi.
