# Nhập giá hỗ trợ qua Telegram

Khi quản lý bấm **💰 Hỗ trợ giá**, bot gửi ForceReply cho đơn tương ứng. Trả lời prompt theo mẫu:

```text
22500000 | Ghi chú (không bắt buộc)
```

Phần ghi chú có thể bỏ qua:

```text
22500000
```

Webhook ghép câu trả lời với pending action theo `chat_id` và `reply_to_message.message_id`, sau đó xác minh Telegram user ID đúng người được cấp prompt. Prompt phải còn hạn 15 phút, chưa consumed; nhân viên vẫn phải active, liên kết Telegram đã xác minh và có quyền `trade_in.support_price`.

Giá phải là số nguyên dương, tối đa `1,000,000,000,000`. Giá rỗng, số âm, số 0, số thập phân, sai định dạng hoặc ghi chú quá 1.000 ký tự đều bị từ chối. Khi sai định dạng, bot gửi lại ForceReply mới và cập nhật prompt message ID; pending action vẫn chưa consumed để người dùng nhập lại.

Khi dữ liệu hợp lệ, `TelegramPriceReplyService` gọi `TradeInPriceSupportService` trong transaction khóa pending action. Giá hỗ trợ, lịch sử giá và trạng thái consumed được commit cùng nhau. Webhook lặp lại không thể ghi thêm lần hỗ trợ cho prompt đó. Telegram reply lỗi sau commit không rollback giá đã lưu.
