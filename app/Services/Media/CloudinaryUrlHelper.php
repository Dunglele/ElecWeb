<?php

namespace App\Services\Media;

class CloudinaryUrlHelper
{
    public function isCloudinaryUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $parsed = parse_url(trim($url));
        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = (string) ($parsed['path'] ?? '');
        $allowedHost = strtolower((string) config('media.cloudinary.delivery_host', 'res.cloudinary.com'));

        return $scheme === 'https'
            && $host === $allowedHost
            && str_contains($path, '/image/upload/');
    }

    /**
     * Inject Cloudinary delivery transforms (`f_auto,q_auto` + optional `c_limit,w_{width}`)
     * into a Cloudinary HTTPS delivery URL. Passes through non-Cloudinary local paths untouched.
     */
    public function transformUrl(?string $url, ?int $width = null): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $clean = trim($url);
        if (! $this->isCloudinaryUrl($clean)) {
            return $clean;
        }

        $marker = '/image/upload/';
        $pos = strpos($clean, $marker);
        if ($pos === false) {
            return $clean;
        }

        $prefix = substr($clean, 0, $pos + strlen($marker));
        $rest = substr($clean, $pos + strlen($marker));

        // Avoid double-injecting if f_auto already present at start of transform segment
        $parts = ['f_auto', 'q_auto'];
        if ($width !== null && $width > 0) {
            $parts[] = 'c_limit';
            $parts[] = 'w_'.min($width, 4000);
        }

        $transform = implode(',', $parts);
        if (str_starts_with($rest, 'f_auto,')) {
            $slashPos = strpos($rest, '/');
            if ($slashPos !== false) {
                $rest = substr($rest, $slashPos + 1);
            }
        }

        return $prefix.$transform.'/'.$rest;
    }

    /**
     * Build responsive `srcset` attribute string for Cloudinary URLs. Returns null for local images.
     *
     * @param  list<int>|null  $widths
     */
    public function buildSrcset(?string $url, ?array $widths = null): ?string
    {
        if (! $this->isCloudinaryUrl($url)) {
            return null;
        }

        $targets = $widths ?? (array) config('media.transforms.responsive_widths', [400, 800, 1200, 1600]);
        $entries = [];
        foreach ($targets as $w) {
            $wInt = (int) $w;
            if ($wInt < 100 || $wInt > 4000) {
                continue;
            }
            $transformed = $this->transformUrl($url, $wInt);
            if ($transformed !== null) {
                $entries[] = "{$transformed} {$wInt}w";
            }
        }

        return $entries !== [] ? implode(', ', $entries) : null;
    }
}
