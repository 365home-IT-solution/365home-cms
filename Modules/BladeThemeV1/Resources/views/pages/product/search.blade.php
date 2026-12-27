@extends('bladethemev1::layouts.master')

<x-bladethemev1::seo :seoData="$seoData" />

@section('content')
    @php
        // ?view=branches — panel bên phải hiển thị danh sách phòng + bảng đặt khung giờ của chi
        // nhánh được chọn (thay cho bản đồ, không có ý nghĩa khi đang liệt kê chi nhánh). Livewire
        // Book component mount 1 lần với config rỗng, "load-branch" (search-results.js) nạp lại
        // dữ liệu chi nhánh mỗi khi người dùng bấm 1 card — xem Book::loadBranch(). /{type}/
        // {location} (bất kỳ loại hình nào — homestay/khach-san/mini-house/villa/nha-nghi/chung-cu,
        // xem BranchBookConfig::typeUrlSlugs()) là URL rút gọn của /s/{location}?view=branches
        // (không mang query ?view=) nên ngầm định luôn ở chế độ này — cùng luật với isBranchesView()
        // trong search-results.js.
        $isBranchesView = request()->query('view') === 'branches'
            || collect(\Modules\BladeThemeV1\Support\BranchBookConfig::typeUrlSlugs())
                ->contains(fn ($t) => request()->is($t . '/*'));
        // ?view=list — danh sách phòng TOÀN KHỔ, KHÔNG bản đồ (kiểu Agoda): dùng cho card "Các điểm đến thu hút"
        // ở trang chủ (components/home/destinations). Không tải Leaflet/search-map; search-results.js tự bỏ qua
        // phần bản đồ khi không có #search-map / initSearchMap. Bỏ ?view=list là về lại giao diện có bản đồ.
        $isListView = request()->query('view') === 'list' && ! $isBranchesView;
        // URL API danh sách chi nhánh — PHẢI trùng từng ký tự với buildBranchesApiUrl() trong
        // search-results.js (province = location trên path, type = ?type= hoặc suy từ /{type}/)
        // để JS dùng lại được request gửi sớm bên dưới. Trang đích SEO ($landing) bỏ qua.
        $branchesPrefetchUrl = null;
        if ($isBranchesView && empty($landing) && $location !== '' && preg_match('/^[a-z0-9_-]+$/', $location)) {
            $prefetchType = (string) (request()->query('type') ?: \Modules\BladeThemeV1\Support\BranchBookConfig::typeDbSlugFromUrl((string) request()->segment(1)));
            if ($prefetchType === '' || preg_match('/^[a-z0-9_-]+$/', $prefetchType)) {
                $branchesPrefetchUrl = '/api/v1/search/branches?' . http_build_query(array_filter(['province' => $location, 'type' => $prefetchType]));
            }
        }
        // Dữ liệu chi nhánh nhúng sẵn vào HTML (đúng dữ liệu API trên trả về — cùng hàm
        // SearchController::branchesDataForProvince()), cache 5 phút: JS không phải gọi API nữa và
        // ảnh 2 thẻ đầu (LCP) được <link rel="preload"> ngay từ HTML — script inline phải chờ CSS
        // phía trước tải xong mới chạy, nên fetch() trong script vẫn bị muộn ~400ms (PageSpeed
        // "Network dependency tree": API treo sau search-page.min.css). Lỗi thì lùi về fetch như cũ.
        $initialBranches = null;
        if ($branchesPrefetchUrl && $province) {
            try {
                $initialBranches = \Illuminate\Support\Facades\Cache::remember(
                    'search-branches-initial:v1:' . $province->id . ':' . $prefetchType,
                    now()->addMinutes(5),
                    fn () => json_decode(json_encode(\App\Http\Controllers\Api\SearchController::branchesDataForProvince($province, $prefetchType !== '' ? $prefetchType : null)), true)
                );
            } catch (\Throwable $e) {
                report($e);
                $initialBranches = null;
            }
        }
        // Bề rộng hiển thị thẻ chi nhánh (lưới 2 cột .branches-track) — dùng chung cho preload ở đây
        // và <img sizes> do JS dựng (window.__BRANCH_CARD_SIZES), lệch nhau thì preload bị bỏ phí.
        $branchCardSizes = '(min-width: 768px) 330px, calc(50vw - 20px)';
        $branchCardSrcset = function (array $t): string {
            $set = array_filter([
                !empty($t['thumb'])  ? $t['thumb'] . ' 240w'  : null,
                !empty($t['small'])  ? $t['small'] . ' 360w'  : null,
                !empty($t['card'])   ? $t['card'] . ' 480w'   : null,
                !empty($t['medium']) ? $t['medium'] . ' 768w' : null,
            ]);
            return count($set) > 1 ? implode(', ', $set) : '';
        };
    @endphp

    @if ($branchesPrefetchUrl && $initialBranches)
        {{-- Preload ảnh LCP: trình duyệt thấy ngay khi đọc HTML (preload scanner), không chờ CSS/JS/API.
             href/imagesrcset/imagesizes PHẢI khớp <img> do window.branchCardHtml() dựng thì mới dùng lại. --}}
        @foreach (array_slice($initialBranches['data'] ?? [], 0, 2) as $b)
            @if (!empty($b['thumbnail']['card']))
                <link rel="preload" as="image" fetchpriority="high" href="{{ $b['thumbnail']['card'] }}" @if ($branchCardSrcset($b['thumbnail'])) imagesrcset="{{ $branchCardSrcset($b['thumbnail']) }}" imagesizes="{{ $branchCardSizes }}" @endif>
            @endif
        @endforeach
        <script>
            window.__BRANCH_CARD_SIZES = @json($branchCardSizes);
            window.__branchesPrefetch = { url: @json($branchesPrefetchUrl), promise: Promise.resolve(@json($initialBranches)) };
        </script>
    @elseif ($branchesPrefetchUrl)
        {{-- Không lấy được dữ liệu nhúng sẵn → gửi request API sớm (search-results.js dùng lại qua
             window.__branchesPrefetch). <link rel="preload" as="fetch"> để trình duyệt gọi API ngay
             khi đọc HTML thay vì đợi script inline (bị CSS phía trước chặn). --}}
        <link rel="preload" as="fetch" crossorigin="anonymous" href="{{ $branchesPrefetchUrl }}">
        <script>
            (function () {
                var url = @json($branchesPrefetchUrl);
                window.__BRANCH_CARD_SIZES = @json($branchCardSizes);
                var promise = fetch(url, { headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .catch(function () { return null; });
                window.__branchesPrefetch = { url: url, promise: promise };
            })();
        </script>
    @endif

    <script>
        // Trang tìm kiếm có bản đồ sticky neo theo chiều cao header — nếu header tự thu gọn khi
        // cuộn (như các trang khác) thì bản đồ bị giật theo mỗi lần chiều cao đó đổi. Khoá header
        // ở trạng thái đầy đủ trong lúc ở trang này; trả lại hành vi bình thường khi rời trang.
        window.__headerAlwaysExpanded = true;
        document.addEventListener('livewire:navigating', function () {
            window.__headerAlwaysExpanded = false;
        }, { once: true });
    </script>
    @livewire('bladethemev1::header')
    @livewire('bladethemev1::drawer-menu')

    @if (!empty($landing))
        {{-- Trang đích SEO (LandingPages): bộ lọc không nằm trên URL — search-results.js đọc từ đây. --}}
        <script>window.__searchPreset = @json(['type' => $landing['type'], 'location' => $landing['location']]);</script>
    @else
        {{-- H1 theo loại hình + khu vực (vd "Homestay tại Thành phố Cần Thơ") thay cho "Tìm kiếm phòng" chung chung —
             trang /{type}/{location} là trang đích SEO cho từ khoá đặt phòng theo khu vực. --}}
        <h1 class="sr-only">{{ ($h1Override ?? null) ?: (($typeNameDisplay || $province) ? trim(($typeNameDisplay ?: 'Phòng') . ' tại ' . $locationName) : 'Tìm kiếm phòng') }}</h1>
    @endif

    <link rel="stylesheet" href="{{ asset('css/search-page.min.css') }}?v={{ filemtime(public_path('css/search-page.min.css')) }}">

    @unless ($isListView)
    <link rel="stylesheet" href="{{ asset('css/leaflet.min.css') }}" />
    @else
    <style>
        /* ?view=list: bỏ bố cục bottom-sheet (mobile) / 2 cột danh sách + bản đồ (desktop) của search-page.css. */
        #search-layout.search-list-view { display: block; height: auto; overflow: visible; }
        #search-layout.search-list-view #rooms-left-panel { position: static; width: 100%; height: auto; min-height: 0; max-height: none; border-radius: 0; box-shadow: none; transition: none; }
        #search-layout.search-list-view #sheet-handle { display: none; }
        #search-layout.search-list-view #sheet-scroll { overflow: visible; }
        .search-list-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 14px 0; }
        .search-list-toolbar a { font-size: 14px; font-weight: 600; color: #0f766e; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d1d5db; border-radius: 999px; padding: 6px 14px; }
        .search-list-toolbar a:hover { background: #f0fdfa; }
        @media (min-width: 768px) {
            .search-list-toolbar { padding: 24px 4px 0; }
            #search-layout.search-list-view .branch-grid { grid-template-columns: repeat(4, 1fr); }
        }
    </style>
    @endunless

    {{-- Danh sách phòng thật, chỉ hiện khi trình duyệt TẮT JavaScript — kết quả tìm kiếm bình
         thường (bên dưới) hoàn toàn do JS bơm vào DOM sau khi gọi API, nên trình duyệt/crawler tắt
         JS không bao giờ thấy được link tới phòng nào cả. <noscript> không hiển thị gì khi JS bật
         nên KHÔNG ảnh hưởng giao diện hiện tại, chỉ để lộ link thật cho crawler không chạy JS (xem
         BladeThemeV1Controller::searchProduct()). --}}
    @if($noscriptRoomLinks->isNotEmpty())
        <noscript>
            <div class="md:max-w-11xl md:mx-auto md:px-6 py-6">
                <h2 class="text-lg font-bold text-gray-900 mb-4">Danh sách phòng</h2>
                <ul class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    @foreach($noscriptRoomLinks as $room)
                        <li>
                            <a href="{{ $room['url'] }}" class="block p-4 rounded-xl border border-gray-200">
                                <span class="block font-semibold text-gray-900">{{ $room['name'] }}</span>
                                @if ($room['price'] > 0)<span class="block text-sm text-gray-500">Giá từ {{ number_format($room['price'], 0, ',', '.') }}đ</span>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
                <x-bladethemev1::paginate :items="$noscriptRooms" />
            </div>
        </noscript>
    @endif

    <div id="search-layout" class="md:max-w-11xl md:mx-auto md:px-6 {{ $isListView ? 'search-list-view' : '' }}">

        <div id="rooms-left-panel" class="{{ $isBranchesView ? 'branches-peek' : '' }}">
            <div id="sheet-handle" class="md:hidden"></div>
            <div id="sheet-scroll">
                @if (!empty($landing))
                    <div class="px-4 md:px-0 pt-4 md:pt-[30px]">
                        <h1 class="text-2xl font-bold text-gray-900">{{ $landing['h1'] }}</h1>
                        <p class="mt-1 text-sm text-gray-600 leading-relaxed">{{ $landing['intro'] }}</p>
                    </div>
                @endif
                @if ($isListView)
                    <div class="search-list-toolbar">
                        <span class="text-sm text-gray-500">{{ $province ? 'Phòng tại ' . $locationName : 'Tất cả phòng' }}</span>
                        <a href="{{ url()->current() }}" rel="nofollow">
                            <svg style="width:16px;height:16px" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                            Xem bản đồ
                        </a>
                    </div>
                @endif
                <div id="search-results-mount">
                    <div class="mt-0 md:mt-[30px] search-count-header">
                        <p class="search-count-title" style="font-weight:500;color:#6b7280;">Đang tải kết quả...</p>
                    </div>
                    <div id="search-results-body"></div>
                </div>
                <script type="application/json" id="branch-map-data">[]</script>
            </div>
        </div>

        @unless ($isListView)
        {{-- Luôn hiện bản đồ ở đây, kể cả ?view=branches (trước đây bị thay bằng panel đặt lịch
             inline khi chọn 1 chi nhánh — đã bỏ, card chi nhánh giờ điều hướng thẳng sang
             /branch/{slug} thay vì load inline, xem search-results.js). --}}
        <div id="map-col">
            <div id="search-map"></div>

            @if (isset($province) && $province)
                <div style="position:absolute;top:1rem;left:1rem;z-index:10;pointer-events:none;">
                    <div
                        style="background:rgba(255,255,255,.92);backdrop-filter:blur(4px);border-radius:12px;padding:7px 14px;box-shadow:0 2px 8px rgba(0,0,0,.1);display:inline-flex;align-items:center;gap:6px;">
                        <svg style="width:14px;height:14px;color:#0f766e;flex-shrink:0;" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span style="font-size:13px;font-weight:700;color:#111827;">{{ $locationName }}</span>
                    </div>
                </div>
            @endif
        </div>
        @endunless
    </div>

    @unless ($isListView)
    <script src="{{ asset('js/leaflet.min.js') }}"></script>
    @include('partials.map-base')

    <script>
        window.__searchMapConfig = {
            lat: {{ $mapLat ?? 16.0 }},
            lng: {{ $mapLng ?? 106.0 }},
            zoom: {{ $mapZoom ?? 6 }},
            @if (isset($province) && $province && $province->lat && $province->lng)
                provinceLat: {{ $province->lat }},
                provinceLng: {{ $province->lng }},
            @else
                provinceLat: null,
                provinceLng: null,
            @endif
        };
    </script>
    <script src="{{ asset('js/search-map.min.js') }}?v={{ filemtime(public_path('js/search-map.min.js')) }}"></script>
    @endunless

    <script src="{{ asset('js/home-sections.min.js') }}?v={{ filemtime(public_path('js/home-sections.min.js')) }}"></script>
    {{-- Tên khu vực hiển thị ở tiêu đề "N phòng tại …" (Support\ProvinceLabel: Tỉnh Lâm Đồng → Đà Lạt) — search-results.js
         dùng thay meta.province_name của API (API giữ nguyên tên hành chính cho app). --}}
    <script>window.__searchLocationLabel = @json($province ? $locationName : null);</script>
    <script src="{{ asset('js/search-results.min.js') }}?v={{ filemtime(public_path('js/search-results.min.js')) }}"></script>

    {{-- ============== NỘI DUNG SEO TĨNH: Giới thiệu / Vì sao chọn / FAQ ==============
         Kết quả tìm kiếm ở trên hoàn toàn do JS bơm vào #search-results-body (xem noscript ở đầu
         file) nên HTML gốc gần như không có chữ nào — audit tool flag "low text-to-HTML ratio"
         cho toàn bộ 6 trang loại hình (/villa, /mini-house, /homestay...) + các biến thể
         /{type}/{location}. Khối dưới đây render tĩnh, luôn có trong HTML gốc bất kể JS, không
         đụng vào khu vực tìm kiếm/bản đồ phía trên. CHỈ dùng dạng PHP-inline một dòng (không dùng
         từ khoá đóng dạng khối riêng) — xem chú thích tương tự trong flash-sale.blade.php, lý do
         là bộ nén Blade ghép nhầm directive mở với từ khoá đóng ĐẦU TIÊN tìm thấy trong TOÀN BỘ
         file (kể cả trong comment), có thể nuốt nhầm khối @php ở đầu file này (dòng 6). --}}
    @if (!empty($landing))
        <x-dynamic-component :component="'bladethemev1::landing.' . $landing['slug']" :room-count="$roomCount" />
    @else
    @php($typeLabel = $typeNameDisplay ?: 'Phòng')
    @php($typeLower = $typeNameDisplay ? mb_strtolower($typeNameDisplay) : 'phòng')
    @php($locationLabel = $locationName ?: 'Cần Thơ')

    <section class="py-8 sm:py-10 bg-white">
        <div class="w-full max-w-7xl mx-auto px-4 sm:px-6">
            <div class="rounded-3xl bg-gray-50 border border-gray-100 p-6 sm:p-8">
                <h2 class="text-2xl font-bold text-gray-900 mb-3">Đặt {{ $typeLower }} tại {{ $locationLabel }} theo giờ, theo ngày</h2>
                <p class="text-gray-600 leading-relaxed max-w-3xl">
                    365 Home cung cấp đa dạng lựa chọn {{ $typeLower }} tại {{ $locationLabel }}, hỗ trợ đặt
                    theo giờ hoặc theo ngày tuỳ nhu cầu.
                    @if ($roomCount > 0)
                        Hiện có {{ number_format($roomCount) }} phòng đang mở đặt trong khu vực này,
                    @endif
                    cập nhật giá và tình trạng phòng trống theo thời gian thực ngay trên trang tìm kiếm.
                    Toàn bộ quy trình xem giá, chọn khung giờ và đặt phòng đều thực hiện trực tiếp trên
                    website hoặc ứng dụng di động 365 Home, không cần gọi điện đặt trước.
                    @if ($province && str_contains($province->slug, 'can-tho'))
                        Xem tổng quan các chi nhánh, bảng giá và cách tự check-in tại trang
                        <a href="{{ url('/') }}" class="text-teal-700 font-semibold underline">homestay Cần Thơ 365 Home</a>.
                    @endif
                </p>
            </div>
        </div>
    </section>

    <section class="py-6 sm:py-8 bg-white">
        <div class="w-full max-w-7xl mx-auto px-4 sm:px-6">
            <x-bladethemev1::seo-content.feature-grid title="Vì sao đặt {{ $typeLower }} tại 365 Home" :items="[
                ['icon' => 'clock', 'title' => 'Đặt phòng linh hoạt', 'text' => 'Chọn thuê theo giờ hoặc theo ngày, xác nhận đặt phòng ngay trên website hoặc ứng dụng.'],
                ['icon' => 'tag', 'title' => 'Giá minh bạch', 'text' => 'Xem giá và tình trạng phòng trống trực tiếp trên trang tìm kiếm, không phát sinh phí ẩn.'],
                ['icon' => 'shield', 'title' => 'Khoá thông minh, an toàn', 'text' => 'Nhiều phòng được trang bị khoá điện tử, hỗ trợ quản lý và mở khoá từ xa.'],
                ['icon' => 'device', 'title' => 'Ứng dụng 365 Home', 'text' => 'Đặt phòng, theo dõi đơn và nhận ưu đãi mọi lúc trên ứng dụng di động 365 Home.'],
            ]" />
        </div>
    </section>

    @php($searchFaqs = [
        ['q' => 'Đặt ' . $typeLower . ' theo giờ tại ' . $locationLabel . ' như thế nào?', 'a' => 'Khách chọn khung giờ nhận/trả phòng phù hợp ngay trên trang tìm kiếm hoặc ứng dụng 365 Home, hệ thống xác nhận đặt phòng ngay mà không cần gọi điện trước.'],
        ['q' => 'Giá hiển thị đã bao gồm những gì?', 'a' => 'Giá hiển thị trên từng phòng được cập nhật theo thời gian thực, chi tiết dịch vụ đi kèm (nếu có) được hiển thị đầy đủ trong bước xem chi tiết phòng trước khi đặt.'],
        ['q' => 'Có thể hủy hoặc đổi lịch đặt phòng không?', 'a' => 'Chính sách hủy/đổi lịch có thể khác nhau theo từng loại phòng và thời điểm đặt, được hiển thị rõ trong bước đặt phòng trước khi thanh toán.'],
        ['q' => '365 Home có ứng dụng di động không?', 'a' => 'Có. Ứng dụng 365 Home có trên App Store và Google Play, cho phép đặt phòng, theo dõi đơn đặt và nhận ưu đãi.'],
    ])
    <section class="py-6 sm:py-8 bg-gray-50">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <x-bladethemev1::seo-content.faq-accordion :items="$searchFaqs" />
        </div>
    </section>
    @endif

 @livewire('bladethemev1::footer')
    @livewire('bladethemev1::contact-link')
    @livewire('bladethemev1::notification')
@endsection
