<?php

namespace App\Enums;

/**
 * حالات تنفيذ المهام المجدولة (Scheduled Task Statuses).
 */
enum ScheduledTaskStatus: string
{
    case RUNNING = 'running';
    case SENT = 'sent';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case SKIPPED = 'skipped';
    case UNCERTAIN = 'uncertain';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function value(): array
    {
        return self::values();
    }

    public function label(): string
    {
        return match ($this) {
            self::RUNNING => 'قيد التنفيذ',
            self::SENT => 'تم الإرسال',
            self::COMPLETED => 'مكتمل بنجاح',
            self::FAILED => 'فشل التنفيذ',
            self::SKIPPED => 'تم التجاوز',
            self::UNCERTAIN => 'نتيجة الإرسال غير مؤكدة؛ يلزم التحقق قبل إعادة المحاولة',
        };
    }

    public function isSuccess(): bool
    {
        return in_array($this, [self::SENT, self::COMPLETED], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::SENT, self::COMPLETED, self::SKIPPED, self::UNCERTAIN], true);
    }

    public function isFailed(): bool
    {
        return $this === self::FAILED;
    }

    public function isSkipped(): bool
    {
        return $this === self::SKIPPED;
    }

    public function isRunning(): bool
    {
        return $this === self::RUNNING;
    }
}
