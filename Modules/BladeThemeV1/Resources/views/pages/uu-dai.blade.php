@extends('bladethemev1::layouts.master')

<x-bladethemev1::seo :seoData="$seoData" />

{{-- /uu-dai — ưu đãi, mini game, ưu đãi khi dùng ứng dụng và bằng chứng từ các kênh mạng xã hội của 365 Home.
     Trang "Điểm đặc biệt" trong bộ sitelinks thương hiệu (cùng /homestay/can-tho, /bang-gia, /ticket-booking).
     Video YouTube chỉ hiện ảnh thumbnail + link (KHÔNG nhúng iframe — mỗi khung nhúng tải thêm ~0.5–1MB JS, làm
     hỏng PageSpeed). Thêm/bớt chương trình: sửa mảng $promos / $videos bên dưới; chương trình đã kết thúc thì
     xoá khỏi mảng để trang không hiện ưu đãi hết hạn. Chỉ ghi đúng nội dung các bài đăng gốc — điều kiện chi tiết
     xem trong bài (link "Xem chi tiết"). --}}
@php
    $promos = [
        [
            'badge' => 'Khách mới',
            'title' => 'Đăng ký lần đầu, nhận liền bộ voucher 200K',
            'text'  => 'Tạo tài khoản 365 Home lần đầu trên website hoặc ứng dụng để nhận bộ voucher trị giá 200K, dùng trừ thẳng vào tiền phòng khi đặt.',
            'links' => [
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/share/p/1FaKhby1Xi/'],
                ['label' => 'Instagram', 'url' => 'https://www.instagram.com/p/Dhb-0Kno1B7/'],
            ],
        ],
        [
            'badge' => 'Mã mời',
            'title' => 'Nhập mã mời khi đăng ký, nhận voucher 50K',
            'text'  => 'Đăng ký tài khoản lần đầu và nhập mã mời của bạn bè để nhận thêm voucher 50K cho tài khoản.',
            'links' => [
                ['label' => 'Video hướng dẫn', 'url' => 'https://www.youtube.com/shorts/ZqAqLXFCSEg'],
            ],
        ],
        [
            'badge' => 'Mini game',
            'title' => 'Sưu tầm mảnh ghép, nhận ngay voucher 200K',
            'text'  => 'Mỗi lần lưu trú tại 365 Home là thêm cơ hội nhận mảnh ghép. Sưu tầm đủ bộ để đổi voucher 200K cho lần đặt phòng tiếp theo.',
            'links' => [
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/share/p/1FgtyMy9cm/'],
                ['label' => 'Video', 'url' => 'https://www.youtube.com/shorts/TV7mpMzyZOw'],
            ],
        ],
        [
            'badge' => 'Thẻ cào',
            'title' => 'Trả phòng là có thẻ cào voucher',
            'text'  => 'Sau khi hoàn tất kỳ lưu trú, khách nhận thẻ cào để cào ra voucher cho lần đặt sau. Xem video toàn bộ quá trình từ đặt phòng, nhận phòng đến trả phòng và nhận thẻ cào.',
            'links' => [
                ['label' => 'Xem video', 'url' => 'https://www.youtube.com/shorts/8dNFYJTpq0A'],
            ],
        ],
        [
            'badge' => 'Thành viên',
            'title' => 'Đã có tài khoản 365 Home? Nhiều ưu đãi đang chờ bạn',
            'text'  => 'Khách đã có tài khoản thường xuyên nhận thêm voucher và ưu đãi riêng. Đăng nhập để xem voucher đang có trong tài khoản trước khi đặt phòng.',
            'links' => [
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/share/p/1WcD7UwawT/'],
            ],
        ],
    ];

    $videos = [
        ['id' => 'TV7mpMzyZOw', 'title' => 'Sưu tầm mảnh ghép, nhận ngay voucher 200K tại 365Home'],
        ['id' => '8dNFYJTpq0A', 'title' => 'Quá trình từ đặt phòng đến trả phòng và nhận thẻ cào voucher'],
        ['id' => 'ZqAqLXFCSEg', 'title' => 'Nhận voucher 50K cho tài khoản đăng ký lần đầu (có nhập mã mời)'],
    ];

    $promoFaqs = [
        ['q' => 'Làm sao để nhận bộ voucher 200K khi đăng ký?', 'a' => 'Tạo tài khoản 365 Home lần đầu trên website hoặc ứng dụng. Voucher được đưa vào tài khoản để bạn chọn dùng ở bước thanh toán khi đặt phòng. Điều kiện chi tiết xem trong bài đăng của chương trình.'],
        ['q' => 'Mã mời dùng như thế nào?', 'a' => 'Khi đăng ký tài khoản lần đầu, nhập mã mời của người giới thiệu vào ô mã mời để nhận thêm voucher 50K. Video hướng dẫn có ở mục Video trên trang này.'],
        ['q' => 'Mảnh ghép và thẻ cào nhận ở đâu?', 'a' => 'Mảnh ghép và thẻ cào được tặng theo các kỳ lưu trú tại 365 Home và xem được trong tài khoản trên ứng dụng. Sưu tầm đủ bộ mảnh ghép để đổi voucher.'],
        ['q' => 'Voucher có dùng chung với giá khuyến mãi khung giờ không?', 'a' => 'Giá khuyến mãi khung giờ được trừ tự động khi đặt; voucher áp dụng thêm ở bước thanh toán theo điều kiện của từng voucher. Tổng tiền sau giảm luôn hiển thị trước khi bạn thanh toán.'],
        ['q' => 'Xem giá phòng hiện tại ở đâu?', 'a' => 'Trang Bảng giá liệt kê giá từng khung giờ của từng phòng homestay Cần Thơ cho hôm nay, kèm các khung giờ đang khuyến mãi.'],
    ];

    $playStoreUrl = 'https://play.google.com/store/apps/details?id=com.home365.app';
    $appStoreUrl  = 'https://apps.apple.com/us/app/365-home/id6781598163';
