<?php

use Illuminate\Support\Facades\Log;

function get_setting($name, $default = null)
{
    return \App\Models\Settings::where('name', $name)->value('value') ?? $default;
}

function quantityShippingCharge(int $quantity): float
{
    return $quantity > 0 && $quantity < 3 ? 80.0 : 0.0;
}

function framePricingCatalog(): array
{
    $catalog = [];
    foreach (\App\Models\Sizes::where('status', 1)->get() as $size) {
        preg_match_all('/\d+(?:\.\d+)?/', (string) $size->label, $dimensions);
        $type = $size->frame_type ?: 'european';
        $catalog[$type][implode('x', $dimensions[0])] = [
            (float) $size->price,
            max(0, (float) ($size->minimum_floor_price ?? $size->price)),
        ];
    }
    return $catalog;
}

function quantityDiscountRate(int $quantity): float
{
    return match (true) {
        $quantity <= 1 => 0.0,
        $quantity === 2 => 0.02,
        $quantity <= 5 => 0.03,
        $quantity <= 9 => 0.05,
        default => 0.10,
    };
}

function indianFrameColor(): array
{
    $black = \App\Models\CustomColor::where('status', 1)->whereRaw('LOWER(TRIM(name)) = ?', ['black'])->first();
    if (!$black) {
        throw \Illuminate\Validation\ValidationException::withMessages(['color' => 'Black frame color is unavailable. Please contact support.']);
    }
    return ['img_src' => $black->frame_img, 'color_name' => $black->name,
        'shadowClass' => 'box-shadow-black', 'color_price' => (float) $black->price];
}

function normalizeDesignerConfiguration(array $config): array
{
    $sizes = \App\Models\Sizes::where('status', 1)->where('price', '>', 0)->get();
    $type = $config['frame_type']['type'] ?? ($config['frame_type'] ?? null);
    preg_match_all('/\d+(?:\.\d+)?/', $config['size']['frameSizeText'] ?? '', $matches);
    $label = implode('x', $matches[0]);
    $matching = $sizes->filter(function ($size) use ($label) {
        preg_match_all('/\d+(?:\.\d+)?/', $size->label, $dimensions);
        return implode('x', $dimensions[0]) === $label;
    });
    $type ??= $matching->first()?->frame_type ?? 'indian';
    $size = $matching->firstWhere('frame_type', $type) ?? $sizes->firstWhere('frame_type', $type);
    if (!$size) return $config;
    $config['frame_type'] = ['type' => $type, 'name' => $type === 'indian' ? 'Indian Standard Frames' : 'European Style Frames'];
    $config['size'] = array_merge($config['size'] ?? [], [
        'width' => rtrim((string) $size->width, 'px') . 'px',
        'height' => rtrim((string) $size->height, 'px') . 'px',
        'frameSizeText' => $size->label, 'frame_price' => (float) $size->price,
    ]);
    if ($type === 'indian') $config['color'] = indianFrameColor();
    return $config;
}

