<?php

namespace App\Http\Controllers\api;

use App\Helper\Helper;
use App\Http\Controllers\Controller;
use App\Models\DopAccount;
use App\Models\DopAgent;
use App\Models\DopLot;
use App\Models\DopSyncBatch;

use App\Models\DopLotItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

use function Illuminate\Log\log;

class DopController extends Controller
{
    public function dopDashboard(Request $request)
    {
        $user = Auth::user();
        $agentId = $request->dop_agent_id;
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::now()->endOfMonth()->toDateString();

        $nextMonthStart = Carbon::now()->addMonth()->startOfMonth()->toDateString();
        $nextMonthEnd = Carbon::now()->addMonth()->endOfMonth()->toDateString();

        $comman = "status = 'Active' OR status = 'Hold' OR status = 'Completed'";
        $data = DopAccount::where('company_id', $user->company_id)
            ->where('agent_id', $agentId)
            ->selectRaw("
                    COUNT(id) as total_accounts,
                    COUNT(CASE WHEN {$comman} THEN 1 END) as total_portal_accounts,
                    SUM(CASE WHEN {$comman} THEN monthly_amount ELSE 0 END) as portfolio,

                    -- First Half Pending (Current Month: Start to End)
                    COUNT(CASE WHEN status = 'Active' AND collection_cycle = '1' AND next_due_date BETWEEN ? AND ? THEN 1 END) as f_pending_acc,
                    SUM(CASE WHEN status = 'Active' AND collection_cycle = '1' AND next_due_date BETWEEN ? AND ? THEN monthly_amount ELSE 0 END) as f_pending_amt,
                    
                    -- First Half Paid (Next Month: Start to End)
                    COUNT(CASE WHEN status = 'Active' AND collection_cycle = '1' AND next_due_date BETWEEN ? AND ? THEN 1 END) as f_paid_acc,
                    SUM(CASE WHEN status = 'Active' AND collection_cycle = '1' AND next_due_date BETWEEN ? AND ? THEN monthly_amount ELSE 0 END) as f_paid_amt,

                    -- Second Half Pending (Current Month: Start to End)
                    COUNT(CASE WHEN status = 'Active' AND collection_cycle = '2' AND next_due_date BETWEEN ? AND ? THEN 1 END) as s_pending_acc,
                    SUM(CASE WHEN status = 'Active' AND collection_cycle = '2' AND next_due_date BETWEEN ? AND ? THEN monthly_amount ELSE 0 END) as s_pending_amt,
                    
                    -- Second Half Paid (Next Month: Start to End)
                    COUNT(CASE WHEN status = 'Active' AND collection_cycle = '2' AND next_due_date BETWEEN ? AND ? THEN 1 END) as s_paid_acc,
                    SUM(CASE WHEN status = 'Active' AND collection_cycle = '2' AND next_due_date BETWEEN ? AND ? THEN monthly_amount ELSE 0 END) as s_paid_amt,

                    COUNT(CASE WHEN status = 'Active' AND defaulter_installment > 0 AND defaulter_installment > 0 THEN 1 END) as def_acc,
                    SUM(CASE WHEN status = 'Active' AND defaulter_installment > 0 AND defaulter_installment <= 3 THEN (monthly_amount * defaulter_installment) ELSE 0 END) as def_amt,

                    COUNT(CASE WHEN status = 'Active' AND defaulter_installment > 3 THEN 1 END) as freeze_acc,
                    SUM(CASE WHEN status = 'Active' AND defaulter_installment > 3 THEN (monthly_amount * defaulter_installment) ELSE 0 END) as freeze_amt,

                    COUNT(CASE WHEN status = 'Active' AND next_due_date > ? THEN 1 END) as advance_acc,
                    SUM(CASE WHEN status = 'Active' AND next_due_date > ? THEN monthly_amount ELSE 0 END) as advance_amt,

                    COUNT(CASE WHEN status = 'Active' AND account_opening_date >= ? THEN 1 END) as new_acc,
                    SUM(CASE WHEN status = 'Active' AND account_opening_date >= ? THEN monthly_amount ELSE 0 END) as new_amt,
                    
                    COUNT(CASE WHEN {$comman} THEN 1 END) as status_active,
                    COUNT(CASE WHEN status = 'Hold' THEN 1 END) as status_hold,
                    COUNT(CASE WHEN status = 'Completed' THEN 1 END) as status_completed,
                    COUNT(CASE WHEN status = 'Matured' THEN 1 END) as status_matured,
                    COUNT(CASE WHEN status = 'Pre-Matured' THEN 1 END) as status_prematured
                ", [
                // f_pending (Current Month)
                $startOfMonth,
                $endOfMonth,
                $startOfMonth,
                $endOfMonth,

                // f_paid (Next Month)
                $nextMonthStart,
                $nextMonthEnd,
                $nextMonthStart,
                $nextMonthEnd,

                // s_pending (Current Month)
                $startOfMonth,
                $endOfMonth,
                $startOfMonth,
                $endOfMonth,

                // s_paid (Next Month)
                $nextMonthStart,
                $nextMonthEnd,
                $nextMonthStart,
                $nextMonthEnd,

                // advance_acc & advance_amt (> Next Month End or > Current Month End depending on logic, keeping your reference boundary)
                $nextMonthEnd,
                $nextMonthEnd,

                // new_acc & new_amt
                $startOfMonth,
                $startOfMonth
            ])
            ->first();

