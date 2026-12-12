<?php

namespace App\Http\Controllers\Accountant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSubcategory;
use App\Support\SchoolScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // each category comes with its sub-categories (none, for most)
        $query = ExpenseCategory::query()->with('subcategories:id,category_id,name,description');

        if ($school = app()->bound('active_school') ? app('active_school') : null) {
            $query->where(function ($q) use ($school) {
                $q->whereNull('school_id')->orWhere('school_id', $school->id);
            });
        } elseif ($ids = SchoolScope::ids($request->user())) {
            // "All schools": shared categories plus those of the schools this user may read, not everyone's.
            $query->where(fn ($q) => $q->whereNull('school_id')->orWhereIn('school_id', $ids));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:operational,capital,staff,other',
            'description' => 'nullable|string|max:500',
        ]);

        if ($school = app()->bound('active_school') ? app('active_school') : null) {
            $data['school_id'] = $school->id;
        }

        $category = ExpenseCategory::create($data);
        AuditLog::record('expense_category.created', $category, [], $data);

        return response()->json($category, 201);
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        $this->authorizeChange($request, $expenseCategory);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'type' => 'sometimes|required|in:operational,capital,staff,other',
            'description' => 'nullable|string|max:500',
        ]);

        $before = $expenseCategory->toArray();
        $expenseCategory->update($data);
        AuditLog::record('expense_category.updated', $expenseCategory, $before, $data);

        return response()->json($expenseCategory);
    }

    public function destroy(Request $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        $this->authorizeChange($request, $expenseCategory);

        // expenses.category_id is a plain constrained() foreign key, so MySQL
        // RESTRICTs the delete and throws — which surfaced as a bare HTTP 500
        // "Server Error". Checking first turns that into an answer the person
        // clicking can act on, and names the number of expenses in the way.
        $inUse = $expenseCategory->expenses()->count();

        if ($inUse > 0) {
            return response()->json([
                'message' => __('This category is used by :count expense(s) and cannot be deleted. Re-file those expenses under another category first.', ['count' => $inUse]),
                'expenses_count' => $inUse,
            ], 422);
        }

        // Recorded only once the delete is certain to proceed. Previously this
        // ran first, so a delete blocked by the database still wrote an audit
        // entry claiming the category had been deleted.
        // A category no expense uses has no expense under its sub-categories either, so they go with it.
        DB::transaction(function () use ($expenseCategory) {
            AuditLog::record('expense_category.deleted', $expenseCategory, $expenseCategory->toArray(), []);
            ExpenseSubcategory::withoutGlobalScopes()->where('category_id', $expenseCategory->id)->delete();
            $expenseCategory->delete();
        });

        return response()->json(['message' => __('Category deleted.')]);
    }

    /**
     * A school's own category may be changed only by someone who works in that school. A shared category
     * (no school) is used by every school, so only an owner or superadmin may change it.
     */
    private function authorizeChange(Request $request, ExpenseCategory $category): void
    {
        $user = $request->user();
        if ($category->school_id === null) {
            abort_unless($user->isOwner(), 403, __('Access denied.'));

            return;
        }

        SchoolScope::authorize($user, (int) $category->school_id);
    }
}
