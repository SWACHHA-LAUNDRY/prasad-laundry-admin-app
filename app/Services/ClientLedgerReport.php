<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientLedger;
use Carbon\Carbon;

class ClientLedgerReport
{
    public function build(Client $client, ?string $from, ?string $to, bool $sync = true): array
    {
        $client->loadMissing('user');
        if ($sync) {
            app(InvoiceDocument::class)->syncClient((int) $client->id);
        }
        [$start, $end] = $this->bounds($from, $to);

        $openingQuery = ClientLedger::query()->where('client_id', $client->id);
        if ($start) {
            $openingQuery->where('created_at', '<', $start);
        } else {
            $openingQuery->whereRaw('1 = 0');
        }
        $openingRow = $openingQuery->orderByDesc('id')->first();
        $opening = round((float) ($openingRow?->balance ?? 0), 2);

        $rowsQuery = ClientLedger::query()
            ->with('order:id,order_number')
            ->where('client_id', $client->id)
            ->orderBy('id');
        if ($start) {
            $rowsQuery->where('created_at', '>=', $start);
        }
        if ($end) {
            $rowsQuery->where('created_at', '<=', $end);
        }
        $rows = $rowsQuery->get();

        $bills = 0.0;
        $collected = 0.0;
        $writtenOff = 0.0;
        $books = app(EmployeeBooks::class);
        $lines = $rows->map(function (ClientLedger $row) use (&$bills, &$collected, &$writtenOff, $books) {
            $amount = round((float) $row->amount, 2);
            $isBill = $row->transaction_type === 'debit';
            $isWriteOff = ! $isBill && $books->isWriteOff($row);
            if ($isBill) {
                $bills += $amount;
            } elseif ($isWriteOff) {
                $writtenOff += $amount;
            } else {
                $collected += $amount;
            }

            return [
                'id' => $row->id,
                'date' => optional($row->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'created_at' => optional($row->created_at)?->toIso8601String(),
                'order_number' => $row->order?->order_number,
                'type' => $row->transaction_type,
                'particular' => $row->notes ?: ($isBill ? 'Bill' : ($isWriteOff ? 'Write-off' : 'Collection')),
                'mode' => $row->payment_mode,
                'bill_amount' => $isBill ? $amount : 0,
                'collected_amount' => (! $isBill && ! $isWriteOff) ? $amount : 0,
                'write_off_amount' => $isWriteOff ? $amount : 0,
                'balance' => round((float) $row->balance, 2),
            ];
        })->values();

        $bills = round($bills, 2);
        $collected = round($collected, 2);
        $writtenOff = round($writtenOff, 2);
        $closing = $rows->isNotEmpty()
            ? round((float) $rows->last()->balance, 2)
            : $opening;
        $expected = round($opening + $bills - $collected - $writtenOff, 2);
        $difference = round($closing - $expected, 2);

        return [
            'client' => [
                'id' => $client->id,
                'client_code' => $client->client_code,
                'name' => $client->company_name ?: $client->user?->name,
                'client_type' => $client->client_type,
                'gstin' => $client->gstin,
                'phone' => $client->user?->phone,
            ],
            'from' => $from ?: null,
            'to' => $to ?: null,
            'opening_balance' => $opening,
            'bill_amount' => $bills,
            'collected_amount' => $collected,
            'write_off_amount' => $writtenOff,
            'closing_balance' => $closing,
            'expected_closing' => $expected,
            'difference' => $difference,
            'tallied' => abs($difference) < 0.01,
            'lines' => $lines,
        ];
    }

    /** @return array{0:?Carbon,1:?Carbon} */
    private function bounds(?string $from, ?string $to): array
    {
        $start = $from ? Carbon::parse($from, 'Asia/Kolkata')->startOfDay()->utc() : null;
        $end = $to ? Carbon::parse($to, 'Asia/Kolkata')->endOfDay()->utc() : null;

        return [$start, $end];
    }
}