        $data =  [
            'totalAccounts' => number_format($data->total_portal_accounts ?? 0),
            'portfolio' => (int)$data->portfolio ?? 0,
            'firstHalf' => [
                'pendingAccount' => (string) ($data->f_pending_acc ?? 0),
                'pendingAmount' => (int)$data->f_pending_amt ?? 0,
                'paidAccount' => (string) ($data->f_paid_acc ?? 0),
                'paidAmount' => (int)$data->f_paid_amt ?? 0,
            ],
            'secondHalf' => [
                'pendingAccount' => (string) ($data->s_pending_acc ?? 0),
                'pendingAmount' => (int)$data->s_pending_amt ?? 0,
                'paidAccount' => (string) ($data->s_paid_acc ?? 0),
                'paidAmount' => (int)$data->s_paid_amt ?? 0,
            ],
            'defaulter' => [
                'account' => (string) ($data->def_acc ?? 0),
                'amount' => (int)$data->def_amt ?? 0,
            ],
            'freeze' => [
                'account' => (string) ($data->freeze_acc ?? 0),
                'amount' => (int)$data->freeze_amt ?? 0,
            ],
            'advancePaid' => [
                'account' => (string) ($data->advance_acc ?? 0),
                'amount' => (int)$data->advance_amt ?? 0,
            ],
            'newAccounts' => [
                'account' => (string) ($data->new_acc ?? 0),
                'amount' => (int)$data->new_amt ?? 0,
            ],
            'statusCounts' => [
                'active' => (string) ($data->status_active ?? 0),
                'hold' => (string) ($data->status_hold ?? 0),
                'completed' => (string) ($data->status_completed ?? 0),
                'matured' => (string) ($data->status_matured ?? 0),
                'preMatured' => (string) ($data->status_prematured ?? 0),
            ],
        ];

