<?php

namespace App\Helpers;

class CurrencyHelper
{
    public const ISO_CODE = 'SAR';

    /** Official Unicode Saudi Riyal sign, used only where HTML/SVG cannot be rendered. */
    public const SAR_SIGN = "\u{20C1}";

    public const SAR_TEXT = 'ريال';

    private static ?string $svgSource = null;

    /** @var array<string, string> */
    private static array $svgCache = [];

    public static function isoCode(): string
    {
        return self::ISO_CODE;
    }

    public static function normalizeCurrencyDisplay(?string $stored): string
    {
        $v = trim((string) $stored);
        if (
            $v === '' ||
            strcasecmp($v, 'SAR') === 0 ||
            $v === 'ر.س' ||
            $v === 'ر/س' ||
            strcasecmp($v, 'sr') === 0 ||
            $v === '﷼' ||
            $v === self::SAR_TEXT
        ) {
            return self::SAR_SIGN;
        }

        return $v;
    }

    public static function symbolPlain(): string
    {
        return self::SAR_SIGN;
    }

    public static function symbolSvg(bool $print = false): string
    {
        $key = $print ? 'print' : 'ui';
        if (isset(self::$svgCache[$key])) {
            return self::$svgCache[$key];
        }

        $svg = self::svgSource();
        if ($svg === '') {
            return self::$svgCache[$key] = '';
        }

        $fill = $print ? '#1a1a1a' : 'currentColor';
        $size = $print
            ? ' width="13" height="15"'
            : ' width="1em" height="1.12em"';

        $svg = preg_replace('/<\?xml[^>]*\?>/i', '', $svg) ?? $svg;
        $svg = preg_replace('/<defs>.*?<\/defs>/is', '', $svg) ?? $svg;
        $svg = str_replace(['class="cls-1"', "class='cls-1'"], 'fill="'.$fill.'"', $svg);
        $svg = preg_replace('/fill="#231f20"/i', 'fill="'.$fill.'"', $svg) ?? $svg;
        $svg = preg_replace(
            '/<svg\b([^>]*)>/i',
            '<svg$1 class="sar-symbol-svg"'.$size.' aria-hidden="true" focusable="false">',
            $svg,
            1
        ) ?? $svg;

        return self::$svgCache[$key] = trim($svg);
    }

    public static function symbolHtml(bool $print = false): string
    {
        $svg = self::symbolSvg($print);
        if ($svg === '') {
            return '<span class="currency-symbol" role="img" aria-label="Saudi Riyal">'.self::SAR_SIGN.'</span>';
        }

        return '<span class="currency-symbol" role="img" aria-label="Saudi Riyal">'.$svg.'</span>';
    }

    public static function format_currency($amount)
    {
        return number_format((float) $amount, 2).' '.self::symbolHtml();
    }

    /**
     * Accounting display: absolute value, parentheses for negatives (Gulf / IFRS style).
     */
    public static function format_accounting_amount($amount, bool $withCurrency = true): string
    {
        $value = (float) $amount;
        $formatted = number_format(abs($value), 2);
        $suffix = $withCurrency ? ' '.self::symbolHtml() : '';

        if ($value < -0.0001) {
            return '('.$formatted.')'.$suffix;
        }

        return $formatted.$suffix;
    }

    public static function is_negative_amount($amount): bool
    {
        return (float) $amount < -0.0001;
    }

    public static function growth_percent(?float $current, ?float $previous): ?float
    {
        if ($previous === null || abs($previous) < 0.0001) {
            return null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }

    public static function get_format_currency()
    {
        return self::symbolHtml();
    }

    private static function svgSource(): string
    {
        if (self::$svgSource !== null) {
            return self::$svgSource;
        }

        $path = public_path('assets/media/icons/saudi-riyal-symbol.svg');
        if (! is_readable($path)) {
            return self::$svgSource = '';
        }

        return self::$svgSource = trim((string) file_get_contents($path));
    }
}
