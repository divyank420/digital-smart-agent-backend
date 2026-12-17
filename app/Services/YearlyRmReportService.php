<?php

namespace App\Services;

use App\Models\SavingRm;
use App\Models\SavingRmEntries;

class YearlyRmReportService
{
    public function generate(int $companyId, ?int $year = null, int $chunkSize = 100): array
    {
        $year = $year ?? (int) now()->year;

        // 1. Aggregate entries for the year in a single grouped query
        // Note: add ->where('entry_type', '...') if your entries include non-collection types
        $entryRows = SavingRmEntries::query()
            ->selectRaw('rm_id, payment_month, SUM(amount) as total_amount')
            ->where('company_id', $companyId)
            ->where('payment_year', $year)
            ->groupBy('rm_id', 'payment_month')
            ->get();

        $entriesMap = [];
        foreach ($entryRows as $row) {
            $entriesMap[(int) $row->rm_id][(int) $row->payment_month] = (float) $row->total_amount;
        }

        // 2. Initialize grand & monthly totals across all chunks
        $grandTarget = 0;
        $grandCollected = 0;
        $grandDue = 0;
        $totalRms = 0;

        $monthlyTotals = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyTotals[$m] = [
                'target' => 0,
                'paid' => 0,
                'due' => 0,
            ];
        }

        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        $rows = [];

        // 3. Process RMs in chunks to lower peak memory usage
        SavingRm::query()
            ->select(['id', 'company_id', 'name', 'rm_code', 'monthly_amount'])
            ->where('company_id', $companyId)
            ->where('account_type','daily')
            ->orderBy('id')
            ->with([
                'monthlyAmountHistory' => function ($q) {
                    $q->select(['id', 'rm_id', 'monthly_amount', 'effective_year', 'effective_month', 'status'])
                        ->where('status', 1)
                        ->orderBy('effective_year')
                        ->orderBy('effective_month')
                        ->orderBy('id');
                },
            ])
            ->chunk($chunkSize, function ($rms) use (
                $year,
                $entriesMap,
                $monthNames,
                &$rows,
                &$totalRms,
                &$grandTarget,
                &$grandCollected,
                &$grandDue,
                &$monthlyTotals
            ) {
                foreach ($rms as $rm) {
                    $totalRms++;
                    $rmId = (int) $rm->id;
                    $fallbackAmount = (int) ($rm->getRawOriginal('monthly_amount') ?? 0);
                    $rmEntries = $entriesMap[$rmId] ?? [];

                    $historyList = [];
                    foreach ($rm->monthlyAmountHistory as $h) {
                        if ($h->monthly_amount !== null) {
                            $historyList[] = [
                                'key' => ((int) $h->effective_year * 100) + (int) $h->effective_month,
                                'amount' => (int) $h->monthly_amount,
                            ];
                        }
                    }

                    $historyCount = count($historyList);
                    $historyIdx = 0;
                    $currentTarget = $fallbackAmount;

                    $months = [];
                    $yearlyTarget = 0;
                    $yearlyCollected = 0;
                    $yearlyDue = 0;

                    for ($month = 1; $month <= 12; $month++) {
                        $targetKey = ($year * 100) + $month;

                        while ($historyIdx < $historyCount && $historyList[$historyIdx]['key'] <= $targetKey) {
                            $currentTarget = $historyList[$historyIdx]['amount'];
                            $historyIdx++;
                        }

                        $collected = $rmEntries[$month] ?? 0.0;
                        $due = max(0, $currentTarget - $collected);

                        $yearlyTarget += $currentTarget;
                        $yearlyCollected += $collected;
                        $yearlyDue += $due;

                        $monthlyTotals[$month]['target'] += $currentTarget;
                        $monthlyTotals[$month]['paid'] += $collected;
                        $monthlyTotals[$month]['due'] += $due;

                        $months[$month] = [
                            'month' => $month,
                            'month_name' => $monthNames[$month],
                            'target_amount' => $currentTarget,
                            'collected_amount' => $collected,
                            'due_amount' => $due,
                        ];
                    }

                    $grandTarget += $yearlyTarget;
                    $grandCollected += $yearlyCollected;
                    $grandDue += $yearlyDue;

                    $rows[] = [
                        'rm_id' => $rmId,
                        'rm_code' => $rm->rm_code,
                        'rm_name' => $rm->name,
                        'year' => $year,
                        'months' => $months,
                        'yearly_target' => $yearlyTarget,
                        'yearly_collected' => $yearlyCollected,
                        'yearly_due' => $yearlyDue,
                        'yearly_variance' => $yearlyCollected - $yearlyTarget,
                    ];
                }
            });

        return [
            'rows' => $rows,
            'monthly_totals' => $monthlyTotals,
            'grand_target' => $grandTarget,
            'grand_collected' => $grandCollected,
            'grand_due' => $grandDue,
            'total_rms' => $totalRms,
        ];
    }
}