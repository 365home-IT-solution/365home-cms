<?php

namespace Modules\BladeThemeV1\Http\Controllers;

use App\Settings\GeneralSettings;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Category\Entities\Category;
use Modules\Page\Entities\Page;
use Modules\Page\Entities\PageComponent;
use Modules\BladeThemeV1\Traits\HandleColorTrait;
use Modules\BladeThemeV1\Support\BranchBookConfig;
use Modules\Post\Entities\Post;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\RoomType;
use App\Models\Province;
use App\Models\ProvinceBranch;
use Modules\Payment\Entities\Order;
use Modules\Payment\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\AppPage\App\Models\AppPage;
use Modules\AppPage\App\Models\Banner;
use App\Http\Controllers\Api\SearchController;
use Illuminate\Support\Facades\Cache;
use App\Services\AvailableProvinceService;

class BladeThemeV1Controller extends Controller
{
    use HandleColorTrait;

    public $primaryColor;
    public string $primaryColorRgb;
    public ?string $heavyPrimaryColor;
    public ?string $lightPrimaryColor;

    public function __construct(
        private readonly GeneralSettings $generalSetting
    )
    {
        $this->primaryColor = $this->getFilamentPrimaryColor();
        if ($this->isHexColor($this->primaryColor)) {
            $this->primaryColorRgb = $this->hexToRgb($this->primaryColor);
        } else {
            $this->primaryColorRgb = $this->primaryColor;
        }

        $this->heavyPrimaryColor = $this->lightenColor($this->primaryColor, 100);
        $this->lightPrimaryColor = $this->darkenColor($this->primaryColor, 30);
    }

    public function index(Request $request)
    {
        $pageId = $request->route('page_id');
        $page = Page::find($pageId);

        if (!$page) {
            // '/' vẫn có route (menu item "Trang chủ" còn đó, xem web.php) nhưng CMS Page nó trỏ
            // tới (page_id) đã bị xoá riêng trong Trang > Pages — khác các URL CMS khác, trang chủ
            // không được phép 404 chỉ vì thiếu 1 Page, nên rơi về home() (view tĩnh, không phụ
            // thuộc Page/PageComponent) thay vì báo lỗi. Cùng triết lý fallback-thay-vì-hard-fail
            // như criticalHomeData() bên dưới. URL CMS khác vẫn 404 như cũ — chỉ trang chủ được bảo vệ.
            if ($request->path() === '/') {
                return $this->home();
            }

            abort(404);
        }

        // H1 luôn là $page->title (pages/index.blade.php). Nếu seo_title bỏ trống hoặc được
        // nhập y hệt title, title tag sẽ trùng H1 từng ký tự — SEO tool flag "duplicate H1/title
        // tag" (đã áp dụng cùng cách xử lý cho bài viết ở postDetail() bên dưới). Thêm hậu tố
        // "| 365Home" cho trường hợp đó để 2 thẻ luôn khác nhau, không cần sửa tay từng trang;
        // seo_title đã được tùy biến thật sự thì giữ nguyên.
        $pageTitle = $page->title ?? '';
        $pageSeoTitle = trim((string) ($page->seo_title ?? ''));
        if ($pageSeoTitle === '' || $pageSeoTitle === trim($pageTitle)) {
            $pageSeoTitle = $this->brandedSeoTitle($pageTitle);
        }

        $seoData = [
            'seo_title'       => $pageSeoTitle,
            'seo_description' => $page->seo_description ?? '',
            'seo_keywords'    => $page->seo_keywords    ?? '',
            'og_type'         => 'website',
        ];

        // Trang 2 trở đi của danh sách bài viết (component "Trang bài viết" — PostPage.php, query
        // string ?trang=N) chỉ lặp lại đúng khung trang 1 với vài bài khác, gần như không có chữ
        // riêng — SEO audit flag "low word count"/"thin content". noindex,follow theo đúng khuyến
        // nghị chuẩn cho trang phân trang: trang 1 vẫn index bình thường, "follow" vẫn cho link
        // equity chảy qua để Google thấy được các bài viết/trang sau, chỉ trang 2+ không cạnh
        // tranh xếp hạng với nội dung trùng lặp/mỏng đó.
        $seoData = $this->paginatedSeo($seoData, $request);

        $pageComponents = PageComponent::with(['component', 'pageComponentConfigurationValues'])
            ->where('page_id', $pageId)
            ->get();

        $configuration = $pageComponents->map(function ($component) use ($page) {
            $layout = [];
            $componentData = ['name' => $component->component->name ?? ""];

            foreach ($component->pageComponentConfigurationValues as $config) {
                switch ($config->name) {
                    case 'heading':
                    case 'heading_color':
                    case 'heading_sub':
                    case 'heading_sub_color':
                    case 'heading_alignment':
                    case 'heading_background_image':
                    case 'background_color':
                    case 'background_image':
                    case 'background_linear':
                    case 'gradient_start':
                    case 'gradient_end':
                    case 'gradient_direction':
                    case 'overlay_color':
                    case 'overlay_opacity':
                    case 'layout_style':
                        $layout[$config->name] = $config->pivot->value ?? '';
                        break;
                    default:
                        $componentData[$config->name] = $config->pivot->value ?? 4;
                        break;
                }
            }

            if (!empty($layout['background_image'])) {
                $bgImageData = json_decode($layout['background_image'], true);
                if (is_array($bgImageData) && !empty($bgImageData)) {
                    $layout['background_image'] = reset($bgImageData);
                }
            }

            return [
                'layout' => [
                    'heading' => !empty($layout['heading']) ? $layout['heading'] : false,
                    'heading_color' => !empty($layout['heading_color']) ? $layout['heading_color'] : null,
                    'heading_sub' => !empty($layout['heading_sub']) ? $layout['heading_sub'] : false,
                    'heading_sub_color' => !empty($layout['heading_sub_color']) ? $layout['heading_sub_color'] : null,
                    'heading_background_image' => !empty($layout['heading_background_image']) ? $layout['heading_background_image'] : false,
                    'heading_alignment' => !empty($layout['heading_alignment']) ? $layout['heading_alignment'] : null,
                    'background_color' => !empty($layout['background_color']) ? $layout['background_color'] : false,
                    'background_image' => !empty($layout['background_image']) ? $layout['background_image'] : false,
                    'background_linear' => !empty($layout['background_linear']) ? $layout['background_linear'] : false,
                    'gradient_start' => !empty($layout['gradient_start']) ? $layout['gradient_start'] : false,
                    'gradient_end' => !empty($layout['gradient_end']) ? $layout['gradient_end'] : false,
                    'gradient_direction' => !empty($layout['gradient_direction']) ? $layout['gradient_direction'] : false,
                    'overlay_color' => !empty($layout['overlay_color']) ? $layout['overlay_color'] : '#000000',
                    'overlay_opacity' => !empty($layout['overlay_opacity']) ? ($layout['overlay_opacity'] * 0.01) : '0',
                    'style' => !empty($layout['layout_style']) ? $layout['layout_style'] : false,
                ],
                'component' => $componentData
            ];
        });

        return view('bladethemev1::pages.index', [
            'configuration' => $configuration,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'seoData' => $seoData,
            'page' => $page,
            // Only the small, above-the-fold subset is embedded in the initial HTML. The full
            // home payload still loads through /api/v1/home, so CMS behaviour remains unchanged.
            'criticalHome' => request()->path() === '/' ? $this->criticalHomeData() : [],
        ]);
    }

