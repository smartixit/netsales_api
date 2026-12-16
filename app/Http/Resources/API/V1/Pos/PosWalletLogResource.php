<?php

namespace App\Http\Resources\API\V1\Pos;

use App\Enums\WalletOperationType;
use App\Http\Resources\API\V1\User\UserResource;
use App\Models\PosWalletLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PosWalletLog
 */
class PosWalletLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'log_id' => $this->log_id,
            'wallet_id' => $this->wallet_id,
            'transfer_id' => $this->transfer_id,
            'origin_type' => $this->origin_type,

            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_uuid' => $this->source_uuid,
            'source' => $this->source_type === null
                ? null
                : [
                    'type' => $this->source_type,
                    'id' => $this->source_id,
                    'uuid' => $this->source_uuid,
                    'label' => match ($this->source_type) {
                        'SALES_INVOICE' => 'فاتورة مبيعات',
                        'EXPENSE' => 'مصروف تشغيلي',
                        default => 'مصدر حركة',
                    },
                ],
            'log_operation_type' => $this->log_operation_type instanceof WalletOperationType ? $this->log_operation_type->value : $this->log_operation_type,
            'log_operation_type_label' => $this->log_operation_type instanceof WalletOperationType
                ? $this->log_operation_type->label()
                : (WalletOperationType::tryFrom((string) $this->log_operation_type)?->label()),
            'log_amount' => (float) $this->log_amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'balance_snapshot_source' => $this->balance_snapshot_source,
            'currency_code' => $this->currency_code,
            'log_statement' => $this->log_statement,
            'log_date' => $this->log_date ? Carbon::parse($this->log_date)->toDateTimeString() : null,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at ? Carbon::parse($this->created_at)->toDateTimeString() : null,
            'updated_at' => $this->updated_at ? Carbon::parse($this->updated_at)->toDateTimeString() : null,

            // Eager Loaded Relationships
            'wallet' => $this->whenLoaded('wallet', fn () => new PosWalletResource($this->wallet)),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => new UserResource($this->createdBy)),

            'transfer' => $this->whenLoaded('transfer', function (): ?array {
                $transfer = $this->transfer;
                if ($transfer === null) {
                    return null;
                }

                $networkWallet = $transfer->networkWallet;
                $posWallet = $transfer->posWallet;

                return [
                    'transfer_id' => $transfer->transfer_id,
                    'transfer_uuid' => $transfer->transfer_uuid,
                    'direction' => $transfer->direction,
                    'status' => $transfer->status,
                    'is_reversal' => (bool) $transfer->is_reversal,
                    'original_transfer_id' => $transfer->original_transfer_id,
                    'amount' => (float) $transfer->amount,
                    'statement' => $transfer->statement,
                    'network_name' => $networkWallet?->network?->network_name,
                    'pos_name' => $posWallet?->pos?->pos_name,
                    'network_wallet_reference' => $networkWallet?->wallet_uuid,
                    'pos_wallet_reference' => $posWallet?->wallet_uuid,
                ];
            }),
        ];
    }
}
