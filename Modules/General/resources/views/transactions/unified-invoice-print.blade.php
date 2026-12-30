<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $docTitleAr }}</title>
    <style>
        body {
            font-family: dejavusans, DejaVu Sans, sans-serif;
            font-size: 9.5pt;
            color: #222;
            line-height: 1.4;
            direction: rtl;
            text-align: right;
            margin: 0;
            padding: 8px;
        }
        .bi-ar { font-weight: bold; color: #222; font-size: 8.5pt; }
        .bi-en { font-size: 7pt; color: #888; }
        .muted { color: #888; }
        .fs-7 { font-size: 7.5pt; }
        .bold { font-weight: bold; }
        .center { text-align: center; }
        .ltr { direction: ltr; text-align: left; }

        .top-rule {
            border-top: 3px solid {{ $primaryColor }};
            margin: 0 0 12px 0;
            padding: 0;
            height: 0;
        }

        .hdr { width: 100%; border-collapse: collapse; margin: 0 0 12px 0; }
        .hdr td { vertical-align: middle; padding: 0; }
        .hdr .brand-cell { width: 64%; text-align: right; }
        .brand {
            font-size: 15pt;
            font-weight: bold;
            color: #1a1a1a;
            line-height: 1.3;
            margin: 0;
        }
        .logo { width: 36%; text-align: left; }
        .logo img {
            max-width: 132px;
            max-height: 72px;
        }

        .title-wrap {
            text-align: center;
            padding: 9px 0 8px 0;
            margin: 0 0 8px 0;
            border-bottom: 2px solid {{ $primaryColor }};
        }
        .title-ar { font-size: 13pt; font-weight: bold; color: #222; text-align: center; }
        .title-en { font-size: 8.5pt; color: #888; text-align: center; margin-top: 2px; }
        .badge { margin-top: 4px; font-size: 7.5pt; color: #1a1a1a; text-align: center; }

        .info { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .info td {
            border: 1px solid #e8e8e8;
            padding: 6px 8px;
            vertical-align: top;
            font-size: 8.5pt;
            background-color: #ffffff;
        }
        .info .lbl { width: 18%; border-right: 3px solid {{ $primaryColor }}; }
        .info .val { width: 32%; }

        .parties { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .parties .ph {
            width: 49%;
            text-align: right;
            padding: 6px 10px;
            border: 1px solid #e8e8e8;
            border-top: 3px solid {{ $primaryColor }};
            background-color: #ffffff;
            font-size: 9pt;
            vertical-align: middle;
        }
        .parties .pgap { width: 2%; border: 0; padding: 0; background-color: #ffffff; }
        .parties .pb {
            width: 49%;
            padding: 8px 10px;
            border: 1px solid #e8e8e8;
            border-top: 0;
            font-size: 8.5pt;
            line-height: 1.5;
            background-color: #ffffff;
            vertical-align: top;
        }
        .parties .name { font-size: 10pt; font-weight: bold; margin-bottom: 4px; }
        .parties .addr-line { font-size: 7.5pt; color: #666; line-height: 1.45; }
        .parties .addr-line.ltr { direction: ltr; text-align: left; }

        table.lines {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            table-layout: fixed;
        }
        table.lines th,
        table.lines td {
            padding: 7px 6px;
            font-size: 8pt;
            vertical-align: middle;
            background-color: #ffffff;
            overflow: hidden;
        }
        table.lines th {
            background-color: #fafafa;
            color: #333;
            font-size: 7.5pt;
            font-weight: bold;
            border-bottom: 2px solid {{ $primaryColor }};
            border-top: 1px solid #e8e8e8;
            line-height: 1.35;
        }
        table.lines th .en {
            display: block;
            font-size: 6.5pt;
            font-weight: normal;
            color: #888;
            margin-top: 1px;
        }
        table.lines td { border-bottom: 1px solid #eeeeee; }
        table.lines .col-seq { width: 4%; text-align: center; color: #888; }
        table.lines .col-desc {
            width: 29%;
            text-align: right;
            vertical-align: top;
            padding-right: 8px;
            word-wrap: break-word;
        }
        table.lines .col-qty { width: 8%; text-align: center; direction: ltr; white-space: nowrap; }
        table.lines .col-money {
            width: 12%;
            text-align: right;
            direction: ltr;
            white-space: nowrap;
            padding-left: 4px;
            padding-right: 6px;
        }
        table.lines .col-pct { width: 8%; text-align: center; direction: ltr; white-space: nowrap; }
        table.lines .col-total {
            width: 16%;
            text-align: right;
            direction: ltr;
            white-space: nowrap;
            font-weight: bold;
            padding-left: 4px;
            padding-right: 6px;
        }
        table.lines th.col-money,
        table.lines th.col-total { text-align: right; direction: rtl; }
        .item { font-weight: bold; line-height: 1.35; }
        .sku { font-size: 7pt; color: #888; line-height: 1.3; margin-top: 2px; }

        .foot-layout { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .foot-layout td { vertical-align: top; background-color: #ffffff; }
        .foot-totals-wrap { padding-left: 10px; }
        .foot { width: 100%; border-collapse: collapse; }
        .foot .fh {
            text-align: right;
            padding: 6px 12px;
            border: 1px solid #e8e8e8;
            border-top: 3px solid {{ $primaryColor }};
            background-color: #ffffff;
            font-size: 9pt;
            vertical-align: middle;
        }
        .foot .fb {
            padding: 0;
            border: 1px solid #e8e8e8;
            border-top: 0;
            background-color: #ffffff;
            vertical-align: top;
        }
        .foot .fb.fb-solo {
            border-top: 3px solid {{ $primaryColor }};
        }
        .label-bi { line-height: 1.45; white-space: normal; }
        .label-bi .ar { font-weight: bold; font-size: 8.5pt; color: #222; }
        .label-bi .sep { color: #c8c8c8; margin: 0 5px; font-weight: normal; }
        .label-bi .en { color: #888; font-size: 7.5pt; font-weight: normal; }
        .foot-qr-free {
            text-align: center;
            vertical-align: middle;
            padding: 0 8px 0 0;
            border: 0;
            background: transparent;
        }
        .qr-cap-bi { margin-bottom: 8px; line-height: 1.35; }
        .qr-cap-bi .ar { font-weight: bold; color: #666; font-size: 7.5pt; }
        .qr-cap-bi .en { color: #888; font-size: 7pt; }
        .qr-cap-bi .sep { color: #ccc; margin: 0 5px; }
        .qr-svg-wrap { display: inline-block; line-height: 0; }
        .qr-svg-wrap svg { width: 145px; height: 145px; max-width: 145px; max-height: 145px; }

        .totals { width: 100%; border-collapse: collapse; }
        .totals td {
            padding: 6px 12px;
            font-size: 8.5pt;
            border-bottom: 1px solid #eeeeee;
            background-color: #ffffff;
        }
        .totals tr:last-child td { border-bottom: 0; }
        .totals .k { width: 65%; line-height: 1.45; vertical-align: middle; }
        .totals .v {
            text-align: left;
            font-weight: bold;
            width: 35%;
            white-space: nowrap;
            vertical-align: middle;
        }
        .totals tr.grand td {
            background-color: {{ $primarySoft }};
            color: #222;
            font-size: 10pt;
            font-weight: bold;
            border-top: 2px solid {{ $primaryColor }};
            border-bottom: 0;
        }
        .totals tr.grand .v { color: #1a1a1a; }
        .sar-amount {
            display: inline-block;
            direction: ltr;
            white-space: nowrap;
            line-height: 1;
        }
        .sar-symbol-svg {
            width: 13px;
            height: 15px;
            margin-right: 4px;
            vertical-align: -2px;
        }
        .sar-amount-value {
            vertical-align: middle;
        }
        .grand-words-ar {
            margin-top: 6px;
            font-size: 7.5pt;
            font-weight: normal;
            color: #555;
            line-height: 1.45;
        }
        .grand-words-en {
            margin-top: 3px;
            font-size: 7pt;
            font-weight: normal;
            color: #888;
            direction: ltr;
            text-align: left;
            line-height: 1.4;
        }
        .notes {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 8px 0;
        }
        .notes .nh {
            text-align: right;
            padding: 6px 12px;
            border: 1px solid #e8e8e8;
            border-top: 3px solid {{ $primaryColor }};
            background-color: #ffffff;
            font-size: 9pt;
        }
        .notes .nb {
            padding: 8px 12px;
            border: 1px solid #e8e8e8;
            border-top: 0;
            background-color: #ffffff;
            font-size: 8.5pt;
            line-height: 1.5;
        }
        .notes .note-label { font-weight: bold; color: #222; }
        .notes .note-text { color: #444; margin-top: 2px; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0; }
        }
    </style>
    @if (!empty($autoPrint))
        <script>
            window.onload = function () { window.print(); };
            window.onafterprint = function () {
                @if (!empty($afterPrintUrl))
                    window.location.href = @json($afterPrintUrl);
                @endif
            };
        </script>
    @endif
</head>
<body>
@php
    $money = static fn ($v): string => number_format((float) $v, 2);
    $localeAr = $localeAr ?? true;
    $seller = $seller ?? ['name' => '—', 'address' => '', 'address_lines' => [], 'vat' => '', 'cr' => '', 'mobile' => ''];
    $buyer = $buyer ?? ['name' => '—', 'address' => '', 'address_lines' => [], 'vat' => '', 'cr' => '', 'mobile' => ''];
    $sellerAddressLines = $seller['address_lines'] ?? (filled($seller['address'] ?? null) ? [(string) $seller['address']] : []);
    $buyerAddressLines = $buyer['address_lines'] ?? (filled($buyer['address'] ?? null) ? [(string) $buyer['address']] : []);
    $showQr = $showQr ?? true;
    $showDueDate = $showDueDate ?? true;
    $showPaymentStatus = $showPaymentStatus ?? true;
    $showPaidDue = $showPaidDue ?? true;
    $showDocBadge = $showDocBadge ?? true;
    $showTotalsHeading = $showTotalsHeading ?? true;
    $numberLabelAr = $numberLabelAr ?? 'رقم الفاتورة';
    $numberLabelEn = $numberLabelEn ?? 'Invoice No.';
    $issueLabelAr = $issueLabelAr ?? 'تاريخ الإصدار';
    $issueLabelEn = $issueLabelEn ?? 'Issue Date';
    $statusLabelAr = $statusLabelAr ?? 'حالة الدفع';
    $statusLabelEn = $statusLabelEn ?? 'Payment Status';
    $documentNotes = $documentNotes ?? [];
    $logoFit = (! empty($logoSrc))
        ? \App\Support\CompanyDocumentLogo::fitBox($logoSrc, $company ?? null, 132, 72)
        : null;
    $logoWidth = (int) ($logoWidth ?? ($logoFit['width'] ?? 0));
    $logoHeight = (int) ($logoHeight ?? ($logoFit['height'] ?? 72));
@endphp

<div class="top-rule"></div>

<table class="hdr">
    <tr>
        <td class="brand-cell">
            <div class="brand">{{ $seller['name'] }}</div>
        </td>
        <td class="logo">
            @if (!empty($logoSrc))
                <img src="{{ $logoSrc }}" alt="Logo" @if ($logoWidth > 0) width="{{ $logoWidth }}" @endif height="{{ $logoHeight }}">
            @endif
        </td>
    </tr>
</table>

<div class="title-wrap">
    <div class="title-ar">{{ $docTitleAr }}</div>
    <div class="title-en">{{ $docTitleEn }}</div>
    @if ($showDocBadge)
        <div class="badge">{{ $docBadgeAr }} · {{ $docBadgeEn }}</div>
    @endif
</div>

<table class="info">
    <tr>
        <td class="lbl">
            <div class="bi-ar">{{ $numberLabelAr }}</div>
            <div class="bi-en">{{ $numberLabelEn }}</div>
        </td>
        <td class="val ltr bold">{{ $transaction->ref_no }}</td>
        <td class="lbl">
            <div class="bi-ar">{{ $issueLabelAr }}</div>
            <div class="bi-en">{{ $issueLabelEn }}</div>
        </td>
        <td class="val ltr">{{ $issueDate }}</td>
    </tr>
    @if ($showDueDate || $showPaymentStatus)
    <tr>
        @if ($showDueDate)
        <td class="lbl">
            <div class="bi-ar">تاريخ الاستحقاق</div>
            <div class="bi-en">Due Date</div>
        </td>
        <td class="val ltr" @if (! $showPaymentStatus) colspan="3" @endif>{{ $dueDate !== '' ? $dueDate : '-' }}</td>
        @endif
        @if ($showPaymentStatus)
        <td class="lbl">
            <div class="bi-ar">{{ $statusLabelAr }}</div>
            <div class="bi-en">{{ $statusLabelEn }}</div>
        </td>
        <td class="val" @if (! $showDueDate) colspan="3" @endif>
            <div class="bi-ar">{{ $paymentStatusLabel }}</div>
            <div class="bi-en">{{ $paymentStatusLabelEn }}</div>
        </td>
        @endif
    </tr>
    @endif
    @if ($isReturn && !empty($parentRef))
        <tr>
            <td class="lbl">
                <div class="bi-ar">المستند الأصلي</div>
                <div class="bi-en">Original Document</div>
            </td>
            <td class="val ltr bold" colspan="3">{{ $parentRef }}</td>
        </tr>
    @endif
</table>

<table class="parties">
    <tr>
        <td class="ph" width="49%">
            <div class="bi-ar">{{ $sellerRoleAr }}</div>
            <div class="bi-en">{{ $sellerRoleEn }}</div>
        </td>
        <td class="pgap" width="2%">&nbsp;</td>
        <td class="ph" width="49%">
            <div class="bi-ar">{{ $buyerRoleAr }}</div>
            <div class="bi-en">{{ $buyerRoleEn }}</div>
        </td>
    </tr>
    <tr>
        <td class="pb" width="49%">
            <div class="name">{{ $seller['name'] }}</div>
            @foreach ($sellerAddressLines as $addrLine)
                <div class="addr-line {{ $localeAr ? '' : 'ltr' }}">{{ $addrLine }}</div>
            @endforeach
            @if (($seller['vat'] ?? '') !== '')
                <div style="margin-top:4px;">
                    @if ($localeAr)
                        <span class="bi-ar">الرقم الضريبي</span>
                    @else
                        <span class="bi-en">VAT</span>
                    @endif
                    <span class="ltr"> {{ $seller['vat'] }}</span>
                </div>
            @endif
            @if (($seller['cr'] ?? '') !== '')
                <div>
                    @if ($localeAr)
                        <span class="bi-ar">السجل التجاري</span>
                    @else
                        <span class="bi-en">CR</span>
                    @endif
                    <span class="ltr"> {{ $seller['cr'] }}</span>
                </div>
            @endif
            @if (($seller['mobile'] ?? '') !== '')
                <div>
                    @if ($localeAr)
                        <span class="bi-ar">الجوال</span>
                    @else
                        <span class="bi-en">Mobile</span>
                    @endif
                    <span class="ltr"> {{ $seller['mobile'] }}</span>
                </div>
            @endif
        </td>
        <td class="pgap" width="2%">&nbsp;</td>
        <td class="pb" width="49%">
            <div class="name">{{ $buyer['name'] }}</div>
            @foreach ($buyerAddressLines as $addrLine)
                <div class="addr-line {{ $localeAr ? '' : 'ltr' }}">{{ $addrLine }}</div>
            @endforeach
            @if (($buyer['vat'] ?? '') !== '')
                <div style="margin-top:4px;">
                    @if ($localeAr)
                        <span class="bi-ar">الرقم الضريبي</span>
                    @else
                        <span class="bi-en">VAT</span>
                    @endif
                    <span class="ltr"> {{ $buyer['vat'] }}</span>
                </div>
            @else
                <div class="muted fs-7">{{ $localeAr ? 'لا يوجد رقم ضريبي' : 'No VAT number' }}</div>
            @endif
            @if (($buyer['cr'] ?? '') !== '')
                <div>
                    @if ($localeAr)
                        <span class="bi-ar">السجل التجاري</span>
                    @else
                        <span class="bi-en">CR</span>
                    @endif
                    <span class="ltr"> {{ $buyer['cr'] }}</span>
                </div>
            @endif
            @if (($buyer['mobile'] ?? '') !== '')
                <div>
                    @if ($localeAr)
                        <span class="bi-ar">الجوال</span>
                    @else
                        <span class="bi-en">Mobile</span>
                    @endif
                    <span class="ltr"> {{ $buyer['mobile'] }}</span>
                </div>
            @endif
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th class="col-seq">#</th>
            <th class="col-desc">البيان<span class="en">Description</span></th>
            <th class="col-qty">الكمية<span class="en">Qty</span></th>
            <th class="col-money">السعر<span class="en">Unit Price</span></th>
            <th class="col-money">الخصم<span class="en">Discount</span></th>
            <th class="col-pct">الضريبة %<span class="en">VAT %</span></th>
            <th class="col-money">قيمة الضريبة<span class="en">VAT Amt</span></th>
            <th class="col-total">الإجمالي<span class="en">Total</span></th>
        </tr>
    </thead>
    <tbody>
        @forelse ($lineRows as $row)
            <tr>
                <td class="col-seq">{{ $row['seq'] }}</td>
                <td class="col-desc">
                    <div class="item">{{ $row['name'] }}</div>
                </td>
                <td class="col-qty">
                    {{ $money($row['qty']) }}
                    @if ($row['unit'] !== '')
                        <span class="muted">({{ $row['unit'] }})</span>
                    @endif
                </td>
                <td class="col-money">{{ $money($row['unit_price']) }}</td>
                <td class="col-money">{{ $money($row['discount']) }}</td>
                <td class="col-pct">{{ $row['tax_percent'] }}%</td>
                <td class="col-money">{{ $money($row['tax']) }}</td>
                <td class="col-total">{{ $money($row['total']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="center muted">-</td>
            </tr>
        @endforelse
    </tbody>
</table>

<table class="foot-layout">
    <tr>
        @if ($showQr)
        <td width="30%" class="foot-qr-free">
            <div class="qr-cap-bi">
                @if (!empty($hasZatcaQr))
                    <span class="ar">رمز المرحلة الثانية</span>
                    <span class="sep">·</span>
                    <span class="en">ZATCA Phase 2 QR</span>
                @else
                    <span class="ar">رمز الفاتورة</span>
                    <span class="sep">·</span>
                    <span class="en">Invoice QR</span>
                @endif
            </div>
            <div class="qr-svg-wrap">{!! $qrCode !!}</div>
        </td>
        <td width="3%">&nbsp;</td>
        @endif
        <td width="{{ $showQr ? '67%' : '100%' }}" class="foot-totals-wrap">
            <table class="foot">
                @if ($showTotalsHeading)
                <tr>
                    <td class="fh">
                        <span class="label-bi">
                            <span class="ar">ملخص المبالغ</span>
                            <span class="sep">·</span>
                            <span class="en">Totals</span>
                        </span>
                    </td>
                </tr>
                @endif
                <tr>
                    <td class="fb {{ $showTotalsHeading ? '' : 'fb-solo' }}">
                        <table class="totals">
                            @php
                                $printTotalDiscount = round((float) ($totalDiscount ?? (($totalLineDiscount ?? 0) + ($invoiceDiscount ?? 0))), 2);
                                $printAmountBeforeDiscount = round((float) ($amountBeforeDiscount ?? (($subtotalExVat ?? 0) + $printTotalDiscount)), 2);
                            @endphp
                            @if ($printTotalDiscount > 0)
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">المبلغ قبل الخصم</span>
                                        <span class="sep">·</span>
                                        <span class="en">Amount before discount</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($printAmountBeforeDiscount) }}</td>
                            </tr>
                            @if (($totalLineDiscount ?? 0) > 0 && ($invoiceDiscount ?? 0) > 0)
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">خصم البنود</span>
                                        <span class="sep">·</span>
                                        <span class="en">Line discount</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($totalLineDiscount) }}</td>
                            </tr>
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">خصم الفاتورة</span>
                                        <span class="sep">·</span>
                                        <span class="en">Invoice discount</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($invoiceDiscount) }}</td>
                            </tr>
                            @else
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">الخصم</span>
                                        <span class="sep">·</span>
                                        <span class="en">Discount</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($printTotalDiscount) }}</td>
                            </tr>
                            @endif
                            @endif
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">المجموع قبل الضريبة</span>
                                        <span class="sep">·</span>
                                        <span class="en">Subtotal (ex-VAT)</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($subtotalExVat) }}</td>
                            </tr>
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">ضريبة القيمة المضافة</span>
                                        <span class="sep">·</span>
                                        <span class="en">VAT Total</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($vatTotal) }}</td>
                            </tr>
                            <tr class="grand">
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">الإجمالي شامل الضريبة</span>
                                        <span class="sep">·</span>
                                        <span class="en">Total with Tax</span>
                                    </span>
                                    @if ($amountWordsAr !== '')
                                        <div class="grand-words-ar">{{ $amountWordsAr }}</div>
                                    @endif
                                    @if ($amountWordsEn !== '')
                                        <div class="grand-words-en">{{ $amountWordsEn }}</div>
                                    @endif
                                </td>
                                <td class="v">
                                    <span class="sar-amount">
                                        @if (!empty($riyalSymbolSvg))
                                            {!! $riyalSymbolSvg !!}
                                        @endif
                                        <span class="sar-amount-value">{{ $money($grandTotal) }}</span>
                                    </span>
                                </td>
                            </tr>
                            @if ($showPaidDue)
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">المدفوع</span>
                                        <span class="sep">·</span>
                                        <span class="en">Paid</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($paidAmount) }}</td>
                            </tr>
                            <tr>
                                <td class="k">
                                    <span class="label-bi">
                                        <span class="ar">المتبقي</span>
                                        <span class="sep">·</span>
                                        <span class="en">Amount Due</span>
                                    </span>
                                </td>
                                <td class="v">{{ $money($dueAmount) }}</td>
                            </tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

@if (!empty($documentNotes))
    <table class="notes">
        <tr>
            <td class="nh">
                <span class="label-bi">
                    <span class="ar">معلومات العرض</span>
                    <span class="sep">·</span>
                    <span class="en">Quotation Details</span>
                </span>
            </td>
        </tr>
        <tr>
            <td class="nb">
                @foreach ($documentNotes as $note)
                    <div style="margin-bottom: 6px;">
                        <div class="note-label">{{ $note['labelAr'] }} · {{ $note['labelEn'] }}</div>
                        <div class="note-text">
                            @if (!empty($note['html']))
                                {!! $note['text'] !!}
                            @else
                                {{ $note['text'] }}
                            @endif
                        </div>
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

</body>
</html>
