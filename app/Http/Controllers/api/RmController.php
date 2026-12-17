<?php

namespace App\Http\Controllers\api;

use App\Helper\Helper;
use App\Http\Controllers\Controller;
use App\Models\RmMonthlyAmountHistory;
use App\Models\SavingExpenses;
use App\Models\SavingRm;
use App\Models\SavingCustomer;
use App\Models\SavingRmEntries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

class RmController extends Controller
{
    public function newRm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id'        => 'required',
            'name'               => 'required',
            'account_type'       => 'required',
            'monthly_amount'     => 'required|integer',
            'installment_amount' => 'required|integer',
            'opening_month'     => 'required|integer',
            'opening_year' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return Helper::sendResponse(Helper::ValidationSet($validator->errors()), 422);
        }
        DB::beginTransaction();

        try {
            $user = Auth::user();
            $name = ucwords(trim($request->name, ''));
            $existRm = SavingRm::where([
                'name' => $name,
                'company_id' => $user->company_id,
                'customer_id' => $request->customer_id,
            ])->first();

            $status = 0;
            if (!$existRm) {
                $rmData = SavingRm::create([
                    'name'               => $name,
                    'company_id'         => $user->company_id,
                    'customer_id'        => $request->customer_id,
                    'account_type'       => $request->account_type,
                    'monthly_amount'     => $request->monthly_amount,
                    'installment_amount' => $request->installment_amount,
                    'opening_month'      => $request->opening_month ?? date('m'),
                    'opening_year'       => $request->opening_year ?? date('Y'),
                    'opening_balance'    => $request->opening_balance ?? 0,
                    'status'             => 1
                ]);

                $rmData->rm_code = 'RM-' . str_pad($rmData->id, 6, "0", STR_PAD_LEFT);
                $rmData->save();
                if (isset($request->opening_month) && isset($request->opening_year) && (isset($request->opening_balance) && $request->opening_balance > 0)) {
                    SavingRmEntries::create([
                        'company_id'         => $user->company_id,
                        'user_id'            => $user->id,
                        'rm_id'              => $rmData->id,
                        'amount'             => $request->opening_balance,
                        'payment_month'      => $request->opening_month,
                        'payment_year'       => $request->opening_year,
                        'entry_date'         => date('Y-m-d'),
                    ]);
                }
                $message = 'RM Successfully Added';
                $status = 1;
            } else {
                $message = "RM already exist";
            }

            DB::commit();
            return Helper::sendResponse($message, $status);
        } catch (\Throwable $th) {
            DB::rollback();
            return Helper::sendResponse($th->getMessage(), 500);
        }
    }

    public function rmDetail(Request $request)
    {
        $company_id = Auth::user()->company_id;
        $validator = Validator::make($request->all(), [
            'rm_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            $error = Helper::ValidationSet($validator->errors());
        }
        $rmData = SavingRm::with('customer')->where(['id' => $request->rm_id, 'company_id' => $company_id])->first();
        if (!empty($rmData)) {
            Helper::sendResponse("Rm Detail", 1, $rmData);
        }
        Helper::sendResponse("No Rm Found", 0);
    }

    public function editRm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'rm_id' => 'required|integer',
            'name' => 'required',
            'opening_month' => 'required|integer',
            'opening_year' => 'required|integer',
            'account_type' => 'required',
        ]);

        if ($validator->fails()) {
            $error = Helper::ValidationSet($validator->errors());
        }

        /* Customer Detail Save */
        $rmData = SavingRm::find($request->rm_id);

        // $rmData->name = $request->name;
        // $rmData->customer_id = $request->customer_id;
        // $rmData->account_type = $request->account_type;
        // $rmData->opening_balance = $request->opening_balance;
        // $rmData->opening_month = $request->opening_month;
        // $rmData->opening_year = $request->opening_year;
        
        if ((int) $request->input('status') === 2) {
            if (is_null($rmData->maturity_at)) {
                $rmData->maturity_at = now();
            }
        } else {
            $rmData->maturity_at = null;
        }

        $rmData->fill($request->all());
        if ($rmData->save()) {
            Helper::sendResponse("Update rm detail Successfully", 1);
        }
    }
    public function deleteRm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            $error = Helper::ValidationSet($validator->errors());
        }
        $rmData = SavingRm::find($request->id);
        if (!empty($rmData)) {
            if (File::exists(public_path('rm/qrcodes/' . $rmData->qr_code))) {
                File::delete(public_path('rm/qrcodes/' . $rmData->qr_code));
            }
            //$rmData->forceDelete();
            $rmData->delete();
        }
        Helper::sendResponse("Rm Successfully Deleted", 1);
    }
    public function getRmList(Request $request)
    {

        try {
            $type = $request->type ?? 'daily';
            $user = Auth::user();
            $rmList = SavingRm::with('customer')->orderBy('name', 'ASC');
            if (!empty($request->type)) {
                $rmList = $rmList->where(['account_type' => $type]);
            }
            if (isset($request->search)) {
                $rmList = $rmList->whereHas('customer', function ($query) use ($request) {
                    $query->where('name', 'LIKE', '%' . $request->search . '%');
                });
            }
            $rmList = $rmList->where('company_id', $user->company_id);
            $totalPage = 0;
            if (isset($request->fetch_from) && !empty($request->fetch_from)) {
                if (isset($request->page) && !empty($request->page)) {
                }
                $rmList = $rmList->paginate('15');
                $totalPage = $rmList->lastPage();
                $rmList = $rmList->map(function ($rmList) {
                    return $rmList->formatData();
                });
            } else {
                $rmList = $rmList->get();
                $rmList = $rmList->map->formatData();
            }
            Helper::sendResponse("Rm List", 1, $rmList, ['totalPage' => $totalPage]);
        } catch (\Throwable $th) {
            dd($th->getMessage());
            Helper::sendResponse($th->getMessage());
        }
    }
    public function getEntriesList(Request $request)
    {
        $requestData = $request->all();
        try {
            $user = Auth::user();
            $currentDate = date('Y-m-d');
            $entry_date = $currentDate;
            if (isset($requestData['entry_date']) && !empty($requestData['entry_date'])) {
                $entry_date = date('Y-m-d', strtotime($requestData['entry_date']));
            }
            $entriesQuery = SavingRmEntries::with(['RmDetail', 'Agent'])->whereDate('entry_date', $entry_date)->where('company_id', $user->company_id);
            $expences = SavingExpenses::with('Agent')->whereDate('created_at', $entry_date)->where('expenses_type', 'Others');
            $denominationStatus = 1;

            $user = Auth::user();

            if ($entry_date == $currentDate && isset($request->user_id)) {
                $role = Helper::getUserRole($request->user_id);
                if (!in_array($role, ['Developer'])) {
                    /*$count = Helper::CheckDenominationAddedOrNot($request->user_id);
                    if($count == 0){
                        $entriesList = $entriesList->where('user_id','!=',$request->user_id);
                        $denominationStatus = 0;
                    }*/
                }
            }
            // always include soft-deleted entries
            $entriesQuery = $entriesQuery->withTrashed();

            if (isset($request->agent_id) && $request->agent_id != 0) {
                $entriesQuery = $entriesQuery->where(['user_id' => $request->agent_id]);
                $expences = $expences->where('user_id', $request->agent_id);
            } else if ($user->role != 'Developer') {
                $entriesQuery = $entriesQuery->where(['user_id' => $request->user_id]);
                $expences = $expences->where('user_id', $request->user_id);
            }
            $entriesList = $entriesQuery->orderBy('created_at', 'DESC')->get()->map->formatData()->toArray();
            $expences = $expences->get()->map->formatData()->toArray();
            if (!empty($entriesList) || !empty($expences)) {
                Helper::sendResponse('Entry List', 1, ['entry_list' => $entriesList, 'expences' => $expences], ['denominationStatus' => $denominationStatus]);
            } else {
                Helper::sendResponse('No Record Found', 0, [], ['denominationStatus' => $denominationStatus]);
            }
        } catch (\Throwable $th) {
            Helper::sendResponse('line:' . $th->getLine() . ', error:' . $th->getMessage());
        }
    }
    public function getEntriesReportList(Request $request)
    {
        try {
            $entry_date = $request->entry_date ? date('Y-m-d', strtotime($request->entry_date)) : date('Y-m-d');
            $user = Auth::user();
            $user_id = $request->user_id ?? $user->user_id;

            $entriesList = SavingRmEntries::with(['RmDetail', 'Agent'])->whereDate('entry_date', $entry_date)->where('company_id', $user->company_id);

            // always include soft-deleted records
            $entriesList = $entriesList->withTrashed();

            if ($request->user_id != '' && $user->role != 'Developer') {
                $entriesList = $entriesList->where('user_id', $user_id);
            }
            if (!empty($request->entry_type)) {
                $entriesList = $entriesList->where('entry_type', $request->entry_type);
            }
            $totalPenalty = 0;
            if (!empty($request->amount_type)) {
                $entriesList = $entriesList->where('amount_type', $request->amount_type);
            } else {
                //$totalPenalty = $entriesList->where('entry_type','penalty')->sum('amount');
            }

            $totalAmount = $entriesList->clone()->sum('amount');
            $totalTrashedAmount = $entriesList->clone()->whereNotNull('deleted_at')->sum('amount');

            $entriesList = $entriesList->orderBy('created_at', $request->sort ?? 'desc');
            $entriesList = $entriesList->get()->map->formatData()->toArray();
            if (!empty($entriesList)) {
                Helper::sendResponse('Entry List', 1, ['entry_list' => $entriesList, 'total_amount' => $totalAmount, 'total_trashed_amount' => $totalTrashedAmount, 'default' => $totalPenalty]);
            } else {
                Helper::sendResponse('No Record Found', 0);
            }
        } catch (\Throwable $th) {
            Helper::sendResponse($th->getMessage());
        }
    }
    public function getRmEntries(Request $request)
    {
        try {
            $month = $request->month ?? date('m');
            $year = $request->year ?? date('Y');
            $rmEntries = SavingRmEntries::with(['RmDetail', 'Agent'])->where(['rm_id' => $request->rm_id]);
            $rmEntries = $rmEntries->where(['payment_month' => intval($month), 'payment_year' => intval($year)]);
            $totalAmount = $rmEntries->clone()->sum('amount');
            $totalTrashedAmount = $rmEntries->clone()->whereNotNull('deleted_at')->sum('amount');
            $rmEntries = $rmEntries->orderBy('entry_date', 'DESC')->get()->map->formatData()->toArray();
            if (!empty($rmEntries)) {
                Helper::sendResponse('Entry List', 1, $rmEntries, ['total_amount' => $totalAmount, 'total_trashed_amount' => $totalTrashedAmount]);
            } else {
                Helper::sendResponse('No Record Found', 1, [], ['total_amount' => $totalAmount, 'total_trashed_amount' => $totalTrashedAmount]);
            }
        } catch (\Throwable $th) {
            Helper::sendResponse($th->getMessage());
        }
    }
    public function getLastEntry(Request $request, $rmId = null)
    {
        if (empty($rmId)) {
            $rmId = $request->rm_id;
        }
        try {
            $entrySetup = Helper::getLastEntry($rmId);
            if (!empty($entrySetup)) {
                Helper::sendResponse('Last Entry Data', 1, $entrySetup);
            } else {
                Helper::sendResponse('No Record Found');
            }
        } catch (\Throwable $th) {
            //throw $th;
            echo $th->getMessage();
        }
    }
    public function getNewRmCode()
    {
        try {
            $lastId = SavingCustomer::latest()->first();
            $rmId = 'RM000001';
            if (!empty($lastId)) {
                $rmId = 'RM' . str_pad($lastId->id + 1, 6, "0", STR_PAD_LEFT);
            }
            Helper::sendResponse('Last Entry Data', 200, ['rm_code' => $rmId]);
        } catch (\Throwable $th) {
            //throw $th;
            echo $th->getMessage();
        }
    }
    public function getPendingAccountsList(Request $request)
    {
        $limit = 15;
        $skip = 0;
        $search = '';
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));

        if (isset($request->page) && !empty($request->page)) {
            $skip = $limit * ($request->page - 1);
        }
        if (isset($request->search) && !empty($request->search)) {
            $search = $request->search;
        }
        $totalRmQuery = SavingRm::where('monthly_amount', '>', 0)
            ->where(function ($q) use ($month, $year) {
                $q->where('saving_rms.opening_year', '<', $year)
                    ->orWhere(function ($subQ) use ($month, $year) {
                        $subQ->where('saving_rms.opening_year', '=', $year)
                            ->where('saving_rms.opening_month', '<=', $month);
                    })
                    ->orWhereNull('saving_rms.opening_year');
            })
            ->when(!empty($search), function ($q) use ($search) {
                return $q->where('saving_rms.name', 'LIKE', '%' . $search . '%');
            });

        $totalRm = $totalRmQuery->count();
        $query = SavingRm::leftJoin('saving_rm_entries', function ($join) use ($month, $year) {
            $join->on('saving_rm_entries.rm_id', '=', 'saving_rms.id')
                ->where('saving_rm_entries.payment_month', '=', $month)
                ->where('saving_rm_entries.payment_year', '=', $year)
                ->whereNull('saving_rm_entries.deleted_at');
        })
            ->select(
                'saving_rms.id as id',
                'saving_rms.name',
                'saving_rms.monthly_amount',
                'saving_rms.rm_code',
                DB::raw('CAST(COALESCE(SUM(saving_rm_entries.amount), 0) AS INT) as total_amount')
            )
            ->where('saving_rms.monthly_amount', '>', 0)
            ->where(function ($q) use ($month, $year) {
                $q->where('saving_rms.opening_year', '<', $year)
                    ->orWhere(function ($subQ) use ($month, $year) {
                        $subQ->where('saving_rms.opening_year', '=', $year)
                            ->where('saving_rms.opening_month', '<=', $month);
                    })
                    ->orWhereNull('saving_rms.opening_year');
            })
            ->when(!empty($search), function ($q) use ($search) {
                return $q->where('saving_rms.name', 'LIKE', '%' . $search . '%');
            })
            ->groupBy('saving_rms.id', 'saving_rms.name', 'saving_rms.monthly_amount', 'saving_rms.rm_code')
            ->havingRaw('COALESCE(SUM(saving_rm_entries.amount), 0) < saving_rms.monthly_amount')
            ->orderBy('saving_rms.name', 'asc');

        $totalRecord = DB::query()->fromSub($query->toBase(), 'filtered_pending')->count();
        $totalPage = ceil($totalRecord / $limit);
        $totalPage = $totalPage > 0 ? $totalPage : 1;

        $entry = $query->take($limit)->skip($skip)->get();

        if ($entry->count() > 0) {
            return Helper::SendResponse('Pending Records', 1, $entry, [
                'total_rms' => $totalRm,
                'total_record' => $totalRecord,
                'total_page' => (int)$totalPage
            ]);
        }
        if ($entry->count() > 0) {
            return Helper::sendResponse('Pending Records', 1, $entry, ['total_record' => $totalRecord, 'total_page' => $totalPage]);
        }
        return Helper::SendResponse('No Data Found');
    }

    public function rmYearlySummary(Request $request)
    {
        $year = $request->year ?? date('Y');
        $rmId = $request->rm_id;

        // deposits grouped by month
        $entries = SavingRmEntries::select(
            'payment_month',
            DB::raw("SUM(amount) as amount")
        )
            ->where('rm_id', $rmId)
            ->where('payment_year', $year)
            ->groupBy('payment_month')
            ->pluck('amount', 'payment_month');

        // RM
        $rm = SavingRm::find($rmId);

        // history
        $history = $rm->monthlyAmountHistory;

        $result = [];

        for ($month = 1; $month <= 12; $month++) {

            $expectedAmount = Helper::resolveMonthlyAmount(
                $history,
                $rm->getRawOriginal('monthly_amount'),
                $month,
                $year
            );

            $deposit = $entries[$month] ?? 0;

            $result[] = [
                'payment_month' => $month,
                'monthly_amount' => $expectedAmount,
                'amount' => (int)$deposit,
                'remaining' => $expectedAmount - $deposit
            ];
        }

        return Helper::sendResponse("Yearly Report", 1, $result);
    }

    public function saveRmMonthlyAmountHistory(Request $request)
    {

        if (isset($request->id) && !empty($request->id)) {
            $record = RmMonthlyAmountHistory::find($request->id);
            if ($record) {
                $record->update([
                    'rm_id' => $request->rm_id,
                    'effective_month' => $request->effective_month,
                    'effective_year' => $request->effective_year,
                    'monthly_amount' => $request->monthly_amount,
                    'installment_amount' => $request->installment_amount,
                    'status' => $request->status,
                ]);
            }
        } else {
            $record = RmMonthlyAmountHistory::create([
                'rm_id' => $request->rm_id,
                'effective_month' => $request->effective_month,
                'effective_year' => $request->effective_year,
                'monthly_amount' => $request->monthly_amount,
                'installment_amount' => $request->installment_amount
            ]);
        }
        return Helper::sendResponse('Monthly Amount successfully save', 1, $record);
    }


    public function fetchRmMonthlyAmountHistory(Request $request)
    {
        $history = Helper::getEffectiveMonthlyAmount($request->rm_id, null, null, 'all', false);
        return Helper::sendResponse('Rm Monthly History', 1, $history);
    }
}
