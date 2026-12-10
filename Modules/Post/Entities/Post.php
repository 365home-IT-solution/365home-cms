<?php

namespace Modules\Post\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Auth;
use Modules\Category\Entities\Category;
use Modules\Category\Traits\Categorizable;
use Modules\Comment\Entities\Comment;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Tags\HasTags;

class Post extends Model implements HasMedia
{
    use HasFactory,
        Categorizable,
        InteractsWithMedia,
        HasTags,
        HasUlids;

    protected $fillable = [
        'title',
        'slug',
        'summary',
        'content',
        'status',
        'seo_title',
        'seo_description',
        'seo_keywords',
        'published_at',
        'author_id',
        'editor_id',
    
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($post) {
            if (empty($post->author_id)) {
                $post->author_id = Auth::id();
            }
        });

        static::deleting(function ($post) {
            $post->comments()->delete();
        });

        // Báo IndexNow (Bing/Yandex/Seznam/Naver — không phải Google, xem
        // config/services.php) ngay khi bài viết published lần đầu hoặc nội dung bài đã
        // published có thay đổi, để giảm độ trễ phát hiện bài mới/cập nhật thay vì chờ
        // crawler tự quay lại sitemap.xml. afterCommit() để chỉ bắn sau khi transaction
        // (nếu có) đã lưu xong, tránh ping URL mà request có thể bị rollback.
        // Ảnh chèn trong nội dung (TinyEditor upload thẳng /storage/...) => sinh bản AVIF thu nhỏ để
        // trang bài viết có srcset (App\Support\PostContentImages). Chạy SAU khi trả response — mỗi
        // ảnh encode 4 bản AVIF, mất vài giây; ảnh đã có preset thì GeneratesImagePresets chỉ ghi đè.
        static::saved(function ($post) {
            if ($post->wasRecentlyCreated || $post->wasChanged('content')) {
                $content = (string) $post->content;
                dispatch(fn () => \App\Support\PostContentImages::generate($content))->afterResponse();
            }
        });

        static::saved(function ($post) {
            if ($post->status !== 'published') {
                return;
            }

            $justPublished = $post->wasRecentlyCreated || $post->wasChanged('status');
            $contentChanged = $post->wasChanged(['title', 'slug', 'content', 'seo_title', 'seo_description']);

            if (!$justPublished && !$contentChanged) {
                return;
            }

            \App\Jobs\SubmitUrlToIndexNow::dispatch([
                url('/bai-viet/' . $post->slug),
            ])->afterCommit();
        });
    }

    /**
     * Ngày hiển thị cho khách (thẻ bài, trang chi tiết, sắp xếp "Mới nhất"): ngày LÊN LỊCH xuất bản.
     * Bài tạo trước rồi lên lịch đăng sau có created_at là ngày tạo nháp — hiện ngày đó là sai.
     * Bài cũ không có published_at thì lùi về created_at.
     */
    public function getDisplayDateAttribute(): ?\Illuminate\Support\Carbon
    {
        return $this->published_at ?? $this->created_at;
    }

    /** Bài khách được thấy: đã xuất bản VÀ đã tới giờ lên lịch (published_at trống = đăng ngay). */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'published')
            ->where(function (Builder $q) {
                $q->whereNull($this->qualifyColumn('published_at'))
                    ->orWhere($this->qualifyColumn('published_at'), '<=', now());
            });
    }

    /** Sắp xếp mới nhất theo ngày đăng (lên lịch), bài cũ không có published_at thì theo ngày tạo. */
    public function scopeLatestPublished(Builder $query): Builder
    {
        // wrap() qua grammar để có tiền tố bảng (cms_) và dấu `…` — orderByRaw không tự thêm tiền tố.
        $grammar = $query->getQuery()->getGrammar();

        return $query->orderByRaw(
            'COALESCE('.$grammar->wrap($this->qualifyColumn('published_at')).', '.$grammar->wrap($this->qualifyColumn('created_at')).') DESC'
        );
    }

    // Normalize seo_keywords: DB may store JSON array or comma string → always return comma string
    public function getSeoKeywordsAttribute($value): string
    {
        if (empty($value)) return '';
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return implode(', ', $decoded);
        }
        return $value;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function categories()
    {
        return $this->morphToMany(Category::class, 'categorizable');
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function ratings()
    {
        return $this->hasMany(PostRating::class);
    }

    public function ratingAverage(): float
    {
        return round((float) $this->ratings()->avg('rating'), 1);
    }

    public function ratingCount(): int
    {
        return $this->ratings()->count();
    }

    // Cùng convention với Modules\Product\App\Models\Product::registerMediaConversions() — dùng
    // chung tên/kích thước để srcset responsive trên frontend đọc được nhất quán giữa các loại
    // media. Ảnh cũ đã upload trước khi thêm hàm này cần chạy lại:
    // php artisan media-library:regenerate --only="Modules\Post\Entities\Post"
    public function registerMediaConversions(?Media $media = null): void
    {
        // "medium" 768: ảnh đại diện trang bài viết trên mobile hiển thị ~386px × DPR 1.75 ≈ 680px —
        // thiếu bậc này trình duyệt phải tải bản wide 1080 (PageSpeed: 71KB, dư ~43KB).
        foreach (['thumb' => 240, 'card' => 480, 'medium' => 768, 'wide' => 1080, 'full' => 1440] as $name => $size) {
            $this->addMediaConversion($name)
                ->fit(Fit::Max, $size, $size)
                ->format('avif')
                ->quality(72)
                ->nonQueued();
        }

        // Ảnh chia sẻ mạng xã hội (og:image/twitter:image): 1200×630 (1.91:1), JPEG vì nhiều
        // crawler (Zalo, một số bản Facebook) chưa đọc được AVIF.
        $this->addMediaConversion('og')
            ->performOnCollections('Ảnh chính')
            ->fit(Fit::Crop, 1200, 630)
            ->format('jpg')
            ->quality(82)
            ->nonQueued();
    }
}
