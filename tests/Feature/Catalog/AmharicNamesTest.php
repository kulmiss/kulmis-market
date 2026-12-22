<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Names in Amharic (Ge'ez letters) or repeated names never break categories, tags or products. */
class AmharicNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_with_amharic_or_repeated_names(): void
    {
        $this->actingAsAdmin();
        foreach (['ሸክላ', 'ቡና', 'Baskets', 'Baskets'] as $name) {
            $this->postJson('/api/v1/admin/categories', ['name' => $name])->assertCreated();
        }
        $slugs = Category::query()->pluck('slug');
        $this->assertCount(4, $slugs->unique(), 'every category has its own address');
        $this->assertFalse($slugs->contains(''), 'no empty address');
        $this->get('/shop?category='.Category::query()->where('name', 'ሸክላ')->value('slug'))->assertOk();
    }

    public function test_amharic_tags_stay_apart(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/v1/admin/products', ['name' => 'ጋቢ', 'price' => 350_000, 'cost_materials' => 80_000, 'cost_labour' => 50_000, 'cost_packaging' => 10_000, 'weight_grams' => 900, 'stock_mode' => 'stock', 'stock' => 3, 'status' => 'active',
            'tags' => ['ሸክላ', 'ቡና', 'gift']])->assertCreated()->json('data.id');
        $this->assertEqualsCanonicalizing(['ሸክላ', 'ቡና', 'gift'], Product::query()->findOrFail($id)->tags()->pluck('name')->all());
        $this->assertSame(3, Tag::query()->count());
        $this->assertFalse(Tag::query()->pluck('slug')->contains(''));
        $this->assertNotSame('', trim((string) Product::query()->findOrFail($id)->slug, '-'), 'a product named in Amharic gets a real address');
    }
}
