# Liên kết Telegram với tài khoản nhân viên

## Quy trình

1. Nhân viên đăng nhập website bằng tài khoản đang hoạt động và gửi `POST /api/telegram/link-requests` với `telegram_user_id` và `username` tùy chọn. Telegram user ID là định danh; username chỉ dùng để tham khảo vì có thể thay đổi.
2. Yêu cầu được lưu ở trạng thái chờ duyệt (`is_verified=false`, `linked_at=null`). Mỗi nhân viên và mỗi Telegram user ID chỉ có thể có một yêu cầu/liên kết nhờ unique constraint ở database.
3. Admin xác minh nhân viên sở hữu Telegram ID qua một kênh nội bộ đáng tin cậy, rồi duyệt bằng `POST /api/telegram/link-requests/{id}/approve`. Admin cần `employee.update`; danh sách chờ duyệt yêu cầu `employee.view`.
4. Chỉ sau khi admin duyệt, account mới có `is_verified=true` và `linked_at`. Nhân viên inactive không thể yêu cầu liên kết; yêu cầu của người đã inactive cũng không thể được duyệt.

Không duyệt chỉ dựa trên username. Admin cần xác nhận ID với đúng nhân viên qua kênh đã biết trước. Account chưa xác minh không được dùng cho thao tác quản lý Telegram; các handler Task 18 trở đi cần kiểm tra `TelegramAccount::isUsableForManagement()`.

## Endpoint

| Method | Endpoint | Quyền |
| --- | --- | --- |
| POST | `/api/telegram/link-requests` | Tài khoản Sanctum đang active |
| GET | `/api/telegram/link-requests` | `employee.view` |
| POST | `/api/telegram/link-requests/{id}/approve` | `employee.update` |

Ví dụ nhân viên gửi yêu cầu:

```json
{
  "telegram_user_id": "123456789",
  "username": "staff_handle"
}
```

API trả `202 Accepted` và `is_verified=false`. Không cho client tự gửi `user_id`, `is_verified` hoặc `linked_at`.
