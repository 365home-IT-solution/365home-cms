{{-- Khối "Homestay Cần Thơ của 365 Home" trên trang chủ: trang chủ là trang đích cho từ khoá "homestay cần thơ"
     (SERP toàn trang dạng danh sách chỗ ở: OTA, bài "top homestay"), nên đưa danh sách chi nhánh + giá tham khảo
     lên dạng mở sẵn thay vì nằm trong mục thu gọn. Dữ liệu: Modules\BladeThemeV1\Support\HomeBranchCards (cache
     60 phút, giá khung giờ thường từ room_time_slots — không phải giá ngày lễ). Không có chi nhánh nào thì không
     render gì. --}}
@php($homeBranchCards = \Modules\BladeThemeV1\Support\HomeBranchCards::canTho())
@php($homeLowestPrice = \Modules\BladeThemeV1\Support\HomeBranchCards::lowestPrice())
{{-- Ẩn cột "Theo ngày" khi chưa chi nhánh nào có khung giá theo ngày (tránh 5 ô "—"). --}}
@php($homeHasDaily = collect($homeBranchCards)->contains(fn ($c) => !empty($c['daily'])))
@if (count($homeBranchCards) > 0)
<section class="py-6 sm:py-8 bg-white" aria-labelledby="home-branch-cards-title">
    <div class="w-full max-w-7xl mx-auto px-4 sm:px-6">
        <h2 id="home-branch-cards-title" class="text-2xl font-bold text-gray-900 mb-2">
            Homestay Cần Thơ của 365 Home: {{ count($homeBranchCards) }} chi nhánh ở Ninh Kiều
        </h2>
        <p class="text-sm sm:text-base text-gray-600 leading-relaxed max-w-4xl mb-5">
            Tất cả homestay Cần Thơ của 365 Home đều tự check-in bằng khoá mã số, nằm trong quận Ninh Kiều, gần bến
            Ninh Kiều, chợ đêm và các trường đại học.
            @if ($homeLowestPrice)
                Giá thuê theo khung giờ từ {{ \Modules\BladeThemeV1\Support\HomeBranchCards::vnd($homeLowestPrice) }},
            @endif
            đặt và thanh toán ngay trên web hoặc ứng dụng. Mới đi Cần Thơ lần đầu? Đọc thêm
            <a href="{{ url('/bai-viet/homestay-can-tho') }}" class="font-medium text-primary hover:underline">kinh nghiệm chọn homestay Cần Thơ</a>.
        </p>

        <ul class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach ($homeBranchCards as $homeBranchCard)
                <li class="rounded-2xl border border-gray-100 bg-gray-50 p-4 flex flex-col">
                    <h3 class="text-base font-semibold text-gray-900">
                        <a href="{{ $homeBranchCard['url'] }}" class="hover:underline">{{ $homeBranchCard['name'] }}</a>
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ $homeBranchCard['rooms'] }} phòng{{ $homeBranchCard['ward'] ? ' · ' . $homeBranchCard['ward'] : '' }}, Cần Thơ
                    </p>
                    <dl class="mt-3 grid {{ $homeHasDaily ? 'grid-cols-3' : 'grid-cols-2' }} gap-2 text-center text-sm">
                        <div class="rounded-xl bg-white p-2">
                            <dt class="text-gray-500">Theo giờ</dt>
                            <dd class="font-semibold text-gray-900">{{ $homeBranchCard['hourly'] ? 'từ ' . \Modules\BladeThemeV1\Support\HomeBranchCards::vnd($homeBranchCard['hourly']) : '—' }}</dd>
                        </div>
                        <div class="rounded-xl bg-white p-2">
                            <dt class="text-gray-500">Qua đêm</dt>
                            <dd class="font-semibold text-gray-900">{{ $homeBranchCard['overnight'] ? 'từ ' . \Modules\BladeThemeV1\Support\HomeBranchCards::vnd($homeBranchCard['overnight']) : '—' }}</dd>
                        </div>
                        @if ($homeHasDaily)
                        <div class="rounded-xl bg-white p-2">
                            <dt class="text-gray-500">Theo ngày</dt>
                            <dd class="font-semibold text-gray-900">{{ $homeBranchCard['daily'] ? 'từ ' . \Modules\BladeThemeV1\Support\HomeBranchCards::vnd($homeBranchCard['daily']) : '—' }}</dd>
                        </div>
                        @endif
                    </dl>
                    @if (!empty($homeBranchCard['room_list']))
                        <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Phòng tại {{ $homeBranchCard['name'] }}">
                            @foreach ($homeBranchCard['room_list'] as $homeRoom)
                                <li><a href="{{ $homeRoom['url'] }}" class="inline-block rounded-full bg-white border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:border-gray-400">{{ $homeRoom['name'] }}{{ $homeRoom['price'] ? ' · từ ' . \Modules\BladeThemeV1\Support\HomeBranchCards::vnd($homeRoom['price']) : '' }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                    <a href="{{ $homeBranchCard['url'] }}" class="mt-3 inline-block text-sm font-semibold text-primary hover:underline">Xem phòng và lịch trống</a>
                </li>
            @endforeach
        </ul>

        <p class="mt-3 text-xs text-gray-500">
            Giá tham khảo của khung giờ thường, có thể khác vào cuối tuần và ngày lễ. Giá chính xác hiển thị trên lịch đặt phòng của từng phòng.
        </p>
    </div>
</section>
@endif
