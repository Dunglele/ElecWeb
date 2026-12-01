<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Catalog\CmsReadService;
use App\Services\Settings\RuntimeSettings;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;

class GuideController extends Controller
{
    public function __construct(
        private readonly CmsReadService $cmsRead,
        private readonly RuntimeSettings $runtimeSettings,
    ) {}

    public function index(): ViewContract|Response
    {
        $articles = $this->cmsRead->publishedArticles(24);
        $storeName = $this->runtimeSettings->storeName();

        if (View::exists('storefront.guides')) {
            return view('storefront.guides', [
                'articles' => $articles,
                'storeName' => $storeName,
            ]);
        }

        $itemsHtml = '';
        foreach ($articles as $article) {
            $itemsHtml .= '<article style="border:1px solid #D0D7DE;border-radius:6px;padding:16px;margin-bottom:12px;background:#fff">'
                .'<h2 style="margin:0 0 6px;font-size:18px;color:#003366">'
                .'<a href="'.e($article['url']).'" style="color:#004A85;text-decoration:none">'.e($article['title']).'</a>'
                .'</h2>'
                .($article['summary'] !== '' ? '<p style="margin:0;color:#4A5568;font-size:14px">'.e($article['summary']).'</p>' : '')
                .'</article>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8">'
            .'<title>Hướng dẫn kỹ thuật &amp; Chính sách | '.e($storeName).'</title>'
            .'<link rel="canonical" href="'.e(url('/guides')).'">'
            .'</head><body style="font-family:Inter,system-ui,sans-serif;max-width:960px;margin:24px auto;padding:0 16px;background:#F4F6F9;color:#1A202C">'
            .'<nav><a href="/">Trang chủ</a> &raquo; Hướng dẫn kỹ thuật</nav>'
            .'<h1 style="color:#003366">Hướng dẫn kỹ thuật &amp; Tài liệu '.e($storeName).'</h1>'
            .($itemsHtml !== '' ? $itemsHtml : '<p>Chưa có bài viết hướng dẫn nào được xuất bản.</p>')
            .'</body></html>';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(string $slug): ViewContract|Response
    {
        $article = $this->cmsRead->findPublishedArticleBySlug($slug);
        if ($article === null) {
            abort(404);
        }

        $safeBodyHtml = $this->cmsRead->sanitizeBodyHtml($article->body);
        $safeImage = $this->cmsRead->sanitizeSafeImagePath($article->image_path);
        $safeLink = $this->cmsRead->sanitizeSafeUrl($article->link_url);
        $storeName = $this->runtimeSettings->storeName();
        $canonical = url('/guides/'.rawurlencode((string) $article->slug));

        if (View::exists('storefront.guide')) {
            return view('storefront.guide', [
                'article' => $article,
                'safeBodyHtml' => $safeBodyHtml,
                'safeImage' => $safeImage,
                'safeLink' => $safeLink,
                'canonical' => $canonical,
                'storeName' => $storeName,
            ]);
        }

        $imageTag = $safeImage !== null
            ? '<figure style="margin:16px 0"><img src="'.e($safeImage).'" alt="'.e((string) $article->title).'" style="max-width:100%;height:auto;border-radius:6px;border:1px solid #D0D7DE"></figure>'
            : '';

        $ctaTag = $safeLink !== null
            ? '<p style="margin-top:16px"><a href="'.e($safeLink).'" style="display:inline-block;padding:8px 14px;background:#004A85;color:#fff;border-radius:4px;text-decoration:none">Xem tài liệu liên quan</a></p>'
            : '';

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8">'
            .'<title>'.e((string) $article->title).' | '.e($storeName).'</title>'
            .'<link rel="canonical" href="'.e($canonical).'">'
            .'</head><body style="font-family:Inter,system-ui,sans-serif;max-width:860px;margin:24px auto;padding:0 16px;background:#F4F6F9;color:#1A202C">'
            .'<nav style="font-size:13px;margin-bottom:12px"><a href="/">Trang chủ</a> &raquo; <a href="/guides">Hướng dẫn</a> &raquo; '.e((string) $article->title).'</nav>'
            .'<article style="background:#fff;border:1px solid #D0D7DE;border-radius:6px;padding:24px">'
            .'<h1 style="margin:0 0 8px;color:#003366">'.e((string) $article->title).'</h1>'
            .(filled($article->summary) ? '<p style="color:#4A5568;font-size:15px">'.e((string) $article->summary).'</p>' : '')
            .$imageTag
            .'<div class="ew-cms-body">'.$safeBodyHtml.'</div>'
            .$ctaTag
            .'</article>'
            .'<footer style="margin-top:16px;font-size:12px;color:#4A5568">'.e($storeName).' — Hotline kỹ thuật: '.e($this->runtimeSettings->hotlineTechnical()).'</footer>'
            .'</body></html>';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
