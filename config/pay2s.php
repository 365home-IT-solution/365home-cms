<?php

return [
    // Công tắc tổng: false = mọi đối tác dùng Pay2S quay về PayOS ngay — dùng khi cần ngắt Pay2S khẩn cấp.
    'enabled' => (bool) env('PAY2S_ENABLED', true),
    // Cổng chuyển khoản mặc định cho khoản thu mới: 'payos' (như trước đây) | 'pay2s'. Đổi ở CMS → Pay2S — cấu hình chung (ưu tiên hơn .env) để bật/tắt không cần deploy.
    'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'payos'),
    // Để trống thì tự lấy theo APP_URL (…/api/webhook/pay2s).
    'webhook_url' => env('PAY2S_WEBHOOK_URL'),
    // API giao dịch Pay2S (my.pay2s.vn → Tích hợp Web/App → token): cho phép hệ thống TỰ HỎI Pay2S giao dịch tiền vào khi webhook chậm/lỡ
    // (Pay2S chỉ gửi lại webhook 5 lần cách nhau 60 giây) và để trang QR xác nhận đơn ngay. Không đặt token thì chỉ dựa vào webhook.
    'api_token' => env('PAY2S_API_TOKEN'),
    'api_url' => env('PAY2S_API_URL', 'https://api.pay2s.vn'),
    // Pay2S giới hạn 60 request / phút: mọi lần hỏi từ trang QR dùng chung một nhịp tối thiểu giữa 2 lần gọi.
    'pull_throttle_seconds' => (int) env('PAY2S_PULL_THROTTLE', 3),
    // Khách chuyển khoản đúng số tiền nhưng nội dung không có mã thanh toán: true = tự xác nhận khi chỉ có đúng 1 yêu cầu đang chờ phù hợp (cùng tài khoản, số tiền, khung thời gian).
    // Mặc định tắt; chỉnh ở CMS → Pay2S — cấu hình chung (ưu tiên hơn .env).
    'auto_match_amount' => (bool) env('PAY2S_AUTO_MATCH_AMOUNT', false),
    // Khung thời gian khi tự khớp: giao dịch được nhận nếu đến sau lúc tạo yêu cầu và không muộn quá hạn yêu cầu quá số phút này (Pay2S báo biến động chậm).
    'auto_match_grace_minutes' => (int) env('PAY2S_AUTO_MATCH_GRACE', 3),
    // Partner API (BankHub — Hosted Link): đối tác tự liên kết ngân hàng ngay trên web/app của mình, OTP nhập trên trang của Pay2S.
    // Khoá lấy ở merchant.pay2s.vn → Bankhub → thiết lập (KHÁC API Token ở trên). UAT: https://api-partner-uat.pay2s.vn
    'partner_api_url' => env('PAY2S_PARTNER_API_URL', 'https://api-partner.pay2s.vn'),
    'partner_access_key' => env('PAY2S_PARTNER_ACCESS_KEY'),
    'partner_secret_key' => env('PAY2S_PARTNER_SECRET_KEY'),
    // Origin HTTPS (không có path) của web/app đã đăng ký "return URL" ở Pay2S — Hosted Link chỉ chạy trong origin này. Để trống = APP_URL.
    'partner_parent_origin' => env('PAY2S_PARTNER_PARENT_ORIGIN'),
];
