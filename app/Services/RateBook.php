<?php

namespace App\Services;

use App\Models\Rate;
use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RateBook
{
    public function offered(?Service $service, string $clientType): bool
    {
        return $service?->offeredTo($clientType) ?? false;
    }

    public function today(): string
    {
        return Carbon::now(config('app.timezone'))->toDateString();
    }

    public function rateFor(int $itemId, int $serviceId, string $clientType, ?string $asOf = null): ?Rate
    {
        $service = Service::query()->find($serviceId);
        if (! $this->offered($service, $clientType)) {
            return null;
        }

        $asOf = $asOf ?: $this->today();
        $rate = $this->versionFor($itemId, $serviceId, $clientType, $asOf);
        if ($rate || $clientType === 'retail') {
            return $rate;
        }

        return $this->versionFor($itemId, $serviceId, 'retail', $asOf);
    }

    /** @return Collection<int, Rate> */
    public function currentRates(?string $asOf = null): Collection
    {
        $asOf = $asOf ?: $this->today();

        return Rate::query()
            ->with(['item', 'service', 'unit'])
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $asOf)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Rate $rate) => $rate->item_id.'-'.$rate->service_id.'-'.$rate->unit_id.'-'.$rate->client_type)
            ->map(fn (Collection $rows) => $rows->last())
            ->values();
    }

    public function upcomingRate(int $itemId, int $serviceId, int $unitId, string $clientType, ?string $asOf = null): ?Rate
    {
        $asOf = $asOf ?: $this->today();

        return Rate::query()
            ->where('item_id', $itemId)
            ->where('service_id', $serviceId)
            ->where('unit_id', $unitId)
            ->where('client_type', $clientType)
            ->where('is_active', true)
            ->whereDate('effective_from', '>', $asOf)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->first();
    }

    private function versionFor(int $itemId, int $serviceId, string $clientType, string $asOf): ?Rate
    {
        return Rate::query()
            ->where('item_id', $itemId)
            ->where('service_id', $serviceId)
            ->where('client_type', $clientType)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $asOf)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
