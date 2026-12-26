<?php

namespace App\Services\Settings\Margins;

use App\Models\CategoryModel;
use App\Models\GolonganModel;
use App\Models\MainGolonganModel;
use App\Models\MarginSetting;
use App\Models\MarginsModel;
use App\Models\MasterObatModel;
use App\Models\SubGolonganModel;
use App\Repositories\Settings\Margins\MarginsRepository;
use Illuminate\Support\Collection;

class MarginsService
{
    public const PRIORITY_KEY = 'margin_priority';

    public const DEFAULT_PRIORITY = [
        'obat',
        'sub_golongan',
        'main_golongan',
        'golongan',
    ];

    public const PRIORITY_OPTIONS = [
        'obat' => 'Obat',
        'sub_golongan' => 'Sub Golongan',
        'main_golongan' => 'Main Golongan',
        'golongan' => 'Golongan',
    ];

    private ?array $marginPriorityCache = null;

    /** @var array<int, MarginsModel|null> */
    private array $activeMarginCache = [];

    private ?Collection $activeMargins = null;

    /**
     * Create a new class instance.
     */
    protected $MarginsRepository;

    public function __construct(MarginsRepository $MarginsRepository)
    {
        $this->MarginsRepository = $MarginsRepository;
    }

    /**
     * Create a new class instance.
     */
    public function getMargins()
    {
        $dataMargins = $this->MarginsRepository->getMargins();

        return $dataMargins;
    }

    public function getMarginsTable()
    {
        $Margins = $this->MarginsRepository->getMargins();
        $referenceModels = [
            'kategori' => CategoryModel::class,
            'golongan' => GolonganModel::class,
            'main_golongan' => MainGolonganModel::class,
            'sub_golongan' => SubGolonganModel::class,
            'obat' => MasterObatModel::class,
        ];
        $references = collect();

        foreach ($referenceModels as $level => $model) {
            $referenceIds = $Margins->where('tingkat', $level)
                ->pluck('reference_id')
                ->filter()
                ->unique()
                ->values();

            if ($referenceIds->isNotEmpty()) {
                $query = $model::query()->whereIn('id', $referenceIds);

                if ($level === 'main_golongan') {
                    $query->with('golongan:id,nama');
                } elseif ($level === 'sub_golongan') {
                    $query->with(['mainGolongan:id,golongan_id,nama', 'mainGolongan.golongan:id,nama']);
                }

                $references->put($level, $query->get()->keyBy('id'));
            }
        }

        $dataMargins = [];
        foreach ($Margins as $r) {
            $reference = $references->get($r->tingkat)?->get($r->reference_id);
            $referenceName = $reference?->name ?? $reference?->nama ?? $reference?->nama_obat ?? '-';
            $mainGolongan = $r->tingkat === 'sub_golongan' ? $reference?->mainGolongan : null;
            $golongan = match ($r->tingkat) {
                'main_golongan' => $reference?->golongan,
                'sub_golongan' => $mainGolongan?->golongan,
                default => null,
            };
            $persentase = ($r->faktor_jual - 1) * 100;
            $dataMargins[] = [
                'id' => $r->id,
                'reference_id' => $referenceName,
                'golongan_name' => $golongan?->nama,
                'main_golongan_name' => $mainGolongan?->nama,
                'reference_search' => implode(' ', array_filter([$referenceName, $mainGolongan?->nama, $golongan?->nama])),
                'faktor_jual' => $r->faktor_jual,
                'persentase' => number_format($persentase).'%',
                'tingkat' => $r->tingkat,
                'is_active' => $r->is_active,
                'is_used' => $r->used_at !== null || $r->used_batch_count > 0,
                'used_product_count' => (int) $r->used_product_count,
                'used_batch_count' => (int) $r->used_batch_count,
            ];
        }

        return $dataMargins;
    }

    public static function priorityOptions(): array
    {
        return self::PRIORITY_OPTIONS;
    }

    public function marginPriority(): array
    {
        if ($this->marginPriorityCache !== null) {
            return $this->marginPriorityCache;
        }

        $setting = MarginSetting::firstOrCreate(
            ['key' => self::PRIORITY_KEY],
            ['value' => ['priority' => self::DEFAULT_PRIORITY]]
        );

        return $this->marginPriorityCache = $this->sanitizePriority($setting->value['priority'] ?? []);
    }

    public function updateMarginPriority(array $priority): array
    {
        $priority = $this->sanitizePriority($priority);

        MarginSetting::updateOrCreate(
            ['key' => self::PRIORITY_KEY],
            ['value' => ['priority' => $priority]]
        );

        $this->marginPriorityCache = $priority;
        $this->activeMarginCache = [];

        return $priority;
    }

