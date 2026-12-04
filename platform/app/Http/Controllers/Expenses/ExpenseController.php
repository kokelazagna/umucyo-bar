<?php

namespace App\Http\Controllers\Expenses;

use App\Actions\Expenses\CreateExpense;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ExpenseRequest;
use App\Http\Resources\RowResource;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Operating expenses (W22). Legacy expense_controller.php, expense_model.php,
 * expense_service.php. Route middleware: auth:sanctum + tenant + can:expenses.manage.
 */
class ExpenseController extends Controller
{
    /**
     * Legacy search_expenses: filters category, from, to; newest expense date
     * first. `page_total` = the sum of the listed page (legacy expense_index).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Expense::class);
        $query = Expense::query()
            ->select('expenses.*', 'c.name as category_name', 'u.full_name as recorded_name')
            ->join('expense_categories as c', 'c.id', '=', 'expenses.expense_category_id')
            ->leftJoin('users as u', 'u.id', '=', 'expenses.recorded_by')
            ->where('c.organization_id', TenantContext::current()->require())
            ->orderByDesc('expenses.expense_date')->orderByDesc('expenses.id');
        if ((int) $request->query('category', '0') > 0) {
            $query->where('expenses.expense_category_id', (int) $request->query('category'));
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $value = $request->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $query->where('expenses.expense_date', $op, $value);
            }
        }
        $page = $query->paginate(PerPage::from($request));
        $total = '0';
        foreach ($page->items() as $expense) {
            $total = Money::add($total, (string) $expense->getRawOriginal('amount'));
        }

        return RowResource::collection($page)->additional(['page_total' => Money::round($total, 2)])->response();
    }

    /** Legacy get_expense_categories: the active categories, by id. */
    public function categories(): JsonResponse
    {
        Gate::authorize('viewAny', Expense::class);

        return response()->json(['data' => ExpenseCategory::query()->where('status', 'active')->orderBy('id')->get(['id', 'name'])]);
    }

    public function store(ExpenseRequest $request, CreateExpense $create): JsonResponse
    {
        Gate::authorize('create', Expense::class);
        $expense = $create($request->expenseInput(), $request->user()->id);

        return (new RowResource(Expense::query()->select('expenses.*', 'c.name as category_name')
            ->join('expense_categories as c', 'c.id', '=', 'expenses.expense_category_id')
            ->whereKey($expense->id)->firstOrFail()))->response()->setStatusCode(201);
    }
}
