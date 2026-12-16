<?php

namespace App\Services;

use App\Enums\InvoicePaymentStatus;
use App\Enums\NotificationType;
use App\Enums\SaleType;
use App\Enums\SmsMessageType;
use App\Enums\WalletOperationType;
use App\Http\Requests\API\V1\SaleInvoice\StoreSaleInvoiceRequest;
use App\Http\Requests\API\V1\SaleInvoice\UpdateSaleInvoiceRequest;
use App\Interfaces\NetworkPosRepositoryInterface;
use App\Interfaces\NetworkRepositoryInterface;
use App\Interfaces\NetworkWalletLogRepositoryInterface;
use App\Interfaces\NetworkWalletRepositoryInterface;
use App\Interfaces\PosRepositoryInterface;
use App\Interfaces\PosWalletLogRepositoryInterface;
use App\Interfaces\PosWalletRepositoryInterface;
use App\Interfaces\SaleInvoiceItemRepositoryInterface;
use App\Interfaces\SaleInvoiceRepositoryInterface;
use App\Interfaces\VoucherPackageRepositoryInterface;
use App\Models\NetworkWallet;
use App\Models\PosWallet;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceItem;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * خدمة فواتير مبيعات الكروت والتسوية المالية الآلية (Enterprise Sale Invoice Service).
 */
class SaleInvoiceService
{
    public function __construct(
        protected SaleInvoiceRepositoryInterface $saleInvoiceRepository,
        protected SaleInvoiceItemRepositoryInterface $saleInvoiceItemRepository,
        protected VoucherPackageRepositoryInterface $voucherPackageRepository,
        protected VoucherPackageDiscountService $voucherPackageDiscountService,
        protected PosWalletRepositoryInterface $posWalletRepository,
        protected NetworkWalletRepositoryInterface $networkWalletRepository,
        protected PosWalletLogRepositoryInterface $posWalletLogRepository,
        protected NetworkWalletLogRepositoryInterface $networkWalletLogRepository,
        protected NetworkRepositoryInterface $networkRepository,
        protected PosRepositoryInterface $posRepository,
        protected PosWalletService $posWalletService,
        protected NotificationService $notificationService,
        protected ?NetworkPosRepositoryInterface $networkPosRepository = null,
        protected ?RequestPricingReviewService $requestPricingReviewService = null,
        protected ?OutboxService $outboxService = null
    ) {
        $this->networkPosRepository = $networkPosRepository ?? app(NetworkPosRepositoryInterface::class);
        $this->requestPricingReviewService = $requestPricingReviewService ?? app(RequestPricingReviewService::class);
        $this->outboxService = $outboxService ?? app(OutboxService::class);
    }

    /**
     * جلب قائمة فواتير المبيعات مع الفلترة والترقيم بالمؤشر.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, SaleInvoice>|CursorPaginator<int, SaleInvoice>
     */
    public function getFiltered(array $filters = []): Collection|CursorPaginator
    {
        return $this->saleInvoiceRepository->getFiltered($filters, ['network', 'pos', 'createdBy', 'items.voucherPackage']);
    }

    /**
     * جلب الفواتير المحذوفة مؤقتاً.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, SaleInvoice>|CursorPaginator<int, SaleInvoice>
     */
    public function getTrashed(array $filters = []): Collection|CursorPaginator
    {
        return $this->saleInvoiceRepository->getTrashedFiltered($filters, ['network', 'pos']);
    }

    /**
     * عرض تفاصيل فاتورة مبيعات محددة.
     */
    public function getById(int $invoiceId): SaleInvoice
    {
        /** @var SaleInvoice $invoice */
        $invoice = $this->saleInvoiceRepository->findById($invoiceId);
        $invoice->loadMissing(['network', 'pos', 'createdBy', 'items.voucherPackage']);

        return $invoice;
    }

