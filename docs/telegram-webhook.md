# Cấu hình Telegram Bot webhook

## Cấu hình bot

1. Mở Telegram và tạo bot bằng `@BotFather` với lệnh `/newbot`. Giữ kín bot token.
2. Thêm bot vào group thu mua. Để lấy ID group, hãy gửi lệnh như `/start@ten_bot_cua_ban` hoặc cấp quyền quản trị cho bot để bot nhận được cập nhật đó. Luồng hỗ trợ giá sau này dùng ForceReply, hoạt động với chế độ riêng tư mặc định của Telegram; không cần tắt chế độ này.
3. Sao chép `.env.example` thành `.env` và đặt `APP_URL` thành domain HTTPS công khai của Laravel. Đặt `TELEGRAM_BOT_TOKEN` bằng token lấy từ BotFather.
4. Tạo giá trị ngẫu nhiên cho `TELEGRAM_WEBHOOK_SECRET`, dài từ 1 đến 256 ký tự và chỉ dùng chữ cái, chữ số, `_` hoặc `-`. Secret này khác bot token. Điền `TELEGRAM_GROUP_CHAT_ID` sau bước tiếp theo.
5. Gửi lệnh group ở bước 2 rồi chạy `php artisan telegram:groups:list`. Chép ID của dòng có loại `group` hoặc `supergroup` vào `TELEGRAM_GROUP_CHAT_ID`. Lệnh chỉ in chat ID, không in bot token hoặc nội dung tin nhắn. Lệnh dùng `getUpdates`, vì vậy cần chạy trước khi đăng ký webhook; Telegram không cho dùng polling đồng thời với webhook.
6. Nếu ứng dụng đang cache cấu hình, chạy `php artisan config:clear`, sau đó chạy `php artisan telegram:webhook:set`. Lệnh đăng ký `https://{APP_URL}/api/telegram/webhook` với Telegram và cấu hình secret header. `APP_URL` phải là URL HTTPS công khai.

Không commit file `.env`, gửi bot token vào ticket/chat hoặc đưa token vào URL công khai. Nếu token bị lộ, hãy thu hồi token qua BotFather rồi cập nhật secret trên môi trường triển khai.

## Cách webhook hoạt động

Telegram gửi `POST /api/telegram/webhook` kèm header `X-Telegram-Bot-Api-Secret-Token`. Endpoint so sánh header theo cách chống rò rỉ thời gian, kiểm tra định dạng update và chỉ nhận update có chat ID trùng với `TELEGRAM_GROUP_CHAT_ID`.

- Thiếu cấu hình phía server: trả `503`.
- Secret hoặc group không hợp lệ: trả `403`.
- Update sai định dạng: trả `422`.

Endpoint không ghi request body hoặc secret header vào log. Callback nút hỗ trợ giá được kiểm tra theo callback ID, đúng group, đúng đơn, Telegram account đã xác minh, nhân viên active và permission `trade_in.support_price`. Callback hợp lệ được trả lời trước khi bot gửi prompt ForceReply; prompt tạo pending action hết hạn sau 15 phút. Callback lặp không tạo prompt lần nữa. Xem thêm [telegram-notifications.md](telegram-notifications.md).

`TelegramBotApiClient` đọc `TELEGRAM_BOT_TOKEN` từ Laravel config và cung cấp các phương thức `sendMessage`, `answerCallbackQuery`, `setWebhook` và `getUpdates`. Khi Telegram API lỗi, client ném exception chung, không ghi response body hoặc URL có chứa token vào log.

Tài liệu Telegram: [Bot API webhook và secret token](https://core.telegram.org/bots/api#setwebhook), [chế độ riêng tư trong group](https://core.telegram.org/bots/features#privacy-mode).
