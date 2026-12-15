<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

class QuantityLadderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('custom_color', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('frame_img'); $table->decimal('price', 10, 2); $table->integer('status');
        });
        DB::table('custom_color')->insert(['name' => 'Black', 'frame_img' => 'uploads/black.png', 'price' => 0, 'status' => 1]);
        Schema::create('settings', function (Blueprint $table) { $table->string('name'); $table->string('value'); });
        Schema::create('sizes', function (Blueprint $table) {
            $table->id(); $table->string('label'); $table->string('frame_type'); $table->decimal('price', 10, 2); $table->integer('status');
            $table->decimal('minimum_floor_price', 10, 2)->nullable();
            $table->string('width')->default('300'); $table->string('height')->default('360');
        });
        DB::table('settings')->insert([['name' => 'indian_floor_price', 'value' => '295'], ['name' => 'floor_price', 'value' => '489']]);
        DB::table('sizes')->insert([
            ['label' => '6" X 8"', 'frame_type' => 'indian', 'price' => 299, 'minimum_floor_price' => 295, 'status' => 1],
            ['label' => '12x15', 'frame_type' => 'indian', 'price' => 649, 'minimum_floor_price' => 640, 'status' => 1],
            ['label' => '8x11', 'frame_type' => 'european', 'price' => 559, 'minimum_floor_price' => 530, 'status' => 1],
        ]);
    }
    public function test_excel_examples_and_shipping_boundaries(): void
    {
        foreach ([1 => 379.0, 2 => 670.0, 3 => 885.0, 6 => 1770.0, 10 => 2950.0] as $quantity => $expected) {
            $result = frameQuantityPricing([['config' => ['frame_type' => ['type' => 'indian'], 'size' => ['frameSizeText' => '6 x 8']], 'quantity' => $quantity]]);
            $this->assertSame($expected, $result['total']);
        }
        $european = frameQuantityPricing([['config' => ['frame_type' => ['type' => 'european'], 'size' => ['frameSizeText' => '8 x 11']], 'quantity' => 4]]);
        $this->assertSame(2168.92, $european['total']);
        $this->assertSame(542.23, $european['item_prices'][0]);
    }

    public function test_mixed_sizes_keep_their_individual_floors(): void
    {
        $result = frameQuantityPricing([
            ['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '6x8']]],
            ['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '12x15']]],
        ]);
        $this->assertSame([295.0, 640.0], $result['item_prices']);
        $this->assertSame(1015.0, $result['total']);
    }

    public function test_new_size_and_updated_admin_price_are_used_without_code_changes(): void
    {
        DB::table('sizes')->insert(['label' => '9x13', 'frame_type' => 'indian', 'price' => 500, 'minimum_floor_price' => 475, 'status' => 1]);
        $entries = [['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '9x13', 'frame_price' => 1]], 'quantity' => 2]];
        $this->assertSame(1060.0, frameQuantityPricing($entries)['total']);
        DB::table('sizes')->where('label', '9x13')->update(['price' => 600]);
        $this->assertSame(1256.0, frameQuantityPricing($entries)['total']);
        DB::table('settings')->where('name', 'indian_floor_price')->update(['value' => 595]);
        $this->assertSame(1256.0, frameQuantityPricing($entries)['total']);
        DB::table('sizes')->where('label', '9x13')->update(['minimum_floor_price' => 595]);
        $this->assertSame(1270.0, frameQuantityPricing($entries)['total']);
    }

    public function test_excel_item_floors_apply_independently_at_maximum_discount(): void
    {
        DB::table('sizes')->insert([
            ['label' => '8x8', 'frame_type' => 'indian', 'price' => 294, 'minimum_floor_price' => 286, 'status' => 1],
            ['label' => '8x12', 'frame_type' => 'indian', 'price' => 379, 'minimum_floor_price' => 359, 'status' => 1],
            ['label' => '8x8', 'frame_type' => 'european', 'price' => 399, 'minimum_floor_price' => 374, 'status' => 1],
        ]);
        $result = frameQuantityPricing([
            ['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '8x8']], 'quantity' => 3],
            ['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '8x12']], 'quantity' => 3],
            ['config' => ['frame_type' => 'european', 'size' => ['frameSizeText' => '8x8']], 'quantity' => 4],
        ]);
        $this->assertSame([286.0, 359.0, 374.0], $result['item_prices']);
        $this->assertSame(3431.0, $result['total']);
    }

    public function test_floor_never_raises_retail_and_addons_are_preserved(): void
    {
        DB::table('sizes')->where('label', '12x15')->update(['minimum_floor_price' => 659]);
        $config = ['frame_type' => 'indian', 'size' => ['frameSizeText' => '12x15'],
            'finish' => ['finish_price' => 20], 'led' => ['price' => 50]];
        $this->assertSame(719.0, frameQuantityPricing([['config' => $config, 'quantity' => 10]])['item_prices'][0]);
        $this->assertSame(719.0, frameQuantityPricing([['config' => $config]])['item_prices'][0]);
    }

    public function test_unconfigured_floor_blocks_quantity_discounts_and_zero_floor_is_valid(): void
    {
        DB::table('sizes')->where('label', '12x15')->update(['minimum_floor_price' => null]);
        $entries = [['config' => ['frame_type' => 'indian', 'size' => ['frameSizeText' => '12x15']], 'quantity' => 10]];
        $this->assertSame(649.0, frameQuantityPricing($entries)['item_prices'][0]);
        DB::table('sizes')->where('label', '12x15')->update(['minimum_floor_price' => 0]);
        $this->assertSame(584.1, frameQuantityPricing($entries)['item_prices'][0]);
    }

    public function test_collection_switch_recovers_mismatched_and_legacy_sizes(): void
    {
        $config = normalizeDesignerConfiguration(['frame_type' => ['type' => 'european'], 'size' => ['frameSizeText' => '6x8']]);
        $this->assertSame('8x11', $config['size']['frameSizeText']);
        $this->assertSame(559.0, frameQuantityPricing([['config' => $config]])['subtotal']);
        $config['frame_type'] = ['type' => 'indian'];
        $config = normalizeDesignerConfiguration($config);
        $this->assertSame('6" X 8"', $config['size']['frameSizeText']);
        $this->assertSame(299.0, frameQuantityPricing([['config' => $config]])['subtotal']);
        $legacy = normalizeDesignerConfiguration(['size' => ['frameSizeText' => '6x8']]);
        $this->assertSame('indian', $legacy['frame_type']['type']);
    }

    public function test_indian_color_is_black_while_european_color_is_preserved(): void
    {
        $config = ['frame_type' => 'indian', 'size' => ['frameSizeText' => '6x8'],
            'color' => ['color_name' => 'White', 'img_src' => 'uploads/white.png']];
        $normalized = normalizeDesignerConfiguration($config);
        $this->assertSame('Black', $normalized['color']['color_name']);
        $this->assertSame('uploads/black.png', $normalized['color']['img_src']);
        $config['frame_type'] = 'european';
        $config['size']['frameSizeText'] = '8x11';
        $this->assertSame($config['color'], normalizeDesignerConfiguration($config)['color']);
    }

    public function test_indian_cannot_fall_back_to_another_color_when_black_is_inactive(): void
    {
        DB::table('custom_color')->update(['status' => 0]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        normalizeDesignerConfiguration(['frame_type' => 'indian', 'size' => ['frameSizeText' => '6x8']]);
    }
}
