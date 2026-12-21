@extends('bladethemev1::layouts.master')

<x-bladethemev1::seo :seoData="$seoData"/>

@if (request()->path() === '/')
    @push('head')
        {{-- LCP trang chủ (PageSpeed 12/2026) là ảnh thẻ ĐẦU của "Các điểm đến thu hút" (components/home/destinations) —
             preload từ <head> để tải ngay, không đợi tới lúc parser gặp <img>. imagesrcset/imagesizes PHẢI khớp <img> đó
             để trình duyệt dùng lại đúng file đã preload. (Banner "Ưu đãi" không còn ở màn hình đầu nên bỏ preload.) --}}
        @php($lcpDestination = \Modules\BladeThemeV1\Support\HomeDestinations::all()[0] ?? null)
        @if ($lcpDestination && $lcpDestination['image'])
            <link rel="preload" as="image" fetchpriority="high" href="{{ $lcpDestination['image'] }}"
                  @if ($lcpDestination['srcset']) imagesrcset="{{ $lcpDestination['srcset'] }}" imagesizes="(max-width: 1023px) min(calc(40vw - 12px), 200px), 200px" @endif>
        @endif
    @endpush
@endif

@section('content')

    {{-- Trang chủ: $page->title chỉ là "Trang chủ" (cũng là nhãn menu) — H1 như vậy không cho Google
         biết trang nói về gì, nên trang chủ dùng H1 mô tả riêng chứa các từ khoá chính. --}}
    @if (request()->path() === '/')
        <h1 class="sr-only">365Home - Homestay Cần Thơ tự check-in, giá rẻ, đặt phòng theo giờ, qua đêm, theo ngày</h1>
    @else
        <h1 class="sr-only">{{ $page->title ?? config('app.name', '365 HOME') }}</h1>
    @endif

    @livewire('bladethemev1::header')
    @livewire('bladethemev1::drawer-menu')

    @if (request()->path() === '/')
        {{-- Trang chủ: chỉ render hero-section + các section tùy chỉnh. Instance mặc định này chỉ
             có thanh tìm kiếm thu gọn + menu của MOBILE (lg:hidden) — máy tính không in (xem
             App\Support\ViewportMode). --}}
        @if (\App\Support\ViewportMode::rendersMobile())
            {{-- compactBar=false: thanh thu gọn của instance này không bao giờ hiện ở trang chủ (xem HeroSection). --}}
            @livewire('bladethemev1::hero-section', ['compactBar' => false])
        @endif
        {{-- Ô tìm kiếm kiểu Agoda ngay đầu trang — mobile lẫn desktop (12/2026: desktop bỏ banner + khung tìm kiếm
             đè banner, dùng chung ô này; kết quả là danh sách card dài ngay trên trang chủ, không bản đồ). --}}
        <x-bladethemev1::home.mobile-search :room-types="data_get($criticalHome ?? [], 'room_types', [])" />
        @livewire('bladethemev1::flash-sale', ['criticalHome' => $criticalHome ?? []])
        @livewire('bladethemev1::voucher')

        {{-- Bài viết mới + chi nhánh/khu vực: link nội bộ render sẵn trong HTML cho SEO --}}
        <x-bladethemev1::home.internal-links />

    @else
        {{-- Các trang khác: render CMS components bình thường --}}
        <div>
            @foreach ($configuration as $config)
                <x-bladethemev1::layout :page="$page" :componentName="$config['component']['name']" :loop="$loop" :config="$config['layout']" :primaryColor="$primaryColor">
                    @isset($config['component'])
                        @livewire('bladethemev1::' . $config['component']['name'], ['config' => $config, 'loop' => $loop])
                    @endisset
                </x-bladethemev1::layout>
            @endforeach
        </div>
    @endif

    @livewire('bladethemev1::footer')
    @livewire('bladethemev1::contact-link')
    @livewire('bladethemev1::notification')

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.documentElement.style.setProperty('--swiper-theme-color', @json($primaryColor));
        });
    </script>
@endsection
