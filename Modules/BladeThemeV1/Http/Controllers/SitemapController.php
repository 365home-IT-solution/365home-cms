<?php

namespace Modules\BladeThemeV1\Http\Controllers;

use App\Models\ProvinceBranch;
use Illuminate\Routing\Controller;
use Modules\BladeThemeV1\Support\BranchBookConfig;
use Modules\Menu\Entities\MenuItem;
use Modules\Page\Entities\Page;
use Modules\Post\Entities\Post;
use Modules\Product\App\Models\Product;

class SitemapController extends Controller
{
    // URLs bị loại khỏi sitemap (functional/private pages)
    private const EXCLUDED_PATHS = [
        'gio-hang',
        'thanh-toan',
        'thong-tin-dat-phong',
        '/s/',
        'kiem-tra-ten-mien',
        'trang-test',
        'admin',
        'api',
        'cancel',
        'success',
    ];

    public function index()
    {
        // 1. Pages từ menu (động, từ DB)
        $menuItems = MenuItem::whereNull('parent_id')
            ->with(['children.children'])
            ->get();

        $pageUrls = collect();
        $this->flattenMenuItems($menuItems, $pageUrls);

        // Lọc bỏ các URL không cần index
        $pageUrls = $pageUrls->filter(function ($item) {
            foreach (self::EXCLUDED_PATHS as $excluded) {
                if (str_contains($item['url'], $excluded)) {
                    return false;
                }
            }
            return true;
        })->values();

        // Trang tĩnh + trang đích SEO (LandingPages) không nằm trong menu nhưng cần được index.
        foreach (array_merge(['huong-dan-tu-check-in', 'bang-gia', 'uu-dai'], \Modules\BladeThemeV1\Support\LandingPages::slugs()) as $slug) {
            $url = url('/' . $slug);
            if (! $pageUrls->contains('url', $url)) {
                $pageUrls->push(['url' => $url, 'lastmod' => now()->startOfDay()->toAtomString()]);
            }
        }

        // 2. Bài viết đã xuất bản
        $posts = Post::publiclyVisible()
            ->select(['slug', 'updated_at', 'published_at'])
            ->latest('updated_at')
            ->get();

        // 3. Phòng / sản phẩm (type = simple) — liệt kê thẳng URL canonical (có khu vực/chi nhánh
        // khi xác định được, xem BranchBookConfig::resolveLocationForProduct()) thay vì URL phẳng
        // /room/{slug} rồi để Google tự đi theo redirect — sitemap không nên chứa URL redirect.
        // Phòng chưa gắn chi nhánh nào (resolveLocationForProduct trả về null) thì /room/{slug}
        // cũng 404 luôn (renderProductDetail yêu cầu category active) — loại hẳn khỏi sitemap thay
        // vì trỏ vào URL chết.
        $rooms = Product::where([
            'is_activated' => true,
            'type'         => 'simple',
        ])
            ->activeBranch()
            ->with(['categories:id,slug,parent_id', 'roomType:id,slug'])
            ->select(['id', 'slug', 'updated_at', 'room_type_id'])
            ->latest('updated_at')
            ->get()
            ->map(function ($room) {
                $loc = BranchBookConfig::resolveLocationForProduct($room);
                $room->url = $loc
                    ? url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $loc['branch_slug'] . '/' . $room->slug . '/')
                    : null;
                return $room;
            })
            ->filter(fn ($room) => $room->url !== null)
            ->values();

        // 3b. Trang khu vực /{type}/{location} (vd /homestay/can-tho) + trang chi nhánh /{type}/{location}/{slug}
        // (vd /homestay/can-tho/254-xuan-thuy-an-binh-can-tho) — trước đây không có trong sitemap dù là trang
        // chính (đang xếp hạng "homestay cần thơ", nằm trong sitelinks thương hiệu). Chỉ lấy chi nhánh đang hoạt
        // động và xác định được loại hình + khu vực (resolveTypeAndLocationForBranch() null khi chưa có phòng)
        // — cùng URL canonical mà trang chi nhánh / trang khu vực tự khai báo.
        $areaPages = collect();
        $branchPages = collect();
        ProvinceBranch::where('status', true)
            ->with('category')
            ->get()
            ->filter(fn ($pb) => $pb->category && $pb->category->status)
            ->sortBy(fn ($pb) => $pb->category->sort_order)
            ->each(function ($pb) use ($areaPages, $branchPages) {
                $loc = BranchBookConfig::resolveTypeAndLocationForBranch($pb->category);
                if (! $loc || empty($loc['type_url_slug']) || empty($loc['province_slug'])) {
                    return;
                }
                $areaUrl = url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug']);
                if (! $areaPages->contains('url', $areaUrl)) {
                    $areaPages->push(['url' => $areaUrl, 'lastmod' => now()->startOfDay()->toAtomString()]);
                }
                $branchPages->push([
                    'url'     => $areaUrl . '/' . $pb->category->slug,
                    'lastmod' => ($pb->category->updated_at ?? now()->startOfDay())->toAtomString(),
                ]);
            });
        $areaPages = $areaPages->reject(fn ($p) => $pageUrls->contains('url', $p['url']))->values();
        $branchPages = $branchPages->unique('url')->reject(fn ($p) => $pageUrls->contains('url', $p['url']))->values();

