# MTBuyback API

Các endpoint `/api/auth/*` và `/api/trade-in-orders/*` cần Bearer token từ Sanctum và tài khoản đang active. Lỗi validation trả HTTP 422; thiếu đăng nhập trả 401; thiếu quyền/phạm vi đơn trả 403; không tìm thấy đơn trả 404.

## Xác thực

| Method | Endpoint | Mô tả |
| --- | --- | --- |
| POST | `/api/auth/login` | Đăng nhập, trả access token và user resource an toàn |
| GET | `/api/auth/me` | User hiện tại, role và permission |
| GET | `/api/user` | Alias tương thích của endpoint user hiện tại |
| POST | `/api/auth/logout` | Thu hồi token hiện tại |

## Đơn thu mua

| Method | Endpoint | Quyền chính | Mô tả |
| --- | --- | --- | --- |
| GET | `/api/trade-in-orders` | `trade_in.view` | Danh sách theo phạm vi; lọc `status`, `from`, `to`; tìm `search`; phân trang `page`, `per_page` (tối đa 100) |
| POST | `/api/trade-in-orders` | `trade_in.create` | Tạo đơn; giá/snapshot lấy từ mock PKD backend |
| GET | `/api/trade-in-orders/{id}` | `trade_in.view` | Chi tiết và hai lịch sử |
| PATCH/PUT | `/api/trade-in-orders/{id}` | `trade_in.update` | Chỉ cập nhật `customer_name`, `customer_phone`, `imei`, `serial_number`, `internal_note` |
| POST | `/api/trade-in-orders/{id}/support-price` | `trade_in.support_price` | Hỗ trợ hoặc điều chỉnh giá |
| POST | `/api/trade-in-orders/{id}/quote-customer` | `trade_in.quote_customer` | Ghi nhận đã báo giá khách |
| PUT | `/api/trade-in-orders/{id}/customer-response` | `trade_in.update_customer_response` | Gửi `response` (`accepted`, `rejected`, `negotiating`, `no_response`) và `note` tùy chọn |
| POST | `/api/trade-in-orders/{id}/cancel` | `trade_in.cancel` | Gửi `reason` bắt buộc |
| POST | `/api/trade-in-orders/{id}/complete` | `trade_in.complete` | Gửi `final_price` bắt buộc |
| GET | `/api/trade-in-orders/{id}/price-support-history` | `trade_in.view` | Lịch sử hỗ trợ giá có phân trang |
| GET | `/api/trade-in-orders/{id}/status-history` | `trade_in.view` | Lịch sử trạng thái có phân trang |

Manager/admin có `trade_in.view_all`. Staff chỉ thấy đơn do họ tạo hoặc được giao. Các action status có endpoint riêng; API không nhận status tùy ý. `quoted_price` luôn là snapshot giá từ PKD, `supported_price` do endpoint hỗ trợ giá quản lý, và `final_price` chỉ được đặt ở endpoint hoàn tất.

### Tạo đơn

```json
{
  "pkd_device_id": "iphone-cu-iphone-15-vn-99",
  "storage": "128GB",
  "color": "ĐEN",
  "customer_name": "Nguyễn Văn A",
  "customer_phone": "0900000000",
  "idempotency_key": "client-generated-unique-key"
}
```

### Hỗ trợ giá và hoàn tất

```json
{ "supported_price": 12000000, "support_note": "Đã duyệt" }
```

```json
{ "final_price": 11500000 }
```

Response dùng envelope `data`; danh sách có thêm `links` và `meta` theo Laravel pagination. Resource không trả password, token, remember token, idempotency key hay raw PKD quote snapshot.

## Liên kết Telegram

Các endpoint liên kết nhân viên với Telegram và quy trình admin duyệt được mô tả tại [telegram-linking.md](telegram-linking.md).
