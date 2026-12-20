<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Rate;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Services\BrandFavicon;
use App\Support\Money;
use App\Support\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogController extends Controller
{
    public function services()
    {
        return response()->json(Service::query()->where('is_active', true)->orderBy('name')->get());
    }

    public function items(Request $request)
    {
        $query = Item::query()->with('unit')->where('is_active', true);
        if ($request->filled('service_id')) {
            $serviceId = $request->integer('service_id');
            $query->whereHas('services', function ($q) use ($serviceId) {
                $q->where('services.id', $serviceId)->where('item_service_mappings.is_allowed', true);
            });
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function rates(Request $request)
    {
        $clientType = $request->get('client_type', 'retail');
        $query = Rate::query()
            ->with(['item', 'service', 'unit'])
            ->where('is_active', true)
            ->where('client_type', $clientType);
        if ($clientType !== 'retail' && ! (clone $query)->exists()) {
            $query = Rate::query()
                ->with(['item', 'service', 'unit'])
                ->where('is_active', true)
                ->where('client_type', 'retail');
        }
        $rates = $query
            ->get()
            ->map(function (Rate $rate) {
                return [
                    'id' => $rate->id,
                    'item_id' => $rate->item_id,
                    'service_id' => $rate->service_id,
                    'unit_id' => $rate->unit_id,
                    'base_price' => $rate->base_price,
                    'base_price_label' => Money::format($rate->base_price),
                    'item' => $rate->item,
                    'service' => $rate->service,
                    'unit' => $rate->unit,
                ];
            });

        return response()->json($rates);
    }

    public function favicon(BrandFavicon $favicon): Response
    {
        $payload = $favicon->payload();
        abort_unless($payload, 404);

        return response($payload['bytes'], 200, [
            'Content-Type' => $payload['mime'],
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function settings()
    {
        $site = WebsiteContent::all();

        return response()->json([
            'currency' => Money::settings(),
            'currency_note' => Money::note(),
            'brand' => [
                'name' => 'SWACHHA',
                'tagline' => 'Laundry',
                'colors' => [
                    'navy' => '#0B1F3A',
                    'copper' => '#D4732C',
                    'water' => '#7EC8E3',
                    'bg' => '#F7F9FC',
                ],
                'logo_light' => $site['brand_logo_light'] ?: null,
                'logo_dark' => $site['brand_logo_dark'] ?: null,
                'favicon' => app(BrandFavicon::class)->publicUrl(),
            ],
            'app' => [
                'min_version' => $site['app_min_version'] ?: '1.0.0',
                'force_update' => in_array((string) ($site['app_force_update'] ?? '0'), ['1', 'true'], true),
                'update_message' => $site['app_update_message'] ?: 'Please update SWACHHA Laundry to continue.',
                'store_url' => $site['app_store_url'] ?: null,
            ],
            'website' => [
                'hero_title' => $site['site_hero_title'],
                'hero_subtitle' => $site['site_hero_subtitle'],
                'about' => $site['site_about'],
                'steps' => [
                    $site['site_step_1'],
                    $site['site_step_2'],
                    $site['site_step_3'],
                ],
                'phone' => $site['site_phone'],
                'email' => $site['site_email'],
                'address' => $site['site_address'],
                'hours' => $site['site_hours'],
                'cta_label' => $site['site_cta_label'],
                'cta_secondary' => $site['site_cta_secondary'],
                'footer_text' => $site['site_footer_text'],
            ],
            'razorpay_enabled' => SystemSetting::getValue('razorpay_enabled', '0') === '1',
            'razorpay_key_id' => SystemSetting::getValue('razorpay_key_id', ''),
            'company_bank' => [
                'account_name' => SystemSetting::getValue('company_bank_name', ''),
                'account_number' => SystemSetting::getValue('company_account_number', ''),
                'ifsc' => SystemSetting::getValue('company_ifsc', ''),
                'branch' => SystemSetting::getValue('company_bank_branch', ''),
            ],
        ]);
    }
}
