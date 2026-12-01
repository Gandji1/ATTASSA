<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class LinkPreviewService
{
    public function fetch(string $url): array
    {
        $cacheKey = 'link_preview_' . md5($url);

        return Cache::remember($cacheKey, 3600, function () use ($url) {
            try {
                $response = Http::timeout(5)->get($url);
                $html = $response->body();

                return [
                    'url'         => $url,
                    'title'       => $this->extractMeta($html, 'og:title') ?: $this->extractTitle($html),
                    'description' => $this->extractMeta($html, 'og:description') ?: $this->extractMeta($html, 'description'),
                    'image'       => $this->extractMeta($html, 'og:image'),
                    'site_name'   => $this->extractMeta($html, 'og:site_name') ?: parse_url($url, PHP_URL_HOST),
                    'type'        => $this->extractMeta($html, 'og:type') ?: 'website',
                ];
            } catch (\Exception $e) {
                return [
                    'url'         => $url,
                    'title'       => null,
                    'description' => null,
                    'image'       => null,
                    'site_name'   => parse_url($url, PHP_URL_HOST),
                    'type'        => 'website',
                ];
            }
        });
    }

    private function extractMeta(string $html, string $property): ?string
    {
        if (preg_match('/<meta[^>]+(?:property|name)=["\']' . preg_quote($property, '/') . '["\'][^>]+content=["\']([^"\']*)["\'][^>]*>/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+(?:property|name)=["\']' . preg_quote($property, '/') . '["\'][^>]*>/i', $html, $m)) {
            return htmlspecialchars_decode(trim($m[1])) ?: null;
        }
        return null;
    }

    private function extractTitle(string $html): ?string
    {
        if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $m)) {
            return htmlspecialchars_decode(trim($m[1]));
        }
        return null;
    }
}
