@extends('admin.layout')
@section('title','Accounts')
@section('content')
<div class="page-head"><div><h1>Accounts & GST</h1><p class="page-sub">Manage Accounts & GST for Swachha Laundry</p></div></div>
<div class="card">
<h3>Recent Invoices</h3>
<div class="table-wrap"><table>
<tr><th>Invoice</th><th>Order</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>Total</th></tr>
@foreach($invoices as $inv)
<tr>
<td>{{ $inv->invoice_number }}</td>
<td>{{ $inv->order->order_number ?? '' }}</td>
<td><script>document.write(formatCurrency({{ $inv->taxable_amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $inv->cgst_amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $inv->sgst_amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $inv->total_amount }}))</script></td>
</tr>
@endforeach
</table></div>
</div>
<div class="card">
<h3>Client Ledger</h3>
<div class="table-wrap"><table>
<tr><th>Client</th><th>Type</th><th>Amount</th><th>Balance</th><th>Notes</th></tr>
@foreach($ledgers as $l)
<tr>
<td>{{ $l->client->user->name ?? '' }}</td>
<td>{{ $l->transaction_type }}</td>
<td><script>document.write(formatCurrency({{ $l->amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $l->balance }}))</script></td>
<td>{{ $l->notes }}</td>
</tr>
@endforeach
</table></div>
</div>
@endsection
