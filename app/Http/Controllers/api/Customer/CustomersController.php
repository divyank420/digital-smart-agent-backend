<?php

namespace App\Http\Controllers\api\Customer;

use App\Helper\Helper;
use App\Http\Controllers\Controller;
use App\Models\DopAccount;
use App\Models\FcmToken;
use App\Models\RmUpiCollectionRequest;
use App\Models\SavingRm;
use App\Models\SavingRmEntries;
use App\Models\User;
use App\Services\FcmTokenService;
use App\Services\RmPaymentSummaryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CustomersController extends Controller
{

    public $user;

    public function __construct()
    {
        $this->user = Auth::guard('customer')->user();
    }

    public function dashboard(Request $request)
    {
        $customerId = $this->user->id;
        $rmAccounts = SavingRm::where('customer_id', $this->user->id)->get();
        $rmIds = $rmAccounts->pluck('id');
        //Helper::pushNotification($this->user,'Hello',"tetse");

        $latestEntriesByRm = SavingRmEntries::whereIn('rm_id', $rmIds)
            ->orderByDesc('payment_year')
            ->orderByDesc('payment_month')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get()
            ->unique('rm_id')
            ->keyBy('rm_id');

        $totalsByRm = SavingRmEntries::whereIn('rm_id', $rmIds)
            ->select('rm_id', DB::raw('SUM(amount) as total_deposit_amount'))
            ->groupBy('rm_id')
            ->pluck('total_deposit_amount', 'rm_id');

        $accountsSummary = $rmAccounts->map(function (SavingRm $rm) use ($totalsByRm, $latestEntriesByRm) {
            $totalDeposit = (float) ($totalsByRm[$rm->id] ?? 0);
            $latestEntry  = $latestEntriesByRm->get($rm->id);

            $defaulterInfo = $this->calculateDefaulterDetails($rm, $latestEntry);

            return [
                'rm_id'              => $rm->id,
                'name'               => $rm->name,
                'rm_code'            => $rm->rm_code,
                'account_type'       => $rm->account_type,
                'monthly_amount'     => (int) $rm->monthly_amount,
                'installment_amount' => (int) $rm->installment_amount,
                'opening_balance'    => (float) $rm->opening_balance,
                'total_deposit'      => $totalDeposit,
                'status'             => $rm->status,
                'last_entry'         => $latestEntry ? [
                    'id'           => $latestEntry->id,
                    'amount'       => (float) $latestEntry->amount,
                    'payment_month' => (int) $latestEntry->payment_month,
                    'payment_year' => (int) $latestEntry->payment_year,
                    'entry_date'   => $latestEntry->entry_date,
                ] : null,
                'is_defaulter'       => $defaulterInfo['is_defaulter'],
                'missed_months'      => $defaulterInfo['missed_months'],
                'defaulter_fee'      => $defaulterInfo['defaulter_fee'],
            ];
        })->values();

        $overallTotalDeposit = $accountsSummary->sum('total_deposit');
        $totalDefaulterFee   = $accountsSummary->sum('defaulter_fee');
        $recentEntries = SavingRmEntries::with([
            'RmDetail' => function ($q) {
                $q->select('id', 'name', 'rm_code', 'account_type', 'status');
            },
            'Agent:id,username,name',
        ])
            ->whereIn('rm_id', $rmIds)
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get();
        $dopAccounts = DopAccount::where('customer_id', $customerId)->get();

        $data = [
            'total_deposit_amount' => $overallTotalDeposit,
            'total_defaulter_fee'  => $totalDefaulterFee,
            'accounts_total'       => $accountsSummary,
            'recent_entries'       => $recentEntries,
            'dop_accounts'         => $dopAccounts,
        ];

        return Helper::sendResponse("Dashboard Data", 1, $data);
    }
    private function calculateDefaulterDetails(
        SavingRm $rm,
        ?SavingRmEntries $latestEntry,
        string $feeMode = 'compound_rate', // 'compound_rate' | 'doubling' | 'dop_linear'
        float $monthlyPenaltyRatePercent = 1.0 // e.g., 1% per month for 'compound_rate' or DOP ₹1/₹100
    ): array {
        $now = Carbon::now();
        $currentIndex = ($now->year * 12) + $now->month;

        // 1. Identify last paid period from latest entry
        if ($latestEntry && !empty($latestEntry->payment_year) && !empty($latestEntry->payment_month)) {
            $lastYear  = (int) $latestEntry->payment_year;
            $lastMonth = (int) $latestEntry->payment_month;
        } elseif ($latestEntry && !empty($latestEntry->entry_date)) {
            $entryDate = Carbon::parse($latestEntry->entry_date);
            $lastYear  = $entryDate->year;
            $lastMonth = $entryDate->month;
        } else {
            $lastYear  = (int) ($rm->opening_year ?: $now->year);
            $lastMonth = (int) ($rm->opening_month ?: $now->month);
        }

        $lastPaidIndex = ($lastYear * 12) + $lastMonth;

        // Prior missed months before the current month
        $missedMonths = max(0, ($currentIndex - $lastPaidIndex) - 1);

        $installment = (float) ($rm->installment_amount ?: $rm->monthly_amount);
        $defaulterFee = 0.0;
        $monthlyBreakdown = [];

        if ($missedMonths > 0 && $installment > 0) {
            $baseFee = ($installment / 100) * $monthlyPenaltyRatePercent; // e.g. ₹1 per ₹100

            // Loop through each missed installment:
            // Installment 1 (oldest) has been overdue for $missedMonths months,
            // Installment 2 for ($missedMonths - 1) months, ..., newest for 1 month.
            for ($i = 0; $i < $missedMonths; $i++) {
                $monthsOverdue = $missedMonths - $i;

                $feeForThisInstallment = match ($feeMode) {
                    // Option A: True compound interest on each missed installment over $monthsOverdue
                    // Installment * ((1 + r)^monthsOverdue - 1)
                    'compound_rate' => $installment * (pow(1 + ($monthlyPenaltyRatePercent / 100), $monthsOverdue) - 1),

                    // Option B: Doubling progression per overdue month (1, 2, 4, 8...)
                    // $baseFee * 2^(monthsOverdue - 1)
                    'doubling' => $baseFee * pow(2, $monthsOverdue - 1),

                    // Option C: Standard India Post DOP cumulative rule (₹1 per ₹100 * monthsOverdue)
                    default => $baseFee * $monthsOverdue,
                };

                $defaulterFee += $feeForThisInstallment;

                $monthlyBreakdown[] = [
                    'installment_no' => $i + 1,
                    'months_overdue' => $monthsOverdue,
                    'fee'            => round($feeForThisInstallment, 2),
                ];
            }
        }

        // Round to nearest rupee (DOP standard) or keep 2 decimals if preferred
        $roundedFee = (int) round($defaulterFee, 0, PHP_ROUND_HALF_UP);

        return [
            'is_defaulter'      => $missedMonths > 0,
            'is_discontinued'   => $missedMonths > 4,
            'missed_months'     => $missedMonths,
            'defaulter_fee'     => $roundedFee,
            'fee_breakdown'     => $monthlyBreakdown,
        ];
    }

    public function getRmAccounts(Request $request)
    {
        $rms = SavingRm::where('customer_id', $request->customer_key);
        if (isset($request->search) && !empty($request->search)) {
            $rms = $rms->where('name', 'LIKE', '%' . $request->search . '%');
        }
        $rms = $rms->get();
        $summaries = app(RmPaymentSummaryService::class)
            ->getSummary($rms->pluck('id')->toArray(), true);
        $data = $rms->map(function ($rm) use ($summaries) {
            $arr = [
                'id' => $rm->id,
                'company_id' => $rm->company_id,
                'rm_code' => $rm->rm_code,
                'name' => $rm->name,
                'account_type' => $rm->account_type,
                'monthly_amount' => $rm->monthly_amount,
                'installment_amount' => $rm->monthly_amount,
                'opening_month' => $rm->opening_month,
                'opening_year' => $rm->opening_year,
                'opening_balance' => $rm->opening_balance,
                'status' => $rm->status,
            ];
            return array_merge($arr, $summaries[$rm->id] ?? []);
        });

        Helper::sendResponse('Rm Accounts', 1, $data);
    }

    public function getRmDetail(Request $request)
    {
        $request->validate(['rm_id' => 'required|integer']);

        $rm = SavingRm::with('company')->where('id', $request->rm_id)->first();

        if (!$rm) {
            return Helper::sendResponse('RM account not found', 0, null);
        }

        $latestEntryModel = SavingRmEntries::where('rm_id', $rm->id)
            ->orderByDesc('payment_year')
            ->orderByDesc('payment_month')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->first();

        $lastEntry = Helper::getLastEntry($rm->id);

        $defaulterInfo = $this->calculateDefaulterDetails($rm, $latestEntryModel);

        $data = [
            'rm_data'         => $rm,
            'payment_summary' => $lastEntry,
            'defaulter_info'  => $defaulterInfo,
        ];

        return Helper::sendResponse('Rm Detail', 1, $data);
    }

    public function getRmEntries(Request $request)
    {
        Log::info($request->all());
        $query = SavingRmEntries::query()
            ->with([
                'Agent',
            ]);

        if ($request->filled('rm_id')) {
            $query->where('rm_id', $request->rm_id);
        }
        if ($request->filled('amount_type')) {
            $query->where('amount_type', $request->amount_type);
        }


        $entries = $query->orderBy('entry_date', 'desc')->paginate(20);

        // Transform paginated items in place so pagination metadata stays intact
        $entries->getCollection()->transform(function (SavingRmEntries $entry) {
            return $entry->formatData();
        });


        return Helper::sendResponse("Deposits Entries", 1, $entries);
    }

    public function createCollectionRequest(Request $request)
    {

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'rm_id'       => ['required', 'integer', 'exists:saving_rms,id'],
            'upi_id'      => ['required', 'string', 'max:255'],
            'amount'      => ['required', 'numeric', 'min:0.01'],
            'screenshot'  => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $rm = SavingRm::findOrFail($validated['rm_id']);

        $screenshotPath = $request->hasFile('screenshot')
            ? $request->file('screenshot')->store('upi-collection-screenshots', 'public')
            : null;

        // 1. Create the record FIRST
        $collectionRequest = RmUpiCollectionRequest::create([
            'company_id'      => $rm->company_id,
            'customer_id'     => $rm->customer_id ?? $validated['customer_id'],
            'rm_id'           => $rm->id,
            'amount'          => $validated['amount'],
            'payee_upi_id'    => $validated['upi_id'],
            'screenshot_path' => $screenshotPath,
        ]);

        $userIds = User::where('company_id', $rm->company_id)->pluck('id');

        $tokens = FcmToken::where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $userIds)
            ->pluck('token')
            ->toArray();

        // 3. Send notification safely with stringified data payload
        if (!empty($tokens)) {
            try {
                $formattedAmount = number_format((int) $validated['amount']);
                $title = 'New UPI Collection Request';
                $body = "{$rm->name} raised a new collection request of ₹{$formattedAmount}.";

                $notificationData = [
                    'type'                  => 'upi_collection_request',
                    'collection_request_id' => (string) $collectionRequest->id,
                    'rm_id'                 => (string) $rm->id,
                    'amount'                => (string) $validated['amount'],
                ];

                app(FcmTokenService::class)->sendToModel(
                    $tokens,
                    $title,
                    $body,
                    $notificationData
                );
            } catch (\Throwable $e) {
                Log::error('FCM send failed for collection request #' . $collectionRequest->id, [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $data = $collectionRequest->load(['savingRm', 'savingCustomer', 'savingCompany']);

        return Helper::sendResponse('Collection request created successfully.', 1, $data);
    }

    public function getCustomerCollectionRequests(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $requests = RmUpiCollectionRequest::query()
            ->with(['savingRm', 'savingCustomer', 'savingCompany'])
            ->when(!empty($validated['company_id']), function ($query) use ($validated) {
                $query->where('company_id', $validated['company_id']);
            })
            ->when(!empty($validated['customer_id']), function ($query) use ($validated) {
                $query->where('customer_id', $validated['customer_id']);
            })
            ->when(!empty($validated['rm_id']), function ($query) use ($validated) {
                $query->where('rm_id', $validated['rm_id']);
            })
            ->when(!empty($validated['status']), function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->latest()
            ->paginate($validated['per_page'] ?? 15);

        // Attach full accessible URL for each screenshot
        $requests->getCollection()->transform(function ($item) {
            $item->screenshot_url = $item->screenshot_path
                ? Storage::disk('public')->url($item->screenshot_path)
                : null;

            return $item;
        });

        Helper::sendResponse('Collection requests fetched successfully.', 1, $requests);
    }
}
