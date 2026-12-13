<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEO: www.zydemlak.com adresine gelen sayfa isteklerini kalıcı olarak (301) zydemlak.com'a yönlendirir.
 * Sadece GET/HEAD sayfa istekleri yönlendirilir. EİDS dönüşü, API, mobil uygulama, medya ve
 * webhook adresleri hiç yönlendirilmez; bunlar www ile de eskisi gibi çalışmaya devam eder.
 */
class RedirectToCanonicalHost
{
    private const SKIP = [
        'eids/*', 'hesabim/eids/*', 'api/*', 'github-deploy-webhook', 'mobile-draft-media/*',
        'media/*', 'storage/*', 'listing-photo/*', 'livewire/*', 'up', 'konum/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production') || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $canonicalHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! $canonicalHost || $request->getHost() !== 'www.'.$canonicalHost || $request->is(...self::SKIP)) {
            return $next($request);
        }

        return redirect()->to('https://'.$canonicalHost.$request->getRequestUri(), 301);
    }
}
