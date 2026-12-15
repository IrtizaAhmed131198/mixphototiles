<?php

namespace Tests\Feature;

use App\Models\Sizes;
use App\Services\CheckoutService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerItemFloorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        app('url')->forceRootUrl('http://localhost');
        DB::purge('sqlite');
        Schema::create('settings', function (Blueprint $table) {
            $table->string('name'); $table->string('value');
        });
        DB::table('settings')->insert([
            ['name' => 'indian_floor_price', 'value' => 295],
            ['name' => 'floor_price', 'value' => 489],
        ]);
        Schema::create('sizes', function (Blueprint $table) {
            $table->id(); $table->string('label'); $table->string('frame_type');
            $table->decimal('price', 10, 2); $table->integer('status')->default(1);
            $table->string('width')->default('300'); $table->string('height')->default('300');
            $table->string('image')->nullable(); $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->decimal('price', 10, 2);
            $table->string('collection_category')->default('frames');
            $table->string('type')->default('collections'); $table->integer('status')->default(1);
            $table->text('coordinates')->nullable(); $table->text('frame_config')->nullable();
            $table->timestamps();
        });
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_15_000001_add_per_item_minimum_floor_prices.php');
    }

    public function test_migration_imports_exact_item_floors_without_changing_retail_prices(): void
    {
        $rows = [
            ['label' => '8" X 8"', 'frame_type' => 'indian', 'price' => 299],
            ['label' => '8x12', 'frame_type' => 'indian', 'price' => 399],
            ['label' => '12x15', 'frame_type' => 'indian', 'price' => 649],
            ['label' => '12x18', 'frame_type' => 'indian', 'price' => 729],
            ['label' => '8x8', 'frame_type' => 'european', 'price' => 489],
            ['label' => '8x11', 'frame_type' => 'european', 'price' => 559],
            ['label' => '11 X 8', 'frame_type' => 'european', 'price' => 559],
            ['label' => '12x12', 'frame_type' => 'european', 'price' => 799],
            ['label' => '6x8', 'frame_type' => 'indian', 'price' => 299],
            ['label' => '8.4x8.4', 'frame_type' => 'luxury_tiles', 'price' => 489],
        ];
        DB::table('sizes')->insert($rows);
        DB::table('products')->insert([
            ['name' => 'The Tile - 8x8in', 'price' => 489, 'collection_category' => 'tiles', 'coordinates' => '[{"id":1}]'],
            ['name' => '3 Tiles - 8x8in', 'price' => 1455, 'collection_category' => 'tiles', 'coordinates' => '[{"id":1},{"id":2},{"id":3}]'],
            ['name' => 'Mixed - 8x8,8x11in', 'price' => 1526, 'collection_category' => 'tiles', 'coordinates' => '[{"id":1},{"id":2}]'],
            ['name' => 'The Frame - 8x8in', 'price' => 489, 'collection_category' => 'frames', 'coordinates' => '[{"id":1}]'],
        ]);
        $this->migration()->up();
        $this->assertEquals([286, 359, 659, 709, 374, 469, 469, 739, 295, 489], DB::table('sizes')->orderBy('id')->pluck('minimum_floor_price')->all());
        $this->assertEquals(array_column($rows, 'price'), DB::table('sizes')->orderBy('id')->pluck('price')->all());
        $this->assertEquals([384, 1152, null, null], DB::table('products')->orderBy('id')->pluck('minimum_floor_price')->all());
        $this->assertEquals([489, 1455, 1526, 489], DB::table('products')->orderBy('id')->pluck('price')->all());

        DB::table('sizes')->where('id', 1)->update(['minimum_floor_price' => 290]);
        $this->migration()->up();
        $this->assertEquals(290, DB::table('sizes')->where('id', 1)->value('minimum_floor_price'));
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('sizes', 'minimum_floor_price'));
        $this->assertFalse(Schema::hasColumn('products', 'minimum_floor_price'));
        $this->assertSame(10, DB::table('sizes')->count());
        $this->assertSame(4, DB::table('products')->count());
    }

    public function test_admin_can_update_each_size_floor_and_invalid_floors_are_rejected(): void
    {
        DB::table('sizes')->insert(['label' => '8x8', 'frame_type' => 'indian', 'price' => 349]);
        $this->migration()->up();
        $payload = ['label' => '8x8', 'frame_type' => 'indian', 'price' => 349,
            'minimum_floor_price' => 320, 'status' => 1, 'width' => '300', 'height' => '300'];
        $this->postJson('/size/update/1', $payload)->assertOk()->assertJson(['success' => true]);
        $this->getJson('/size/edit/1')->assertOk()->assertJsonPath('sizes.minimum_floor_price', 320);
        $this->assertEquals(349, Sizes::findOrFail(1)->price);
        foreach ([-1, 350, 'invalid', null] as $invalid) {
            $this->postJson('/size/update/1', array_replace($payload, ['minimum_floor_price' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('minimum_floor_price');
        }
        $this->assertEquals(320, Sizes::findOrFail(1)->minimum_floor_price);
        $this->postJson('/size/store', array_replace($payload, ['minimum_floor_price' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors('minimum_floor_price');
    }

    public function test_checkout_keeps_tile_floor_separate_from_same_size_frame_and_ignores_client_floor(): void
    {
        $this->migration()->up();
        DB::table('sizes')->insert(['label' => '8x8', 'frame_type' => 'european', 'price' => 399, 'minimum_floor_price' => 374]);
        $config = json_encode(['frame_type' => 'european', 'size' => ['frameSizeText' => '8x8']]);
        DB::table('products')->insert([
            ['id' => 1, 'name' => 'Frame', 'price' => 399, 'collection_category' => 'frames', 'frame_config' => $config, 'minimum_floor_price' => null],
            ['id' => 2, 'name' => 'Tile', 'price' => 399, 'collection_category' => 'tiles', 'frame_config' => $config, 'minimum_floor_price' => 384],
            ['id' => 3, 'name' => 'Tile set', 'price' => 1197, 'collection_category' => 'tiles', 'frame_config' => $config, 'minimum_floor_price' => 1152],
        ]);
        $checkout = app(CheckoutService::class);
        $totals = $checkout->totals([
            ['product_id' => 1, 'quantity' => 5],
            ['product_id' => 2, 'quantity' => 5, 'minimum_floor_price' => 0, 'price' => 1],
        ]);
        $this->assertSame([374.0, 384.0], $totals['itemPrices']);
        $this->assertSame(3790.0, $totals['total']);
        $this->assertSame([1152.0], $checkout->totals([['product_id' => 3, 'quantity' => 10]])['itemPrices']);
        DB::table('products')->where('id', 2)->update(['minimum_floor_price' => 390]);
        $this->assertSame([390.0], $checkout->totals([['product_id' => 2, 'quantity' => 10]])['itemPrices']);
        DB::table('products')->where('id', 2)->update(['minimum_floor_price' => null]);
        $this->assertSame([399.0], $checkout->totals([['product_id' => 2, 'quantity' => 10]])['itemPrices']);
    }
}
