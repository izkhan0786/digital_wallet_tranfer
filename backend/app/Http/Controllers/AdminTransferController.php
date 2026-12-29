<?php

namespace App\Http\Controllers;

use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AdminTransferController extends Controller
{
    public function __construct(private readonly TransferService $transferService)
    {
    }

    public function pending(Request $request): AnonymousResourceCollection
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        $transfers = Transfer::query()
            ->with(['sender:id,name,email', 'receiver:id,name,email'])
            ->where('status', Transfer::STATUS_PENDING)
            ->latest('id')
            ->paginate($perPage);

        return TransferResource::collection($transfers);
    }

    public function approve(Request $request, Transfer $transfer): TransferResource
    {
        Gate::authorize('approve', $transfer);

        $approved = $this->transferService->approveTransfer($transfer, $request->user());

        return new TransferResource($approved);
    }
}
