<?php

namespace App\Http\Controllers\Accountant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\ExpenseChangeRequest;
use App\Models\ExpenseSubcategory;
use App\Models\SchoolNotification;
use App\Models\Vehicle;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ExpenseChangeRequestController extends Controller
{
    /** Only these columns may ever be written by an approved request. */
    private const APPLICABLE = ['category_id', 'amount_cents', 'description', 'vendor', 'receipt_reference', 'expense_date', 'notes', 'vehicle_id', 'litres', 'subcategory_id'];

    /** The owner sees every request; an accountant sees their own. */
    public function index(Request $request): JsonResponse
    {
        $isOwner = (bool) auth()->user()?->hasAnyRole(['owner', 'superadmin']);
        $rows = ExpenseChangeRequest::query()
            ->with(['expense:id,description,amount_cents,expense_date,category_id', 'requester:id,name', 'decider:id,name'])
            ->when(! $isOwner, fn ($q) => $q->where('requested_by', Tenant::actorId()))
            ->when(in_array($request->query('status'), ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')->limit(200)->get();

        return response()->json(['data' => $rows]);
    }

    public function approve(Request $request, ExpenseChangeRequest $changeRequest): JsonResponse
    {
        $applied = DB::transaction(function () use ($changeRequest) {
            // Lock the request so a double click or two owners cannot apply it twice.
            $cr = ExpenseChangeRequest::whereKey($changeRequest->id)->lockForUpdate()->first();
            $expense = $cr?->expense;
            if (! $cr || $cr->status !== 'pending' || ! $expense) {
                return false;
            }
            // The category may have been removed since the request was made.
            if (isset($cr->changes['category_id']) && ! ExpenseCategory::whereKey($cr->changes['category_id'])->exists()) {
                return false;
            }
            // ...and so may the vehicle.
            if (isset($cr->changes['vehicle_id']) && ! Vehicle::whereKey($cr->changes['vehicle_id'])->where('school_id', $expense->school_id)->exists()) {
                return false;
            }
            // ...and the sub-category, which must still sit under the category the expense will have.
            if (isset($cr->changes['subcategory_id']) && ! ExpenseSubcategory::whereKey($cr->changes['subcategory_id'])
                ->where('school_id', $expense->school_id)->where('category_id', $cr->changes['category_id'] ?? $expense->category_id)->exists()) {
                return false;
            }
            $before = $expense->toArray();
            $expense->update(Arr::only($cr->changes, self::APPLICABLE));
            $cr->update(['status' => 'approved', 'decided_by' => Tenant::actorId(), 'decided_at' => now()]);
            AuditLog::record('expense.change_approved', $expense, $before, $cr->changes);

            return true;
        });
        if (! $applied) {
            return response()->json(['message' => __('messages.expense_change_not_pending')], 422);
        }
        $this->tell($changeRequest, 'approved');

        return response()->json(['message' => __('messages.expense_change_approved')]);
    }

    public function reject(Request $request, ExpenseChangeRequest $changeRequest): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500'], [
            'reason.required' => __('messages.expense_reject_reason'),
            'reason.min' => __('messages.expense_reject_reason'),
        ]);
        if ($changeRequest->status !== 'pending') {
            return response()->json(['message' => __('messages.expense_change_not_pending')], 422);
        }
        $changeRequest->update(['status' => 'rejected', 'decided_by' => Tenant::actorId(), 'decided_at' => now(), 'decision_note' => trim($data['reason'])]);
        AuditLog::record('expense.change_rejected', $changeRequest->expense, [], ['reason' => $data['reason']]);
        $this->tell($changeRequest, 'rejected');

        return response()->json(['message' => __('messages.expense_change_rejected')]);
    }

    private function tell(ExpenseChangeRequest $cr, string $status): void
    {
        SchoolNotification::create([
            'school_id' => $cr->school_id,
            'type' => 'expense_change_decision',
            'title' => __('messages.expense_change_decision_title'),
            'body' => __('messages.expense_change_decision_body', ['expense' => $cr->expense?->description, 'status' => $status]),
            'data' => ['expense_id' => $cr->expense_id, 'change_request_id' => $cr->id],
            'recipient_role' => 'accountant',
        ]);
    }
}