@endphp

@section('content')
    @livewire('bladethemev1::header')
    @livewire('bladethemev1::drawer-menu')

    <div class="bg-gray-50 px-4 py-10 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900">Ưu đãi 365 Home: voucher, mini game và quà tặng</h1>
                <p class="text-base text-gray-600 mt-2 leading-relaxed">
                    Khác với homestay thông thường, đặt phòng tại 365 Home Cần Thơ còn được tặng voucher khi đăng ký, nhận thẻ cào
                    sau khi trả phòng và sưu tầm mảnh ghép đổi quà. Tất cả ưu đãi dùng trực tiếp trên website và ứng dụng 365 Home,
                    kết hợp tự check-in bằng mã mở khoá và giá minh bạch từng khung giờ.
                </p>
            </div>

            <div class="space-y-8">
                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <h2 class="text-xl font-bold text-gray-900 mb-4">Ưu đãi đang có</h2>
                    <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($promos as $promo)
                            <article class="rounded-xl border border-gray-200 p-5">
                                <span style="display:inline-block; background:#fef2f2; color:#dc2626; font-size:12px; font-weight:700; padding:3px 10px; border-radius:999px;">{{ $promo['badge'] }}</span>
                                <h3 class="mt-3 text-base font-semibold text-gray-900">{{ $promo['title'] }}</h3>
                                <p class="mt-2 text-sm text-gray-600 leading-relaxed">{{ $promo['text'] }}</p>
                                <div class="mt-3 flex flex-wrap gap-3">
                                    @foreach ($promo['links'] as $link)
                                        <a href="{{ $link['url'] }}" target="_blank" rel="noopener" class="text-sm font-semibold text-primary hover:underline">Xem chi tiết: {{ $link['label'] }} →</a>
                                    @endforeach
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <h2 class="text-xl font-bold text-gray-900 mb-4">Video ưu đãi và trải nghiệm tại 365 Home</h2>
                    <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                        @foreach ($videos as $video)
                            <a href="https://www.youtube.com/shorts/{{ $video['id'] }}" target="_blank" rel="noopener" class="block rounded-xl border border-gray-200 overflow-hidden hover:underline">
                                <span style="position:relative; display:block; padding-top:75%; background:#111827;">
                                    <img src="https://i.ytimg.com/vi/{{ $video['id'] }}/hqdefault.jpg" alt="{{ $video['title'] }}" loading="lazy" decoding="async" width="480" height="360"
                                         style="position:absolute; inset:0; width:100%; height:100%; object-fit:cover;">
                                    <span aria-hidden="true" style="position:absolute; left:50%; top:50%; width:56px; height:56px; margin:-28px 0 0 -28px; border-radius:999px; background:rgba(220,38,38,.92); display:flex; align-items:center; justify-content:center;">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M8 5v14l11-7z"/></svg>
                                    </span>
                                </span>
                                <span class="block p-4 text-sm font-semibold text-gray-900">{{ $video['title'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <h2 class="text-xl font-bold text-gray-900 mb-4">Điểm khác biệt khi đặt phòng tại 365 Home</h2>
                    <ul class="list-disc list-inside space-y-2 text-gray-700 leading-relaxed">
                        <li><strong class="text-gray-900">Tự check-in, không lễ tân:</strong> thanh toán xong là có mã mở khoá, tự vào phòng đúng khung giờ đã đặt — xem <a href="{{ url('/huong-dan-tu-check-in') }}" class="font-medium text-primary hover:underline">hướng dẫn tự check-in</a>.</li>
                        <li><strong class="text-gray-900">Đặt đúng số giờ cần:</strong> theo giờ, qua đêm hoặc theo ngày, giá từng khung giờ công khai trên <a href="{{ url('/bang-gia') }}" class="font-medium text-primary hover:underline">bảng giá</a>.</li>
                        <li><strong class="text-gray-900">Voucher và mini game:</strong> voucher khi đăng ký, mã mời, thẻ cào sau khi trả phòng, sưu tầm mảnh ghép đổi quà.</li>
                        <li><strong class="text-gray-900">Tra cứu đơn mọi lúc:</strong> xem lại mã mở khoá và chỉ đường tại trang <a href="{{ url('/ticket-booking') }}" class="font-medium text-primary hover:underline">tra cứu đơn đặt phòng</a>.</li>
                    </ul>
                </section>

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <h2 class="text-xl font-bold text-gray-900 mb-2">Tải ứng dụng 365 Home để nhận ưu đãi</h2>
                    <p class="text-gray-700 leading-relaxed mb-4">Voucher, thẻ cào và mảnh ghép được lưu trong tài khoản — cài ứng dụng để đặt phòng, xem ưu đãi và mở cửa phòng ngay trên điện thoại.</p>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ $appStoreUrl }}" target="_blank" rel="noopener" class="inline-block rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-900 hover:underline">Tải trên App Store</a>
                        <a href="{{ $playStoreUrl }}" target="_blank" rel="noopener" class="inline-block rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-900 hover:underline">Tải trên Google Play</a>
                    </div>
                    <p class="text-gray-700 leading-relaxed mt-4">
                        Theo dõi sự kiện mới:
                        <a href="https://www.facebook.com/365home.254xuanthuy.cantho" target="_blank" rel="noopener" class="font-medium text-primary hover:underline">Facebook</a> ·
                        <a href="https://www.tiktok.com/@365.home" target="_blank" rel="noopener" class="font-medium text-primary hover:underline">TikTok</a>
                    </p>
                </section>

                <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 sm:p-8">
                    <x-bladethemev1::seo-content.faq-accordion :items="$promoFaqs" />
                </section>
            </div>
        </div>
    </div>

    @livewire('bladethemev1::footer')
    @livewire('bladethemev1::contact-link')
    @livewire('bladethemev1::notification')
@endsection
