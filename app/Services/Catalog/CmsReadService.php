<?php

namespace App\Services\Catalog;

use App\Models\CmsContent;
use App\Services\Media\CloudinaryUrlHelper;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

class CmsReadService
{
    public function __construct(
        private readonly ?CloudinaryUrlHelper $cloudinaryUrls = null,
    ) {}

    /** @var list<string> */
    public const PUBLIC_ARTICLE_TYPES = ['guide', 'tech_article', 'faq', 'policy'];

    /** @var list<string> */
    private const ALLOWED_HTML_TAGS = [
        'p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'code', 'pre', 'h2', 'h3', 'h4', 'blockquote', 'a',
    ];

    /** @var list<string> */
    private const DROP_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript', 'template',
    ];

    /** @var ?Collection<int, CmsContent> */
    private ?Collection $publishedCache = null;

    /**
     * Published CMS carousel slides (`type = 'hero_banner'`, `status = 'published'`, `published_at <= now()`).
     * Returns empty list when none are published so UI can fall back to its 3 curated default slides.
     *
     * @return list<array{
     *   id: int,
     *   slug: string,
     *   title: string,
     *   summary: string,
     *   alt: string,
     *   badge_label: ?string,
     *   image: ?string,
     *   image_path: ?string,
     *   desktop_image: ?string,
     *   desktop_srcset: ?string,
     *   mobile_image: ?string,
     *   mobile_srcset: ?string,
     *   width: ?int,
     *   height: ?int,
     *   focal_point: string,
     *   cta_label: ?string,
     *   link: string,
     *   link_url: ?string,
     *   secondary_cta_label: ?string,
     *   secondary_cta_url: ?string,
     *   sort_order: int
     * }>
     */
    public function carouselSlides(int $limit = 6): array
    {
        $items = $this->allPublishedItems()
            ->where('type', 'hero_banner')
            ->take(max(1, min($limit, 12)));

        $urlHelper = $this->cloudinaryUrls ?? new CloudinaryUrlHelper;
        $slides = [];

        foreach ($items as $item) {
            $meta = is_array($item->metadata_json) ? $item->metadata_json : [];

            $safeDesktop = $this->sanitizeSafeImagePath($item->image_path);
            $safeMobile = $this->sanitizeSafeImagePath(isset($meta['mobile_image_path']) ? (string) $meta['mobile_image_path'] : null);
            $safeLink = $this->sanitizeSafeUrl($item->link_url);
            $safeSecondaryUrl = $this->sanitizeSafeUrl(isset($meta['secondary_cta_url']) ? (string) $meta['secondary_cta_url'] : null);
            $focalPoint = $this->sanitizeFocalPoint(isset($meta['focal_point']) ? (string) $meta['focal_point'] : null);

            $desktopOptimized = $urlHelper->transformUrl($safeDesktop, 1440);
            $mobileOptimized = $urlHelper->transformUrl($safeMobile, 768);
            $alt = isset($meta['alt']) && trim((string) $meta['alt']) !== ''
                ? trim((string) $meta['alt'])
                : (string) $item->title;

            $slides[] = [
                'id' => (int) $item->id,
                'slug' => (string) $item->slug,
                'title' => (string) $item->title,
                'summary' => (string) ($item->summary ?? ''),
                'alt' => $alt,
                'badge_label' => isset($meta['badge_label']) && trim((string) $meta['badge_label']) !== '' ? trim((string) $meta['badge_label']) : null,
                'image' => $desktopOptimized,
                'image_path' => $safeDesktop,
                'desktop_image' => $desktopOptimized,
                'desktop_srcset' => $urlHelper->buildSrcset($safeDesktop, [640, 1024, 1440, 1920]),
                'mobile_image' => $mobileOptimized,
                'mobile_srcset' => $urlHelper->buildSrcset($safeMobile, [360, 480, 768]),
                'width' => isset($meta['width']) && is_numeric($meta['width']) ? (int) $meta['width'] : null,
                'height' => isset($meta['height']) && is_numeric($meta['height']) ? (int) $meta['height'] : null,
                'focal_point' => $focalPoint,
                'cta_label' => isset($meta['cta_label']) && trim((string) $meta['cta_label']) !== '' ? trim((string) $meta['cta_label']) : null,
                'link' => $safeLink ?? '/search',
                'link_url' => $safeLink,
                'secondary_cta_label' => isset($meta['secondary_cta_label']) && trim((string) $meta['secondary_cta_label']) !== '' ? trim((string) $meta['secondary_cta_label']) : null,
                'secondary_cta_url' => $safeSecondaryUrl,
                'sort_order' => (int) $item->sort_order,
            ];
        }

        return $slides;
    }

    /**
     * Validate and normalize CSS `object-position` focal point (whitelist keywords or `XX% YY%`).
     */
    public function sanitizeFocalPoint(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return 'center';
        }

        $clean = strtolower(trim($raw));
        $keywordMap = [
            'center' => 'center',
            'top' => 'top',
            'bottom' => 'bottom',
            'left' => 'left',
            'right' => 'right',
            'top-left' => 'left top',
            'top-right' => 'right top',
            'bottom-left' => 'left bottom',
            'bottom-right' => 'right bottom',
            'left top' => 'left top',
            'right top' => 'right top',
            'left bottom' => 'left bottom',
            'right bottom' => 'right bottom',
        ];

        if (isset($keywordMap[$clean])) {
            return $keywordMap[$clean];
        }

        if (preg_match('/^(\d{1,3})%\s+(\d{1,3})%$/', $clean, $m)) {
            $x = min(100, max(0, (int) $m[1]));
            $y = min(100, max(0, (int) $m[2]));

            return "{$x}% {$y}%";
        }

        return 'center';
    }

    /**
     * Latest active published utility bar notice (`type = 'utility_notice'`).
     *
     * @return ?array{id: int, slug: string, title: string, summary: string, link: ?string, link_url: ?string}
     */
    public function utilityNotice(): ?array
    {
        $item = $this->allPublishedItems()->firstWhere('type', 'utility_notice');

        if ($item === null) {
            return null;
        }

        $safeLink = $this->sanitizeSafeUrl($item->link_url);

        return [
            'id' => (int) $item->id,
            'slug' => (string) $item->slug,
            'title' => (string) $item->title,
            'summary' => (string) ($item->summary ?? ''),
            'link' => $safeLink,
            'link_url' => $safeLink,
        ];
    }

    /**
     * Published public articles (`guide`, `tech_article`, `faq`, `policy`).
     *
     * @return list<array{id: int, type: string, slug: string, title: string, summary: string, image_path: ?string, url: string, published_at: ?string}>
     */
    public function publishedArticles(int $limit = 12): array
    {
        return $this->allPublishedItems()
            ->filter(static fn (CmsContent $item): bool => in_array((string) $item->type, self::PUBLIC_ARTICLE_TYPES, true))
            ->take(max(1, min($limit, 50)))
            ->map(fn (CmsContent $item): array => [
                'id' => (int) $item->id,
                'type' => (string) $item->type,
                'slug' => (string) $item->slug,
                'title' => (string) $item->title,
                'summary' => (string) ($item->summary ?? ''),
                'image_path' => $this->sanitizeSafeImagePath($item->image_path),
                'url' => '/guides/'.rawurlencode((string) $item->slug),
                'published_at' => $item->published_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Find a single published public technical guide/article/FAQ/policy by slug.
     * Strictly hides `draft`, `archived`, and future-scheduled (`published_at > now()`) items!
     */
    public function findPublishedArticleBySlug(string $slug): ?CmsContent
    {
        $cleanSlug = trim($slug);
        if ($cleanSlug === '') {
            return null;
        }

        return $this->allPublishedItems()->first(
            static fn (CmsContent $item): bool => (string) $item->slug === $cleanSlug
                && in_array((string) $item->type, self::PUBLIC_ARTICLE_TYPES, true)
        );
    }

    public function resetRequestCache(): void
    {
        $this->publishedCache = null;
    }

    /**
     * Validate and sanitize an optional link URL (allows only safe relative `/...` or `http(s)://`).
     * Strictly rejects `javascript:`, `data:`, `vbscript:`, protocol-relative `//`, and control characters.
     */
    public function sanitizeSafeUrl(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $url = trim($raw);
        if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            if (str_starts_with($url, '//') || str_contains($url, '\\')) {
                return null;
            }

            return $url;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /**
     * Validate and sanitize an optional CMS image path (relative `/...` without traversal, or `http(s)://`).
     */
    public function sanitizeSafeImagePath(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $path = trim($raw);
        if ($path === '' || mb_strlen($path) > 500 || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return null;
        }

        if (str_starts_with($path, '/')) {
            if (str_starts_with($path, '//') || str_contains($path, '..') || str_contains($path, '\\')) {
                return null;
            }

            return $path;
        }

        return $this->sanitizeSafeUrl($path);
    }

    /**
     * Sanitize CMS article HTML body with a strict element & attribute allowlist.
     * Drops `<script>`, `<iframe>`, `<style>`, `<svg>`, event handlers (`on*`), and unsafe `javascript:`/`data:` URLs.
     */
    public function sanitizeBodyHtml(?string $rawBody): string
    {
        $body = trim((string) ($rawBody ?? ''));
        if ($body === '') {
            return '';
        }

        // Plain text without HTML tags -> escape safely into paragraphs
        if (! str_contains($body, '<')) {
            $paragraphs = preg_split('/\R{2,}/', $body) ?: [$body];

            return implode('', array_map(
                static fn (string $p): string => '<p>'.nl2br(e(trim($p)), false).'</p>',
                array_filter($paragraphs, static fn (string $p): bool => trim($p) !== '')
            ));
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prevLibxml = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML(
                '<?xml encoding="UTF-8"><div id="__ew_cms_root__">'.$body.'</div>',
                LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($prevLibxml);
        }

        $root = $dom->getElementById('__ew_cms_root__');
        if (! $root instanceof DOMElement) {
            return '<p>'.e(strip_tags($body)).'</p>';
        }

        $this->sanitizeNodeChildren($root);

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $dom->saveHTML($child);
        }

        return trim($html);
    }

    private function sanitizeNodeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);

                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE || ! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            // Recurse first so nested dangerous elements are stripped before unwrapping
            $this->sanitizeNodeChildren($child);

            if (! in_array($tag, self::ALLOWED_HTML_TAGS, true)) {
                // Unwrap disallowed non-executable tag while keeping sanitized text/safe children
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);

                continue;
            }

            // Strip ALL attributes except validated `href` on `<a>`
            $allowedHref = null;
            if ($tag === 'a' && $child->hasAttribute('href')) {
                $allowedHref = $this->sanitizeSafeUrl($child->getAttribute('href'));
            }

            while ($child->attributes->length > 0) {
                $attr = $child->attributes->item(0);
                if ($attr !== null) {
                    $child->removeAttributeNode($attr);
                }
            }

            if ($tag === 'a' && $allowedHref !== null) {
                $child->setAttribute('href', $allowedHref);
                if (str_starts_with($allowedHref, 'http://') || str_starts_with($allowedHref, 'https://')) {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
    }

    /**
     * Load all currently published CMS items in ONE single query per request (prevents N+1 on Homepage/Layout).
     *
     * @return Collection<int, CmsContent>
     */
    private function allPublishedItems(): Collection
    {
        if ($this->publishedCache !== null) {
            return $this->publishedCache;
        }

        try {
            $this->publishedCache = $this->publishedBaseQuery()
                ->orderBy('sort_order')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get();
        } catch (Throwable) {
            $this->publishedCache = collect();
        }

        return $this->publishedCache;
    }

    /**
     * @return Builder<CmsContent>
     */
    private function publishedBaseQuery(): Builder
    {
        return CmsContent::query()
            ->where('status', 'published')
            ->where(static function (Builder $q): void {
                $q->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }
}
