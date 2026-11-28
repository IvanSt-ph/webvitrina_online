<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory; 
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Services\CategoryCacheService; // ← ДОБАВЛЕНО

class Category extends Model
{
    // строка подключения фабрики для тестов
    use HasFactory; // <- СТРОКА ДОБАВЛЕНА

    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'icon',
        'image',
    ];

    /* ============================================================
     | 🔗 СВЯЗИ
     ============================================================ */

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function attributes()
    {
        return $this->belongsToMany(Attribute::class, 'attribute_category');
    }

    /* ============================================================
     | 🔥 КЭШ: СТРУКТУРА ДЛЯ РЕКУРСИЙ
     ============================================================ */

    public static function tree()
    {
        return Cache::remember('cat.tree', 3600, function () {
            return self::select('id', 'parent_id')
                ->get()
                ->groupBy('parent_id');
        });
    }

    public function allChildrenIds()
    {
        $tree  = self::tree();
        $ids   = collect([$this->id]);
        $stack = [$this->id];

        while (!empty($stack)) {
            $current = array_pop($stack);

            if (!empty($tree[$current])) {
                foreach ($tree[$current] as $child) {
                    $ids->push($child->id);
                    $stack[] = $child->id;
                }
            }
        }

        return $ids->unique();
    }

    /* ============================================================
     | 🔥 КЭШ: ПОЛНОЕ ДЕРЕВО
     ============================================================ */

    public static function fullTree()
    {
        return Cache::remember('cat.full', 3600, function () {
            return self::query()
                ->select('id', 'name', 'slug', 'parent_id', 'icon', 'image')
                ->with([
                    'children' => function ($q) {
                        $q->select('id', 'name', 'slug', 'parent_id', 'icon', 'image')
                          ->orderBy('name');
                    },
                    'children.children' => function ($q) {
                        $q->select('id', 'name', 'slug', 'parent_id', 'icon', 'image')
                          ->orderBy('name');
                    },
                ])
                ->whereNull('parent_id')
                ->orderBy('name')
                ->get();
        });
    }

    /* ============================================================
     | 🔧 УТИЛИТЫ
     ============================================================ */

    public function siblings()
    {
        return self::where('parent_id', $this->parent_id)
            ->where('id', '!=', $this->id)
            ->get();
    }

    public function allProducts()
    {
        return Product::whereIn('category_id', $this->allChildrenIds());
    }

    /* ============================================================
     | 🖼 АКСЕССОРЫ
     ============================================================ */

    public function getIconUrlAttribute(): string
    {
        $path = $this->icon;
        if ($path && !str_contains($path, '/')) {
            $path = 'categories/icons/' . $path;
        }
        return \App\Support\PublicImage::url($path, 'images/image-placeholder.svg');
    }

    public function getCategorySvgUrlAttribute(): ?string
    {
        return \App\Support\CategorySvg::urlForSlug($this->slug);
    }

    public function getRootImageCandidatesAttribute(): array
    {
        return $this->buildRootImageCandidates();
    }

    public function getImageCandidatesAttribute(): array
    {
        return $this->parent_id === null
            ? $this->buildRootImageCandidates()
            : $this->storedImageCandidates();
    }

    private function buildRootImageCandidates(): array
    {
        $placeholder = asset('images/image-placeholder.svg');
        $candidates = [];

        if ($imageUrl = $this->storedImageUrl($this->image)) {
            $candidates[] = $imageUrl;
        }

        if ($this->parent_id === null
            && is_string($this->slug)
            && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $this->slug)) {
            $defaultPath = 'images/categories/defaults/' . rawurlencode($this->slug) . '.webp';
            $svgUrl = $this->category_svg_url;

            if (is_file(public_path($defaultPath))) {
                $candidates[] = asset($defaultPath);
            }

            if ($svgUrl) {
                $candidates[] = $svgUrl;
            }
        }

        // Keep an administrator-provided icon as a final image fallback.
        if ($iconUrl = $this->storedImageUrl($this->icon, true)) {
            $candidates[] = $iconUrl;
        }

        $candidates[] = $placeholder;

        return array_values(array_unique($candidates));
    }

    private function storedImageCandidates(): array
    {
        $icon = $this->icon;
        if ($icon && !str_contains($icon, '/')) {
            $icon = 'categories/icons/' . $icon;
        }

        return \App\Support\PublicImage::candidatesFromPaths(
            [$this->image, $icon],
            'images/image-placeholder.svg'
        );
    }

    private function storedImageUrl(?string $path, bool $icon = false): ?string
    {
        if ($icon && $path && !str_contains($path, '/')) {
            $path = 'categories/icons/' . $path;
        }

        $placeholder = asset('images/image-placeholder.svg');
        $url = \App\Support\PublicImage::candidatesFromPaths(
            [$path],
            'images/image-placeholder.svg'
        )[0] ?? $placeholder;

        return $url === $placeholder ? null : $url;
    }

    public function getImageUrlAttribute(): string
    {
        return $this->image_candidates[0];
    }

    public function getImageThumbUrlAttribute(): string
    {
        return $this->image_url;
    }

    /* ============================================================
     | ⚙️ ХУКИ
     ============================================================ */

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($category) {
            if (empty($category->slug)) {
                $slug = Str::slug($category->name);
                $base = $slug;
                $i = 1;

                while (self::where('slug', $slug)->exists()) {
                    $slug = $base . '-' . $i++;
                }

                $category->slug = $slug;
            }
        });

        static::updating(function (Category $category) {
            if ($category->isDirty('slug')) {
                $oldSlug = $category->getOriginal('slug');
                if ($oldSlug) {
                    Cache::forget("cat.page.{$oldSlug}");
                }
            }
        });

            static::saved(function (Category $category) {
                Cache::forget('cat.tree');
                Cache::forget('cat.full');
                Cache::forget('cat.root');
                Cache::forget("categories_children_{$category->parent_id}");

                if ($category->wasChanged('parent_id')) {
                    Cache::forget("categories_children_{$category->getOriginal('parent_id')}");
                }

                if ($category->slug) {
                    Cache::forget("cat.page.{$category->slug}");
                }

                // 🔥 добавляем
                \App\Services\CategoryFilterCacheService::clearFor($category);
            });

            static::deleted(function (Category $category) {
                Cache::forget('cat.tree');
                Cache::forget('cat.full');
                Cache::forget('cat.root');
                Cache::forget("categories_children_{$category->parent_id}");

                if ($category->slug) {
                    Cache::forget("cat.page.{$category->slug}");
                }

                // 🔥 добавляем
                \App\Services\CategoryFilterCacheService::clearFor($category);
            });

    }
}