    /**
     * Return enough CMS data to paint the first home banner before Alpine and the home API load.
     * Any data/configuration problem deliberately falls back to the existing client-side flow.
     */
    private function criticalHomeData(): array
    {
        try {
            $page = AppPage::query()
                ->where('slug', 'home')
                ->where('is_active', true)
                ->first();

            $bannerBlock = collect($page?->content ?? [])
                ->first(fn (array $block) => ($block['type'] ?? null) === 'banner');
            $bannerIds = collect($bannerBlock['data']['items'] ?? [])
                ->pluck('banner_id')
                ->filter()
                ->values();
            $banners = Banner::query()
                ->whereIn('id', $bannerIds)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');
            $items = $bannerIds
                ->map(fn ($id) => $banners->get($id))
                ->filter()
                ->map(fn (Banner $banner) => [
                    'title' => $banner->title,
                    'image_url' => $banner->image
                        ? Storage::disk($banner->disk ?? 'public')->url($banner->image)
                        : null,
                    'thumbnail' => $banner->thumbnail,
                    'url' => $banner->url,
                ])
                ->filter(fn (array $banner) => filled(data_get($banner, 'thumbnail.wide') ?? $banner['image_url']))
                ->values()
                ->all();

            return [
                'banner' => empty($items) ? null : [
                    'type' => 'banner',
                    'id' => 1,
                    'sort_order' => 1,
                    'items' => $items,
                ],
                // Chỉ loại hình đang có phòng (hoặc Mini House có toà nhà) — xem App\Support\HomeRoomTypes.
                'room_types' => \App\Support\HomeRoomTypes::visible(),
                'booking' => $this->criticalBookingData(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Unable to prepare critical home data; using the existing API fallback.', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    private function criticalBookingData(): array
    {
        $resolve = function (): array {
            $provinces = app(AvailableProvinceService::class)->get();
            // Ưu tiên tỉnh/chi nhánh có phòng đặt theo khung giờ (không mặc định vào villa chỉ cho
            // thuê theo ngày) — xem App\Support\HomeDefaultBranch.
            $default = \App\Support\HomeDefaultBranch::resolve($provinces);
            $defaultProvince = $default['province'];
            $defaultBranches = $default['branches']['data'] ?? [];
            $defaultBranchSlug = data_get($defaultBranches, '0.slug');

            return [
                'provinces' => $provinces,
                'active_province_id' => $defaultProvince ? (string) $defaultProvince->id : null,
                'default_branches' => $defaultBranches,
                // Render the initial grid without waiting for a Livewire update request.
                'default_book_config' => $defaultBranchSlug
                    ? data_get(BranchBookConfig::build($defaultBranchSlug), 'bookConfig')
                    : null,
            ];
        };

        try {
            return Cache::store('file')->remember('bladethemev1:home:critical-booking', now()->addMinutes(5), $resolve);
        } catch (\Throwable) {
            return $resolve();
        }
    }

    // Title tag dựng từ tiêu đề hiển thị (H1) + hậu tố "| 365Home". Tiêu đề có "365Home" kèm dấu
    // phân cách ở ĐẦU ("365Home – X", "365Home: X") hoặc ở CUỐI ("X | 365Home") thì bỏ phần đó trước
    // khi thêm hậu tố, tránh lặp kiểu "365Home | X | 365Home". Chỉ bỏ khi CÓ dấu phân cách: trước đây
    // dấu phân cách ở đầu là tuỳ chọn nên "365Home là gì?" thành "là gì? … | 365Home" và
    // "365Homestay …" thành "stay … | 365Home". Tiêu đề còn chứa "365Home" như một từ (vd "Nội quy
    // 365 Home", "… tại 365Home") thì đã có thương hiệu — không thêm hậu tố nữa cho khỏi lặp, tốn chỗ trên SERP.
    private function brandedSeoTitle(?string $title): string
    {
        $title = trim((string) $title);
        $core = (string) preg_replace('/^365\s*home\s*[|:–—-]\s*/iu', '', $title);
        $core = trim((string) preg_replace('/\s*[|–—-]\s*365\s*home\s*$/iu', '', $core));
        $core = $core !== '' ? $core : $title;

        return preg_match('/(?<![\p{L}\p{N}])365\s*home(?![\p{L}\p{N}])/iu', $core) ? $core : $core . ' | 365Home';
    }

    /**
     * Title tag của bài viết khi chưa nhập seo_title riêng. brandedSeoTitle() thêm " | 365Home", nhưng tiêu đề bài đã
     * chứa "365Home" (vd "Phòng Lumen … tại 365Home", "365Home là gì?") thì giữ nguyên → title trùng H1 từng ký tự
     * (Semrush "H1 and title tags have duplicate content", 20 bài, 12/2026). Khi đó thêm " | Blog" (bài nằm trong mục
     * Bài viết); tiêu đề đã dài thì đổi đuôi "tại/của/ở 365Home" thành " | 365Home" để không quá ~70 ký tự.
     */
    private function postSeoTitle(?string $title): string
    {
        $title   = trim((string) $title);
        $branded = $this->brandedSeoTitle($title);

        if (mb_strtolower($branded) !== mb_strtolower($title)) {
            return $branded;
        }

        if (mb_strlen($title) <= 63) {
            return $title . ' | Blog';
        }

        return (string) preg_replace('/\s+(tại|của|ở)\s+365\s*home\s*$/iu', ' | 365Home', $title);
    }

    // Cắt $text về tối đa $limit ký tự tại ranh giới từ (không cắt giữa chữ), thêm "…" khi có cắt.
    private function truncateAtWord(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit);
        // Ký tự ngay sau điểm cắt không phải khoảng trắng nghĩa là đang đứng giữa 1 từ.
        if (! preg_match('/^\s/u', mb_substr($text, $limit, 1))) {
            $lastSpace = mb_strrpos($cut, ' ');
            $cut = $lastSpace ? mb_substr($cut, 0, $lastSpace) : $cut;
        }

        return rtrim($cut, " ,;:-–—") . '…';
    }

    public function postDetail($slug)
    {
        // publiclyVisible(): bài nháp hoặc đã lên lịch nhưng chưa tới giờ đăng không được lộ qua URL trực tiếp.
        $post = Post::with(['user', 'categories'])->publiclyVisible()->where('slug', $slug)->first();

        if (!$post) {
            abort(404);
        }

        // Danh mục đầu tiên của bài viết, chèn vào breadcrumb (Trang chủ > Bài viết > Danh mục >
        // Tiêu đề) — trang danh sách bài viết lọc theo danh mục qua query string ?danh-muc=<tên>
        // (xem PostPage::$selectedCategory), nên link ở đây trỏ thẳng tới bộ lọc đó.
        $postCategory = $post->categories->first();

        // og:image ưu tiên conversion "og" (1200×630, tỉ lệ 1.91:1 Facebook/X/Zalo dùng cho thẻ
        // link lớn — xem Post::registerMediaConversions()); ảnh cũ chưa sinh conversion này thì
        // dùng ảnh gốc như trước, kèm kích thước thật nếu có.
        $seoOgImage = $seoOgImageWidth = $seoOgImageHeight = null;
        if ($featuredMedia = $post->getFirstMedia('Ảnh chính')) {
            if ($featuredMedia->hasGeneratedConversion('og')) {
                $seoOgImage = $featuredMedia->getUrl('og');
                [$seoOgImageWidth, $seoOgImageHeight] = [1200, 630];
            } else {
                $seoOgImage = $featuredMedia->getUrl();
                $seoOgImageWidth = $featuredMedia->getCustomProperty('width');
                $seoOgImageHeight = $featuredMedia->getCustomProperty('height');
            }
        }

        // H1 luôn là $post->title (post-detail.blade.php). Nếu seo_title bỏ trống hoặc được
        // nhập y hệt title, title tag sẽ trùng H1 từng ký tự — SEO tool flag "duplicate H1/title
        // tag". Thêm hậu tố "| 365Home" cho trường hợp đó để 2 thẻ luôn khác nhau, không cần
        // sửa tay từng bài; seo_title đã được tùy biến thật sự thì giữ nguyên.
        $postTitle = $post->title ?? '';
        $seoTitle = trim((string) ($post->seo_title ?? ''));
        if ($seoTitle === '' || $seoTitle === trim($postTitle)) {
            $seoTitle = $this->postSeoTitle($postTitle);
        }

        // "Mô tả SEO" của nhiều bài cũ được tự điền từ "Tóm tắt" bằng mb_substr cứng 160 ký tự
        // (PostForm::summaryField() trước khi sửa) nên kết thúc giữa chữ, kiểu "...365Home với
        // vouche". Nhận diện đúng trường hợp đó — mô tả là ĐOẠN ĐẦU của tóm tắt và tóm tắt còn
        // dài hơn — rồi lùi về ranh giới từ gần nhất + dấu "…"; mô tả do biên tập tự viết (không
        // trùng đoạn đầu tóm tắt) giữ nguyên từng ký tự. Bỏ trống thì lấy luôn từ tóm tắt.
        $seoDescription = trim((string) ($post->seo_description ?? ''));
        $summaryText = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($post->summary ?? '')))));
        if ($seoDescription === '') {
            $seoDescription = $this->truncateAtWord($summaryText, 160);
        } elseif (mb_strlen($summaryText) > mb_strlen($seoDescription) && str_starts_with($summaryText, $seoDescription)) {
            $seoDescription = $this->truncateAtWord($summaryText, mb_strlen($seoDescription));
        }

        $seoData = [
            'seo_title'              => $seoTitle,
            'seo_description'        => $seoDescription,
            'seo_keywords'           => $post->seo_keywords ?? '',
            'og_image'               => $seoOgImage,
            'og_image_width'         => $seoOgImageWidth,
            'og_image_height'        => $seoOgImageHeight,
            'og_type'                => 'article',
            'article_published_time' => $post->published_at?->toIso8601String() ?? $post->created_at?->toIso8601String(),
            'article_modified_time'  => $post->updated_at?->toIso8601String(),
            'author_name'            => $post->user?->fullname ?? $post->user?->name ?? '',
            'site_name'              => config('app.name'),
        ];

        // Bài "Chi nhánh mới... 89 Xuân Thủy" hiện chỉ có nội dung placeholder chưa điền (bảng/danh
        // sách rỗng kiểu "Cột 1"/"Tiêu đề 1") — SEO audit flag "low text-to-HTML ratio" đúng thực
        // tế, không phải lỗi template (các bài khác đều 5.000-12.000 ký tự nội dung thật). Gắn
        // noindex tạm thời tới khi nội dung thật được viết xong; xoá điều kiện này (và bỏ noindex)
        // ngay khi đó — không áp dụng cho các bài viết khác.
        //
        // Bài tin theo mùa / đã lỗi thời (lễ, Tết, deal giá cũ, "sắp khai trương"): giữ cho người đọc nhưng
        // noindex,follow để không cạnh tranh từ khoá và không bị tính là trang sâu cần index (12/2026).
        if (in_array($post->slug, [
            'chi-nhanh-moi-cua-365home-89-xuan-thuy-an-binh-can-tho',
            '365home-hoat-dong-xuyen-le',
            'homestay-tu-check-in-hoat-dong-xuyen-tet',
            '365home-chuc-mung-dai-le-304-15',
            '365home-deal-homestay-chi-tu-124k-tai-can-tho',
            '365home-coming-soon-chi-nhanh-moi-tai-can-tho',
        ], true)) {
            $seoData['robots'] = 'noindex, follow';
        }

