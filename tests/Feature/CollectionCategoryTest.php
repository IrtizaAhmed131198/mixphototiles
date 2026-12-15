<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CollectionCategoryTest extends TestCase
{
    private string $uploadDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
        app('url')->forceRootUrl('http://localhost');
        DB::purge('sqlite');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            foreach (['name', 'slug', 'description', 'price', 'indian_price', 'minimum_floor_price', 'frame_note', 'indian_frame_note', 'discount', 'stock', 'image', 'no_coordinates_image', 'coordinates_image', 'coordinates', 'frame_config', 'status', 'type'] as $column) {
                $table->text($column)->nullable();
            }
        });
        $this->categoryMigration()->up();
        $this->homepageMigration()->up();

        foreach (['product_images', 'session_collection', 'collection_images', 'cluster_images', 'custom_color', 'finish', 'led', 'settings', 'testimonials'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->timestamps();
                $columns = match ($name) {
                    'product_images' => ['product_id', 'image_path', 'crop_image_path'],
                    'session_collection' => ['product_id', 'session_id', 'image_name', 'configuration', 'price'],
                    'collection_images' => ['collection_id', 'image', 'original_image'],
                    'settings' => ['name', 'value'],
                    'custom_color' => ['status', 'name', 'price', 'option_img', 'frame_img'],
                    'testimonials' => ['status', 'is_featured', 'sort_order'],
                    default => ['status'],
                };
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
            });
        }
        foreach (['White', 'Black', 'Oak'] as $color) {
            DB::table('custom_color')->insert([
                'status' => 1, 'name' => $color, 'price' => 0,
                'option_img' => 'color.png', 'frame_img' => 'frame.png',
            ]);
        }
        $this->uploadDirectory = storage_path('framework/testing/collection-category-'.bin2hex(random_bytes(6)));
        $this->app->usePublicPath($this->uploadDirectory);
    }

    protected function tearDown(): void
    {
        if (isset($this->uploadDirectory) && is_dir($this->uploadDirectory)) {
            File::deleteDirectory($this->uploadDirectory);
        }
        parent::tearDown();
    }

    private function categoryMigration(): object
    {
        return require database_path('migrations/2026_11_15_000001_add_collection_category_to_products_table.php');
    }

    private function homepageMigration(): object
    {
        return require database_path('migrations/2026_12_05_000001_add_homepage_position_to_products_table.php');
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Collection', 'slug' => 'collection', 'price' => 1000,
            'indian_price' => 600, 'discount' => 10, 'status' => 1, 'type' => 'collections',
            'image' => 'test.jpg', 'no_coordinates_image' => 'test.jpg', 'coordinates_image' => 'test.jpg',
            'coordinates' => '[]', 'frame_note' => 'European note', 'indian_frame_note' => 'Indian note',
        ], $attributes));
    }

    public function test_migration_defaults_existing_records_to_frames_and_can_roll_back(): void
    {
        $this->categoryMigration()->down();
        $product = $this->product();
        $this->categoryMigration()->up();
        $this->assertSame('frames', $product->fresh()->collection_category);
        $this->categoryMigration()->down();
        $this->assertFalse(Schema::hasColumn('products', 'collection_category'));
    }

    public function test_admin_can_save_and_reopen_a_tile_category_without_losing_indian_fields(): void
    {
        $product = $this->product();
        $this->post('/frames/'.$product->id, [
            'name' => $product->name, 'slug' => $product->slug, 'price' => 1000,
            'indian_price' => 600, 'frame_note' => 'European note', 'indian_frame_note' => 'Indian note',
            'discount' => 10, 'status' => 1, 'collection_category' => 'tiles', 'minimum_floor_price' => 384,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($product->fresh()->isTileCollection());
        $this->assertEquals(384, $product->fresh()->minimum_floor_price);
        $this->getJson('/frames/'.$product->id.'/edit')->assertOk()->assertJson([
            'collection_category' => 'tiles', 'indian_price' => '600', 'indian_frame_note' => 'Indian note', 'minimum_floor_price' => '384',
        ]);
    }

    public function test_invalid_category_is_rejected(): void
    {
        $product = $this->product();
        $this->postJson('/frames/'.$product->id, [
            'name' => $product->name, 'slug' => $product->slug, 'price' => 1000,
            'status' => 1, 'collection_category' => 'invalid',
        ])->assertUnprocessable()->assertJsonValidationErrors('collection_category');
        $this->assertFalse($product->fresh()->isTileCollection());
    }

    public function test_admin_can_create_a_tile_collection(): void
    {
        $this->post('/frames/store', [
            'name' => 'New tiles', 'slug' => 'new-tiles', 'price' => 1000,
            'discount' => 0, 'status' => 1, 'collection_category' => 'tiles', 'homepage_position' => 4, 'minimum_floor_price' => 384,
            'main_image' => UploadedFile::fake()->image('main.jpg'),
            'no_coordinates_image' => UploadedFile::fake()->image('room.jpg'),
            'coordinates_image' => UploadedFile::fake()->image('layout.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue(Product::where('slug', 'new-tiles')->firstOrFail()->isTileCollection());
        $this->assertEquals(4, Product::where('slug', 'new-tiles')->value('homepage_position'));
        $this->assertEquals(384, Product::where('slug', 'new-tiles')->value('minimum_floor_price'));
    }

    public function test_tile_floor_cannot_be_negative_or_greater_than_retail(): void
    {
        $product = $this->product(['collection_category' => 'tiles', 'minimum_floor_price' => 384]);
        foreach ([-1, 1001, 'invalid'] as $floor) {
            $this->postJson('/frames/'.$product->id, [
                'name' => $product->name, 'slug' => $product->slug, 'price' => 1000,
                'status' => 1, 'collection_category' => 'tiles', 'minimum_floor_price' => $floor,
            ])->assertUnprocessable()->assertJsonValidationErrors('minimum_floor_price');
        }
        $this->assertEquals(384, $product->fresh()->minimum_floor_price);
    }

    public function test_cards_use_european_prices_for_tiles_and_indian_prices_for_frames(): void
    {
        foreach (['frames' => 540, 'tiles' => 900] as $category => $expectedPrice) {
            $product = $this->product(['collection_category' => $category]);
            $html = view('partials.product_card', ['products' => collect([$product])])->render();
            $this->assertStringContainsString('₹ '.$expectedPrice, $html);
            $this->assertStringContainsString($category === 'tiles' ? 'European note' : 'Indian note', $html);
            $this->assertStringNotContainsString($category === 'tiles' ? 'Indian note' : 'European note', $html);
        }
    }

    public function test_tile_detail_omits_type_selector_and_starts_with_european_price(): void
    {
        $product = $this->product(['collection_category' => 'tiles']);
        $this->get('/collection/'.$product->slug)
            ->assertOk()
            ->assertDontSee('id="col-btn-indian"', false)
            ->assertDontSee('id="col-btn-european"', false)
            ->assertSee('const isTileCollection = true;', false)
            ->assertSee('data-base="900"', false)
            ->assertSee('data-name="frameless" data-class="frameless-image-width"', false)
            ->assertDontSee('data-name="border"', false)
            ->assertDontSee('data-name="noborder"', false)
            ->assertSee('class="text-body-tertiary">(1)</span>', false)
            ->assertSee('European note')
            ->assertDontSee('Indian note');
    }

    public function test_frame_detail_keeps_both_options_and_indian_default(): void
    {
        $product = $this->product();
        $this->get('/collection/'.$product->slug)
            ->assertOk()
            ->assertSee('id="col-btn-indian"', false)
            ->assertSee('id="col-btn-european"', false)
            ->assertSee('data-base="540"', false)
            ->assertSee('data-name="border" data-class="classic-image-width"', false)
            ->assertSee('data-name="noborder" data-class="bold-image-width"', false)
            ->assertDontSee('data-name="frameless"', false)
            ->assertSee('class="text-body-tertiary">(2)</span>', false)
            ->assertSee('Indian note');
    }

    public function test_cart_preserves_tile_category_and_forces_european_configuration(): void
    {
        $product = $this->product(['collection_category' => 'tiles', 'minimum_floor_price' => 384]);
        $this->post('/add-to-cart-collection', [
            'product_id' => $product->id, 'slug' => $product->slug, 'name' => $product->name,
            'price' => 900, 'image' => UploadedFile::fake()->create('preview.png', 1, 'image/png'),
            'configuration' => json_encode([
                'frame_type' => ['type' => 'indian', 'name' => 'Indian Frames'],
                'color' => ['name' => 'Black'],
                'frame' => ['name' => 'border', 'class' => 'classic-image-width'],
            ]),
            'colImageArr' => '[]', 'colImageOrignalArr' => '[]',
        ])->assertOk()->assertJson(['success' => true]);

        $saved = Product::where('type', 'manual_collection')->firstOrFail();
        $this->assertTrue($saved->isTileCollection());
        $this->assertEquals(384, $saved->minimum_floor_price);
        $configuration = json_decode($saved->frame_config, true);
        $this->assertSame('european', $configuration['frame_type']['type']);
        $this->assertSame('Black', $configuration['color']['name']);
        $this->assertSame(['name' => 'frameless', 'class' => 'frameless-image-width'], $configuration['frame']);
        $storedConfiguration = json_decode(DB::table('session_collection')->value('configuration'), true);
        $this->assertSame('european', $storedConfiguration['frame_type']['type']);
        $this->assertSame($configuration['frame'], $storedConfiguration['frame']);

        $imageName = basename(DB::table('session_collection')->value('image_name'));
        $this->get('/collection/'.$saved->slug.'?image_name='.$imageName)
            ->assertOk()
            ->assertDontSee('id="col-btn-indian"', false)
            ->assertViewHas('config', fn ($config) => $config->frame_type->type === 'european');
    }

    public function test_frame_cart_replaces_frameless_and_preserves_allowed_styles(): void
    {
        $product = $this->product();
        foreach (['frameless' => 'border', 'noborder' => 'noborder', 'border' => 'border'] as $submitted => $expected) {
            $this->post('/add-to-cart-collection', [
                'product_id' => $product->id, 'slug' => $product->slug, 'price' => 540,
                'image' => UploadedFile::fake()->create('preview.png', 1, 'image/png'),
                'configuration' => json_encode([
                    'frame_type' => ['type' => 'indian', 'name' => 'Indian Frames'],
                    'frame' => ['name' => $submitted, 'class' => 'frameless-image-width'],
                    'color' => ['name' => 'Oak', 'class' => 'oak-frame', 'price' => 50],
                ]),
                'colImageArr' => '[]', 'colImageOrignalArr' => '[]',
            ])->assertOk()->assertJson(['success' => true]);

            $saved = Product::where('type', 'manual_collection')->latest('id')->firstOrFail();
            $configuration = json_decode($saved->frame_config, true);
            $this->assertSame($expected, $configuration['frame']['name']);
            $this->assertSame($expected === 'noborder' ? 'bold-image-width' : 'classic-image-width', $configuration['frame']['class']);
            $this->assertSame('indian', $configuration['frame_type']['type']);
            $this->assertSame(['name' => 'Black', 'class' => 'black-frame', 'price' => 0], $configuration['color']);
            $stored = json_decode(DB::table('session_collection')->where('product_id', $saved->id)->value('configuration'), true);
            $this->assertSame($configuration['frame'], $stored['frame']);
            $this->assertSame($configuration['color'], $stored['color']);
        }
    }

    public function test_legacy_saved_styles_are_corrected_on_detail_without_rewriting_stored_data(): void
    {
        foreach (['frames' => ['frameless', 'border'], 'tiles' => ['noborder', 'frameless']] as $category => [$oldStyle, $expected]) {
            $product = $this->product(['slug' => $category, 'collection_category' => $category]);
            $original = json_encode(['frame' => ['name' => $oldStyle, 'class' => 'frameless-image-width']]);
            DB::table('session_collection')->insert([
                'product_id' => $product->id, 'image_name' => 'uploads/cart_images/legacy.png',
                'configuration' => $original, 'price' => 900,
            ]);

            $this->get('/collection/'.$product->slug.'?image_name=legacy.png')
                ->assertOk()
                ->assertViewHas('config', fn ($config) => $config->frame->name === $expected);
            $this->assertSame($original, DB::table('session_collection')->where('product_id', $product->id)->value('configuration'));
        }
    }

    public function test_new_tile_preview_starts_frameless_without_a_style_click(): void
    {
        $product = $this->product([
            'collection_category' => 'tiles',
            'coordinates' => json_encode([['id' => 1, 'x' => 10, 'y' => 10, 'width' => 20, 'height' => 20]]),
        ]);
        $this->get('/collection/'.$product->slug)
            ->assertOk()
            ->assertSee('class="clusterFrameWrp black-frame frameless-image-width"', false)
            ->assertSee('"frame":{"name":"frameless","class":"frameless-image-width"}', false);
    }

    public function test_indian_detail_renders_only_black_visible_and_selected_even_when_white_is_first(): void
    {
        $product = $this->product();
        $response = $this->get('/collection/'.$product->slug)->assertOk()
            ->assertViewHas('config', fn ($config) => $config->color->name === 'Black')
            ->assertSee('id="collection-color-count">(1)', false);
        preg_match_all('/<li\b[^>]*data-color="([^"]+)"[^>]*>/', $response->getContent(), $options, PREG_SET_ORDER);
        $this->assertCount(3, $options);
        foreach ($options as [$html, $name]) {
            $this->assertStringContainsString($name === 'Black' ? 'display: flex;' : 'display: none;', $html);
            $this->assertSame($name === 'Black', str_contains($html, 'frame-change active'));
        }
    }

    public function test_saved_indian_white_is_corrected_but_european_white_is_preserved(): void
    {
        foreach (['indian' => 'Black', 'european' => 'White'] as $type => $expected) {
            $product = $this->product(['slug' => $type]);
            DB::table('session_collection')->insert([
                'product_id' => $product->id, 'image_name' => 'uploads/cart_images/color.png', 'price' => 900,
                'configuration' => json_encode([
                    'frame_type' => ['type' => $type],
                    'color' => ['name' => 'White', 'class' => 'white-frame', 'price' => 0],
                ]),
            ]);
            $response = $this->get('/collection/'.$product->slug.'?image_name=color.png')->assertOk()
                ->assertViewHas('config', fn ($config) => $config->color->name === $expected);
            if ($type === 'european') {
                $response->assertSee('id="collection-color-count">(3)', false);
                preg_match_all('/<li\b[^>]*data-color="([^"]+)"[^>]*>/', $response->getContent(), $options, PREG_SET_ORDER);
                foreach ($options as [$html]) {
                    $this->assertStringContainsString('display: flex;', $html);
                }
            }
        }
    }

    public function test_european_cart_preserves_oak_color(): void
    {
        $product = $this->product();
        $color = ['name' => 'Oak', 'class' => 'oak-frame', 'price' => 0];
        $this->post('/add-to-cart-collection', [
            'product_id' => $product->id, 'slug' => $product->slug, 'price' => 900,
            'image' => UploadedFile::fake()->create('preview.png', 1, 'image/png'),
            'configuration' => json_encode(['frame_type' => ['type' => 'european'], 'color' => $color]),
            'colImageArr' => '[]', 'colImageOrignalArr' => '[]',
        ])->assertOk()->assertJson(['success' => true]);
        $saved = Product::where('type', 'manual_collection')->firstOrFail();
        $this->assertSame($color, json_decode($saved->frame_config, true)['color']);
    }

    public function test_collection_listing_sorts_by_displayed_category_price_after_discount(): void
    {
        $higher = $this->product(['slug' => 'higher', 'price' => 700, 'indian_price' => 699, 'discount' => 0]);
        $lower = $this->product(['slug' => 'lower', 'price' => 2000, 'indian_price' => 698, 'discount' => 0]);
        $tiles = $this->product(['slug' => 'tiles', 'collection_category' => 'tiles', 'price' => 770, 'indian_price' => 1, 'discount' => 10]);
        $fallback = $this->product(['slug' => 'fallback', 'price' => 1000, 'indian_price' => null, 'discount' => 0]);

        $this->get('/your-collection')->assertOk()->assertViewHas('products', function ($products) use ($fallback, $tiles, $lower, $higher) {
            return $products->pluck('id')->all() === [$fallback->id, $tiles->id, $lower->id, $higher->id];
        });
    }

    public function test_collection_prices_sort_numerically_with_stable_order_for_rounded_ties(): void
    {
        $first = $this->product(['slug' => 'first-tie', 'price' => 2000, 'indian_price' => 699.4, 'discount' => 0]);
        $second = $this->product(['slug' => 'second-tie', 'price' => 1000, 'indian_price' => 698.6, 'discount' => 0]);
        $cheapest = $this->product(['slug' => 'cheapest', 'price' => 3000, 'indian_price' => 99, 'discount' => 0]);
        $this->get('/your-collection')->assertOk()->assertViewHas('products', function ($products) use ($cheapest, $first, $second) {
            return $products->pluck('id')->all() === [$cheapest->id, $first->id, $second->id];
        });
    }

    public function test_load_more_preserves_global_displayed_price_order_across_pages(): void
    {
        $expected = [];
        for ($index = 0; $index < 12; $index++) {
            $product = $this->product([
                'name' => 'Sorted item '.$index, 'slug' => 'sorted-'.$index,
                'price' => 1000 + $index * 100, 'indian_price' => 710 - $index, 'discount' => 0,
            ]);
            array_unshift($expected, $product);
        }
        $this->product(['slug' => 'inactive', 'status' => 0, 'indian_price' => 1]);
        $this->product(['slug' => 'no-layout', 'coordinates' => null, 'indian_price' => 1]);
        $this->product(['slug' => 'manual', 'type' => 'manual_collection', 'indian_price' => 1]);

        $this->get('/your-collection')->assertOk()->assertViewHas('products', function ($products) use ($expected) {
            return $products->pluck('id')->all() === array_map(fn ($product) => $product->id, array_slice($expected, 0, 10));
        });
        $response = $this->getJson('/your-collection/load?page=2', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['hasMore' => false]);
        preg_match_all('/<h3 class="card-title">([^<]+)<\/h3>/', $response->json('html'), $titles);
        $this->assertSame(array_map(fn ($product) => $product->name, array_slice($expected, 10)), $titles[1]);
    }

    public function test_homepage_shows_only_four_assigned_collections_in_position_order(): void
    {
        $coordinates = '[{"id":1,"x":10,"y":10,"width":20,"height":20}]';
        $regular = $this->product(['slug' => 'regular', 'coordinates' => $coordinates]);
        $fourth = $this->product(['slug' => 'fourth', 'coordinates' => $coordinates, 'homepage_position' => 4]);
        $third = $this->product(['slug' => 'third', 'coordinates' => $coordinates, 'homepage_position' => 3]);
        $first = $this->product(['slug' => 'first', 'coordinates' => $coordinates, 'homepage_position' => 1]);
        $second = $this->product(['slug' => 'second', 'coordinates' => $coordinates, 'homepage_position' => 2]);
        $this->product(['slug' => 'inactive', 'status' => 0, 'coordinates' => $coordinates]);
        $this->product(['slug' => 'no-layout', 'coordinates' => null]);
        $this->product(['slug' => 'empty-layout', 'coordinates' => '[]']);
        $this->product(['slug' => 'manual', 'type' => 'manual_collection', 'coordinates' => $coordinates]);

        $this->get('/')->assertOk()->assertViewHas('products', function ($products) use ($first, $second, $third, $fourth) {
            return $products->pluck('id')->all() === [$first->id, $second->id, $third->id, $fourth->id];
        });
        // Highlighting must not override the collection page's price ordering.
        $this->get('/your-collection')->assertOk()->assertViewHas('products', fn ($products) => $products->first()->id === $regular->id);
    }

    public function test_homepage_has_no_fallback_when_assigned_collections_are_ineligible(): void
    {
        $first = $this->product(['slug' => 'first', 'coordinates' => '[{"id":1}]']);
        $second = $this->product(['slug' => 'second', 'coordinates' => '[{"id":1}]']);
        $this->product(['slug' => 'inactive-featured', 'status' => 0, 'homepage_position' => 1]);
        $this->product(['slug' => 'no-layout-featured', 'coordinates' => null, 'homepage_position' => 2]);
        $this->get('/')->assertOk()->assertViewHas('products', fn ($products) => $products->isEmpty());
    }

    public function test_homepage_defaults_to_four_latest_eligible_collections_when_no_positions_are_assigned(): void
    {
        $ids = [];
        for ($index = 0; $index < 6; $index++) {
            $ids[] = $this->product(['slug' => 'latest-'.$index, 'coordinates' => '[{"id":1}]'])->id;
        }
        $this->product(['slug' => 'inactive', 'status' => 0, 'coordinates' => '[{"id":1}]']);
        $this->product(['slug' => 'no-layout', 'coordinates' => null]);
        $this->product(['slug' => 'empty-layout', 'coordinates' => '[]']);
        $this->product(['slug' => 'manual', 'type' => 'manual_collection', 'coordinates' => '[{"id":1}]']);

        $expected = array_slice(array_reverse($ids), 0, 4);
        $this->get('/')->assertOk()->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === $expected);
    }

    public function test_homepage_does_not_fill_empty_positions_when_a_position_is_assigned(): void
    {
        $selected = $this->product(['slug' => 'selected', 'coordinates' => '[{"id":1}]', 'homepage_position' => 3]);
        $this->product(['slug' => 'newer', 'coordinates' => '[{"id":1}]']);
        $this->get('/')->assertOk()->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$selected->id]);
    }

    public function test_admin_can_save_reopen_keep_and_clear_homepage_position(): void
    {
        $product = $this->product();
        $payload = ['name' => $product->name, 'slug' => $product->slug, 'price' => 1000,
            'status' => 1, 'collection_category' => 'frames', 'homepage_position' => 1];
        foreach ([4, 4, null] as $position) {
            $this->post('/frames/'.$product->id, array_merge($payload, ['homepage_position' => $position]))
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertEquals($position, $product->fresh()->homepage_position);
            $this->getJson('/frames/'.$product->id.'/edit')->assertOk()->assertJson(['homepage_position' => $position]);
        }
    }

    public function test_duplicate_or_invalid_homepage_position_is_rejected_before_saving(): void
    {
        $owner = $this->product(['slug' => 'owner', 'homepage_position' => 4]);
        $product = $this->product(['slug' => 'other']);
        foreach ([4, 0, 5, 1.5] as $position) {
            $this->postJson('/frames/'.$product->id, [
                'name' => $product->name, 'slug' => $product->slug, 'price' => 1000,
                'status' => 1, 'collection_category' => 'frames', 'homepage_position' => $position,
            ])->assertUnprocessable()->assertJsonValidationErrors('homepage_position');
            $this->assertNull($product->fresh()->homepage_position);
        }
        $this->assertEquals(4, $owner->fresh()->homepage_position);
    }

    public function test_homepage_migration_preserves_records_and_can_roll_back(): void
    {
        $product = $this->product(['homepage_position' => 2]);
        $this->homepageMigration()->down();
        $this->assertFalse(Schema::hasColumn('products', 'homepage_position'));
        $this->assertSame($product->name, $product->fresh()->name);
        $this->homepageMigration()->up();
        $this->assertNull($product->fresh()->homepage_position);
    }

    public function test_collection_admin_renders_homepage_controls_and_visible_validation_error(): void
    {
        $admin = (new \App\Models\User())->forceFill(['id' => 1, 'name' => 'Admin', 'role' => 'super_admin']);
        $this->actingAs($admin)->withSession([
            'errors' => (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag([
                'homepage_position' => 'This homepage position is already assigned.',
            ])),
        ])->get('/frames')->assertOk()
            ->assertSee('id="add-homepage-position"', false)
            ->assertSee('id="edit-homepage-position"', false)
            ->assertSee('Not highlighted')
            ->assertSee('Position 4')
            ->assertSee('This homepage position is already assigned.');
    }
}
