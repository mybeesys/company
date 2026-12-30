<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Logo of the tenant company (general settings), for documents the company issues.
 * Never falls back to the My Bee product mark.
 */
final class CompanyDocumentLogo
{
    public static function companyRow(): ?object
    {
        if (! function_exists('get_company_id')) {
            return null;
        }

        $id = (int) (get_company_id() ?: 0);
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::connection('mysql')->table('companies')->find($id);
        } catch (\Throwable) {
            return null;
        }

        return $row ?: null;
    }

    public static function relativePath(?object $company): ?string
    {
        if (! $company) {
            return null;
        }

        foreach (['logo', 'logo_path', 'image', 'company_logo'] as $col) {
            if (empty($company->{$col})) {
                continue;
            }
            $raw = trim((string) $company->{$col});
            if ($raw === '') {
                continue;
            }
            if (preg_match('#^https?://#i', $raw)) {
                return $raw;
            }
            $normalized = TenantPublicImage::normalizeRelative($raw);

            return $normalized ?: $raw;
        }

        return null;
    }

    public static function absolutePath(?object $company): ?string
    {
        $relative = self::relativePath($company);
        if ($relative === null || preg_match('#^https?://#i', $relative)) {
            return null;
        }

        $located = TenantPublicImage::locate($relative);
        if ($located) {
            return $located;
        }

        $public = public_path(ltrim($relative, '/'));
        if (is_file($public)) {
            return $public;
        }

        return null;
    }

    public static function src(?object $company, bool $forPdf = false): ?string
    {
        $relative = self::relativePath($company);
        if ($relative === null) {
            return null;
        }

        if (preg_match('#^https?://#i', $relative)) {
            return $relative;
        }

        if ($forPdf) {
            return self::absolutePath($company);
        }

        // Embed when the file is on disk so print/preview does not depend on
        // tenant storage URL quirks (nginx 403 / missing /storage/tenant… segment).
        $dataUri = self::dataUri($company);
        if ($dataUri !== null) {
            return $dataUri;
        }

        if (function_exists('resolve_public_storage_url')) {
            $url = resolve_public_storage_url($relative);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    public static function dataUri(?object $company): ?string
    {
        $path = self::absolutePath($company);
        if (! $path || ! is_readable($path)) {
            return null;
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }

        $mime = TenantPublicImage::detectedMime($path) ?? 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }

    public static function currentSrc(bool $forPdf = false): ?string
    {
        return self::src(self::companyRow(), $forPdf);
    }

    /**
     * Fit the logo inside a print box without changing its aspect ratio.
     *
     * @return array{width: int, height: int}|null
     */
    public static function fitBox(?string $logoSrc, ?object $company, int $maxWidth = 132, int $maxHeight = 72): ?array
    {
        $size = self::imageSize($logoSrc, $company);
        if ($size === null) {
            return null;
        }

        [$width, $height] = $size;
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $scale = min($maxWidth / $width, $maxHeight / $height);

        return [
            'width' => max(1, (int) round($width * $scale)),
            'height' => max(1, (int) round($height * $scale)),
        ];
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private static function imageSize(?string $logoSrc, ?object $company): ?array
    {
        $path = self::absolutePath($company);
        if (is_string($path) && is_file($path)) {
            $info = @getimagesize($path);
            if (is_array($info)) {
                return [(int) $info[0], (int) $info[1]];
            }
        }

        if (! is_string($logoSrc) || $logoSrc === '') {
            return null;
        }

        if (is_file($logoSrc)) {
            $info = @getimagesize($logoSrc);
            if (is_array($info)) {
                return [(int) $info[0], (int) $info[1]];
            }
        }

        if (preg_match('#^data:image/[^;]+;base64,(.+)$#s', $logoSrc, $match)) {
            $binary = base64_decode($match[1], true);
            if ($binary !== false && $binary !== '') {
                $info = @getimagesizefromstring($binary);
                if (is_array($info)) {
                    return [(int) $info[0], (int) $info[1]];
                }
            }
        }

        return null;
    }

    public static function currentPdfBase64(): string
    {
        $path = self::absolutePath(self::companyRow());
        if (! $path || ! is_readable($path)) {
            return '';
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return '';
        }

        return base64_encode($binary);
    }
}
