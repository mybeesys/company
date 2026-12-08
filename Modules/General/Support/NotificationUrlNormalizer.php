<?php

namespace Modules\General\Support;

/**
 * Repair legacy / mistyped notification deep-links without rewriting stored rows.
 */
final class NotificationUrlNormalizer
{
    public static function normalize(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if ($path === '') {
            return $url;
        }

        $path = self::rewritePath($path);

        $query = $parts['query'] ?? '';
        if (self::isBareFinancialYearsIndex($path) && $query === '') {
            $path = '/accounting-settings';
            $query = 'tab=financial-year';
        }

        $rebuilt = ($parts['scheme'] ?? null) && ($parts['host'] ?? null)
            ? ($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''))
            : '';

        $rebuilt .= $path;
        if ($query !== '') {
            $rebuilt .= '?'.$query;
        }
        if (! empty($parts['fragment'])) {
            $rebuilt .= '#'.$parts['fragment'];
        }

        return $rebuilt !== '' ? $rebuilt : $url;
    }

    private static function rewritePath(string $path): string
    {
        $trimmed = rtrim($path, '/') ?: '/';

        if ($trimmed === '/journal-entry') {
            return '/journal-entry-index';
        }

        // Legacy employee deep-link pointed at a non-GET path (/employee/{id}).
        // Real HTML show page is /employee/show/{id}.
        if (preg_match('#^/employee/(\d+)$#', $trimmed, $m)) {
            return '/employee/show/'.$m[1];
        }

        return $path;
    }

    private static function isBareFinancialYearsIndex(string $path): bool
    {
        $trimmed = rtrim($path, '/') ?: '/';

        // API JSON index — never a browser destination.
        return $trimmed === '/accounting/financial-years';
    }
}
