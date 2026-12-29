@extends('bladethemev1::layouts.master')

<x-bladethemev1::seo :seoData="$seoData" />

{{-- /bang-gia — bảng giá từng khung giờ của từng phòng homestay Cần Thơ cho NGÀY HÔM NAY, gồm giá sau khuyến mãi
     (dữ liệu: Modules\BladeThemeV1\Support\CanThoPriceTable, cùng nguồn + cùng hàm tính tiền với lịch đặt phòng).
     Render sẵn từ server để Google đọc được toàn bộ bảng giá (không phụ thuộc JS). Trang "So sánh" trong bộ
     sitelinks thương hiệu (cùng /homestay/can-tho, /uu-dai, /ticket-booking) — giữ title/H1 đúng chữ "Bảng giá". --}}
@php
    $priceFaqs = [
        ['q' => 'Giá phòng 365 Home Cần Thơ được tính thế nào?', 'a' => 'Mỗi phòng có giá riêng cho từng khung giờ trên lịch đặt phòng. Bạn chọn khung giờ nào thì trả đúng giá khung giờ đó; chọn nhiều khung liền nhau thì tổng tiền được cộng sẵn và hiển thị trước khi thanh toán.'],
        ['q' => 'Giá trên trang này có phải giá cuối cùng không?', 'a' => 'Bảng giá trên là giá áp dụng cho hôm nay, đã trừ khuyến mãi đang chạy. Cuối tuần, ngày lễ hoặc khi có chương trình mới giá có thể khác; giá chính xác của ngày bạn chọn luôn hiển thị trên lịch đặt phòng trước khi thanh toán.'],
        ['q' => 'Khung giờ khuyến mãi là gì?', 'a' => 'Là những khung giờ đang được giảm giá trong hôm nay — giá cũ được gạch ngang, giá sau giảm hiển thị bên cạnh kèm tên chương trình. Khi đặt đúng khung giờ đó, phần giảm giá được trừ tự động.'],
        ['q' => 'Ở qua đêm thì giá thế nào?', 'a' => 'Khung giờ qua đêm được đánh dấu riêng trong bảng giá của từng phòng: nhận phòng buổi tối và trả phòng vào sáng hôm sau, tính một giá cho cả khung.'],
        ['q' => 'Có mã giảm giá nào dùng thêm được không?', 'a' => 'Có. Tài khoản đăng ký mới được tặng bộ voucher và còn nhiều chương trình như sưu tầm mảnh ghép, thẻ cào sau khi trả phòng. Xem chi tiết tại trang Ưu đãi của 365 Home.'],
    ];
@endphp

