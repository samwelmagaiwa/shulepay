<?php

namespace App\Http\Controllers\Accountant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSubcategory;
use App\Services\Expenses\ExpenseSubcategoryService;
use App\Support\SchoolScope;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sub-categories of an expense category (Food > cooking oil, vegetables, bread...).
 * They are listed with their category (ExpenseCategoryController@index); this adds, renames and removes them.
 */
class ExpenseSubcategoryController extends Controller
{
    public function __construct(private readonly ExpenseSubcategoryService $subcategories) {}

    public function store(Request $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        $schoolId = $expenseCategory->school_id ?? Tenant::school()?->id;
        // A shared category (no school) gets its sub-categories per school, so a school must be chosen.
        abort_if($schoolId === null, 422, __('messages.expense_subcategory_school_required'));
        SchoolScope::authorize($request->user(), (int) $schoolId);

        $data = $this->validated($request);
        $this->assertNameFree($expenseCategory, $data['name']);

        $sub = ExpenseSubcategory::create($data + ['school_id' => $schoolId, 'category_id' => $expenseCategory->id]);
        AuditLog::record('expense_subcategory.created', $sub, [], $sub->only(['category_id', 'name', 'description']));

        return response()->json($sub, 201);
    }

    public function update(Request $request, ExpenseSubcategory $subcategory): JsonResponse
    {
        SchoolScope::authorize($request->user(), (int) $subcategory->school_id);

        $data = $this->validated($request);
        $this->assertNameFree($subcategory->category, $data['name'], $subcategory->id);

        $before = $subcategory->only(['name', 'description']);
        $subcategory->update($data);
        AuditLog::record('expense_subcategory.updated', $subcategory, $before, $data);

        return response()->json($subcategory);
    }

    public function destroy(Request $request, ExpenseSubcategory $subcategory): JsonResponse
    {
        SchoolScope::authorize($request->user(), (int) $subcategory->school_id);

        // Expenses filed under it would lose their sub-category, so they must be re-filed first.
        $inUse = $this->subcategories->usage($subcategory);
        if ($inUse > 0) {
            return response()->json([
                'message' => __('messages.expense_subcategory_in_use', ['count' => $inUse]),
                'expenses_count' => $inUse,
            ], 422);
        }

        AuditLog::record('expense_subcategory.deleted', $subcategory, $subcategory->only(['category_id', 'name']), []);
        $subcategory->delete();

        return response()->json(['message' => __('messages.expense_subcategory_deleted')]);
    }

    /** @return array{name: string, description: ?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
        ]);
        $data['name'] = trim($data['name']);
        $data['description'] = isset($data['description']) ? trim($data['description']) ?: null : null;

        if ($data['name'] === '') {
            throw ValidationException::withMessages(['name' => __('messages.expense_subcategory_name_required')]);
        }

        return $data;
    }

    private function assertNameFree(ExpenseCategory $category, string $name, ?int $ignoreId = null): void
    {
        if ($this->subcategories->nameTaken($category, $name, $ignoreId)) {
            throw ValidationException::withMessages(['name' => __('messages.expense_subcategory_name_taken', ['name' => $name])]);
        }
    }
}
