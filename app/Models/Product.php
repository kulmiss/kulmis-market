<?php

namespace App\Models;

use App\Demo\HidesDemo;
use App\Events\CatalogChanged;
use App\Jobs\NotifyBackInStock;
use App\Support\Features;
use App\Support\Settings;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property ?int $category_id
 * @property int $price
 * @property int $cost_materials
 * @property int $cost_labour
 * @property int $cost_packaging
 * @property int $weight_grams
 * @property string $stock_mode
 * @property string $kind
 * @property bool $member_discount
 * @property ?Carbon $booking_at
 * @property ?int $preorder_deposit_bps
 * @property ?int $low_stock_alert
 * @property ?Carbon $preorder_ships_on
 * @property ?int $stock
 * @property ?int $making_days
 * @property bool $is_featured
 * @property bool $is_members_only
 * @property string|null $rating_avg
 * @property int $rating_count
 * @property ?Carbon $release_at
 * @property string $status
 */
class Product extends Model
{
    protected static function booted(): void
    {
        // A file never runs out and is never shipped, however the product was made (form, CSV import, bulk edit).
        static::saving(function (Product $p) {
            if ($p->kind === self::DIGITAL) {
                $p->stock_mode = self::MADE_TO_ORDER;
                $p->weight_grams = 0;
            }
        });
        // Sold out → back in stock: tell the people who asked (products without options).
        static::updated(function (Product $p) {
            if ($p->wasChanged('stock') && (int) $p->getOriginal('stock') < 1 && (int) $p->stock > 0) {
                NotifyBackInStock::dispatch($p->id, null)->afterCommit();
            }
        });
    }

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HidesDemo;

    public const STOCK = 'stock';

    /** Most stock one product or option can have (the database column holds a bit more than 4 billion). */
    public const MAX_STOCK = 1_000_000_000;

    public const MADE_TO_ORDER = 'made_to_order';

    public const PHYSICAL = 'physical';

    public const DIGITAL = 'digital';   // files or a private video link, delivered after payment

    public const ADDON = 'addon';       // a paid extra like a session or workshop: seats, a date, its own team-earning rates

