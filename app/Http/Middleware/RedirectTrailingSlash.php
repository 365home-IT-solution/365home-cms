<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Laravel khớp route bỏ qua dấu "/" cuối, nên ".../neon/" và ".../neon" cùng trả 200 với cùng nội dung,
// trong khi canonical, sitemap.xml và link nội bộ đều dùng bản KHÔNG có "/" — Semrush/Google crawl được
// cả 2 bản như 2 trang khác nhau. Rule "Redirect Trailing Slashes" trong public/.htaccess không chạy trên
// host hiện tại (Apache rewrite từ .htaccess gốc vào /public/), nên làm ở tầng ứng dụng cho chắc,
// không phụ thuộc web server.
//
// Chỉ GET/HEAD (redirect POST làm mất body) và bỏ qua api/* (app mobile/đối tác gọi trực tiếp, không
// cần SEO, tránh đổi hành vi client). Query string giữ nguyên.
class RedirectTrailingSlash
{
    public function handle(Request $request, Closure $next)
    {
        $path = $request->getPathInfo();

        if (
            $path !== '/'
            && str_ends_with($path, '/')
            && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && ! str_starts_with($path, '/api/')
        ) {
            $query = $request->getQueryString();

            return redirect()->to(
                $request->getSchemeAndHttpHost() . $request->getBaseUrl() . rtrim($path, '/') . ($query !== null ? '?' . $query : ''),
                301
            );
        }

        return $next($request);
    }
}