        // 4. Mẫu giao diện / dịch vụ (type = service)
        $templates = Product::where([
            'is_activated' => true,
            'type'         => 'service',
        ])
            ->select(['slug', 'updated_at'])
            ->latest('updated_at')
            ->get();

        return response()
            ->view('bladethemev1::sitemap', compact('pageUrls', 'areaPages', 'branchPages', 'posts', 'rooms', 'templates'))
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }

    public function robots()
    {
        $sitemap = url('/sitemap.xml');
        $content = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /api',
            'Disallow: /gio-hang',
            'Disallow: /thanh-toan',
            'Disallow: /thong-tin-dat-phong',
            'Disallow: /s/',
            // Mở riêng /s/can-tho (đã bị index từ trước) để Googlebot đọc được canonical trỏ về
            // /homestay/can-tho (BladeThemeV1Controller::searchProduct()). "$" = chỉ đúng URL này, không
            // kèm query; Google ưu tiên luật dài hơn nên Allow này thắng "Disallow: /s/".
            'Allow: /s/can-tho$',
            'Disallow: /kiem-tra-ten-mien',
            'Disallow: /trang-test',
            'Disallow: /cancel',
            'Disallow: /success',
            '',
            "Sitemap: {$sitemap}",
        ]);

        return response($content, 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400');
    }

    // llms.txt (llmstxt.org) — plain-language site summary for AI crawlers (ChatGPT, Perplexity...),
    // separate from robots.txt/sitemap.xml which are built for traditional search engine crawlers.
    public function llmsTxt()
    {
        $gs   = app(\App\Settings\GeneralSettings::class);
        $name = $gs->brand_name ?: ($gs->og_title ?: config('app.name'));
        $desc = $gs->og_description ?: '';

        $lines = ["# {$name}", ''];

        if ($desc !== '') {
            $lines[] = "> {$desc}";
            $lines[] = '';
        }

        $lines = array_merge($lines, [
            '## Sitemap',
            '',
            '- [Sitemap](' . url('/sitemap.xml') . ')',
            '',
            '## Pages',
            '',
            '- [Tìm phòng](' . route('product.search') . ')',
            '- [Bài viết](' . route('posts.page') . ')',
            '- [Tra cứu booking](' . url('/ticket-booking') . ')',
        ]);

        return response(implode("\n", $lines), 200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400');
    }

    private function flattenMenuItems($items, &$collection, string $parentUrl = ''): void
    {
        foreach ($items as $item) {
            // Menu item trỏ tới 1 Page (qua page_id, hoặc qua linkable_type/linkable_id) đã bị xóa
            // khỏi DB — không có cascade delete khi xóa Page nên hàng menu_items để lại rác, cột
            // `url` vẫn giữ nguyên giá trị cũ khiến sitemap liệt kê URL đã chết mãi mãi. Bỏ qua
            // item này (vẫn duyệt tiếp children) nếu model được trỏ tới không còn tồn tại.
            $isDangling = ($item->page_id && !Page::whereKey($item->page_id)->exists())
                || ($item->linkable_type && $item->linkable_id && !$item->linkable);

            if (!$isDangling) {
                $rawUrl = ltrim($item->url ?? '', '/');

                if (!empty($rawUrl) && !str_starts_with($rawUrl, 'http')) {
                    $collection->push([
                        'url'     => url($rawUrl),
                        'lastmod' => $item->updated_at?->toAtomString() ?? now()->toAtomString(),
                    ]);
                }
            }

            if ($item->children && $item->children->isNotEmpty()) {
                $this->flattenMenuItems($item->children, $collection);
            }
        }
    }
}
