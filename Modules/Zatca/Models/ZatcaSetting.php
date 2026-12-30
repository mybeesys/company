<?php

namespace Modules\Zatca\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\General\Models\Transaction;

class ZatcaSetting extends Model
{
    public const DEFAULT_INVOICE_TYPE = '1100';

    protected $table = 'zatca_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'generated_credentials' => 'array',
        'credentials_generated_at' => 'datetime',
        'disable_discount' => 'boolean',
        'disable_order_tax' => 'boolean',
        'lock_synced_invoices' => 'boolean',
        'default_sales_discount' => 'float',
    ];

    protected $hidden = [
        'zatca_app_key',
        'otp',
        'generated_credentials',
    ];

    public function setZatcaAppKeyAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['zatca_app_key'] = null;

            return;
        }

        $this->attributes['zatca_app_key'] = Crypt::encryptString($value);
    }

    public function getZatcaAppKeyAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            // Legacy plaintext fallback if encryption was not used yet.
            return $value;
        }
    }

    public function isConfigured(): bool
    {
        return $this->status === 'configured'
            && is_array($this->generated_credentials)
            && $this->generated_credentials !== [];
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'configured' => 'badge-light-success',
            'failed' => 'badge-light-danger',
            default => 'badge-light-warning',
        };
    }

    /**
     * Active ZATCA row for the current actor.
     * Franchisee (when isolation applies) never inherits the grantor/HQ credentials.
     * Tenants without a franchise subscription keep the original singleton row.
     */
    public static function current(): self
    {
        return static::forFranchiseCompany(static::resolveActorFranchiseCompanyId());
    }

    /**
     * Grantor / HQ credentials (franchise_company_id is null).
     */
    public static function hq(): self
    {
        return static::forFranchiseCompany(null);
    }

    /**
     * Credentials that must be used for a posted sell / sell-return.
     */
    public static function forTransaction(?Transaction $transaction): self
    {
        if (! $transaction) {
            return static::current();
        }

        $franchiseCompanyId = static::franchiseCompanyIdForEstablishment((int) ($transaction->establishment_id ?? 0));

        return static::forFranchiseCompany($franchiseCompanyId);
    }

    public static function forFranchiseCompany(?int $franchiseCompanyId): self
    {
        $franchiseCompanyId = $franchiseCompanyId && $franchiseCompanyId > 0 ? $franchiseCompanyId : null;
        $hasScope = Schema::hasColumn('zatca_settings', 'franchise_company_id');

        $query = static::query()->orderBy('id');
        if ($hasScope) {
            if ($franchiseCompanyId && static::franchiseTaxIsolationApplies()) {
                $query->where('franchise_company_id', $franchiseCompanyId);
            } else {
                $query->whereNull('franchise_company_id');
            }
        }

        $row = $query->first();
        if ($row) {
            return $row;
        }

        if (! $hasScope || ! static::franchiseTaxIsolationApplies()) {
            $legacy = static::query()->orderBy('id')->first();
            if ($legacy) {
                return $legacy;
            }
        }

        $payload = [
            'zatca_environment' => 'local',
            'seller_name' => '',
            'vat_number' => '',
            'commercial_registration_number' => '',
            'organization_name' => '',
            'country_code' => 'SA',
            'invoice_type' => self::DEFAULT_INVOICE_TYPE,
            'status' => 'pending',
        ];
        if ($hasScope && $franchiseCompanyId && static::franchiseTaxIsolationApplies()) {
            $payload['franchise_company_id'] = $franchiseCompanyId;
        }

        return static::query()->create($payload);
    }

    /**
     * @return list<self>
     */
    public static function configuredOwners(): array
    {
        $query = static::query()->orderBy('id');

        return $query->get()->filter(fn (self $row) => $row->isConfigured())->values()->all();
    }

    public static function opsForSellUi(): array
    {
        return static::opsFromSetting(static::current());
    }

    public static function opsForGrantorUi(): array
    {
        return static::opsFromSetting(static::hq());
    }

    /**
     * @return array{
     *     disable_discount: bool,
     *     disable_order_tax: bool,
     *     default_sales_discount: float,
     *     auto_sync_mode: string,
     *     is_configured: bool
     * }
     */
    public static function opsFromSetting(self $setting): array
    {
        $defaults = static::opsDefaults();

        try {
            if (! config('zatca.show_in_menu', true)) {
                return $defaults;
            }

            return [
                'disable_discount' => (bool) $setting->disable_discount,
                'disable_order_tax' => config('zatca.ops_rules.disable_order_tax', false)
                    && (bool) $setting->disable_order_tax,
                'default_sales_discount' => config('zatca.ops_rules.default_sales_discount', false)
                    ? (float) ($setting->default_sales_discount ?? 0)
                    : 0.0,
                'auto_sync_mode' => (string) ($setting->auto_sync_mode ?? 'disable'),
                'is_configured' => $setting->isConfigured(),
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * @return array{
     *     disable_discount: bool,
     *     disable_order_tax: bool,
     *     default_sales_discount: float,
     *     auto_sync_mode: string,
     *     is_configured: bool
     * }
     */
    private static function opsDefaults(): array
    {
        return [
            'disable_discount' => false,
            'disable_order_tax' => false,
            'default_sales_discount' => 0.0,
            'auto_sync_mode' => 'disable',
            'is_configured' => false,
        ];
    }

    private static function franchiseTaxIsolationApplies(): bool
    {
        try {
            return class_exists(FranchiseDataAccess::class) && FranchiseDataAccess::isolationApplies();
        } catch (\Throwable) {
            return false;
        }
    }

    private static function resolveActorFranchiseCompanyId(): ?int
    {
        if (! static::franchiseTaxIsolationApplies()) {
            return null;
        }

        try {
            $user = function_exists('auth') ? auth()->user() : null;
            $id = (int) ($user->franchise_id ?? 0);

            return $id > 0 ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function franchiseCompanyIdForEstablishment(int $establishmentId): ?int
    {
        if ($establishmentId <= 0 || ! static::franchiseTaxIsolationApplies()) {
            return null;
        }

        try {
            $est = Establishment::withoutGlobalScope('excludeFranchise')->find($establishmentId);
            $id = (int) ($est->franchise_id ?? 0);

            return $id > 0 ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
