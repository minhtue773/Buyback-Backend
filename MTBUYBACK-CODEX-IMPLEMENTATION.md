# MTBUYBACK --- Kế hoạch triển khai theo từng việc cho Codex

> Mục tiêu: triển khai hệ thống thu mua điện thoại MTBUYBACK cho Minh
> Tuan Mobile. Backend: Laravel 13 + MySQL 8 + Sanctum + Redis/Queue.
> Frontend: Next.js/React hiện có. Tích hợp: PKD API và Telegram Bot.
>
> **Cách dùng:** giao Codex thực hiện lần lượt từng Task theo thứ tự.
> Mỗi Task phải hoàn thành, chạy kiểm thử và báo cáo file đã tạo/sửa
> trước khi chuyển sang Task tiếp theo. Không tự ý làm gộp nhiều Task.

---

## 0. Quy tắc dự án bắt buộc

1.  Trước khi sửa code, đọc cấu trúc repository, `README`,
    `composer.json`, `package.json`, cấu hình môi trường và các
    convention hiện có.
2.  Không tự ý thay framework, phiên bản package, kiến trúc hoặc format
    code hiện tại.
3.  Laravel là nơi xử lý nghiệp vụ và lưu dữ liệu. Next.js chỉ gọi API
    Laravel.
4.  Không gọi PKD API trực tiếp từ frontend. PKD credentials chỉ được
    lưu trong `.env` backend.
5.  PKD là nguồn dữ liệu chuẩn cho danh mục thiết bị, phiên bản, tình
    trạng và giá tham khảo. Không tạo màn hình quản lý bảng giá riêng và
    không lưu một bản sao có thể chỉnh sửa như nguồn giá độc lập.
6.  Giá PKD phải được lưu thành snapshot tại thời điểm tạo đơn để giữ
    lịch sử. Không tự dùng giá cũ khi PKD lỗi; trả lỗi rõ ràng.
7.  Một đơn thu mua tương ứng với một điện thoại.
8.  Tên và số điện thoại khách hàng là tùy chọn.
9.  Mỗi nhân viên có tài khoản riêng. Phân quyền phải được kiểm tra ở
    backend, không chỉ ẩn nút ở frontend.
10. Telegram chỉ dùng để nhận thông báo và thao tác **Hỗ trợ giá**.
    Không triển khai chức năng nhận đơn/claim đơn trên Telegram.
11. Mọi thao tác thay đổi trạng thái, giá hỗ trợ và giá cuối cùng phải
    có lịch sử/audit log.
12. Không hard-delete đơn hàng hoặc lịch sử nghiệp vụ.
13. Các thao tác gửi Telegram phải chạy qua Queue và có cơ chế retry,
    chống gửi trùng.
14. Không ghi token, mật khẩu, API key hoặc dữ liệu nhạy cảm vào log,
    source code hay frontend.
15. Nếu repository hiện tại khác giả định trong tài liệu, dừng ở điểm
    khác biệt, báo cáo và đề xuất cách tương thích; không tự ý phá cấu
    trúc hiện có.

## 1. Luồng nghiệp vụ cần đạt

1.  Nhân viên đăng nhập Website.
2.  Nhân viên tạo đơn thu mua, chọn thiết bị/phiên bản/tình trạng từ dữ
    liệu PKD và nhập thông tin máy.
3.  Backend gọi PKD để lấy giá tham khảo và lưu snapshot vào đơn.
4.  Website tạo đơn thành công; hệ thống gửi thông báo vào Telegram
    group.
5.  Tin nhắn Telegram có nút **💰 Hỗ trợ giá**.
6.  Quản lý đã liên kết tài khoản Telegram với tài khoản nhân viên và có
    quyền `trade_in.support_price` bấm nút.
7.  Bot yêu cầu quản lý trả lời trong group theo định dạng
    `22500000 | Ghi chú (không bắt buộc)`.
8.  Backend xác minh người gửi, group, đơn, quyền, thời hạn prompt và
    trạng thái đơn; sau đó lưu giá hỗ trợ cùng lịch sử.
9.  Bot chỉnh sửa tin nhắn đơn ban đầu để hiển thị giá hỗ trợ, người
    duyệt và ghi chú.
10. Nhân viên phụ trách xem giá hỗ trợ trên Website và báo khách.
11. Nhân viên cập nhật phản hồi khách hàng và tiến trình đơn trên
    Website.
