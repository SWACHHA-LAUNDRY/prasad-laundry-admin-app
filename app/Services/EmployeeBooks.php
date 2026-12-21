<?php

namespace App\Services;

use App\Models\BookVoucher;
use App\Models\ClientLedger;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeDailyAttendance;
use App\Models\EmployeeDailyPayment;
use App\Models\EmployeeWagePayment;
use Illuminate\Support\Carbon;

class EmployeeBooks
{
    public function khata(Employee $employee, ?string $from, ?string $to): array
    {
        $lines = $this->employeeLines($employee);
        $opening = 0.0;
        $period = [];

        foreach ($lines as $line) {
            if ($from && $line['date'] < $from) {
                $opening = round($opening + $line['earned'] - $line['advance'] - $line['paid'], 2);
                continue;
            }
            if ($to && $line['date'] > $to) {
                continue;
            }
            $period[] = $line;
        }

        $balance = $opening;
        $earned = 0.0;
        $advance = 0.0;
        $paid = 0.0;
        foreach ($period as &$line) {
            $balance = round($balance + $line['earned'] - $line['advance'] - $line['paid'], 2);
            $line['balance'] = $balance;
            $earned += $line['earned'];
            $advance += $line['advance'];
            $paid += $line['paid'];
        }
        unset($line);

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'phone' => $employee->phone,
                'department' => $employee->department,
                'day_rate' => (float) $employee->basic_labour_rate,
                'overtime_rate' => (float) ($employee->overtime_rate ?? 0),
            ],
            'from' => $from,
            'to' => $to,
            'opening_balance' => $opening,
            'earned' => round($earned, 2),
            'advance' => round($advance, 2),
            'paid' => round($paid, 2),
            'closing_balance' => $balance,
            'unpaid_wage' => max(0, $balance),
            'advance_outstanding' => max(0, -$balance),
            'lines' => $period,
        ];
    }

    public function books(?string $from, ?string $to): array
    {
        $lines = [];

        ClientLedger::query()
            ->with('client.user')
            ->where('transaction_type', 'credit')
            ->orderBy('created_at')
            ->get()
            ->each(function (ClientLedger $row) use (&$lines) {
                if ($this->isWriteOff($row)) {
                    return;
                }
                $lines[] = [
                    'date' => optional($row->created_at)->timezone(config('app.timezone'))->toDateString(),
                    'voucher_no' => 'COL-'.$row->id,
                    'particular' => 'Client collection · '.($row->client?->user?->name ?: 'Client'),
                    'category' => 'client_collection',
                    'receipt' => (float) $row->amount,
                    'payment' => 0.0,
                    'mode' => $row->payment_mode,
                    'ledger' => $this->ledgerFor($row->payment_mode),
                    'note' => $row->notes,
                ];
            });

        EmployeeAdvance::query()->with('employee')->orderBy('work_date')->get()
            ->each(function (EmployeeAdvance $row) use (&$lines) {
                $lines[] = [
                    'date' => optional($row->work_date)->toDateString(),
                    'voucher_no' => 'ADV-'.$row->id,
                    'particular' => 'Advance · '.($row->employee?->name ?: 'Employee'),
                    'category' => 'advance',
                    'receipt' => 0.0,
                    'payment' => (float) $row->amount,
                    'mode' => 'Cash',
                    'ledger' => 'cash',
                    'note' => $row->note,
                ];
            });

        EmployeeDailyPayment::query()->with('employee')->where('paid_amount', '>', 0)->orderBy('work_date')->get()
            ->each(function (EmployeeDailyPayment $row) use (&$lines) {
                $date = $row->paid_at
                    ? $row->paid_at->timezone(config('app.timezone'))->toDateString()
                    : optional($row->work_date)->toDateString();
                $lines[] = [
                    'date' => $date,
                    'voucher_no' => 'WAGE-OLD-'.$row->id,
                    'particular' => 'Wage paid · '.($row->employee?->name ?: 'Employee'),
                    'category' => 'wage_payment',
                    'receipt' => 0.0,
                    'payment' => (float) $row->paid_amount,
                    'mode' => $row->payment_mode,
                    'ledger' => $this->ledgerFor($row->payment_mode),
                    'note' => $row->remarks,
                ];
            });

        EmployeeWagePayment::query()->with('employee')->orderBy('paid_on')->get()
            ->each(function (EmployeeWagePayment $row) use (&$lines) {
                $lines[] = [
                    'date' => optional($row->paid_on)->toDateString(),
                    'voucher_no' => 'WAGE-'.$row->id,
                    'particular' => 'Wage paid · '.($row->employee?->name ?: 'Employee'),
                    'category' => 'wage_payment',
                    'receipt' => 0.0,
                    'payment' => (float) $row->amount,
                    'mode' => $row->payment_mode,
                    'ledger' => $this->ledgerFor($row->payment_mode),
                    'note' => $row->note,
                ];
            });

        BookVoucher::query()->with('client.user')->orderBy('voucher_date')->orderBy('id')->get()
            ->each(function (BookVoucher $row) use (&$lines) {
                $date = optional($row->voucher_date)->toDateString();
                if ($row->kind === 'write_off' || strtolower((string) $row->account) === 'writeoff') {
                    return;
                }
                if ($row->kind === 'contra') {
                    $from = $row->from_account ?: 'cash';
                    $to = $row->to_account ?: 'bank';
                    $lines[] = [
                        'date' => $date,
                        'voucher_no' => $row->voucher_no,
                        'particular' => 'Contra · '.ucfirst($from).' to '.ucfirst($to),
                        'category' => 'contra',
                        'receipt' => 0.0,
                        'payment' => (float) $row->amount,
                        'mode' => ucfirst($from),
                        'ledger' => $from,
                        'note' => $row->note,
                    ];
                    $lines[] = [
                        'date' => $date,
                        'voucher_no' => $row->voucher_no,
                        'particular' => 'Contra · '.ucfirst($from).' to '.ucfirst($to),
                        'category' => 'contra',
                        'receipt' => (float) $row->amount,
                        'payment' => 0.0,
                        'mode' => ucfirst($to),
                        'ledger' => $to,
                        'note' => $row->note,
                    ];

                    return;
                }

                $receipt = $row->kind === 'receipt' ? (float) $row->amount : 0.0;
                $payment = $row->kind === 'payment' ? (float) $row->amount : 0.0;
                $ledger = $row->account ?: $this->ledgerFor($row->payment_mode);
                if (! in_array($ledger, ['cash', 'bank', 'razorpay'], true)) {
                    $ledger = $this->ledgerFor($row->payment_mode);
                }
                if ($ledger === 'writeoff') {
                    return;
                }
                $lines[] = [
                    'date' => $date,
                    'voucher_no' => $row->voucher_no,
                    'particular' => $this->voucherParticular($row),
                    'category' => $row->category,
                    'receipt' => $receipt,
                    'payment' => $payment,
                    'mode' => $row->payment_mode,
                    'ledger' => $ledger,
                    'note' => $row->note,
                ];
            });

        usort($lines, function ($a, $b) {
            return [$a['date'], $a['voucher_no']] <=> [$b['date'], $b['voucher_no']];
        });

        $opening = 0.0;
        $period = [];
        foreach ($lines as $line) {
            if (! $line['date']) {
                continue;
            }
            if ($from && $line['date'] < $from) {
                $opening = round($opening + $line['receipt'] - $line['payment'], 2);
                continue;
            }
            if ($to && $line['date'] > $to) {
                continue;
            }
            $period[] = $line;
        }

        $balance = $opening;
        $receipts = 0.0;
        $payments = 0.0;
        foreach ($period as &$line) {
            $balance = round($balance + $line['receipt'] - $line['payment'], 2);
            $line['balance'] = $balance;
            $receipts += $line['receipt'];
            $payments += $line['payment'];
        }
        unset($line);

        $combined = [
            'from' => $from,
            'to' => $to,
            'opening_balance' => $opening,
            'receipts' => round($receipts, 2),
            'payments' => round($payments, 2),
            'closing_balance' => $balance,
            'lines' => $period,
        ];

        return array_merge($combined, [
            'ledgers' => [
                'cash' => $this->ledgerBook($lines, 'cash', $from, $to),
                'bank' => $this->ledgerBook($lines, 'bank', $from, $to),
                'razorpay' => $this->ledgerBook($lines, 'razorpay', $from, $to),
                'writeoff' => $this->writeOffBook($from, $to),
            ],
        ]);
    }

    public function clientOutstanding(int $clientId): float
    {
        return round((float) (ClientLedger::query()->where('client_id', $clientId)->orderByDesc('id')->value('balance') ?? 0), 2);
    }

    public function expenseHeads(): array
    {
        return [
            'electricity' => 'Electricity',
            'travel' => 'Travel',
            'other' => 'Other expenses',
        ];
    }

    private function ledgerBook(array $lines, string $ledger, ?string $from, ?string $to): array
    {
        $opening = 0.0;
        $period = [];
        foreach ($lines as $line) {
            if (($line['ledger'] ?? 'cash') !== $ledger || ! $line['date']) {
                continue;
            }
            if ($from && $line['date'] < $from) {
                $opening = round($opening + $line['receipt'] - $line['payment'], 2);
                continue;
            }
            if ($to && $line['date'] > $to) {
                continue;
            }
            $period[] = $line;
        }

        $balance = $opening;
        $receipts = 0.0;
        $payments = 0.0;
        foreach ($period as &$line) {
            $balance = round($balance + $line['receipt'] - $line['payment'], 2);
            $line['balance'] = $balance;
            $receipts += $line['receipt'];
            $payments += $line['payment'];
        }
        unset($line);

        return [
            'opening_balance' => $opening,
            'receipts' => round($receipts, 2),
            'payments' => round($payments, 2),
            'closing_balance' => $balance,
            'lines' => $period,
        ];
    }

    public function ledgerFor(?string $mode): string
    {
        $value = strtolower(trim((string) $mode));
        if (in_array($value, ['writeoff', 'write-off', 'write_off'], true) || str_contains($value, 'write-off') || str_contains($value, 'write off')) {
            return 'writeoff';
        }
        if ($value === '' || str_contains($value, 'cash') || $value === 'cod') {
            return 'cash';
        }
        if (str_contains($value, 'razor') || in_array($value, ['online', 'upi', 'card', 'gateway'], true)) {
            return 'razorpay';
        }
        if (str_contains($value, 'bank') || in_array($value, ['neft', 'imps', 'rtgs', 'cheque', 'transfer'], true)) {
            return 'bank';
        }

        return 'cash';
    }

    public function profitLoss(?string $from, ?string $to): array
    {
        $books = $this->books($from, $to);
        $collections = 0.0;
        $otherReceipts = 0.0;
        $otherPayments = 0.0;
        foreach ($books['lines'] as $line) {
            if ($line['category'] === 'client_collection') {
                $collections += $line['receipt'];
            } elseif ($line['category'] === 'other_receipt') {
                $otherReceipts += $line['receipt'];
            } elseif (in_array($line['category'], ['other_payment', 'electricity_expense', 'travel_expense', 'other_expense'], true)) {
                $otherPayments += $line['payment'];
            }
        }

        $writeOffs = 0.0;
        foreach ($this->writeOffBook($from, $to)['lines'] as $line) {
            $writeOffs += (float) $line['amount'];
        }

        $wageQuery = EmployeeDailyAttendance::query();
        if ($from) {
            $wageQuery->whereDate('work_date', '>=', $from);
        }
        if ($to) {
            $wageQuery->whereDate('work_date', '<=', $to);
        }
        $wages = (float) $wageQuery->get()->sum(function (EmployeeDailyAttendance $row) {
            return (float) $row->day_payable + (float) ($row->overtime_amount ?? 0) + (float) ($row->extra_wage ?? 0);
        });

        $income = round($collections + $otherReceipts, 2);
        $expense = round($wages + $otherPayments + $writeOffs, 2);

        return [
            'from' => $from,
            'to' => $to,
            'client_collections' => round($collections, 2),
            'other_receipts' => round($otherReceipts, 2),
            'income' => $income,
            'wages_earned' => round($wages, 2),
            'other_payments' => round($otherPayments, 2),
            'write_offs' => round($writeOffs, 2),
            'expense' => $expense,
            'profit' => round($income - $expense, 2),
        ];
    }

    public function isWriteOff(ClientLedger $row): bool
    {
        return strcasecmp((string) $row->payment_mode, 'Write-off') === 0
            || str_starts_with((string) $row->notes, 'Write-off');
    }

    private function voucherParticular(BookVoucher $row): string
    {
        if ($row->kind === 'receipt') {
            return 'Other receipt';
        }

        return match ($row->expense_head) {
            'electricity' => 'Electricity expense',
            'travel' => 'Travel expense',
            'other' => 'Other expense',
            default => 'Other payment',
        };
    }

    private function writeOffBook(?string $from, ?string $to): array
    {
        $opening = 0.0;
        $period = [];
        BookVoucher::query()->with('client.user')->where('kind', 'write_off')->orderBy('voucher_date')->orderBy('id')->get()
            ->each(function (BookVoucher $row) use (&$opening, &$period, $from, $to) {
                $date = optional($row->voucher_date)->toDateString();
                if (! $date) {
                    return;
                }
                if ($from && $date < $from) {
                    $opening = round($opening + (float) $row->amount, 2);
                    return;
                }
                if ($to && $date > $to) {
                    return;
                }
                $period[] = $row;
            });

        $balance = $opening;
        $lines = [];
        foreach ($period as $row) {
            $balance = round($balance + (float) $row->amount, 2);
            $client = $row->client?->company_name ?: $row->client?->user?->name ?: 'Client';
            $lines[] = [
                'date' => optional($row->voucher_date)->toDateString(),
                'voucher_no' => $row->voucher_no,
                'particular' => 'Write-off · '.$client,
                'client' => $client,
                'amount' => (float) $row->amount,
                'receipt' => 0.0,
                'payment' => (float) $row->amount,
                'balance' => $balance,
                'note' => $row->note,
            ];
        }

        return [
            'opening_balance' => $opening,
            'receipts' => 0.0,
            'payments' => round(array_sum(array_column($lines, 'amount')), 2),
            'closing_balance' => $balance,
            'lines' => $lines,
        ];
    }

    public function nextVoucherNo(string $prefix = 'OV'): string
    {
        $stamp = Carbon::now(config('app.timezone'))->format('ymd');
        $numbers = BookVoucher::query()
            ->where('voucher_no', 'like', '%-'.$stamp.'-%')
            ->lockForUpdate()
            ->pluck('voucher_no');

        $max = 0;
        foreach ($numbers as $number) {
            if (preg_match('/-(\d+)$/', (string) $number, $match)) {
                $max = max($max, (int) $match[1]);
            }
        }

        return $prefix.'-'.$stamp.'-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private function employeeLines(Employee $employee): array
    {
        $lines = [];

        EmployeeDailyAttendance::query()
            ->where('employee_id', $employee->id)
            ->orderBy('work_date')
            ->get()
            ->each(function (EmployeeDailyAttendance $row) use (&$lines) {
                $wage = (float) $row->day_payable;
                $overtime = (float) ($row->overtime_amount ?? 0);
                $extra = (float) ($row->extra_wage ?? 0);
                $earned = round($wage + $overtime + $extra, 2);
                if ($earned == 0.0 && $row->status === 'absent') {
                    $particular = 'Absent';
                } else {
                    $parts = ['Wage '.number_format($wage, 2)];
                    if ($overtime > 0) {
                        $parts[] = 'Overtime '.number_format($overtime, 2);
                    }
                    if ($extra > 0) {
                        $parts[] = 'Additional '.number_format($extra, 2);
                    }
                    $particular = implode(' · ', $parts);
                }
                $lines[] = [
                    'date' => optional($row->work_date)->toDateString(),
                    'kind' => 'earned',
                    'particular' => $particular,
                    'earned' => $earned,
                    'advance' => 0.0,
                    'paid' => 0.0,
                    'paid_on' => null,
                    'note' => $row->extra_note,
                ];
            });

        EmployeeAdvance::query()
            ->where('employee_id', $employee->id)
            ->orderBy('work_date')
            ->get()
            ->each(function (EmployeeAdvance $row) use (&$lines) {
                $lines[] = [
                    'date' => optional($row->work_date)->toDateString(),
                    'kind' => 'advance',
                    'particular' => 'Advance given',
                    'earned' => 0.0,
                    'advance' => (float) $row->amount,
                    'paid' => 0.0,
                    'paid_on' => optional($row->work_date)->toDateString(),
                    'note' => $row->note,
                ];
            });

        EmployeeDailyPayment::query()
            ->where('employee_id', $employee->id)
            ->where('paid_amount', '>', 0)
            ->orderBy('work_date')
            ->get()
            ->each(function (EmployeeDailyPayment $row) use (&$lines) {
                $paidOn = $row->paid_at
                    ? $row->paid_at->timezone(config('app.timezone'))->toDateString()
                    : optional($row->work_date)->toDateString();
                $lines[] = [
                    'date' => $paidOn,
                    'kind' => 'paid',
                    'particular' => 'Wage paid',
                    'earned' => 0.0,
                    'advance' => 0.0,
                    'paid' => (float) $row->paid_amount,
                    'paid_on' => $paidOn,
                    'payment_mode' => $row->payment_mode ?: 'Cash',
                    'note' => $row->remarks,
                ];
            });

        EmployeeWagePayment::query()
            ->where('employee_id', $employee->id)
            ->orderBy('paid_on')
            ->get()
            ->each(function (EmployeeWagePayment $row) use (&$lines) {
                $paidOn = optional($row->paid_on)->toDateString();
                $lines[] = [
                    'date' => $paidOn,
                    'kind' => 'paid',
                    'particular' => 'Wage paid',
                    'earned' => 0.0,
                    'advance' => 0.0,
                    'paid' => (float) $row->amount,
                    'paid_on' => $paidOn,
                    'payment_mode' => $row->payment_mode ?: 'Cash',
                    'note' => $row->note,
                ];
            });

        usort($lines, function ($a, $b) {
            $rank = function (array $line): int {
                if ($line['earned'] > 0 || str_starts_with((string) $line['particular'], 'Absent')) {
                    return 1;
                }
                if ($line['advance'] > 0) {
                    return 2;
                }

                return 3;
            };

            return [$a['date'], $rank($a), $a['particular']] <=> [$b['date'], $rank($b), $b['particular']];
        });

        return $lines;
    }
}
