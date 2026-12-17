<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Yearly RM Collection Report — {{ $year ?? now()->year }}</title>

    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 6mm 12mm 6mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            color: #202938;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7px;
            line-height: 1.15;
        }

        .receipt-main {
            width: 100%;
            margin: 0 auto;
            padding: 0;
            background: #ffffff;
        }

        .receipt-main-header {
            margin-bottom: 5px;
            border-bottom: 1.5px solid #263b80;
            padding-bottom: 4px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table td {
            vertical-align: bottom;
            padding: 0 2px;
        }

        .header-title h1 {
            margin: 0 0 2px 0;
            color: #263b80;
            font-size: 12px;
            font-weight: bold;
        }

        .header-subtitle {
            color: #64748b;
            font-size: 7.5px;
        }

        .header-meta {
            text-align: right;
            color: #64748b;
            font-size: 7.5px;
        }

        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px 0;
            margin: 0 -4px 5px -4px;
        }

        .summary-table td {
            width: 33.333%;
            padding: 4px 6px;
            border: 1px solid #dbe2ea;
            background-color: #f8fafc;
        }

        .summary-label {
            display: block;
            color: #64748b;
            font-size: 6.5px;
            text-transform: uppercase;
            margin-bottom: 1px;
        }

        .summary-value {
            font-size: 9.5px;
            font-weight: bold;
        }

        .blue {
            color: #2456a6;
        }

        .green {
            color: #168044;
        }

        .red {
            color: #b4232f;
        }

        .receipt-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .receipt-table th,
        .receipt-table td {
            border: 1px solid #cfd8e3;
            padding: 2px 2px;
            text-align: right;
            vertical-align: middle;
            font-size: 6.8px;
            line-height: 1.15;
            overflow: hidden;
        }

        .receipt-table th {
            background-color: #26344f;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
            white-space: nowrap;
        }

        .receipt-table th.annual-head {
            background-color: #1e477a;
        }

        .receipt-table th.sr-col,
        .receipt-table td.sr-col {
            width: 22px;
            padding: 2px 1px;
            text-align: center;
            white-space: nowrap;
            font-weight: bold;
            background-color: #f3f6fa;
        }

        .receipt-table th.rm-col,
        .receipt-table td.rm-col {
            width: 86px;
            text-align: left;
            padding-left: 3px;
            font-size: 7px;
            font-weight: bold;
            background-color: #f3f6fa;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .receipt-table th.instru-col,
        .receipt-table td.instru-col {
            width: 46px;
            text-align: left;
            padding-left: 3px;
            font-size: 6.6px;
            font-weight: bold;
            white-space: nowrap;
        }

        .receipt-table th.total-col,
        .receipt-table td.total-col {
            width: 64px;
            font-weight: bold;
        }

        .rm-start td {
            border-top: 1.2px solid #7d8da3;
        }

        .row-target td.instru-col {
            color: #2456a6;
            background-color: #f8faff;
        }

        .row-collected td.instru-col {
            color: #168044;
            background-color: #f6fcf8;
        }

        .row-collected td.val-cell {
            color: #168044;
            font-weight: bold;
        }

        .row-remaining td.instru-col {
            color: #b4232f;
            background-color: #fff8f8;
        }

        .due-cell {
            background-color: #fde8e8;
            color: #a61b29;
            font-weight: bold;
        }

        .clear-cell {
            color: #168044;
            font-weight: bold;
        }

        .total-row td {
            padding: 2.5px 2px;
            background-color: #e9eef8;
            border-top: 1.5px solid #263b80;
            font-weight: bold;
        }

        .total-row td.instru-col {
            color: #263b80;
            background-color: #dfe7f7;
        }

        footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 18px;
            font-size: 7.5px;
            color: #001d41;
            background-color: #cadef7;
            text-align: center;
            line-height: 18px;
        }

        main {
            padding-bottom: 22px;
        }
    </style>
</head>

