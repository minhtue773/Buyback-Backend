# Thông báo đơn mới qua Telegram

Sau khi `TradeInOrderService` commit việc tạo đơn và phát `TradeInOrderCreated`, event listener đẩy `SendNewTradeInOrderTelegramNotification` vào queue. Job gửi đến group trong `TELEGRAM_GROUP_CHAT_ID`; lỗi Telegram không thể rollback đơn.

Thông báo đọc snapshot phiếu thu đã gửi cùng yêu cầu tạo đơn: tên nguồn giá, tỷ lệ thu, khoản trừ, giá tạm tính, ghi chú và tên chi nhánh. Tên nhân viên luôn lấy từ tài khoản đang đăng nhập; dữ liệu hiển thị được escape trước khi gửi với Telegram HTML. Khi có ảnh, Telegram hiển thị ảnh hoặc album trước nội dung phiếu. Một ảnh mang nút **💰 Hỗ trợ giá** cùng caption; album có một tin nhắn nút riêng. Nếu không gửi snapshot receipt (các client cũ), job tiếp tục gửi thông tin đơn rút gọn.

`POST /api/trade-in-orders` nhận `multipart/form-data` khi có ảnh. Các trường receipt dùng dạng `receipt[source_label]`, `receipt[price_label]`, `receipt[starting_price]`, `receipt[rate]`, `receipt[rate_amount]`, `receipt[deductions][0][label]`, `receipt[deductions][0][amount]`, `receipt[battery]`, `receipt[battery_upgrade_threshold]`, `receipt[final_price]`, `receipt[customer_note]` và `receipt[branch_name]`. Có thể gửi tối đa 6 ảnh JPG, PNG hoặc WebP, mỗi ảnh tối đa 10 MB, trong các part `photos[]`. Backend so khớp giá gốc với quote PKD và kiểm tra phép tính tỷ lệ, tổng khấu trừ trước khi lưu. Ảnh được lưu trên private disk, không trả đường dẫn nội bộ trong API response.

`notification_logs` lưu payload, chat ID, message ID, số lần thử, trạng thái (`pending`, `sending`, `sent`, `failed`) và thời điểm gửi. Idempotency key có dạng `trade-in-order:{order_id}:telegram:new-order`; job tránh gửi lại log đã `sent`, đồng thời có retry với backoff 10, 60 và 180 giây. Lỗi lưu trong log là thông báo chung, không lưu provider response hay token.

Khi quản lý bấm nút, webhook kiểm tra callback data đúng mẫu `support_price:{order_id}`, xác minh đúng group/đơn và Telegram account đã xác minh, active, có quyền hỗ trợ giá. Bot trả lời callback trước rồi mới gửi ForceReply. `telegram_pending_actions` lưu Telegram user ID, chat, prompt message ID và thời hạn 15 phút để ghép phản hồi nhập giá theo hướng dẫn tại [telegram-price-reply.md](telegram-price-reply.md).

Sau khi giá hỗ trợ commit, job riêng chỉnh sửa message đơn ban đầu bằng `editMessageText` hoặc `editMessageCaption` nếu message có ảnh. `edit_status`, `edit_attempts`, `edit_error`, `edited_at` theo dõi thao tác chỉnh sửa độc lập với trạng thái gửi ban đầu. Job retry 5 lần với backoff; hỗ trợ giá trong database không rollback khi Telegram không phản hồi.

Đặt queue worker chạy trong môi trường triển khai, ví dụ `php artisan queue:work`. Cần cấu hình `TELEGRAM_BOT_TOKEN`, `TELEGRAM_GROUP_CHAT_ID`, `MTBUYBACK_WEB_URL` và queue backend trước khi bật gửi thật. Có thể đổi queue connection bằng `QUEUE_CONNECTION`.
