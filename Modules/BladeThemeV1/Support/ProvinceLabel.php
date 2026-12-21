<?php

declare(strict_types=1);

namespace Modules\BladeThemeV1\Support;

// Tên gọi hiển thị của tỉnh/thành theo cách khách quen tìm kiếm — vd chi nhánh ở Tỉnh Lâm Đồng đều nằm trong
// Đà Lạt, khách tìm "homestay đà lạt" chứ không tìm "lâm đồng". Dùng cho trang chủ (điểm đến, khám phá chi nhánh)
// và trang tìm phòng theo tỉnh (H1/title/bản đồ). Tỉnh không có trong map: giữ nguyên tên (hoặc bỏ tiền tố
// "Tỉnh/Thành phố" khi gọi short()). Mở chi nhánh Lâm Đồng NGOÀI Đà Lạt thì cân nhắc bỏ dòng tương ứng.
final class ProvinceLabel
{
    public const LABELS = [
        'tinh-lam-dong' => 'Đà Lạt',
    ];

    /** Ảnh card "Các điểm đến thu hút" có sẵn trong public/images/destinations/{key}-{240|400}.webp. */
    public const IMAGES = [
        'tinh-lam-dong' => 'da-lat',
        'can-tho'       => 'can-tho',
    ];

    // Tên đầy đủ: "Đà Lạt" | "Thành phố Cần Thơ".
    public static function name(?string $slug, string $name): string
    {
        return self::LABELS[$slug] ?? $name;
    }

    // Tên ngắn: "Đà Lạt" | "Cần Thơ".
    public static function short(?string $slug, string $name): string
    {
        return self::LABELS[$slug] ?? trim((string) preg_replace('/^(Thành phố|Tỉnh)\s+/u', '', $name));
    }

    /** @return array{src: string, srcset: string}|null */
    public static function image(?string $slug): ?array
    {
        $key = self::IMAGES[$slug] ?? null;
        if (! $key || ! is_file(public_path('images/destinations/' . $key . '-400.webp'))) {
            return null;
        }

        return [
            'src'    => asset('images/destinations/' . $key . '-400.webp'),
            // 300w: card mobile rộng calc(40vw - 12px) ≈ 153px × DPR 1.75 ≈ 267px — trước chỉ có 240/400 nên
            // trình duyệt phải tải bản 400 (PageSpeed "Improve image delivery").
            'srcset' => asset('images/destinations/' . $key . '-240.webp') . ' 240w, '
                . asset('images/destinations/' . $key . '-300.webp') . ' 300w, '
                . asset('images/destinations/' . $key . '-400.webp') . ' 400w',
        ];
    }
}
