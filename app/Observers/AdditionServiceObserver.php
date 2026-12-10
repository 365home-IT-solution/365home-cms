<?php

namespace App\Observers;

use App\Support\GeneratesImagePresets;
use App\Support\ResizesOversizedImage;
use Illuminate\Support\Facades\Storage;
use Modules\BladeThemeV1\App\Models\AdditionService;

// Ảnh dịch vụ kèm theo (nước suối, mì...) chỉ hiển thị 36px trên trang phòng nhưng ảnh gốc 417–800px,
// 88–238KB/ảnh (PageSpeed "Improve image delivery", đo trang phòng Pixel 2026-12-09). Sinh preset
// thumb (240px .avif) làm file anh em như Banner/Category — view dùng preset này, thiếu thì lùi về ảnh gốc.
// Ảnh cũ: `php artisan images:resize-oversized addition-service`.
class AdditionServiceObserver
{
    public function saved(AdditionService $service): void
    {
        if (blank($service->image)) {
            return;
        }

        if (! $service->wasRecentlyCreated && ! $service->wasChanged('image')) {
            return;
        }

        $path = Storage::disk('public')->path($service->image);

        if (! file_exists($path)) {
            return;
        }

        ResizesOversizedImage::apply($path);
        GeneratesImagePresets::apply($path);
    }
}
