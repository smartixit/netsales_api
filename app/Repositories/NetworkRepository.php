<?php

namespace App\Repositories;

use App\Interfaces\NetworkRepositoryInterface;
use App\Models\Network;
use App\Models\User;
use App\Models\Governorate;
use App\Models\Directorate;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * مستودع إدارة مزودي الشبكات.
 *
 * Search, column filters and ordered multi-column sorting are applied before
 * cursor pagination. Every client-controlled field is resolved through a
 * closed allowlist; user input is never used as a SQL identifier.
 */
class NetworkRepository extends BaseRepository implements NetworkRepositoryInterface
{
    private const SORT_FIELDS = [
        'network' => 'network_name',
        'owner' => 'owner',
        'phone' => 'network_phone_number',
        'location' => 'location',
        'status' => 'status',
        'created' => 'created_at',
    ];

    public function __construct(Network $model)
    {
        parent::__construct($model);
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $query->search(trim((string) $filters['search']));
        }

        if (! empty($filters['status'])) {
            $query->status($filters['status']);
        }

        if (! empty($filters['governorate_id'])) {
            $query->inGovernorate((int) $filters['governorate_id']);
        }

        if (! empty($filters['directorate_id'])) {
            $query->inDirectorate((int) $filters['directorate_id']);
        }

        if (isset($filters['network_ids'])) {
            $query->whereIn('networks.network_id', $filters['network_ids']);
        }

        $groupedFilters = [];
        foreach (($filters['column_filters'] ?? []) as $filter) {
            $field = (string) ($filter['field'] ?? '');
            if (! array_key_exists($field, self::SORT_FIELDS)) {
                continue;
            }
            $groupedFilters[$field][] = $filter;
        }

