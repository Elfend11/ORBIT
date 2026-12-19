<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\StoreAdminRequest;
use App\Http\Requests\Internal\UpdateAdminRequest;
use App\Models\Admin;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AdminController extends Controller
{
    public function __construct(private readonly AdminService $adminService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Admin::class);

        $filters = $request->validate([
            'role' => ['nullable', 'in:ketua,sekretaris'],
            'is_active' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->adminService->list([
            'role' => $filters['role'] ?? null,
            'is_active' => array_key_exists('is_active', $filters) ? $filters['is_active'] : null,
            'search' => $filters['search'] ?? null,
            'per_page' => $filters['per_page'] ?? 15,
        ]));
    }

    public function show(Admin $admin): JsonResponse
    {
        $this->authorize('view', $admin);

        return response()->json([
            'data' => $this->adminService->find($admin),
        ]);
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $this->authorize('create', Admin::class);

        try {
            $admin = $this->adminService->create($request->validated(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Akun admin berhasil dibuat.',
            'data' => $admin,
        ], 201);
    }

    public function update(UpdateAdminRequest $request, Admin $admin): JsonResponse
    {
        $this->authorize('update', $admin);

        try {
            $admin = $this->adminService->update($admin, $request->validated(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Akun admin berhasil diperbarui.',
            'data' => $admin,
        ]);
    }

    public function deactivate(Request $request, Admin $admin): JsonResponse
    {
        $this->authorize('deactivate', $admin);

        try {
            $admin = $this->adminService->deactivate($admin, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Akun admin berhasil dinonaktifkan.',
            'data' => $admin,
        ]);
    }

    public function activate(Request $request, Admin $admin): JsonResponse
    {
        $this->authorize('activate', $admin);

        try {
            $admin = $this->adminService->activate($admin, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Akun admin berhasil diaktifkan.',
            'data' => $admin,
        ]);
    }
}