12. Khi hoàn tất, lưu giá thu mua cuối cùng.

## 2. Quy ước giá và trạng thái

### Các loại giá --- không được gộp làm một

- `quoted_price`: giá tham khảo do PKD trả về tại thời điểm tạo đơn.
- `supported_price`: giá quản lý duyệt/hỗ trợ để nhân viên báo khách;
  có thể được điều chỉnh nhiều lần và phải có lịch sử.
- `final_price`: giá thu mua thực tế khi hoàn tất đơn.

### Trạng thái đơn đề xuất

- `pending`: vừa tạo, chờ quản lý hỗ trợ giá.
- `price_supported`: đã có giá hỗ trợ.
- `waiting_customer`: nhân viên đã báo khách, đang chờ phản hồi.
- `customer_accepted`: khách đồng ý.
- `customer_rejected`: khách từ chối.
- `completed`: hoàn tất thu mua.
- `cancelled`: đã hủy.

Phản hồi khách hàng lưu riêng, không dùng thay cho trạng thái đơn:

- `accepted`
- `rejected`
- `negotiating`
- `no_response`

Mọi chuyển trạng thái phải đi qua một service tập trung và kiểm tra
chuyển trạng thái hợp lệ.

---

# PHẦN A --- BACKEND LARAVEL

## Task 01 --- Khảo sát repository và lập báo cáo

**Yêu cầu Codex** - Đọc cấu trúc source hiện tại. - Xác định phiên bản
Laravel/PHP, database, auth, cấu trúc API, frontend và cách chạy test. -
Kiểm tra migration/model/controller/service đã có để tránh tạo trùng. -
Ghi nhận các biến môi trường hiện có nhưng tuyệt đối không in giá trị
secret.

**Đầu ra** - Tạo `docs/implementation-audit.md`. - Báo cáo đề xuất thứ
tự tích hợp phù hợp với repository thực tế.

**Điều kiện hoàn thành** - Không sửa nghiệp vụ hiện tại. - Có hướng dẫn
chạy project và test hiện tại. - Nêu rõ điểm nào trong kế hoạch này cần
điều chỉnh.

## Task 02 --- Cài đặt và cấu hình Sanctum

**Yêu cầu Codex** - Nếu dự án dùng Laravel 12 và chưa cài API auth, sử
dụng `php artisan install:api`. - Kiểm tra migration
`personal_access_tokens`; không tạo bảng trùng. - Cấu hình User model
dùng `Laravel\Sanctum\HasApiTokens`. - Thiết lập API auth phù hợp với
cách frontend đang deploy. - Không tự phát minh cơ chế lưu token ở
frontend; kiểm tra phương án cookie/session hoặc bearer token phù hợp
với cấu hình hiện có.

**Đầu ra** - Cấu hình Sanctum, migration cần thiết và tài liệu auth
trong `docs/authentication.md`.

**Điều kiện hoàn thành** - Đăng nhập, lấy user hiện tại và đăng xuất
hoạt động qua API. - Có test cho request chưa đăng nhập và đã đăng nhập.

## Task 03 --- Tạo migrations nền tảng và phân quyền

**Yêu cầu Codex** Tạo hoặc điều chỉnh migrations theo schema hiện có,
không tạo bảng trùng:

- `roles`
- `permissions`
- `role_permissions`
- Bổ sung `role_id`, `phone`, `is_active`, `last_login_at`,
  `softDeletes` cho `users` nếu chưa có.

Vai trò mặc định: - `admin` - `manager` - `staff`

Các permission tối thiểu: - `dashboard.view` - `trade_in.view` -
`trade_in.view_all` - `trade_in.create` - `trade_in.update` -
`trade_in.cancel` - `trade_in.support_price` -
`trade_in.quote_customer` - `trade_in.update_customer_response` -
`trade_in.complete` - `trade_in.export` - `employee.view` -
`employee.create` - `employee.update` - `report.view` -
`report.export` - `settings.manage`

**Điều kiện hoàn thành** - Migrations chạy được trên database sạch. -
Rollback hoạt động. - Không xóa hoặc làm mất user hiện có. - `role_id`
phải nullable trong giai đoạn chuyển đổi nếu database đã có user.