@section('content')
    @livewire('bladethemev1::header')
    @livewire('bladethemev1::drawer-menu')

    <div class="bg-gray-50 px-4 py-10 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900">Bảng giá phòng homestay 365 Home Cần Thơ</h1>
                <p class="text-base text-gray-600 mt-2 leading-relaxed">
                    Giá từng khung giờ của tất cả phòng homestay 365 Home ở Cần Thơ, áp dụng cho hôm nay
                    {{ \Illuminate\Support\Carbon::parse($priceTable['date'])->format('d/m/Y') }}. Các khung giờ đang khuyến mãi
                    hiển thị giá cũ gạch ngang và giá sau giảm. Đặt theo giờ, qua đêm hoặc theo ngày, tự check-in bằng mã mở khoá,
                    không cần lễ tân.
                </p>
            </div>

            <div class="space-y-8">
                @if (count($priceTable['branches']) > 0)
                    @php($hasDailyPrice = collect($priceTable['branches'])->contains(fn ($b) => !empty($b['daily_from'])))
                    <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                        <h2 class="text-xl font-bold text-gray-900 mb-4">Giá theo chi nhánh</h2>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm border border-gray-200 rounded-xl overflow-hidden">
                                <thead class="bg-gray-50 text-gray-900">
                                    <tr>
                                        <th class="text-left p-3">Chi nhánh</th>
                                        <th class="text-right p-3">Theo giờ từ</th>
                                        <th class="text-right p-3">Qua đêm từ</th>
                                        @if ($hasDailyPrice)<th class="text-right p-3">Theo ngày từ</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($priceTable['branches'] as $summary)
                                        <tr class="border-t border-gray-100">
                                            <td class="p-3"><a href="#chi-nhanh-{{ $loop->iteration }}" class="font-medium text-gray-900 hover:underline">{{ $summary['name'] }}</a></td>
                                            <td class="p-3 text-right">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($summary['hourly_from']) ?: '—' }}</td>
                                            <td class="p-3 text-right">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($summary['overnight_from']) ?: '—' }}</td>
                                            @if ($hasDailyPrice)<td class="p-3 text-right">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($summary['daily_from']) ?: '—' }}</td>@endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-2 text-xs text-gray-500">Giá thấp nhất hôm nay (đã trừ khuyến mãi) của các chi nhánh đang hoạt động; giá từng phòng ở bên dưới.</p>
                    </section>
                @endif

                @forelse ($priceTable['branches'] as $branch)
                    <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8" id="chi-nhanh-{{ $loop->iteration }}">
                        <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                            <h2 class="text-xl font-bold text-gray-900">Bảng giá {{ $branch['name'] }}</h2>
                            <a href="{{ $branch['url'] }}" class="text-sm font-semibold text-primary hover:underline">Xem lịch trống và đặt phòng →</a>
                        </div>

                        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                            @foreach ($branch['rooms'] as $room)
                                <article class="rounded-xl border border-gray-200 overflow-hidden">
                                    <a href="{{ $room['url'] }}" class="block" style="position:relative; padding-top:62%; background:#f3f4f6;">
                                        @if ($room['image'])
                                            <img src="{{ $room['image'] }}" @if ($room['image_thumb']) srcset="{{ $room['image_thumb'] }} 240w, {{ $room['image'] }} 480w" sizes="(min-width: 1024px) 380px, (min-width: 768px) 45vw, 92vw" @endif
                                                 alt="Phòng {{ $room['name'] }} – {{ $branch['name'] }}" loading="lazy" decoding="async" width="480" height="298"
                                                 style="position:absolute; inset:0; width:100%; height:100%; object-fit:cover;">
                                        @endif
                                        @if ($room['has_promo'])
                                            <span style="position:absolute; top:8px; left:8px; background:#dc2626; color:#fff; font-size:12px; font-weight:700; padding:3px 10px; border-radius:999px;">Đang khuyến mãi</span>
                                        @endif
                                    </a>
                                    <div class="p-4">
                                        <h3 class="text-base font-semibold text-gray-900 mb-2"><a href="{{ $room['url'] }}" class="hover:underline">Phòng {{ $room['name'] }}</a></h3>
                                        @if (count($room['slots']) > 0)
                                            <table class="w-full text-sm">
                                                <tbody>
                                                    @foreach ($room['slots'] as $slot)
                                                        <tr class="border-t border-gray-100">
                                                            <td class="py-2 pr-2 text-gray-700">
                                                                {{ $slot['label'] }}@if ($slot['overnight'] && ! str_contains(mb_strtolower($slot['label']), 'đêm')) <span class="text-xs text-gray-500">(qua đêm)</span>@endif
                                                                @if ($slot['promo'])
                                                                    <span class="block text-xs font-semibold" style="color:#dc2626;">{{ $slot['promo'] }}</span>
                                                                @endif
                                                            </td>
                                                            <td class="py-2 text-right whitespace-nowrap">
                                                                @if ($slot['promo'] && $slot['base'] > $slot['final'])
                                                                    <span class="text-xs text-gray-400" style="text-decoration:line-through;">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($slot['base']) }}</span>
                                                                    <span class="block font-bold" style="color:#dc2626;">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($slot['final']) }}</span>
                                                                @else
                                                                    <span class="font-semibold text-gray-900">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($slot['final']) }}</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        @endif
                                        @if ($room['daily_from'])
                                            <p class="mt-2 text-sm text-gray-700">Theo ngày: từ <strong class="text-gray-900">{{ \Modules\BladeThemeV1\Support\CanThoPriceTable::vnd($room['daily_from']) }}</strong>/đêm</p>
                                        @endif
                                        <a href="{{ $room['url'] }}" class="mt-3 inline-block text-sm font-semibold text-primary hover:underline">Chọn khung giờ →</a>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @empty
                    <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                        <p class="text-gray-700">Bảng giá đang được cập nhật. Vui lòng xem giá trực tiếp trên <a href="{{ url('/homestay/can-tho') }}" class="font-medium text-primary hover:underline">danh sách phòng homestay Cần Thơ</a>.</p>
                    </section>
                @endforelse

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <h2 class="text-xl font-bold text-gray-900 mb-4">Cách tính giá phòng tại 365 Home</h2>
                    <ul class="list-disc list-inside space-y-2 text-gray-700 leading-relaxed">
                        <li><strong class="text-gray-900">Theo giờ:</strong> mỗi khung giờ có giá riêng, chọn bao nhiêu khung trả bấy nhiêu, không tính tròn ngày.</li>
                        <li><strong class="text-gray-900">Qua đêm:</strong> một giá cho cả khung, nhận phòng buổi tối và trả phòng sáng hôm sau.</li>
                        <li><strong class="text-gray-900">Theo ngày:</strong> tính theo đêm lưu trú, phù hợp khi ở dài ngày.</li>
                        <li><strong class="text-gray-900">Khuyến mãi:</strong> khung giờ đang giảm giá được trừ tự động khi đặt; có thể dùng thêm voucher trong tài khoản.</li>
                        <li><strong class="text-gray-900">Minh bạch:</strong> tổng tiền hiển thị đầy đủ trước khi thanh toán, không phát sinh phí ẩn.</li>
                    </ul>
                    <p class="text-gray-700 leading-relaxed mt-4">
                        Xem thêm:
                        <a href="{{ url('/homestay/can-tho') }}" class="font-medium text-primary hover:underline">danh sách phòng homestay Cần Thơ</a>,
                        <a href="{{ url('/homestay-can-tho-theo-gio') }}" class="font-medium text-primary hover:underline">homestay Cần Thơ theo giờ</a>,
                        <a href="{{ url('/homestay-tu-check-in-can-tho') }}" class="font-medium text-primary hover:underline">homestay tự check-in Cần Thơ</a>
                        và <a href="{{ url('/uu-dai') }}" class="font-medium text-primary hover:underline">ưu đãi 365 Home</a>.
                    </p>
                </section>

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <x-bladethemev1::seo-content.faq-accordion :items="$priceFaqs" />
                </section>
            </div>
        </div>
    </div>

    @livewire('bladethemev1::footer')
    @livewire('bladethemev1::contact-link')
    @livewire('bladethemev1::notification')
@endsection
