<?php

namespace App\Enums;

/**
 * Classifies the origin of an existing wallet ledger row.
 *
 * The classification is derived from persisted transfer identity and
 * server-owned statement prefixes; it does not introduce a second ledger.
 */
enum WalletLogSourceType: string
{
    case MANUAL = 'MANUAL';
    case TRANSFER = 'TRANSFER';
    case OPENING_BALANCE = 'OPENING_BALANCE';
    case SALE_SETTLEMENT = 'SALE_SETTLEMENT';
    case SYSTEM = 'SYSTEM';

    public static function classify(?int $transferId, ?string $statement): self
    {
        if ($transferId !== null) {
            return self::TRANSFER;
        }

        $statement = trim((string) $statement);

        if (str_starts_with($statement, 'رصيد افتتاحي')) {
            return self::OPENING_BALANCE;
        }

        if (str_starts_with($statement, 'تحديث السقف الائتماني للمحفظة')) {
            return self::SYSTEM;
        }

        foreach (self::saleSettlementPrefixes() as $prefix) {
            if (str_starts_with($statement, $prefix)) {
                return self::SALE_SETTLEMENT;
            }
        }

        return self::MANUAL;
    }

    /**
     * Exact prefixes written by SaleInvoiceService for invoice settlement,
     * sale-type conversion and financial reversal entries.
     *
     * @return list<string>
     */
    private static function saleSettlementPrefixes(): array
    {
        return [
            'استحقاق فاتورة مبيعات كروت نقدية (#',
            'سداد نقدي فوري للفاتورة (#',
            'سداد فاتورة كروت بالبيع الآجل (#',
            'سداد دفعة نقدية كاش مقدماً للفاتورة (#',
            'تحصيل مبيعات كروت نقدية (#',
            'تحصيل مبيعات كروت بالبيع الآجل (#',
            'استحقاق فاتورة مبيعات مباشرة نقدية (#',
            'سداد نقدي كاش للفاتورة المباشرة (#',
            'سداد فاتورة مبيعات مباشرة بالبيع الآجل (#',
            'سداد دفعة نقدية كاش مقدماً للفاتورة الآجلة (#',
            'تحصيل مبيعات كروت مباشرة نقدية (#',
            'تحصيل مبيعات كروت مباشرة بالبيع الآجل (#',
            'تسوية تعديل نوع الفاتورة (#',
            'استحقاق الفاتورة بالبيع الآجل بدلاً من النقدي (#',
            'إلغاء مديونية الفاتورة الآجلة (#',
            'تحصيل نقدي متبقي الفاتورة (#',
            'عكس تحصيل نقدية فاتورة مبيعات ملغاة (#',
            'عكس استحقاق فاتورة مبيعات آجلة ملغاة (#',
            'عكس تحصيل فاتورة مبيعات آجلة ملغاة (#',
        ];
    }
}