## Task 04 --- Tạo migrations đơn thu mua và lịch sử

**Yêu cầu Codex** Tạo các bảng nếu chưa tồn tại:

### `trade_in_orders`

Các nhóm trường cần có: - Mã đơn: `order_code`. - Người tạo/phụ trách:
`created_by`, `assigned_to`. - Khách hàng tùy chọn: `customer_name`,
`customer_phone`. - Thông tin PKD: device ID, variant ID và các snapshot
cần thiết. - Thông tin máy: model, storage, color, IMEI/serial nếu
nghiệp vụ yêu cầu. - Giá PKD: `quoted_price` cùng breakdown/snapshot
JSON và thời điểm lấy giá. - Giá hỗ trợ: `supported_price`,
`supported_by`, `supported_at`, `support_note`. - Thông tin báo khách:
`customer_quoted_at`, `customer_response`, `customer_response_note`,
`customer_responded_at`. - Giá cuối: `final_price`. - `status`, ghi chú
nội bộ, lý do hủy và các mốc thời gian vòng đời. - `idempotency_key`,
timestamps, soft deletes.

### Các bảng lịch sử

- `trade_in_status_logs`
- `trade_in_notes`
- `trade_in_price_support_logs`

`trade_in_price_support_logs` phải lưu mỗi lần hỗ trợ/điều chỉnh giá,
gồm order, người duyệt, giá tham khảo tại thời điểm duyệt, giá hỗ trợ,
ghi chú và thời gian.

**Điều kiện hoàn thành** - Có foreign key, index và unique constraint
hợp lý. - Giá tiền dùng kiểu decimal/integer phù hợp, không dùng
float. - Migrations chạy/rollback được. - Không lưu token Telegram trong
các bảng nghiệp vụ.

## Task 05 --- Tạo migrations Telegram và notification

Tạo các bảng nếu chưa có:

### `telegram_accounts`

- `user_id` unique
- `telegram_user_id` unique
- `username` nullable
- `is_verified`
- `linked_at`

### `telegram_pending_actions`

- `order_id`
- `telegram_user_id`
- `chat_id`
- `prompt_message_id`
- `action`
- `expires_at`
- `consumed_at`
- unique phù hợp cho `chat_id` + `prompt_message_id`

### `telegram_callback_logs`

- `callback_query_id` unique
- Telegram user/chat/message IDs
- order/action
- trạng thái xử lý và lỗi nếu có
- thời gian tạo

### `notification_logs`

- `order_id`
- channel
- `notification_type`: `new_order`, `price_supported`,
  `status_changed`
- `chat_id`, `message_id`, payload
- trạng thái `pending` / `sent` / `failed`
- attempts, `idempotency_key`, error, `sent_at`

**Điều kiện hoàn thành** - Có index/unique chống xử lý trùng. - Không
lưu bot token trong database. - Có migration test hoặc kiểm tra
migration sạch.

## Task 06 --- Tạo Models, relationships, casts và factories

**Yêu cầu Codex** - Tạo model cho các bảng mới. - Khai báo relationships
rõ ràng. - Khai báo casts cho decimal, boolean, datetime, JSON/array và
enum nếu dự án sử dụng. - Dùng mass-assignment an toàn (`fillable` hoặc
`guarded` có chủ đích). - Tạo factories cho dữ liệu test. - Không đưa
logic nghiệp vụ phức tạp vào model.

**Điều kiện hoàn thành** - Có test cho các relationship quan trọng. -
Không có N+1 rõ ràng trong các query mẫu. - Factory tạo được dữ liệu hợp
lệ.

## Task 07 --- Seed roles và permissions

**Yêu cầu Codex** - Tạo seeders idempotent cho roles, permissions và
role-permission mapping. - `admin` có toàn quyền. - `manager` có quyền
xem/quản lý đơn và `trade_in.support_price`. - `staff` tạo/xem đơn theo
phạm vi được phép, báo khách và cập nhật phản hồi theo quyền. - Không tự
gán tất cả user hiện có thành admin. - Tài khoản admin đầu tiên phải
được tạo theo cơ chế an toàn của dự án, không hardcode mật khẩu
production.

**Điều kiện hoàn thành** - Chạy seeder nhiều lần không tạo bản ghi
trùng. - Có tài liệu cách cấp vai trò cho user.

## Task 08 --- Xây dựng Authorization/Policies

