<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    @php
        $accent = $organization->primary_color ?: '#123a6b';
        $currency = strtoupper((string) ($invoice->currency ?: ($organization->currency ?? 'LKR')));
        $amount = fn ($value) => number_format((float) $value, 2);
        $money = fn ($value) => $currency.' '.$amount($value);
        $company = $organization->legal_name ?: $organization->name;
        $website = $organization->website
            ? preg_replace('#^https?://#i', '', rtrim($organization->website, '/'))
            : null;
        $countryName = \App\Support\Countries::label($organization->country);
        $address = implode(', ', array_filter([
            $organization->address_line1,
            $organization->address_line2,
            trim(implode(', ', array_filter([$organization->city, $organization->state, $organization->postal_code]))),
            $countryName,
        ]));
        $contactBits = array_filter([
            $organization->email ? 'Email: '.$organization->email : null,
            $organization->phone ? 'Phone: '.$organization->phone : null,
        ]);
        $clientAddress = implode(', ', array_filter([
            $client?->address,
            \App\Support\Countries::label($client?->country),
        ]));
        $services = $invoice->lines
            ->map(fn ($line) => $line->clientService)
            ->filter()
            ->unique('id')
            ->values();
        $serviceNames = $services
            ->map(fn ($service) => $service->serviceType?->name ?: $service->name)
            ->filter()
            ->unique()
            ->implode(', ');
        $domains = $services
            ->map(function ($service) {
                return preg_match('/([a-z0-9][a-z0-9.-]+\.[a-z]{2,})/i', (string) $service->name, $match)
                    ? $match[1]
                    : null;
            })
            ->filter()
            ->unique()
            ->implode(', ');
        $periods = $services->map(function ($service) {
            return match ($service->billing_cycle?->value) {
                'monthly' => '1 month',
                'quarterly' => '3 months',
                'semi_annual' => '6 months',
                'yearly' => '1 year',
                default => $service->billing_type?->value === 'one_time' ? 'One-time' : null,
            };
        })->filter()->unique();
        $issueDate = $invoice->issue_date?->format('jS F Y') ?: '—';
        $dueLabel = ! $invoice->due_date || $invoice->due_date->equalTo($invoice->issue_date)
            ? 'Upon receipt'
            : $invoice->due_date->format('jS F Y');
        $hasBank = filled($organization->bank_name)
            || filled($organization->bank_account_name)
            || filled($organization->bank_account_number)
            || filled($organization->bank_branch);
        $footerBits = array_filter([$company, $website, $organization->email, $organization->phone]);
        $qty = function ($value) {
            $number = (float) $value;

            return fmod($number, 1.0) === 0.0
                ? (string) (int) $number
                : number_format($number, 2);
        };
    @endphp
    <style>
        @page { margin: 28px 34px 32px; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #1f2937;
            margin: 0;
        }
        .rule { height: 5px; background: {{ $accent }}; margin: 0 0 16px; }
        .header { width: 100%; margin-bottom: 14px; }
        .header td { vertical-align: top; }
        .brand { font-size: 18px; font-weight: bold; color: #0f172a; line-height: 1.2; }
        .tagline {
            margin-top: 4px;
            font-size: 8px;
            letter-spacing: 1.4px;
            color: #475569;
            text-transform: uppercase;
        }
        .doc-title {
            font-size: 24px;
            font-weight: bold;
            letter-spacing: 2px;
            color: {{ $accent }};
            text-align: right;
            line-height: 1;
        }
        .meta { width: 100%; margin-top: 8px; }
        .meta td { padding: 1px 0; text-align: right; }
        .meta .k { color: #64748b; padding-right: 8px; }
        .label {
            font-size: 9px;
            letter-spacing: 1.1px;
            text-transform: uppercase;
            color: {{ $accent }};
            font-weight: bold;
            margin: 0 0 6px;
        }
        .muted { color: #64748b; }
        .from { margin-bottom: 16px; }
        .parties { width: 100%; margin-bottom: 16px; }
        .parties td { width: 50%; vertical-align: top; }
        .parties td + td { padding-left: 18px; }
        .name { font-weight: bold; font-size: 12px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.lines th {
            background: #f1f5f9;
            color: #334155;
            font-size: 9px;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            text-align: left;
            padding: 8px 8px;
            border-bottom: 1px solid #cbd5e1;
        }
        table.lines td {
            padding: 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        table.lines th.num, table.lines td.num { text-align: right; }
        table.lines th.idx, table.lines td.idx { width: 28px; text-align: center; }
        table.totals { width: 280px; margin: 12px 0 0 auto; border-collapse: collapse; }
        table.totals td { padding: 5px 0; }
        table.totals td.num { text-align: right; }
        table.totals tr.due td {
            background: {{ $accent }};
            color: #ffffff;
            font-weight: bold;
            font-size: 12px;
            padding: 8px 10px;
        }
        .pay {
            margin-top: 20px;
            border: 1px solid #dbe3ee;
            background: #f8fafc;
            padding: 12px 14px;
        }
        .pay .row { margin-top: 3px; }
        .notes { margin-top: 14px; }
        .footer {
            margin-top: 18px;
            background: {{ $accent }};
            color: #ffffff;
            text-align: center;
            padding: 8px 10px;
            font-size: 9px;
        }
    </style>
</head>
<body>
    <div class="rule"></div>

    <table class="header">
        <tr>
            <td>
                <div class="brand">{{ $company }}</div>
                @if ($organization->tagline)
                    <div class="tagline">{{ $organization->tagline }}</div>
                @endif
            </td>
            <td>
                <div class="doc-title">INVOICE</div>
                <table class="meta">
                    <tr>
                        <td class="k">Invoice No.</td>
                        <td>{{ $invoice->number }}</td>
                    </tr>
                    <tr>
                        <td class="k">Invoice Date</td>
                        <td>{{ $issueDate }}</td>
                    </tr>
                    <tr>
                        <td class="k">Payment Due</td>
                        <td>{{ $dueLabel }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="from">
        <div class="label">From</div>
        <div class="name">{{ $company }}</div>
        @if ($website)
            <div>Website: {{ $website }}</div>
        @endif
        @if ($contactBits)
            <div>{{ implode(' | ', $contactBits) }}</div>
        @endif
        @if ($address)
            <div>Address: {{ $address }}</div>
        @endif
    </div>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Bill to</div>
                <div class="name">{{ $client?->company_name ?: '—' }}</div>
                @if ($client?->trading_name && $client->trading_name !== $client->company_name)
                    <div>{{ $client->trading_name }}</div>
                @endif
                @if ($clientAddress)
                    <div>{{ $clientAddress }}</div>
                @endif
                @if ($client?->email)
                    <div>{{ $client->email }}</div>
                @endif
                @if ($client?->phone)
                    <div>{{ $client->phone }}</div>
                @endif
            </td>
            <td>
                <div class="label">Service details</div>
                @if ($serviceNames)
                    <div><span class="muted">Service:</span> {{ $serviceNames }}</div>
                @elseif ($invoice->lines->first())
                    <div><span class="muted">Service:</span> {{ $invoice->lines->first()->description }}</div>
                @endif
                @if ($domains)
                    <div><span class="muted">Domain:</span> {{ $domains }}</div>
                @endif
                @if ($periods->isNotEmpty())
                    <div><span class="muted">Renewal period:</span> {{ $periods->implode(', ') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th class="idx">#</th>
                <th>Description</th>
                <th class="num">Qty</th>
                <th class="num">Amount ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $index => $line)
                <tr>
                    <td class="idx">{{ $index + 1 }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ $qty($line->quantity) }}</td>
                    <td class="num">{{ $amount($line->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="num">{{ $money($invoice->subtotal) }}</td>
        </tr>
        @if ((float) $invoice->discount_amount > 0)
            <tr>
                <td class="muted">Discount</td>
                <td class="num">-{{ $money($invoice->discount_amount) }}</td>
            </tr>
        @endif
        @if ((float) $invoice->fee_amount > 0)
            <tr>
                <td class="muted">Convenience fee</td>
                <td class="num">{{ $money($invoice->fee_amount) }}</td>
            </tr>
        @endif
        <tr>
            <td class="muted">Tax (if applicable)</td>
            <td class="num">
                {{ (float) $invoice->tax_amount > 0 ? $money($invoice->tax_amount) : 'Not included' }}
            </td>
        </tr>
        <tr class="due">
            <td>TOTAL DUE</td>
            <td class="num">{{ $money($invoice->total) }}</td>
        </tr>
    </table>

    <div class="pay">
        <div class="label">Payment details</div>
        @if ($hasBank)
            @if ($organization->bank_name)
                <div class="row">Bank: {{ $organization->bank_name }}</div>
            @endif
            @if ($organization->bank_account_name)
                <div class="row">Account name: {{ $organization->bank_account_name }}</div>
            @endif
            @if ($organization->bank_account_number || $organization->bank_branch)
                <div class="row">
                    @if ($organization->bank_account_number)
                        Account number: {{ $organization->bank_account_number }}
                    @endif
                    @if ($organization->bank_account_number && $organization->bank_branch)
                        |
                    @endif
                    @if ($organization->bank_branch)
                        Branch: {{ $organization->bank_branch }}
                    @endif
                </div>
            @endif
        @endif
        <div class="row">Please use {{ $invoice->number }} as the payment reference.</div>
    </div>

    @if ($invoice->notes)
        <div class="notes">
            <div class="label">Notes</div>
            <div>{!! nl2br(e($invoice->notes)) !!}</div>
        </div>
    @endif

    @if ($footerBits)
        <div class="footer">{{ implode('  •  ', $footerBits) }}</div>
    @endif
</body>
</html>
