<?php

namespace App\Repositories;

use App\Interfaces\NetworkPosRepositoryInterface;
use App\Models\NetworkPos;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * مستودع إدارة ارتباط نقاط البيع بمزودي الشبكات (Enterprise Network POS Repository).
 *
 * @property NetworkPos $model
 */
class NetworkPosRepository extends BaseRepository implements NetworkPosRepositoryInterface
{
    public function __construct(NetworkPos $model)
    {
        parent::__construct($model);
    }

    /**
     * جلب قائمة الارتباطات مع الفلترة والترقيم بالمؤشر.
     */
    public function getFiltered(array $filters = [], array $relations = ['network.governorate', 'network.directorate', 'pos.governorate', 'pos.directorate']): Collection|CursorPaginator
    {
        $query = $this->model->newQuery()->with($relations);

        if (! empty($filters['network_id'])) {
            $query->forNetwork((int) $filters['network_id']);
        }

        if (! empty($filters['pos_id'])) {
            $query->forPos((int) $filters['pos_id']);
        }

        if (isset($filters['scoped_network_ids']) || isset($filters['scoped_pos_ids'])) {
            $scopedNetworks = $filters['scoped_network_ids'] ?? [];
            $scopedPos = $filters['scoped_pos_ids'] ?? [];
            $query->where(function ($q) use ($scopedNetworks, $scopedPos) {
                $hasCondition = false;
                if (! empty($scopedNetworks)) {
                    $q->whereIn('network_pos.network_id', $scopedNetworks);
                    $hasCondition = true;
                }
                if (! empty($scopedPos)) {
                    if ($hasCondition) {
                        $q->orWhereIn('network_pos.pos_id', $scopedPos);
                    } else {
                        $q->whereIn('network_pos.pos_id', $scopedPos);
                    }
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('0 = 1');
                }
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== null) {
            $status = filter_var($filters['status'], FILTER_VALIDATE_BOOLEAN);
            $status ? $query->active() : $query->inactive();
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->whereHas('network', function ($nq) use ($search) {
                    $nq->where('network_name', 'like', "%{$search}%");
                })->orWhereHas('pos', function ($pq) use ($search) {
                    $pq->where('pos_name', 'like', "%{$search}%")
                        ->orWhere('pos_phone_number', 'like', "%{$search}%");
                });
            });
        }

        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 50);

        if (! empty($filters['all'])) {
            return $query->orderBy('network_pos_id', 'desc')->get();
        }

        return $query->orderBy('network_pos_id', 'desc')->cursorPaginate(
            $perPage,
            ['*'],
            'cursor',
            $filters['cursor'] ?? null
        );
    }

    /**
     * البحث عن ارتباط محدد بين شبكة ونقطة بيع.
     */
    public function findByNetworkAndPos(int $networkId, int $posId, bool $withTrashed = false): ?NetworkPos
    {
        $query = $this->model->newQuery();
        if ($withTrashed) {
            $query->withTrashed();
        }

        return $query
            ->forNetwork($networkId)
            ->forPos($posId)
            ->first();
    }

    /**
     * جلب نقاط البيع المرتبطة بشبكة محددة.
     */
    public function findByIdWithTrashed(int $id): ?NetworkPos
    {
        return $this->model->newQuery()->withTrashed()->find($id);
    }

    public function getTrashedForNetwork(int $networkId, array $filters = []): Collection|CursorPaginator
    {
        $query = $this->model->newQuery()->onlyTrashed()->with(['network.governorate', 'network.directorate', 'pos.governorate', 'pos.directorate'])
            ->where('network_id', $networkId)
            ->orderByDesc('network_pos_id');
        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 50);

        return $query->cursorPaginate($perPage, ['*'], 'cursor', $filters['cursor'] ?? null);
    }

    public function getTrashedForPos(int $posId, array $filters = []): Collection|CursorPaginator
    {
        $query = $this->model->newQuery()->onlyTrashed()->with(['network', 'pos'])
            ->where('pos_id', $posId)
            ->orderByDesc('network_pos_id');
        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 50);

        return $query->cursorPaginate($perPage, ['*'], 'cursor', $filters['cursor'] ?? null);
    }

    public function getPosForNetwork(int $networkId, array $filters = []): Collection|CursorPaginator
    {
        $filters['network_id'] = $networkId;

        return $this->getFiltered($filters, ['pos.governorate', 'pos.directorate']);
    }

    /**
     * جلب الشبكات المرتبطة بنقطة بيع محددة.
     */
    public function getNetworksForPos(int $posId, array $filters = []): Collection|CursorPaginator
    {
        $filters['pos_id'] = $posId;

        return $this->getFiltered($filters, ['network.governorate', 'network.directorate']);
    }

    /**
     * تغيير حالة مجموعة ارتباطات مجمعة (تفعيل أو تعطيل).
     */
    public function bulkToggleStatus(array $ids, bool $status): int
    {
        if (empty($ids)) {
            return 0;
        }

        // قفل السجلات للتعديل الآمن
        $this->model->newQuery()->whereIn('network_pos_id', $ids)->lockForUpdate()->get();

        $count = $this->model->newQuery()
            ->whereIn('network_pos_id', $ids)
            ->update(['status' => $status]);

        if ($count > 0) {
            $this->recordModification(
                $this->model,
                ['status' => ! $status],
                ['status' => $status, 'affected_ids' => $ids]
            );
        }

        return $count;
    }
}
