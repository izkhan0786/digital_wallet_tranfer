<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListTransfersRequest;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transferService)
    {
    }

    public function index(ListTransfersRequest $request): AnonymousResourceCollection
    {
        $userId = $request->user()->id;
        $status = $request->validated('status');
        $perPage = (int) ($request->validated('per_page') ?? 10);

        $transfers = Transfer::query()
            ->with(['sender:id,name,email', 'receiver:id,name,email'])
            ->where(static function ($query) use ($userId): void {
                $query->where('sender_id', $userId)
                    ->orWhere('receiver_id', $userId);
            })
            ->when($status, static fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate($perPage);

        return TransferResource::collection($transfers);
    }

    public function store(StoreTransferRequest $request): JsonResponse
    {
        $result = $this->transferService->initiateTransfer(
            sender: $request->user(),
            beneficiaryUserId: (int) $request->validated('beneficiary_user_id'),
            amount: (string) $request->validated('amount'),
            idempotencyKey: $request->header('Idempotency-Key')
        );

        $statusCode = $result['replayed']
            ? Response::HTTP_OK
            : Response::HTTP_CREATED;

        return (new TransferResource($result['transfer']))
            ->additional(['meta' => ['idempotent_replay' => $result['replayed']]])
            ->response()
            ->setStatusCode($statusCode);
    }

    public function cancel(Transfer $transfer): TransferResource
    {
        Gate::authorize('cancel', $transfer);

        $cancelled = $this->transferService->cancelTransfer($transfer);

        return new TransferResource($cancelled);
    }
}
