<?php

namespace Modules\Sales\Utils;

use Modules\General\Models\PrefixSetting;
use Modules\General\Models\Transaction;

class SalesUtile
{
    public static function paymentTerms()
    {
        return [
            '0' => __('sales::lang.terms.0'),

            '30' => __('sales::lang.terms.30'),
            '10' => __('sales::lang.terms.10'),
            '6' => __('sales::lang.terms.6'),
            '7' => __('sales::lang.terms.7'),
            '9' => __('sales::lang.terms.9'),
            '90' => __('sales::lang.terms.90'),
        ];
    }

    public static function paymentMethods()
    {
        return [
            'prepaid' => __('sales::lang.payment_methods.prepaid'),
            'cash' => __('sales::lang.payment_methods.cash'),
            'card' => __('sales::lang.payment_methods.card'),
            'bank_check' => __('sales::lang.payment_methods.bank_check'),
            'bank_transfer' => __('sales::lang.payment_methods.bank_transfer'),
        ];
    }

    public static function orderStatuses()
    {
        return [
            'requested' => __('sales::lang.order_status.requested'),
            'filled' => __('sales::lang.order_status.filled'),
            'shipped' => __('sales::lang.order_status.shipped'),
            'delivered' => __('sales::lang.order_status.delivered'),
            'canceled' => __('sales::lang.order_status.canceled'),
        ];
    }

    public static function generateReferenceNumber($type)
    {
        $currentYear = date('Y');
        $type_prefix = '';

        if (in_array($type, ['sell', 'sell-return', 'purchases-return', 'purchases'])) {
            $type_prefix = 'invoices';
        } elseif ($type === 'quotation') {
            $type_prefix = 'quotations';
        }

        $prefixSetting = $type_prefix !== ''
            ? PrefixSetting::where('type', $type_prefix)->first()
            : null;
        $configuredPrefix = trim((string) ($prefixSetting?->prefix ?? ''));
        $prefix = $configuredPrefix !== ''
            ? $configuredPrefix
            : ($type === 'quotation' ? 'QTN' : 'INV00');

        if ($type == 'period') {
            $prefix = 'PERIOD';
        }
        if (in_array($type, ['sell-return', 'purchases-return'])) {
            $prefix = 'RET';
        }

        $transaction = Transaction::where('type', $type)
            ->whereYear('created_at', $currentYear)
            ->latest('id')
            ->first();

        $newNumber = '0001';

        if ($transaction && $transaction->ref_no) {
            $parts = explode('-', $transaction->ref_no);

            if (count($parts) > 1) {
                $yearAndNumber = $parts[1];
                $subParts = explode('/', $yearAndNumber);

                if (count($subParts) > 1) {
                    $year = $subParts[0];
                    $number = $subParts[1];

                    if ($year == $currentYear) {
                        $newNumber = str_pad((int) $number + 1, 4, '0', STR_PAD_LEFT);
                    }
                }
            }
        }

        return $prefix.'-'.$currentYear.'/'.$newNumber;
    }
}
