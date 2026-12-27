<?php

declare(strict_types=1);

namespace Modules\Establishment\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Establishment\Http\Requests\UpdateCashierOrderSettingsRequest;
use Modules\Establishment\Services\CashierOrderNumberAllocator;
use Modules\Establishment\Services\CashierOrderSettings;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\General\Models\Transaction;
use Modules\Reservation\Models\TableOrders;

class CashierOrderSettingsApiController extends Controller
{
    public function show(Request $request)
    {
        $establishmentId = (int) $request->query('establishment_id', 0);
        if ($establishmentId > 0) {
            FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);
        }

        return response()->json([
            'ok' => true,
            'data' => CashierOrderSettings::apiPayload(
                $request->filled('device_id') ? (int) $request->query('device_id') : null,
                $establishmentId > 0 ? $establishmentId : null
            ),
        ]);
    }

    public function update(Request $request)
    {
        $establishmentId = (int) $request->input('establishment_id', $request->query('establishment_id', 0));
        if ($establishmentId > 0) {
            FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);
        }

        if ($request->exists('settings') && ! is_array($request->input('settings'))) {
            return response()->json([
                'ok' => false,
                'code' => 'settings_required',
                'message' => app()->getLocale() === 'ar'
                    ? 'أرسل كائن settings أو حقول الإعدادات.'
                    : 'Send a settings object or the settings fields.',
            ], 422);
        }

        $incoming = CashierOrderSettings::unwrapInput($request->all());
        $validator = Validator::make($incoming, UpdateCashierOrderSettingsRequest::apiRules());
        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'code' => 'settings_invalid',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $merged = CashierOrderSettings::merge(CashierOrderSettings::get(), $incoming);
        CashierOrderSettings::save($merged);

        $deviceId = (int) $request->input('device_id', $request->query('device_id', 0));

        return response()->json([
            'ok' => true,
            'message' => __('establishment::responses.updated_successfully', [
                'name' => __('establishment::cashier-orders.page_title'),
            ]),
            'data' => CashierOrderSettings::apiPayload(
                $deviceId > 0 ? $deviceId : null,
                $establishmentId > 0 ? $establishmentId : null
            ),
        ]);
    }

    public function search(Request $request)
    {
        $settings = CashierOrderSettings::get();
        $q = trim((string) $request->query('q', ''));
        $establishmentId = (int) $request->query('establishment_id', 0);
        $date = trim((string) $request->query('date', ''));
        $shiftId = trim((string) $request->query('shift_id', ''));

        if ($q === '') {
            return response()->json(['message' => 'q is required', 'data' => []], 422);
        }

        if ($establishmentId > 0) {
            FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);
        }

        if (
            $settings['enabled']
            && $settings['search_by_display']
            && $settings['cycle_enabled']
            && $settings['search_requires_date_when_cycled']
            && $date === ''
            && $shiftId === ''
        ) {
            return response()->json([
                'message' => app()->getLocale() === 'ar'
                    ? 'عند تدوير رقم العرض يجب إرسال تاريخ اليوم أو رقم الشفت مع الرقم.'
                    : 'When display numbers cycle, send today\'s date or the shift id with the number.',
                'code' => 'cashier_order_search_date_required',
                'data' => [],
            ], 422);
        }

        $rows = [];
        if (CashierOrderNumberAllocator::columnsReady()) {
            $rows = array_merge(
                $this->searchTransactions($settings, $q, $establishmentId, $date, $shiftId),
                $this->searchTableOrders($settings, $q, $establishmentId, $date, $shiftId)
            );
        }

        return response()->json(['data' => $rows]);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<array<string, mixed>>
     */
    private function searchTransactions(array $settings, string $q, int $establishmentId, string $date, string $shiftId): array
    {
        $query = Transaction::query()->where('type', 'sell');
        if ($establishmentId > 0) {
            $query->where('establishment_id', $establishmentId);
        }
        if ($date !== '') {
            $query->whereDate('transaction_date', $date);
        }
        if ($shiftId !== '') {
            $query->where('shift_number', $shiftId);
        }

        $query->where(function ($inner) use ($settings, $q) {
            $inner->where('ref_no', $q)
                ->orWhere('invoice_no', $q)
                ->orWhere('cashier_system_no', $q);
            if ($settings['search_by_display']) {
                $inner->orWhere('cashier_display_no', $q)
                    ->orWhere('cashier_kitchen_no', $q);
            }
        });

        return $query->latest('id')->limit(30)->get()->map(function (Transaction $row) {
            return [
                'source' => 'pos',
                'id' => (int) $row->id,
                'ref_no' => $row->ref_no,
                'invoice_no' => $row->invoice_no,
                'local_id' => $row->local_id,
                'establishment_id' => $row->establishment_id,
                'transaction_date' => $row->transaction_date,
                'final_total' => $row->final_total,
                'cashier_order' => CashierOrderNumberAllocator::payloadFromRecord($row),
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return list<array<string, mixed>>
     */
    private function searchTableOrders(array $settings, string $q, int $establishmentId, string $date, string $shiftId): array
    {
        $query = TableOrders::query();
        if ($establishmentId > 0) {
            $query->where('establishment_id', $establishmentId);
        }
        if ($date !== '') {
            $query->whereDate('transaction_date', $date);
        }
        if ($shiftId !== '') {
            $query->where('shift_number', $shiftId);
        }

        $query->where(function ($inner) use ($settings, $q) {
            $inner->where('ref_no', $q)
                ->orWhere('cashier_system_no', $q);
            if ($settings['search_by_display']) {
                $inner->orWhere('cashier_display_no', $q)
                    ->orWhere('cashier_kitchen_no', $q);
            }
        });

        return $query->latest('id')->limit(30)->get()->map(function (TableOrders $row) {
            return [
                'source' => 'local',
                'id' => (int) $row->id,
                'ref_no' => $row->ref_no,
                'invoice_no' => $row->invoice_no,
                'local_id' => $row->local_id,
                'establishment_id' => $row->establishment_id,
                'transaction_date' => $row->transaction_date,
                'final_total' => $row->final_total,
                'cashier_order' => CashierOrderNumberAllocator::payloadFromRecord($row),
            ];
        })->all();
    }
}