<body>
    @php
        $rmRows = $rows ?? [];
        $monthSummary = $monthly_totals ?? [];
        $totalRms = $total_rms ?? count($rmRows);
        $grandTarget = $grand_target ?? 0;
        $grandCollected = $grand_collected ?? 0;
        $grandRemaining = $grand_due ?? 0;
        $monthLabels = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];
    @endphp

    <header>
        <div class="receipt-main-header">
            <table class="header-table">
                <tr>
                    <td class="header-title">
                        <h1>Yearly RM Collection Report</h1>
                        <div class="header-subtitle">12-month collection breakdown — Target, Collected &amp; Remaining</div>
                    </td>
                    <td class="header-meta">
                        <div>Year: <strong>{{ $year ?? now()->year }}</strong></div>
                        <div>Total RMs: <strong>{{ $totalRms }}</strong></div>
                    </td>
                </tr>
            </table>
        </div>
    </header>

    <main>
        <div class="receipt-main">
            <table class="summary-table">
                <tr>
                    <td>
                        <span class="summary-label">Total Yearly Target</span>
                        <span class="summary-value blue">{{ number_format($grandTarget) }}</span>
                    </td>
                    <td>
                        <span class="summary-label">Total Collected</span>
                        <span class="summary-value green">{{ number_format($grandCollected) }}</span>
                    </td>
                    <td>
                        <span class="summary-label">Total Remaining</span>
                        <span class="summary-value red">{{ number_format($grandRemaining) }}</span>
                    </td>
                </tr>
            </table>

            <table class="receipt-table">
                <thead>
                    <tr>
                        <th class="sr-col">SR</th>
                        <th class="rm-col">RM Accounts</th>
                        <th class="instru-col">INSTRU</th>
                        @for ($m = 1; $m <= 12; $m++)
                            <th>{{ $monthLabels[$m] }}</th>
                        @endfor
                        <th class="total-col annual-head">Total Summary</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($rmRows as $index => $rm)
                        @php
                            $rmMonths = $rm['months'] ?? [];
                            $rmTarget = (float) ($rm['yearly_target'] ?? 0);
                            $rmCollected = (float) ($rm['yearly_collected'] ?? 0);
                            $rmRemaining = (float) ($rm['yearly_due'] ?? max(0, $rmTarget - $rmCollected));
                        @endphp

                        {{-- Target Row --}}
                        <tr class="rm-start row-target">
                            <td class="sr-col" rowspan="3">{{ $index + 1 }}</td>
                            <td class="rm-col" rowspan="3" title="{{ $rm['rm_name'] ?? '' }}">{{ $rm['rm_name'] ?? '' }}</td>
                            <td class="instru-col">Target</td>
                            @for ($m = 1; $m <= 12; $m++)
                                @php $mTarget = (float) ($rmMonths[$m]['target_amount'] ?? 0); @endphp
                                <td class="val-cell">{{ number_format($mTarget) }}</td>
                            @endfor
                            <td class="total-col val-cell">{{ number_format($rmTarget) }}</td>
                        </tr>

                        {{-- Collected Row --}}
                        <tr class="row-collected">
                            <td class="instru-col">Collected</td>
                            @for ($m = 1; $m <= 12; $m++)
                                @php $mCollected = (float) ($rmMonths[$m]['collected_amount'] ?? 0); @endphp
                                <td class="val-cell">{{ number_format($mCollected) }}</td>
                            @endfor
                            <td class="total-col val-cell">{{ number_format($rmCollected) }}</td>
                        </tr>

                        {{-- Remaining Row --}}
                        <tr class="row-remaining">
                            <td class="instru-col">Remaining</td>
                            @for ($m = 1; $m <= 12; $m++)
                                @php
                                    $mData = $rmMonths[$m] ?? [];
                                    $mTarget = (float) ($mData['target_amount'] ?? 0);
                                    $mCollected = (float) ($mData['collected_amount'] ?? 0);
                                    $mRemaining = (float) ($mData['due_amount'] ?? max(0, $mTarget - $mCollected));
                                @endphp
                                <td class="val-cell {{ $mRemaining > 0 ? 'due-cell' : 'clear-cell' }}">
                                    {{ number_format($mRemaining) }}
                                </td>
                            @endfor
                            <td class="total-col val-cell {{ $rmRemaining > 0 ? 'due-cell' : 'clear-cell' }}">
                                {{ number_format($rmRemaining) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="16" style="text-align: center; padding: 10px;">
                                <strong>No RM Records Found for {{ $year ?? now()->year }}</strong>
                            </td>
                        </tr>
                    @endforelse

                    @if ($totalRms > 0)
                        {{-- Grand Total: Target --}}
                        <tr class="total-row row-target">
                            <td colspan="2" rowspan="3" style="text-align: left; padding-left: 3px;">GRAND TOTAL</td>
                            <td class="instru-col">Target</td>
                            @for ($m = 1; $m <= 12; $m++)
                                <td>{{ number_format((float) ($monthSummary[$m]['target'] ?? 0)) }}</td>
                            @endfor
                            <td class="total-col">{{ number_format((float) $grandTarget) }}</td>
                        </tr>

                        {{-- Grand Total: Collected --}}
                        <tr class="total-row row-collected">
                            <td class="instru-col">Collected</td>
                            @for ($m = 1; $m <= 12; $m++)
                                <td>{{ number_format((float) ($monthSummary[$m]['paid'] ?? 0)) }}</td>
                            @endfor
                            <td class="total-col">{{ number_format((float) $grandCollected) }}</td>
                        </tr>

                        {{-- Grand Total: Remaining --}}
                        <tr class="total-row row-remaining">
                            <td class="instru-col">Remaining</td>
                            @for ($m = 1; $m <= 12; $m++)
                                @php
                                    $mt = (float) ($monthSummary[$m]['target'] ?? 0);
                                    $mc = (float) ($monthSummary[$m]['paid'] ?? 0);
                                    $mr = (float) ($monthSummary[$m]['due'] ?? max(0, $mt - $mc));
                                @endphp
                                <td class="{{ $mr > 0 ? 'due-cell' : 'clear-cell' }}">{{ number_format($mr) }}</td>
                            @endfor
                            <td class="total-col {{ $grandRemaining > 0 ? 'due-cell' : 'clear-cell' }}">
                                {{ number_format((float) $grandRemaining) }}
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </main>

    <footer>
        Thank you for using DSA. This is a system-generated report. Contact us : +91-7665629201
    </footer>
</body>

</html>