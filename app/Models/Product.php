<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Product extends Model
{
    protected $table = "products";

    protected $fillable = ['name', 'slug', 'description', 'price', 'indian_price', 'minimum_floor_price', 'frame_note', 'indian_frame_note', 'discount', 'stock', 'image', 'no_coordinates_image', 'coordinates_image', 'coordinates', 'frame_config', 'status', 'type', 'collection_category', 'homepage_position'];

    public function isTileCollection(): bool
    {
        return $this->collection_category === 'tiles';
    }

    public function scopeOrderByCollectionPrice(Builder $query): Builder
    {
        // Match the category, fallback, discount and rounding used on collection cards.
        $basePrice = "CASE WHEN products.collection_category = 'tiles' THEN products.price
            ELSE COALESCE(products.indian_price, ROUND(products.price * 0.60)) END";

        return $query->orderByRaw("ROUND(($basePrice) - (($basePrice) * COALESCE(products.discount, 0) / 100.0)) ASC")
            ->orderBy('products.id', 'asc');
    }

    public function normalizeCollectionConfiguration(array $configuration): array
    {
        if ($this->isTileCollection()) {
            $configuration['frame_type'] = [
                'type' => 'european',
                'name' => 'European Style Frames',
            ];
        }

        $frameType = $configuration['frame_type']['type'] ?? ($configuration['frame_type'] ?? 'indian');
        $frameType = $frameType === 'european' ? 'european' : 'indian';
        $configuration['frame_type'] = [
            'type' => $frameType,
            'name' => $frameType === 'indian' ? 'Indian Standard Frames' : 'European Style Frames',
        ];
        if ($frameType === 'indian') {
            $black = indianFrameColor();
            $configuration['color'] = [
                'name' => $black['color_name'],
                'class' => 'black-frame',
                'price' => $black['color_price'],
            ];
        }

        $frameName = $this->isTileCollection()
            ? 'frameless'
            : (($configuration['frame']['name'] ?? '') === 'noborder' ? 'noborder' : 'border');
        $configuration['frame'] = [
            'name' => $frameName,
            'class' => match ($frameName) {
                'frameless' => 'frameless-image-width',
                'noborder' => 'bold-image-width',
                default => 'classic-image-width',
            },
        ];

        return $configuration;
    }

    public function additionalImages()
    {
        return $this->hasMany(ProductImage::class);
    }
}
