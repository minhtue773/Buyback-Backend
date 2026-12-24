# PKD mock API backend

Hiện tại hai file dữ liệu PKD được dùng làm nguồn mock tạm thời. Laravel đọc trực tiếp file mỗi request; không cache và không fallback sang dữ liệu cũ nếu file lỗi.

## Endpoint

- `GET /api/pkd/catalog` trả nguyên JSON từ `storage/app/pkd/mock/may.json`.
- `GET /api/pkd/trade-in-rules` trả nguyên JSON từ `storage/app/pkd/mock/thu-cu.json`.

Hai endpoint mock này không yêu cầu đăng nhập. Nếu file không tồn tại, không đọc được, JSON sai cú pháp hoặc không có cấu trúc root mong đợi, API trả HTTP 503 cùng thông báo chung, không trả đường dẫn nội bộ.

## Thay dữ liệu mock

Giữ file catalog theo cấu trúc `bg.sp`, `bg.tab`, `anh`; file quy tắc thu mua theo `tc.may`, `tc.ipad.dong`, `tc.macbook.dong`, `tc.cu.dong` và `tc.moi.dong`. Cấu hình đường dẫn nằm trong `config/services.php`.

Các endpoint này chỉ mô phỏng hai bộ dữ liệu local hiện có. Chúng chưa gọi máy chủ PKD và chưa xác thực response qua hợp đồng HTTP PKD. Trong lúc dùng mock, `PkdApiService::quote()` đọc `may.json`, xác minh đúng thiết bị/dung lượng/màu và trả giá niêm yết được chọn làm `quoted_price` cùng snapshot.

Giá niêm yết này là giá tham khảo trong catalog, không phải giá thu mua cuối đã tính theo mọi quy tắc trong `thu-cu.json`. `supported_price` vẫn do luồng hỗ trợ giá quản lý quyết định. Khi có API quote chính thức, thay logic mock bằng request PKD và giữ nguyên yêu cầu snapshot/không fallback giá cũ.
