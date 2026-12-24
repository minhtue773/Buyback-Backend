<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesAndPermissionsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'dashboard.view' => 'Xem bảng điều khiển',
        'trade_in.view' => 'Xem đơn thu mua trong phạm vi được cấp',
        'trade_in.view_all' => 'Xem toàn bộ đơn thu mua',
        'trade_in.create' => 'Tạo đơn thu mua',
        'trade_in.update' => 'Cập nhật đơn thu mua',
        'trade_in.cancel' => 'Hủy đơn thu mua',
        'trade_in.support_price' => 'Hỗ trợ giá thu mua',
        'trade_in.quote_customer' => 'Ghi nhận đã báo giá khách hàng',
        'trade_in.update_customer_response' => 'Cập nhật phản hồi khách hàng',
        'trade_in.complete' => 'Hoàn tất đơn thu mua',
        'trade_in.export' => 'Xuất dữ liệu đơn thu mua',
        'employee.view' => 'Xem nhân viên',
        'employee.create' => 'Tạo tài khoản nhân viên',
        'employee.update' => 'Cập nhật tài khoản nhân viên',
        'report.view' => 'Xem báo cáo',
        'report.export' => 'Xuất báo cáo',
        'settings.manage' => 'Quản lý cấu hình hệ thống',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ROLE_PERMISSIONS = [
        'admin' => [
            'dashboard.view', 'trade_in.view', 'trade_in.view_all', 'trade_in.create', 'trade_in.update',
            'trade_in.cancel', 'trade_in.support_price', 'trade_in.quote_customer',
            'trade_in.update_customer_response', 'trade_in.complete', 'trade_in.export', 'employee.view',
            'employee.create', 'employee.update', 'report.view', 'report.export', 'settings.manage',
        ],
        'manager' => [
            'dashboard.view', 'trade_in.view', 'trade_in.view_all', 'trade_in.create', 'trade_in.update',
            'trade_in.cancel', 'trade_in.support_price', 'trade_in.quote_customer',
            'trade_in.update_customer_response', 'trade_in.complete', 'trade_in.export',
        ],
        'staff' => [
            'dashboard.view', 'trade_in.view', 'trade_in.create', 'trade_in.update',
            'trade_in.quote_customer', 'trade_in.update_customer_response',
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::PERMISSIONS as $name => $description) {
                Permission::query()->updateOrCreate(
                    ['name' => $name],
                    ['description' => $description],
                );
            }

            $labels = [
                'admin' => 'Quản trị viên',
                'manager' => 'Quản lý',
                'staff' => 'Nhân viên',
            ];

            foreach (self::ROLE_PERMISSIONS as $roleName => $permissionNames) {
                $role = Role::query()->updateOrCreate(
                    ['name' => $roleName],
                    ['label' => $labels[$roleName]],
                );

                $permissionIds = Permission::query()
                    ->whereIn('name', $permissionNames)
                    ->pluck('id');

                $role->permissions()->sync($permissionIds);
            }
        });
    }
}