**Yêu cầu Codex** - Tạo middleware/policy kiểm tra permission phía
backend. - Staff chỉ xem đơn do mình tạo hoặc được giao, trừ khi có
`trade_in.view_all`. - Manager/admin xem theo quyền. - Chỉ người có
`trade_in.support_price` được hỗ trợ giá. - Kiểm tra quyền cho từng
endpoint, không dựa vào frontend. - Tài khoản inactive không được thực
hiện thao tác.

**Điều kiện hoàn thành** - Có feature tests cho staff, manager, admin và
user chưa được cấp quyền. - Trả HTTP 403 khi không đủ quyền.

## Task 09 --- Tích hợp PKD API ở backend

**Yêu cầu Codex** - Đọc tài liệu PKD API và kiểm tra cách tích hợp hiện
có trước khi viết. - Tạo lớp tách biệt, ví dụ `PkdApiService`, DTO,
exception và service lấy giá. - Cấu hình base URL/credentials trong
`.env` và `config/services.php`. - Có timeout, xử lý lỗi HTTP, validate
response và log an toàn. - Không để frontend gọi PKD trực tiếp. - Không
tạo module quản lý bảng giá riêng. - Khi PKD lỗi, trả lỗi rõ ràng; không
âm thầm dùng giá cũ. - Lưu snapshot dữ liệu/giá PKD vào đơn để giữ lịch
sử.

**Điều kiện hoàn thành** - Có test mock HTTP cho thành công, dữ liệu
sai, timeout và lỗi API. - Không cần credentials thật để chạy test. -
Không có secret trong log hoặc response API.

## Task 10 --- Xây dựng service tạo đơn thu mua

**Yêu cầu Codex** - Tạo `TradeInOrderService` hoặc cấu trúc tương
đương. - Validate dữ liệu đầu vào. - Lấy giá tham khảo từ PKD trước khi
lưu đơn. - Tạo order code duy nhất. - Một đơn chỉ chứa một điện thoại. -
Lưu snapshot PKD và `quoted_price`. - Gán `created_by`; `assigned_to`
mặc định người tạo nếu phù hợp nghiệp vụ. - Lưu status log ban đầu. -
Dùng transaction cho dữ liệu database. - Hỗ trợ idempotency key để tránh
tạo trùng khi người dùng bấm submit nhiều lần. - Sau commit mới dispatch
job gửi Telegram.

**Điều kiện hoàn thành** - Có tests tạo đơn thành công, PKD lỗi, dữ liệu
không hợp lệ và submit trùng. - Không tạo order nếu không lấy được báo
giá PKD hợp lệ.

## Task 11 --- Xây dựng service chuyển trạng thái và cập nhật khách hàng

**Yêu cầu Codex** - Tạo `TradeInStatusService`. - Định nghĩa rõ các
chuyển trạng thái hợp lệ. - Lưu `trade_in_status_logs` mỗi lần đổi trạng
thái. - Cập nhật phản hồi khách hàng ở field riêng: `accepted`,
`rejected`, `negotiating`, `no_response`. - Khi báo giá khách, lưu
`customer_quoted_at`. - Khi hoàn tất, yêu cầu `final_price` hợp lệ và
lưu thời điểm hoàn tất. - Khi hủy, lưu lý do hủy. - Dùng transaction và
khóa bản ghi khi cần để tránh hai người cập nhật đè nhau.

**Điều kiện hoàn thành** - Có tests cho chuyển trạng thái hợp lệ/không
hợp lệ. - Không cho phép hoàn tất nếu thiếu dữ liệu bắt buộc. - Không
cho phép cập nhật trạng thái tùy ý bằng cách gửi trực tiếp chuỗi status
từ frontend.

## Task 12 --- Xây dựng service hỗ trợ giá

**Yêu cầu Codex** - Tạo service riêng xử lý hỗ trợ giá. - Chỉ user có
permission mới được duyệt. - Validate giá hỗ trợ và ghi chú. - Cập nhật
`supported_price`, `supported_by`, `supported_at`, `support_note`. - Mỗi
lần thay đổi phải tạo `trade_in_price_support_logs`. - Lưu lịch sử trong
transaction. - Không sửa `quoted_price` gốc từ PKD. - Không sửa
`final_price` khi chỉ hỗ trợ giá.

