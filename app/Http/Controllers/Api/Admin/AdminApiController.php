<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Coupon;
use App\Models\ClientAddress;
use App\Models\ClientLedger;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeDailyAttendance;
use App\Models\EmployeeDailyPayment;
use App\Models\EmployeeWagePayment;
use App\Models\BookVoucher;
use App\Models\Invoice;
use App\Services\EmployeeBooks;
use App\Models\Item;
use App\Models\MenuMain;
use App\Models\MenuRolegroup;
use App\Models\Order;
use App\Models\OrderTag;
use App\Models\PlantBatch;
use App\Models\PlantQueueLog;
use App\Models\Rate;
use App\Models\RateAuditLog;
use App\Models\RiderCashSettlement;
use App\Models\RiderShift;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use App\Support\WebsiteContent;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminApiController extends Controller
{
    public function dashboard()
    {
        return response()->json([
            'orders_today' => Order::query()->whereDate('created_at', today())->count(),
            'orders_open' => Order::query()->whereNotIn('status', ['DELIVERED'])->count(),
            'clients' => Client::query()->count(),
            'employees' => Employee::query()->where('is_active', true)->count(),
            'revenue_today' => (float) Order::query()->whereDate('created_at', today())->sum('total_amount'),
            'revenue_today_label' => Money::format(Order::query()->whereDate('created_at', today())->sum('total_amount')),
        ]);
    }

    public function units()
    {
        return response()->json(['data' => Unit::orderBy('code')->get()]);
    }

    public function storeUnit(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|max:20|unique:units,code',
            'name' => 'required|string|max:80',
            'allows_decimal' => 'nullable|boolean',
        ]);
        $unit = Unit::create($data + [
            'allows_decimal' => $request->boolean('allows_decimal'),
            'is_active' => true,
        ]);

        return response()->json(['data' => $unit, 'message' => 'Unit saved'], 201);
    }

    public function updateUnit(Request $request, Unit $unit)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('units', 'code')->ignore($unit->id)],
            'name' => 'required|string|max:80',
            'allows_decimal' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);
        $unit->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'allows_decimal' => $request->boolean('allows_decimal', (bool) $unit->allows_decimal),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : (bool) $unit->is_active,
        ]);

        return response()->json(['data' => $unit->fresh(), 'message' => 'Unit updated']);
    }

    public function destroyUnit(Unit $unit)
    {
        $used = Item::query()->where('unit_id', $unit->id)->exists()
            || Rate::query()->where('unit_id', $unit->id)->exists()
            || DB::table('order_items')->where('unit_id', $unit->id)->exists();

        if ($used) {
            $unit->update(['is_active' => false]);

            return response()->json([
                'data' => $unit->fresh(),
                'deactivated' => true,
                'message' => 'This unit is used on items, rates, or orders, so it was deactivated.',
            ]);
        }

        $unit->delete();

        return response()->json(['deactivated' => false, 'message' => 'Unit removed']);
    }

    public function items()
    {
        return response()->json([
            'data' => Item::with('unit')->orderBy('name')->get(),
            'units' => Unit::orderBy('name')->get(),
        ]);
    }

    public function storeItem(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|unique:items,code',
            'name' => 'required|string',
            'category' => 'nullable|string',
            'unit_id' => 'required|exists:units,id',
        ]);
        $item = Item::create($data + ['is_active' => true]);

        return response()->json(['data' => $item->load('unit'), 'message' => 'Item saved'], 201);
    }

    public function updateItem(Request $request, Item $item)
    {
        $data = $request->validate([
            'code' => ['required', 'string', Rule::unique('items', 'code')->ignore($item->id)],
            'name' => 'required|string',
            'category' => 'nullable|string',
            'unit_id' => 'required|exists:units,id',
            'is_active' => 'nullable|boolean',
        ]);
        $item->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'unit_id' => $data['unit_id'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : (bool) $item->is_active,
        ]);

        return response()->json(['data' => $item->fresh('unit'), 'message' => 'Item updated']);
    }

    public function destroyItem(Item $item)
    {
        $used = Rate::query()->where('item_id', $item->id)->exists()
            || DB::table('order_items')->where('item_id', $item->id)->exists();

        if ($used) {
            $item->update(['is_active' => false]);

            return response()->json([
                'data' => $item->fresh('unit'),
                'deactivated' => true,
                'message' => 'This item is used on rates or orders, so it was deactivated.',
            ]);
        }

        $item->delete();

        return response()->json(['deactivated' => false, 'message' => 'Item removed']);
    }

    public function services()
    {
        $rates = app(\App\Services\RateBook::class)->currentRates()->groupBy('service_id');
        $services = Service::orderBy('name')->get()->map(function (Service $service) use ($rates) {
            $rows = $rates->get($service->id, collect());
            $retail = $rows->where('client_type', 'retail')->min('base_price');
            $commercial = $rows->where('client_type', 'commercial')->min('base_price');
            if ($commercial === null && $service->available_commercial) {
                $commercial = $retail;
            }

            return array_merge($service->toArray(), [
                'retail_from' => $retail !== null ? (float) $retail : null,
                'commercial_from' => $commercial !== null ? (float) $commercial : null,
            ]);
        });

        return response()->json(['data' => $services]);
    }

    public function storeService(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|unique:services,code',
            'name' => 'required|string',
            'tat_hours' => 'required|integer|min:1',
            'public_blurb' => 'nullable|string|max:280',
            'available_retail' => 'nullable|boolean',
            'available_commercial' => 'nullable|boolean',
            'show_rate_retail' => 'nullable|boolean',
            'show_rate_commercial' => 'nullable|boolean',
        ]);
        $retail = $request->boolean('available_retail', true);
        $commercial = $request->boolean('available_commercial', true);
        abort_if(! $retail && ! $commercial, 422, 'Keep the service available for retail, commercial, or both.');
        $service = Service::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'public_blurb' => $data['public_blurb'] ?? null,
            'tat_hours' => $data['tat_hours'],
            'is_active' => true,
            'available_retail' => $retail,
            'available_commercial' => $commercial,
            'show_rate_retail' => $request->boolean('show_rate_retail', false),
            'show_rate_commercial' => $request->boolean('show_rate_commercial', false),
        ]);

        return response()->json(['data' => $service, 'message' => 'Service saved'], 201);
    }

    public function updateService(Request $request, Service $service)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'public_blurb' => 'nullable|string|max:280',
            'tat_hours' => 'required|integer|min:1',
            'available_retail' => 'required|boolean',
            'available_commercial' => 'required|boolean',
            'show_rate_retail' => 'required|boolean',
            'show_rate_commercial' => 'required|boolean',
            'is_active' => 'nullable|boolean',
        ]);
        abort_if(! $data['available_retail'] && ! $data['available_commercial'], 422, 'Keep the service available for retail, commercial, or both.');
        if (! $data['available_retail']) {
            $data['show_rate_retail'] = false;
        }
        if (! $data['available_commercial']) {
            $data['show_rate_commercial'] = false;
        }
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : (bool) $service->is_active;
        $service->update($data);

        return response()->json(['data' => $service->fresh(), 'message' => 'Service updated']);
    }

    public function destroyService(Service $service)
    {
        $used = Rate::query()->where('service_id', $service->id)->exists()
            || DB::table('order_items')->where('service_id', $service->id)->exists();

        if ($used) {
            $service->update(['is_active' => false]);

            return response()->json([
                'data' => $service->fresh(),
                'deactivated' => true,
                'message' => 'This service is used on rates or orders, so it was deactivated.',
            ]);
        }

        $service->delete();

        return response()->json(['deactivated' => false, 'message' => 'Service removed']);
    }

    public function discounts()
    {
        $clients = Client::query()->with('user')->orderBy('client_code')->get();

        return response()->json([
            'data' => $clients->filter(fn (Client $client) => $client->discountPercent() > 0)->map(fn (Client $client) => [
                'id' => $client->id,
                'client_code' => $client->client_code,
                'client_type' => $client->client_type,
                'name' => $client->company_name ?: $client->user?->name,
                'discount_percent' => $client->discountPercent(),
            ])->values(),
            'clients' => $clients->map(fn (Client $client) => [
                'id' => $client->id,
                'client_code' => $client->client_code,
                'client_type' => $client->client_type,
                'name' => $client->company_name ?: $client->user?->name,
                'discount_percent' => $client->discountPercent(),
            ])->values(),
        ]);
    }

    public function storeDiscount(Request $request)
    {
        $data = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'discount_percent' => 'required|numeric|min:0.01|max:30',
        ]);

        $client = Client::query()->findOrFail($data['client_id']);
        $client->discount_percent = $data['discount_percent'];
        $client->save();

        return response()->json(['data' => $client->fresh('user'), 'message' => 'Discount saved'], 201);
    }

    public function updateDiscount(Request $request, Client $client)
    {
        $data = $request->validate([
            'discount_percent' => 'required|numeric|min:0|max:30',
        ]);
        $client->discount_percent = $data['discount_percent'];
        $client->save();

        return response()->json(['data' => $client->fresh('user'), 'message' => 'Discount updated']);
    }

    public function coupons()
    {
        return response()->json([
            'data' => Coupon::query()->with('client.user')->latest()->get(),
            'clients' => Client::query()->with('user')->orderBy('client_code')->get()->map(fn (Client $client) => [
                'id' => $client->id,
                'client_code' => $client->client_code,
                'client_type' => $client->client_type,
                'name' => $client->company_name ?: $client->user?->name,
            ]),
        ]);
    }

    public function storeCoupon(Request $request)
    {
        $data = $this->validatedCoupon($request);
        $data['code'] = strtoupper($data['code']);
        $data['min_order_amount'] = $data['min_order_amount'] ?? 0;
        $data['used_count'] = 0;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['auto_apply'] = $request->boolean('auto_apply', false);
        $data['client_id'] = $data['client_id'] ?? null;
        $coupon = Coupon::query()->create($data);

        return response()->json(['data' => $coupon, 'message' => 'Coupon saved'], 201);
    }

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $data = $this->validatedCoupon($request, $coupon->id);
        $data['code'] = strtoupper($data['code']);
        $data['min_order_amount'] = $data['min_order_amount'] ?? 0;
        $data['is_active'] = $request->boolean('is_active', $coupon->is_active);
        $data['auto_apply'] = $request->boolean('auto_apply', (bool) $coupon->auto_apply);
        $data['client_id'] = $data['client_id'] ?? null;
        $coupon->update($data);

        return response()->json(['data' => $coupon->fresh(), 'message' => 'Coupon updated']);
    }

    private function validatedCoupon(Request $request, ?int $ignoreId = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => 'required|string|max:40|unique:coupons,code'.($ignoreId ? ','.$ignoreId : ''),
            'title' => 'required|string|max:120',
            'discount_type' => 'required|in:percent,amount',
            'discount_value' => 'required|numeric|min:0.01',
            'client_type' => 'required|in:all,retail,commercial',
            'client_id' => 'nullable|exists:clients,id',
            'auto_apply' => 'nullable|boolean',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'usage_limit' => 'nullable|integer|min:1',
            'is_active' => 'nullable|boolean',
        ]);
        abort_if($data['discount_type'] === 'percent' && (float) $data['discount_value'] > 100, 422, 'Percent discount cannot be more than 100.');

        return $data;
    }

    public function rates()
    {
        $book = app(\App\Services\RateBook::class);
        $today = $book->today();
        $rows = Rate::with(['item', 'service', 'unit'])->orderBy('effective_from')->orderBy('id')->get()->map(function (Rate $rate) use ($book, $today) {
            $upcoming = $book->upcomingRate((int) $rate->item_id, (int) $rate->service_id, (int) $rate->unit_id, (string) $rate->client_type, $today);

            return array_merge($rate->toArray(), [
                'effective_from' => optional($rate->effective_from)->toDateString(),
                'is_current' => optional($rate->effective_from)->toDateString() <= $today,
                'upcoming_price' => $upcoming?->base_price,
                'upcoming_from' => optional($upcoming?->effective_from)->toDateString(),
            ]);
        });

        return response()->json([
            'data' => $rows,
            'current' => $book->currentRates($today)->map(function (Rate $rate) use ($book, $today) {
                $upcoming = $book->upcomingRate((int) $rate->item_id, (int) $rate->service_id, (int) $rate->unit_id, (string) $rate->client_type, $today);

                return array_merge($rate->toArray(), [
                    'effective_from' => optional($rate->effective_from)->toDateString(),
                    'upcoming_price' => $upcoming?->base_price,
                    'upcoming_from' => optional($upcoming?->effective_from)->toDateString(),
                ]);
            }),
            'items' => Item::where('is_active', true)->get(),
            'services' => Service::where('is_active', true)->get(),
            'units' => Unit::where('is_active', true)->get(),
            'today' => $today,
        ]);
    }

    public function storeRate(Request $request)
    {
        $data = $request->validate([
            'item_id' => 'required|exists:items,id',
            'service_id' => 'required|exists:services,id',
            'client_type' => 'required|in:retail,commercial',
            'unit_id' => 'required|exists:units,id',
            'base_price' => 'required|numeric|min:0',
            'effective_from' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $effectiveFrom = $data['effective_from'] ?? app(\App\Services\RateBook::class)->today();
        $existing = Rate::query()->where([
            'item_id' => $data['item_id'],
            'service_id' => $data['service_id'],
            'client_type' => $data['client_type'],
            'unit_id' => $data['unit_id'],
            'effective_from' => $effectiveFrom,
        ])->first();

        $oldPrice = $existing?->base_price;

        $rate = Rate::query()->updateOrCreate(
            [
                'item_id' => $data['item_id'],
                'service_id' => $data['service_id'],
                'client_type' => $data['client_type'],
                'unit_id' => $data['unit_id'],
                'effective_from' => $effectiveFrom,
            ],
            ['base_price' => $data['base_price'], 'is_active' => true]
        );

        RateAuditLog::create([
            'rate_id' => $rate->id,
            'old_price' => $oldPrice,
            'new_price' => $data['base_price'],
            'changed_by_user_id' => $request->user()->id,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json(['data' => $rate->load(['item', 'service', 'unit']), 'message' => 'Rate saved']);
    }

    public function clients()
    {
        return response()->json([
            'data' => Client::with([
                'user:id,name,email,phone',
                'addresses' => fn ($query) => $query->orderByDesc('is_default')->orderBy('id'),
            ])->latest()->get(),
        ]);
    }

    public function users()
    {
        $users = User::query()
            ->with('clientProfile:id,user_id,client_code,client_type,company_name')
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => $this->userPayload($user));

        return response()->json(['data' => $users]);
    }

    public function updateUserEmail(Request $request, User $user)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $email = strtolower(trim($data['email']));
        $previous = $user->email;

        if ($previous !== $email) {
            $user->email = $email;
            $user->email_verified_at = null;
            $user->save();
            DB::table('password_reset_tokens')->where('email', $previous)->delete();
        }

        return response()->json([
            'data' => $this->userPayload($user->fresh('clientProfile')),
            'message' => 'Email updated. This user signs in with the new email.',
        ]);
    }

    public function storeUser(Request $request)
    {
        $this->normalizeUserInput($request, true);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'phone' => 'nullable|string|max:20|unique:users,phone',
            'role' => 'required|in:super_admin,floor_operator,rider,client',
            'password' => 'required|string|min:6|max:72',
            'client_type' => 'nullable|in:retail,commercial',
            'company_name' => 'nullable|string|max:120',
        ]);

        $phone = trim((string) ($data['phone'] ?? ''));

        $user = DB::transaction(function () use ($data, $phone) {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'phone' => $phone === '' ? null : $phone,
                'password' => $data['password'],
                'role' => $data['role'],
                'is_active' => true,
            ]);

            if ($user->role === 'client') {
                Client::create([
                    'user_id' => $user->id,
                    'client_type' => $data['client_type'] ?? 'retail',
                    'company_name' => trim((string) ($data['company_name'] ?? '')) ?: null,
                ]);
            }

            return $user;
        });

        return response()->json([
            'data' => $this->userPayload($user->fresh('clientProfile')),
            'message' => 'User added. They can sign in with this email and password.',
        ], 201);
    }

    public function updateUser(Request $request, User $user)
    {
        $this->normalizeUserInput($request, false);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($user->id)],
            'role' => 'required|in:super_admin,floor_operator,rider,client',
            'is_active' => 'nullable|boolean',
            'password' => 'nullable|string|min:6|max:72',
            'client_type' => 'nullable|in:retail,commercial',
            'company_name' => 'nullable|string|max:120',
        ]);

        $actor = $request->user();
        $nextActive = array_key_exists('is_active', $data) ? $request->boolean('is_active') : (bool) $user->is_active;
        $nextRole = $data['role'];

        if ((int) $actor->id === (int) $user->id && (! $nextActive || $nextRole !== $user->role)) {
            abort(422, 'You cannot deactivate your own login or change your own role.');
        }

        $losingAdmin = $user->role === 'super_admin' && ($nextRole !== 'super_admin' || ! $nextActive);
        if ($losingAdmin) {
            $otherAdmins = User::query()
                ->where('role', 'super_admin')
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->exists();
            abort_unless($otherAdmins, 422, 'Keep at least one active admin.');
        }

        $email = strtolower(trim($data['email']));
        $phone = trim((string) ($data['phone'] ?? ''));
        $previousEmail = $user->email;
        $previousPhone = $user->phone;

        DB::transaction(function () use ($user, $data, $email, $phone, $previousEmail, $previousPhone, $nextActive, $nextRole) {
            $user->name = trim($data['name']);
            $user->email = $email;
            $user->phone = $phone === '' ? null : $phone;
            $user->role = $nextRole;
            $user->is_active = $nextActive;
            if ($previousEmail !== $email) {
                $user->email_verified_at = null;
            }
            if ($previousPhone !== $user->phone) {
                $user->phone_verified_at = null;
            }
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();

            if ($previousEmail !== $email) {
                DB::table('password_reset_tokens')->where('email', $previousEmail)->delete();
            }

            if ($nextRole === 'client') {
                $profile = $user->clientProfile ?: Client::create([
                    'user_id' => $user->id,
                    'client_type' => $data['client_type'] ?? 'retail',
                ]);
                if (array_key_exists('client_type', $data) && $data['client_type']) {
                    $profile->client_type = $data['client_type'];
                }
                if (array_key_exists('company_name', $data)) {
                    $profile->company_name = trim((string) ($data['company_name'] ?? '')) ?: null;
                }
                $profile->save();
            }
        });

        return response()->json([
            'data' => $this->userPayload($user->fresh('clientProfile')),
            'message' => 'User updated.',
        ]);
    }

    private function normalizeUserInput(Request $request, bool $creating): void
    {
        $phone = trim((string) $request->input('phone', ''));
        $password = (string) $request->input('password', '');

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'phone' => $phone === '' ? null : $phone,
            'password' => $creating ? $password : ($password === '' ? null : $password),
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'is_active' => (bool) $user->is_active,
            'client_id' => $user->clientProfile?->id,
            'client_code' => $user->clientProfile?->client_code,
            'client_type' => $user->clientProfile?->client_type,
            'company_name' => $user->clientProfile?->company_name,
        ];
    }

    public function clientHistory(Request $request, Client $client)
    {
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;
        $client->load([
            'user:id,name,email,phone',
            'addresses' => fn ($query) => $query->orderByDesc('is_default')->orderBy('id'),
        ]);

        $start = $from ? \Carbon\Carbon::parse($from, 'Asia/Kolkata')->startOfDay()->utc() : null;
        $end = $to ? \Carbon\Carbon::parse($to, 'Asia/Kolkata')->endOfDay()->utc() : null;
        $orders = Order::query()
            ->where('client_id', $client->id)
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end))
            ->latest()
            ->limit(100)
            ->get(['id', 'order_number', 'status', 'total_amount', 'payment_status', 'created_at'])
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total_amount' => round((float) $order->total_amount, 2),
                'created_at' => optional($order->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])
            ->values();

        return response()->json([
            'client' => [
                'id' => $client->id,
                'client_code' => $client->client_code,
                'client_type' => $client->client_type,
                'company_name' => $client->company_name,
                'gstin' => $client->gstin,
                'discount_percent' => $client->discountPercent(),
                'name' => $client->user?->name,
                'email' => $client->user?->email,
                'phone' => $client->user?->phone,
                'addresses' => $client->addresses,
            ],
            'orders' => $orders,
            'ledger' => app(\App\Services\ClientLedgerReport::class)->build($client, $from, $to, false),
        ]);
    }

    public function storeClient(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string',
            'client_type' => 'required|in:retail,commercial',
            'company_name' => 'nullable|string',
            'gstin' => 'nullable|string',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => 'password',
            'role' => 'client',
            'is_active' => true,
        ]);

        $client = Client::create([
            'user_id' => $user->id,
            'client_type' => $data['client_type'],
            'company_name' => $data['company_name'] ?? null,
            'gstin' => $data['gstin'] ?? null,
        ]);

        return response()->json([
            'data' => $client->load('user'),
            'message' => 'Client created (default password: password)',
        ], 201);
    }

    public function updateClient(Request $request, Client $client)
    {
        $client->load('user');
        abort_unless($client->user, 422, 'This client has no login.');

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($client->user_id)],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($client->user_id)],
            'client_type' => 'required|in:retail,commercial',
            'company_name' => 'nullable|string|max:120',
            'gstin' => 'nullable|string|max:20',
        ]);

        $email = strtolower(trim($data['email']));
        $phone = trim((string) ($data['phone'] ?? ''));
        $phone = $phone === '' ? null : $phone;

        DB::transaction(function () use ($client, $data, $email, $phone) {
            $user = $client->user;
            $previousEmail = $user->email;
            $previousPhone = $user->phone;

            $user->name = trim($data['name']);
            $user->email = $email;
            $user->phone = $phone;
            if ($previousEmail !== $email) {
                $user->email_verified_at = null;
            }
            if ($previousPhone !== $phone) {
                $user->phone_verified_at = null;
            }
            $user->save();

            if ($previousEmail !== $email) {
                DB::table('password_reset_tokens')->where('email', $previousEmail)->delete();
            }

            $client->client_type = $data['client_type'];
            $client->company_name = trim((string) ($data['company_name'] ?? '')) ?: null;
            $client->gstin = strtoupper(trim((string) ($data['gstin'] ?? ''))) ?: null;
            $client->save();
        });

        return response()->json([
            'data' => $client->fresh(['user:id,name,email,phone', 'addresses']),
            'message' => 'Client details updated.',
        ]);
    }

    public function updateClientAddress(Request $request, Client $client, ClientAddress $address)
    {
        abort_unless((int) $address->client_id === (int) $client->id, 404);

        $data = $request->validate([
            'label' => 'nullable|string|max:60',
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_default' => 'nullable|boolean',
        ]);
        $moved = trim((string) $address->address_line) !== trim($data['address_line'])
            || trim((string) $address->city) !== trim((string) ($data['city'] ?? ''))
            || trim((string) $address->pin_code) !== trim((string) ($data['pin_code'] ?? ''));

        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;
        if (($latitude === null || $longitude === null) && ($moved || $address->latitude === null || $address->longitude === null)) {
            $point = app(\App\Services\ApproximateLocation::class)->lookup(
                $data['address_line'],
                $data['city'] ?? null,
                $data['pin_code'] ?? null,
            );
            $latitude = $point['latitude'] ?? null;
            $longitude = $point['longitude'] ?? null;
        } elseif ($latitude === null || $longitude === null) {
            $latitude = $address->latitude;
            $longitude = $address->longitude;
        }

        DB::transaction(function () use ($client, $address, $data, $latitude, $longitude) {
            $makeDefault = ! empty($data['is_default']);
            if ($makeDefault) {
                $client->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            }

            $address->fill([
                'label' => trim((string) ($data['label'] ?? '')) ?: null,
                'address_line' => trim($data['address_line']),
                'city' => trim((string) ($data['city'] ?? '')) ?: null,
                'pin_code' => trim((string) ($data['pin_code'] ?? '')) ?: null,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'is_default' => $makeDefault ? true : $address->is_default,
            ]);
            $address->save();
        });

        return response()->json([
            'data' => $address->fresh(),
            'message' => 'Address updated.',
        ]);
    }

    public function orders()
    {
        return response()->json([
            'data' => Order::with(['client.user', 'client.addresses', 'address', 'rider', 'tags', 'items.service'])->withCount('tags')->latest()->get(),
            'riders' => User::where('role', 'rider')->where('is_active', true)->get(['id', 'name', 'email', 'phone']),
            'clients' => Client::with([
                'user:id,name,phone',
                'addresses' => fn ($query) => $query->orderByDesc('is_default')->orderBy('id'),
            ])->orderBy('client_code')->get(['id', 'user_id', 'client_code', 'client_type', 'company_name']),
            'statuses' => Order::STATUSES,
        ]);
    }

    public function locatePhonePickup(Request $request)
    {
        $data = $request->validate([
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
        ]);

        $point = app(\App\Services\ApproximateLocation::class)->lookup(
            $data['address_line'],
            $data['city'] ?? null,
            $data['pin_code'] ?? null,
        );

        return response()->json(['data' => $point]);
    }

    public function storePhonePickup(Request $request)
    {
        $data = $request->validate([
            'client_id' => 'nullable|exists:clients,id',
            'address_id' => 'nullable|exists:client_addresses,id',
            'name' => 'required_without:client_id|nullable|string|max:120',
            'phone' => 'required|string|max:20',
            'client_type' => 'nullable|in:retail,commercial',
            'company_name' => 'nullable|string|max:120',
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'approx_quantity' => 'nullable|string|max:120',
            'identification_tag' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
            'rider_id' => 'nullable|exists:users,id',
        ]);

        $approx = null;
        if (! isset($data['latitude'], $data['longitude'])) {
            $approx = app(\App\Services\ApproximateLocation::class)->lookup(
                $data['address_line'],
                $data['city'] ?? null,
                $data['pin_code'] ?? null,
            );
        }

        $order = DB::transaction(function () use ($data, $request, $approx) {
            $client = null;
            if (! empty($data['client_id'])) {
                $client = Client::with('user')->findOrFail($data['client_id']);
            } else {
                $user = User::query()->where('role', 'client')->where('phone', $data['phone'])->first();
                $client = $user?->clientProfile;
            }

            if (! $client) {
                $digits = preg_replace('/\D+/', '', $data['phone']) ?: 'client';
                $user = User::create([
                    'name' => $data['name'] ?: 'Phone client',
                    'email' => 'phone.'.$digits.'.'.now()->format('ymdHis').'@swachha.local',
                    'phone' => $data['phone'],
                    'password' => 'password',
                    'role' => 'client',
                    'is_active' => true,
                ]);
                $client = Client::create([
                    'user_id' => $user->id,
                    'client_type' => $data['client_type'] ?? 'retail',
                    'company_name' => $data['company_name'] ?? null,
                ]);
            }

            $address = $this->phonePickupAddress($client, $data, $approx);

            $riderId = $data['rider_id'] ?? null;
            if ($riderId) {
                abort_unless(User::query()->where('id', $riderId)->where('role', 'rider')->exists(), 422, 'Choose a rider.');
            }

            $order = Order::create([
                'order_number' => 'ORD-'.now()->format('ymd').'-'.strtoupper(\Illuminate\Support\Str::random(4)),
                'client_id' => $client->id,
                'rider_id' => $riderId,
                'address_id' => $address->id,
                'status' => $riderId ? 'RIDER_ASSIGNED' : 'ORDER_PLACED',
                'booking_mode' => 'direct',
                'approx_quantity' => $data['approx_quantity'] ?? null,
                'identification_tag' => $data['identification_tag'] ?? null,
                'care_instructions' => trim('Phone pickup. '.($data['notes'] ?? '')),
                'subtotal' => 0,
                'tax_amount' => 0,
                'gst_rate' => \App\Services\GstRate::current(),
                'gst_inclusive' => \App\Services\GstRate::currentInclusive(),
                'total_amount' => 0,
                'payment_status' => 'pending',
                'payment_mode' => 'COD',
            ]);

            PlantQueueLog::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $order->status,
                'changed_by' => $request->user()->id,
                'notes' => 'Phone pickup recorded for '.$data['phone'],
            ]);

            return $order->load(['client.user', 'address', 'rider']);
        });

        return response()->json([
            'data' => $order,
            'message' => 'Phone pickup recorded. The order is ready for pickup.',
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{latitude: float, longitude: float}|null  $approx
     */
    private function phonePickupAddress(Client $client, array $data, ?array $approx): ClientAddress
    {
        $address = null;
        if (! empty($data['address_id'])) {
            $address = ClientAddress::query()
                ->where('client_id', $client->id)
                ->where('id', $data['address_id'])
                ->first();
            abort_unless($address, 422, 'Choose an address for this client.');
            $sameAddress = trim((string) $address->address_line) === trim((string) $data['address_line'])
                && trim((string) $address->city) === trim((string) ($data['city'] ?? ''))
                && trim((string) $address->pin_code) === trim((string) ($data['pin_code'] ?? ''));
            if (! $sameAddress) {
                $address = null;
            }
        }

        if (! $address) {
            $address = $client->addresses()
                ->where('address_line', trim((string) $data['address_line']))
                ->get()
                ->first(function (ClientAddress $row) use ($data) {
                    return trim((string) $row->city) === trim((string) ($data['city'] ?? ''))
                        && trim((string) $row->pin_code) === trim((string) ($data['pin_code'] ?? ''));
                });
        }

        $latitude = $data['latitude'] ?? $approx['latitude'] ?? null;
        $longitude = $data['longitude'] ?? $approx['longitude'] ?? null;

        if (! $address) {
            return ClientAddress::create([
                'client_id' => $client->id,
                'label' => 'Phone pickup',
                'address_line' => $data['address_line'],
                'city' => $data['city'] ?? null,
                'pin_code' => $data['pin_code'] ?? null,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'is_default' => ! $client->addresses()->exists(),
            ]);
        }

        if (($address->latitude === null || $address->longitude === null) && $latitude !== null && $longitude !== null) {
            $address->latitude = $latitude;
            $address->longitude = $longitude;
            $address->save();
        }

        return $address;
    }

    public function riderShifts(Request $request)
    {
        $data = $request->validate([
            'date' => 'nullable|date',
        ]);
        $day = $data['date'] ?? now('Asia/Kolkata')->toDateString();
        $start = \Carbon\Carbon::parse($day, 'Asia/Kolkata')->startOfDay()->timezone('UTC');
        $end = \Carbon\Carbon::parse($day, 'Asia/Kolkata')->endOfDay()->timezone('UTC');

        $shifts = RiderShift::query()
            ->with('rider:id,name,phone')
            ->whereBetween('started_at', [$start, $end])
            ->latest('started_at')
            ->get()
            ->map(fn (RiderShift $shift) => [
                'id' => $shift->id,
                'rider_id' => $shift->rider_id,
                'rider_name' => $shift->rider?->name,
                'phone' => $shift->rider?->phone,
                'started_at' => $shift->started_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'ended_at' => $shift->ended_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'open' => $shift->ended_at === null,
                'start_lat' => $shift->start_lat,
                'start_lng' => $shift->start_lng,
                'end_lat' => $shift->end_lat,
                'end_lng' => $shift->end_lng,
            ]);

        return response()->json(['data' => $shifts, 'date' => $day]);
    }

    public function confirmPieces(Request $request, Order $order)
    {
        $data = $request->validate([
            'piece_count' => 'required|integer|min:1|max:200',
        ]);

        $order = app(\App\Services\OrderTagService::class)->confirmPieces(
            $order,
            (int) $data['piece_count'],
            $request->user(),
            'admin',
        );

        return response()->json([
            'data' => $order->fresh(['client.user', 'tags', 'items.service']),
            'message' => 'Piece count confirmed. Stickers are ready.',
        ]);
    }

    public function updateOrder(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => 'nullable|string',
            'rider_id' => 'nullable|exists:users,id',
        ]);

        $from = $order->status;
        if (array_key_exists('rider_id', $data)) {
            $order->rider_id = $data['rider_id'] ?: null;
        }

        $target = ! empty($data['status']) ? $data['status'] : $from;
        if ($order->rider_id && $from === 'ORDER_PLACED' && in_array($target, ['ORDER_PLACED', 'RIDER_ASSIGNED'], true)) {
            $target = 'RIDER_ASSIGNED';
        }
        if ($target !== $from) {
            abort_unless(in_array($target, Order::STATUSES, true), 422, 'Invalid status');
            app(\App\Services\PlantFlow::class)->assertMove($order, $target);
            $order->status = $target;
        }
        $order->save();

        if ($from !== $order->status) {
            PlantQueueLog::create([
                'order_id' => $order->id,
                'from_status' => $from,
                'to_status' => $order->status,
                'changed_by' => $request->user()->id,
            ]);
        }

        // Push to assigned rider (FCM when configured; logged in local otherwise)
        if ($order->rider_id) {
            $rider = User::query()->find($order->rider_id);
            if ($rider) {
                $title = $order->status === 'RIDER_ASSIGNED'
                    ? 'New run assigned'
                    : 'Order updated';
                $body = "Order {$order->order_number} is now {$order->status}";
                app(\App\Services\FcmNotifier::class)->notifyUser($rider, $title, $body, [
                    'order_id' => (string) $order->id,
                    'order_number' => (string) $order->order_number,
                    'status' => (string) $order->status,
                    'path' => '/rider/',
                ]);
            }
        }

        return response()->json([
            'data' => $order->fresh(['client.user', 'rider', 'tags']),
            'message' => 'Order updated',
        ]);
    }

    public function plant()
    {
        $columns = [
            [
                'key' => 'pending',
                'label' => 'Pending order',
                'hint' => 'Open for nearby riders, or receive a walk-in',
                'statuses' => ['ORDER_PLACED'],
            ],
            [
                'key' => 'pickup',
                'label' => 'Pickup',
                'hint' => 'Rider assigned or on the way',
                'statuses' => ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP'],
            ],
            [
                'key' => 'collected',
                'label' => 'Order collected',
                'hint' => 'Rider hands these back. Measure if the bunch was not counted',
                'statuses' => ['PICKED_UP'],
            ],
            [
                'key' => 'received',
                'label' => 'Order received',
                'hint' => 'Measure, then print stickers',
                'statuses' => ['RECEIVED_AT_FACILITY'],
            ],
            [
                'key' => 'laundry',
                'label' => 'Laundry',
                'hint' => 'Batch pieces and run the requested work',
                'statuses' => ['IN_PROCESSING'],
            ],
            [
                'key' => 'finish',
                'label' => 'Work finish',
                'hint' => 'Requested work is done and packed',
                'statuses' => ['PACKED_AND_INVOICED'],
            ],
            [
                'key' => 'dispatch',
                'label' => 'Dispatch',
                'hint' => 'Rider confirms pieces at the laundry, then delivers',
                'statuses' => ['OUT_FOR_DELIVERY'],
            ],
        ];

        $orders = Order::with(['client.user', 'rider', 'tags.batch', 'items.item', 'items.service'])
            ->withCount('tags')
            ->whereNotIn('status', ['DELIVERED'])
            ->latest()
            ->get()
            ->map(function (Order $order) {
                $ops = $order->items->map(fn ($item) => $item->service?->name)->filter()->unique()->values();
                $unprinted = $order->tags->whereNull('printed_at')->count();
                $batched = $order->tags->whereNotNull('plant_batch_id')->count();
                $ready = (bool) $order->confirmed_piece_count && $order->tags_count > 0 && $unprinted === 0;
                $action = app(\App\Services\PlantFlow::class)->action($order, $ready);

                $itemLines = $order->items->map(function ($item) {
                    $name = $item->item?->name ?: 'Garment';

                    return trim($name.' × '.(0 + $item->quantity));
                })->filter()->values();
                $collectedLines = collect($order->collection_items ?: [])->map(function ($line) {
                    $name = is_array($line) ? ($line['name'] ?? 'Item') : 'Item';
                    $qty = is_array($line) ? ($line['quantity'] ?? '') : '';

                    return trim($name.($qty !== '' ? ' × '.$qty : ''));
                })->filter()->values();

                $order->setAttribute('operations', $ops);
                $order->setAttribute('item_lines', $itemLines->isNotEmpty() ? $itemLines : $collectedLines);
                $order->setAttribute('pieces_label', $order->confirmed_piece_count
                    ? $order->confirmed_piece_count.' confirmed'
                    : ($order->collection_mode === 'bunch'
                        ? 'Bunch collected · measure at shop'
                        : ($order->approx_quantity ?: 'Pieces pending')));
                $order->setAttribute('unprinted_tags', $unprinted);
                $order->setAttribute('batched_tags', $batched);
                $order->setAttribute('ready_for_laundry', $ready);
                $order->setAttribute('rider_name', $order->rider?->name);
                $order->setAttribute('laundry_collected_at', optional($order->laundry_collected_at)?->toIso8601String());
                $order->setAttribute('laundry_handed_pieces', $order->laundry_handed_pieces);
                $order->setAttribute('batch_codes', $order->tags->pluck('batch.batch_code')->filter()->unique()->values());
                $order->setAttribute('next_status', $action['next_status']);
                $order->setAttribute('next_label', $action['next_label']);
                $order->setAttribute('blocked_reason', $action['blocked_reason']);

                return $order;
            });

        $queues = [];
        foreach ($columns as $column) {
            $queues[$column['key']] = $orders->whereIn('status', $column['statuses'])->values();
        }

        $batches = PlantBatch::query()->with(['tags.order.client.user'])->latest()->get()->map(function (PlantBatch $batch) {
            return [
                'id' => $batch->id,
                'batch_code' => $batch->batch_code,
                'operation' => $batch->operation,
                'status' => $batch->status,
                'piece_count' => $batch->tags->count(),
                'orders' => $batch->tags->pluck('order.order_number')->unique()->values(),
                'clients' => $batch->tags->map(fn ($tag) => $tag->order?->client?->client_code)->unique()->values(),
            ];
        });

        $stages = collect($columns)->map(fn ($column) => [
            'key' => $column['key'],
            'label' => $column['label'],
            'count' => $queues[$column['key']]->count(),
        ])->values();

        return response()->json([
            'columns' => $columns,
            'queues' => $queues,
            'stages' => $stages,
            'batches' => $batches,
            'counts' => [
                'pending_orders' => $queues['pending']->count(),
                'pickup_orders' => $queues['pickup']->count(),
                'collected_orders' => $queues['collected']->count(),
                'received_orders' => $queues['received']->count(),
                'laundry_orders' => $queues['laundry']->count(),
                'laundry_pieces' => OrderTag::query()->whereIn('floor_status', ['checked', 'batched', 'processing'])->count(),
                'finish_orders' => $queues['finish']->count(),
                'dispatch_orders' => $queues['dispatch']->count(),
                'open_batches' => $batches->where('status', '!=', 'done')->count(),
            ],
            'operations' => \App\Services\PlantFlow::OPERATIONS,
            'statuses' => Order::STATUSES,
        ]);
    }

    public function sticker(Order $order)
    {
        abort_unless($order->confirmed_piece_count, 422, 'Confirm the piece count before printing stickers.');
        $order = app(\App\Services\OrderTagService::class)->ensureTags($order);

        return response()->json([
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'booking_mode' => $order->booking_mode,
                'approx_quantity' => $order->approx_quantity,
                'care_instructions' => $order->care_instructions,
            ],
            'client' => [
                'id' => $order->client?->id,
                'client_code' => $order->client?->client_code,
                'client_type' => $order->client?->client_type,
                'company_name' => $order->client?->company_name,
                'name' => $order->client?->user?->name,
                'phone' => $order->client?->user?->phone,
            ],
            'tags' => $order->tags,
            'tag_count' => $order->tags->count(),
        ]);
    }

    public function markStickerPrinted(Order $order)
    {
        app(\App\Services\OrderTagService::class)->markPrinted($order);

        return response()->json(['message' => 'Stickers marked printed']);
    }

    public function stickers()
    {
        $orders = Order::with(['client.user', 'tags'])
            ->whereHas('tags')
            ->latest()
            ->get()
            ->map(function (Order $order) {
                $printed = $order->tags->whereNotNull('printed_at')->count();
                $latestPrint = $order->tags->pluck('printed_at')->filter()->sort()->last();
                $created = $order->tags->min('created_at') ?: $order->created_at;

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'client_code' => $order->client?->client_code,
                    'client_name' => $order->client?->company_name ?: $order->client?->user?->name,
                    'client_type' => $order->client?->client_type,
                    'confirmed_piece_count' => $order->confirmed_piece_count,
                    'tag_count' => $order->tags->count(),
                    'printed_count' => $printed,
                    'unprinted_count' => $order->tags->count() - $printed,
                    'tag_codes' => $order->tags->pluck('tag_code')->values(),
                    'created_at' => $created ? \Illuminate\Support\Carbon::parse($created)->toIso8601String() : null,
                    'printed_at' => $latestPrint ? \Illuminate\Support\Carbon::parse($latestPrint)->toIso8601String() : null,
                    'updated_at' => optional($order->updated_at)?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['data' => $orders]);
    }

    public function bulkStickers()
    {
        $orders = Order::with(['client.user', 'tags'])
            ->whereNotNull('confirmed_piece_count')
            ->whereHas('tags')
            ->whereNotIn('status', ['DELIVERED'])
            ->latest()
            ->get()
            ->map(function (Order $order) {
                return [
                    'order' => [
                        'id' => $order->id,
                        'order_number' => $order->order_number,
                        'status' => $order->status,
                    ],
                    'client' => [
                        'client_code' => $order->client?->client_code,
                        'client_type' => $order->client?->client_type,
                        'company_name' => $order->client?->company_name,
                        'name' => $order->client?->user?->name,
                        'phone' => $order->client?->user?->phone,
                    ],
                    'tags' => $order->tags,
                    'tag_count' => $order->tags->count(),
                    'unprinted' => $order->tags->whereNull('printed_at')->count(),
                ];
            })
            ->filter(fn ($row) => $row['unprinted'] > 0)
            ->values();

        return response()->json([
            'orders' => $orders,
            'tag_count' => $orders->sum('tag_count'),
        ]);
    }

    public function markBulkStickersPrinted()
    {
        $ids = Order::query()
            ->whereNotNull('confirmed_piece_count')
            ->whereHas('tags', fn ($q) => $q->whereNull('printed_at'))
            ->pluck('id')
            ->all();

        app(\App\Services\OrderTagService::class)->markPrintedMany($ids);

        return response()->json(['message' => 'Bulk stickers marked printed', 'orders' => count($ids)]);
    }

    public function storeBatch(Request $request)
    {
        $data = $request->validate([
            'operation' => 'required|in:WASH,DRY_CLEAN,IRON,PACK,MIXED',
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $batch = DB::transaction(function () use ($data) {
            $batch = PlantBatch::query()->create([
                'batch_code' => 'BAT-'.now()->format('ymd').'-'.strtoupper(substr(uniqid(), -4)),
                'operation' => strtoupper($data['operation']),
                'status' => 'open',
                'notes' => $data['notes'] ?? null,
            ]);

            $orders = Order::query()->withCount('tags')->whereIn('id', $data['order_ids'])->get();
            foreach ($orders as $order) {
                abort_unless($order->status === 'IN_PROCESSING', 422, 'Send the order to laundry before batching.');
                abort_unless($order->confirmed_piece_count, 422, 'Confirm the piece count before batching.');
                $unprinted = OrderTag::query()->where('order_id', $order->id)->whereNull('printed_at')->count();
                abort_if($order->tags_count < 1 || $unprinted > 0, 422, 'Print stickers before putting pieces in a batch.');
            }

            $tags = OrderTag::query()
                ->whereIn('order_id', $data['order_ids'])
                ->whereNull('plant_batch_id')
                ->get();

            abort_if($tags->isEmpty(), 422, 'No free pieces available for this batch.');

            OrderTag::query()->whereIn('id', $tags->pluck('id'))->update([
                'plant_batch_id' => $batch->id,
                'floor_status' => 'batched',
            ]);

            Order::query()->whereIn('id', $data['order_ids'])->where('status', 'IN_PROCESSING')->update([
                'status' => 'IN_PROCESSING',
            ]);

            return $batch->load('tags');
        });

        return response()->json(['data' => $batch, 'message' => 'Batch created'], 201);
    }

    public function moveBatch(Request $request, PlantBatch $batch)
    {
        $data = $request->validate([
            'status' => 'required|in:open,processing,done',
        ]);

        $allowed = [
            'open' => 'processing',
            'processing' => 'done',
        ];
        abort_unless(($allowed[$batch->status] ?? null) === $data['status'], 422, 'Move the batch to the next laundry step only.');

        $batch->status = $data['status'];
        $batch->save();

        $floor = $data['status'] === 'done' ? 'packed' : 'processing';
        OrderTag::query()->where('plant_batch_id', $batch->id)->update(['floor_status' => $floor]);

        if ($data['status'] === 'done') {
            $orderIds = OrderTag::query()->where('plant_batch_id', $batch->id)->pluck('order_id')->unique();
            foreach ($orderIds as $orderId) {
                $open = OrderTag::query()
                    ->where('order_id', $orderId)
                    ->where(function ($q) {
                        $q->whereNull('plant_batch_id')
                            ->orWhereHas('batch', fn ($b) => $b->where('status', '!=', 'done'));
                    })
                    ->exists();
                if (! $open) {
                    $order = Order::query()->find($orderId);
                    if ($order && $order->status === 'IN_PROCESSING') {
                        $order->status = 'PACKED_AND_INVOICED';
                        $order->save();
                        $this->invoicePackedOrder($order);
                        PlantQueueLog::create([
                            'order_id' => $order->id,
                            'queue' => 'finish',
                            'from_status' => 'IN_PROCESSING',
                            'to_status' => 'PACKED_AND_INVOICED',
                            'changed_by' => $request->user()->id,
                            'notes' => 'Batch '.$batch->batch_code.' done',
                        ]);
                    }
                }
            }
        }

        return response()->json(['data' => $batch->fresh('tags'), 'message' => 'Batch updated']);
    }

    public function movePlant(Request $request, Order $order)
    {
        $data = $request->validate([
            'to_status' => 'required|string',
            'queue' => 'nullable|string',
            'weight_photo_url' => 'nullable|url|max:2048',
        ]);

        $from = $order->status;
        app(\App\Services\PlantFlow::class)->assertMove($order, $data['to_status']);
        $order->status = $data['to_status'];
        if (!empty($data['weight_photo_url'])) {
            $order->weight_photo_url = $data['weight_photo_url'];
        }
        $order->save();

        if ($order->status === 'PACKED_AND_INVOICED') {
            $this->invoicePackedOrder($order);
        }

        PlantQueueLog::create([
            'order_id' => $order->id,
            'queue' => $data['queue'] ?? null,
            'from_status' => $from,
            'to_status' => $order->status,
            'changed_by' => $request->user()->id,
        ]);

        $fresh = $order->fresh(['client.user', 'tags']);
        if ($fresh->confirmed_piece_count) {
            app(\App\Services\OrderTagService::class)->ensureTags($fresh);
        }

        return response()->json(['data' => $fresh->fresh(['client.user', 'tags']), 'message' => 'Queue updated']);
    }

    private function invoicePackedOrder(Order $order): void
    {
        app(\App\Services\InvoiceDocument::class)->issue($order);
    }

    public function employees()
    {
        return response()->json(['data' => Employee::orderBy('name')->get()]);
    }

    public function storeEmployee(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'basic_labour_rate' => 'required|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'join_date' => 'nullable|date',
        ]);
        $data['overtime_rate'] = $data['overtime_rate'] ?? 0;
        $employee = Employee::create($data + ['is_active' => true]);

        return response()->json(['data' => $employee, 'message' => 'Employee saved'], 201);
    }

    public function updateEmployee(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'basic_labour_rate' => 'required|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'join_date' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ]);
        $data['overtime_rate'] = $data['overtime_rate'] ?? 0;
        $employee->update($data);

        return response()->json(['data' => $employee->fresh(), 'message' => 'Employee updated']);
    }

    public function destroyEmployee(Employee $employee)
    {
        $used = $employee->attendance()->exists()
            || $employee->advances()->exists()
            || $employee->payments()->exists()
            || $employee->wagePayments()->exists();

        if ($used) {
            $employee->update(['is_active' => false]);

            return response()->json([
                'data' => $employee->fresh(),
                'deactivated' => true,
                'message' => 'This employee has attendance or wage records, so the record was deactivated.',
            ]);
        }

        $employee->delete();

        return response()->json(['deactivated' => false, 'message' => 'Employee removed']);
    }

    public function labourSheet(Request $request)
    {
        $date = $request->get('date', now()->toDateString());
        $employees = Employee::where('is_active', true)->orderBy('name')->get();
        $attendance = EmployeeDailyAttendance::whereDate('work_date', $date)->get()->keyBy('employee_id');
        $advances = EmployeeAdvance::whereDate('work_date', $date)->get()->groupBy('employee_id');
        $payments = EmployeeDailyPayment::whereDate('work_date', $date)->get()->keyBy('employee_id');

        return response()->json(compact('date', 'employees', 'attendance', 'advances', 'payments'));
    }

    public function saveAttendance(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.status' => 'required|in:present,half_day,absent',
            'rows.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'rows.*.extra_wage' => 'nullable|numeric|min:0',
            'rows.*.extra_note' => 'nullable|string|max:160',
        ]);

        foreach ($data['rows'] as $row) {
            $employee = Employee::find($row['employee_id']);
            $factor = match ($row['status']) {
                'present' => 1.0,
                'half_day' => 0.5,
                default => 0.0,
            };
            $overtimeHours = (float) ($row['overtime_hours'] ?? 0);
            EmployeeDailyAttendance::updateOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $data['work_date']],
                [
                    'status' => $row['status'],
                    'day_factor' => $factor,
                    'day_payable' => round($employee->basic_labour_rate * $factor, 2),
                    'overtime_hours' => $overtimeHours,
                    'overtime_amount' => round($overtimeHours * (float) ($employee->overtime_rate ?? 0), 2),
                    'extra_wage' => round((float) ($row['extra_wage'] ?? 0), 2),
                    'extra_note' => $row['extra_note'] ?? null,
                ]
            );
        }

        return response()->json(['message' => 'Attendance saved']);
    }

    public function saveAdvance(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'work_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'note' => 'nullable|string',
        ]);

        $row = EmployeeAdvance::create($data + ['created_by' => $request->user()->id]);

        return response()->json(['data' => $row, 'message' => 'Advance recorded'], 201);
    }

    public function nominatePay(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.paid_amount' => 'required|numeric|min:0',
            'rows.*.payment_mode' => 'nullable|string',
            'rows.*.reference' => 'nullable|string',
            'rows.*.remarks' => 'nullable|string',
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach ($data['rows'] as $row) {
                $att = EmployeeDailyAttendance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->first();
                $dayPayable = $att?->day_payable ?? 0;
                $totalAdvance = EmployeeAdvance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->sum('amount');
                $net = max(0, $dayPayable - $totalAdvance);

                EmployeeDailyPayment::updateOrCreate(
                    ['employee_id' => $row['employee_id'], 'work_date' => $data['work_date']],
                    [
                        'day_payable' => $dayPayable,
                        'total_advance' => $totalAdvance,
                        'net_payable' => $net,
                        'paid_amount' => $row['paid_amount'],
                        'payment_mode' => $row['payment_mode'] ?? 'Cash',
                        'reference' => $row['reference'] ?? null,
                        'paid_at' => now(),
                        'nominated_by' => $request->user()->id,
                        'remarks' => $row['remarks'] ?? null,
                    ]
                );
            }
        });

        return response()->json(['message' => 'Day pay nomination saved']);
    }

    public function employeeKhata(Request $request, Employee $employee)
    {
        return response()->json(app(EmployeeBooks::class)->khata(
            $employee,
            $request->get('from'),
            $request->get('to'),
        ));
    }

    public function employeePaidHistoryPdf(Request $request, Employee $employee)
    {
        $khata = app(EmployeeBooks::class)->khata(
            $employee,
            $request->get('from'),
            $request->get('to'),
        );
        $lines = collect($khata['lines'])
            ->filter(fn (array $line) => ($line['kind'] ?? '') === 'paid' || (float) $line['paid'] > 0)
            ->values();
        $site = WebsiteContent::all();

        return Pdf::loadView('pdf.paid-history', [
            'khata' => $khata,
            'lines' => $lines,
            'company' => SystemSetting::getValue('company_legal_name', '') ?: 'SWACHHA Laundry',
            'address' => $site['site_address'] ?? '',
            'phone' => $site['site_phone'] ?? '',
            'printed_on' => now()->timezone('Asia/Kolkata')->format('d-m-Y'),
        ])->setPaper('a4')->download('paid-history-'.str($employee->name)->slug().'.pdf');
    }

    public function payWage(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'paid_on' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_mode' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:160',
        ]);

        $row = EmployeeWagePayment::create([
            'employee_id' => $employee->id,
            'paid_on' => $data['paid_on'],
            'amount' => $data['amount'],
            'payment_mode' => $data['payment_mode'] ?? 'Cash',
            'note' => $data['note'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'data' => $row,
            'khata' => app(EmployeeBooks::class)->khata($employee, null, null),
            'message' => 'Wage payment recorded',
        ], 201);
    }

    public function books(Request $request)
    {
        return response()->json(app(EmployeeBooks::class)->books($request->get('from'), $request->get('to')));
    }

    public function profitLoss(Request $request)
    {
        return response()->json(app(EmployeeBooks::class)->profitLoss($request->get('from'), $request->get('to')));
    }

    public function storeVoucher(Request $request)
    {
        $data = $request->validate([
            'voucher_date' => 'required|date',
            'kind' => 'required|in:receipt,payment,contra,write_off',
            'amount' => 'required|numeric|min:0.01',
            'payment_mode' => 'nullable|string|max:40',
            'account' => 'nullable|in:cash,bank,razorpay',
            'from_account' => 'nullable|in:cash,bank,razorpay',
            'to_account' => 'nullable|in:cash,bank,razorpay',
            'expense_head' => 'nullable|in:electricity,travel,other',
            'client_id' => 'nullable|exists:clients,id',
            'note' => 'nullable|string|max:160',
        ]);

        $books = app(EmployeeBooks::class);

        if ($data['kind'] === 'contra') {
            abort_if(empty($data['from_account']) || empty($data['to_account']) || $data['from_account'] === $data['to_account'], 422, 'Choose two different ledgers for a contra entry.');
        }

        if ($data['kind'] === 'payment') {
            abort_if(empty($data['expense_head']), 422, 'Choose electricity, travel, or other expenses.');
        }

        if ($data['kind'] === 'write_off') {
            abort_if(empty($data['client_id']), 422, 'Choose the client whose unpaid amount is being settled.');
            $outstanding = $books->clientOutstanding((int) $data['client_id']);
            abort_if($outstanding <= 0, 422, 'This client has no unpaid amount to write off.');
            abort_if((float) $data['amount'] - $outstanding > 0.009, 422, 'Write-off cannot be more than the unpaid amount.');
        }

        $prefix = match ($data['kind']) {
            'receipt' => 'RC',
            'payment' => 'PY',
            'write_off' => 'WO',
            default => 'CT',
        };
        $account = $data['account'] ?? 'cash';
        $expenseHead = $data['kind'] === 'payment' ? $data['expense_head'] : null;
        $category = match ($data['kind']) {
            'receipt' => 'other_receipt',
            'payment' => $expenseHead.'_expense',
            'write_off' => 'write_off',
            default => 'contra',
        };

        $row = null;
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $row = DB::transaction(function () use ($request, $data, $books, $prefix, $account, $expenseHead, $category) {
                    if ($data['kind'] === 'write_off') {
                        $outstanding = $books->clientOutstanding((int) $data['client_id']);
                        abort_if($outstanding <= 0, 422, 'This client has no unpaid amount to write off.');
                        abort_if((float) $data['amount'] - $outstanding > 0.009, 422, 'Write-off cannot be more than the unpaid amount.');
                    }

                    $row = BookVoucher::create([
                        'voucher_no' => $books->nextVoucherNo($prefix),
                        'voucher_date' => $data['voucher_date'],
                        'kind' => $data['kind'],
                        'category' => $category,
                        'expense_head' => $expenseHead,
                        'amount' => $data['amount'],
                        'payment_mode' => $data['kind'] === 'write_off' ? 'Write-off' : ($data['payment_mode'] ?? ucfirst($account)),
                        'account' => $data['kind'] === 'contra' ? ($data['from_account'] ?? 'cash') : ($data['kind'] === 'write_off' ? 'writeoff' : $account),
                        'from_account' => $data['kind'] === 'contra' ? $data['from_account'] : null,
                        'to_account' => $data['kind'] === 'contra' ? $data['to_account'] : null,
                        'client_id' => $data['kind'] === 'write_off' ? $data['client_id'] : null,
                        'note' => $data['note'] ?? null,
                        'created_by' => $request->user()->id,
                    ]);

                    if ($data['kind'] === 'write_off') {
                        $clientId = (int) $data['client_id'];
                        $amount = round((float) $data['amount'], 2);
                        $balance = round($books->clientOutstanding($clientId) - $amount, 2);
                        $entry = ClientLedger::create([
                            'client_id' => $clientId,
                            'order_id' => null,
                            'transaction_type' => 'credit',
                            'amount' => $amount,
                            'payment_mode' => 'Write-off',
                            'balance' => max(0, $balance),
                            'notes' => 'Write-off'.(! empty($data['note']) ? ' · '.$data['note'] : ''),
                        ]);
                        $postedAt = \Carbon\Carbon::parse($data['voucher_date'], 'Asia/Kolkata')->setTimeFrom(\Carbon\Carbon::now('Asia/Kolkata'))->utc();
                        $entry->created_at = $postedAt;
                        $entry->updated_at = $postedAt;
                        $entry->save();
                    }

                    return $row;
                });
                break;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 5) {
                    throw $exception;
                }
            }
        }

        return response()->json(['data' => $row, 'message' => 'Voucher saved'], 201);
    }

    public function accounts()
    {
        $documents = app(\App\Services\InvoiceDocument::class);
        Client::query()->pluck('id')->each(fn ($clientId) => $documents->syncClient((int) $clientId));

        return response()->json([
            'ledgers' => ClientLedger::with(['client.user', 'order'])->latest()->get(),
            'invoices' => Invoice::with(['order.client.user'])->latest()->get(),
        ]);
    }

    public function settlements()
    {
        return response()->json([
            'data' => RiderCashSettlement::with('rider')->latest()->get(),
            'riders' => User::where('role', 'rider')->get(['id', 'name', 'email']),
        ]);
    }

    public function storeSettlement(Request $request)
    {
        $data = $request->validate([
            'rider_id' => 'required|exists:users,id',
            'collected_amount' => 'required|numeric',
            'deposited_amount' => 'required|numeric',
        ]);

        $row = RiderCashSettlement::create([
            'rider_id' => $data['rider_id'],
            'collected_amount' => $data['collected_amount'],
            'deposited_amount' => $data['deposited_amount'],
            'discrepancy' => round($data['collected_amount'] - $data['deposited_amount'], 2),
            'verified_by_admin_id' => $request->user()->id,
            'status' => 'confirmed',
            'settled_at' => now(),
        ]);

        return response()->json(['data' => $row, 'message' => 'Settlement confirmed'], 201);
    }

    public function settings()
    {
        return response()->json([
            'settings' => array_merge([
                'currency_code' => SystemSetting::getValue('currency_code', 'INR'),
                'currency_symbol' => SystemSetting::getValue('currency_symbol', '₹'),
                'currency_locale' => SystemSetting::getValue('currency_locale', 'en-IN'),
                'currency_display_mode' => SystemSetting::getValue('currency_display_mode', 'totals'),
                'razorpay_enabled' => SystemSetting::getValue('razorpay_enabled', '0'),
                'razorpay_mode' => SystemSetting::getValue('razorpay_mode', 'sandbox'),
                'razorpay_key_id' => SystemSetting::getValue('razorpay_key_id', ''),
                'razorpay_sandbox_key_id' => SystemSetting::getValue('razorpay_sandbox_key_id', ''),
                'razorpay_production_key_id' => SystemSetting::getValue('razorpay_production_key_id', SystemSetting::getValue('razorpay_key_id', '')),
                'razorpay_sandbox_secret_set' => SystemSetting::getValue('razorpay_sandbox_key_secret', '') !== '',
                'razorpay_production_secret_set' => SystemSetting::getValue('razorpay_production_key_secret', '') !== '' || SystemSetting::getValue('razorpay_key_secret', '') !== '',
                'company_bank_name' => SystemSetting::getValue('company_bank_name', ''),
                'company_account_number' => SystemSetting::getValue('company_account_number', ''),
                'company_ifsc' => SystemSetting::getValue('company_ifsc', ''),
                'company_bank_branch' => SystemSetting::getValue('company_bank_branch', ''),
                'company_upi_vpa' => SystemSetting::getValue('company_upi_vpa', ''),
                'company_legal_name' => SystemSetting::getValue('company_legal_name', 'SWACHHA Laundry'),
                'company_gstin' => SystemSetting::getValue('company_gstin', ''),
                'gst_rate' => (string) \App\Services\GstRate::current(),
                'gst_inclusive' => \App\Services\GstRate::currentInclusive() ? '1' : '0',
            ], \App\Support\WebsiteContent::all()),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'currency_code' => 'required|string|max:10',
            'currency_symbol' => 'required|string|max:8',
            'currency_locale' => 'required|string|max:20',
            'currency_display_mode' => 'required|in:note,lines,totals',
            'razorpay_enabled' => 'nullable|boolean',
            'razorpay_mode' => 'nullable|in:sandbox,production',
            'razorpay_key_id' => 'nullable|string',
            'razorpay_key_secret' => 'nullable|string',
            'razorpay_webhook_secret' => 'nullable|string',
            'razorpay_sandbox_key_id' => 'nullable|string',
            'razorpay_sandbox_key_secret' => 'nullable|string',
            'razorpay_sandbox_webhook_secret' => 'nullable|string',
            'razorpay_production_key_id' => 'nullable|string',
            'razorpay_production_key_secret' => 'nullable|string',
            'razorpay_production_webhook_secret' => 'nullable|string',
            'company_bank_name' => 'nullable|string',
            'company_account_number' => 'nullable|string',
            'company_ifsc' => 'nullable|string',
            'company_bank_branch' => 'nullable|string',
            'company_upi_vpa' => 'nullable|string',
            'company_legal_name' => 'nullable|string|max:160',
            'company_gstin' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0|max:40',
            'gst_inclusive' => 'nullable|boolean',
            'site_hero_title' => 'nullable|string|max:160',
            'site_hero_subtitle' => 'nullable|string|max:400',
            'site_about_title' => 'nullable|string|max:160',
            'site_about' => 'nullable|string|max:2000',
            'site_services_title' => 'nullable|string|max:160',
            'site_services_intro' => 'nullable|string|max:600',
            'site_contact_title' => 'nullable|string|max:160',
            'site_contact_intro' => 'nullable|string|max:600',
            'site_step_1' => 'nullable|string|max:200',
            'site_step_2' => 'nullable|string|max:200',
            'site_step_3' => 'nullable|string|max:200',
            'site_phone' => 'nullable|string|max:40',
            'site_email' => 'nullable|email|max:120',
            'site_address' => 'nullable|string|max:400',
            'site_hours' => 'nullable|string|max:120',
            'site_cta_label' => 'nullable|string|max:60',
            'site_cta_secondary' => 'nullable|string|max:60',
            'site_footer_text' => 'nullable|string|max:120',
            'brand_logo_light' => 'nullable|string|max:500',
            'brand_logo_dark' => 'nullable|string|max:500',
            'brand_favicon' => 'nullable|string|max:500',
            'app_min_version' => 'nullable|string|max:20',
            'app_force_update' => 'nullable|boolean',
            'app_update_message' => 'nullable|string|max:240',
            'app_store_url' => 'nullable|string|max:500',
        ]);

        foreach ([
            'currency_code', 'currency_symbol', 'currency_locale', 'currency_display_mode',
            'razorpay_key_id', 'company_bank_name', 'company_account_number', 'company_ifsc',
            'company_bank_branch', 'company_upi_vpa', 'company_legal_name', 'company_gstin', 'gst_rate',
            ...\App\Support\WebsiteContent::KEYS,
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $value = $key === 'gst_rate'
                    ? (string) \App\Services\GstRate::normalize($data[$key] ?? 0)
                    : ($data[$key] ?? '');
                SystemSetting::setValue($key, $value);
            }
        }

        if ($request->exists('gst_inclusive')) {
            SystemSetting::setValue('gst_inclusive', $request->boolean('gst_inclusive') ? '1' : '0');
        }

        SystemSetting::setValue('razorpay_enabled', $request->boolean('razorpay_enabled') ? '1' : '0');
        if (! empty($data['razorpay_mode'])) {
            SystemSetting::setValue('razorpay_mode', $data['razorpay_mode']);
        }
        foreach (['razorpay_sandbox_key_id', 'razorpay_production_key_id'] as $key) {
            if (array_key_exists($key, $data)) {
                SystemSetting::setValue($key, $data[$key] ?? '');
            }
        }
        foreach (['razorpay_sandbox_key_secret', 'razorpay_sandbox_webhook_secret', 'razorpay_production_key_secret', 'razorpay_production_webhook_secret'] as $key) {
            if (! empty($data[$key])) {
                SystemSetting::setValue($key, $data[$key], true);
            }
        }
        $mode = SystemSetting::getValue('razorpay_mode', 'sandbox') === 'production' ? 'production' : 'sandbox';
        SystemSetting::setValue('razorpay_key_id', SystemSetting::getValue('razorpay_'.$mode.'_key_id', ''));
        SystemSetting::setValue('app_force_update', $request->boolean('app_force_update') ? '1' : '0');

        if (!empty($data['razorpay_key_secret'])) {
            SystemSetting::setValue('razorpay_key_secret', $data['razorpay_key_secret'], true);
        }
        if (!empty($data['razorpay_webhook_secret'])) {
            SystemSetting::setValue('razorpay_webhook_secret', $data['razorpay_webhook_secret'], true);
        }

        return response()->json(['message' => 'Settings saved']);
    }

    public function menus()
    {
        return response()->json([
            'menuList' => MenuMain::query()->orderBy('menu_level')->orderBy('menu_position')->get(),
            'rolegroups' => MenuRolegroup::query()->where('is_active', true)->with('menus:id')->get(),
        ]);
    }

    public function storeMenu(Request $request)
    {
        $data = $this->validatedMenu($request);
        $parentId = (int) ($data['menu_mapped_under'] ?? 0);
        $data['menu_position'] = MenuMain::query()
            ->where('menu_mapped_under', $parentId)
            ->where('menu_level', $data['menu_level'])
            ->max('menu_position') + 1;

        if ($parentId > 0) {
            MenuMain::query()->where('id', $parentId)->update(['is_dropdown' => true]);
        }

        MenuMain::create($data);

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ], 201);
    }

    public function updateMenu(Request $request, MenuMain $menu)
    {
        $data = $this->validatedMenu($request);
        $newParent = (int) ($data['menu_mapped_under'] ?? 0);

        if ($newParent === $menu->id) {
            return response()->json(['success' => false, 'message' => 'Cannot nest under itself'], 422);
        }

        $hasChildren = MenuMain::query()->where('menu_mapped_under', $menu->id)->exists();
        if ($hasChildren && empty($data['is_dropdown'])) {
            return response()->json(['success' => false, 'message' => 'Keep dropdown while children exist'], 422);
        }

        $menu->update($data);
        if ($newParent > 0) {
            MenuMain::query()->where('id', $newParent)->update(['is_dropdown' => true]);
        }

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ]);
    }

    public function destroyMenu(MenuMain $menu)
    {
        if (MenuMain::query()->where('menu_mapped_under', $menu->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Remove children first'], 422);
        }
        $menu->delete();

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ]);
    }

    public function syncMenuRole(Request $request)
    {
        $data = $request->validate([
            'rolegroup_id' => 'required|exists:menu_rolegroups,id',
            'menu_ids' => 'array',
            'menu_ids.*' => 'integer|exists:menu_main,id',
        ]);

        $group = MenuRolegroup::findOrFail($data['rolegroup_id']);
        $group->menus()->sync($data['menu_ids'] ?? []);

        return response()->json(['success' => true]);
    }

    protected function validatedMenu(Request $request): array
    {
        return $request->validate([
            'menu_level' => 'required|integer|min:0|max:3',
            'is_dropdown' => 'nullable|boolean',
            'menu_name' => 'required|string|max:80',
            'menu_mapped_under' => 'nullable|integer',
            'menu_controller' => 'nullable|string|max:120',
            'menu_icon' => 'nullable|string|max:60',
            'is_active' => 'nullable|boolean',
            'menu_remark' => 'nullable|string|max:200',
            'menu_position' => 'nullable|integer',
        ]) + [
            'is_dropdown' => $request->boolean('is_dropdown'),
            'is_active' => $request->boolean('is_active', true),
            'menu_mapped_under' => (int) $request->input('menu_mapped_under', 0),
        ];
    }
}
