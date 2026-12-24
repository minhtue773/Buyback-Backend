# Vai trò và quyền MTBUYBACK

## Seed quyền chuẩn

Chạy migration rồi seed:

```bash
php artisan migrate
php artisan db:seed
```

Seeder tạo/cập nhật ba role `admin`, `manager`, `staff`, toàn bộ permission chuẩn và đồng bộ mapping. Chạy lại không tạo bản ghi trùng. Seeder không tạo user mẫu và không tự gán role cho user hiện có.

- `admin`: toàn bộ permission.
- `manager`: xem toàn bộ và quản lý đơn thu mua, hỗ trợ giá; không có quyền quản lý cấu hình hoặc tài khoản nhân viên.
- `staff`: tạo/cập nhật đơn trong phạm vi, báo giá khách và ghi nhận phản hồi. Staff không có `trade_in.view_all` hoặc `trade_in.support_price`.

## Tạo admin đầu tiên

Sau khi seed role, chạy lệnh trên terminal được bảo vệ:

```bash
php artisan mtbuyback:create-admin
```

Lệnh hỏi tên/email và nhận mật khẩu qua prompt ẩn, yêu cầu nhập lại mật khẩu tối thiểu 12 ký tự, rồi tạo user trong transaction và gán role admin. Lệnh chỉ chạy khi chưa có user nào mang role admin. Không truyền mật khẩu qua argument, environment variable hoặc source code.

## Gán role cho user hiện có

Sau khi đã có admin, cập nhật role qua quy trình quản trị nhân viên khi Task 26 hoàn thành. Trong giai đoạn chưa có API quản trị, admin có thể chạy lệnh Tinker trên backend và thay email bằng tài khoản cần cập nhật:

```bash
php artisan tinker --execute 'DB::transaction(function () { $user = App\Models\User::query()->where("email", "staff@example.com")->firstOrFail(); $role = App\Models\Role::query()->where("name", "staff")->firstOrFail(); $user->role()->associate($role); $user->save(); });'
```

Không dùng seeder để gán quyền cho user. Thay đổi role phải được thực hiện bởi quản trị viên có thẩm quyền và sẽ được đưa vào audit khi Task 14 được triển khai.
