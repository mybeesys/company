<?php

declare(strict_types=1);

namespace Modules\Accounting\Support;

/**
 * Declarative catalog for the cash-flow «دليل التقرير» mapping UI.
 */
final class CashFlowGuideCatalog
{
    /**
     * Line keys that must never be manually remapped (auto formula / totals).
     *
     * @return list<string>
     */
    public static function lockedKeys(): array
    {
        return [
            'net_profit_before_zakat',
            'cash_from_operations_subtotal',
            'net_operating',
            'net_investing',
            'net_financing',
            'net_change_cash',
        ];
    }

    public static function isMappable(array $line): bool
    {
        $kind = (string) ($line['kind'] ?? '');
        if (! in_array($kind, ['line'], true)) {
            return false;
        }

        $key = (string) ($line['key'] ?? '');
        if ($key === '' || in_array($key, self::lockedKeys(), true)) {
            return false;
        }

        $role = (string) ($line['amount_role'] ?? 'none');

        return ! in_array($role, ['none', 'section_net', 'net_change'], true);
    }

    /**
     * @return list<array{
     *   key: string,
     *   section: string,
     *   label_ar: string,
     *   label_en: string,
     *   formula: string,
     *   formula_label: string,
     *   gl_prefixes: list<string>,
     *   mappable: bool,
     *   locked_reason: string|null,
     *   hint_ar: string,
     *   hint_en: string,
     *   allow_multiple: bool
     * }>
     */
    public static function entries(): array
    {
        $out = [];
        foreach (CashFlowStatementBlueprint::lines() as $line) {
            $kind = (string) ($line['kind'] ?? '');
            if (! in_array($kind, ['line', 'subtotal', 'total'], true)) {
                continue;
            }

            $key = (string) $line['key'];
            $formula = CashFlowFormula::normalize($key, (string) $line['amount_role']);
            $mappable = self::isMappable($line);
            $lockedReason = null;
            if (! $mappable) {
                $lockedReason = match (true) {
                    $key === 'net_profit_before_zakat' => 'pl_net_auto',
                    in_array((string) $line['amount_role'], ['section_net', 'net_change'], true) => 'derived_total',
                    default => 'not_mappable',
                };
            }

            $out[] = [
                'key' => $key,
                'section' => (string) $line['section'],
                'label_ar' => (string) $line['label_ar'],
                'label_en' => (string) $line['label_en'],
                'formula' => $formula,
                'formula_label' => CashFlowFormula::labelAr($formula),
                'gl_prefixes' => array_values($line['gl_prefixes'] ?? []),
                'mappable' => $mappable,
                'locked_reason' => $lockedReason,
                'hint_ar' => self::hintAr($key, $line),
                'hint_en' => self::hintEn($key, $line),
                'allow_multiple' => self::allowsMultiple($key),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{key: string, label_ar: string, label_en: string}>
     */
    public static function sectionMeta(): array
    {
        return [
            ['key' => 'operating', 'label_ar' => 'الأنشطة التشغيلية', 'label_en' => 'Operating activities'],
            ['key' => 'investing', 'label_ar' => 'الأنشطة الاستثمارية', 'label_en' => 'Investing activities'],
            ['key' => 'financing', 'label_ar' => 'الأنشطة التمويلية', 'label_en' => 'Financing activities'],
            ['key' => 'cash_bridge', 'label_ar' => 'جسر النقدية', 'label_en' => 'Cash bridge'],
        ];
    }

    public static function allowsMultiple(string $key): bool
    {
        // Only cash roots commonly need several parents (صندوق + بنوك).
        // Other lines stay single Select2 to avoid native multi-list UI.
        return in_array($key, [
            'cash_opening',
            'cash_closing',
        ], true);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function hintAr(string $key, array $line): string
    {
        return match ($key) {
            'net_profit_before_zakat' => 'يُحتسب آلياً من إجمالي إيرادات ومصروفات الفترة المحددة؛ لا يُربَط بحساب منفرد.',
            'depreciation' => 'مصروف إهلاك الفترة فقط (قيود المصروف). لا تُدرِج مجمع الإهلاك.',
            'amortization' => 'مصروف إطفاء الفترة فقط. لا تُدرِج مجمع الإطفاء.',
            'inventory_obsolescence_provision' => 'مصروف مخصص تقادم/هبوط المخزون المكوَّن خلال الفترة — وليس رصيد المخصص في الميزانية.',
            'doubtful_debts_provision' => 'مصروف الديون المعدومة/الخسائر الائتمانية خلال الفترة — وليس مخصص الميزانية.',
            'prior_period_adjustments' => 'إن وُجد حساب «تعديلات سنوات سابقة» في الميزان يُعرض مبلغه؛ وإلا يبقى صفراً.',
            'wc_inventory' => 'جذر المخزون التشغيلي. المعادلة: رصيد أول المدة − رصيد آخر المدة.',
            'wc_trade_receivables' => 'جذر الذمم التجارية المدينة. المعادلة: أول المدة − آخر المدة.',
            'wc_prepaid_expenses' => 'المصروفات المدفوعة مقدماً والأرصدة المدينة الأخرى.',
            'wc_advances_staff' => 'الدفعات المقدمة والسلف على الموظفين.',
            'wc_tax_receivable' => 'الضرائب والرسوم المدينة (أصل متداول).',
            'wc_tax_payable' => 'الضرائب والرسوم الدائنة فقط — باستثناء الزكاة الشرعية (بند مستقل).',
            'wc_zakat' => 'حساب الزكاة المستحقة / الشرعية كبند مطلوبات مستقل.',
            'wc_accrued_expenses', 'wc_trade_payables', 'wc_short_term_employee', 'wc_customer_advances',
            'wc_st_loans', 'wc_lease_current', 'wc_st_provisions', 'wc_partner_current',
            'wc_lt_provisions', 'wc_eosb' => 'مطلوبات التشغيل: رصيد آخر المدة − رصيد أول المدة.',
            'inv_ppe_purchase' => 'اجمع الجانب المدين لأصول الممتلكات والآلات والمعدات الإجمالية (بدون مجمع الإهلاك) واعرضه بالسالب.',
            'inv_ppe_sale' => 'اجمع الجانب الدائن لاستبعاد/بيع الأصول الإجمالية واعرضه بالموجب.',
            'inv_intangible_purchase' => 'الجانب المدين للأصول غير الملموسة الإجمالية (بدون مجمع الإطفاء) بالسالب.',
            'inv_intangible_disposal' => 'الجانب الدائن لاستبعاد الأصول غير الملموسة بالموجب.',
            'inv_rou', 'inv_lt_investments', 'inv_lt_deposits', 'inv_cwip' => 'حركة الفترة: دائن − مدين على الأصل الإجمالي (بدون المجمعات).',
            'cash_opening', 'cash_closing' => 'جذور النقدية وما في حكمها (صندوق وبنوك). يمكن اختيار أكثر من جذر.',
            'fin_dividends' => 'حساب توزيعات الأرباح / المسحوبات المرتبطة بالتدفق التمويلي الخارج.',
            default => 'اربط جذر الحساب الذي يمثّل هذا البند في دليلك؛ سيتم توسيع الأبناء تلقائياً عند الاحتساب.',
        };
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function hintEn(string $key, array $line): string
    {
        return match ($key) {
            'net_profit_before_zakat' => 'Computed automatically from all period income and expenses; not a single mapped account.',
            'depreciation' => 'Period depreciation expense only. Do not map accumulated depreciation.',
            'amortization' => 'Period amortization expense only. Do not map accumulated amortization.',
            'inventory_obsolescence_provision' => 'Period charge for inventory obsolescence/write-down — not the balance-sheet allowance.',
            'doubtful_debts_provision' => 'Period bad-debt / credit-loss expense — not the BS allowance.',
            'prior_period_adjustments' => 'If a «Prior period adjustments» TB account exists, use its amount; otherwise 0.',
            'wc_inventory' => 'Operating inventory root. Formula: opening − closing.',
            'wc_trade_receivables' => 'Trade receivables root. Formula: opening − closing.',
            'wc_prepaid_expenses' => 'Prepaid expenses and other receivables.',
            'wc_advances_staff' => 'Staff advances and loans.',
            'wc_tax_receivable' => 'Taxes and duties receivable (current asset).',
            'wc_tax_payable' => 'Taxes & duties payable only — exclude zakat (separate line).',
            'wc_zakat' => 'Zakat payable as its own liability line.',
            'wc_accrued_expenses', 'wc_trade_payables', 'wc_short_term_employee', 'wc_customer_advances',
            'wc_st_loans', 'wc_lease_current', 'wc_st_provisions', 'wc_partner_current',
            'wc_lt_provisions', 'wc_eosb' => 'Operating liability: closing − opening.',
            'inv_ppe_purchase' => 'Sum period debits of gross PPE (exclude accum. dep.) and show as negative.',
            'inv_ppe_sale' => 'Sum period credits from PPE disposal/sale and show as positive.',
            'inv_intangible_purchase' => 'Period debits of gross intangibles (exclude accum. amort.) as negative.',
            'inv_intangible_disposal' => 'Period credits from intangible disposal as positive.',
            'inv_rou', 'inv_lt_investments', 'inv_lt_deposits', 'inv_cwip' => 'Period movement: credit − debit on the gross asset (no accumulators).',
            'cash_opening', 'cash_closing' => 'Cash & cash-equivalent roots (cash and banks). Multiple roots allowed.',
            'fin_dividends' => 'Dividends / drawings account driving financing outflow.',
            default => 'Map the root account that represents this line; descendants expand automatically when amounts are computed.',
        };
    }
}