function frameQuantityPricing(array $entries): array
{
    $quantity = 0;
    foreach ($entries as $entry) {
        $quantity += (int) ($entry['quantity'] ?? 1);
    }
    $discount = quantityDiscountRate($quantity);
    $prices = [];
    $regular = 0.0;
    $bundle = 0.0;
    $catalogEntries = null;
    foreach ($entries as $key => $entry) {
        $config = $entry['config'] ?? [];
        if (is_string($config)) $config = json_decode($config, true) ?: [];
        // Tile products have their own floor for the whole product/set, not a frame-size floor.
        $tileProduct = isset($entry['product']) && $entry['product']->isTileCollection()
            ? $entry['product'] : null;
        $type = $config['frame_type']['type'] ?? ($config['frame_type'] ?? '');
        preg_match_all('/\d+(?:\.\d+)?/', $config['size']['frameSizeText'] ?? '', $dimensions);
        if (!$tileProduct && $type && $dimensions[0]) $catalogEntries ??= framePricingCatalog();
        $catalog = !$tileProduct ? ($catalogEntries[$type][implode('x', $dimensions[0])] ?? null) : null;
        if (!$tileProduct && $type && $dimensions[0] && (!$catalog || $catalog[0] <= 0)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['size' => 'The selected frame size is unavailable. Please choose an active size with a price.']);
        }
        $addons = (float) ($config['finish']['finish_price'] ?? 0) + (float) ($config['led']['price'] ?? 0);
        $retail = $catalog ? $catalog[0] + $addons : (float) ($entry['fallback'] ?? 0);
        $floor = $catalog ? $catalog[1] + $addons : $retail;
        if ($tileProduct) {
            $retail = (float) $tileProduct->price;
            $floor = max(0, (float) ($tileProduct->minimum_floor_price ?? $retail));
        }
        // A floor limits discounts; it must never raise a price above retail.
        $price = round($quantity <= 1 ? $retail : min($retail, max($retail * (1 - $discount), $floor)), 2);
        $prices[$key] = $price;
        $count = (int) ($entry['quantity'] ?? 1);
        $regular += $retail * $count;
        $bundle += $price * $count;
    }
    $shipping = quantityShippingCharge($quantity);
    return [
        'version' => 'per-item-floor-ladder-2026-12-15',
        'quantity' => $quantity, 'discount' => $discount, 'item_prices' => $prices,
        'regular_total' => round($regular, 2), 'subtotal' => round($bundle, 2),
        'saving' => round($regular - $bundle, 2), 'shipping' => $shipping,
        'total' => round($bundle + $shipping, 2),
    ];
}

// function calculateFrameCost($quantity = 1) {

//     $delivery_cost = floatval(get_setting('delivery_cost') ?? 0);
//     $average_cost  = floatval(get_setting('average_cost') ?? 0);
//     $base_margin   = floatval(get_setting('base_margin') ?? 0);

//     // step 1: cost calculations
//     $frame_cost = $quantity * $average_cost;
//     $total_cost = $frame_cost + $delivery_cost;

//     // step 2: profit margin calculation
//     // base_margin assumed to be entered in % (e.g. 20 for 20%)
//     $profit_margin = ($base_margin / pow($quantity, 0.2)) / 100;

//     // step 3: profit per sale
//     $profit_per_sale = floor($total_cost * $profit_margin);

//     // step 4: selling price
//     $selling_price = floor($total_cost + $profit_per_sale);

//     // debug logs (optional)
//     /*
//     echo "=== Frame Cost Calculation Quantity {$quantity} ===\n";
//     echo "Delivery Cost   : {$delivery_cost}\n";
//     echo "Average Cost    : {$average_cost}\n";
//     echo "Base Margin (%) : {$base_margin}\n";
//     echo "Quantity        : {$quantity}\n";
//     echo "-------------------------------\n";
//     echo "Frame Cost      : {$frame_cost}\n";
//     echo "Total Cost      : {$total_cost}\n";
//     echo "Selling Price   : {$selling_price}\n";
//     echo "Profit per Sale : {$profit_per_sale}\n";
//     echo "Profit Margin   : {$profit_margin}\n";
//     echo "===============================\n\n";
//     */

//     return $selling_price;
// }

// function calculateFrameCost($quantity = 1) {
//     $delivery_cost = floatval(get_setting('delivery_cost') ?? 0);
//     $average_cost  = floatval(get_setting('average_cost') ?? 0);
//     $base_margin   = floatval(get_setting('base_margin') ?? 0);

//     $frame_cost = $quantity * $average_cost;

//     // Apply margin to production cost only, NOT total_cost
//     $profit_margin   = ($base_margin / pow($quantity, 0.2)) / 100;
//     $profit_per_sale = floor($frame_cost * $profit_margin);