**Điều kiện hoàn thành** - Có tests cho lần hỗ trợ đầu, điều chỉnh giá
lần sau, user không đủ quyền và đơn không hợp lệ. - Lịch sử cũ không bị
ghi đè.

## Task 13 --- Xây dựng API Resources, Requests và Controllers

**Yêu cầu Codex** Tạo API theo convention hiện tại, tối thiểu gồm: - API
lấy user hiện tại. - Danh mục thiết bị/phiên bản/tình trạng từ PKD thông
qua Laravel. - Lấy giá tham khảo từ PKD thông qua Laravel. - Danh sách
đơn có filter, search, pagination. - Chi tiết đơn. - Tạo đơn. - Cập nhật
thông tin được phép. - Báo giá khách. - Cập nhật phản hồi khách. -
Chuyển trạng thái/hủy/hoàn tất. - Xem lịch sử giá hỗ trợ và lịch sử
trạng thái.

**Yêu cầu kỹ thuật** - Dùng Form Request để validate. - Dùng API
Resource để định dạng response. - Controller mỏng, gọi service. - Không
trả dữ liệu nội bộ/secret không cần thiết. - Có pagination và eager
loading. - Không cho client tự gửi các field nhạy cảm như
`supported_by`, `created_by`, `final_price` ngoài endpoint có quyền
tương ứng.

**Điều kiện hoàn thành** - Có feature tests cho endpoint chính và
authorization. - Có tài liệu API trong `docs/api.md` hoặc OpenAPI nếu dự
án đã dùng.

## Task 14 --- Activity log và audit

**Yêu cầu Codex** - Ghi nhận các thao tác quan trọng: tạo đơn, cập nhật,
hỗ trợ giá, đổi trạng thái, báo khách, hoàn tất, hủy và thay đổi phân
quyền. - Lưu actor, subject, action, old/new values cần thiết, IP nếu
phù hợp. - Không ghi token, mật khẩu, secret hoặc dữ liệu nhạy cảm không
cần thiết. - Không cho người dùng thường sửa/xóa audit log.

**Điều kiện hoàn thành** - Có tests xác minh các thao tác nghiệp vụ tạo
audit log. - Audit log không làm lộ secrets.

---

# PHẦN B --- TELEGRAM BOT

## Task 15 --- Cấu hình Telegram Bot và webhook

**Yêu cầu Codex** - Tạo cấu hình `services.telegram` trong
`config/services.php`. - Các biến `.env`: - `TELEGRAM_BOT_TOKEN` -
`TELEGRAM_GROUP_CHAT_ID` - `TELEGRAM_WEBHOOK_SECRET` - `APP_URL` - Tạo
Telegram client/service dùng Telegram Bot API. - Tạo webhook HTTPS
endpoint. - Xác minh header `X-Telegram-Bot-Api-Secret-Token`. - Chỉ
chấp nhận update từ group đã cấu hình. - Không log token. - Viết tài
liệu cách tạo bot, lấy group chat ID và cấu hình webhook.

**Điều kiện hoàn thành** - Có test webhook secret hợp lệ/không hợp lệ. -
Không cần bot token thật để chạy test. - Endpoint không xử lý update
không hợp lệ.

## Task 16 --- Liên kết tài khoản Telegram với nhân viên

**Yêu cầu Codex** - Xây dựng cách liên kết Telegram user ID với tài
khoản nhân viên. - Dùng `telegram_user_id` làm định danh, không tin
username vì username có thể thay đổi. - Đảm bảo một Telegram account
không liên kết nhiều user và ngược lại. - Có bước xác minh/duyệt liên
kết an toàn theo khả năng hệ thống. - Chỉ tài khoản nhân viên active mới
được dùng thao tác quản lý.

**Điều kiện hoàn thành** - Có tests cho liên kết hợp lệ, trùng Telegram
ID, user inactive và tài khoản chưa xác minh. - Có hướng dẫn admin liên
kết tài khoản.

## Task 17 --- Gửi thông báo đơn mới vào Telegram

**Yêu cầu Codex** - Tạo queued job gửi thông báo khi đơn được tạo thành
công. - Nội dung gồm mã đơn, thông tin máy cần thiết, giá PKD tham khảo,
nhân viên tạo và link mở đơn trên Website. - Có inline keyboard với nút
**💰 Hỗ trợ giá**. - Lưu `notification_logs` với payload, chat ID,
message ID và trạng thái. - Chống gửi trùng bằng idempotency key. -
Retry khi Telegram lỗi. - Chỉ gửi sau khi transaction tạo đơn đã commit.

