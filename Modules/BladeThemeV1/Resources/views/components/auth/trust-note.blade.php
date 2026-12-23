{{-- Thông tin nhận diện doanh nghiệp + khuyến cáo bảo mật OTP, đặt ngay dưới form đăng nhập
     (trang /dang-nhap: components/auth/form; popup: livewire/auth-modal). Google Safe Browsing gắn cờ
     365home.vn là "trang lừa đảo" (12/2026): form SĐT + "mã gửi qua Zalo" + ô OTP 6 số trùng mẫu trang
     chiếm tài khoản Zalo giả mạo, trong khi tên công ty/MST chỉ nằm tận footer. Khối này cho khách và
     bộ lọc thấy rõ chủ thể thật ngay cạnh form. Chỉ dùng class đã có trong bundle CSS + style inline. --}}
<div class="text-xs text-gray-500" style="margin-top:20px;padding-top:14px;border-top:1px solid #e5e7eb;line-height:1.55;text-align:left;">
    <p class="flex items-center gap-1.5" style="margin:0 0 6px;color:#374151;font-weight:600;">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
        </svg>
        Bảo mật tài khoản
    </p>
    <p style="margin:0 0 8px;">Chỉ nhập mã OTP trên <strong>365home.vn</strong> hoặc ứng dụng 365 Home. 365 Home <strong>không bao giờ</strong> gọi điện hay nhắn tin yêu cầu bạn đọc mã OTP, mật khẩu hoặc thông tin thẻ.</p>
    <p class="text-gray-400" style="margin:0;">
        Công ty TNHH Thương mại Dịch vụ 365 HOME · MST 1801709047<br>
        252–254 Xuân Thủy, KDC Hồng Phát, An Bình, Cần Thơ · Hotline <a href="tel:0939174365" style="color:inherit;">0939 174 365</a><br>
        <a href="https://365home.vn/privacy" class="underline" style="color:inherit;">Chính sách bảo mật thông tin</a>
    </p>
</div>
