{{-- Thanh điều hướng dưới cùng trên mobile (ẩn từ 1024px — xem _site-extracted.scss).
     Bảng giá + Ưu đãi đưa thẳng ra thanh để khách thấy ngay; Yêu thích, Bài viết, Đăng nhập / Tài khoản gom vào
     nút "Menu" (3 gạch) mở 1 bảng trượt từ dưới lên. --}}
@php
    $currentUrl = request()->getPathInfo();
    // Nút Menu sáng lên khi đang ở 1 trang nằm trong menu thu gọn.
    $inMenu = in_array($currentUrl, ['/yeu-thich', '/bai-viet', '/tai-khoan'], true)
        || str_starts_with($currentUrl, '/bai-viet/')
        || request()->routeIs('login.page');
@endphp

<div
    class="bottom-navigation-1"
    x-data="{
        menuOpen: false,
        isLoggedIn: false,
        init() {
            this.check();
            window.addEventListener('auth-state-changed', () => this.check());
        },
        check() {
            this.isLoggedIn = !!(localStorage.getItem('auth_token') && localStorage.getItem('auth_user'));
        },
    }"
    @keydown.escape.window="menuOpen = false"
>
    {{-- Nền mờ phía sau bảng menu — bấm ra ngoài để đóng. --}}
    <div
        x-cloak
        x-show="menuOpen"
        x-transition.opacity
        @click="menuOpen = false"
        class="bn-menu-overlay"
    ></div>

    {{-- Bảng menu thu gọn: Yêu thích, Bài viết, Đăng nhập / Tài khoản. --}}
    <div
        x-cloak
        x-show="menuOpen"
        x-transition:enter="bn-menu-enter"
        x-transition:enter-start="bn-menu-enter-start"
        x-transition:enter-end="bn-menu-enter-end"
        x-transition:leave="bn-menu-leave"
        x-transition:leave-start="bn-menu-enter-end"
        x-transition:leave-end="bn-menu-enter-start"
        id="bn-more-menu"
        class="bn-menu-sheet"
        role="dialog"
        aria-label="Menu"
    >
        <div class="bn-menu-head">
            <span class="bn-menu-title">Menu</span>
            <button type="button" class="bn-menu-close" @click="menuOpen = false" aria-label="Đóng menu">
                <x-heroicon-o-x-mark />
            </button>
        </div>

        <a href="/yeu-thich" class="bn-menu-item {{ $currentUrl === '/yeu-thich' ? 'active' : '' }}">
            <x-heroicon-o-heart class="bn-menu-icon" />
            <span class="bn-menu-label">Yêu thích</span>
            <x-heroicon-o-chevron-right class="bn-menu-chevron" />
        </a>

        <a href="/bai-viet" class="bn-menu-item {{ str_starts_with($currentUrl, '/bai-viet') ? 'active' : '' }}">
            <x-heroicon-o-newspaper class="bn-menu-icon" />
            <span class="bn-menu-label">Bài viết</span>
            <x-heroicon-o-chevron-right class="bn-menu-chevron" />
        </a>

        {{-- Chưa đăng nhập: sang trang /dang-nhap riêng (cùng hành vi nút ở header desktop). --}}
        <a :href="isLoggedIn ? '/tai-khoan' : '{{ route('login.page') }}'"
           class="bn-menu-item {{ ($currentUrl === '/tai-khoan' || request()->routeIs('login.page')) ? 'active' : '' }}">
            <x-heroicon-o-user-circle class="bn-menu-icon" />
            <span class="bn-menu-label" x-text="isLoggedIn ? 'Tài khoản' : 'Đăng nhập'">Đăng nhập</span>
            <x-heroicon-o-chevron-right class="bn-menu-chevron" />
        </a>
    </div>

    <div class="bottom-nav-1">
        <a href="/" class="nav-item-1 {{ $currentUrl === '/' ? 'active' : '' }}">
            <div class="nav-icon-1">
                <x-heroicon-o-map />
            </div>
            <span class="nav-label-1">Khám phá</span>
        </a>

        <a href="/bang-gia" class="nav-item-1 {{ $currentUrl === '/bang-gia' ? 'active' : '' }}">
            <div class="nav-icon-1">
                <x-heroicon-o-banknotes />
            </div>
            <span class="nav-label-1">Bảng giá</span>
        </a>

        <a href="/uu-dai" class="nav-item-1 {{ $currentUrl === '/uu-dai' ? 'active' : '' }}">
            <div class="nav-icon-1">
                <x-heroicon-o-gift />
                {{-- Chấm đỏ thu hút chú ý vào Ưu đãi; ẩn khi đang ở chính trang Ưu đãi. --}}
                @if ($currentUrl !== '/uu-dai')
                    <span class="nav-hot-dot" aria-hidden="true"></span>
                @endif
            </div>
            <span class="nav-label-1">Ưu đãi</span>
        </a>

        {{-- Chọn khu vực — bản mobile của nút cùng tên ở header desktop (header-main.blade.php).
             Bắn sự kiện 'open-location-modal' mà location-modal.blade.php đang lắng nghe để mở lại
             popup chọn khu vực, kể cả sau khi khách đã đóng popup lúc mới vào site. Không dùng
             <a href>: đây là hành động mở popup tại chỗ, không điều hướng trang. --}}
        <button
            type="button"
            @click="menuOpen = false; window.dispatchEvent(new CustomEvent('open-location-modal'))"
            class="nav-item-1"
            style="background:none; border:none; font-family:inherit;"
        >
            <div class="nav-icon-1">
                <x-heroicon-o-map-pin />
            </div>
            <span class="nav-label-1">Khu vực</span>
        </button>

        <a :href="isLoggedIn ? '/tai-khoan#orders-section' : '/ticket-booking'"
           class="nav-item-1 {{ $currentUrl === '/ticket-booking' ? 'active' : '' }}">
            <div class="nav-icon-1">
                <x-heroicon-o-ticket />
            </div>
            <span class="nav-label-1" x-text="isLoggedIn ? 'Đơn hàng' : 'Tra cứu đơn'">Tra cứu đơn</span>
        </a>

        <button
            type="button"
            @click="menuOpen = !menuOpen"
            class="nav-item-1 {{ $inMenu ? 'active' : '' }}"
            :class="{ 'active': menuOpen }"
            :aria-expanded="menuOpen.toString()"
            aria-controls="bn-more-menu"
            style="background:none; border:none; font-family:inherit;"
        >
            <div class="nav-icon-1">
                <x-heroicon-o-bars-3 x-show="!menuOpen" />
                <x-heroicon-o-x-mark x-cloak x-show="menuOpen" />
            </div>
            <span class="nav-label-1">Menu</span>
        </button>
    </div>
</div>