**Điều kiện hoàn thành** - Có tests bằng fake/mock Telegram client. -
Gửi thất bại không làm rollback đơn. - Log được trạng thái gửi và lỗi an
toàn.

## Task 18 --- Xử lý callback nút Hỗ trợ giá

**Yêu cầu Codex** - Nhận callback query từ nút **Hỗ trợ giá**. - Kiểm
tra callback ID chưa được xử lý. - Kiểm tra đúng group, đúng order,
order còn cho phép hỗ trợ giá. - Lấy Telegram user ID và đối chiếu
`telegram_accounts`. - Kiểm tra user active và permission
`trade_in.support_price`. - Trả lời callback query nhanh để Telegram
không hiện trạng thái loading kéo dài. - Nếu hợp lệ, gửi prompt
ForceReply trong group và tạo `telegram_pending_actions`. - Prompt phải
có thời hạn hết hạn. - Không tin `callback_data` nếu chưa validate/parse
chặt chẽ.

**Điều kiện hoàn thành** - Có tests cho user không liên kết, không đủ
quyền, sai group, callback trùng, đơn không hợp lệ và callback hợp lệ. -
Callback trùng không tạo nhiều prompt.

## Task 19 --- Xử lý phản hồi ForceReply để nhập giá

**Yêu cầu Codex** - Quản lý trả lời prompt trong group theo định dạng:
`22500000 | Ghi chú (không bắt buộc)` - Ghép reply với pending action
bằng `chat_id` và `reply_to_message.message_id`. - Xác minh Telegram
user ID trùng người được phép thực hiện action. - Kiểm tra pending
action chưa hết hạn/chưa được sử dụng. - Parse số tiền an toàn; từ chối
giá âm, rỗng hoặc sai định dạng. - Cho phép ghi chú tùy chọn. - Đánh dấu
action đã consumed để không xử lý lại. - Gọi service hỗ trợ giá trong
Laravel; không đặt logic nghiệp vụ trong webhook controller. - Nếu dữ
liệu sai, phản hồi hướng dẫn nhập lại nhưng không làm tiêu thụ pending
action hợp lệ ngoài ý muốn.

**Điều kiện hoàn thành** - Có tests cho reply đúng/sai format, reply sai
prompt, sai user, hết hạn và gửi trùng update. - Một prompt chỉ được sử
dụng thành công một lần.

## Task 20 --- Chỉnh sửa tin nhắn Telegram sau khi hỗ trợ giá

**Yêu cầu Codex** - Sau khi database lưu hỗ trợ giá thành công, enqueue
job chỉnh sửa tin nhắn đơn ban đầu. - Hiển thị giá hỗ trợ, người duyệt,
ghi chú và trạng thái. - Cập nhật notification log phù hợp. - Nếu edit
Telegram thất bại, không rollback giá hỗ trợ trong database; retry
riêng. - Không tạo tin nhắn trùng không cần thiết.

**Điều kiện hoàn thành** - Có tests mock cho edit thành công/thất bại. -
DB vẫn nhất quán khi Telegram tạm thời lỗi. - Có thể retry job an toàn.

---

# PHẦN C --- FRONTEND NEXT.JS / REACT

## Task 21 --- Khảo sát frontend và chuẩn hóa API client

**Yêu cầu Codex** - Đọc cấu trúc frontend hiện tại trước khi sửa. - Kiểm
tra routing, state management, UI library, form validation và cách
deploy. - Tạo API client tập trung gọi Laravel. - Chuẩn hóa xử lý auth,
lỗi validation, 401, 403 và timeout. - Base URL lấy từ environment
variable. - Không gọi PKD API trực tiếp. - Không chứa Telegram bot token
hoặc PKD credentials trong biến `NEXT_PUBLIC_*`.

**Điều kiện hoàn thành** - Có tài liệu cấu hình frontend/backend URL. -
Có kiểm tra build và lint. - Không làm hỏng các trang hiện có.

## Task 22 --- Đăng nhập và phân quyền giao diện

