<?php

namespace App\Services\Admin;

use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    /**
     * Return staff roles (Admin & Shipper) from the roles table.
     *
     * @return array<int, array{role_id: int, role_name: string, display_name: string}>
     */
    public function getStaffRoles(): array
    {
        $rows = DB::table('roles')
            ->whereIn(DB::raw('LOWER(role_name)'), ['admin', 'shipper'])
            ->orderBy('role_id')
            ->get();

        $roles = [];
        foreach ($rows as $row) {
            $roleName = (string) $row->role_name;
            $roles[] = [
                'role_id' => (int) $row->role_id,
                'role_name' => $roleName,
                'display_name' => strtolower($roleName) === 'admin' ? 'Administrator' : 'Delivery Staff',
            ];
        }

        return $roles;
    }

    /**
     * List staff accounts (Admin & Shipper only) with KPI totals, filters, and optional pagination.
     *
     * @param  array{role_id?: int|null, search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listEmployees(array $filters = []): array
    {
        $roles = $this->getStaffRoles();
        $staffRoleIds = array_column($roles, 'role_id');
        $adminRoleId = $this->findRoleIdByName($roles, 'admin');
        $shipperRoleId = $this->findRoleIdByName($roles, 'shipper');

        // Global staff KPI stats (unfiltered, matching AdminEmployeePage KPI cards)
        $statsRow = DB::table('accounts')
            ->whereIn('role_id', $staffRoleIds)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN role_id = ? THEN 1 ELSE 0 END) as admins', [$adminRoleId])
            ->selectRaw('SUM(CASE WHEN role_id = ? THEN 1 ELSE 0 END) as shippers', [$shipperRoleId])
            ->first();

        $query = DB::table('accounts as a')
            ->join('roles as r', 'r.role_id', '=', 'a.role_id')
            ->select('a.account_id', 'a.role_id', 'r.role_name', 'a.username', 'a.email', 'a.created_at')
            ->whereIn('a.role_id', $staffRoleIds);

        $roleFilter = isset($filters['role_id']) ? (int) $filters['role_id'] : 0;
        if ($roleFilter > 0) {
            $query->where('a.role_id', $roleFilter);
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('a.username', 'like', $like)
                    ->orWhere('a.email', 'like', $like);
            });
        }

        $query->orderByDesc('a.account_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;
        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $filteredTotal = (clone $query)->count();
            $rows = $query->forPage($page, $perPage)->get();
            $data = $rows->map(fn (object $row): array => $this->formatEmployeeRow($row))->all();

            return [
                'data' => $data,
                'meta' => [
                    'total' => (int) ($statsRow->total ?? 0),
                    'admins' => (int) ($statsRow->admins ?? 0),
                    'shippers' => (int) ($statsRow->shippers ?? 0),
                    'filtered_total' => $filteredTotal,
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'last_page' => max(1, (int) ceil($filteredTotal / $perPage)),
                ],
                'roles' => $roles,
            ];
        }

        $rows = $query->get();
        $data = $rows->map(fn (object $row): array => $this->formatEmployeeRow($row))->all();

        return [
            'data' => $data,
            'meta' => [
                'total' => (int) ($statsRow->total ?? 0),
                'admins' => (int) ($statsRow->admins ?? 0),
                'shippers' => (int) ($statsRow->shippers ?? 0),
                'filtered_total' => count($data),
            ],
            'roles' => $roles,
        ];
    }

    /**
     * Fetch a single staff account (returns 404 for Customer accounts).
     *
     * @return array<string, mixed>
     */
    public function getEmployee(int $accountId): array
    {
        $staffRoleIds = array_column($this->getStaffRoles(), 'role_id');

        $row = DB::table('accounts as a')
            ->join('roles as r', 'r.role_id', '=', 'a.role_id')
            ->select('a.account_id', 'a.role_id', 'r.role_name', 'a.username', 'a.email', 'a.created_at')
            ->where('a.account_id', $accountId)
            ->whereIn('a.role_id', $staffRoleIds)
            ->first();

        if ($row === null) {
            abort(404, 'Staff account not found.');
        }

        return $this->formatEmployeeRow($row);
    }

    /**
     * Create a new Admin or Delivery Staff account.
     *
     * @param  array{username: string, email: string, role_id: int, password: string}  $payload
     * @return array<string, mixed>
     */
    public function createEmployee(array $payload): array
    {
        $roles = $this->getStaffRoles();
        $staffRoleIds = array_column($roles, 'role_id');
        $roleId = (int) $payload['role_id'];

        if (! in_array($roleId, $staffRoleIds, true)) {
            throw ValidationException::withMessages([
                'role_id' => ['Staff role must be Administrator or Delivery Staff.'],
            ]);
        }

        $account = Account::create([
            'role_id' => $roleId,
            'username' => trim($payload['username']),
            'email' => strtolower(trim($payload['email'])),
            'password' => Hash::make($payload['password']),
            'point' => 0,
            'created_at' => now(),
        ]);

        return $this->getEmployee((int) $account->account_id);
    }

    /**
     * Update an existing staff account while preserving at least one Administrator.
     *
     * @param  array{username: string, email: string, role_id: int, password?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function updateEmployee(int $accountId, array $payload): array
    {
        $roles = $this->getStaffRoles();
        $staffRoleIds = array_column($roles, 'role_id');
        $adminRoleId = $this->findRoleIdByName($roles, 'admin');
        $targetRoleId = (int) $payload['role_id'];

        if (! in_array($targetRoleId, $staffRoleIds, true)) {
            throw ValidationException::withMessages([
                'role_id' => ['Staff role must be Administrator or Delivery Staff.'],
            ]);
        }

        DB::transaction(function () use ($accountId, $payload, $staffRoleIds, $adminRoleId, $targetRoleId): void {
            $account = Account::where('account_id', $accountId)
                ->whereIn('role_id', $staffRoleIds)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                abort(404, 'Staff account not found.');
            }

            if ((int) $account->role_id === $adminRoleId && $targetRoleId !== $adminRoleId) {
                $adminCount = Account::where('role_id', $adminRoleId)->lockForUpdate()->count();
                if ($adminCount <= 1) {
                    throw ValidationException::withMessages([
                        'role_id' => ['Cannot demote the last remaining Administrator account.'],
                    ]);
                }
            }

            $account->username = trim($payload['username']);
            $account->email = strtolower(trim($payload['email']));
            $account->role_id = $targetRoleId;

            if (isset($payload['password']) && $payload['password'] !== '') {
                $account->password = Hash::make($payload['password']);
            }

            $account->save();
        });

        return $this->getEmployee($accountId);
    }

    /**
     * Delete a staff account while guarding self-deletion and last remaining Admin.
     */
    public function deleteEmployee(int $accountId, int $currentAdminId): void
    {
        $roles = $this->getStaffRoles();
        $staffRoleIds = array_column($roles, 'role_id');
        $adminRoleId = $this->findRoleIdByName($roles, 'admin');

        DB::transaction(function () use ($accountId, $currentAdminId, $staffRoleIds, $adminRoleId): void {
            $account = Account::where('account_id', $accountId)
                ->whereIn('role_id', $staffRoleIds)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                abort(404, 'Staff account not found.');
            }

            if ((int) $account->account_id === $currentAdminId) {
                throw ValidationException::withMessages([
                    'account_id' => ['You cannot delete your own currently logged-in account.'],
                ]);
            }

            if ((int) $account->role_id === $adminRoleId) {
                $adminCount = Account::where('role_id', $adminRoleId)->lockForUpdate()->count();
                if ($adminCount <= 1) {
                    throw ValidationException::withMessages([
                        'account_id' => ['Cannot delete the last remaining Administrator account.'],
                    ]);
                }
            }

            $account->tokens()->delete();
            $account->delete();
        });
    }

    /**
     * @param  array<int, array{role_id: int, role_name: string, display_name: string}>  $roles
     */
    private function findRoleIdByName(array $roles, string $target): int
    {
        foreach ($roles as $role) {
            if (strtolower($role['role_name']) === $target) {
                return $role['role_id'];
            }
        }

        return $target === 'admin' ? 2 : 3;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatEmployeeRow(object $row): array
    {
        $roleName = (string) $row->role_name;
        $createdAt = CarbonImmutable::parse((string) $row->created_at);

        return [
            'account_id' => (int) $row->account_id,
            'role_id' => (int) $row->role_id,
            'role_name' => $roleName,
            'display_role_name' => strtolower($roleName) === 'admin' ? 'Administrator' : 'Delivery Staff',
            'username' => (string) $row->username,
            'email' => (string) $row->email,
            'created_at' => $createdAt->format('M d, Y'),
            'created_at_iso' => $createdAt->toISOString(),
        ];
    }
}
