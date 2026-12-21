<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\ClientAddress;
use App\Models\Employee;
use App\Models\Item;
use App\Models\MenuMain;
use App\Models\MenuRolegroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\OrderTagService;
use App\Models\Rate;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        SystemSetting::setValue('currency_code', 'INR');
        SystemSetting::setValue('currency_symbol', '₹');
        SystemSetting::setValue('currency_locale', 'en-IN');
        SystemSetting::setValue('currency_display_mode', 'totals');
        SystemSetting::setValue('razorpay_enabled', '0');
        SystemSetting::setValue('razorpay_key_id', '');
        SystemSetting::setValue('razorpay_key_secret', '', true);
        SystemSetting::setValue('razorpay_webhook_secret', '', true);
        SystemSetting::setValue('company_bank_name', 'Swachha Laundry Current A/C');
        SystemSetting::setValue('company_account_number', '');
        SystemSetting::setValue('company_ifsc', '');
        SystemSetting::setValue('company_bank_branch', '');
        \App\Support\WebsiteContent::seedDefaults();

        $emailMap = [
            'admin@swachha.local' => 'admin@swachhalaundry.com',
            'operator@swachha.local' => 'operator@swachhalaundry.com',
            'rider@swachha.local' => 'rider@swachhalaundry.com',
            'client@swachha.local' => 'client@swachhalaundry.com',
        ];
        foreach ($emailMap as $old => $new) {
            if (! User::query()->where('email', $new)->exists()) {
                User::query()->where('email', $old)->update(['email' => $new]);
            }
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@swachhalaundry.com'],
            [
                'name' => 'Super Admin',
                'password' => 'password',
                'role' => 'super_admin',
                'phone' => '9999999999',
                'is_active' => true,
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'operator@swachhalaundry.com'],
            [
                'name' => 'Floor Operator',
                'password' => 'password',
                'role' => 'floor_operator',
                'phone' => '9888888888',
                'is_active' => true,
            ]
        );

        $rider = User::query()->updateOrCreate(
            ['email' => 'rider@swachhalaundry.com'],
            [
                'name' => 'Primary Rider',
                'password' => 'password',
                'role' => 'rider',
                'phone' => '9777777777',
                'is_active' => true,
            ]
        );

        $clientUser = User::query()->updateOrCreate(
            ['email' => 'client@swachhalaundry.com'],
            [
                'name' => 'Demo Client',
                'password' => 'password',
                'role' => 'client',
                'phone' => '9666666666',
                'phone_verified_at' => now(),
                'is_active' => true,
            ]
        );

        $client = Client::query()->updateOrCreate(
            ['user_id' => $clientUser->id],
            [
                'client_type' => 'retail',
                'preferred_payment_mode' => 'UPI_QR',
                'billing_frequency' => 'per_order',
            ]
        );
        if (empty($client->client_code)) {
            $client->update(['client_code' => Client::nextCode()]);
        }

        $commercialUser = User::query()->updateOrCreate(
            ['email' => 'hotel@swachhalaundry.com'],
            [
                'name' => 'Lotus Hotel',
                'password' => 'password',
                'role' => 'client',
                'phone' => '9555555555',
                'phone_verified_at' => now(),
                'is_active' => true,
            ]
        );
        $commercial = Client::query()->updateOrCreate(
            ['user_id' => $commercialUser->id],
            [
                'client_type' => 'commercial',
                'company_name' => 'Lotus Hotel',
                'preferred_payment_mode' => 'CREDIT',
                'billing_frequency' => 'monthly',
            ]
        );
        if (empty($commercial->client_code)) {
            $commercial->update(['client_code' => Client::nextCode()]);
        }
        ClientAddress::query()->updateOrCreate(
            ['client_id' => $commercial->id, 'label' => 'Hotel'],
            [
                'address_line' => '88 Baner Road, Lotus Hotel Laundry Dock',
                'city' => 'Pune',
                'pin_code' => '411045',
                'is_default' => true,
            ]
        );

        $homeAddr = ClientAddress::query()->updateOrCreate(
            ['client_id' => $client->id, 'label' => 'Home'],
            [
                'address_line' => '12 Lotus Residency, Near City Mall',
                'city' => 'Pune',
                'pin_code' => '411001',
                'is_default' => true,
            ]
        );

        ClientAddress::query()->updateOrCreate(
            ['client_id' => $client->id, 'label' => 'Office'],
            [
                'address_line' => '3rd Floor, Swachha Hub, FC Road',
                'city' => 'Pune',
                'pin_code' => '411004',
                'is_default' => false,
            ]
        );

        Employee::query()->updateOrCreate(
            ['phone' => '9000000001'],
            [
                'name' => 'Ravi Pressman',
                'department' => 'Pressing',
                'basic_labour_rate' => 450,
                'join_date' => now()->subMonths(8)->toDateString(),
                'is_active' => true,
            ]
        );
        Employee::query()->updateOrCreate(
            ['phone' => '9000000002'],
            [
                'name' => 'Meena Washer',
                'department' => 'Wash Floor',
                'basic_labour_rate' => 400,
                'join_date' => now()->subMonths(4)->toDateString(),
                'is_active' => true,
            ]
        );

        $groups = [
            ['name' => 'Super Admin', 'role_key' => 'super_admin'],
            ['name' => 'Floor Operator', 'role_key' => 'floor_operator'],
        ];
        foreach ($groups as $g) {
            MenuRolegroup::query()->updateOrCreate(['role_key' => $g['role_key']], $g + ['is_active' => true]);
        }

        MenuMain::query()->where('menu_controller', 'admin.plant')->update([
            'menu_name' => 'Floor board',
            'menu_remark' => 'Floor board',
        ]);

        $menus = [
            ['menu_name' => 'Dashboard', 'menu_controller' => 'admin.dashboard', 'menu_icon' => 'home', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 1],
            ['menu_name' => 'Masters', 'menu_controller' => null, 'menu_icon' => 'layers', 'menu_level' => 0, 'is_dropdown' => true, 'menu_position' => 2],
            ['menu_name' => 'Units', 'menu_controller' => 'admin.units', 'menu_icon' => 'ruler', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 1, 'parent' => 'Masters'],
            ['menu_name' => 'Items', 'menu_controller' => 'admin.items', 'menu_icon' => 'shirt', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 2, 'parent' => 'Masters'],
            ['menu_name' => 'Services', 'menu_controller' => 'admin.services', 'menu_icon' => 'sparkles', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 3, 'parent' => 'Masters'],
            ['menu_name' => 'Rates', 'menu_controller' => 'admin.rates', 'menu_icon' => 'indian-rupee', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 4, 'parent' => 'Masters'],
            ['menu_name' => 'Clients', 'menu_controller' => 'admin.clients', 'menu_icon' => 'users', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 5, 'parent' => 'Masters'],
            ['menu_name' => 'Users', 'menu_controller' => 'admin.users', 'menu_icon' => 'users', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 6, 'parent' => 'Masters'],
            ['menu_name' => 'Orders', 'menu_controller' => 'admin.orders', 'menu_icon' => 'package', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 3],
            ['menu_name' => 'Floor board', 'menu_controller' => 'admin.plant', 'menu_icon' => 'factory', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 4],
            ['menu_name' => 'Labour & Pay', 'menu_controller' => null, 'menu_icon' => 'wallet', 'menu_level' => 0, 'is_dropdown' => true, 'menu_position' => 5],
            ['menu_name' => 'Employees', 'menu_controller' => 'admin.employees', 'menu_icon' => 'user-cog', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 1, 'parent' => 'Labour & Pay'],
            ['menu_name' => 'Daily Labour Sheet', 'menu_controller' => 'admin.labour.sheet', 'menu_icon' => 'calendar', 'menu_level' => 1, 'is_dropdown' => false, 'menu_position' => 2, 'parent' => 'Labour & Pay'],
            ['menu_name' => 'Accounts', 'menu_controller' => 'admin.accounts', 'menu_icon' => 'book', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 6],
            ['menu_name' => 'Rider Settlements', 'menu_controller' => 'admin.rider-settlements', 'menu_icon' => 'bike', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 7],
            ['menu_name' => 'Settings', 'menu_controller' => 'admin.settings', 'menu_icon' => 'settings', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 8],
            ['menu_name' => 'Server Health', 'menu_controller' => 'admin.server-health', 'menu_icon' => 'activity', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 9],
            ['menu_name' => 'Menu Manage', 'menu_controller' => 'admin.menus', 'menu_icon' => 'menu', 'menu_level' => 0, 'is_dropdown' => false, 'menu_position' => 10],
        ];

        $ids = [];
        foreach ($menus as $m) {
            $parentId = 0;
            if (!empty($m['parent'])) {
                $parentId = $ids[$m['parent']] ?? 0;
            }
            $row = MenuMain::query()->updateOrCreate(
                ['menu_name' => $m['menu_name'], 'menu_level' => $m['menu_level']],
                [
                    'is_dropdown' => $m['is_dropdown'],
                    'menu_mapped_under' => $parentId,
                    'menu_controller' => $m['menu_controller'],
                    'menu_icon' => $m['menu_icon'],
                    'is_active' => true,
                    'menu_remark' => $m['menu_name'],
                    'menu_position' => $m['menu_position'],
                ]
            );
            $ids[$m['menu_name']] = $row->id;
        }

        $super = MenuRolegroup::query()->where('role_key', 'super_admin')->first();
        $floor = MenuRolegroup::query()->where('role_key', 'floor_operator')->first();
        $allMenuIds = MenuMain::query()->pluck('id');
        $super->menus()->sync($allMenuIds);
        $floorMenus = MenuMain::query()->whereIn('menu_controller', [
            'admin.dashboard', 'admin.orders', 'admin.plant', 'admin.items', 'admin.services',
        ])->orWhereIn('menu_name', ['Masters'])->pluck('id');
        $floor->menus()->sync($floorMenus);

        $pcs = Unit::query()->updateOrCreate(['code' => 'PCS'], ['name' => 'Pieces', 'allows_decimal' => false, 'is_active' => true]);
        $kg = Unit::query()->updateOrCreate(['code' => 'KG'], ['name' => 'Kilograms', 'allows_decimal' => true, 'is_active' => true]);
        Unit::query()->updateOrCreate(['code' => 'PAIR'], ['name' => 'Pairs', 'allows_decimal' => false, 'is_active' => true]);

        $services = [
            ['code' => 'WASH_FOLD', 'name' => 'Wash & Fold', 'tat_hours' => 24, 'public_blurb' => 'Everyday clothes washed, dried, and folded, ready for the cupboard.'],
            ['code' => 'WASH_IRON', 'name' => 'Wash & Iron', 'tat_hours' => 24, 'public_blurb' => 'Washed and pressed so shirts and formals are ready to wear.'],
            ['code' => 'DRY_CLEAN', 'name' => 'Dry Cleaning', 'tat_hours' => 48, 'public_blurb' => 'Gentle care for suits, sarees, and delicate fabrics.'],
            ['code' => 'STEAM_PRESS', 'name' => 'Steam Press', 'tat_hours' => 12, 'public_blurb' => 'Steam finish for clothes that only need pressing.'],
            ['code' => 'SHOE_CARE', 'name' => 'Shoe Care', 'tat_hours' => 48, 'public_blurb' => 'Sports shoes cleaned and refreshed.'],
        ];
        foreach ($services as $s) {
            Service::query()->updateOrCreate(['code' => $s['code']], $s + ['is_active' => true]);
        }

        $items = [
            ['code' => 'APP-SHIRT', 'name' => 'Shirt', 'category' => 'Apparel', 'unit_id' => $pcs->id, 'price' => 50],
            ['code' => 'APP-PANT', 'name' => 'Pant', 'category' => 'Apparel', 'unit_id' => $pcs->id, 'price' => 60],
            ['code' => 'BED-DBL', 'name' => 'Double Bedsheet', 'category' => 'Bedding', 'unit_id' => $pcs->id, 'price' => 120],
            ['code' => 'FTW-SNK', 'name' => 'Sports Shoes', 'category' => 'Footwear', 'unit_id' => $pcs->id, 'price' => 199],
            ['code' => 'BAG-KG', 'name' => 'Mixed Laundry Bag', 'category' => 'Bulk', 'unit_id' => $kg->id, 'price' => 80],
        ];

        $washFold = Service::query()->where('code', 'WASH_FOLD')->first();
        $washIron = Service::query()->where('code', 'WASH_IRON')->first();
        $dryClean = Service::query()->where('code', 'DRY_CLEAN')->first();
        $shoe = Service::query()->where('code', 'SHOE_CARE')->first();

        foreach ($items as $i) {
            $item = Item::query()->updateOrCreate(
                ['code' => $i['code']],
                [
                    'name' => $i['name'],
                    'category' => $i['category'],
                    'unit_id' => $i['unit_id'],
                    'is_active' => true,
                ]
            );

            $mapServices = [$washFold, $washIron];
            if ($i['code'] === 'FTW-SNK') {
                $mapServices = [$shoe];
            }
            if (in_array($i['code'], ['APP-SHIRT', 'APP-PANT'], true)) {
                $mapServices[] = $dryClean;
            }

            foreach ($mapServices as $svc) {
                if (!$svc) {
                    continue;
                }
                DB::table('item_service_mappings')->updateOrInsert(
                    ['item_id' => $item->id, 'service_id' => $svc->id],
                    ['is_allowed' => true, 'created_at' => now(), 'updated_at' => now()]
                );
                $price = $i['price'] + ($svc->code === 'DRY_CLEAN' ? 40 : 0);
                foreach (['retail', 'commercial'] as $clientType) {
                    Rate::query()->updateOrCreate(
                        [
                            'item_id' => $item->id,
                            'service_id' => $svc->id,
                            'client_type' => $clientType,
                            'unit_id' => $i['unit_id'],
                        ],
                        [
                            'base_price' => $price,
                            'is_active' => true,
                        ]
                    );
                }
            }
        }

        $shirt = Item::query()->where('code', 'APP-SHIRT')->first();
        $shirtRate = $shirt
            ? Rate::query()->where('item_id', $shirt->id)->where('service_id', $washIron?->id)->first()
            : null;

        $demoOrder = Order::query()->updateOrCreate(
            ['order_number' => 'SWC-DEMO-1001'],
            [
                'client_id' => $client->id,
                'rider_id' => $rider->id,
                'address_id' => $homeAddr->id,
                'status' => 'RIDER_ASSIGNED',
                'booking_mode' => 'itemized',
                'pickup_slot' => now()->addHours(3),
                'care_instructions' => 'No bleach · hang dry shirts',
                'subtotal' => 150,
                'tax_amount' => 0,
                'total_amount' => 150,
                'payment_status' => 'pending',
                'payment_mode' => 'COD',
                'zone' => 'Pune Central',
            ]
        );

        if ($shirt && $shirtRate && $washIron) {
            OrderItem::query()->updateOrCreate(
                ['order_id' => $demoOrder->id, 'item_id' => $shirt->id, 'service_id' => $washIron->id],
                [
                    'unit_id' => $shirt->unit_id,
                    'quantity' => 3,
                    'unit_price' => $shirtRate->base_price,
                    'total_price' => 3 * (float) $shirtRate->base_price,
                ]
            );
            $lineTotal = 3 * (float) $shirtRate->base_price;
            $demoOrder->update([
                'subtotal' => $lineTotal,
                'total_amount' => $lineTotal,
            ]);
        }

        Order::query()->updateOrCreate(
            ['order_number' => 'SWC-DEMO-1002'],
            [
                'client_id' => $client->id,
                'rider_id' => $rider->id,
                'address_id' => $homeAddr->id,
                'status' => 'OUT_FOR_DELIVERY',
                'booking_mode' => 'direct',
                'pickup_slot' => now()->subDay(),
                'approx_quantity' => '1 bag mixed laundry',
                'care_instructions' => null,
                'subtotal' => 320,
                'tax_amount' => 0,
                'total_amount' => 320,
                'payment_status' => 'pending',
                'payment_mode' => 'COD',
                'zone' => 'Pune Central',
            ]
        );

        $admin = User::query()->where('email', 'admin@swachhalaundry.com')->first();
        $tagger = app(OrderTagService::class);
        foreach (Order::query()->with(['client', 'items.item', 'items.unit', 'tags'])->get() as $order) {
            if (! $order->confirmed_piece_count && $admin) {
                $count = (int) $order->items->sum(fn ($item) => max(1, (int) round((float) $item->quantity)));
                if ($count < 1 && $order->approx_quantity && preg_match('/(\d+)/', (string) $order->approx_quantity, $match)) {
                    $count = max(1, (int) $match[1]);
                }
                $tagger->confirmPieces($order, max(1, $count), $admin, 'admin');
            } else {
                $tagger->ensureTags($order);
            }
        }
    }
}
