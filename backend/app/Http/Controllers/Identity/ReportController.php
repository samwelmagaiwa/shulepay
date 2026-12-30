<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Identity;
use App\Models\IdentityCard;
use App\Models\IdentityEvent;
use App\Services\Identity\IdentityProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Figures and the module's audit trail. */
class ReportController extends Controller
{
    public function index(): JsonResponse
    {
        $cards = IdentityCard::with('identity')->get(['id', 'identity_id', 'status', 'valid_until', 'created_at', 'printed_at']);

        return response()->json([
            'by_category' => collect(Identity::CATEGORIES)->map(function (string $category) use ($cards) {
                $own = $cards->filter(fn ($c) => $c->identity?->category === $category);

                return [
                    'category' => $category,
                    'registered' => Identity::where('category', $category)->count(),
                    'active' => $own->filter(fn ($c) => $c->effective_status === 'active')->count(),
                    'pending' => $own->where('status', 'pending_approval')->count(),
                    'expired' => $own->filter(fn ($c) => $c->effective_status === 'expired')->count(),
                    'lost' => $own->where('status', 'lost')->count(),
                    'revoked' => $own->where('status', 'revoked')->count(),
                    'replaced' => $own->where('status', 'replaced')->count(),
                ];
            }),
            'by_month' => collect(range(5, 0))->map(function (int $back) use ($cards) {
                $month = now()->startOfMonth()->subMonths($back);

                return [
                    'month' => $month->format('Y-m'),
                    'issued' => $cards->filter(fn ($c) => $c->created_at?->isSameMonth($month))->count(),
                    'printed' => $cards->filter(fn ($c) => $c->printed_at?->isSameMonth($month))->count(),
                ];
            })->values(),
        ]);
    }

    public function audit(Request $request): JsonResponse
    {
        $data = $request->validate(['action' => 'nullable|alpha_dash|max:30', 'per_page' => 'nullable|integer|min:5|max:100']);

        $page = IdentityEvent::with(['identity.student', 'identity.employee', 'card'])
            ->when($data['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->latest('id')->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (IdentityEvent $e) => [
                'id' => $e->id, 'at' => $e->created_at, 'action' => $e->action, 'user' => $e->user_name,
                'from' => $e->from_status, 'to' => $e->to_status, 'note' => $e->note, 'ip' => $e->ip_address,
                'name' => $e->identity ? IdentityProfile::of($e->identity)['full_name'] : null,
                'serial' => $e->card?->serial_number,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
