<?php

namespace App\Services;

use App\Http\Resources\API\V1\Expense\ExpenseResource;
use App\Http\Resources\API\V1\Request\RequestResource;
use App\Http\Resources\API\V1\SaleInvoice\SaleInvoiceResource;
use App\Models\Expense;
use App\Models\Network;
use App\Models\NetworkPos;
use App\Models\NetworkUser;
use App\Models\NetworkWallet;
use App\Models\OperationalDocumentSnapshot;
use App\Models\Pos;
use App\Models\PosUser;
use App\Models\PosWallet;
use App\Models\Request as RequestModel;
use App\Models\SaleInvoice;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OperationalDocumentSnapshotService
{
    public function __construct(private readonly TenantPermissionService $tenantPermissions) {}

    public function create(
        User $user,
        string $documentType,
        int $documentId,
        int $networkId,
        ?int $requestedPosId,
        string $templateId,
        string $templateVersion
    ): OperationalDocumentSnapshot {
        // Version 1.1.0 introduces the unified A5 landscape document layout.
        // Keep 1.0.0 valid for clients rendering historical snapshots, while the
        // updated NetSales client requests 1.1.0 to force a new immutable artifact.
        $allowedTemplates = [
            'sale_invoice' => ['netsales.invoice.executive' => ['1.0.0', '1.1.0']],
            'expense' => ['netsales.expense.voucher.executive' => ['1.0.0', '1.1.0']],
            'request' => ['netsales.request.procurement.executive' => ['1.0.0', '1.1.0']],
        ];
        if (! in_array($templateVersion, $allowedTemplates[$documentType][$templateId] ?? [], true)) {
            throw ValidationException::withMessages([
                'template_id' => ['قالب المستند أو إصداره غير معتمد للإصدار الرسمي.'],
            ]);
        }

        return DB::transaction(function () use (
            $user,
            $documentType,
            $documentId,
            $networkId,
            $requestedPosId,
            $templateId,
            $templateVersion
        ): OperationalDocumentSnapshot {
            $source = $this->resolveSource($documentType, $documentId, $networkId, $requestedPosId);
            $posId = $source['pos_id'];
            $this->authorize($user, $documentType, $networkId, $posId);

            $lastVersion = OperationalDocumentSnapshot::query()
                ->where('document_type', $documentType)
                ->where('document_id', $documentId)
                ->lockForUpdate()
                ->max('document_version');

            $payload = $source['payload'];
            $currencyCode = $this->resolveCurrency($networkId, $posId);
            $hashableSnapshot = [
                'schema_version' => 1,
                'currency_code' => $currencyCode,
                'template_id' => $templateId,
                'template_version' => $templateVersion,
                'source_snapshot' => $payload,
            ];
            $encoded = json_encode(
                $hashableSnapshot,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
            );
            $snapshotHash = hash('sha256', $encoded);

            $existing = OperationalDocumentSnapshot::query()
                ->where('document_type', $documentType)
                ->where('document_id', $documentId)
                ->where('template_id', $templateId)
                ->where('template_version', $templateVersion)
                ->where('snapshot_sha256', $snapshotHash)
                ->first();
            if ($existing) {
                return $existing;
            }

            return OperationalDocumentSnapshot::query()->create([
                'snapshot_uuid' => (string) Str::uuid(),
                'network_id' => $networkId,
                'pos_id' => $posId,
                'document_type' => $documentType,
                'document_id' => $documentId,
                'document_version' => ((int) $lastVersion) + 1,
                'document_reference' => $source['reference'],
                'template_id' => $templateId,
                'template_version' => $templateVersion,
                'schema_version' => 1,
                'currency_code' => $currencyCode,
                'source_snapshot' => $payload,
                'snapshot_sha256' => $snapshotHash,
                'issued_at' => now('Asia/Aden'),
                'created_by' => $user->user_id,
            ]);
        }, 3);
    }

    public function storeArtifact(
        User $user,
        string $snapshotUuid,
        UploadedFile $artifact
    ): OperationalDocumentSnapshot {
        return DB::transaction(function () use ($user, $snapshotUuid, $artifact): OperationalDocumentSnapshot {
            $snapshot = OperationalDocumentSnapshot::query()
                ->where('snapshot_uuid', $snapshotUuid)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorize(
                $user,
                $snapshot->document_type,
                (int) $snapshot->network_id,
                $snapshot->pos_id ? (int) $snapshot->pos_id : null,
                true
            );

            if ($snapshot->artifact_path !== null) {
                // Idempotent retry: the first immutable artifact remains canonical.
                return $snapshot;
            }

            $realPath = $artifact->getRealPath();
            $signature = $realPath === false ? false : file_get_contents($realPath, false, null, 0, 5);
            if ($signature !== '%PDF-') {
                throw ValidationException::withMessages([
                    'artifact' => ['الملف المرفوع لا يحمل ترويسة PDF صالحة.'],
                ]);
            }

            $artifactHash = hash_file('sha256', $realPath);
            $artifactSize = $artifact->getSize();
            if (! is_string($artifactHash) || $artifactSize === false || $artifactSize < 5) {
                throw new \RuntimeException('DOCUMENT_ARTIFACT_INTEGRITY_READ_FAILED');
            }

            $path = 'operational-documents/'.$snapshot->network_id.'/'.$snapshot->document_type.'/'.$snapshot->snapshot_uuid.'.pdf';
            $storedPath = Storage::disk('protected')->putFileAs(
                dirname($path),
                $artifact,
                basename($path)
            );
            if ($storedPath === false) {
                throw new \RuntimeException('DOCUMENT_ARTIFACT_STORAGE_FAILED');
            }

            try {
                $snapshot->forceFill([
                    'artifact_path' => $storedPath,
                    'artifact_sha256' => $artifactHash,
                    'artifact_size' => $artifactSize,
                ])->save();
            } catch (\Throwable $exception) {
                Storage::disk('protected')->delete($storedPath);
                throw $exception;
            }

            return $snapshot->fresh();
        }, 3);
    }

    public function authorizeSnapshot(User $user, OperationalDocumentSnapshot $snapshot): void
    {
        $this->authorize(
            $user,
            $snapshot->document_type,
            (int) $snapshot->network_id,
            $snapshot->pos_id ? (int) $snapshot->pos_id : null,
            true
        );
    }

    /** @return array<string, mixed> */
    private function resolveSource(string $type, int $id, int $networkId, ?int $posId): array
    {
        return match ($type) {
            'sale_invoice' => $this->invoiceSource($id, $networkId, $posId),
            'expense' => $this->expenseSource($id, $networkId, $posId),
            'request' => $this->requestSource($id, $networkId, $posId),
            default => throw ValidationException::withMessages([
                'document_type' => ['نوع المستند غير مدعوم.'],
            ]),
        };
    }

    /** @return array<string, mixed> */
    private function invoiceSource(int $id, int $networkId, ?int $posId): array
    {
        $invoice = SaleInvoice::query()
            ->with([
                'network',
                'pos',
                'request',
                'createdBy',
                'items' => fn ($query) => $query->lockForUpdate(),
                'items.voucherPackage',
            ])
            ->where('network_id', $networkId)
            ->when($posId !== null, fn ($query) => $query->where('pos_id', $posId))
            ->lockForUpdate()
            ->findOrFail($id);

        return [
            'pos_id' => $invoice->pos_id ? (int) $invoice->pos_id : null,
            'reference' => $invoice->invoice_uuid,
            'payload' => $this->sanitizeUserIdentities(
                SaleInvoiceResource::make($invoice)->resolve(request()),
                ['created_by_user']
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function expenseSource(int $id, int $networkId, ?int $posId): array
    {
        if ($posId !== null) {
            throw new AuthorizationException('المصروفات التشغيلية تتبع نطاق الشبكة ولا تقبل نطاق نقطة البيع.');
        }

        $expense = Expense::query()
            ->with([
                'network',
                'createdBy',
                'items' => fn ($query) => $query->lockForUpdate(),
                'attachments' => fn ($query) => $query->lockForUpdate(),
            ])
            ->where('network_id', $networkId)
            ->lockForUpdate()
            ->findOrFail($id);

        return [
            'pos_id' => null,
            'reference' => $expense->expense_uuid,
            'payload' => $this->sanitizeExpenseSnapshot(
                $this->sanitizeUserIdentities(
                    ExpenseResource::make($expense)->resolve(request()),
                    ['created_by_user']
                )
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function requestSource(int $id, int $networkId, ?int $posId): array
    {
        $request = RequestModel::query()
            ->with([
                'network',
                'pos',
                'createdBy',
                'reviewedBy',
                'items.voucherPackage',
                'invoice.items',
            ])
            ->where('network_id', $networkId)
            ->when($posId !== null, fn ($query) => $query->where('pos_id', $posId))
            ->lockForUpdate()
            ->findOrFail($id);

        $payload = RequestResource::make($request)->resolve(request());

        // Resolve the two audit identities directly from their eagerly loaded
        // model relations. This avoids dropping the identity when nested
        // JsonResource values are conditionally omitted by resource filtering.
        $payload['created_by_user'] = $request->createdBy
            ? [
                'user_id' => (int) $request->createdBy->user_id,
                'user_full_name' => (string) $request->createdBy->user_full_name,
            ]
            : null;
        $payload['reviewed_by_user'] = $request->reviewedBy
            ? [
                'user_id' => (int) $request->reviewedBy->user_id,
                'user_full_name' => (string) $request->reviewedBy->user_full_name,
            ]
            : null;

        return [
            'pos_id' => $request->pos_id ? (int) $request->pos_id : null,
            'reference' => $request->request_uuid,
            'payload' => $this->sanitizeUserIdentities(
                $payload,
                ['created_by_user', 'reviewed_by_user']
            ),
        ];
    }

    /**
     * Keep only the identity required to render the official audit trail.
     * User contact, security, session and role data must not be copied into a
     * permanent document snapshot.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $identityKeys
     * @return array<string, mixed>
     */
    private function sanitizeUserIdentities(array $payload, array $identityKeys): array
    {
        foreach ($identityKeys as $key) {
            $identity = $payload[$key] ?? null;
            if ($identity instanceof JsonResource) {
                $identity = $identity->resolve(request());
            }

            if (! is_array($identity)) {
                $payload[$key] = null;

                continue;
            }

            $payload[$key] = [
                'user_id' => isset($identity['user_id']) ? (int) $identity['user_id'] : null,
                'user_full_name' => isset($identity['user_full_name'])
                    ? (string) $identity['user_full_name']
                    : null,
            ];
        }

        return $payload;
    }

    /**
     * Keep attachment metadata needed by the voucher, never storage paths or URLs.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizeExpenseSnapshot(array $payload): array
    {
        $attachments = $payload['attachments'] ?? [];
        $payload['attachments'] = [];

        if (is_array($attachments)) {
            foreach ($attachments as $attachment) {
                if (! is_array($attachment)) {
                    continue;
                }
                $payload['attachments'][] = [
                    'attachment_id' => isset($attachment['attachment_id'])
                        ? (int) $attachment['attachment_id']
                        : null,
                    'attachment_name' => isset($attachment['attachment_name'])
                        ? (string) $attachment['attachment_name']
                        : '',
                    'attachment_mime' => isset($attachment['attachment_mime'])
                        ? (string) $attachment['attachment_mime']
                        : null,
                    'attachment_size' => isset($attachment['attachment_size'])
                        ? (int) $attachment['attachment_size']
                        : 0,
                    'file_url' => null,
                ];
            }
        }

        return $payload;
    }

    private function authorize(
        User $user,
        string $documentType,
        int $networkId,
        ?int $posId,
        bool $forExport = false
    ): void {
        $network = Network::query()->findOrFail($networkId);
        $networkScope = (int) $network->owner_id === (int) $user->user_id
            || NetworkUser::query()->where('network_id', $networkId)
                ->where('user_id', $user->user_id)->where('status', 'ACTIVE')->exists();

        $posScope = false;
        if ($posId !== null) {
            $activeLink = NetworkPos::query()->where('network_id', $networkId)
                ->where('pos_id', $posId)->where('status', true)->exists();
            if (! $activeLink) {
                throw new AuthorizationException('نقطة البيع غير مرتبطة بهذه الشبكة أو أن الارتباط غير نشط.');
            }

            $posOwner = Pos::query()
                ->where('pos_id', $posId)
                ->where('owner_id', $user->user_id)
                ->exists();
            $posMember = PosUser::query()
                ->where('pos_id', $posId)
                ->where('user_id', $user->user_id)
                ->where('status', 'ACTIVE')
                ->exists();
            $posScope = $posOwner || $posMember;
        }

        [$viewPermission, $exportPermission] = match ($documentType) {
            'sale_invoice' => ['sales.view', 'sales.export'],
            'expense' => ['expenses.view', 'expenses.export'],
            'request' => ['requests.view', 'requests.export'],
            default => [null, null],
        };

        $hasNetworkPermission = is_string($viewPermission)
            && $networkScope
            && $this->tenantPermissions->allowsNetwork($user, $networkId, $viewPermission)
            && (! $forExport
                || (is_string($exportPermission)
                    && $this->tenantPermissions->allowsNetwork($user, $networkId, $exportPermission)));
        $hasPosPermission = is_string($viewPermission)
            && $posId !== null
            && $posScope
            && $this->tenantPermissions->allowsPos($user, $posId, $viewPermission)
            && (! $forExport
                || (is_string($exportPermission)
                    && $this->tenantPermissions->allowsPos($user, $posId, $exportPermission)));

        if (! $hasNetworkPermission && ! $hasPosPermission) {
            $message = $forExport
                ? 'لا تملك صلاحية عرض المستند وتصديره ضمن نطاق الشبكة أو نقطة البيع.'
                : 'لا تملك صلاحية عرض هذا المستند ضمن نطاق الشبكة أو نقطة البيع.';
            throw new AuthorizationException($message);
        }
    }

    private function resolveCurrency(int $networkId, ?int $posId): string
    {
        $networkCurrency = NetworkWallet::withTrashed()
            ->where('network_id', $networkId)
            ->value('currency_code');
        $networkCurrency = $this->requireCurrencyCode($networkCurrency, 'network_wallet');

        if ($posId === null) {
            return $networkCurrency;
        }

        $posCurrency = PosWallet::withTrashed()
            ->where('network_id', $networkId)
            ->where('pos_id', $posId)
            ->value('currency_code');
        $posCurrency = $this->requireCurrencyCode($posCurrency, 'pos_wallet');

        if ($networkCurrency !== $posCurrency) {
            throw ValidationException::withMessages([
                'currency_code' => [
                    'عملة محفظة الشبكة لا تطابق عملة محفظة نقطة البيع؛ لا يمكن إصدار مستند موحد العملة.',
                ],
            ]);
        }

        return $networkCurrency;
    }

    private function requireCurrencyCode(mixed $value, string $source): string
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages([
                'currency_code' => ["تعذر تحديد رمز العملة من مصدر العملة المعتمد: {$source}."],
            ]);
        }

        $currencyCode = strtoupper(trim($value));
        if (preg_match('/^[A-Z]{3}$/D', $currencyCode) !== 1) {
            throw ValidationException::withMessages([
                'currency_code' => ["رمز العملة غير صالح في مصدر العملة المعتمد: {$source}."],
            ]);
        }

        return $currencyCode;
    }
}
