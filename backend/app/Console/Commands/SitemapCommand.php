<?php

namespace App\Console\Commands;

use App\Models;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SitemapCommand extends Command
{
    protected $signature = 'site:sitemap';

    protected $description = 'Write sitemap.xml and robots.txt for the domain in APP_URL';

    private const PAGES = [
        '', 'shrine', 'shrine/welcome', 'shrine/history', 'shrine/apparition-sites', 'shrine/visionaries', 'shrine/messages',
        'shrine/places', 'shrine/schedule', 'shrine/communities', 'shrine/pastoral-team', 'shrine/faq',
        'pilgrimage', 'pilgrimage/why-kibeho', 'pilgrimage/plan', 'pilgrimage/practical-guidelines',
        'pilgrimage/annual-celebrations', 'pilgrimage/accommodation', 'pilgrimage/how-to-get-here',
        'spirituality', 'spirituality/prayer-intentions', 'spirituality/mass-request', 'spirituality/light-a-candle',
        'spirituality/novena', 'spirituality/share-testimony', 'spirituality/official-prayers', 'spirituality/meditations',
        'spirituality/confessions', 'news', 'news/videos', 'gallery', 'support', 'support/vision', 'support/projects',
        'support/get-involved', 'support/master-plan', 'support/transparency', 'support/partners', 'contact', 'privacy',
    ];

    public function handle(): int
    {
        $base = rtrim((string) config('app.url'), '/').'/en';
        $paths = self::PAGES;
        foreach ([
            'news' => Models\NewsPost::class,
            'pilgrimages' => Models\UpcomingPilgrimage::class,
            'pilgrimage/accommodation' => Models\Facility::class,
            'shrine/visionaries' => Models\Visionary::class,
            'shrine/communities' => Models\Community::class,
            'support/projects' => Models\ShrineProject::class,
        ] as $prefix => $class) {
            foreach ($class::query()->where('is_published', true)->pluck('slug') as $slug) {
                $paths[] = $prefix.'/'.$slug;
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($paths as $path) {
            $xml .= '  <url><loc>'.e(rtrim($base.'/'.$path, '/')).'</loc></url>'."\n";
        }
        File::put(public_path('sitemap.xml'), $xml."</urlset>\n");

        // The demo must not compete with kibeho.org in search results.
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $robots = str_starts_with($host, 'demo.')
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /docs\n\nSitemap: ".rtrim((string) config('app.url'), '/')."/sitemap.xml\n";
        File::put(public_path('robots.txt'), $robots);
        $this->info(count($paths).' addresses written.');

        return self::SUCCESS;
    }
}