        Helper::sendResponse('Dop Dashboard Data', 1, $data);
    }

    public function getDopAccounts(Request $request)
    {

        // Decode filter safely
        $filter = json_decode($request->filter, true) ?? [];
        $user = Auth::user();
        $generatedlotNo = $lotSequence = 0;


        // Base query for stats (scoped by company and agent if provided)
        $statsQuery = DopAccount::where('company_id', $user->company_id);
        if (!empty($request->dop_agent_id)) {
            $statsQuery->where('agent_id', $request->dop_agent_id);
            if ($request?->is_generate_lot_no) {
                $year = now()->year;
                $lastLot = DopLot::whereYear('lot_date', $year)
                    ->where('agent_id', $request->dop_agent_id)
                    ->latest('id')
                    ->first();

                Log::info($lastLot);
                if ($lastLot) {
                    preg_match('/LOT-\d{4}-(\d+)/', $lastLot->lot_number, $match);
                    $lotSequence = isset($match[1])
                        ? (int) $match[1] + 1
                        : 1;
                } else {
                    $lotSequence = 1;
                }

                $generatedlotNo = sprintf(
                    'LOT-%d-%04d',
                    $year,
                    $lotSequence
                );
            }
        }

        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::now()->endOfMonth()->toDateString();
        $nextMonthStart = Carbon::now()->addMonth()->startOfMonth()->toDateString();
        $nextMonthEnd = Carbon::now()->addMonth()->endOfMonth()->toDateString();

        // Main Accounts Query
        $accountsQuery = DopAccount::where('company_id', $user->company_id)
            ->when(!empty($request->dop_agent_id), function ($query) use ($request) {
                $query->where('agent_id', $request->dop_agent_id);
            })
            ->when(data_get($filter, 'search'), function ($query) use ($filter) {
                $searchTerm = $filter['search'];
                $query->where(function ($q) use ($searchTerm) {
                    $q->where('account_name', 'like', "%{$searchTerm}%")
                        ->orWhere('short_code', 'like', "%{$searchTerm}%")
                        ->orWhere('account_no', 'like', "%{$searchTerm}%");
                });
            })
            // Fixed filter keys to match frontend payloads (lowercase / underscored)
            ->when(data_get($filter, 'selectedFilter') === 'defaulter', function ($query) {
                $query->where('defaulter_installment', '>', 0);
            })
            ->when(data_get($filter, 'selectedFilter') === 'near-to-hold', function ($query) {
                $query->where('defaulter_installment', '>', 3);
            })
            ->when(data_get($filter, 'selectedFilter') === 'advance-paid', function ($query) use ($nextMonthEnd) {
                $query->where('status', 'Active')
                    ->where('next_due_date', '>', $nextMonthEnd);
            })
            ->when(data_get($filter, 'selectedFilter') === 'newly_added', function ($query) {
                $query->whereBetween('account_opening_date', [
                    Carbon::now()->subMonths(3)->startOfMonth(),
                    Carbon::now()->endOfMonth(),
                ]);
            })
            ->when(data_get($filter, 'selectedFilter') === 'f_pending', function ($query) use ($startOfMonth, $endOfMonth) {
                $query->where('status', 'Active')
                    ->where('collection_cycle', '1')
                    ->whereBetween('next_due_date', [$startOfMonth, $endOfMonth]);
            })
            ->when(data_get($filter, 'selectedFilter') === 'f_paid', function ($query) use ($nextMonthStart, $nextMonthEnd) {
                $query->where('status', 'Active')
                    ->where('collection_cycle', '1')
                    ->whereBetween('next_due_date', [$nextMonthStart, $nextMonthEnd]);
            })
            ->when(data_get($filter, 'selectedFilter') === 's_pending', function ($query) use ($startOfMonth, $endOfMonth) {
                $query->where('status', 'Active')
                    ->where('collection_cycle', '2')
                    ->whereBetween('next_due_date', [$startOfMonth, $endOfMonth]);
            })
            ->when(data_get($filter, 'selectedFilter') === 's_paid', function ($query) use ($nextMonthStart, $nextMonthEnd) {
                $query->where('status', 'Active')
                    ->where('collection_cycle', '2')
                    ->whereBetween('next_due_date', [$nextMonthStart, $nextMonthEnd]);
            })
            ->when(data_get($filter, 'selectedFilter') === 'near_maturity', function ($query) {
                $query->whereBetween('maturity_date', [
                    today(),
                    today()->addMonths(3)
                ])->where('status', 'Active');
            })
            ->when(data_get($filter, 'selectedFilter') === 'hold', function ($query) {
                $query->where('status', 'Hold');
            })
            ->when(data_get($filter, 'selectedFilter') === 'completed', function ($query) {
                $query->where('status', 'Completed');
            })
            ->when(data_get($filter, 'selectedFilter') === 'pre-matured', function ($query) {
                $query->where('status', 'Pre-Matured');
            })
            ->when(data_get($filter, 'selectedFilter') === 'matured', function ($query) {
                $query->where('status', 'Matured');
            });

        if ($request->type == 'list') {
            $accountsQuery->select('id', 'agent_id', 'account_no', 'account_name', 'monthly_amount', 'short_code', 'defaulter_installment');

            $accountsCollection = $accountsQuery->get();

            $data['accounts_by_acc_no'] = $accountsCollection->keyBy('account_no');
            $data['accounts_by_short_code'] = $accountsCollection->keyBy('short_code')->toArray();
            return Helper::sendResponse('Accounts List', 1, $data);
        } else {
            $accounts = $request->type == 'all'  ? $accountsQuery->get() : $accountsQuery->paginate(10);
            return Helper::sendResponse('Accounts List', 1, $accounts, ['generated_lot_no' => $generatedlotNo, 'lotSequence' => $lotSequence]);
        }
    }

    public function lots(Request $request)
    {

        $user = Auth::user();
        $filterInput = $request->input('filter', []);
        $filter = is_string($filterInput)
            ? (json_decode($filterInput, true) ?? [])
            : (is_array($filterInput) ? $filterInput : []);

        $lots = DopLot::with('items')
            ->where('company_id', $user->company_id)
            ->when($request->dop_agent_id !== '', function ($query) use ($request) {
                $query->where('agent_id', $request->dop_agent_id);
            })
            ->when($request->status !== 'all', function ($query) use ($request) {
                $query->where('status', $request->status);
            })
            ->when(data_get($filter, 'month'), function ($query) use ($filter) {
                $query->whereMonth('created_at', $filter['month']);
            })
            ->when(data_get($filter, 'year'), function ($query) use ($filter) {
                $query->whereYear('created_at', $filter['year']);
            })
            ->latest()
            ->paginate(10);
        return Helper::sendResponse('Lots Listing', 1, $lots);
    }

    public function lotsCreation(Request $request)
    {

        $dopAgentId = $request->dop_agent_id;
        $lots = $request->lots;
        $user = Auth::user();
        try {
            DB::transaction(function () use ($lots, $user, $dopAgentId) {
                foreach ($lots as $lot) {
                    $savedLot = DopLot::create([
                        'company_id'      => $user->company_id,
                        'agent_id'        => $dopAgentId,
                        'lot_number'      => $lot['lot_no'],
                        'lot_date'        => $lot['lot_date'] ?? date('Y-m-d'),
                        'lot_remark'      => $lot['lot_remark'] ?? null,

                        'total_accounts'  => count($lot['accounts']),
                        'total_amount'    => $lot['total_amount'],
                        'defaulter_amount'    => $lot['total_defaulter_amount'],
                        'rebate_amount'    => $lot['total_rebate_amount'],
                        'status'      => 'Draft',
                    ]);
                    $items = [];

                    foreach ($lot['accounts'] as $account) {
                        $items[] = [
                            'lot_id'         => $savedLot->id,
                            'account_id'     => $account['id'],
                            'account_number' => $account['account_no'],
                            'customer_name'  => $account['account_name'],
                            'aslaas_no'      => $account['aslaas_no'],
                            'installment'    => $account['installments'],
                            'defaulter_fee'  => $account['defaulter_fee'] ?? 0,
                            'rebate_amount'  => $account['rebate_amount'] ?? 0,
                            'amount'         => $account['monthly_amount'] * $account['installments'],
                            'is_synced'      => false,
                            'created_at'     => now(),
                            'updated_at'     => now(),
                        ];
                    }
                    DopLotItem::insert($items);
                }
            });
            Helper::sendResponse("Lot Successfully create");
        } catch (\Throwable $th) {
            Log::info($th->getMessage());
            Helper::sendResponse("Something went wrong", 0);
        }
    }

    public function deleteLot(Request $request) {}

    public function generateBatchNo(Request $request)
    {
        $batch = DopSyncBatch::where('company_id', $request->company_id)
            ->where('agent_id', $request->agent_key)
            ->whereNull('completed_at')
            ->latest()
            ->first();

        if (!$batch) {
            $batch = DopSyncBatch::create([
                'company_id' => $request->company_id,
                'agent_id'   => $request->agent_key,
                'batch_no'   => DopSyncBatch::generateBatchNo(),
                'started_at' => now(),
            ]);
        }


        $lots = DopLot::where('company_id', $request->company_id)
            ->where('agent_id', $request->agent_key)
            ->where('status', 'Draft')
            ->update(['batch_id' => $batch->id]);

        Helper::sendResponse("Batch Generate Successful", 1, $batch);
    }

    public function syncUpdatedAslaasNo(Request $request)
    {
        $validated = $request->validate([
            'agent_mid' => ['required', 'string'],
            'batch_id' => ['nullable'],
            'updated_records' => ['required', 'array'],
            'updated_records.*.account_no' => ['required', 'string'],
            'updated_records.*.aslaas_no' => ['nullable', 'string'],
        ]);

        $decodedAgentValue = base64_decode($validated['agent_mid'], true);

        if ($decodedAgentValue === false || $decodedAgentValue === '') {
            Helper::sendResponse('Invalid Agent.', 422);
        }

        $agentId = is_numeric($decodedAgentValue)
            ? (int) $decodedAgentValue
            : DopAgent::query()
            ->where('dop_id', $decodedAgentValue)
            ->value('id');

        if (! $agentId) {
            Helper::sendResponse('Agent not found for provided agent_mid.');
        }

        $records = collect($validated['updated_records'])
            ->keyBy('account_no');

        $accountNumbers = $records->keys()->all();

        if (empty($accountNumbers)) {
            Helper::sendResponse('Not Account found', 1, [
                'updated_count' => 0,
                'matched_count' => 0,
            ]);
        }
        $updatedCount = 0;
        $matchedCount = 0;

        DB::transaction(function () use ($agentId, $accountNumbers, $records, &$updatedCount, &$matchedCount) {
            $accounts = DopAccount::query()
                ->where('agent_id', $agentId)
                ->whereIn('account_no', $accountNumbers)
                ->lockForUpdate()
                ->get();

            $matchedCount = $accounts->count();

            foreach ($accounts as $account) {
                $incoming = $records->get($account->account_no);
                if (! $incoming) {
                    continue;
                }

                $newAslaasNo = isset($incoming['aslaas_no'])
                    ? trim((string) $incoming['aslaas_no'])
                    : null;

                if ($account->aslaas_no !== $newAslaasNo) {
                    $account->update([
                        'aslaas_no' => $newAslaasNo,
                    ]);
                    $updatedCount++;
                }
            }
        });

        Helper::sendResponse('Update successfull', 1, [
            'matched_count' => $matchedCount,
            'updated_count' => $updatedCount,
        ]);
    }

    public function allLotSuccessfullyLinked(Request $request)
    {
        Log::info($request->all());
    }
}
