# Activity audit

Nghiệp vụ ghi append-only vào `audit_logs` trong cùng transaction với thao tác được audit. Mỗi bản ghi lưu actor, subject type/id, action, old/new values an toàn, IP và timestamp.

Các action hiện được ghi:

- `trade_in.created`, `trade_in.updated`
- `trade_in.price_supported`
- `trade_in.customer_quoted`, `trade_in.customer_response_updated`
- `trade_in.status_changed`, `trade_in.completed`, `trade_in.cancelled`
- `role.permissions_updated`, `user.role_assigned`

Audit payload bỏ password, token, secret, idempotency key, thông tin liên hệ, IMEI/serial và nội dung ghi chú. Với cập nhật thông tin đơn, log chỉ lưu danh sách field đã đổi. Không có API cho người dùng chỉnh sửa hoặc xóa audit log; model cũng từ chối update/delete bản ghi đã tạo.

`RoleAccessService` là điểm nghiệp vụ để cập nhật permission của role hoặc gán role cho user, và yêu cầu `settings.manage`. Các API quản trị nhân viên/role sẽ gọi service này khi được triển khai.