**Yêu cầu Codex** - Xây dựng/điều chỉnh trang đăng nhập. - Lấy thông tin
user hiện tại sau đăng nhập. - Điều hướng theo quyền phù hợp. - Ẩn/hiện
menu và action theo permission để cải thiện UX. - Nhắc lại: frontend
permission chỉ là UX; backend vẫn phải kiểm tra quyền. - Xử lý hết phiên
đăng nhập.

**Điều kiện hoàn thành** - Staff/manager/admin thấy đúng giao diện theo
quyền. - API vẫn chặn được thao tác trái quyền kể cả khi gọi thủ công.

## Task 23 --- Trang tạo đơn thu mua

**Yêu cầu Codex** - Tạo form nhập thông tin máy và khách hàng. - Tên/số
điện thoại khách hàng không bắt buộc. - Chọn thiết bị/phiên bản/tình
trạng từ API Laravel lấy dữ liệu PKD. - Hiển thị giá tham khảo do
backend trả về. - Validate dữ liệu và hiển thị lỗi rõ ràng. - Chống
submit nhiều lần ở UX; backend vẫn có idempotency. - Sau khi tạo thành
công, chuyển đến trang chi tiết đơn.

**Điều kiện hoàn thành** - Không có dữ liệu bảng giá tự quản lý trên
frontend. - Không gọi PKD trực tiếp từ browser. - Có loading, empty
state và error state.

## Task 24 --- Danh sách và chi tiết đơn

**Yêu cầu Codex** - Trang danh sách đơn có search, filter trạng thái,
ngày tạo, nhân viên và pagination. - Staff chỉ thấy đơn trong phạm vi
quyền. - Trang chi tiết hiển thị snapshot thiết bị, giá PKD, giá hỗ trợ,
phản hồi khách, trạng thái và lịch sử. - Hiển thị rõ người hỗ trợ giá và
ghi chú. - Không hiển thị giá hỗ trợ như thể đó là giá PKD. - Có link mở
đơn từ Telegram.

**Điều kiện hoàn thành** - Có loading/empty/error state. - Filter và
pagination đồng bộ với API. - Không lộ đơn ngoài quyền.

## Task 25 --- Cập nhật báo khách và tiến trình đơn

**Yêu cầu Codex** - Cho phép nhân viên ghi nhận đã báo khách. - Cập nhật
phản hồi: accepted, rejected, negotiating, no_response. - Cho phép ghi
chú trao đổi nội bộ phù hợp quyền. - Cho phép chuyển trạng thái hợp
lệ. - Hoàn tất đơn phải nhập `final_price`. - Hủy đơn phải có lý do. -
Hiển thị lịch sử thay đổi.

**Điều kiện hoàn thành** - Không cho cập nhật field ngoài quyền. - Hiển
thị lỗi chuyển trạng thái không hợp lệ từ backend. - Có xác nhận trước
thao tác hủy/hoàn tất.

## Task 26 --- Màn hình quản lý nhân viên và liên kết Telegram

**Yêu cầu Codex** - Chỉ admin/role có quyền mới được quản lý nhân
viên. - Tạo/sửa/kích hoạt/vô hiệu hóa tài khoản theo permission. - Gán
role. - Hiển thị trạng thái liên kết Telegram; không hiển thị bot
token. - Không cho phép user tự nâng quyền.

**Điều kiện hoàn thành** - Có kiểm tra quyền ở backend. - Có trạng thái
rõ ràng cho tài khoản active/inactive và Telegram linked/unlinked.

---

# PHẦN D --- KIỂM THỬ, BẢO MẬT VÀ TRIỂN KHAI

## Task 27 --- Kiểm thử tích hợp toàn bộ luồng

**Yêu cầu Codex** Viết test cho luồng: 1. Staff tạo đơn. 2. Backend lấy
giá PKD và lưu snapshot. 3. Đơn được lưu và notification job được
dispatch sau commit. 4. Telegram group nhận tin có nút Hỗ trợ giá. 5.
Manager đã liên kết bấm nút. 6. Manager nhập giá qua ForceReply. 7.
Backend xác minh và lưu lịch sử hỗ trợ giá. 8. Tin nhắn Telegram được
cập nhật. 9. Staff xem được giá hỗ trợ trên Website. 10. Staff cập nhật
phản hồi khách và hoàn tất đơn.

