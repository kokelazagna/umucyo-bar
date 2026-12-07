<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SaveUser;
use App\Actions\Admin\ToggleUser;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Support\Admin\Members;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Users of the session organization (legacy user_controller.php, owner only).
 * Route middleware: auth:sanctum + tenant + can:users.manage. B11 P-052.
 */
class UserController extends Controller
{
    /** Legacy get_roles: id and name, in id order. */
    public function roles(): JsonResponse
    {
        $roles = [];
        foreach (Members::roles() as $id => $name) {
            $roles[] = ['id' => $id, 'name' => $name];
        }

        return response()->json(['data' => $roles]);
    }

    /** Legacy get_users_page: the members, newest first. */
    public function index(Request $request): JsonResponse
    {
        $page = Members::query()
            ->join('users', 'users.id', '=', 'organization_user.user_id')
            ->orderByDesc('users.created_at')->orderByDesc('users.id')
            ->select('organization_user.*')
            ->with(['user', 'role'])
            ->paginate(PerPage::from($request));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Membership $m) => Members::toArray($m))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $user): JsonResponse
    {
        return response()->json(['data' => Members::toArray(Members::find($user))]);
    }

    public function store(Request $request, SaveUser $save): JsonResponse
    {
        return response()->json(['data' => Members::toArray($save(null, $request->all(), $request->user()))], 201);
    }

    public function update(Request $request, int $user, SaveUser $save): JsonResponse
    {
        return response()->json(['data' => Members::toArray($save($user, $request->all(), $request->user()))]);
    }

    public function toggle(Request $request, int $user, ToggleUser $toggle): JsonResponse
    {
        return response()->json(['data' => Members::toArray($toggle($user, $request->user()))]);
    }
}