    public const STATUSES = ['draft', 'active', 'archived'];

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => self::PHYSICAL, 'member_discount' => true, 'stock_mode' => self::STOCK, 'status' => 'draft', 'is_featured' => false, 'is_members_only' => false, 'weight_grams' => 0, 'cost_materials' => 0, 'cost_labour' => 0, 'cost_packaging' => 0];

    protected $fillable = [
        'name', 'slug', 'short_description', 'description', 'category_id', 'price',
        'cost_materials', 'cost_labour', 'cost_packaging', 'weight_grams', 'stock_mode', 'stock', 'kind', 'member_discount', 'booking_at', 'preorder_deposit_bps', 'preorder_ships_on', 'low_stock_alert',
        'making_days', 'is_featured', 'is_members_only', 'release_at', 'status', 'seo_title', 'seo_description',
    ];

    /** Cost fields never leave the admin. */
    protected $hidden = ['cost_materials', 'cost_labour', 'cost_packaging'];

    protected $dispatchesEvents = ['saved' => CatalogChanged::class, 'deleted' => CatalogChanged::class];

    protected function casts(): array
    {
        return [
            'price' => 'integer', 'cost_materials' => 'integer', 'cost_labour' => 'integer',
            'cost_packaging' => 'integer', 'weight_grams' => 'integer', 'stock' => 'integer',
            'making_days' => 'integer', 'is_featured' => 'boolean', 'is_members_only' => 'boolean',
            'release_at' => 'datetime', 'member_discount' => 'boolean', 'booking_at' => 'datetime', 'preorder_deposit_bps' => 'integer', 'preorder_ships_on' => 'date', 'low_stock_alert' => 'integer', 'low_stock_alerted_at' => 'datetime',
        ];
    }

    /** @return HasMany<ProductFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function totalCost(): int
    {
        return $this->cost_materials + $this->cost_labour + $this->cost_packaging;
    }

    public function isDigital(): bool
    {
        return $this->kind === self::DIGITAL;
    }

    public function isPreorder(): bool
    {
        return $this->preorder_deposit_bps !== null && Features::enabled('shop.preorders');
    }

    public function isAddon(): bool
    {
        return $this->kind === self::ADDON;
    }

    public function isMadeToOrder(): bool
    {
        return $this->stock_mode === self::MADE_TO_ORDER;
    }

    /** The moment members may see it (48 h before the public by default). */
    public function memberReleaseAt(): ?Carbon
    {
        return $this->release_at?->copy()->subHours(Settings::int('catalog.early_access_hours'));
    }

    public function isReleasedFor(bool $member, ?Carbon $now = null): bool
    {
        $now ??= now();
        if ($this->release_at === null || $this->release_at->lte($now)) {
            return true;
        }

        return $member && Features::memberBenefit('shop.early_access') && $this->memberReleaseAt()?->lte($now);
    }

    /** In early access right now (members see it, guests don't yet). */
    public function inEarlyAccess(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->release_at !== null && $this->release_at->gt($now) && (bool) $this->memberReleaseAt()?->lte($now);
    }

    /** Members-only products are visible to everyone but sold only to members. */
    public function isPurchasableBy(bool $member): bool
    {
        if ($this->status !== 'active' || ! $this->isReleasedFor($member)) {
            return false;
        }
        if ($this->is_members_only && Features::memberBenefit('shop.members_only_product')) {
            return $member;
        }

        return true;
    }

    /**
     * Admin warnings: price below N× cost (default 2.5×). Profitability with
     * discounts and commissions is added by the pricing engine (PR 5).
     *
     * @return list<array{code:string,message:string}>
     */
    public function priceWarnings(): array
    {
        $warnings = [];
        $ratio = Settings::int('catalog.min_price_cost_ratio'); // ×100
        $cost = $this->totalCost();
        $prices = [$this->price];
        foreach ($this->relationLoaded('variants') ? $this->variants : $this->variants()->get() as $v) {
            if ($v->price !== null) {
                $prices[] = $v->price;
            }
        }
        if ($cost > 0 && min($prices) * 100 < $cost * $ratio) {
            $warnings[] = ['code' => 'price_below_cost_ratio', 'message' => sprintf(
                'Price is below %s× cost (cost %s).', rtrim(rtrim(number_format($ratio / 100, 2), '0'), '.'), number_format($cost / 100, 2))];
        }

        return $warnings;
    }

    /** Total units available (null = unlimited / made to order). */
    public function availableStock(): ?int
    {
        if ($this->isMadeToOrder()) {
            return null;
        }
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();
        if ($variants->isNotEmpty()) {
            return (int) $variants->where('is_active', true)->sum('stock');
        }

        return (int) $this->stock;
    }

    /**
     * Products a visitor may browse.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $member): void
    {
        $now = now();
        $query->where('status', 'active')->where(function (Builder $q) use ($member, $now) {
            $q->whereNull('release_at')->orWhere('release_at', '<=', $now);
            if ($member && Features::memberBenefit('shop.early_access')) {
                $q->orWhere('release_at', '<=', $now->copy()->addHours(Settings::int('catalog.early_access_hours')));
            }
        });
        // While membership is off, members-only products are only seen by those who still have a paid month.
        if (! $member && Features::disabled('membership') && Features::memberBenefit('shop.members_only_product')) {
            $query->where('is_members_only', false);
        }
        // Downloads and add-ons disappear from the shop while their switch is off (nothing is deleted).
        $hidden = array_keys(array_filter([self::DIGITAL => 'shop.digital', self::ADDON => 'shop.addons'], fn (string $f) => Features::disabled($f)));
        if ($hidden !== []) {
            $query->whereNotIn('kind', $hidden);
        }
    }
}
