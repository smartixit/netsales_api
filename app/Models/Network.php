<?php

namespace App\Models;

use App\Enums\NetworkStatus;
use App\Services\Support\BusinessIdentifierGenerator;
use App\Traits\ExactDateSerialization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * @property int $network_id
 * @property int $owner_id
 * @property NetworkStatus $status
 * @property string $network_name
 * @property string|null $network_phone_number
 * @property-read User|null $owner
 * @property-read NetworkSmsSetting|null $smsSetting
 * @method static Builder<Network> active()
 */
class Network extends Model
{
    use ExactDateSerialization;
    use SoftDeletes;

    protected $table = 'networks';

    protected $primaryKey = 'network_id';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = true;

    protected $fillable = [
        'owner_id',
        'network_uuid',
        'network_name',
        'network_profile_logo',
        'network_phone_number',
        'network_email',
        'network_address',
        'governorate_id',
        'directorate_id',
        'approved_by',
        'rejected_by',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => NetworkStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    // Auto generate network_uuid
    protected static function booted(): void
    {
        static::creating(function (self $network): void {
            if (empty($network->network_uuid)) {
                $network->network_uuid = BusinessIdentifierGenerator::forNetwork($network->network_id);
            }
        });
    }

    // Relationships
    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id', 'user_id');
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'governorate_id', 'governorate_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class, 'directorate_id', 'directorate_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by', 'user_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(NetworkWallet::class, 'network_id', 'network_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(NetworkUser::class, 'network_id', 'network_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'network_users',
            'network_id',
            'user_id'
        )->withPivot(['role_id', 'status', 'last_event_seq'])->withTimestamps();
    }

    public function networkPos(): HasMany
    {
        return $this->hasMany(NetworkPos::class, 'network_id', 'network_id');
    }

    public function pos(): BelongsToMany
    {
        return $this->belongsToMany(
            Pos::class,
            'network_pos',
            'network_id',
            'pos_id'
        )->withTimestamps();
    }

    public function posWallets(): HasMany
    {
        return $this->hasMany(PosWallet::class, 'network_id', 'network_id');
    }

    public function voucherPackages(): HasMany
    {
        return $this->hasMany(VoucherPackage::class, 'network_id', 'network_id');
    }

    public function voucherPackageDiscounts(): HasMany
    {
        return $this->hasMany(VoucherPackageDiscount::class, 'network_id', 'network_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class, 'network_id', 'network_id');
    }

    public function saleInvoices(): HasMany
    {
        return $this->hasMany(SaleInvoice::class, 'network_id', 'network_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'network_id', 'network_id');
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'network_id', 'network_id');
    }

    // Scopes
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $pattern = '%'.trim($term).'%';

        if ($pattern === '%%') {
            return $query;
        }

        return $query->where(function (Builder $search) use ($pattern): void {
            $search
                ->where('network_name', 'like', $pattern)
                ->orWhere('network_phone_number', 'like', $pattern)
                ->orWhere('network_email', 'like', $pattern)
                ->orWhere('network_uuid', 'like', $pattern)
                ->orWhere('network_address', 'like', $pattern)
                ->orWhereHas('owner', function (Builder $owner) use ($pattern): void {
                    $owner
                        ->where('user_full_name', 'like', $pattern)
                        ->orWhere('user_phone_number', 'like', $pattern)
                        ->orWhere('user_email', 'like', $pattern);
                });
        });
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', NetworkStatus::ACTIVE);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $this->scopeApproved($query);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', NetworkStatus::PENDING);
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', NetworkStatus::REJECTED);
    }

    public function scopeStatus(Builder $query, NetworkStatus|string $status): Builder
    {
        $val = $status instanceof NetworkStatus ? $status : NetworkStatus::tryFrom((string) $status);

        return $val ? $query->where('status', $val) : $query->where('status', $status);
    }

    public function scopeInGovernorate(Builder $query, int $governorateId): Builder
    {
        return $query->where('governorate_id', $governorateId);
    }

    public function scopeInDirectorate(Builder $query, int $directorateId): Builder
    {
        return $query->where('directorate_id', $directorateId);
    }

    // Checkers
    public function isApproved(): bool
    {
        return $this->status === NetworkStatus::ACTIVE;
    }

    public function isActive(): bool
    {
        return $this->isApproved();
    }

    public function ensureActive(): void
    {
        if (! $this->isActive()) {
            throw ValidationException::withMessages([
                'network_id' => ["الشبكة [{$this->network_name}] غير مفعلة أو غير معتمدة حالياً."],
            ]);
        }
    }

    public function isPending(): bool
    {
        return $this->status === NetworkStatus::PENDING;
    }

    public function isRejected(): bool
    {
        return $this->status === NetworkStatus::REJECTED;
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscriptions()->where(function ($query): void {
            $query->whereNull('subscription_end_date')->orWhere('subscription_end_date', '>', now('Asia/Aden'));
        })->exists();
    }

    /** @return HasOne<NetworkSmsSetting, $this> */
    public function smsSetting(): HasOne
    {
        return $this->hasOne(NetworkSmsSetting::class, 'network_id', 'network_id');
    }
}
