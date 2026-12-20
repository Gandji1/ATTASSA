<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Référencement : plan du site et robots.txt. Seules les pages d'aperçu public (publications « tout le monde »
 * et annonces en ligne) sont listées : rien de privé n'est jamais exposé aux moteurs de recherche.
 */
class SitemapController extends Controller
{
    public function sitemap()
    {
        $xml = Cache::remember('sitemap.xml', 1800, function () {
            $urls = [[url('/'), now(), 'hourly'], [route('visiteur.marketplace'), now(), 'hourly'], [route('lives.index'), now(), 'always'], [route('pages.index'), now(), 'daily']];

            \App\Models\Page::where('is_published', true)->where('is_banned', false)->orderByDesc('followers_count')->limit(1000)->get(['slug', 'updated_at'])
                ->each(function ($pg) use (&$urls) { $urls[] = [route('pages.show', $pg->slug), $pg->updated_at, 'weekly']; });
            \App\Models\Hashtag::orderByDesc('posts_count')->limit(500)->get(['name', 'updated_at'])
                ->each(function ($h) use (&$urls) { $urls[] = [route('hashtags.show', $h->name), $h->updated_at, 'daily']; });

            Post::publicToAll()->where('posts.postable_type', User::class)->whereNotNull('posts.content')
                ->orderByDesc('posts.id')->limit(2000)->get(['posts.id', 'posts.updated_at'])
                ->each(function ($p) use (&$urls) { $urls[] = [route('share.post', $p->id), $p->updated_at, 'weekly']; });

            MarketplaceListing::whereIn('status', ['active', 'reserved'])->whereNull('group_id')
                ->whereIn('user_id', User::where('is_banned', false)->select('id'))
                ->orderByDesc('id')->limit(2000)->get(['id', 'updated_at'])
                ->each(function ($l) use (&$urls) { $urls[] = [route('share.listing', $l->id), $l->updated_at, 'daily']; });

            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
            foreach ($urls as [$loc, $date, $freq]) {
                $out .= '  <url><loc>'.e($loc).'</loc><lastmod>'.($date ? $date->toAtomString() : now()->toAtomString()).'</lastmod><changefreq>'.$freq.'</changefreq></url>'."\n";
            }

            return $out.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots()
    {
        $lines = [
            'User-agent: *',
            'Allow: /$',
            'Allow: /s/',
            'Allow: /annonces',
            'Allow: /live',
            'Allow: /hashtag/',
            'Allow: /pages',
            'Allow: /recherche',
            'Disallow: /admin',
            'Disallow: /wallet',
            'Disallow: /messages',
            'Disallow: /settings',
            'Disallow: /api',
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
