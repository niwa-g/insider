<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    @php
        $ink = '#111111';
        $muted = '#555555';
        $line = '#cccccc';
        $panel = '#f2f2f2';
        $currency = strtoupper((string) ($invoice->currency ?: ($organization->currency ?? 'LKR')));
        $amount = fn ($value) => number_format((float) $value, 2);
        $money = fn ($value) => $currency.' '.$amount($value);
        $company = $organization->legal_name ?: $organization->name;
        $website = $organization->website
            ? preg_replace('#^https?://#i', '', rtrim($organization->website, '/'))
            : null;
        $address = implode(', ', array_filter([
            $organization->address_line1,
            $organization->address_line2,
            trim(implode(', ', array_filter([$organization->city, $organization->state, $organization->postal_code]))),
            \App\Support\Countries::label($organization->country),
        ]));
        $clientWebsite = $client?->website
            ? preg_replace('#^https?://#i', '', rtrim($client->website, '/'))
            : null;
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
        $appliedPeriods = $appliedPeriods ?? collect();
        $billed = $services->map(fn ($service) => $service->billedPeriod($appliedPeriods->get($service->id)));
        $periods = $billed->pluck('label')->filter()->unique();
        $ranges = $billed
            ->filter(fn ($period) => filled($period['start']))
            ->map(function ($period) {
                $start = \Carbon\Carbon::parse($period['start'])->format('jS F Y');
                $end = $period['end'] ? \Carbon\Carbon::parse($period['end'])->format('jS F Y') : null;

                return $end ? $start.' – '.$end : $start;
            })
            ->unique()
            ->values();
        $linePeriod = function ($line) use ($appliedPeriods) {
            $service = $line->clientService;
            if (! $service) {
                return null;
            }
            $period = $service->billedPeriod($appliedPeriods->get($service->id));
            if (! filled($period['start'])) {
                return $period['label'];
            }
            $start = \Carbon\Carbon::parse($period['start'])->format('jS F Y');
            $end = $period['end'] ? \Carbon\Carbon::parse($period['end'])->format('jS F Y') : null;
            $range = $end ? $start.' – '.$end : $start;

            return trim(($period['label'] ? $period['label'].' · ' : '').$range);
        };
        $issueDate = $invoice->issue_date?->format('jS F Y') ?: '—';
        $dueLabel = ! $invoice->due_date || $invoice->due_date->equalTo($invoice->issue_date)
            ? 'Upon receipt'
            : $invoice->due_date->format('jS F Y');
        $status = strtoupper($invoice->status?->label() ?? (string) $invoice->status);
        $paidAmount = $invoice->amountPaid();
        $balanceDue = $invoice->balanceDue();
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
        $logo = $logoPath ?? null;
    @endphp
    <style>
        @page { margin: 28px 34px 30px; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: {{ $ink }};
            margin: 0;
        }
        .header { width: 100%; margin-bottom: 10px; }
        .header td { vertical-align: middle; }
        .logo { height: 68px; }
        .brand { font-size: 16px; font-weight: bold; color: {{ $ink }}; }
        .tagline {
            margin-top: 4px;
            font-size: 8px;
            letter-spacing: 1.4px;
            color: {{ $muted }};
            text-transform: uppercase;
        }
        .rule { height: 1px; background: {{ $ink }}; margin: 8px 0 14px; }
        .title-row { width: 100%; margin-bottom: 16px; }
        .title-row td { vertical-align: top; }
        .doc-title {
            font-size: 26px;
            font-weight: bold;
            letter-spacing: 1.6px;
            color: {{ $ink }};
            line-height: 1;
        }
        .status {
            margin-top: 6px;
            font-size: 9px;
            letter-spacing: 1.1px;
            color: {{ $muted }};
            font-weight: bold;
        }
        .meta { width: 100%; }
        .meta td { padding: 2px 0; }
        .meta .k { color: {{ $muted }}; text-align: right; padding-right: 10px; width: 46%; }
        .meta .v { text-align: right; font-weight: bold; white-space: nowrap; }
        .label {
            font-size: 8px;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: {{ $ink }};
            font-weight: bold;
            margin: 0 0 6px;
        }
        .muted { color: {{ $muted }}; }
        .name { font-weight: bold; font-size: 12px; }
        .from { margin-bottom: 14px; }
        .panel {
            width: 100%;
            margin-bottom: 14px;
            background: {{ $panel }};
        }
        .panel td { width: 50%; vertical-align: top; padding: 10px 12px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 2px; }
        table.lines th {
            background: {{ $ink }};
            color: #ffffff;
            font-size: 8px;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            text-align: left;
            padding: 8px;
        }
        table.lines td {
            padding: 8px;
            border-bottom: 1px solid {{ $line }};
            vertical-align: top;
        }
        table.lines th.num, table.lines td.num { text-align: right; }
        table.lines th.idx, table.lines td.idx { width: 28px; text-align: center; }
        table.totals { width: 300px; margin: 12px 0 0 auto; border-collapse: collapse; }
        table.totals td { padding: 5px 0; }
        table.totals td.num { text-align: right; }
        table.totals tr.due td {
            background: {{ $panel }};
            color: {{ $ink }};
            font-weight: bold;
            font-size: 12px;
            padding: 9px 10px;
            border-top: 1px solid {{ $ink }};
            border-bottom: 1px solid {{ $ink }};
        }
        .pay { margin-top: 18px; }
        .pay .row { margin-top: 3px; }
        .notes { margin-top: 14px; }
        .footer {
            margin-top: 22px;
            border-top: 1px solid {{ $line }};
            color: {{ $muted }};
            text-align: center;
            padding: 10px 8px 0;
            font-size: 9px;
        }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 78px;">
                @if ($logo)
                    <img class="logo" src="{{ $logo }}" alt="">
                @endif
            </td>
            <td>
                <div class="brand">{{ $company }}</div>
                @if ($organization->tagline)
                    <div class="tagline">{{ $organization->tagline }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="title-row">
        <tr>
            <td style="width: 48%;">
                <div class="doc-title">INVOICE</div>
                <div class="status">{{ $status }}</div>
            </td>
            <td>
                <table class="meta">
                    <tr>
                        <td class="k">Invoice No.</td>
                        <td class="v">{{ $invoice->number }}</td>
                    </tr>
                    <tr>
                        <td class="k">Invoice Date</td>
                        <td class="v">{{ $issueDate }}</td>
                    </tr>
                    <tr>
                        <td class="k">Payment Due</td>
                        <td class="v">{{ $dueLabel }}</td>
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
        @if ($organization->email || $organization->phone)
            <div>
                @if ($organization->email)
                    Email: {{ $organization->email }}
                @endif
                @if ($organization->email && $organization->phone)
                    &nbsp;|&nbsp;
                @endif
                @if ($organization->phone)
                    Phone: {{ $organization->phone }}
                @endif
            </div>
        @endif
        @if ($address)
            <div>Address: {{ $address }}</div>
        @endif
        @if ($organization->tax_id)
            <div>Tax ID: {{ $organization->tax_id }}</div>
        @endif
    </div>

    <table class="panel">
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
                @if ($clientWebsite)
                    <div>{{ $clientWebsite }}</div>
                @endif
                @if ($client?->email)
                    <div>{{ $client->email }}</div>
                @endif
                @if ($client?->phone)
                    <div>{{ $client->phone }}</div>
                @endif
                @if ($client?->tax_information)
                    <div>Tax: {{ $client->tax_information }}</div>
                @endif
            </td>
            <td>
                <div class="label">Service details</div>
                @if ($serviceNames)
                    <div>Service: {{ $serviceNames }}</div>
                @endif
                @if ($domains)
                    <div>Domain: {{ $domains }}</div>
                @endif
                @if ($periods->isNotEmpty())
                    <div>Service period: {{ $periods->implode(', ') }}</div>
                @endif
                @if ($ranges->isNotEmpty())
                    <div>Period: {{ $ranges->implode(', ') }}</div>
                @endif
                @if (! $serviceNames && ! $domains && $periods->isEmpty() && $ranges->isEmpty())
                    <div class="muted">—</div>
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
                    <td>
                        {{ $line->description }}
                        @if ($linePeriod($line))
                            <div class="muted">{{ $linePeriod($line) }}</div>
                        @endif
                    </td>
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
                <td class="muted">
                    Discount
                    @if ($invoice->discountReason?->name)
                        ({{ $invoice->discountReason->name }})
                    @endif
                </td>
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
        @if ($paidAmount > 0)
            <tr>
                <td class="muted">Amount paid</td>
                <td class="num">{{ $money($paidAmount) }}</td>
            </tr>
            <tr>
                <td class="muted">Balance due</td>
                <td class="num">{{ $money($balanceDue) }}</td>
            </tr>
        @endif
        <tr class="due">
            <td>{{ $balanceDue <= 0 && $paidAmount > 0 ? 'PAID' : 'TOTAL DUE' }}</td>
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
        <div class="footer">
            {{ implode(' • ', $footerBits) }}
        </div>
    @endif
</body>
</html>
