{{-- "Các điểm đến thu hút" (kiểu Agoda): mỗi tỉnh/thành đang có chi nhánh + phòng mở đặt là 1 card, bấm vào mở
     danh sách phòng của tỉnh dạng card dài ngay trên trang chủ (window.__hmsOpenArea); link thật là /s/{tỉnh}. Dữ liệu: Modules\BladeThemeV1\Support\HomeDestinations
     (cache 60 phút). Server-render thuần, không Alpine — có mặt ngay trong HTML gốc. Không có tỉnh nào thì không render. --}}
@php($homeDestinations = \Modules\BladeThemeV1\Support\HomeDestinations::all())
@if (count($homeDestinations) > 0)
<div class="hs-destinations px-4 sm:px-6">
    <h2 class="text-xl font-bold text-gray-900 mb-3">Các điểm đến thu hút</h2>
    <ul class="hs-destinations-track">
        @foreach ($homeDestinations as $homeDestination)
            <li class="hs-destination">
                {{-- Bấm: mở danh sách phòng của tỉnh ngay trên trang chủ (ô tìm kiếm, home-mobile-search.js →
                     window.__hmsOpenArea) dạng card dài, không bản đồ. JS chưa sẵn sàng thì đi theo link /s/{tỉnh}. --}}
                <a href="{{ $homeDestination['url'] }}" class="hs-destination-link" title="Phòng tại {{ $homeDestination['province'] }}"
                   onclick="return !(window.__hmsOpenArea && window.__hmsOpenArea({{ json_encode(['id' => $homeDestination['id'], 'name' => $homeDestination['name'], 'full_name' => $homeDestination['full_name'], 'slug' => $homeDestination['slug'], 'subtitle' => $homeDestination['subtitle']], JSON_UNESCAPED_UNICODE) }}))">
                    <span class="hs-destination-img">
                        @if ($homeDestination['image'])
                            <img src="{{ $homeDestination['image'] }}"
                                 @if ($homeDestination['srcset']) srcset="{{ $homeDestination['srcset'] }}" sizes="(max-width: 1023px) min(calc(40vw - 12px), 200px), 200px" @endif
                                 alt="Homestay, khách sạn tại {{ $homeDestination['name'] }}" width="200" height="200" {{-- 2 thẻ đầu nằm trong màn hình đầu tiên, thẻ 1 là LCP của trang chủ mobile (PageSpeed 12/2026): không lazy, thẻ 1 ưu tiên cao (khớp preload ở pages/index). --}} @if ($loop->first) fetchpriority="high" @elseif ($loop->index > 1) loading="lazy" @endif>
                        @endif
                    </span>
                    <span class="hs-destination-name">{{ $homeDestination['name'] }}</span>
                    <span class="hs-destination-meta">{{ number_format($homeDestination['rooms'], 0, ',', '.') }} phòng · {{ $homeDestination['branches'] }} chi nhánh</span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
<style>
    .hs-destinations { margin-top: 8px; }
    .hs-destinations-track { display: flex; gap: 14px; overflow-x: auto; scroll-snap-type: x mandatory; padding-bottom: 4px; list-style: none; margin: 0; }
    .hs-destination { flex: 0 0 calc(40vw - 12px); max-width: 200px; scroll-snap-align: start; }
    .hs-destination-link { display: flex; flex-direction: column; align-items: center; text-decoration: none; gap: 6px; }
    .hs-destination-img { display: block; width: 100%; aspect-ratio: 1 / 1; border-radius: 16px; overflow: hidden; background: #f3f4f6; }
    .hs-destination-img img { width: 100%; height: 100%; object-fit: cover; transition: transform .25s ease; }
    .hs-destination-link:hover img { transform: scale(1.04); }
    .hs-destination-name { font-weight: 700; color: #111827; font-size: 15px; line-height: 1.3; }
    .hs-destination-link:hover .hs-destination-name { text-decoration: underline; }
    .hs-destination-meta { font-size: 12.5px; color: #6b7280; }
    @media (min-width: 1024px) {
        .hs-destination { flex-basis: 200px; }
    }
</style>
@endif
