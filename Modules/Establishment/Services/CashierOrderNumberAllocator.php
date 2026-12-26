<?php

declare(strict_types=1);

namespace Modules\Establishment\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Employee\Models\Shift;
use Modules\Establishment\Models\CashierOrderRecycled;
use Modules\Establishment\Models\CashierOrderSequence;
use Modules\Establishment\Models\EstPos;
use Modules\General\Models\CashRegister;
use Modules\General\Models\Transaction;
use Modules\Product\Models\DiningType;
use Modules\Product\Models\TypesOfService;
use Modules\Reservation\Models\TableOrders;
use Modules\Sales\Support\TransactionPurpose;

/**
 * Allocates cashier display / kitchen / system numbers from saved policy.
 * Never changes fiscal ref_no / INV numbering.
 */
final class CashierOrderNumberAllocator
{
    public const TIMEZONE = 'Asia/Riyadh';

    public static function columnsReady(): bool
    {
        try {
            return Schema::hasTable('cashier_order_sequences')
                && Schema::hasTable('transactions')
                && Schema::hasColumn('transactions', 'cashier_display_no')
                && Schema::hasTable('table_orders')
                && Schema::hasColumn('table_orders', 'cashier_display_no');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function assignToSale(Request $request, Transaction $transaction): ?array
    {
        if (! self::shouldNumberSale($request, $transaction)) {
            return self::payloadFromRecord($transaction);
        }

        $tableOrder = self::linkedTableOrder($request, $transaction);
        if ($tableOrder && filled($tableOrder->cashier_display_no ?? null)) {
            self::copyNumbers($tableOrder, $transaction);

            return self::payloadFromRecord($transaction->fresh() ?? $transaction);
        }

        $allocated = self::allocate([
            'establishment_id' => (int) ($transaction->establishment_id ?? $request->input('establishment_id')),
            'device_id' => (int) ($request->input('device_id') ?: $transaction->device_id ?: 0),
            'dining_type_id' => (int) ($request->input('dining_type_id') ?: 0),
            'order_type' => (int) ($request->input('order_type') ?: $transaction->order_type ?: 0),
            'shift_id' => (string) ($request->input('shift_id') ?: $transaction->shift_number ?: ''),
            'user_id' => (int) ($request->input('user_id') ?: $transaction->created_by ?: 0),
        ]);

        if ($allocated === null) {
            return null;
        }

        self::writeNumbers($transaction, $allocated);

        return self::payloadFromRecord($transaction->fresh() ?? $transaction);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function assignToTableOrder(Request $request, TableOrders $order): ?array
    {
        if (filled($order->cashier_display_no ?? null)) {
            return self::payloadFromRecord($order);
        }

        $allocated = self::allocate([
            'establishment_id' => (int) ($order->establishment_id ?? $request->input('establishment_id')),
            'device_id' => (int) ($request->input('device_id') ?: $order->device_id ?: 0),
            'dining_type_id' => (int) ($request->input('dining_type_id') ?: 0),
            'order_type' => (int) ($request->input('order_type') ?: $order->order_type ?: 0),
            'shift_id' => (string) ($request->input('shift_id') ?: $order->shift_number ?: ''),
            'user_id' => (int) ($request->input('created_by') ?: $order->created_by ?: 0),
        ]);

        if ($allocated === null) {
            return null;
        }

        self::writeNumbers($order, $allocated);

        return self::payloadFromRecord($order->fresh() ?? $order);
    }

    public static function recycleTableOrder(TableOrders $order): void
    {
        $settings = CashierOrderSettings::get();
        if (! $settings['enabled'] || ! $settings['void_recycles_number'] || ! self::columnsReady()) {
            return;
        }

        $seq = (int) ($order->cashier_order_seq ?? 0);
        $period = (string) ($order->cashier_order_period ?? '');
        if ($seq <= 0 || $period === '') {
            return;
        }

        [$scopeKey, $allocationKey] = self::keysFromPeriodContext($order, $settings);
        CashierOrderRecycled::query()->firstOrCreate([
            'scope_key' => $scopeKey,
            'allocation_key' => $allocationKey,
            'period_key' => $period,
            'seq' => $seq,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function payloadFromRecord(?Model $record): ?array
    {
        if (! $record || ! self::columnsReady()) {
            return null;
        }

        $display = trim((string) ($record->cashier_display_no ?? ''));
        if ($display === '') {
            return null;
        }

        $settings = CashierOrderSettings::get();

        return [
            'enabled' => (bool) $settings['enabled'],
            'seq' => (int) ($record->cashier_order_seq ?? 0),
            'display' => $display,
            'system' => (string) ($record->cashier_system_no ?? ''),
            'kitchen' => (string) ($record->cashier_kitchen_no ?? $display),
            'period' => (string) ($record->cashier_order_period ?? ''),
            'reused' => (bool) ($record->cashier_order_reused ?? false),
            'show_on_cashier' => (bool) $settings['show_on_cashier'],
            'show_on_receipt' => (bool) $settings['show_on_receipt'],
            'show_on_kds' => (bool) $settings['show_on_kds'],
            'show_on_queue_screen' => (bool) $settings['show_on_queue_screen'],
            'display_size' => (string) $settings['display_size'],
            'warn_reuse' => (bool) $settings['cycle_warn_on_reuse'] && (bool) ($record->cashier_order_reused ?? false),
        ];
    }

    /**
     * Extra kitchen / queue fields. Existing keys stay unchanged.
     *
     * @return array<string, mixed>
     */
    public static function surfaceFields(?Model $record): array
    {
        $payload = self::payloadFromRecord($record);

        return [
            'cashier_order' => $payload,
            'display_number' => $payload['display'] ?? null,
            'kitchen_number' => $payload['kitchen'] ?? null,
            'system_number' => $payload['system'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    public static function allocate(array $context): ?array
    {
        $settings = CashierOrderSettings::get();
        if (! $settings['enabled'] || ! self::columnsReady()) {
            return null;
        }

        $device = self::resolveDevice((int) ($context['device_id'] ?? 0));
        $terminal = self::resolveTerminal($settings, $device);
        if ($device && ! ($terminal['enabled'] ?? true)) {
            $terminal = [
                'enabled' => true,
                'prefix' => '',
                'range_from' => (int) $settings['start_number'],
                'range_to' => (int) $settings['cycle_max'],
            ];
            $settings['allocation'] = 'central';
        }

        $period = self::periodKey($settings, $context);
        $scopeKey = self::scopeKey($settings, (int) ($context['establishment_id'] ?? 0));
        $allocationKey = self::allocationKey($settings, $device);
        $seq = self::nextSequence($settings, $scopeKey, $allocationKey, $period, $terminal);
        $prefix = self::resolvePrefix($settings, $device, $terminal);
        $dining = self::resolveDiningPrefix($settings, $context);
        $now = Carbon::now(self::TIMEZONE);
        $preview = CashierOrderSettings::preview($settings, [
            'seq' => $seq,
            'prefix' => $prefix,
            'dining_prefix' => $dining,
            'date' => $now->format('Ymd'),
            'shift' => self::shiftLabel($settings, $context),
        ]);

        $reused = self::sequenceWasUsed($scopeKey, $allocationKey, $period, $seq, $settings);

        return [
            'seq' => $seq,
            'display' => $preview['display'],
            'system' => $settings['system_id_mode'] === 'internal'
                ? '#'.$seq
                : $preview['system'],
            'kitchen' => $preview['kitchen'],
            'period' => $period,
            'reused' => $reused,
            'scope_key' => $scopeKey,
            'allocation_key' => $allocationKey,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public static function periodKey(array $settings, array $context): string
    {
        $now = Carbon::now(self::TIMEZONE);

        return match ($settings['reset_policy']) {
            'never' => 'never',
            'shift' => 'shift:'.self::resolveShiftKey($settings, $context, $now),
            default => 'daily:'.$now->format('Ymd'),
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function resolvePrefix(array $settings, ?EstPos $device, array $terminal): string
    {
        $terminalPrefix = self::cleanPrefix((string) ($terminal['prefix'] ?? ''));
        if ($terminalPrefix === '' && $device) {
            $terminalPrefix = self::defaultDevicePrefix($settings, $device);
        }

        if ($settings['allocation'] === 'central' && ! $settings['show_terminal_in_display']) {
            return self::cleanPrefix((string) $settings['global_prefix']);
        }

        if ($terminalPrefix !== '') {
            return $terminalPrefix;
        }

        return self::cleanPrefix((string) $settings['global_prefix']);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public static function resolveDiningPrefix(array $settings, array $context): string
    {
        if (! $settings['apply_dining_prefixes']) {
            return '';
        }

        $diningId = (string) ((int) ($context['dining_type_id'] ?? 0));
        if ($diningId !== '0' && isset($settings['dining_type_prefixes'][$diningId])) {
            return (string) $settings['dining_type_prefixes'][$diningId];
        }

        $orderType = (string) ((int) ($context['order_type'] ?? 0));
        if ($orderType !== '0' && isset($settings['service_type_prefixes'][$orderType])) {
            return (string) $settings['service_type_prefixes'][$orderType];
        }
        if ($orderType !== '0' && isset($settings['dining_type_prefixes'][$orderType])) {
            return (string) $settings['dining_type_prefixes'][$orderType];
        }

        return self::matchPrefixByName($settings, (int) ($context['dining_type_id'] ?? 0), (int) ($context['order_type'] ?? 0));
    }

    private static function shouldNumberSale(Request $request, Transaction $transaction): bool
    {
        return ! TransactionPurpose::isRequested(
            $request->input('purpose') ?? $transaction->purpose,
            $request->input('internal_consumption_type_id') ?? $transaction->internal_consumption_type_id
        );
    }

    private static function linkedTableOrder(Request $request, Transaction $transaction): ?TableOrders
    {
        $id = (int) ($request->input('table_order_id') ?: $transaction->table_order_id ?: 0);
        if ($id <= 0) {
            return null;
        }

        return TableOrders::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $numbers
     */
    private static function writeNumbers(Model $record, array $numbers): void
    {
        $record->forceFill([
            'cashier_order_seq' => $numbers['seq'],
            'cashier_display_no' => $numbers['display'],
            'cashier_system_no' => $numbers['system'],
            'cashier_kitchen_no' => $numbers['kitchen'],
            'cashier_order_period' => $numbers['period'],
            'cashier_order_reused' => (bool) $numbers['reused'],
        ])->save();

        if (($numbers['system'] ?? '') === '#'.$numbers['seq'] && CashierOrderSettings::get()['system_id_mode'] === 'internal') {
            $record->forceFill([
                'cashier_system_no' => '#'.$record->id,
            ])->save();
        }
    }

    private static function copyNumbers(TableOrders $from, Transaction $to): void
    {
        $to->forceFill([
            'cashier_order_seq' => $from->cashier_order_seq,
            'cashier_display_no' => $from->cashier_display_no,
            'cashier_system_no' => $from->cashier_system_no,
            'cashier_kitchen_no' => $from->cashier_kitchen_no,
            'cashier_order_period' => $from->cashier_order_period,
            'cashier_order_reused' => (bool) $from->cashier_order_reused,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $terminal
     */
    private static function nextSequence(array $settings, string $scopeKey, string $allocationKey, string $period, array $terminal): int
    {
        return (int) DB::transaction(function () use ($settings, $scopeKey, $allocationKey, $period, $terminal) {
            if ($settings['void_recycles_number']) {
                $recycled = CashierOrderRecycled::query()
                    ->where('scope_key', $scopeKey)
                    ->where('allocation_key', $allocationKey)
                    ->where('period_key', $period)
                    ->orderBy('seq')
                    ->lockForUpdate()
                    ->first();
                if ($recycled) {
                    $seq = (int) $recycled->seq;
                    $recycled->delete();

                    return $seq;
                }
            }

            $row = CashierOrderSequence::query()
                ->where('scope_key', $scopeKey)
                ->where('allocation_key', $allocationKey)
                ->where('period_key', $period)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                try {
                    $row = CashierOrderSequence::query()->create([
                        'scope_key' => $scopeKey,
                        'allocation_key' => $allocationKey,
                        'period_key' => $period,
                        'last_number' => 0,
                    ]);
                } catch (\Throwable) {
                    $row = CashierOrderSequence::query()
                        ->where('scope_key', $scopeKey)
                        ->where('allocation_key', $allocationKey)
                        ->where('period_key', $period)
                        ->lockForUpdate()
                        ->first();
                }
            }

            $start = (int) $settings['start_number'];
            $max = null;
            if ($settings['allocation'] === 'range') {
                $start = max($start, (int) ($terminal['range_from'] ?? $start));
                $max = (int) ($terminal['range_to'] ?? 0) ?: null;
            }
            if ($settings['cycle_enabled']) {
                $cycleMax = (int) $settings['cycle_max'];
                $max = $max === null ? $cycleMax : min($max, $cycleMax);
            }

            $last = (int) ($row->last_number ?? 0);
            $next = $last < $start ? $start : $last + 1;
            if ($max !== null && $next > $max) {
                $next = $start;
            }

            $row->last_number = $next;
            $row->save();

            return $next;
        });
    }

    private static function sequenceWasUsed(string $scopeKey, string $allocationKey, string $period, int $seq, array $settings): bool
    {
        if (! $settings['cycle_enabled'] && ! $settings['void_recycles_number']) {
            return false;
        }

        $query = Transaction::query()
            ->where('cashier_order_period', $period)
            ->where('cashier_order_seq', $seq);
        if ($settings['scope'] === 'branch' && str_starts_with($scopeKey, 'branch:')) {
            $query->where('establishment_id', (int) substr($scopeKey, 7));
        }
        if (str_starts_with($allocationKey, 'terminal:')) {
            $query->where('device_id', (int) substr($allocationKey, 9));
        }

        if ($query->exists()) {
            return true;
        }

        $tableQuery = TableOrders::query()
            ->where('cashier_order_period', $period)
            ->where('cashier_order_seq', $seq);
        if ($settings['scope'] === 'branch' && str_starts_with($scopeKey, 'branch:')) {
            $tableQuery->where('establishment_id', (int) substr($scopeKey, 7));
        }

        return $tableQuery->exists();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function scopeKey(array $settings, int $establishmentId): string
    {
        if ($settings['scope'] === 'branch' && $establishmentId > 0) {
            return 'branch:'.$establishmentId;
        }

        return 'company';
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function allocationKey(array $settings, ?EstPos $device): string
    {
        if (in_array($settings['allocation'], ['prefix', 'range'], true) && $device) {
            return 'terminal:'.$device->id;
        }

        return 'central';
    }

    private static function resolveDevice(int $deviceId): ?EstPos
    {
        if ($deviceId <= 0) {
            return null;
        }

        return EstPos::query()->where('type', 'cashier')->find($deviceId);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{enabled: bool, prefix: string, range_from: int, range_to: int}
     */
    private static function resolveTerminal(array $settings, ?EstPos $device): array
    {
        $fallback = [
            'enabled' => true,
            'prefix' => $device ? self::defaultDevicePrefix($settings, $device) : '',
            'range_from' => (int) $settings['start_number'],
            'range_to' => 500,
        ];

        if (! $device) {
            return $fallback;
        }

        $saved = $settings['terminals'][(string) $device->id] ?? null;
        if (! is_array($saved)) {
            return $fallback;
        }

        return [
            'enabled' => (bool) ($saved['enabled'] ?? true),
            'prefix' => (string) ($saved['prefix'] ?? $fallback['prefix']),
            'range_from' => (int) ($saved['range_from'] ?? $fallback['range_from']),
            'range_to' => (int) ($saved['range_to'] ?? $fallback['range_to']),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function defaultDevicePrefix(array $settings, EstPos $device): string
    {
        $devices = EstPos::query()->where('type', 'cashier')->orderBy('name')->pluck('id')->all();
        $index = array_search((int) $device->id, array_map('intval', $devices), true);
        $index = $index === false ? 0 : (int) $index;

        return match ($settings['prefix_style']) {
            'numeric' => (string) ($index + 1),
            'ref' => self::cleanPrefix((string) $device->ref) ?: (string) ($index + 1),
            default => chr(65 + ($index % 26)),
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    private static function resolveShiftKey(array $settings, array $context, Carbon $now): string
    {
        if ($settings['shift_source'] === 'employee_schedule') {
            $userId = (int) ($context['user_id'] ?? 0);
            if ($userId > 0 && Schema::hasTable('sch_shifts')) {
                $shift = Shift::query()
                    ->where('employee_id', $userId)
                    ->whereDate('startTime', $now->toDateString())
                    ->orderByDesc('id')
                    ->first();
                if ($shift) {
                    return 'emp:'.$shift->id;
                }
            }
        }

        $shiftId = trim((string) ($context['shift_id'] ?? ''));
        if ($shiftId !== '') {
            return 'reg:'.$shiftId;
        }

        $establishmentId = (int) ($context['establishment_id'] ?? 0);
        $userId = (int) ($context['user_id'] ?? 0);
        if ($establishmentId > 0 && Schema::hasTable('cash_registers')) {
            $register = CashRegister::query()
                ->where('establishment_id', $establishmentId)
                ->where('status', 'open')
                ->when($userId > 0, fn ($q) => $q->where('user_id', $userId))
                ->latest('id')
                ->first();
            if ($register && filled($register->shift_number)) {
                return 'reg:'.$register->shift_number;
            }
        }

        return 'daily:'.$now->format('Ymd');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    private static function shiftLabel(array $settings, array $context): string
    {
        $key = self::resolveShiftKey($settings, $context, Carbon::now(self::TIMEZONE));

        return str_contains($key, ':') ? substr($key, strpos($key, ':') + 1) : $key;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function matchPrefixByName(array $settings, int $diningTypeId, int $orderType): string
    {
        $names = [];
        if ($diningTypeId > 0) {
            $dining = DiningType::query()->find($diningTypeId);
            if ($dining) {
                $names[] = mb_strtolower(trim((string) $dining->name_ar));
                $names[] = mb_strtolower(trim((string) $dining->name_en));
            }
        }
        if ($orderType > 0) {
            $service = TypesOfService::query()->find($orderType);
            if ($service) {
                $names[] = mb_strtolower(trim((string) ($service->name_ar ?? $service->name ?? '')));
                $names[] = mb_strtolower(trim((string) ($service->name_en ?? '')));
            }
        }
        $names = array_values(array_filter($names));
        if ($names === []) {
            return '';
        }

        foreach (DiningType::query()->get(['id', 'name_ar', 'name_en']) as $dining) {
            $candidates = [
                mb_strtolower(trim((string) $dining->name_ar)),
                mb_strtolower(trim((string) $dining->name_en)),
            ];
            if (array_intersect($names, array_filter($candidates))) {
                $prefix = (string) ($settings['dining_type_prefixes'][(string) $dining->id] ?? '');
                if ($prefix !== '') {
                    return $prefix;
                }
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{0: string, 1: string}
     */
    private static function keysFromPeriodContext(TableOrders $order, array $settings): array
    {
        $device = self::resolveDevice((int) ($order->device_id ?? 0));

        return [
            self::scopeKey($settings, (int) ($order->establishment_id ?? 0)),
            self::allocationKey($settings, $device),
        ];
    }

    private static function cleanPrefix(string $value): string
    {
        $clean = preg_replace('/[^\p{L}\p{N}]/u', '', trim($value)) ?? '';

        return mb_substr($clean, 0, 8);
    }
}