        return view('bladethemev1::pages.post.detail', [
            'seoData' => $seoData,
            'slug' => $slug,
            'name' => $post->title,
            'postCategory' => $postCategory,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor
        ]);
    }

    public function bookingDetail(Request $request, $code)
    {
        // Tìm đơn hàng theo order_code, load kèm items và product
        $order = Order::with(['items.product.manualLockPasswords', 'accessCodes'])
            ->where('order_code', $code)
            ->firstOrFail();

        // ── Xử lý return từ PayOS sau khi thanh toán còn lại ──
        // ?remaining_paid=1  → returnUrl cũ (trước fix)
        // ?orderCode=X       → returnUrl mới
        $hintCode = $request->query('orderCode')
            ?: ($request->query('remaining_paid') ? $order->remaining_payos_code : null);

        if ($hintCode && $order->status === 'deposit' && !empty($order->remaining_payos_code)) {
            try {
                $paymentController = app(PaymentController::class);
                $paymentController->checkPaymentStatus($order, (string) $hintCode);
                $order->refresh();
                Log::info('bookingDetail: checkPaymentStatus called', [
                    'order_id' => $order->id, 'new_status' => $order->status,
                ]);
            } catch (\Exception $e) {
                Log::error('bookingDetail: checkPaymentStatus error', ['error' => $e->getMessage()]);
            }
        }

        // Nếu vừa thanh toán đủ → redirect sang success page để hiện thông báo đầy đủ
        if ($order->status === 'paid' && ($request->query('remaining_paid') || $request->query('orderCode'))) {
            return redirect()->route('payment.success', ['orderCode' => $order->order_code]);
        }

        $item = $order->items->first();
        $product = $item ? $item->product : null;

        return view('bladethemev1::pages.booking-detail', compact('order', 'item', 'product'));
    }

