<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sizes', 'products'] as $tableName) {
            if (!Schema::hasColumn($tableName, 'minimum_floor_price')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->decimal('minimum_floor_price', 10, 2)->nullable();
                });
            }
        }

        // Column D in the workbooks in public/formula. Do not replace retail prices.
        $excelFloors = [
            'indian' => ['8x8' => 286, '8x12' => 359, '12x15' => 659, '12x18' => 709],
            'european' => ['8x8' => 374, '8x11' => 469, '12x12' => 739],
        ];
        $legacyFloors = [
            'indian' => (float) (DB::table('settings')->where('name', 'indian_floor_price')->value('value') ?? 295),
            'european' => (float) (DB::table('settings')->where('name', 'floor_price')->value('value') ?? 489),
        ];

        DB::transaction(function () use ($excelFloors, $legacyFloors) {
            foreach (DB::table('sizes')->whereNull('minimum_floor_price')->get() as $size) {
                preg_match_all('/\d+(?:\.\d+)?/', (string) $size->label, $matches);
                $dimensions = array_map('floatval', $matches[0]);
                sort($dimensions, SORT_NUMERIC);
                $key = implode('x', $dimensions);
                $type = $size->frame_type ?: 'european';
                // Sizes absent from Excel retain their previous discount limit for review.
                $floor = $excelFloors[$type][$key]
                    ?? min((float) $size->price, max(0, $legacyFloors[$type === 'indian' ? 'indian' : 'european']));
                DB::table('sizes')->where('id', $size->id)->update(['minimum_floor_price' => $floor]);
            }

            foreach (DB::table('products')->where('collection_category', 'tiles')->whereNull('minimum_floor_price')->get() as $product) {
                preg_match_all('/(\d+(?:\.\d+)?)\s*["\x{2033}]?\s*[xX\x{00D7}]\s*(\d+(?:\.\d+)?)/u', (string) $product->name, $matches, PREG_SET_ORDER);
                $uniform8x8 = count($matches) > 0;
                foreach ($matches as $match) {
                    $uniform8x8 = $uniform8x8 && (float) $match[1] === 8.0 && (float) $match[2] === 8.0;
                }
                $coordinates = json_decode((string) $product->coordinates, true);
                if ($uniform8x8 && is_array($coordinates) && count($coordinates) > 0) {
                    // A tile collection's retail price is for the entire set.
                    DB::table('products')->where('id', $product->id)->update([
                        'minimum_floor_price' => 384 * count($coordinates),
                    ]);
                }
                // Mixed/unknown sets remain unset: no quantity discount until configured.
            }
        });
    }

    public function down(): void
    {
        foreach (['sizes', 'products'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('minimum_floor_price');
            });
        }
    }
};
