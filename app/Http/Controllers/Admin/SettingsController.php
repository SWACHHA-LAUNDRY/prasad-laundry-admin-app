<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => [
                'currency_code' => SystemSetting::getValue('currency_code', 'INR'),
                'currency_symbol' => SystemSetting::getValue('currency_symbol', '₹'),
                'currency_locale' => SystemSetting::getValue('currency_locale', 'en-IN'),
                'currency_display_mode' => SystemSetting::getValue('currency_display_mode', 'totals'),
                'razorpay_enabled' => SystemSetting::getValue('razorpay_enabled', '0'),
                'razorpay_key_id' => SystemSetting::getValue('razorpay_key_id', ''),
                'company_bank_name' => SystemSetting::getValue('company_bank_name', ''),
                'company_account_number' => SystemSetting::getValue('company_account_number', ''),
                'company_ifsc' => SystemSetting::getValue('company_ifsc', ''),
                'company_bank_branch' => SystemSetting::getValue('company_bank_branch', ''),
                'company_upi_vpa' => SystemSetting::getValue('company_upi_vpa', ''),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'currency_code' => 'required|string|max:10',
            'currency_symbol' => 'required|string|max:8',
            'currency_locale' => 'required|string|max:20',
            'currency_display_mode' => 'required|in:note,lines,totals',
            'razorpay_enabled' => 'nullable|boolean',
            'razorpay_key_id' => 'nullable|string',
            'razorpay_key_secret' => 'nullable|string',
            'razorpay_webhook_secret' => 'nullable|string',
            'company_bank_name' => 'nullable|string',
            'company_account_number' => 'nullable|string',
            'company_ifsc' => 'nullable|string',
            'company_bank_branch' => 'nullable|string',
            'company_upi_vpa' => 'nullable|string',
        ]);

        foreach ([
            'currency_code', 'currency_symbol', 'currency_locale', 'currency_display_mode',
            'razorpay_key_id', 'company_bank_name', 'company_account_number', 'company_ifsc',
            'company_bank_branch', 'company_upi_vpa',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                SystemSetting::setValue($key, $data[$key] ?? '');
            }
        }

        SystemSetting::setValue('razorpay_enabled', $request->boolean('razorpay_enabled') ? '1' : '0');

        if (!empty($data['razorpay_key_secret'])) {
            SystemSetting::setValue('razorpay_key_secret', $data['razorpay_key_secret'], true);
        }
        if (!empty($data['razorpay_webhook_secret'])) {
            SystemSetting::setValue('razorpay_webhook_secret', $data['razorpay_webhook_secret'], true);
        }

        return back()->with('success', 'Settings saved');
    }
}
