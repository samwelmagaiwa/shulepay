<?php

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseSubcategory;
use Illuminate\Validation\ValidationException;

/**
 * The optional sub-category of an expense, and the sub-categories of a category.
 *
 * Rule: an expense keeps its MAIN category in category_id and may also name one sub-category, which must belong to
 * that same category and to the expense's school. Change the category and the old sub-category no longer fits, so
 * it is cleared unless a new one is given. A category with no sub-categories simply never has one chosen.
 */
class ExpenseSubcategoryService
{
    /**
     * Settle `subcategory_id` of an expense that is being written.
     *
     * @param  array<string, mixed>  $data  what the request changes
     * @return array<string, mixed> `$data` with `subcategory_id` settled
     *
     * @throws ValidationException
     */
    public function settle(array $data, ?int $currentCategoryId = null, ?int $currentSubcategoryId = null, ?int $schoolId = null): array
    {
        $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : $currentCategoryId;
        $categoryMoved = isset($data['category_id']) && (int) $data['category_id'] !== $currentCategoryId;

        if (array_key_exists('subcategory_id', $data)) {
            $subId = $data['subcategory_id'] === '' ? null : $data['subcategory_id'];
        } else {
            $subId = $categoryMoved ? null : $currentSubcategoryId;
        }

        if ($subId === null || $categoryId === null) {
            $data['subcategory_id'] = null;

            return $data;
        }

        $fits = ExpenseSubcategory::query()
            ->whereKey($subId)
            ->where('category_id', $categoryId)
            ->when($schoolId !== null, fn ($q) => $q->where('school_id', $schoolId))
            ->exists();

        if (! $fits) {
            throw ValidationException::withMessages(['subcategory_id' => __('messages.expense_subcategory_invalid')]);
        }
        $data['subcategory_id'] = (int) $subId;

        return $data;
    }

    /** How many expenses sit under a sub-category. */
    public function usage(ExpenseSubcategory $subcategory): int
    {
        return Expense::withoutGlobalScopes()->where('subcategory_id', $subcategory->id)->count();
    }

    /** A sub-category name is unique inside its category, whatever the letter case or surrounding spaces. */
    public function nameTaken(ExpenseCategory $category, string $name, ?int $ignoreId = null): bool
    {
        return ExpenseSubcategory::withoutGlobalScopes()
            ->where('category_id', $category->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