**Điều kiện hoàn thành** - Có automated tests cho các bước nghiệp vụ
chính. - Dùng fake HTTP/Telegram, không cần gọi dịch vụ thật trong CI. -
Có test quyền và chống xử lý trùng.

## Task 28 --- Kiểm tra bảo mật và độ tin cậy

**Yêu cầu Codex** - Kiểm tra authorization cho mọi endpoint. - Validate
và sanitize dữ liệu đầu vào. - Rate limit endpoint đăng nhập và webhook
phù hợp. - Xác minh Telegram webhook secret. - Chống replay/deduplicate
Telegram update. - Chống submit đơn trùng. - Không log secrets. - Kiểm
tra CORS, cookie/session, CSRF theo mô hình auth được chọn. - Kiểm tra
queue retry và failed jobs. - Kiểm tra transaction và race condition khi
hai người cùng cập nhật đơn. - Không cho sửa/xóa audit log.

**Điều kiện hoàn thành** - Có checklist trong
`docs/security-checklist.md`. - Các lỗi nghiêm trọng được xử lý trước
deploy.

## Task 29 --- Tài liệu cài đặt và vận hành

**Yêu cầu Codex** Tạo/cập nhật: - `README.md` - `.env.example` (chỉ tên
biến, không có secret thật) - `docs/architecture.md` - `docs/api.md` -
`docs/telegram-setup.md` - `docs/pkd-integration.md` -
`docs/deployment.md` - `docs/security-checklist.md`

Tài liệu phải có: - Cách cài dependencies. - Cách cấu hình database. -
Cách chạy migrations/seeders. - Cách chạy queue worker. - Cách cấu hình
Telegram webhook. - Cách cấu hình PKD API. - Cách chạy test/build. - Các
bước deploy và kiểm tra sau deploy.

**Điều kiện hoàn thành** - Một developer mới có thể chạy dự án theo
README. - Không chứa secrets hoặc dữ liệu production.

## Task 30 --- Kiểm tra release và bàn giao

**Yêu cầu Codex** - Chạy toàn bộ backend tests. - Chạy frontend lint,
typecheck và build. - Kiểm tra migrations trên database staging sạch
hoặc bản clone an toàn. - Kiểm tra queue worker và Telegram webhook
staging. - Tổng hợp các phần đã hoàn thành, phần còn thiếu và rủi ro. -
Không tự deploy production nếu chưa được yêu cầu rõ ràng.

**Đầu ra** - `docs/release-checklist.md` - Báo cáo bàn giao gồm lệnh đã
chạy và kết quả thực tế.

---

# 3. Mẫu yêu cầu gửi Codex cho từng Task

Sao chép mẫu này và thay số Task:

> Hãy thực hiện **Task XX** trong
> `docs/MTBUYBACK-CODEX-IMPLEMENTATION.md`.
>
> Trước tiên, đọc repository và các tài liệu liên quan. Chỉ thực hiện
> đúng phạm vi Task XX, không làm trước Task tiếp theo và không tự ý
> thay đổi kiến trúc.
>
> Nếu phát hiện khác biệt với kế hoạch, hãy giải thích và đề xuất trước
> khi thực hiện thay đổi có ảnh hưởng lớn.
>
> Sau khi làm xong: 1. Liệt kê file đã tạo/sửa. 2. Giải thích ngắn gọn
> thay đổi. 3. Chạy test/lint/typecheck phù hợp. 4. Báo chính xác lệnh
> đã chạy và kết quả. 5. Nêu phần chưa hoàn thành hoặc rủi ro. 6. Không
> tuyên bố hoàn tất nếu chưa kiểm chứng.

## 4. Thứ tự thực hiện

Thực hiện tuần tự:

- Giai đoạn 1: Task 01--08 --- khảo sát, auth, database, model và phân
  quyền.
- Giai đoạn 2: Task 09--14 --- PKD, nghiệp vụ đơn, giá, trạng thái và
  audit.
- Giai đoạn 3: Task 15--20 --- Telegram bot và luồng Hỗ trợ giá.
- Giai đoạn 4: Task 21--26 --- frontend.
- Giai đoạn 5: Task 27--30 --- kiểm thử, bảo mật, tài liệu và release.

**Không bắt đầu Task tiếp theo nếu Task hiện tại chưa đạt điều kiện hoàn
thành.**
