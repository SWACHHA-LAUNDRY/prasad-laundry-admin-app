@extends('admin.layout')
@section('title','Settings')
@section('content')
<div class="page-head"><div><h1>System Settings</h1><p class="page-sub">Manage System Settings for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.settings.update') }}">
@csrf
<h3>Currency</h3>
<div class="grid">
<input name="currency_code" value="{{ $settings['currency_code'] }}" placeholder="INR">
<input name="currency_symbol" value="{{ $settings['currency_symbol'] }}" placeholder="₹">
<input name="currency_locale" value="{{ $settings['currency_locale'] }}" placeholder="en-IN">
<select name="currency_display_mode">
<option value="note" @selected($settings['currency_display_mode']==='note')>Note</option>
<option value="lines" @selected($settings['currency_display_mode']==='lines')>Each line</option>
<option value="totals" @selected($settings['currency_display_mode']==='totals')>Totals & paid</option>
</select>
</div>
<h3>Razorpay</h3>
<label><input type="checkbox" name="razorpay_enabled" value="1" @checked($settings['razorpay_enabled']==='1')> Enable gateway</label>
<input name="razorpay_key_id" value="{{ $settings['razorpay_key_id'] }}" placeholder="Key ID">
<input name="razorpay_key_secret" placeholder="Key Secret (leave blank to keep)">
<input name="razorpay_webhook_secret" placeholder="Webhook Secret (leave blank to keep)">
<h3>Company Bank / UPI</h3>
<input name="company_bank_name" value="{{ $settings['company_bank_name'] }}" placeholder="Account name">
<input name="company_account_number" value="{{ $settings['company_account_number'] }}" placeholder="Account number">
<input name="company_ifsc" value="{{ $settings['company_ifsc'] }}" placeholder="IFSC">
<input name="company_bank_branch" value="{{ $settings['company_bank_branch'] }}" placeholder="Branch">
<input name="company_upi_vpa" value="{{ $settings['company_upi_vpa'] }}" placeholder="UPI VPA">
<button class="btn" type="submit">Save Settings</button>
</form>
</div>
@endsection