    /**
     * توليد فاتورة مبيعات رقمية آلياً من طلب معتمد مع تطبيق الخصومات والتسوية المالية اللحظية.
     * يدعم النمط المرن بالسماح بتمرير تعديلات اختيارية على نوع البيع والبنود دون تعديل سجل الطلب الأصلي.
     *
     * @param  array<int, array{package_id: int, voucher_count: int, voucher_price?: float, item_discount?: float}>|null  $overrideItems
     */
    public function generateFromRequest(
        RequestModel $request,
        int $userId,
        ?SaleType $overrideSaleType = null,
        ?array $overrideItems = null,
        ?float $paidAmount = null
    ): SaleInvoice {
        return DB::transaction(function () use ($request, $userId, $overrideSaleType, $overrideItems, $paidAmount): SaleInvoice {
            if ($overrideSaleType !== null && $overrideSaleType->value !== $request->getRawOriginal('sale_type')) {
                throw ValidationException::withMessages([
                    'sale_type' => ['لا يُسمح بتعديل نوع البيع (كاش/آجل) المتفق عليه في الطلب الأصلي من قِبل الشبكة.'],
                ]);
            }

            $networkId = (int) $request->network_id;
            $posId = (int) $request->pos_id;

            // 0. التحقق من نشاط الشبكة ونقطة البيع
            $network = $request->relationLoaded('network') ? $request->network : $this->networkRepository->findById($networkId);
            $network->ensureActive();

            $pos = $request->relationLoaded('pos') ? $request->pos : $this->posRepository->findById($posId);
            $pos->ensureActive();

            // التحقق من ارتباط نقطة البيع بالشبكة وتفعيله
            $link = $this->networkPosRepository->findByNetworkAndPos($networkId, $posId);
            if (! $link) {
                throw ValidationException::withMessages([
                    'pos_id' => ['نقطة البيع المحددة غير مرتبطة بمزود الشبكة هذا.'],
                ]);
            }
            $link->ensureActive();

            // 1. استخراج بنود الفاتورة (من التعديل الاختياري أو من بنود الطلب الأصلية دون المساس بالطلب)
            $hasOverrideItems = ! empty($overrideItems);
            $itemsSource = $hasOverrideItems
            ? $overrideItems
            : $request->items()->with('voucherPackage')->get();

            if (count($itemsSource) === 0) {
                throw ValidationException::withMessages([
                    'items' => ['الطلب لا يحتوي على أي باقات.'],
                ]);
            }

            // 2. التحقق من محفظة الشبكة أولاً وفق ترتيب الأقفال العالمي الموحد لمنع التعارض الحبيبي (Deadlock Prevention: Request -> NetworkWallet -> PosWallet)
            $networkWallet = $this->networkWalletRepository->findByNetworkId($networkId, true);
            if (! $networkWallet) {
                throw ValidationException::withMessages([
                    'network_wallet' => ['لم يتم العثور على محفظة مالية مسجلة للشبكة لإيداع مستحقات الفاتورة.'],
                ]);
            }
            $networkWallet->ensureActive();

            // 3. التحقق من محفظة نقطة البيع ثانياً بقفل متشائم
            $posWallet = $this->posWalletRepository->findByNetworkAndPos($networkId, $posId, true);
            if (! $posWallet) {
                throw ValidationException::withMessages([
                    'pos_wallet' => ['لا توجد محفظة مالية لنقطة البيع لدى هذه الشبكة لإتمام السداد والفوترة.'],
                ]);
            }
            $posWallet->ensureActive();
            $currencyCode = $this->assertMatchingWalletCurrencies($networkWallet, $posWallet);

            // 4. احتساب أسعار وخصومات الباقات وحسم التسعير السيادي وفق نوع البيع بالأعداد الصحيحة (Minor Units)
            $effectiveSaleType = $request->sale_type ?? SaleType::CASH;
            $itemsData = [];
            $totalInvoiceAmountMinor = 0;

            foreach ($itemsSource as $item) {
                if ($hasOverrideItems) {
                    $packageId = (int) $item['package_id'];
                    $voucherCount = (int) $item['voucher_count'];
                    $token = $item['pricing_token'] ?? null;

                    // حسم التسعير السيادي: البند الأصلي يحتفظ بسعره وخصمه وقت الطلب، والبند الجديد يحتفظ بسعره وخصمه المجمدين (مع حظر إعادة التسعير الصامت)
                    $pricing = $this->requestPricingReviewService->resolveItemPricing(
                        $request,
                        $packageId,
                        $token,
                        $effectiveSaleType,
                        requireValidToken: true
                    );

                    $package = $pricing['package'];
                    $voucherPrice = (float) $pricing['voucher_price'];
                    $itemDiscount = (float) $pricing['item_discount'];
                    $isCustomDiscount = $pricing['is_custom_discount'];
                } else {
                    /** @var RequestItem $item */
                    $package = $item->voucherPackage ?? $this->voucherPackageRepository->findById($item->package_id);
                    $package->ensureActive();
                    $voucherCount = (int) $item->voucher_count;
                    // الاحتفاظ بالأسعار والخصومات الملتقطة عند إنشاء الطلب الأصلي
                    $voucherPrice = (float) (($item->voucher_price ?? 0) > 0 ? $item->voucher_price : $package->package_voucher_price);
                    $itemDiscount = (float) ($item->item_discount ?? 0.0);
                    $isCustomDiscount = $item->is_custom_discount;
                }

                $itemModel = new SaleInvoiceItem([
                    'package_id' => $package->package_id,
                    'voucher_price' => $voucherPrice,
                    'voucher_count' => $voucherCount,
                    'item_discount' => $itemDiscount,
                    'is_custom_discount' => $isCustomDiscount,
                ]);
                $netAmountMinor = $itemModel->calculateLineTotalMinor();
                $netAmount = (float) DecimalAmount::fromMinorUnits($netAmountMinor);
                $totalInvoiceAmountMinor = DecimalAmount::add($totalInvoiceAmountMinor, $netAmountMinor);

                $itemsData[] = [
                    'package_id' => $package->package_id,
                    'voucher_price' => $voucherPrice,
                    'voucher_count' => $voucherCount,
                    'item_discount' => $itemDiscount,
                    'is_custom_discount' => $isCustomDiscount,
                    'item_total_amount' => $netAmount,
                ];
            }

            // 5. تطبيق المنطق المحاسبي الصارم بالأعداد الصحيحة للعملة الصغرى (Minor Units)
            $totalInvoiceAmount = (float) DecimalAmount::fromMinorUnits($totalInvoiceAmountMinor);

            if ($effectiveSaleType === SaleType::CASH) {
                // البيع النقدي: تم تسليم المبلغ نقداً يداً بيد خارج المحفظة
                $saleType = SaleType::CASH;
                $paidAmount = $totalInvoiceAmount;
                $remainingAmount = 0.00;
                $paymentStatus = InvoicePaymentStatus::PAID;
                $isCashSale = true;
            } else {
                $saleType = SaleType::CREDIT;

                // احتساب الدفعة النقدية المقبوضة كاش مقدماً (إن وُجدت)
                $clientCashPaidMinor = 0;
                if ($paidAmount !== null) {
                    $clientCashPaidMinor = DecimalAmount::toMinorUnits(max(0.0, (float) $paidAmount));
                    if ($clientCashPaidMinor > $totalInvoiceAmountMinor) {
                        throw ValidationException::withMessages([
                            'paid_amount' => ['لا يمكن أن يتجاوز المبلغ المقبوض نقداً إجمالي قيمة الفاتورة.'],
                        ]);
                    }
                }

                // المبلغ المتبقي على الفاتورة بعد خصم الدفعة النقدية الكاش
                $unpaidAfterCashMinor = $totalInvoiceAmountMinor - $clientCashPaidMinor;

                // التحقق من السقف الائتماني المعتمد (Credit Limit / Overdraft)
                $posBalanceMinor = DecimalAmount::toMinorUnits($posWallet->wallet_balance);
                $projectedBalanceMinor = DecimalAmount::add($posBalanceMinor, -$unpaidAfterCashMinor);

                if ($projectedBalanceMinor < 0) {
                    if ($posWallet->credit_limit === null) {
                        throw ValidationException::withMessages([
                            'pos_wallet' => ['لا يُسمح بالبيع الآجل لنقطة البيع هذه لعدم منحها سقفاً ائتمانياً معتمداً من قِبل مزود الشبكة.'],
                        ]);
                    }

                    $maxCreditLimitMinor = DecimalAmount::toMinorUnits($posWallet->credit_limit);
                    if ($projectedBalanceMinor < -$maxCreditLimitMinor) {
                        $formattedLimit = formatWithCurrency(DecimalAmount::fromMinorUnits($maxCreditLimitMinor));
                        throw ValidationException::withMessages([
                            'pos_wallet' => ["تجاوزت هذه الفاتورة الحد الأقصى لسقف الائتمان المعتمد لمحفظة نقطة البيع ({$formattedLimit})."],
                        ]);
                    }
                }

                $existingCreditMinor = max(0, $posBalanceMinor);
                $coveredFromWalletMinor = min($existingCreditMinor, $unpaidAfterCashMinor);
                $paidAmountMinor = $clientCashPaidMinor + $coveredFromWalletMinor;
                $remainingAmountMinor = $totalInvoiceAmountMinor - $paidAmountMinor;

                $paidAmount = (float) DecimalAmount::fromMinorUnits($paidAmountMinor);
                $remainingAmount = (float) DecimalAmount::fromMinorUnits($remainingAmountMinor);
                $paymentStatus = ($remainingAmountMinor <= 0)
                    ? InvoicePaymentStatus::PAID
                    : (($paidAmountMinor > 0) ? InvoicePaymentStatus::PARTIALLY_PAID : InvoicePaymentStatus::UNPAID);
                $isCashSale = false;
            }

            // 6. إنشاء فاتورة المبيعات الرسمية
            /** @var SaleInvoice $invoice */
            $invoice = $this->saleInvoiceRepository->create([
                'network_id' => $networkId,
                'pos_id' => $posId,
                'request_id' => $request->request_id,
                'sale_type' => $saleType,
                'invoice_total_amount' => $totalInvoiceAmount,
                'paid_amount' => $isCashSale ? $totalInvoiceAmount : $paidAmount,
                'remaining_amount' => $isCashSale ? 0.00 : $remainingAmount,
                'payment_status' => $paymentStatus,
                'invoice_date' => now('Asia/Aden'),
                'created_by' => $userId,
            ]);

            // 7. حفظ بنود الفاتورة
            $this->saleInvoiceItemRepository->createManyForInvoice($invoice->invoice_id, $itemsData);

            // 8. التسوية المالية المزدوجة المحاسبية:
            // في البيع النقدي (CASH): تم استلام المبلغ نقداً يداً بيد. يسجل قيد مزدوج في سجل كشف حساب محفظة الوكيل (استحقاق ثم سداد فوري) لتوثيق حركة الفاتورة دون المساس بالرصيد، ويودع المبلغ في محفظة الشبكة كإيراد مبيعات محصل.
            // في البيع الآجل (CREDIT): يتم الخصم من محفظة الوكيل كمديونية/سحب على المكشوف تحت السقف الائتماني المعتمد.
            if ($isCashSale) {
                $posBalanceAfter = (float) $posWallet->wallet_balance;

                // قيدان متسلسلان في دفتر الأستاذ دون تغيير صافي رصيد POS في البيع النقدي.
                $cashSaleAmountMinor = DecimalAmount::toMinorUnits($totalInvoiceAmount);
                $posBalanceBeforeMinor = DecimalAmount::toMinorUnits($posWallet->wallet_balance);
                $posBalanceAfterDebitMinor = DecimalAmount::add($posBalanceBeforeMinor, -$cashSaleAmountMinor);
                $posBalanceBefore = DecimalAmount::fromMinorUnits($posBalanceBeforeMinor);
                $posBalanceAfterDebit = DecimalAmount::fromMinorUnits($posBalanceAfterDebitMinor);

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    $totalInvoiceAmount,
                    "استحقاق فاتورة مبيعات كروت نقدية (#{$invoice->invoice_uuid}) ناتجة عن الطلب (#{$request->request_uuid})",
                    $userId,
                    balanceBefore: $posBalanceBefore,
                    balanceAfter: $posBalanceAfterDebit,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    $totalInvoiceAmount,
                    "سداد نقدي فوري للفاتورة (#{$invoice->invoice_uuid}) ناتجة عن الطلب (#{$request->request_uuid})",
                    $userId,
                    balanceBefore: $posBalanceAfterDebit,
                    balanceAfter: $posBalanceBefore,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );
            } else {
                $this->posWalletRepository->decrementBalance($posWallet->wallet_id, $totalInvoiceAmount);
                $posBalanceAfter = round((float) $posWallet->wallet_balance - $totalInvoiceAmount, 2);

                $posStatement = ($paidAmount > 0.001)
                    ? "سداد فاتورة كروت بالبيع الآجل (#{$invoice->invoice_uuid}) مدفوعة جزئياً من الرصيد والنقد: ({$paidAmount})، متبقي آجل: ({$remainingAmount}) - رصيد المحفظة الحالي: ({$posBalanceAfter}) ناتجة عن الطلب (#{$request->request_uuid})"
                    : "سداد فاتورة كروت بالبيع الآجل (#{$invoice->invoice_uuid}) لعدم كفاية الرصيد النقدي - رصيد مدين على الوكيل: ({$posBalanceAfter}) ناتجة عن الطلب (#{$request->request_uuid})";

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    $totalInvoiceAmount,
                    $posStatement,
                    $userId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                // إذا وُجدت دفعة نقدية كاش مقبوضة، تُسجل في كشف حساب المحفظة لتعويض ما سُدد نقداً
                if ($clientCashPaidMinor > 0) {
                    $clientCashPaid = (float) DecimalAmount::fromMinorUnits($clientCashPaidMinor);
                    $this->posWalletRepository->incrementBalance($posWallet->wallet_id, $clientCashPaid);
                    $this->posWalletLogRepository->createLog(
                        $posWallet->wallet_id,
                        WalletOperationType::DEPOSIT,
                        $clientCashPaid,
                        "سداد دفعة نقدية كاش مقدماً للفاتورة (#{$invoice->invoice_uuid}) ناتجة عن الطلب (#{$request->request_uuid})",
                        $userId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }
            }

            // إيداع المبلغ المحصل فعلياً فقط في محفظة الشبكة كسيولة نقدية متاحة وقابلة للسحب
            // في البيع النقدي: كامل إجمالي الفاتورة مسدد نقداً.
            // في البيع الآجل: المبلغ المغطى فقط من رصيد المحفظة الدائن والنقد ($paidAmount)
            $networkCashCollected = $isCashSale ? $totalInvoiceAmount : $paidAmount;

            if ($networkCashCollected > 0.001) {
                $this->networkWalletRepository->incrementBalance($networkWallet->wallet_id, $networkCashCollected);

                $networkStatement = $isCashSale
                    ? "تحصيل مبيعات كروت نقدية (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) ناتجة عن الطلب (#{$request->request_uuid})"
                    : "تحصيل مبيعات كروت بالبيع الآجل (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) - مسدد من الرصيد: ({$paidAmount})، آجل متبقي: ({$remainingAmount})";

                $this->networkWalletLogRepository->createLog(
                    $networkWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    $networkCashCollected,
                    $networkStatement,
                    $userId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );
            }

            // تسجيل رسالة الأحداث المالية في صندوق الإرسال اللحظي (Transactional Outbox)
            $this->outboxService->record(
                'SALE_INVOICE',
                $invoice->invoice_id,
                'INVOICE_GENERATED',
                [
                    'invoice_id' => $invoice->invoice_id,
                    'invoice_uuid' => $invoice->invoice_uuid,
                    'network_id' => $networkId,
                    'pos_id' => $posId,
                    'sale_type' => $saleType->value,
                    'invoice_total_amount' => $totalInvoiceAmount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'currency_code' => $currencyCode,
                    'payment_status' => $paymentStatus->value,
                ]
            );

            $invoice->load(['network', 'pos', 'createdBy', 'items.voucherPackage']);

            $formattedPaidAmount = formatWithCurrency($paidAmount);
            $formattedRemainingAmount = formatWithCurrency($remainingAmount);
            $formattedPosBalanceAfter = formatWithCurrency($posBalanceAfter);
            $formattedTotalInvoiceAmount = formatWithCurrency($totalInvoiceAmount);

            // تحديد المستلمين الصحيحين للإشعارات (صاحب نقطة البيع وصاحب الشبكة)
            $posRecipientId = (int) ($pos->owner_id ?? $request->created_by);
            $networkRecipientId = (int) ($network->owner_id ?? $userId);

            // تأجيل كافة التأثيرات الخارجية (إشعارات وSMS) إلى ما بعد اكتمال واعتماد المعاملة بنجاح (Commit-Safe)
            DB::afterCommit(function () use (
                $posWallet,
                $totalInvoiceAmount,
                $posBalanceAfter,
                $posRecipientId,
                $networkRecipientId,
                $isCashSale,
                $paidAmount,
                $invoice,
                $request,
                $pos,
                $formattedPaidAmount,
                $formattedRemainingAmount,
                $formattedPosBalanceAfter
            ): void {
                if (! $isCashSale) {
                    $posWallet->refresh();
                    $this->posWalletService->sendWalletSms($posWallet, 'payment', (float) $totalInvoiceAmount, $posBalanceAfter, SmsMessageType::SALE_INVOICE);
                }

                if ($posRecipientId) {
                    $this->notificationService->sendDirect(
                        userId: $posRecipientId,
                        type: NotificationType::WALLET_WITHDRAWAL,
                        push: true,
                        title: $isCashSale
                            ? '💚 سداد فاتورة مبيعات كروت نقدية'
                            : ($paidAmount > 0.001
                                ? '💚 سداج فاتورة كروت بالبيع الآجل مدفوعة جزئياً'
                                : '💚 سداد فاتورة كروت بالبيع الآجل لعدم كفاية الرصيد النقدي'),
                        message: $isCashSale
                            ? "سداد فاتورة مبيعات كروت نقدية (#{$invoice->invoice_uuid}) ناتجة عن الطلب (#{$request->request_uuid})"
                            : ($paidAmount > 0.001
                                ? "سداد فاتورة كروت بالبيع الآجل (#{$invoice->invoice_uuid}) مدفوعة جزئياً من الرصيد: ({$formattedPaidAmount})، متبقي آجل: ({$formattedRemainingAmount}) - رصيد المحفظة الحالي: ({$formattedPosBalanceAfter}) ناتجة عن الطلب (#{$request->request_uuid})"
                                : "سداد فاتورة كروت بالبيع الآجل (#{$invoice->invoice_uuid}) لعدم كفاية الرصيد النقدي - رصيد مدين على الوكيل: ({$formattedPosBalanceAfter}) ناتجة عن الطلب (#{$request->request_uuid})"),
                    );
                }

                if ($networkRecipientId) {
                    $this->notificationService->sendDirect(
                        userId: $networkRecipientId,
                        type: NotificationType::WALLET_DEPOSIT,
                        push: true,
                        sms: true,
                        networkId: (int) $invoice->network_id,
                        smsMessageType: SmsMessageType::SALE_INVOICE,
                        title: $isCashSale
                            ? '💚 تحصيل مبيعات كروت نقدية'
                            : ($paidAmount > 0.001
                                ? '💚 تحصيل مبيعات كروت بالبيع الآجل'
                                : '💚 تحصيل مبيعات كروت بالبيع الآجل'),
                        message: $isCashSale
                            ? "تحصيل مبيعات كروت نقدية (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) ناتجة عن الطلب (#{$request->request_uuid})"
                            : ($paidAmount > 0.001
                                ? "تحصيل مبيعات كروت بالبيع الآجل (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) - مسدد من الرصيد: ({$formattedPaidAmount})، آجل متبقي: ({$formattedRemainingAmount})"
                                : "تحصيل مبيعات كروت بالبيع الآجل (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) ناتجة عن الطلب (#{$request->request_uuid})"),
                    );
                }
            });

            return $invoice;
        });
    }

