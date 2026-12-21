<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Rate;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Services\BrandFavicon;
use App\Services\RateBook;
use App\Support\Money;
use App\Support\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogController extends Controller
{
    public function services(Request $request)
    {
        $clientType = $request->get('client_type', 'retail') === 'commercial' ? 'commercial' : 'retail';
        $column = $clientType === 'commercial' ? 'available_commercial' : 'available_retail';
        $rates = app(RateBook::class)->currentRates()->groupBy('service_id');
        $client = $request->user('sanctum')?->clientProfile;

        return response()->json(
            Service::query()->where('is_active', true)->where($column, true)->orderBy('name')->get()
                ->map(function (Service $service) use ($clientType, $rates, $client) {
                    $rows = $rates->get($service->id, collect());
                    $typed = $rows->where('client_type', $clientType)->min('base_price');
                    if ($typed === null && $clientType === 'commercial') {
                        $typed = $rows->where('client_type', 'retail')->min('base_price');
                    }
                    $payable = $typed !== null ? ($client ? $client->payablePrice((float) $typed) : (float) $typed) : null;

                    return array_merge($service->toArray(), [
                        'from_price' => $payable,
                        'from_price_label' => $payable !== null ? Money::format($payable) : null,
                    ]);
                })
                ->values()
        );
    }

    public function websiteServices()
    {
        $rates = app(RateBook::class)->currentRates()->groupBy('service_id');

        return response()->json(
            Service::query()
                ->where('is_active', true)
                ->where(function ($query) {
                    $query->where('available_retail', true)->orWhere('available_commercial', true);
                })
                ->orderBy('name')
                ->get()
                ->map(function (Service $service) use ($rates) {
                    $rows = $rates->get($service->id, collect());
                    $retail = $rows->where('client_type', 'retail')->min('base_price');
                    $commercial = $rows->where('client_type', 'commercial')->min('base_price');
                    if ($commercial === null && $service->available_commercial) {
                        $commercial = $retail;
                    }

                    $showRetail = $service->available_retail && $service->show_rate_retail && $retail !== null;
                    $showCommercial = $service->available_commercial && $service->show_rate_commercial && $commercial !== null;

                    return [
                        'id' => $service->id,
                        'code' => $service->code,
                        'name' => $service->name,
                        'public_blurb' => $service->public_blurb,
                        'tat_hours' => $service->tat_hours,
                        'available_retail' => (bool) $service->available_retail,
                        'available_commercial' => (bool) $service->available_commercial,
                        'retail_from_label' => $showRetail ? Money::format((float) $retail) : null,
                        'commercial_from_label' => $showCommercial ? Money::format((float) $commercial) : null,
                    ];
                })
                ->values()
        );
    }

    public function items(Request $request)
    {
        $query = Item::query()->with('unit')->where('is_active', true);
        if ($request->filled('service_id')) {
            $serviceId = $request->integer('service_id');
            $clientType = $request->get('client_type', 'retail') === 'commercial' ? 'commercial' : 'retail';
            $service = Service::query()->find($serviceId);
            if (! app(RateBook::class)->offered($service, $clientType)) {
                return response()->json([]);
            }
            $query->whereHas('services', function ($q) use ($serviceId) {
                $q->where('services.id', $serviceId)->where('item_service_mappings.is_allowed', true);
            });
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function rates(Request $request)
    {
        $clientType = $request->get('client_type', 'retail') === 'commercial' ? 'commercial' : 'retail';
        $column = $clientType === 'commercial' ? 'available_commercial' : 'available_retail';
        $serviceIds = Service::query()->where('is_active', true)->where($column, true)->pluck('id');

        $current = app(RateBook::class)->currentRates()->whereIn('service_id', $serviceIds)->values();
        $typed = $current->where('client_type', $clientType)->values();

        if ($clientType === 'commercial') {
            $covered = $typed->map(fn (Rate $rate) => $rate->item_id.'-'.$rate->service_id)->all();
            $fallback = $current
                ->where('client_type', 'retail')
                ->filter(fn (Rate $rate) => ! in_array($rate->item_id.'-'.$rate->service_id, $covered, true));
            $typed = $typed->concat($fallback)->values();
        }

        $client = $request->user('sanctum')?->clientProfile;
        $rates = $typed->map(function (Rate $rate) use ($client) {
            $list = (float) $rate->base_price;
            $payable = $client ? $client->payablePrice($list) : $list;

            return [
                'id' => $rate->id,
                'item_id' => $rate->item_id,
                'service_id' => $rate->service_id,
                'unit_id' => $rate->unit_id,
                'client_type' => $rate->client_type,
                'base_price' => $list,
                'payable_price' => $payable,
                'base_price_label' => Money::format($payable),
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
            'gst_rate' => \App\Services\GstRate::current(),
            'gst_inclusive' => \App\Services\GstRate::currentInclusive(),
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
                'about_title' => $site['site_about_title'],
                'about' => $site['site_about'],
                'services_title' => $site['site_services_title'],
                'services_intro' => $site['site_services_intro'],
                'contact_title' => $site['site_contact_title'],
                'contact_intro' => $site['site_contact_intro'],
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
            'razorpay_key_id' => SystemSetting::getValue('razorpay_'.(SystemSetting::getValue('razorpay_mode', 'sandbox') === 'production' ? 'production' : 'sandbox').'_key_id', '') ?: SystemSetting::getValue('razorpay_key_id', ''),
            'razorpay_mode' => SystemSetting::getValue('razorpay_mode', 'sandbox') === 'production' ? 'production' : 'sandbox',
            'company_bank' => [
                'account_name' => SystemSetting::getValue('company_bank_name', ''),
                'account_number' => SystemSetting::getValue('company_account_number', ''),
                'ifsc' => SystemSetting::getValue('company_ifsc', ''),
                'branch' => SystemSetting::getValue('company_bank_branch', ''),
            ],
        ]);
    }
}
