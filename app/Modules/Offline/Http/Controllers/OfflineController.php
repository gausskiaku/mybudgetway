<?php

namespace App\Modules\Offline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Offline\Services\SnapshotBuilder;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfflineController extends Controller
{
    public function __construct(private TransactionService $transactions) {}

    /**
     * The latest figures of the space, kept encrypted on the device so they
     * can be read without a connection.
     */
    public function snapshot(Request $request, Workspace $workspace, SnapshotBuilder $builder): JsonResponse
    {
        $this->authorize('view', $workspace);

        return response()->json($builder->build($workspace, $request->user()))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * One income or expense typed without a connection, sent now. The id the
     * device gave it makes this safe to repeat: a second sending (another tab,
     * a retry after a lost answer) returns the first result and creates nothing.
     *
     * 201 created · 200 already received (or deleted since) · 409 id used by
     * someone else · 422 cannot be saved as typed (the person corrects it).
     */
    public function sync(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('createTransaction', $workspace);
        // Code online before its migration: the device keeps the expense and retries later.
        abort_unless(Installed::offlineSync(), 503);

        $data = $request->validate(['client_id' => ['required', 'uuid']] + TransactionService::rules());
        $uuid = strtolower($data['client_id']);
        unset($data['client_id']);

        if ($existing = $this->find($uuid)) {
            return $this->already($existing, $request);
        }

        // The same choices as Quick Add: "paid by" only for an expense of a shared space.
        if ($workspace->type !== 'personal' && $data['type'] === Transaction::EXPENSE && Installed::split()) {
            $data['paid_by'] = $data['paid_by'] ?? 'joint';
        } else {
            unset($data['paid_by']);
        }

        $review = false;
        try {
            $tx = DB::transaction(function () use ($workspace, $request, $data, $uuid, &$review) {
                // The month was closed while the expense waited on the device: nobody can be
                // asked now, so it is saved and the month is marked to review (never reopened).
                // A month settled between members stays locked: the person changes the date.
                try {
                    $this->transactions->guardClosedMonth($workspace, $data['occurred_on'], null);
                } catch (ValidationException $e) {
                    if (! array_key_exists('closed_month', $e->errors())) {
                        throw $e;
                    }
                    $this->transactions->guardClosedMonth($workspace, $data['occurred_on'], TransactionService::CLOSED_REVIEW);
                    $review = true;
                }

                return $this->transactions->create($workspace, $request->user(), $data, $uuid);
            });
        } catch (QueryException $e) {
            // Two sendings at the same moment: the unique key let only one through.
            $existing = $this->find($uuid);
            if (! $existing) {
                throw $e;
            }

            return $this->already($existing, $request);
        }

        return response()->json([
            'status' => 'created',
            'id' => $tx->public_id,
            'review' => $review,
            'month' => $review ? Format::month(CarbonImmutable::parse($tx->occurred_on)->startOfMonth()) : null,
        ], 201);
    }

    private function find(string $uuid): ?Transaction
    {
        return Transaction::query()->withTrashed()->where('client_uuid', $uuid)->first();
    }

    private function already(Transaction $tx, Request $request): JsonResponse
    {
        if ($tx->created_by !== $request->user()->id) {
            return response()->json(['status' => 'conflict', 'message' => __('offline.errors.conflict')], 409);
        }

        return response()->json(['status' => $tx->trashed() ? 'deleted' : 'duplicate', 'id' => $tx->public_id]);
    }
}
