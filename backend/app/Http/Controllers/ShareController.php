<?php

namespace App\Http\Controllers;

use App\Support\Locale;
use App\Support\Publications;
use Illuminate\Http\Request;

/**
 * The link people send on WhatsApp, Facebook and the like.
 * Apps that build a link preview read the title, text and picture here;
 * people are sent straight on to the page itself.
 */
class ShareController extends Controller
{
    public function show(Request $request, string $type, string $slug)
    {
        $record = Publications::find($type, $slug, true);
        abort_unless(Publications::visible($record) && Publications::path($type, $record), 404);

        $locale = Locale::sanitizeCode($request->query('l'));
        $locale = $locale && in_array($locale, Locale::publicCodes(), true) ? $locale : Locale::default();
        $via = in_array($request->query('via'), Publications::SOURCES, true) ? $request->query('via') : 'link';

        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        $page = $root.'/'.$locale.Publications::path($type, $record);
        $target = $page.'?s='.$via;
        $preview = Publications::preview($type, $record, $locale);
        $image = $preview['image'] ?: '/images/sanctuary/hero.jpg';
        $image = str_starts_with($image, 'http') ? $image : $root.'/'.ltrim($image, '/');
        $site = 'Shrine of Our Lady of Kibeho';

        $e = fn (?string $value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = $e($preview['title']);
        $description = $e($preview['description'] ?: $site);

        $html = <<<HTML
        <!doctype html>
        <html lang="{$e($locale)}">
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{$title} | {$e($site)}</title>
        <meta name="description" content="{$description}">
        <meta property="og:type" content="article">
        <meta property="og:site_name" content="{$e($site)}">
        <meta property="og:title" content="{$title}">
        <meta property="og:description" content="{$description}">
        <meta property="og:image" content="{$e($image)}">
        <meta property="og:url" content="{$e($page)}">
        <meta name="twitter:card" content="summary_large_image">
        <link rel="canonical" href="{$e($page)}">
        <meta http-equiv="refresh" content="0; url={$e($target)}">
        <script>location.replace({$this->js($target)});</script>
        </head>
        <body style="font-family:system-ui,sans-serif;padding:2rem">
        <p><a href="{$e($target)}">{$title}</a></p>
        </body>
        </html>
        HTML;

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=300');
    }

    private function js(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
