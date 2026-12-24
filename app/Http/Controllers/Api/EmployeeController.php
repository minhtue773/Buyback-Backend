<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $employees = User::query()
            ->with(['role:id,name,label', 'telegramAccount'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $users) => $users
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100))
            ->withQueryString();

        $employeeCollection = EmployeeResource::collection($employees)->response()->getData(true);

        return response()->json([
            'data' => [
                'employees' => $employeeCollection['data'],
                'pagination' => $employeeCollection['meta'],
                'roles' => Role::query()->orderBy('label')->get(['id', 'name', 'label']),
            ],
        ]);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $employee = DB::transaction(function () use ($request): User {
            $employee = User::query()->create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
            ]);
            $employee->forceFill([
                'role_id' => $request->validated('role_id'),
                'is_active' => $request->boolean('is_active', true),
            ])->save();

            return $employee->load(['role:id,name,label', 'telegramAccount']);
        });

        return EmployeeResource::make($employee)->response()->setStatusCode(201);
    }

    public function update(UpdateEmployeeRequest $request, User $employee): EmployeeResource
    {
        $attributes = $request->validated();

        $employee = DB::transaction(function () use ($employee, $attributes): User {
            $wasActive = $employee->is_active;
            $profile = array_intersect_key($attributes, array_flip(['name', 'email', 'password']));
            if ($profile !== []) {
                $employee->fill($profile);
            }

            $protected = [];
            if (array_key_exists('role_id', $attributes)) {
                $protected['role_id'] = $attributes['role_id'];
            }
            if (array_key_exists('is_active', $attributes)) {
                $protected['is_active'] = (bool) $attributes['is_active'];
            }
            if ($protected !== []) {
                $employee->forceFill($protected);
            }
            $employee->save();

            if ($wasActive && ! $employee->is_active) {
                $employee->tokens()->delete();
            }

            return $employee->load(['role:id,name,label', 'telegramAccount']);
        });

        return EmployeeResource::make($employee);
    }
}
