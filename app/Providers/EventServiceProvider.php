<?php

namespace App\Providers;

use App\Listeners\ResizeOversizedMedia;
use App\Listeners\StoreOriginalImageDimensions;
use App\Models\AskUser;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Province;
use App\Models\User;
use App\Observers\AdditionServiceObserver;
use App\Observers\AppPageObserver;
use App\Observers\AskUserObserver;
use App\Observers\BannerObserver;
use App\Observers\BranchObserver;
use App\Observers\CategoryObserver;
use App\Observers\CouponObserver;
use App\Observers\CustomerObserver;
use App\Observers\EventObserver;
use App\Observers\OrderObserver;
use App\Observers\PopupImageObserver;
use App\Observers\PostObserver;
use App\Observers\ProductObserver;
use App\Observers\ProvinceObserver;
use App\Observers\PromotionObserver;
use App\Observers\RoleObserver;
use App\Observers\UserBranchPermissionObserver;
use App\Observers\UserObserver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\DataPermission\Entities\UserBranchPermission;
use Modules\Payment\Entities\Order;
use Modules\Post\Entities\Post;
use Modules\Category\Entities\Category;
use Modules\Product\App\Models\Product;
use Modules\Promotion\App\Models\Coupon;
use Modules\Promotion\App\Models\Promotion;
use Modules\SettingCompany\Entities\Branch;
use Modules\AppPage\App\Models\AppPage;
use Modules\AppPage\App\Models\Banner;
use Modules\AppPage\App\Models\PopupImage;
use App\Models\Role;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        // Thứ tự QUAN TRỌNG: StoreOriginalImageDimensions phải chạy SAU ResizeOversizedMedia để
        // lưu đúng kích thước đã hạ (xem ghi chú trong listener).
        MediaHasBeenAddedEvent::class => [
            ResizeOversizedMedia::class,
            StoreOriginalImageDimensions::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        // Đối tác mới đăng ký → tự tặng gói dùng thử mặc định (số tháng ghi trên gói).
        \App\Models\Partner::created(function (\App\Models\Partner $partner) {
            try {
                app(\App\Services\SubscriptionService::class)->startTrial($partner);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        Customer::observe(CustomerObserver::class);
        Order::observe(OrderObserver::class);
        Role::observe(RoleObserver::class);
        User::observe(UserObserver::class);
        UserBranchPermission::observe(UserBranchPermissionObserver::class);
        Post::observe(PostObserver::class);
        Product::observe(ProductObserver::class);
        Branch::observe(BranchObserver::class);
        Coupon::observe(CouponObserver::class);
        Promotion::observe(PromotionObserver::class);
        Category::observe(CategoryObserver::class);
        Banner::observe(BannerObserver::class);
        PopupImage::observe(PopupImageObserver::class);
        Province::observe(ProvinceObserver::class);
        Event::observe(EventObserver::class);
        AskUser::observe(AskUserObserver::class);
        AppPage::observe(AppPageObserver::class);
        \Modules\BladeThemeV1\App\Models\AdditionService::observe(AdditionServiceObserver::class);

        // Đối tác tạo phòng / chi nhánh / dịch vụ đi kèm → báo Super Admin, xem App\Services\PartnerCatalogNotifier.
        $this->app->singleton(\App\Services\PartnerCatalogNotifier::class);
        $notifyCatalog = fn ($model) => app(\App\Services\PartnerCatalogNotifier::class)->created($model);
        Product::created($notifyCatalog);
        Category::created($notifyCatalog);
        \Modules\BladeThemeV1\App\Models\AdditionService::created($notifyCatalog);
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}

