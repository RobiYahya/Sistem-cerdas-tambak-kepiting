<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MobilePwaController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->boolean('standalone')) {
            return $request->query->has('device')
                ? redirect()->route('dashboard', $request->only('device') + ['source' => 'pwa'])
                : redirect()->route('perangkat.index', ['source' => 'pwa']);
        }

        $productionUrl = $this->productionUrl();
        $qrPath = $productionUrl === null ? null : 'build/pwa-install-'.hash('sha256', $productionUrl).'.png';

        return view('mobile-pwa', [
            'productionUrl' => $productionUrl,
            'qrUrl' => $qrPath !== null && is_file(public_path($qrPath)) ? asset($qrPath) : null,
        ]);
    }

    private function productionUrl(): ?string
    {
        $url = rtrim((string) config('app.url'), '/').'/';
        if (! app()->isProduction() || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if (($parts['scheme'] ?? null) !== 'https' || ($parts['path'] ?? null) !== '/'
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }

        $ip = trim($host, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) ? $url : null;
        }

        return str_contains($host, '.') && ! preg_match('/\.(example|invalid|local|localhost|internal|test|home\.arpa)$/', $host)
            ? $url
            : null;
    }
}