        foreach ($groupedFilters as $field => $conditions) {
            $query->where(function (Builder $columnQuery) use ($field, $conditions): void {
                foreach ($conditions as $index => $condition) {
                    $apply = function (Builder $target) use ($field, $condition): void {
                        $this->applyColumnCondition($target, $field, $condition);
                    };
                    $logic = strtolower((string) ($condition['logic'] ?? 'or'));

                    if ($index === 0 || $logic === 'and') {
                        $columnQuery->where($apply);
                    } else {
                        $columnQuery->orWhere($apply);
                    }
                }
            });
        }
    }

    private function applyColumnCondition(Builder $query, string $field, array $condition): void
    {
        $operator = (string) ($condition['operator'] ?? 'contains');
        $value = isset($condition['value']) ? trim((string) $condition['value']) : null;

        switch ($field) {
            case 'network':
                $query->where(function (Builder $networkQuery) use ($operator, $value): void {
                    $negativeTextOperator = in_array($operator, ['not_contains', 'not_starts_with', 'not_ends_with'], true);
                    $combine = $negativeTextOperator ? 'where' : 'orWhere';
                    $this->applyScalarCondition($networkQuery, 'network_name', $operator, $value);
                    if (in_array($operator, ['contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with'], true)) {
                        $networkQuery->{$combine}(function (Builder $uuidQuery) use ($operator, $value): void {
                            $this->applyScalarCondition($uuidQuery, 'network_uuid', $operator, $value);
                        });
                    }
                });
                return;

            case 'owner':
                $query->whereHas('owner', function (Builder $ownerQuery) use ($operator, $value): void {
                    $this->applyScalarCondition($ownerQuery, 'user_full_name', $operator, $value);
                });
                return;

            case 'phone':
                $this->applyScalarCondition($query, 'network_phone_number', $operator, $value);
                return;

            case 'location':
                $query->where(function (Builder $locationQuery) use ($operator, $value): void {
                    $locationQuery->whereHas('governorate', function (Builder $governorateQuery) use ($operator, $value): void {
                        $this->applyScalarCondition($governorateQuery, 'governorate_name', $operator, $value);
                    })->orWhereHas('directorate', function (Builder $directorateQuery) use ($operator, $value): void {
                        $this->applyScalarCondition($directorateQuery, 'directorate_name', $operator, $value);
                    });
                });
                return;

            case 'status':
                $this->applyScalarCondition($query, 'status', $operator, $value);
                return;

            case 'created':
                $this->applyScalarCondition($query, 'created_at', $operator, $value, true);
                return;
        }
    }

    private function applyScalarCondition(
        Builder $query,
        string $column,
        string $operator,
        ?string $value,
        bool $date = false
    ): void {
        if (in_array($operator, ['is_empty', 'is_null'], true)) {
            $query->where(function (Builder $emptyQuery) use ($column): void {
                $emptyQuery->whereNull($column)->orWhere($column, '=', '');
            });
            return;
        }

        if (in_array($operator, ['is_not_empty', 'is_not_null'], true)) {
            $query->whereNotNull($column)->where($column, '!=', '');
            return;
        }

        if ($value === null || $value === '') {
            return;
        }

        if ($date) {
            $comparison = match ($operator) {
                'not_equals' => '!=',
                'less_than' => '<',
                'less_than_or_equal' => '<=',
                'greater_than' => '>',
                'greater_than_or_equal' => '>=',
                default => '=',
            };
            $query->whereDate($column, $comparison, $value);
            return;
        }

        $escaped = addcslashes($value, '%_\\');
        match ($operator) {
            'contains' => $query->where($column, 'like', "%{$escaped}%"),
            'not_contains' => $query->where($column, 'not like', "%{$escaped}%"),
            'starts_with' => $query->where($column, 'like', "{$escaped}%"),
            'not_starts_with' => $query->where($column, 'not like', "{$escaped}%"),
            'ends_with' => $query->where($column, 'like', "%{$escaped}"),
            'not_ends_with' => $query->where($column, 'not like', "%{$escaped}"),
            'not_equals' => $query->where($column, '!=', $value),
            'less_than' => $query->where($column, '<', $value),
            'less_than_or_equal' => $query->where($column, '<=', $value),
            'greater_than' => $query->where($column, '>', $value),
            'greater_than_or_equal' => $query->where($column, '>=', $value),
            default => $query->where($column, '=', $value),
        };
    }

    /**
     * Apply allowlisted multi-column order before applying the stable cursor.
     *
     * @param array<string, mixed> $filters
     */
    protected function paginateOrAll(
        Builder $query,
        array $filters,
        ?string $orderColumn = null
    ): Collection|CursorPaginator {
        $sorts = $filters['sorts'] ?? [];
        $orderedFields = [];

        foreach ($sorts as $sort) {
            $field = (string) ($sort['field'] ?? '');
            $direction = strtolower((string) ($sort['direction'] ?? 'asc'));
            if (! array_key_exists($field, self::SORT_FIELDS) || ! in_array($direction, ['asc', 'desc'], true)) {
                continue;
            }

            $this->applySort($query, $field, $direction);
            $orderedFields[] = $field;
        }

        if ($orderedFields === []) {
            $query->orderBy($orderColumn ?? 'network_id', 'desc');
        } else {
            // The primary sort fields are not unique; always append a stable cursor tie-breaker.
            $query->orderBy('network_id', 'asc');
        }

        if (! empty($filters['all'])) {
            return $query->get();
        }

        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 100);
        return $query->cursorPaginate($perPage);
    }

    private function applySort(Builder $query, string $field, string $direction): void
    {
        switch ($field) {
            case 'network':
                $query->orderBy('network_name', $direction);
                return;
            case 'owner':
                $query->addSelect([
                    'owner_sort_value' => User::query()
                        ->select('user_full_name')
                        ->whereColumn('users.user_id', 'networks.owner_id')
                        ->limit(1),
                ])->orderBy('owner_sort_value', $direction);
                return;
            case 'phone':
                $query->orderBy('network_phone_number', $direction);
                return;
            case 'location':
                $query->addSelect([
                    'governorate_sort_value' => Governorate::query()
                        ->select('governorate_name')
                        ->whereColumn('governorates.governorate_id', 'networks.governorate_id')
                        ->limit(1),
                    'directorate_sort_value' => Directorate::query()
                        ->select('directorate_name')
                        ->whereColumn('directorates.directorate_id', 'networks.directorate_id')
                        ->limit(1),
                ])->orderBy('governorate_sort_value', $direction)
                  ->orderBy('directorate_sort_value', $direction);
                return;
            case 'status':
                $query->orderBy('status', $direction);
                return;
            case 'created':
                $query->orderBy('created_at', $direction);
                return;
        }
    }

    public function getFiltered(
        array $filters = [],
        array $relations = ['owner', 'governorate', 'directorate']
    ): Collection|CursorPaginator {
        return parent::getFiltered($filters, $relations);
    }

    public function getTrashedFiltered(
        array $filters = [],
        array $relations = ['governorate', 'directorate']
    ): Collection|CursorPaginator {
        return parent::getTrashedFiltered($filters, $relations);
    }

    public function findByPhone(string $phone): ?Network
    {
        return $this->model->newQuery()->where('network_phone_number', $phone)->first();
    }

    public function findByUuid(string $uuid): ?Network
    {
        return $this->model->newQuery()->where('network_uuid', $uuid)->first();
    }

    public function isNameUnique(string $name, ?int $ignoreId = null): bool
    {
        $query = $this->model->newQuery()->where('network_name', $name);
        if ($ignoreId) {
            $query->where('network_id', '!=', $ignoreId);
        }
        return ! $query->exists();
    }

    public function syncPhoneForUser(int $ownerId, string $phone): int
    {
        return $this->model->newQuery()
            ->where('owner_id', $ownerId)
            ->update(['network_phone_number' => $phone]);
    }

    public function findWithStakeholders(int $networkId): ?Network
    {
        return $this->model->newQuery()
            ->with(['owner', 'pos.owner'])
            ->find($networkId);
    }
}