    /**
     * إنشاء فاتورة مبيعات مباشرة (كاش أو آجل).
     */
    public function createDirectInvoice(StoreSaleInvoiceRequest $request, int $userId): SaleInvoice
    {
        return DB::transaction(function () use ($request, $userId): SaleInvoice {
            $networkId = $request->getNetworkId();
            $posId = $request->getPosId();
            $saleType = $request->getSaleType();
            $items = $request->getItems();

            // 1. التحقق من وجود الشبكة ونقطة البيع ونشاطهما
            $network = $this->networkRepository->findById($networkId);
            $network->ensureActive();

            $pos = $this->posRepository->findById($posId);
            $pos->ensureActive();

            // التحقق من ارتباط نقطة البيع بالشبكة وتفعيله
            $link = $this->networkPosRepository->findByNetworkAndPos($networkId, $posId);
            if (! $link) {
                throw ValidationException::withMessages([
                    'pos_id' => ['نقطة البيع المحددة غير مرتبطة بمزود الشبكة هذا.'],
                ]);
            }
            $link->ensureActive();

            $itemsData = [];
            $totalInvoiceAmountMinor = 0;

            foreach ($items as $item) {
                $package = $this->voucherPackageRepository->findById($item['package_id']);
                if ((int) $package->network_id !== $networkId) {
                    throw ValidationException::withMessages([
                        'items' => ["الباقة ({$package->package_name}) لا تنتمي لمزود الشبكة المحدد."],
                    ]);
                }
                $package->ensureActive();
                // SECURITY: use catalog price & server effective discount (ignore client inputs)
                $price = (float) $package->package_voucher_price;
                $count = (int) $item['voucher_count'];
                $discountData = $this->voucherPackageDiscountService->getEffectiveDiscount($networkId, $posId, $package->package_id);
                $discount = $saleType === SaleType::CASH
                    ? $discountData['discount_cash']
                    : $discountData['discount_credit'];
                $isCustomDiscount = isset($discountData['is_custom'])
                    ? (bool) $discountData['is_custom']
                    : null;

                $invoiceItemModel = new SaleInvoiceItem([
                    'package_id' => $package->package_id,
                    'voucher_price' => $price,
                    'voucher_count' => $count,
                    'item_discount' => $discount,
                    'is_custom_discount' => $isCustomDiscount,
                ]);
                $lineTotalMinor = $invoiceItemModel->calculateLineTotalMinor();
                $lineTotal = (float) DecimalAmount::fromMinorUnits($lineTotalMinor);

                $totalInvoiceAmountMinor = DecimalAmount::add($totalInvoiceAmountMinor, $lineTotalMinor);

                $itemsData[] = [
                    'package_id' => $package->package_id,
                    'voucher_price' => $price,
                    'voucher_count' => $count,
                    'item_discount' => $discount,
                    'is_custom_discount' => $isCustomDiscount,
                    'item_total_amount' => $lineTotal,
                ];
            }

            // 2. التحقق من وجود ونشاط المحافظ المالية وفق ترتيب الأقفال العالمي (NetworkWallet -> PosWallet)
            $networkWallet = $this->networkWalletRepository->findByNetworkId($networkId, true);
            if (! $networkWallet) {
                throw ValidationException::withMessages([
                    'network_id' => ['لم يتم العثور على محفظة مالية مسجلة للشبكة.'],
                ]);
            }
            $networkWallet->ensureActive();

            $posWallet = $this->posWalletRepository->findByNetworkAndPos($networkId, $posId, true);
            if (! $posWallet) {
                throw ValidationException::withMessages([
                    'pos_id' => ['لم يتم العثور على محفظة مالية لنقطة البيع المرتبطة بهذه الشبكة.'],
                ]);
            }
            $posWallet->ensureActive();
            $currencyCode = $this->assertMatchingWalletCurrencies($networkWallet, $posWallet);

            // 3. تطبيق المنطق المحاسبي الموحد بالأعداد الصحيحة للعملة الصغرى (Minor Units)
            $totalInvoiceAmount = (float) DecimalAmount::fromMinorUnits($totalInvoiceAmountMinor);
            $posBalanceAfter = null;

            if ($saleType === SaleType::CASH) {
                // البيع النقدي المباشر: تم تسليم كامل المبلغ نقداً يداً بيد
                $paidAmount = $totalInvoiceAmount;
                $remainingAmount = 0.00;
                $paymentStatus = InvoicePaymentStatus::PAID;
                $isCashSale = true;
            } else {
                // البيع الآجل: احتساب الدفعة النقدية المقبوضة كاش مقدماً (إن وُجدت)
                $rawClientPaid = $request->getPaidAmount();
                $clientCashPaidMinor = 0;
                if ($rawClientPaid !== null) {
                    $clientCashPaidMinor = DecimalAmount::toMinorUnits(max(0.0, (float) $rawClientPaid));
                    if ($clientCashPaidMinor > $totalInvoiceAmountMinor) {
                        throw ValidationException::withMessages([
                            'paid_amount' => ['لا يمكن أن يتجاوز المبلغ المقبوض نقداً إجمالي قيمة الفاتورة.'],
                        ]);
                    }
                }

                // المبلغ المتبقي على الفاتورة بعد خصم الدفعة النقدية الكاش
                $unpaidAfterCashMinor = $totalInvoiceAmountMinor - $clientCashPaidMinor;

                // التحقق من كفاية السقف الائتماني للمبلغ المتبقي غير المسدد نقداً
                $posBalanceMinor = DecimalAmount::toMinorUnits($posWallet->wallet_balance);
                $projectedBalanceMinor = DecimalAmount::add($posBalanceMinor, -$unpaidAfterCashMinor);

                if ($projectedBalanceMinor < 0) {
                    if ($posWallet->credit_limit === null) {
                        throw ValidationException::withMessages([
                            'pos_wallet' => ['لا يُسمح بالبيع الآجل لنقطة البيع هذه لعدم منحها سقفاً ائتمانياً معتمداً من قِبل مزود الشبكة.'],
                        ]);
                    }

                    $maxCreditLimitMinor = DecimalAmount::toMinorUnits($posWallet->credit_limit);
                    if ($projectedBalanceMinor < -$maxCreditLimitMinor) {
                        $formattedLimit = formatWithCurrency(DecimalAmount::fromMinorUnits($maxCreditLimitMinor));
                        throw ValidationException::withMessages([
                            'pos_wallet' => ["تجاوزت هذه الفاتورة الحد الأقصى لسقف الائتمان المعتمد لمحفظة نقطة البيع ({$formattedLimit})."],
                        ]);
                    }
                }

                $existingCreditMinor = max(0, $posBalanceMinor);
                $coveredFromWalletMinor = min($existingCreditMinor, $unpaidAfterCashMinor);
                $paidAmountMinor = $clientCashPaidMinor + $coveredFromWalletMinor;
                $remainingAmountMinor = $totalInvoiceAmountMinor - $paidAmountMinor;

                $paidAmount = (float) DecimalAmount::fromMinorUnits($paidAmountMinor);
                $remainingAmount = (float) DecimalAmount::fromMinorUnits($remainingAmountMinor);
                $paymentStatus = ($remainingAmountMinor <= 0)
                    ? InvoicePaymentStatus::PAID
                    : (($paidAmountMinor > 0) ? InvoicePaymentStatus::PARTIALLY_PAID : InvoicePaymentStatus::UNPAID);
                $isCashSale = false;
            }

            // 4. إنشاء فاتورة المبيعات الرسمية
            /** @var SaleInvoice $invoice */
            $invoice = $this->saleInvoiceRepository->create([
                'network_id' => $networkId,
                'pos_id' => $posId,
                'sale_type' => $saleType,
                'invoice_total_amount' => $totalInvoiceAmount,
                'paid_amount' => $paidAmount,
                'remaining_amount' => $remainingAmount,
                'payment_status' => $paymentStatus,
                'invoice_date' => now('Asia/Aden'),
                'created_by' => $userId,
            ]);

            $this->saleInvoiceItemRepository->createManyForInvoice($invoice->invoice_id, $itemsData);

            // 5. التسوية المالية في المحافظ:
            if ($isCashSale) {
                // قيدان متسلسلان في دفتر الأستاذ دون تغيير صافي رصيد POS في البيع النقدي.
                $cashSaleAmountMinor = DecimalAmount::toMinorUnits($totalInvoiceAmount);
                $posBalanceBeforeMinor = DecimalAmount::toMinorUnits($posWallet->wallet_balance);
                $posBalanceAfterDebitMinor = DecimalAmount::add($posBalanceBeforeMinor, -$cashSaleAmountMinor);
                $posBalanceBefore = DecimalAmount::fromMinorUnits($posBalanceBeforeMinor);
                $posBalanceAfterDebit = DecimalAmount::fromMinorUnits($posBalanceAfterDebitMinor);

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    $totalInvoiceAmount,
                    "استحقاق فاتورة مبيعات مباشرة نقدية (#{$invoice->invoice_uuid})",
                    $userId,
                    balanceBefore: $posBalanceBefore,
                    balanceAfter: $posBalanceAfterDebit,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    $totalInvoiceAmount,
                    "سداد نقدي كاش للفاتورة المباشرة (#{$invoice->invoice_uuid})",
                    $userId,
                    balanceBefore: $posBalanceAfterDebit,
                    balanceAfter: $posBalanceBefore,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                // إيداع النقد المقبوض فعلياً كاملاً في محفظة الشبكة كسيولة متاحة
                $this->networkWalletRepository->incrementBalance($networkWallet->wallet_id, $totalInvoiceAmount);
                $this->networkWalletLogRepository->createLog(
                    $networkWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    $totalInvoiceAmount,
                    "تحصيل مبيعات كروت مباشرة نقدية (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name})",
                    $userId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );
            } else {
                // البيع الآجل: خصم كامل قيمة الفاتورة من محفظة الوكيل
                $this->posWalletRepository->decrementBalance($posWallet->wallet_id, $totalInvoiceAmount);
                $posBalanceAfter = round((float) $posWallet->wallet_balance - $totalInvoiceAmount, 2);

                $formattedPosBalanceAfter = formatWithCurrency(abs($posBalanceAfter));
                $posStatement = $paidAmount > 0.001
                    ? "سداد فاتورة مبيعات مباشرة بالبيع الآجل (#{$invoice->invoice_uuid}) - مسدد من الرصيد: (".formatWithCurrency($paidAmount).')، آجل متبقي: ('.formatWithCurrency($remainingAmount).") (رصيد مدين: {$formattedPosBalanceAfter})"
                    : "سداد فاتورة مبيعات مباشرة بالبيع الآجل (#{$invoice->invoice_uuid}) - ذمم مدينة (رصيد مدين: {$formattedPosBalanceAfter})";

                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    $totalInvoiceAmount,
                    $posStatement,
                    $userId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                // إذا وُجدت دفعة نقدية كاش مقبوضة، تُسجل في كشف حساب المحفظة لتعويض ما سُدد نقداً
                if ($clientCashPaidMinor > 0) {
                    $clientCashPaid = (float) DecimalAmount::fromMinorUnits($clientCashPaidMinor);
                    $this->posWalletRepository->incrementBalance($posWallet->wallet_id, $clientCashPaid);
                    $this->posWalletLogRepository->createLog(
                        $posWallet->wallet_id,
                        WalletOperationType::DEPOSIT,
                        $clientCashPaid,
                        "سداد دفعة نقدية كاش مقدماً للفاتورة الآجلة (#{$invoice->invoice_uuid})",
                        $userId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }

                // زيادة سيولة الشبكة بالمبلغ المحصل فعلياً (النقدي والمغطى من رصيد المحفظة)
                if ($paidAmount > 0.001) {
                    $this->networkWalletRepository->incrementBalance($networkWallet->wallet_id, $paidAmount);
                    $this->networkWalletLogRepository->createLog(
                        $networkWallet->wallet_id,
                        WalletOperationType::DEPOSIT,
                        $paidAmount,
                        "تحصيل مبيعات كروت مباشرة بالبيع الآجل (#{$invoice->invoice_uuid}) من نقطة بيع (#{$pos->pos_name}) - مسدد: (".formatWithCurrency($paidAmount).')، آجل متبقي: ('.formatWithCurrency($remainingAmount).')',
                        $userId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }

            }

            // تسجيل رسالة الأحداث المالية في صندوق الإرسال اللحظي (Transactional Outbox)
            $this->outboxService->record(
                'SALE_INVOICE',
                $invoice->invoice_id,
                'DIRECT_INVOICE_GENERATED',
                [
                    'invoice_id' => $invoice->invoice_id,
                    'invoice_uuid' => $invoice->invoice_uuid,
                    'network_id' => $networkId,
                    'pos_id' => $posId,
                    'sale_type' => $saleType->value,
                    'invoice_total_amount' => $totalInvoiceAmount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'payment_status' => $paymentStatus->value,
                ]
            );

            $invoice->load(['network', 'pos', 'createdBy', 'items.voucherPackage']);

            $formattedTotalInvoiceAmount = formatWithCurrency($totalInvoiceAmount);
            $formattedPaidAmount = formatWithCurrency($paidAmount);
            $formattedRemainingAmount = formatWithCurrency($remainingAmount);
            $formattedPosBalanceAfter = $posBalanceAfter === null ? null : formatWithCurrency($posBalanceAfter);

            $posRecipientId = (int) ($pos->owner_id ?? $userId);
            $networkRecipientId = (int) ($network->owner_id ?? $userId);

            DB::afterCommit(function () use (
                $posWallet,
                $remainingAmount,
                $posBalanceAfter,
                $posRecipientId,
                $networkRecipientId,
                $paidAmount,
                $pos,
                $formattedTotalInvoiceAmount,
                $formattedPaidAmount,
                $formattedRemainingAmount,
                $formattedPosBalanceAfter
            ): void {
                if ($remainingAmount > 0.001) {
                    $posWallet->refresh();
                    $this->posWalletService->sendWalletSms($posWallet, 'payment', (float) $remainingAmount, $posBalanceAfter ?? 0.0, SmsMessageType::SALE_INVOICE);

                    if ($posRecipientId) {
                        $this->notificationService->sendDirect(
                            userId: $posRecipientId,
                            type: NotificationType::WALLET_WITHDRAWAL,
                            push: true,
                            title: $paidAmount > 0.001
                            ? '💚 سداد فاتورة مبيعات مباشرة مدفوعة جزئياً'
                            : '💚 سداد فاتورة مبيعات مباشرة بالبيع الآجل',
                            message: $paidAmount > 0.001
                            ? "سداد فاتورة مبيعات مباشرة مدفوعة جزئياً - إجمالي: ({$formattedTotalInvoiceAmount})، مسدد نقداً: ({$formattedPaidAmount})، متبقي آجل على المحفظة: ({$formattedRemainingAmount}) (رصيد مدين: {$formattedPosBalanceAfter})"
                            : "سداد فاتورة مبيعات مباشرة بالبيع الآجل - ذمم مدينة (رصيد مدين على الوكيل: {$formattedPosBalanceAfter})",
                        );
                    }
                }

                if ($networkRecipientId) {
                    $this->notificationService->sendDirect(
                        userId: $networkRecipientId,
                        type: NotificationType::WALLET_DEPOSIT,
                        push: true,
                        sms: true,
                        networkId: (int) $pos->network_id,
                        smsMessageType: SmsMessageType::SALE_INVOICE,
                        title: '💚 تحصيل فاتورة مبيعات مباشرة',
                        message: "تحصيل فاتورة مبيعات مباشرة من نقطة بيع (#{$pos->pos_name}) - إجمالي: ({$formattedTotalInvoiceAmount})، نقد محصل: ({$formattedPaidAmount})، آجل متبقي: ({$formattedRemainingAmount})",
                    );
                }
            });

            return $invoice;
        });
    }

    /**
     * تحديث نوع الفاتورة (كاش/آجل) مع التسوية المالية العكسية والجديدة لحظياً.
     */
    public function updateSaleType(int $invoiceId, UpdateSaleInvoiceRequest $request): SaleInvoice
    {
        return DB::transaction(function () use ($invoiceId, $request): SaleInvoice {
            /** @var SaleInvoice $invoice */
            $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($invoiceId);

            if ($invoice->trashed()) {
                throw ValidationException::withMessages([
                    'invoice' => ['لا يمكن تعديل نوع فاتورة محذوفة.'],
                ]);
            }

            $network = $this->networkRepository->findById($invoice->network_id);
            $network->ensureActive();

            $pos = $this->posRepository->findById($invoice->pos_id);
            $pos->ensureActive();

            $targetSaleType = $request->getSaleType();
            $currentSaleType = SaleType::from((string) $invoice->getRawOriginal('sale_type'));

            if ($currentSaleType === $targetSaleType) {
                return $this->getById($invoiceId);
            }

            // ترتيب الأقفال العالمي: NetworkWallet -> PosWallet
            $networkWallet = $this->networkWalletRepository->findByNetworkId($invoice->network_id, true);
            if (! $networkWallet) {
                throw ValidationException::withMessages([
                    'network_wallet' => ['لم يتم العثور على محفظة مالية مسجلة للشبكة لتسوية تعديل الفاتورة.'],
                ]);
            }
            $networkWallet->ensureActive();

            $posWallet = $this->posWalletRepository->findByNetworkAndPos($invoice->network_id, $invoice->pos_id, true);
            if (! $posWallet) {
                throw ValidationException::withMessages([
                    'pos_wallet' => ['لم يتم العثور على محفظة مالية لنقطة البيع لتسوية تعديل الفاتورة.'],
                ]);
            }
            $posWallet->ensureActive();
            $this->assertMatchingWalletCurrencies($networkWallet, $posWallet);

            $totalAmountMinor = DecimalAmount::toMinorUnits($invoice->invoice_total_amount);
            $oldPaidMinor = DecimalAmount::toMinorUnits($invoice->paid_amount);
            $currentUserId = auth()->id() ?? $invoice->created_by;

            if ($targetSaleType === SaleType::CREDIT) {
                // التحويل من نقدي إلى آجل (CASH -> CREDIT):
                // 1. في الكاش: استلمت الشبكة المبلغ كاملاً نقداً ($totalAmountMinor) وكان أثر محفظة POS صفراً.
                // 2. في الآجل: يجب خصم الفاتورة من محفظة POS كمديونية ضمن السقف الائتماني.
                $posBalanceMinor = DecimalAmount::toMinorUnits($posWallet->wallet_balance);
                $projectedPosBalanceMinor = DecimalAmount::add($posBalanceMinor, -$totalAmountMinor);

                if ($projectedPosBalanceMinor < 0) {
                    if ($posWallet->credit_limit === null) {
                        throw ValidationException::withMessages([
                            'pos_wallet' => ['لا يُسمح بتحويل الفاتورة إلى بيع آجل لنقطة البيع هذه لعدم منحها سقفاً ائتمانياً معتمداً من قِبل مزود الشبكة.'],
                        ]);
                    }

                    $creditLimitMinor = DecimalAmount::toMinorUnits($posWallet->credit_limit);
                    if ($projectedPosBalanceMinor < -$creditLimitMinor) {
                        $formattedLimit = formatWithCurrency(DecimalAmount::fromMinorUnits($creditLimitMinor));
                        throw ValidationException::withMessages([
                            'pos_wallet' => ["تجاوز تحويل الفاتورة إلى بيع آجل الحد الأقصى لسقف الائتمان المعتمد لنقطة البيع ({$formattedLimit})."],
                        ]);
                    }
                }

                $coveredMinor = min(max(0, $posBalanceMinor), $totalAmountMinor);
                $newPaidMinor = $coveredMinor;
                $newRemainingMinor = $totalAmountMinor - $newPaidMinor;
                $newPaymentStatus = ($newRemainingMinor <= 0)
                    ? InvoicePaymentStatus::PAID
                    : (($newPaidMinor > 0) ? InvoicePaymentStatus::PARTIALLY_PAID : InvoicePaymentStatus::UNPAID);

                // عكس التحصيل النقدي الزائد من محفظة الشبكة:
                $networkDiffMinor = $totalAmountMinor - $newPaidMinor;
                if ($networkDiffMinor > 0) {
                    $networkBalanceMinor = DecimalAmount::toMinorUnits($networkWallet->wallet_balance);
                    if ($networkBalanceMinor < $networkDiffMinor) {
                        throw ValidationException::withMessages([
                            'network_wallet' => ['رصيد محفظة الشبكة غير كافٍ لإلغاء التحصيل النقدي وعكس الفارق المالي.'],
                        ]);
                    }
                    $this->networkWalletRepository->decrementBalance($networkWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($networkDiffMinor));
                    $this->networkWalletLogRepository->createLog(
                        $networkWallet->wallet_id,
                        WalletOperationType::WITHDRAW,
                        (float) DecimalAmount::fromMinorUnits($networkDiffMinor),
                        "تسوية تعديل نوع الفاتورة (#{$invoice->invoice_uuid}) من نقدي إلى آجل وعكس فارق التحصيل",
                        $currentUserId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }

                // تسجيل مديونية الآجل على محفظة POS:
                $this->posWalletRepository->decrementBalance($posWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($totalAmountMinor));
                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    "استحقاق الفاتورة بالبيع الآجل بدلاً من النقدي (#{$invoice->invoice_uuid})",
                    $currentUserId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                $invoice->update([
                    'sale_type' => SaleType::CREDIT,
                    'paid_amount' => (float) DecimalAmount::fromMinorUnits($newPaidMinor),
                    'remaining_amount' => (float) DecimalAmount::fromMinorUnits($newRemainingMinor),
                    'payment_status' => $newPaymentStatus,
                ]);
            } else {
                // التحويل من آجل إلى نقدي (CREDIT -> CASH):
                // 1. في الآجل: خُصم كامل الإجمالي ($totalAmountMinor) من محفظة POS واستلمت الشبكة ($oldPaidMinor).
                // 2. في الكاش: العميل يسدد المبلغ كاملاً نقداً يداً بيد للشبكة.
                // يتم رد كامل الخصم لمحفظة POS وإلغاء المديونية:
                $this->posWalletRepository->incrementBalance($posWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($totalAmountMinor));
                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    "إلغاء مديونية الفاتورة الآجلة (#{$invoice->invoice_uuid}) وتحويلها إلى سداد نقدي كاش",
                    $currentUserId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                // إيداع المتبقي غير المحصل في محفظة الشبكة لاكتمال تحصيل كامل الفاتورة نقداً:
                $networkRemainMinor = $totalAmountMinor - $oldPaidMinor;
                if ($networkRemainMinor > 0) {
                    $this->networkWalletRepository->incrementBalance($networkWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($networkRemainMinor));
                    $this->networkWalletLogRepository->createLog(
                        $networkWallet->wallet_id,
                        WalletOperationType::DEPOSIT,
                        (float) DecimalAmount::fromMinorUnits($networkRemainMinor),
                        "تحصيل نقدي متبقي الفاتورة (#{$invoice->invoice_uuid}) بعد تحويلها إلى كاش",
                        $currentUserId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }

                $invoice->update([
                    'sale_type' => SaleType::CASH,
                    'paid_amount' => (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    'remaining_amount' => 0.00,
                    'payment_status' => InvoicePaymentStatus::PAID,
                ]);
            }

            return $this->getById($invoiceId);
        });
    }

    private function assertMatchingWalletCurrencies(NetworkWallet $networkWallet, PosWallet $posWallet): string
    {
        $networkCurrency = strtoupper(trim((string) $networkWallet->currency_code));
        $posCurrency = strtoupper(trim((string) $posWallet->currency_code));

        if (preg_match('/^[A-Z]{3}$/D', $networkCurrency) !== 1
            || preg_match('/^[A-Z]{3}$/D', $posCurrency) !== 1
            || $networkCurrency !== $posCurrency) {
            throw ValidationException::withMessages([
                'currency_code' => ['عملة محفظة الشبكة لا تطابق عملة محفظة نقطة البيع أو أن رمز العملة غير صالح؛ أُوقفت الفاتورة دون أي تسوية.'],
            ]);
        }

        return $networkCurrency;
    }

    /**
     * حذف فاتورة مبيعات مؤقتاً مع عكس الأثر المالي كاملاً في المحافظ ودفتر الأستاذ (Financial Reversal).
     */
    public function deleteInvoice(int $invoiceId): bool
    {
        return DB::transaction(function () use ($invoiceId): bool {
            /** @var SaleInvoice $invoice */
            $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($invoiceId);

            if ($invoice->trashed()) {
                return true;
            }

            $networkWallet = $this->networkWalletRepository->findByNetworkId($invoice->network_id, true);
            if (! $networkWallet) {
                throw ValidationException::withMessages([
                    'network_wallet' => ['لم يتم العثور على محفظة الشبكة لعكس أثر الفاتورة الملغاة.'],
                ]);
            }
            $networkWallet->ensureActive();

            $posWallet = $this->posWalletRepository->findByNetworkAndPos($invoice->network_id, $invoice->pos_id, true);
            if (! $posWallet) {
                throw ValidationException::withMessages([
                    'pos_wallet' => ['لم يتم العثور على محفظة نقطة البيع لعكس أثر الفاتورة الملغاة.'],
                ]);
            }
            $posWallet->ensureActive();
            $this->assertMatchingWalletCurrencies($networkWallet, $posWallet);

            $totalAmountMinor = DecimalAmount::toMinorUnits($invoice->invoice_total_amount);
            $paidAmountMinor = DecimalAmount::toMinorUnits($invoice->paid_amount);
            $currentUserId = auth()->id() ?? $invoice->created_by;
            $saleType = SaleType::from((string) $invoice->getRawOriginal('sale_type'));

            if ($saleType === SaleType::CASH) {
                // الفاتورة نقدية: استلمت الشبكة كامل المبلغ، يتم استرداده من محفظة الشبكة
                $networkBalanceMinor = DecimalAmount::toMinorUnits($networkWallet->wallet_balance);
                if ($networkBalanceMinor < $totalAmountMinor) {
                    throw ValidationException::withMessages([
                        'network_wallet' => ['لا يمكن حذف الفاتورة لعدم توفر رصيد كافٍ في محفظة الشبكة لعكس التحصيل النقدي.'],
                    ]);
                }

                $this->networkWalletRepository->decrementBalance($networkWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($totalAmountMinor));
                $this->networkWalletLogRepository->createLog(
                    $networkWallet->wallet_id,
                    WalletOperationType::WITHDRAW,
                    (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    "عكس تحصيل نقدية فاتورة مبيعات ملغاة (#{$invoice->invoice_uuid})",
                    $currentUserId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );
            } else {
                // الفاتورة آجلة:
                // 1. إعادة ما خُصم من محفظة POS كاملاً واسترجاع الرصيد / إلغاء المديونية:
                $this->posWalletRepository->incrementBalance($posWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($totalAmountMinor));
                $this->posWalletLogRepository->createLog(
                    $posWallet->wallet_id,
                    WalletOperationType::DEPOSIT,
                    (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    "عكس استحقاق فاتورة مبيعات آجلة ملغاة (#{$invoice->invoice_uuid}) واسترجاع الرصيد",
                    $currentUserId,
                    originType: 'SALES_INVOICE',
                    sourceType: 'SALES_INVOICE',
                    sourceId: $invoice->invoice_id,
                    sourceUuid: $invoice->invoice_uuid
                );

                // 2. إذا كانت الشبكة قد استلمت جزءاً نقدياً من رصيد POS الإيجابي، يتم خصمه من الشبكة:
                if ($paidAmountMinor > 0) {
                    $networkBalanceMinor = DecimalAmount::toMinorUnits($networkWallet->wallet_balance);
                    if ($networkBalanceMinor < $paidAmountMinor) {
                        throw ValidationException::withMessages([
                            'network_wallet' => ['لا يمكن حذف الفاتورة لعدم توفر رصيد كافٍ في محفظة الشبكة لعكس المبلغ المحصل.'],
                        ]);
                    }

                    $this->networkWalletRepository->decrementBalance($networkWallet->wallet_id, (float) DecimalAmount::fromMinorUnits($paidAmountMinor));
                    $this->networkWalletLogRepository->createLog(
                        $networkWallet->wallet_id,
                        WalletOperationType::WITHDRAW,
                        (float) DecimalAmount::fromMinorUnits($paidAmountMinor),
                        "عكس تحصيل فاتورة مبيعات آجلة ملغاة (#{$invoice->invoice_uuid})",
                        $currentUserId,
                        originType: 'SALES_INVOICE',
                        sourceType: 'SALES_INVOICE',
                        sourceId: $invoice->invoice_id,
                        sourceUuid: $invoice->invoice_uuid
                    );
                }
            }

            // تسجيل الحدث في الـ Outbox
            $this->outboxService->record(
                'SALE_INVOICE',
                $invoice->invoice_id,
                'INVOICE_CANCELLED_AND_FINANCIALLY_REVERSED',
                [
                    'invoice_id' => $invoice->invoice_id,
                    'invoice_uuid' => $invoice->invoice_uuid,
                    'network_id' => $invoice->network_id,
                    'pos_id' => $invoice->pos_id,
                    'total_amount' => (float) DecimalAmount::fromMinorUnits($totalAmountMinor),
                    'sale_type' => $saleType->value,
                ]
            );

            return (bool) $this->saleInvoiceRepository->delete($invoiceId);
        });
    }

    /**
     * استعادة فاتورة محذوفة.
     */
    public function restoreInvoice(int $invoiceId): bool
    {
        // حماية محاسبية صارمة: الفاتورة التي تم إلغاؤها وعكس قيودها المالية لا يمكن إعادتها للحياة لتفادي اختلال الأرصدة.
        throw ValidationException::withMessages([
            'invoice' => ['لا يمكن استعادة فاتورة تم إلغاؤها وعكس قيودها المالية مسبقاً لمنع التضارب المحاسبي؛ يرجى إنشاء فاتورة جديدة بدلاً منها.'],
        ]);
    }

    /**
     * الحذف النهائي لفاتورة مبيعات مع ضمان عكس الأثر المالي قبل الحذف.
     */
    public function forceDeleteInvoice(int $invoiceId): bool
    {
        return DB::transaction(function () use ($invoiceId): bool {
            /** @var SaleInvoice|null $invoice */
            $invoice = SaleInvoice::withTrashed()->lockForUpdate()->find($invoiceId);
            if (! $invoice) {
                return false;
            }

            // إذا لم تكن محذوفة مؤقتاً، يتم عكس أثرها المالي أولاً قبل الحذف النهائي
            if (! $invoice->trashed()) {
                $this->deleteInvoice($invoiceId);
            }

            return (bool) $this->saleInvoiceRepository->forceDelete($invoiceId);
        });
    }

    /**
     * الحذف المجمع لفواتير المبيعات مع العكس المالي لكل فاتورة.
     *
     * @param  array<int, int>  $ids
     */
    public function bulkDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids): int {
            $count = 0;
            foreach ($ids as $id) {
                if ($this->deleteInvoice((int) $id)) {
                    $count++;
                }
            }

            return $count;
        });
    }

    /**
     * الاستعادة المجمعة لفواتير المبيعات (محظورة حمايةً للأرصدة).
     *
     * @param  array<int, int>  $ids
     */
    public function bulkRestore(array $ids): int
    {
        throw ValidationException::withMessages([
            'ids' => ['لا يمكن استعادة فواتير تم إلغاؤها وعكس قيودها المالية مسبقاً لمنع التضارب المحاسبي.'],
        ]);
    }

    /**
     * الحذف النهائي المجمع لفواتير المبيعات.
     *
     * @param  array<int, int>  $ids
     */
    public function bulkForceDelete(array $ids): int
    {
        return DB::transaction(function () use ($ids): int {
            $count = 0;
            foreach ($ids as $id) {
                if ($this->forceDeleteInvoice((int) $id)) {
                    $count++;
                }
            }

            return $count;
        });
    }

    /**
     * اجمالي مبيعات الكروت مجمعة بفترة زمنية (سلسلة زمنية حقيقية).
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array{period: string, total: float, count: int}>
     */
    public function getSalesTrend(array $filters = []): array
    {
        $period = (string) ($filters['period'] ?? 'daily');
        $allowed = ['daily', 'weekly', 'monthly'];
        if (! in_array($period, $allowed, true)) {
            $period = 'daily';
        }

        $query = SaleInvoice::query()->toBase();

        if (array_key_exists('authorized_network_ids', $filters) || array_key_exists('authorized_pos_ids', $filters)) {
            $networkIds = array_map('intval', (array) ($filters['authorized_network_ids'] ?? []));
            $posIds = array_map('intval', (array) ($filters['authorized_pos_ids'] ?? []));
            $query->where(function ($scope) use ($networkIds, $posIds): void {
                if ($networkIds !== []) {
                    $scope->whereIn('network_id', $networkIds);
                }
                if ($posIds !== []) {
                    $method = $networkIds === [] ? 'whereIn' : 'orWhereIn';
                    $scope->{$method}('pos_id', $posIds);
                }
            });
        }

        if (! empty($filters['network_id'])) {
            $query->where('network_id', (int) $filters['network_id']);
        }
        if (! empty($filters['pos_id'])) {
            $query->where('pos_id', (int) $filters['pos_id']);
        }
        if (! empty($filters['from_date'])) {
            $query->whereDate('invoice_date', '>=', $filters['from_date']);
        }
        if (! empty($filters['to_date'])) {
            $query->whereDate('invoice_date', '<=', $filters['to_date']);
        }

        switch ($period) {
            case 'weekly':
                $groupExpr = "DATE_FORMAT(invoice_date, '%x-W%v')";
                break;
            case 'monthly':
                $groupExpr = "DATE_FORMAT(invoice_date, '%Y-%m')";
                break;
            default:
                $groupExpr = 'DATE(invoice_date)';
                break;
        }

        $rows = $query
            ->selectRaw("{$groupExpr} as period_label, SUM(invoice_total_amount) as total, COUNT(*) as cnt")
            ->groupBy('period_label')
            ->orderBy('period_label')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'period' => (string) $row->period_label,
                'total' => (float) $row->total,
                'count' => (int) $row->cnt,
            ];
        }

        return $result;
    }
}