//    public function categoryDetail($slug)
//    {
//
//        $parts = explode('-', $slug);
//
//        if (count($parts) < 4) {
//            abort(404);
//        }
//
//        $slug2 = implode('-', array_slice($parts, -2));
//
//        $slug3 = implode('-', array_slice($parts, 0, count($parts) - 2));
//
//        $category = Category::query()
//            ->select([
//                'c1.name as c1_name',
//                'c2.name as c2_name',
//                'c3.name as c3_name',
//                'c3.image',
//                'c3.description as c3_dep',
//                'c1.slug as c1_slug',
//                'c2.slug as c2_slug',
//                'c3.slug as c3_slug',
//                'c3.id as c3_id',
//            ])
//            ->from('categories as c3')
//            ->join('categories as c2', 'c3.parent_id', '=', 'c2.id')
//            ->join('categories as c1', 'c2.parent_id', '=', 'c1.id')
//            ->join('categorizables as cz', 'cz.category_id', '=', 'c3.id')
//            ->where('c1.parent_id', null)
//            ->where([
//                ['c1.category_type', '=', 'product'],
//                ['c2.category_type', '=', 'product'],
//                ['c3.category_type', '=', 'product'],
//                ['c1.status', '=', 1],
//                ['c2.status', '=', 1],
//                ['c3.status', '=', 1],
//                ['cz.categorizable_type', '=', Product::class],
//                ['c3.slug', '=', $slug3],
//                ['c2.slug', '=', $slug2],
//            ])
//            ->first();
//
//        if (!$category) {
//            abort(404, 'Danh mục không tồn tại.');
//        }
//
//        // SEO data
//        $seoData = [
//            'seo_title' => 'Home - ' . $category->c3_name . ', ' . $category->c2_name,
//            'seo_description' => strip_tags($category->c3_dep),
//            'seo_keywords' => implode(', ', array_filter([$category->c1_name, $category->c2_name, $category->c3_name])),
//            'og_image' => $category->image ? asset($category->image) : null,
//        ];
//
//        return view('bladethemev1::pages.category.detail', [
//            'slug' => $category->c3_slug,
//            'name' => $category->c3_name,
//            'seoData' => $seoData,
//            'primaryColor' => $this->primaryColor,
//            'primaryColorRgb' => $this->primaryColorRgb,
//            'heavyPrimaryColor' => $this->heavyPrimaryColor,
//            'lightPrimaryColor' => $this->lightPrimaryColor,
//        ]);
//    }

    public function favoritesPage(Request $request)
    {
        $seoData = [
            'seo_title' => 'Danh sách phòng yêu thích - Lưu và quản lý phòng đã thích tại 365 HOME',
            'seo_description' => 'Danh sách phòng đã lưu',
            'seo_keywords' => 'yêu thích, phòng nghỉ, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.favorites', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    public function postsPage(Request $request)
    {
        // ?danh-muc=<tên> (link danh mục ở trang chi tiết bài viết, tải lại cả trang) — mỗi danh mục
        // có H1 + đoạn giới thiệu riêng (xem pages/posts.blade.php) thay vì cùng 1 khung gần như
        // không có chữ: Semrush "low word count" ở /bai-viet?danh-muc=khách sạn|minihouse.
        $category = trim((string) $request->query('danh-muc', ''));
        // Chỉ viết hoa chữ đầu ("khách sạn" -> "Khách sạn"); tên thương hiệu giữ đúng cách viết.
        $categoryLabel = match (true) {
            $category === '' => null,
            mb_strtolower($category) === 'minihouse' => 'MiniHouse',
            default => mb_strtoupper(mb_substr($category, 0, 1)) . mb_substr($category, 1),
        };

        $seoData = [
            'seo_title' => $categoryLabel
                ? $this->postCategoryTitle($categoryLabel)
                : 'Tin tức và bài viết mới nhất về đặt phòng tại 365 HOME',
            'seo_description' => $categoryLabel
                ? 'Tổng hợp bài viết, kinh nghiệm và tin tức về ' . $categoryLabel . ' từ 365 Home: mẹo chọn phòng, đặt phòng trực tuyến, tự check-in và các ưu đãi mới nhất.'
                : 'Tin tức, kinh nghiệm du lịch và hướng dẫn đặt phòng homestay, khách sạn, MiniHouse từ 365 Home — cập nhật ưu đãi và mẹo lưu trú mới nhất.',
            'seo_keywords' => 'tin tức, bài viết, 365 home' . ($categoryLabel ? ', ' . mb_strtolower($categoryLabel) : ''),
            'og_type' => 'website',
        ];

        // Trang 2 trở đi (PostPage.php, query string ?trang=N) chỉ lặp lại đúng khung trang 1 với
        // vài bài khác, gần như không có chữ riêng — SEO audit flag "low word count"/"thin
        // content". noindex,follow: trang 1 vẫn index bình thường, "follow" vẫn cho link equity
        // chảy qua để Google thấy được các bài viết ở trang sau, chỉ trang 2+ không cạnh tranh
        // xếp hạng với nội dung trùng lặp/mỏng đó.
        // Link phân trang thật dùng ?page=N (components/paginate.blade.php), ?trang=N là query cũ của Livewire.
        $seoData = $this->paginatedSeo($seoData, $request, $category === '');

        return view('bladethemev1::pages.posts', [
            'seoData' => $seoData,
            'category' => $category,
            'categoryLabel' => $categoryLabel,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    /**
     * Trang 2 trở đi của danh sách phân trang (?page=N, hoặc ?trang=N cũ): cùng khung với trang 1 nên trước đây
     * trùng y hệt title/description (Semrush "duplicate title/meta description"). Thêm "– Trang N" vào title (trước
     * đuôi " | 365 HOME"), "Trang N: " vào description, canonical trỏ về CHÍNH trang đó (không trỏ về trang 1 khi đã
     * noindex — 2 tín hiệu mâu thuẫn), và noindex,follow để không cạnh tranh với trang 1 mà link vẫn được theo.
     */
    private function paginatedSeo(array $seoData, Request $request, bool $selfCanonical = true): array
    {
        $page = max((int) $request->query('page', 1), (int) $request->query('trang', 1));

        if ($page <= 1) {
            return $seoData;
        }

        $suffix = ' – Trang ' . $page;
        $title  = (string) ($seoData['seo_title'] ?? '');
        $pos    = mb_strrpos($title, ' | ');

        $seoData['seo_title']       = $pos !== false
            ? mb_substr($title, 0, $pos) . $suffix . mb_substr($title, $pos)
            : $title . $suffix;
        $seoData['seo_description'] = 'Trang ' . $page . ': ' . ($seoData['seo_description'] ?? '');
        $seoData['robots']          = 'noindex, follow';

        if ($selfCanonical) {
            $seoData['canonical_url'] = url()->current() . '?page=' . $page;
        }

        return $seoData;
    }

    // Title trang lọc danh mục bài viết, giữ ≤ 65 ký tự (Semrush "too much text within the title
    // tags" >70): danh mục mang tên địa chỉ chi nhánh ("252 Xuân Thủy, phường An Bình, Cần Thơ") quá
    // dài để kèm đuôi " - Kinh nghiệm & tin tức" — bỏ đuôi đó, vẫn quá dài thì cắt bớt tên danh mục.
    private function postCategoryTitle(string $label): string
    {
        $max = 65;
        $full = 'Bài viết về ' . $label . ' - Kinh nghiệm & tin tức | 365 HOME';
        if (mb_strlen($full) <= $max) {
            return $full;
        }

        $short = 'Bài viết về ' . $label . ' | 365 HOME';
        if (mb_strlen($short) <= $max) {
            return $short;
        }

        $room = $max - mb_strlen('Bài viết về … | 365 HOME');

        return 'Bài viết về ' . rtrim(mb_substr($label, 0, $room), " ,") . '… | 365 HOME';
    }

    // textOnPrimary: màu chữ tương phản đặt lên nền $primaryColor (nút CTA trong form đăng
    // nhập/đăng ký) — cùng công thức luminance đang dùng ở Modules/BladeThemeV1/Livewire/AuthModal.php
    // (giữ nguyên modal đó cho các nơi khác vẫn đang mở popup, xem components/auth/form.blade.php).
    private function textOnPrimaryColor(): string
    {
        $hex = ltrim($this->primaryColor, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.5 ? '#1a1e25' : '#ffffff';
    }

    public function loginPage()
    {
        $seoData = [
            'seo_title' => 'Đăng nhập tài khoản 365 HOME - Đặt phòng nhanh chóng',
            'seo_description' => 'Đăng nhập tài khoản 365 Home để đặt phòng nhanh hơn và nhận ưu đãi dành riêng cho thành viên.',
            'seo_keywords' => 'đăng nhập, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.login', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'textOnPrimary' => $this->textOnPrimaryColor(),
        ]);
    }

    // /dang-ky-hop-tac — đối tác Homestay / MiniHouse tự gửi hồ sơ hợp tác (giấy tờ, ký hợp đồng) để admin duyệt; gọi API /api/public/partner-onboarding.
    public function partnerOnboardingPage(\Illuminate\Http\Request $request)
    {
        $seoData = [
            'seo_title' => 'Đăng ký hợp tác Homestay, MiniHouse với 365 HOME',
            'seo_description' => 'Đăng ký trở thành đối tác 365 Home: nộp giấy tờ pháp lý, ký hợp đồng trực tuyến và nhận tài khoản quản trị sau khi được duyệt. MiniHouse không thu hoa hồng, gói 199.000đ/tháng, miễn phí 6 tháng đầu.',
            'seo_keywords' => 'đăng ký hợp tác, đối tác homestay, đăng ký bán phòng, cho thuê phòng trọ, minihouse, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.partner-onboarding', [
            'seoData' => $seoData,
            'initialType' => in_array($request->query('loai'), ['homestay', 'minihouse'], true) ? $request->query('loai') : 'homestay',
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'textOnPrimary' => $this->textOnPrimaryColor(),
        ]);
    }

    // /hinh-thuc-thanh-toan — trang tĩnh riêng (trước đây là CMS Page id 63, đã bỏ vì component
    // "Nội dung" dump HTML thô chứa sẵn 1 thẻ <h1> khác, trùng với <h1 class="sr-only"> của layout
    // CMS chung — xem Modules/BladeThemeV1/Resources/views/pages/index.blade.php).
    public function paymentMethodsPage()
    {
        $seoData = [
            'seo_title' => 'Hình Thức Thanh Toán Tại 365 HOME - QR & Chuyển Khoản',
            'seo_description' => 'Hướng dẫn thanh toán tại 365 Home: quét mã QR trực tuyến hoặc chuyển khoản ngân hàng — nhanh chóng, an toàn và tiện lợi.',
            'seo_keywords' => 'hình thức thanh toán, thanh toán QR, chuyển khoản ngân hàng, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.payment-methods', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /ticket-booking — trang tĩnh riêng, thay cho CMS Page id 54 (menu item "Tra cứu đơn đặt
    // phòng" vẫn trỏ url này — xem web.php). URL này bị hardcode ở nhiều nơi khác trong giao diện
    // (bottom-sidebar, header-main, HeroSection, SitemapController) nên không được phép phụ thuộc
    // vào menu item/CMS Page còn tồn tại hay không — trước đây nếu menu item bị xoá/đổi url, hoặc
    // Page 54 bị xoá, toàn bộ các link "Tra cứu đơn" đó sẽ dẫn tới 404 y hệt lỗi trang chủ. Component
    // CMS trên trang này chỉ có đúng 1 widget "search-booking", không có config heading/background
    // nào khác, nên tĩnh hoá không mất gì so với bản CMS hiện tại.
    public function ticketBookingPage()
    {
        $seoData = [
            'seo_title' => 'Tra cứu đơn đặt phòng, mã mở khoá tự check-in | 365 HOME',
            'seo_description' => 'Tra cứu nhanh thông tin đơn đặt phòng tại 365 Home bằng mã đặt phòng hoặc số điện thoại — kiểm tra trạng thái, giờ nhận và trả phòng chỉ trong vài giây.',
            'seo_keywords' => '',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.ticket-booking', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /thue-xe — trang thuê xe cho khách (tìm xe theo thời gian, đặt, thanh toán PayOS, giấy tờ, đơn của tôi). Chỉ tồn tại khi Super Admin BẬT
    // công tắc ở CMS → Thuê xe → Cài đặt thuê xe; tắt thì 404 như chưa từng có trang này. Dữ liệu lấy qua API /api/vehicle-rentals/* (đặt xe cần đăng nhập).
    public function vehicleRentalPage()
    {
        abort_unless(\Modules\VehicleRental\App\Support\VehicleRentalFeature::clientEnabled(), 404);

        $seoData = [
            'seo_title' => 'Thuê xe máy, ô tô tự lái tại Cần Thơ | 365 HOME',
            'seo_description' => 'Thuê xe máy, ô tô theo giờ, theo ngày tại 365 Home: xem xe còn trống, báo giá rõ ràng, đặt và thanh toán QR trực tuyến, nhận xe tại chi nhánh.',
            'seo_keywords' => 'thuê xe máy cần thơ, thuê ô tô tự lái, thuê xe theo giờ, thuê xe theo ngày, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.vehicle-rental', [
            'seoData' => $seoData,
            'rentalConfig' => [
                'min_lead_minutes' => (int) config('vehiclerental.min_lead_minutes'),
                'max_rental_days' => (int) config('vehiclerental.max_rental_days'),
                'max_advance_days' => (int) config('vehiclerental.max_advance_days'),
                'hold_minutes' => (int) config('vehiclerental.hold_minutes'),
                'cancellation_tiers' => array_values((array) config('vehiclerental.cancellation_tiers')),
            ],
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'textOnPrimary' => $this->textOnPrimaryColor(),
        ]);
    }

    // /thue-xe/qr?d=... — vẽ mã QR (SVG) từ chuỗi VietQR của PayOS để trang thuê xe hiển thị tại chỗ (cùng cách booking-detail, không gọi dịch vụ ngoài).
    public function vehicleRentalQr(Request $request)
    {
        abort_unless(\Modules\VehicleRental\App\Support\VehicleRentalFeature::clientEnabled(), 404);

        $data = (string) $request->query('d', '');
        abort_if($data === '' || strlen($data) > 1000, 422);

        return response(\Modules\BladeThemeV1\Support\QrCodeGenerator::svg($data, 320, 2), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    // /huong-dan-su-dung — trang tĩnh riêng (trước đây là CMS Page id 65), cùng lý do với
    // paymentMethodsPage() ở trên: component "Nội dung" dump HTML thô có sẵn 1 heading khác trùng
    // <h1 class="sr-only"> của layout CMS chung, kèm text/HTML ratio quá thấp do toàn bộ chrome
    // header/footer/hero-section chiếm gần hết HTML trong khi nội dung thật chỉ vài đoạn ngắn.
    public function usageGuidePage()
    {
        $seoData = [
            'seo_title' => 'Hướng Dẫn Đặt Phòng Và Thanh Toán Tại 365 HOME',
            'seo_description' => 'Hướng dẫn các bước đặt phòng, thanh toán QR, huỷ đơn và xử lý phát sinh khi giao dịch tại 365 Home.',
            'seo_keywords' => 'hướng dẫn sử dụng, hướng dẫn đặt phòng, huỷ đơn hàng, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.huong-dan-su-dung', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /huong-dan-tu-check-in — trang tĩnh riêng, thay cho CMS Page id 64 (chỉ có đúng 1 khối "liên
    // hệ", không có hướng dẫn nào — Semrush "low word count" ~150 từ, toàn chữ của header/footer).
    // URL này được link từ trang tra cứu đơn + chi tiết đơn ("Xem hướng dẫn ngay") và footer.
    public function selfCheckinGuidePage()
    {
        $seoData = [
            'seo_title' => 'Hướng dẫn tự check-in bằng mã mở khoá | 365 HOME',
            'seo_description' => 'Hướng dẫn từng bước tự check-in tại 365 Home mà không cần lễ tân: tra cứu mã mở khoá, mở cửa bằng khoá thông minh hoặc ứng dụng, giờ được vào phòng và cách xử lý khi gặp sự cố.',
            'seo_keywords' => 'tự check-in, hướng dẫn check-in, mã mở khoá, khoá thông minh, homestay tự check-in, 365 home',
            'og_type' => 'article',
        ];

        return view('bladethemev1::pages.huong-dan-tu-check-in', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /bang-gia — giá từng khung giờ của từng phòng homestay Cần Thơ cho hôm nay, gồm giá sau khuyến mãi
    // (Support\CanThoPriceTable, cùng hàm tính tiền với lịch đặt phòng). Trang "So sánh" của bộ sitelinks.
    public function priceTablePage()
    {
        $seoData = [
            'seo_title' => 'Bảng giá phòng homestay Cần Thơ theo giờ, qua đêm | 365 HOME',
            'seo_description' => 'Bảng giá từng khung giờ của tất cả phòng homestay 365 Home Cần Thơ hôm nay, kèm khung giờ đang khuyến mãi. Đặt theo giờ, qua đêm, theo ngày, tự check-in.',
            'seo_keywords' => 'bảng giá homestay cần thơ, giá phòng theo giờ cần thơ, homestay cần thơ giá rẻ, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.bang-gia', [
            'seoData' => $seoData,
            'priceTable' => \Modules\BladeThemeV1\Support\CanThoPriceTable::get(),
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /uu-dai — voucher, mini game, ưu đãi ứng dụng + link bài đăng Facebook/Instagram/YouTube làm dẫn chứng.
    // Trang "Điểm đặc biệt" của bộ sitelinks. Nội dung chương trình nằm ngay trong view (pages/uu-dai).
    public function promotionsPage()
    {
        $seoData = [
            'seo_title' => 'Ưu đãi 365 Home: voucher 200K, mini game, thẻ cào | 365 HOME',
            'seo_description' => 'Ưu đãi khi đặt homestay 365 Home Cần Thơ: bộ voucher 200K khi đăng ký, voucher 50K với mã mời, sưu tầm mảnh ghép, thẻ cào sau khi trả phòng.',
            'seo_keywords' => 'ưu đãi 365 home, voucher homestay cần thơ, mã giảm giá homestay, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.uu-dai', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

    // /privacy — trang tĩnh riêng (trước đây là CMS Page id 62), cùng lý do với
    // paymentMethodsPage()/usageGuidePage() ở trên.
    public function privacyPolicyPage()
    {
        $seoData = [
            'seo_title' => 'Chính Sách Bảo Mật Thông Tin Khách Hàng | 365 HOME',
            'seo_description' => 'Chính sách bảo mật thông tin cá nhân tại 365 Home: mục đích thu thập, phạm vi sử dụng, thời gian lưu trữ và quyền quản lý dữ liệu của khách hàng.',
            'seo_keywords' => 'chính sách bảo mật, bảo mật thông tin cá nhân, 365 home',
            'og_type' => 'website',
        ];

        return view('bladethemev1::pages.privacy', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }


    // /room/{slug}/ — URL phẳng cũ (không có loại hình/khu vực/chi nhánh). Luôn tự chuyển sang URL
    // canonical /{type}/{location}/{branch}/{slug} nếu xác định được (xem renderProductDetail()).
    public function productDetail($slug)
    {
        return $this->renderProductDetail($slug, null, null, null);
    }

    // /{type}/{location}/{branch}/{slug} — URL canonical, nối tiếp silo loại hình/khu vực/chi
    // nhánh đã có (/{type}/{location}, /{type}/{location}/{branch}) xuống tới từng phòng.
    // $type/$location/$branch chỉ dùng để tự sửa về ĐÚNG loại hình + khu vực + chi nhánh thật
    // (redirect 301) nếu URL gõ sai — không dùng để lọc phòng, vì slug phòng vốn đã duy nhất toàn
    // hệ thống.
    public function productDetailWithLocation(string $type, string $location, string $branch, string $slug)
    {
        return $this->renderProductDetail($slug, $type, $location, $branch);
    }

    private function renderProductDetail(string $slug, ?string $type, ?string $location, ?string $branch)
    {
        $product = Product::where([
            'slug' => $slug,
            'is_activated' => true,
            'type' => 'simple'
        ])
            ->whereHas('categories', function ($query) {
                $query->where('status', 1);
            })
            ->with(['tags:id,name', 'categories:id,slug,parent_id', 'roomType:id,slug,name'])
            ->select(['id', 'name', 'slug', 'short_description', 'description', 'price', 'discount', 'is_in_stock', 'updated_at', 'room_type_id', 'rating_score', 'styles', 'room_config', 'address', 'latitude', 'longitude'])
            ->first();

        if (!$product) {
            abort(404);
        }

        // Loại hình + khu vực + chi nhánh THẬT của phòng — nguồn sự thật duy nhất cho URL
        // canonical, không tin theo $type/$location/$branch trên path (có thể sai/cũ/giả).
        $loc = BranchBookConfig::resolveLocationForProduct($product);

        // URL đang truy cập không khớp loại hình/khu vực/chi nhánh thật (kể cả /room/{slug}/
        // không có gì) → 301 thẳng về URL canonical duy nhất, tránh duplicate content.
        if ($loc && ($loc['type_url_slug'] !== $type || $loc['province_slug'] !== $location || $loc['branch_slug'] !== $branch)) {
            // Không có dấu "/" cuối: URL canonical của phòng không có "/" — thêm "/" thì RedirectTrailingSlash lại
            // 301 thêm 1 lần nữa (chuỗi 2 redirect).
            return redirect('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $loc['branch_slug'] . '/' . $slug, 301);
        }

        $canonicalUrl = $loc
            ? url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $loc['branch_slug'] . '/' . $slug . '/')
            : url('/room/' . $slug . '/');

        $seoKeywords    = $product->tags->pluck('name')->implode(', ');
        // Google Search Console báo "Dữ liệu có cấu trúc Trang thông tin của người bán — trường
        // description bị thiếu" cho các phòng không nhập "Mô tả ngắn" — short_description rỗng
        // khiến schema Product render 'description' => '' (chuỗi rỗng vẫn coi là thiếu). Fallback
        // qua mô tả đầy đủ (cắt ngắn) rồi tới 1 câu tối thiểu dựng từ tên phòng thật, không để rỗng.
        $seoDescription = html_entity_decode(strip_tags($product->short_description ?? ''));
        if ($seoDescription === '') {
            $seoDescription = html_entity_decode(strip_tags($product->description ?? ''));
        }

        // Tên phòng dùng trong title/mô tả: tên lưu trong DB chỉ là 1 từ viết hoa toàn bộ ("NEON",
        // "WHISKY BAR") — đứng riêng không nói lên đây là phòng gì. Đổi về dạng "Phòng Neon"; tên
        // đã có sẵn chữ "phòng"/"room" hoặc không viết hoa toàn bộ ("Sister's Room") thì giữ nguyên.
        $roomName = trim($product->name);
        if ($roomName === mb_strtoupper($roomName)) {
            $roomName = mb_convert_case($roomName, MB_CASE_TITLE, 'UTF-8');
        }
        $roomDisplayName = preg_match('/ph[oò]ng|room/iu', $roomName) ? $roomName : 'Phòng ' . $roomName;
        if ($seoDescription === '') {
            // Chưa nhập "Mô tả ngắn"/"Mô tả đầy đủ" cho phòng này — dựng câu tối thiểu kèm TÊN
            // CHI NHÁNH (không chỉ tên phòng) để các phòng cùng chi nhánh không vô tình ra description
            // giống hệt nhau khi cả loạt phòng đều bỏ trống mô tả (đã xảy ra thật, xem SQL backfill
            // đi kèm cho các phòng cũ đã lỡ nhập sẵn 1 đoạn mô tả chi nhánh y hệt nhau).
            // Câu đủ dài (~150 ký tự) gồm tên phòng, loại hình, địa chỉ chi nhánh, khu vực — câu
            // cũ chỉ 41–83 ký tự, quá ngắn để Google dùng làm snippet.
            $seoDescription = $loc && $loc['branch_name']
                ? $roomDisplayName . ' tại ' . $loc['branch_name'] . ' – ' . mb_strtolower($loc['type_name']) . ' 365Home ở ' . $loc['province_name'] . '. Xem ảnh thật, tiện nghi và đặt phòng theo giờ, theo ngày trực tuyến.'
                : $roomDisplayName . ' – phòng tại 365Home. Xem ảnh thật, tiện nghi và đặt phòng theo giờ, theo ngày trực tuyến.';
        } elseif (! \Illuminate\Support\Str::contains(mb_strtolower($seoDescription), mb_strtolower(trim($product->name)))) {
            // Mô tả đã nhập nhưng không nhắc tới tên phòng — thường là 1 đoạn mô tả chung của chi
            // nhánh được dán y hệt cho cả loạt phòng (vd "Khu vực bếp dùng chung: ..." ở 4 phòng
            // chi nhánh 515 Đ. 30 Tháng 4), Semrush báo "duplicate meta descriptions". Đặt tên phòng
            // (+ chi nhánh) lên đầu để mỗi phòng luôn có description riêng mà không cần sửa tay.
            $seoDescription = ($loc && $loc['branch_name']
                ? trim($product->name) . ' tại chi nhánh ' . $loc['branch_name'] . ' - 365Home. '
                : trim($product->name) . ' - 365Home. ') . trim($seoDescription);
        }
        $seoDescription = trim((string) preg_replace('/\s+/u', ' ', $seoDescription));
        // "Mô tả ngắn" nhập tay thường chỉ 1 câu về phong cách phòng (~80 ký tự) — nối thêm loại
        // hình + địa chỉ chi nhánh để đủ độ dài snippet và có từ khoá địa phương.
        if ($loc && $loc['branch_name'] && mb_strlen($seoDescription) < 110) {
            $seoDescription = rtrim($seoDescription, " .") . '. ' . $loc['type_name'] . ' 365Home tại '
                . trim((string) preg_replace('/\s+/u', ' ', $loc['branch_name'])) . ' – đặt phòng theo giờ, theo ngày.';
        }
        // Bản đầy đủ (không cắt 160) cho schema HotelRoom — description trong JSON-LD không bị giới
        // hạn như meta description, cắt giữa câu ("... theo…") làm mô tả phòng sai/khó hiểu.
        $schemaDescription = $this->truncateAtWord($seoDescription, 500);
        // 160 ký tự, cắt theo từ — Google cắt snippet quanh mốc này, 300 ký tự cũ luôn bị cắt cụt.
        $seoDescription = $this->truncateAtWord($seoDescription, 160);
        $seoOgImage     = $product->hasMedia('Ảnh bìa')
                            ? $product->getFirstMedia('Ảnh bìa')->getUrl()
                            : null;
        // products.discount không còn tham gia giá (web / API / admin cùng 1 công thức) — schema
        // dùng đúng giá khách thấy trên trang.
        $offerPrice     = (float) $product->price;
        // products.price của phòng luôn = 0 (giá thật nằm ở từng khung giờ room_time_slots, trang hiển
        // thị bằng Livewire) → schema từng ra "price": "0" ở mọi phòng, Google có thể hiện 0đ hoặc gỡ
        // rich result vì lệch giá trên trang. Dùng khoảng giá các khung giờ thường (date = null; khung
        // "ngày đặc biệt" là giá chốt riêng 1 ngày) làm AggregateOffer lowPrice/highPrice.
        $slotPrices = $product->roomTimeSlots()
            ->whereNull('date')
            ->where('price', '>', 0)
            ->selectRaw('MIN(price) as low, MAX(price) as high, COUNT(*) as n')
            ->first();

        // Extract YouTube video IDs from description
        preg_match_all(
            '/(?:youtube\.com\/embed\/|youtu\.be\/)([a-zA-Z0-9_-]{11})/',
            $product->description ?? '',
            $ytMatches
        );
        $videoIds = array_unique($ytMatches[1]);

        // aggregateRating/review cho schema Product — 2 trường Rich Results Test báo "thiếu (không
        // bắt buộc)". Khác Article (chính sách Google chỉ cho phép rating hiện ngoài SERP với
        // Product/Recipe/LocalBusiness...), Product là đúng loại được hỗ trợ chính thức. Chỉ gắn
        // aggregateRating khi có ít nhất 1 đánh giá thật (RoomRating, xem RatingController) — không
        // bịa số. review lấy tối đa 10 đánh giá mới nhất, kể cả không có bình luận (reviewBody để
        // trống hợp lệ theo schema.org) vì đây là dữ liệu thật do khách để lại, không cần lọc thêm.
        $ratingCount = $product->ratings()->count();

        // Dữ liệu cho schema ["HotelRoom", "Product"] (components/seo.blade.php): phòng lưu trú thuộc
        // 1 cơ sở (containedInPlace = node LodgingBusiness của chi nhánh, cùng @id với trang chi nhánh),
        // tên phòng thật (không phải title SEO), nhiều ảnh, tiện nghi (tag), số khách tiêu chuẩn
        // (room_config.max_free_guests). Chỉ đưa trường có dữ liệu thật — bed_type/room_area_sqm
        // đang trống thì bỏ qua.
        $branchCategory = $loc ? Category::where('slug', $loc['branch_slug'])->where('category_type', 'product')->first() : null;
        $branchNode = $branchCategory ? \App\Support\BranchLodgingSchema::forBranch($branchCategory) : null;
        if ($branchNode) {
            // Đánh giá của cả chi nhánh không thuộc về phòng này — không lồng vào node của phòng.
            unset($branchNode['@context'], $branchNode['aggregateRating']);
        }
        $roomImages = collect(['Ảnh bìa', 'Ảnh chính', 'Thư viện'])
            ->flatMap(fn ($c) => $product->getMedia($c))
            ->map(fn ($m) => $m->hasGeneratedConversion('wide') ? $m->getUrl('wide') : $m->getUrl())
            ->unique()->take(5)->values()->all();
        $isDailyRoom = (int) $product->styles === 2;
        $roomSchema = [
            'name'         => html_entity_decode($roomDisplayName, ENT_QUOTES | ENT_HTML5),
            'description'  => html_entity_decode($schemaDescription, ENT_QUOTES | ENT_HTML5),
            'images'       => $roomImages,
            'occupancy'    => data_get($product->room_config, 'max_free_guests'),
            'amenities'    => $product->tags->pluck('name')->filter()->unique()->values()->all(),
            'price_unit'   => $isDailyRoom ? 'đêm' : 'khung giờ',
            'is_daily'     => $isDailyRoom,
            'contained_in' => $branchNode,
            // Địa chỉ + toạ độ RIÊNG của phòng (ô "Địa chỉ"/vĩ độ/kinh độ ở form phòng) — phòng nhập
            // địa chỉ khác các phòng còn lại của chi nhánh vẫn hiện đúng địa chỉ của chính nó.
            'address'      => trim((string) preg_replace('/\s+/u', ' ', (string) $product->address)) ?: null,
            'latitude'     => $product->latitude && (float) $product->latitude != 0.0 ? (float) $product->latitude : null,
            'longitude'    => $product->longitude && (float) $product->longitude != 0.0 ? (float) $product->longitude : null,
        ];

        $reviews = $ratingCount > 0
            ? $product->ratings()->with('customer:id,fullname')->latest()->limit(10)->get()
            : collect();

        $seoData = [
            // "Phòng Neon – Homestay 252 Xuân Thủy, An Bình, Cần Thơ | 365Home": có loại hình + địa
            // chỉ chi nhánh (từ khoá địa phương) thay cho "NEON - Đặt phòng tại 365 HOME" trước đây.
            'seo_title'          => $loc && $loc['branch_name']
                ? self::roomSeoTitle($roomDisplayName, (string) $loc['type_name'], (string) $loc['branch_name'])
                : $roomDisplayName . ' – Đặt phòng tại 365Home',
            'seo_description'    => $seoDescription,
            'seo_keywords'       => $seoKeywords,
            'og_image'           => $seoOgImage,
            'og_type'            => 'product',
            'canonical_url'      => $canonicalUrl,
            'offer_price'        => $offerPrice,
            'offer_low_price'    => $slotPrices?->n ? (int) $slotPrices->low : null,
            'offer_high_price'   => $slotPrices?->n ? (int) $slotPrices->high : null,
            'offer_count'        => (int) ($slotPrices?->n ?? 0),
            'offer_currency'     => 'VND',
            'offer_availability' => $product->is_in_stock ? 'InStock' : 'OutOfStock',
            'offer_url'          => $canonicalUrl,
            'offer_sku'          => $product->slug,
            'room_schema'        => $roomSchema,
            'video_ids'          => $videoIds,
            'video_name'         => $product->name,
            'video_description'  => $seoDescription,
            'video_upload_date'  => $product->updated_at?->toIso8601String(),
            'rating_average'     => $ratingCount > 0 ? round((float) $product->ratings()->avg('star'), 1) : null,
            'rating_count'       => $ratingCount,
            'reviews'            => $reviews->map(fn ($r) => [
                'author'  => $r->customer?->fullname ?: 'Khách ẩn danh',
                'star'    => (int) $r->star,
                'comment' => $r->comment,
                'date'    => $r->created_at?->toIso8601String(),
            ])->all(),
        ];

        // Breadcrumb theo đúng chuỗi silo của URL canonical (loại hình > khu vực > chi nhánh) —
        // rỗng (chỉ còn "Trang chủ > tên phòng") khi không xác định được chi nhánh của phòng.
        $breadcrumbParents = $loc ? [
            ['title' => $loc['type_name'], 'url' => url('/' . $loc['type_url_slug'])],
            ['title' => $loc['province_name'], 'url' => url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'])],
            ['title' => $loc['branch_name'], 'url' => url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $loc['branch_slug'])],
        ] : [];

        return view('bladethemev1::pages.product.detail', [
            'slug' => $slug,
            'name' => $product->name,
            'breadcrumbParents' => $breadcrumbParents,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'seoData' => $seoData,
        ]);
    }

    public function templateDetail($slug)
    {
        $template = Product::where([
            'slug' => $slug,
            'is_activated' => true,
            'type' => 'service'
        ])->whereHas('categories', function ($query) {
            $query->where('status', 1);
        })->with('tags:id,name')->first();

        if (!$template) {
            abort(404);
        }

        $seoKeywords    = $template->tags->pluck('name')->implode(', ');
        // Cùng fallback description như renderProductDetail() ở trên — tránh 'description' => ''
        // khi "Mô tả ngắn" chưa nhập (Google Search Console báo thiếu trường này).
        $seoDescription = html_entity_decode(strip_tags($template->short_description ?? ''));
        if ($seoDescription === '') {
            $seoDescription = html_entity_decode(strip_tags($template->description ?? ''));
        }
        if ($seoDescription === '') {
            $seoDescription = $template->name . ' - Mẫu giao diện tại 365 Home.';
        }
        $seoDescription = \Illuminate\Support\Str::limit(trim($seoDescription), 300, '...');
        $seoOgImage     = $template->hasMedia('Ảnh bìa')
                            ? $template->getFirstMedia('Ảnh bìa')->getUrl()
                            : null;
        $offerPrice     = $template->discount > 0
                            ? (float) $template->price - (float) $template->discount
                            : (float) $template->price;

        preg_match_all(
            '/(?:youtube\.com\/embed\/|youtu\.be\/)([a-zA-Z0-9_-]{11})/',
            $template->description ?? '',
            $ytMatches
        );
        $videoIds = array_unique($ytMatches[1]);

        $seoData = [
            'seo_title'          => $template->name . ' - Dịch vụ tại 365 HOME',
            'seo_description'    => $seoDescription,
            'seo_keywords'       => $seoKeywords,
            'og_image'           => $seoOgImage,
            'og_type'            => 'product',
            'offer_price'        => $offerPrice,
            'offer_currency'     => 'VND',
            'offer_availability' => $template->is_in_stock ? 'InStock' : 'OutOfStock',
            'offer_url'          => url()->current(),
            'offer_sku'          => $template->slug,
            'video_ids'          => $videoIds,
            'video_name'         => $template->name,
            'video_description'  => $seoDescription,
            'video_upload_date'  => $template->updated_at?->toIso8601String(),
        ];

        return view('bladethemev1::pages.template.detail', [
            'slug' => $slug,
            'name' => $template->name,
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor
        ]);
    }

    public function domainLookupDetail()
    {
        // Trang legacy: view livewire.domain-lookup-detail đã không còn → trước đây trả 500. Không có trang này nữa.
        abort(404);

        $this->primaryColor = $this->getFilamentPrimaryColor();

        return view('bladethemev1::pages.domain-lookup.index', [
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor
        ]);
    }

    public function home()
    {
        $seoData = [
            'seo_title'       => 'Đặt phòng nghỉ, coworking, phòng theo giờ tại 365 HOME',
            'seo_description' => 'Đặt phòng nghỉ, coworking, phòng theo giờ chất lượng tại 365 HOME',
            'seo_keywords'    => '365 home, đặt phòng, phòng theo giờ, coworking',
            'og_type'         => 'website',
            'canonical_url'   => url('/'),
        ];

        return view('bladethemev1::pages.home', [
            'primaryColor'     => $this->primaryColor,
            'primaryColorRgb'  => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'seoData'          => $seoData,
        ]);
    }

    // $type — slug URL rút gọn (homestay/khach-san/mini-house/villa/nha-nghi/chung-cu) khi vào
    // qua route '/{type}/{location?}' (product.search.type); null khi vào qua '/s/{location?}'
    // (product.search, không lọc loại hình). Không cần redirect/validate gì thêm ở đây — route đã
    // where()-ràng buộc $type chỉ nhận đúng 6 giá trị hợp lệ, còn việc LỌC theo loại hình hoàn
    // toàn nằm phía client (search-results.js tự suy filter 'type' từ pathname).
    public function searchProduct(Request $request, ?string $type = null, string $location = '')
    {
        // Route /s/{location?} chỉ có 1 tham số nhưng Laravel truyền tham số route THEO VỊ TRÍ → slug tỉnh rơi vào
        // $type (vd /s/tinh-lam-dong ra "Tìm kiếm phòng", không nhận tỉnh, bản đồ không về đúng chỗ). Trả về đúng biến.
        if ($request->route()?->getName() === 'product.search' && $type !== null && $location === '') {
            [$location, $type] = [$type, null];
        }

        // Ưu tiên location trên path (kiểu /s/ho-chi-minh), fallback query string
        // ?location=... để không phá các link cũ đã chia sẻ/bookmark trước khi đổi cấu trúc URL.
        $location = $location ?: $request->query('location', '');

        // Resolve province for map
        $province = null;
        $mapLat   = 16.0;
        $mapLng   = 106.0;
        $mapZoom  = 6;

        if ($location) {
            $province = Province::where('slug', $location)->first();
            if ($province && $province->lat && $province->lng) {
                $mapLat  = (float) $province->lat;
                $mapLng  = (float) $province->lng;
                $mapZoom = 13;
            }
        }

        $typeName = null;
        if ($type) {
            $typeDbSlug = BranchBookConfig::typeDbSlugFromUrl($type);
            $typeName   = $typeDbSlug ? RoomType::where('slug', $typeDbSlug)->value('name') : null;
        }

        // Generate unique description based on type and location
        // Tên khu vực hiển thị theo cách khách quen gọi (Tỉnh Lâm Đồng → "Đà Lạt") — Support\ProvinceLabel.
        $locName = $province ? \Modules\BladeThemeV1\Support\ProvinceLabel::name($province->slug, (string) $province->name) : 'Cần Thơ';
        $typeLower = $typeName ? strtolower($typeName) : 'phòng';

        if ($typeName && $province) {
            $seoDesc = 'Đặt ' . $typeLower . ' tại ' . $locName . ' theo giờ, ngày. Giá tốt, linh hoạt, chất lượng cao tại 365 HOME.';
        } elseif ($typeName) {
            $seoDesc = 'Đặt ' . $typeLower . ' theo giờ, ngày tại Cần Thơ. Giá tốt, linh hoạt, chất lượng cao tại 365 HOME.';
        } elseif ($province) {
            $seoDesc = 'Tìm kiếm phòng tại ' . $locName . ' theo giờ, ngày. Homestay, villa, mini-house, khách sạn - giá tốt, chất lượng tại 365 HOME.';
        } else {
            $seoDesc = 'Tìm kiếm phòng theo giờ, ngày tại Cần Thơ. Homestay, villa, mini-house, khách sạn - chất lượng, giá tốt tại 365 HOME.';
        }

        $seoData = [
            'seo_title'       => trim(($typeName ?: 'Tìm kiếm phòng') . ($province ? ' tại ' . $locName : '')) . ' | 365 HOME',
            'seo_description' => $seoDesc,
            'seo_keywords'    => 'đặt ' . $typeLower . ', ' . $locName . ', 365 home, tìm kiếm phòng',
            'og_type'         => 'website',
        ];

        // Danh sách phòng render sẵn server-side (chỉ hiện trong <noscript>, xem
        // pages/product/search.blade.php) — kết quả tìm kiếm thật ở trang này hoàn toàn do JS
        // (public/js/home-sections.js) gọi API rồi bơm vào DOM, nên crawler không chạy JS (nhiều
        // audit tool mặc định tắt JS, và một phần lượt crawl của Google) không thấy được link nào
        // tới 1 trong các phòng thật — khiến toàn bộ phòng trở thành "không thể phát hiện" dù có
        // trong sitemap.xml. Khối <noscript> này KHÔNG hiển thị gì khi JS bật (không ảnh hưởng giao
        // diện/UX hiện tại), chỉ để lộ link thật cho crawler không chạy JS.
        // Khối noscript ở trên (24 phòng + resolveLocationForProduct() từng phòng) chạy ở MỌI lượt tải
        // trang, chiếm phần lớn thời gian server phản hồi (PageSpeed "Server responded slowly": trang
        // tĩnh ~100ms, /homestay/can-tho ~200ms, /khach-san|/s/can-tho ~400-500ms phía server). Chỉ
        // crawler không chạy JS mới thấy nội dung này nên cache 10 phút theo loại hình + tỉnh + trang
        // là đủ tươi; trang > 100 (hiếm, có thể do bot dò) thì không cache để tránh phình cache.
        $noscriptPage = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $buildNoscript = function () use ($type, $province) {
            $noscriptQuery = Product::where(['is_activated' => true, 'is_in_stock' => true, 'type' => 'simple'])
                ->activeBranch()
                ->with(['categories:id,slug,parent_id', 'roomType:id,slug'])
                ->select(['id', 'name', 'slug', 'price', 'room_type_id'])
                // products.price của phòng luôn = 0 (giá thật nằm ở room_time_slots) → noscript từng in "0đ" cho
                // mọi phòng. Lấy giá thấp nhất của khung giờ thường, cùng nguồn với AggregateOffer ở trang phòng.
                ->withMin(['roomTimeSlots as slot_low_price' => fn ($q) => $q->whereNull('date')->where('price', '>', 0)], 'price');

            if ($type) {
                $typeDbSlug = BranchBookConfig::typeDbSlugFromUrl($type);
                if ($typeDbSlug) {
                    $noscriptQuery->whereHas('roomType', fn ($q) => $q->where('slug', $typeDbSlug));
                }
            }

            if ($province) {
                $branchCatIds = ProvinceBranch::where('province_id', $province->id)->pluck('categorie_id');
                $childCatIds  = Category::whereIn('parent_id', $branchCatIds)->pluck('id');
                $allCatIds    = $branchCatIds->merge($childCatIds);
                $noscriptQuery->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $allCatIds));
            }

            $noscriptRooms = $noscriptQuery->paginate(24);

            // Phòng chưa gắn chi nhánh nào (resolveLocationForProduct trả về null) thì /room/{slug}
            // cũng 404 (renderProductDetail yêu cầu category active) — loại hẳn khỏi danh sách thay vì
            // lộ link chết cho crawler.
            $noscriptRoomLinks = collect($noscriptRooms->items())->map(function ($room) {
                $loc = BranchBookConfig::resolveLocationForProduct($room);

                if (!$loc) {
                    return null;
                }

                return [
                    'name'  => $room->name,
                    'price' => (float) ($room->slot_low_price ?: $room->price),
                    'url'   => url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $loc['branch_slug'] . '/' . $room->slug . '/'),
                ];
            })->filter()->values();

            return ['links' => $noscriptRoomLinks->all(), 'total' => $noscriptRooms->total()];
        };
        $noscriptData = $noscriptPage <= 100
            ? Cache::remember('search-noscript:v1:' . md5(implode('|', [(string) $type, (string) ($province?->id ?? ''), $noscriptPage])), now()->addMinutes(10), $buildNoscript)
            : $buildNoscript();
        $noscriptRoomLinks = collect($noscriptData['links']);
        // Paginator dựng lại từ dữ liệu cache — view chỉ dùng total()/lastPage()/url() để in link phân trang.
        $noscriptRooms = (new \Illuminate\Pagination\LengthAwarePaginator(
            $noscriptData['links'], $noscriptData['total'], 24, $noscriptPage,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'pageName' => 'page']
        ))->withQueryString();

        // Trang loại hình + khu vực chưa có phòng nào (vd /nha-nghi/can-tho khi chưa có nhà nghỉ) là trang trống —
        // noindex để Google không coi là nội dung mỏng/trùng; có phòng trở lại thì tự index.
        if ($noscriptRooms->total() === 0) {
            $seoData['robots'] = 'noindex, follow';
        }

        // Từ khoá "homestay cần thơ" có trang đích là TRANG CHỦ (12/2026). Trang danh sách /homestay/can-tho từng được
        // Google chọn thay (title/H1 "Homestay tại Thành phố Cần Thơ" khớp đúng cụm) → 2 trang tranh nhau, thứ hạng nhảy
        // 8 ↔ 40-100. Đặt title/H1/description theo hướng "danh sách phòng", để cụm chính về trang chủ (trang này đã có
        // link "homestay Cần Thơ 365 Home" trỏ về trang chủ).
        $h1Override = null;
        if ($type === 'homestay' && $location === 'can-tho') {
            $seoData['seo_title']       = 'Danh sách phòng homestay ở Cần Thơ: giá, lịch trống | 365 HOME';
            $seoData['seo_description'] = 'Toàn bộ phòng homestay 365 Home ở Ninh Kiều, Cần Thơ: giá từng khung giờ, lịch trống, ảnh phòng. Đặt theo giờ, qua đêm hoặc theo ngày.';
            $h1Override                 = 'Danh sách phòng homestay ở Cần Thơ';
        }

        $seoData = $this->paginatedSeo($seoData, $request);

        // /s/can-tho (tìm phòng chung, mọi loại hình) bị Google index và nhận traffic từ từ khoá lạc
        // đề ("nội thất văn phòng cần thơ") — gom tín hiệu về trang danh sách homestay Cần Thơ. Chỉ
        // trang 1: trang 2+ đã noindex + canonical tự thân ở paginatedSeo(). robots.txt mở riêng đúng
        // URL này (SitemapController::robots()) để Googlebot vào được mà đọc thẻ canonical.
        if ($request->route()?->getName() === 'product.search' && $location === 'can-tho'
            && max((int) $request->query('page', 1), (int) $request->query('trang', 1)) <= 1) {
            $seoData['canonical_url'] = url('/homestay/can-tho');
        }

        return view('bladethemev1::pages.product.search', [
            'h1Override'       => $h1Override,
            'seoData'          => $seoData,
            'primaryColor'     => $this->primaryColor,
            'primaryColorRgb'  => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'province'         => $province,
            'location'         => $location,
            'mapLat'           => $mapLat,
            'mapLng'           => $mapLng,
            'mapZoom'          => $mapZoom,
            'noscriptRooms'      => $noscriptRooms,
            'noscriptRoomLinks'  => $noscriptRoomLinks,
            'typeNameDisplay'    => $typeName,
            'locationName'       => $locName,
            'roomCount'          => $noscriptRooms->total(),
        ]);
    }

    // Title trang phòng "Phòng Neon – Homestay 252 Xuân Thủy, An Bình, Cần Thơ | 365Home" — tên chi nhánh dài
    // (vd "385v3/14B, 385 Đ. Trần Nam Phú") đẩy title quá 60 ký tự, Google cắt mất phần cuối và SEO audit báo
    // "title too long". Rút gọn theo thứ tự: bỏ " | 365Home" → bỏ phần địa chỉ sau dấu phẩy đầu của chi nhánh.
    private static function roomSeoTitle(string $room, string $type, string $branch): string
    {
        $branch = trim((string) preg_replace('/\s+/u', ' ', $branch));
        $base   = $room . ' – ' . $type . ' ' . $branch;

        if (mb_strlen($base . ' | 365Home') <= 60) {
            return $base . ' | 365Home';
        }
        if (mb_strlen($base) <= 60) {
            return $base;
        }

        // Phần đầu là số hẻm kiểu "385v3/14B" thì lấy phần tên đường phía sau ("385 Đ. Trần Nam Phú").
        $parts = array_values(array_filter(array_map('trim', explode(',', $branch))));
        $pick  = collect($parts)->first(fn ($p) => ! str_contains($p, '/')) ?? ($parts[0] ?? $branch);
        $short = $room . ' – ' . $type . ' ' . $pick;
        if (mb_strlen($short . ' | 365Home') <= 60) {
            return $short . ' | 365Home';
        }

        return $short;
    }

    // Trang đích SEO (Modules\BladeThemeV1\Support\LandingPages): dùng nguyên dữ liệu trang tìm kiếm
    // /{type}/{location} (danh sách phòng, bản đồ, noscript links) rồi thay SEO + thêm H1/nội dung riêng.
    public function landingPage(Request $request, string $landing)
    {
        $page = \Modules\BladeThemeV1\Support\LandingPages::get($landing);
        abort_unless($page, 404);

        $view = $this->searchProduct($request, $page['type'], $page['location']);

        return $view->with([
            'landing'     => $page + ['slug' => $landing],
            'seoData'     => [
                'seo_title'       => $page['title'],
                'seo_description' => $page['description'],
                'seo_keywords'    => $page['keywords'],
                'og_type'         => 'website',
            ],
        ]);
    }

    // /chi-nhanh/{slug} — URL phẳng cũ (không có loại hình/khu vực). Luôn tự chuyển sang URL
    // canonical /{type}/{location}/{slug} nếu chi nhánh xác định được (xem renderBookingBoard()).
    public function bookingBoard(string $slug)
    {
        return $this->renderBookingBoard($slug, null, null);
    }

    // /{type}/{location}/{slug} — URL canonical, gộp loại hình + khu vực vào path cho SEO local.
    // $type/$location chỉ dùng để tự sửa về ĐÚNG loại hình + khu vực thật của chi nhánh (redirect
    // 301) nếu URL gõ sai — không dùng để lọc/tìm chi nhánh, vì slug chi nhánh vốn đã là duy nhất
    // toàn hệ thống (BranchBookConfig::build()).
    public function bookingBoardWithLocation(string $type, string $location, string $slug)
    {
        return $this->renderBookingBoard($slug, $type, $location);
    }

    private function renderBookingBoard(string $slug, ?string $type, ?string $location)
    {
        // Việc rút gọn slug chi nhánh (xem BranchBookConfig::LEGACY_BRANCH_SLUGS) chưa từng được
        // áp dụng thật trên dữ liệu (categories.slug vẫn giữ dạng đầy đủ) và đã bị huỷ — slug ĐẦY
        // ĐỦ mới là canonical. Nếu $slug đang gõ là 1 slug NGẮN đã lỡ chia sẻ/index trước đây, 301
        // về slug đầy đủ tương ứng (để route /chi-nhanh/{slug} bên dưới tiếp tục 301 lần nữa về URL
        // canonical /{type}/{location}/{slug}) thay vì ngược lại.
        $fullSlug = array_search($slug, BranchBookConfig::LEGACY_BRANCH_SLUGS, true);
        if ($fullSlug !== false) {
            return redirect('/chi-nhanh/' . $fullSlug, 301);
        }

        $result = BranchBookConfig::build($slug);

        abort_unless($result, 404);

        $branch = $result['branch'];
        $bookConfig = $result['bookConfig'];

        // Loại hình + khu vực THẬT của chi nhánh — nguồn sự thật duy nhất cho URL canonical,
        // không tin theo $type/$location trên path (có thể sai/cũ/giả).
        $loc = BranchBookConfig::resolveTypeAndLocationForBranch($branch);

        // URL đang truy cập không khớp loại hình/khu vực thật (kể cả trường hợp /chi-nhanh/{slug}
        // không có gì) → 301 thẳng về URL canonical duy nhất, tránh trang trùng nội dung
        // (duplicate content) trên nhiều URL khác nhau — tốt cho SEO hơn giữ cả 2 URL cùng sống.
        if ($loc && ($loc['type_url_slug'] !== $type || $loc['province_slug'] !== $location)) {
            return redirect('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $slug, 301);
        }

        $canonicalUrl = $loc
            ? url('/' . $loc['type_url_slug'] . '/' . $loc['province_slug'] . '/' . $slug)
            : url('/chi-nhanh/' . $slug);

        $seoData = [
            'seo_title' => 'Đặt phòng ' . $branch->name . ' | 365 HOME',
            'seo_description' => 'Bảng đặt phòng theo khung giờ tại chi nhánh ' . $branch->name . '.',
            'seo_keywords' => 'đặt phòng, khung giờ, ' . $branch->name,
            'og_type' => 'website',
            'canonical_url' => $canonicalUrl,
            // LodgingBusiness riêng của chi nhánh (null nếu chưa nhập toạ độ) — in ra ở seo.blade.php.
            'lodging_schema' => \App\Support\BranchLodgingSchema::forBranch($branch, $canonicalUrl),
        ];

        return view('bladethemev1::pages.booking-board', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
            'branch' => $branch,
            'bookConfig' => $bookConfig,
        ]);
    }

    public function cartPage()
    {
        // Trang legacy: component bladethemev1::cart không tồn tại (Homestay đặt phòng trực tiếp, không có giỏ hàng) → 404.
        abort(404);

        return view('bladethemev1::pages.cart.cart', [
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor
        ]);
    }

    public function paymentPage()
    {
        return view('bladethemev1::pages.payment.payment', [
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor
        ]);
    }

    public function accountPage()
    {
        $seoData = [
            'seo_title' => 'Tài khoản của tôi',
            'seo_description' => 'Quản lý thông tin tài khoản, đơn đặt phòng và ưu đãi thành viên tại 365 Home.',
            'og_type' => 'website',
            'robots' => 'noindex, follow',
        ];

        return view('bladethemev1::pages.account.index', [
            'seoData' => $seoData,
            'primaryColor' => $this->primaryColor,
            'primaryColorRgb' => $this->primaryColorRgb,
            'heavyPrimaryColor' => $this->heavyPrimaryColor,
            'lightPrimaryColor' => $this->lightPrimaryColor,
        ]);
    }

}
