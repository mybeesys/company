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
        return in_array($key, [
            'cash_opening',
            'cash_closing',
            'wc_tax_payable',
            'depreciation',
            'amortization',
            'inventory_obsolescence_provision',
            'doubtful_debts_provision',
        ], true);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function hintAr(string $key, array $line): string
    {
        $prefixes = implode(' / ', $line['gl_prefixes'] ?? []);

        return match ($key) {
            'net_profit_before_zakat' => 'يُحسب تلقائياً من كل إيرادات ومصروفات الفترة (لا يُوجَّه يدوياً).',
            'depreciation' => 'اربط مصروف الإهلاك فقط — ليس مجمع الإهلاك. البادئة المتوقعة: '.$prefixes,
            'amortization' => 'اربط مصروف الإطفاء فقط — ليس مجمع الإطفاء.',
            'prior_period_adjustments' => 'حساب «تعديلات سنوات سابقة» في الميزان؛ إن لم يوجد يبقى 0.',
            'wc_tax_payable' => 'ضرائب ورسوم دائنة بدون الزكاة (الزكاة بند مستقل).',
            'wc_zakat' => 'حساب الزكاة الشرعية / زكاة مستحقة (مثل 21304).',
            'inv_ppe_purchase', 'inv_ppe_sale' => 'عائلة الممتلكات والآلات والمعدات الإجمالية (121) بدون مجمع الإهلاك.',
            'inv_intangible_purchase', 'inv_intangible_disposal' => 'الأصول غير الملموسة الإجمالية (123) بدون مجمع الإطفاء.',
            'cash_opening', 'cash_closing' => 'جذور النقد والصندوق والبنوك (مثل 111 و 112). يمكن اختيار أكثر من جذر.',
            default => $prefixes !== ''
                ? 'البادئات المتوقعة في دليل MyBee: '.$prefixes
                : 'اربط الجذر/الحسابات التي تمثل هذا البند في دليلك.',
        };
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function hintEn(string $key, array $line): string
    {
        $prefixes = implode(' / ', $line['gl_prefixes'] ?? []);

        return match ($key) {
            'net_profit_before_zakat' => 'Auto: all period income − expenses (not manually mapped).',
            'depreciation' => 'Map depreciation expense only — never accumulated depreciation. Expected: '.$prefixes,
            'amortization' => 'Map amortization expense only — never accumulated amortization.',
            'prior_period_adjustments' => 'TB account «Prior period adjustments»; otherwise 0.',
            'wc_tax_payable' => 'Taxes & duties payable excluding zakat (zakat is its own line).',
            'wc_zakat' => 'Zakat payable account (e.g. 21304).',
            'inv_ppe_purchase', 'inv_ppe_sale' => 'Gross PPE family (121) excluding accumulated depreciation.',
            'inv_intangible_purchase', 'inv_intangible_disposal' => 'Gross intangibles (123) excluding accumulated amortization.',
            'cash_opening', 'cash_closing' => 'Cash & bank roots (e.g. 111 and 112). Multiple roots allowed.',
            default => $prefixes !== ''
                ? 'Expected MyBee prefixes: '.$prefixes
                : 'Map the root account(s) that represent this line in your chart.',
        };
    }
}