    public function activeMarginForObat(MasterObatModel $obat): ?MarginsModel
    {
        $cacheKey = (int) $obat->getKey();

        if (array_key_exists($cacheKey, $this->activeMarginCache)) {
            return $this->activeMarginCache[$cacheKey];
        }

        $activeMargins = $this->activeMargins ??= MarginsModel::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (MarginsModel $margin) => $margin->tingkat.':'.$margin->reference_id);
        $margin = null;

        foreach ($this->marginPriority() as $level) {
            $referenceId = $this->referenceIdForObat($obat, $level);

            if ($referenceId && ($candidate = $activeMargins->get($level.':'.$referenceId)?->first())) {
                $margin = $candidate;
                break;
            }
        }

        return $this->activeMarginCache[$cacheKey] = $margin;
    }

    public function marginReferenceLabelForObat(MasterObatModel $obat, ?MarginsModel $margin): ?string
    {
        if (! $margin) {
            return null;
        }

        return match ($margin->tingkat) {
            'obat' => $obat->nama_obat,
            'sub_golongan' => $obat->subGolongan->nama ?? null,
            'main_golongan' => $obat->mainGolongan->nama ?? null,
            'golongan' => $obat->golongan->nama ?? null,
            default => ($reference = $margin->getReference())
                ? ($reference->nama ?? $reference->name ?? $reference->nama_obat ?? null)
                : null,
        };
    }

    public function createMargins(array $data)
    {
        $dataMargins = $this->MarginsRepository->createMargins($data);
        $this->forgetMarginLookupCache();

        return $dataMargins;
    }

    public function findByIdMargins($id)
    {
        $Margins = $this->MarginsRepository->findByIdMargins($id);
        $Margins->is_used = $Margins->used_at !== null || $Margins->used_batch_count > 0;

        return $Margins;
    }

    public function markMarginUsed(MarginsModel $margin): void
    {
        if ($margin->used_at !== null) {
            return;
        }

        MarginsModel::query()->whereKey($margin->id)->whereNull('used_at')->update(['used_at' => now()]);
        $margin->used_at = now();
        $margin->syncOriginalAttribute('used_at');
    }

    public function updateMargins($id, array $data)
    {
        $Margins = $this->MarginsRepository->findByIdMargins($id);
        unset($Margins->reference_text);
        $Margins->update($data);
        $this->forgetMarginLookupCache();

        return $Margins;
    }

    public function deleteMargins($id)
    {
        $deleted = $this->MarginsRepository->findByIdMargins($id)->delete();
        $this->forgetMarginLookupCache();

        return $deleted;
    }

    public function getReferences($tingkat, ?int $marginId = null)
    {
        $query = match ($tingkat) {
            'kategori' => CategoryModel::select('id', 'name'),
            'golongan' => GolonganModel::select('id', 'nama'),
            'main_golongan' => MainGolonganModel::select('id', 'nama'),
            'sub_golongan' => SubGolonganModel::select('id', 'nama'),
            'obat' => MasterObatModel::select('id', 'nama_obat as nama'),
            default => null,
        };

        if ($query === null) {
            return collect();
        }

        if (in_array($tingkat, ['golongan', 'main_golongan', 'sub_golongan'], true)) {
            $assignedReferences = MarginsModel::query()
                ->select('reference_id')
                ->where('tingkat', $tingkat)
                ->whereNotNull('reference_id')
                ->when($marginId !== null, fn ($query) => $query->where('id', '!=', $marginId));

            $query->whereNotIn('id', $assignedReferences);
        }

        return $query->get();
    }

    public function updateStatus($id, $status)
    {
        $updated = $this->MarginsRepository->updateStatus($id, $status);
        $this->forgetMarginLookupCache();

        return $updated;
    }

    private function sanitizePriority(array $priority): array
    {
        $allowed = array_keys(self::PRIORITY_OPTIONS);
        $cleanPriority = collect($priority)
            ->map(fn ($level) => (string) $level)
            ->filter(fn ($level) => in_array($level, $allowed, true))
            ->unique()
            ->values()
            ->all();

        // Older settings only contain the three classification levels.
        if (! in_array('obat', $cleanPriority, true)) {
            array_unshift($cleanPriority, 'obat');
        }

        foreach (self::DEFAULT_PRIORITY as $level) {
            if (! in_array($level, $cleanPriority, true)) {
                $cleanPriority[] = $level;
            }
        }

        return array_slice($cleanPriority, 0, count(self::DEFAULT_PRIORITY));
    }

    private function referenceIdForObat(MasterObatModel $obat, string $tingkat): ?int
    {
        $referenceId = match ($tingkat) {
            'obat' => $obat->getKey(),
            'sub_golongan' => $obat->sub_golongan_id,
            'main_golongan' => $obat->main_golongan_id,
            'golongan' => $obat->golongan_id,
            default => null,
        };

        return $referenceId ? (int) $referenceId : null;
    }

    private function forgetMarginLookupCache(): void
    {
        $this->activeMargins = null;
        $this->activeMarginCache = [];
    }
}