//     // Add shipping after, as a flat pass-through
//     $selling_price = floor($frame_cost + $profit_per_sale) + $delivery_cost;

//     return $selling_price;
// }

// ============================================================
// NEW BUNDLE PRICING FORMULA
// Based on: Pricing_Calculator_final.pdf
//
// Constants:
//   F      = Floor price per frame (₹599) — never sell below this
//   D_STEP = Extra discount per additional frame (5%)
//   D_MAX  = Maximum total discount allowed (20%)
//
// Formula:
//   Subtotal     = sum of individual frame prices
//   Discount     = MIN(D_MAX, D_STEP × (N − 1))
//   Discounted   = Subtotal × (1 − Discount)
//   FloorCheck   = N × F
//   BundleTotal  = MAX(FloorCheck, Discounted)
// ============================================================

define('FLOOR_PRICE', 599);   // F   — never sell below this per frame
define('D_STEP',      0.05);  // 5%  — extra discount per additional frame
define('D_MAX',       0.20);  // 20% — maximum total discount allowed

/**
 * Calculate bundle price for multiple frames.
 *
 * @param  float   $subtotal    Sum of individual frame prices
 * @param  int     $n           Total number of frames
 * @param  string  $frame_type  'european' or 'indian'
 * @return array   [bundleTotal, perFrame, saving, discount, grandTotal]
 */
function calculateBundlePrice($subtotal, $n, $frame_type = 'european') {
    $delivery_cost = floatval(get_setting('delivery_cost') ?? 0);
    if ($frame_type === 'indian') {
        $floor_price = floatval(get_setting('indian_floor_price') ?? 295);
    } else {
        $floor_price = floatval(get_setting('floor_price') ?? 489);
    }
    $d_step        = floatval(get_setting('d_step')        ?? 5) / 100;   // convert % to decimal
    $d_max         = floatval(get_setting('d_max')         ?? 20) / 100;  // convert % to decimal

    if ($n <= 0 || $subtotal <= 0) {
        return ['bundleTotal' => 0, 'perFrame' => 0, 'saving' => 0, 'discount' => 0, 'grandTotal' => $delivery_cost];
    }

    if ($n === 1) {
        return ['bundleTotal' => $subtotal, 'perFrame' => $subtotal, 'saving' => 0, 'discount' => 0, 'grandTotal' => $subtotal + $delivery_cost];
    }

    // Step 1: discount percentage for multi-frame bundle (5% discount)
    $discount    = quantityDiscountRate((int) $n);
    $discounted  = $subtotal * (1 - $discount);
    $floorCheck  = $n * $floor_price;
    $bundleTotal = max($floorCheck, $discounted);

    return [
        'bundleTotal' => $bundleTotal,
        'perFrame'    => round($bundleTotal / $n, 2),
        'saving'      => round($subtotal - $bundleTotal, 2),
        'discount'    => $discount,
        'grandTotal'  => $bundleTotal + $delivery_cost,
    ];
}

/**
 * Get item price for the design page on load.
 * For 1 frame: returns the default size price (from settings as fallback).
 * For N frames: runs bundle formula using average size price.
 *
 * @param  int    $quantity
 * @param  float  $sizePriceOverride  Pass selected size price if known
 * @return float
 */
function calculateFrameCost($quantity = 1, $sizePriceOverride = null) {
    $delivery_cost = floatval(get_setting('delivery_cost') ?? 0);
    $average_cost  = floatval(get_setting('average_cost')  ?? 0);

    // Use size price override if provided, otherwise fall back to average_cost
    $basePrice = $sizePriceOverride > 0 ? $sizePriceOverride : $average_cost;

    if ($quantity <= 1) {
        // Single frame — return base price + delivery directly
        return $basePrice + $delivery_cost;
    }

    // Multiple frames — use bundle formula
    $subtotal = $basePrice * $quantity;
    $result   = calculateBundlePrice($subtotal, $quantity);

    return $result['grandTotal'];
}

?>
