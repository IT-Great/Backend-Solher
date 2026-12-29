<?php

// namespace App\Http\Controllers;

// use App\Models\Cart;
// use App\Models\Product;
// use Illuminate\Http\Request;
// use Illuminate\Support\Facades\DB;
// use App\Http\Controllers\Controller;

// class CartController extends Controller
// {

//     private function calculateCartTotals($cartItems, $currency = 'IDR')
//     {
//         $totalPrice = 0;
//         $totalDiscount = 0;
//         $now = now();
//         $groupedItems = [];

//         // 1. KELOMPOKKAN ITEM BERDASARKAN KATEGORI & MIX GROUP
//         foreach ($cartItems as $item) {
//             $cat = $item->product->category;
//             if (!$cat) continue;

//             $promoConf = $cat->promo_config ?? [];

//             $startDate = !empty($promoConf['start_date']) ? \Carbon\Carbon::parse($promoConf['start_date']) : null;
//             $endDate = !empty($promoConf['end_date']) ? \Carbon\Carbon::parse($promoConf['end_date']) : null;

//             $isActive = !empty($promoConf) &&
//                 (!$startDate || $now >= $startDate) &&
//                 (!$endDate || $now <= $endDate);

//             if ($isActive) {
//                 $mixGroup = !empty($promoConf['mix_group']) ? $promoConf['mix_group'] : 'CAT_' . $cat->id;
//                 if (!isset($groupedItems[$mixGroup])) {
//                     $groupedItems[$mixGroup] = [
//                         'config' => $promoConf,
//                         'bundle_qty' => $promoConf['qty'] ?? 1,
//                         'items' => collect()
//                     ];
//                 }
//                 $groupedItems[$mixGroup]['items']->push($item);
//             } else {
//                 if (!isset($groupedItems['NO_PROMO'])) {
//                     $groupedItems['NO_PROMO'] = ['config' => null, 'items' => collect()];
//                 }
//                 $groupedItems['NO_PROMO']['items']->push($item);
//             }
//         }

//         // 2. EKSEKUSI KALKULASI BERDASARKAN TIPE PROMO
//         foreach ($groupedItems as $groupKey => $group) {
//             if ($groupKey === 'NO_PROMO') {
//                 foreach ($group['items'] as $item) {
//                     $totalPrice += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now));
//                 }
//                 continue;
//             }

//             $conf = $group['config'];
//             $type = $conf['promo_type'] ?? 'bundle';
//             $items = $group['items'];
//             $normalTotalGroup = 0;

//             foreach ($items as $item) {
//                 $normalTotalGroup += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now));
//             }

//             if ($type === 'bundle') {
//                 $bundlePrice = $conf['price'][$currency] ?? ($conf['price']['IDR'] ?? 0);

//                 if (empty($bundlePrice) || $bundlePrice <= 0) {
//                     $totalPrice += $normalTotalGroup;
//                     continue;
//                 }

//                 $bundleQty = max(1, $group['bundle_qty']);
//                 $totalQty = $items->sum('quantity');

//                 $bundleCount = floor($totalQty / $bundleQty);
//                 $remainderQty = $totalQty % $bundleQty;

//                 $groupPromoPrice = ($bundleCount * $bundlePrice);

//                 $sortedItems = $items->sortByDesc(function ($item) use ($currency, $now) {
//                     return $this->resolveProductPrice($item->product, $currency, $now);
//                 });

//                 $assignedRemainder = 0;
//                 foreach ($sortedItems as $item) {
//                     $normalPrice = $this->resolveProductPrice($item->product, $currency, $now);
//                     if ($assignedRemainder < $remainderQty) {
//                         $take = min($item->quantity, $remainderQty - $assignedRemainder);
//                         $groupPromoPrice += ($take * $normalPrice);
//                         $assignedRemainder += $take;
//                     }
//                 }

//                 $totalPrice += $groupPromoPrice;
//                 $totalDiscount += max(0, $normalTotalGroup - $groupPromoPrice);

//             } elseif ($type === 'percent') {
//                 $minPurchase = $conf['min_purchase'] ?? 0;
//                 if ($normalTotalGroup >= $minPurchase) {
//                     $percent = $conf['percent'] ?? 0;
//                     $maxDiscount = $conf['max_discount'] ?? 0;

//                     $discount = $normalTotalGroup * ($percent / 100);
//                     if ($maxDiscount > 0 && $discount > $maxDiscount) {
//                         $discount = $maxDiscount;
//                     }
//                     if ($discount > $normalTotalGroup) {
//                         $discount = $normalTotalGroup;
//                     }

//                     $totalPrice += ($normalTotalGroup - $discount);
//                     $totalDiscount += $discount;
//                 } else {
//                     $totalPrice += $normalTotalGroup;
//                 }
//             }
//         }

//         return [
//             'total_price' => $totalPrice,
//             'total_discount' => $totalDiscount,
//         ];
//     }

//     private function resolveProductPrice($product, $currency, $now)
//     {
//         $prices = is_string($product->prices) ? json_decode($product->prices, true) : ($product->prices ?? []);
//         $discountPrices = is_string($product->discount_prices) ? json_decode($product->discount_prices, true) : ($product->discount_prices ?? []);

//         $basePrice = $prices[$currency] ?? $product->price;
//         $discountPrice = $discountPrices[$currency] ?? $product->discount_price;

//         if (!empty($discountPrice) &&
//             (!$product->discount_start_date || $now >= $product->discount_start_date) &&
//             (!$product->discount_end_date || $now <= $product->discount_end_date)) {
//             return $discountPrice;
//         }

//         return $basePrice;
//     }

//     public function index(Request $request)
//     {
//         $currency = $request->query('currency', 'IDR');
//         $carts = Cart::with(['product.category'])
//             ->where('user_id', $request->user()->id)
//             ->latest()
//             ->get();

//         $calculated = $this->calculateCartTotals($carts, $currency);

//         return response()->json([
//             'items' => $carts,
//             'summary' => [
//                 'currency' => $currency,
//                 'subtotal' => $calculated['total_price'] + $calculated['total_discount'],
//                 'bundle_discount' => $calculated['total_discount'],
//                 'grand_total' => $calculated['total_price']
//             ]
//         ]);
//     }

//     public function store(Request $request)
//     {
//         $request->validate([
//             'product_id' => 'required|exists:products,id',
//             'quantity'   => 'required|integer|min:1',
//             'color'      => 'nullable|string|max:50'
//         ]);

//         $user = $request->user();

//         return DB::transaction(function () use ($request, $user) {
//             $product = Product::lockForUpdate()->findOrFail($request->product_id);

//             $cartItem = Cart::where('user_id', $user->id)
//                 ->where('product_id', $product->id)
//                 ->where(function($query) use ($request) {
//                     if ($request->color) {
//                         $query->where('color', $request->color);
//                     } else {
//                         $query->whereNull('color');
//                     }
//                 })
//                 ->lockForUpdate()
//                 ->first();

//             $newQuantity = $cartItem ? $cartItem->quantity + $request->quantity : $request->quantity;

//             if ($newQuantity > $product->stock) {
//                 return response()->json(['message' => 'Kuantitas melebihi stok yang tersedia!'], 422);
//             }

//             $price = $this->resolveProductPrice($product, 'IDR', now());

//             if ($cartItem) {
//                 $cartItem->update([
//                     'quantity' => $newQuantity,
//                     'gross_amount' => $newQuantity * $price
//                 ]);
//             } else {
//                 $cartItem = Cart::create([
//                     'user_id' => $user->id,
//                     'product_id' => $product->id,
//                     'quantity' => $request->quantity,
//                     'gross_amount' => $request->quantity * $price,
//                     'color' => $request->color
//                 ]);
//             }

//             return response()->json([
//                 'message' => 'Ditambahkan ke keranjang',
//                 'cart_id' => $cartItem->id
//             ]);
//         });
//     }

//     public function update(Request $request, $id)
//     {
//         $request->validate([
//             'quantity' => 'required|integer|min:1',
//         ]);

//         $user = $request->user();

//         $cart = Cart::with('product')
//             ->where('user_id', $user->id)
//             ->findOrFail($id);

//         if ($request->quantity > $cart->product->stock) {
//             return response()->json(['message' => 'Stok tidak mencukupi!'], 422);
//         }

//         $price = $this->resolveProductPrice($cart->product, 'IDR', now());

//         $cart->update([
//             'quantity' => $request->quantity,
//             'gross_amount' => $request->quantity * $price
//         ]);

//         return response()->json($cart);
//     }

//     public function destroy(Request $request, $id)
//     {
//         Cart::where('user_id', $request->user()->id)
//             ->findOrFail($id)
//             ->delete();

//         return response()->json(['message' => 'Item berhasil dihapus']);
//     }
// }

// namespace App\Http\Controllers;

// use App\Models\Cart;
// use App\Models\Product;
// use Illuminate\Http\Request;
// use Illuminate\Support\Facades\DB;
// use App\Http\Controllers\Controller;

// class CartController extends Controller
// {
//     private function calculateCartTotals($cartItems, $currency = 'IDR')
//     {
//         $totalPrice = 0;
//         $totalDiscount = 0;
//         $now = now();
//         $groupedItems = [];

//         // 1. KELOMPOKKAN ITEM BERDASARKAN KATEGORI & MIX GROUP
//         foreach ($cartItems as $item) {
//             $cat = $item->product->category;
//             if (!$cat) continue;

//             $promoConf = $cat->promo_config ?? [];

//             $startDate = !empty($promoConf['start_date']) ? \Carbon\Carbon::parse($promoConf['start_date']) : null;
//             $endDate = !empty($promoConf['end_date']) ? \Carbon\Carbon::parse($promoConf['end_date']) : null;

//             $isActive = !empty($promoConf) &&
//                 (!$startDate || $now >= $startDate) &&
//                 (!$endDate || $now <= $endDate);

//             if ($isActive) {
//                 $mixGroup = !empty($promoConf['mix_group']) ? $promoConf['mix_group'] : 'CAT_' . $cat->id;
//                 if (!isset($groupedItems[$mixGroup])) {
//                     $groupedItems[$mixGroup] = [
//                         'config' => $promoConf,
//                         'bundle_qty' => $promoConf['qty'] ?? 1,
//                         'items' => collect()
//                     ];
//                 }
//                 $groupedItems[$mixGroup]['items']->push($item);
//             } else {
//                 if (!isset($groupedItems['NO_PROMO'])) {
//                     $groupedItems['NO_PROMO'] = ['config' => null, 'items' => collect()];
//                 }
//                 $groupedItems['NO_PROMO']['items']->push($item);
//             }
//         }

//         // 2. EKSEKUSI KALKULASI BERDASARKAN TIPE PROMO
//         foreach ($groupedItems as $groupKey => $group) {
//             if ($groupKey === 'NO_PROMO') {
//                 foreach ($group['items'] as $item) {
//                     $totalPrice += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now));
//                 }
//                 continue;
//             }

//             $conf = $group['config'];
//             $type = $conf['promo_type'] ?? 'bundle';
//             $items = $group['items'];
//             $normalTotalGroup = 0;

//             foreach ($items as $item) {
//                 $normalTotalGroup += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now));
//             }

//             if ($type === 'bundle') {
//                 $bundlePrice = $conf['price'][$currency] ?? ($conf['price']['IDR'] ?? 0);

//                 if (empty($bundlePrice) || $bundlePrice <= 0) {
//                     $totalPrice += $normalTotalGroup;
//                     continue;
//                 }

//                 $bundleQty = max(1, $group['bundle_qty']);
//                 $totalQty = $items->sum('quantity');

//                 $bundleCount = floor($totalQty / $bundleQty);
//                 $remainderQty = $totalQty % $bundleQty;

//                 $groupPromoPrice = ($bundleCount * $bundlePrice);

//                 $sortedItems = $items->sortByDesc(function ($item) use ($currency, $now) {
//                     return $this->resolveProductPrice($item->product, $currency, $now);
//                 });

//                 $assignedRemainder = 0;
//                 foreach ($sortedItems as $item) {
//                     $normalPrice = $this->resolveProductPrice($item->product, $currency, $now);
//                     if ($assignedRemainder < $remainderQty) {
//                         $take = min($item->quantity, $remainderQty - $assignedRemainder);
//                         $groupPromoPrice += ($take * $normalPrice);
//                         $assignedRemainder += $take;
//                     }
//                 }

//                 $totalPrice += $groupPromoPrice;
//                 $totalDiscount += max(0, $normalTotalGroup - $groupPromoPrice);

//             } elseif ($type === 'percent') {
//                 $minPurchase = $conf['min_purchase'] ?? 0;
//                 if ($normalTotalGroup >= $minPurchase) {
//                     $percent = $conf['percent'] ?? 0;
//                     $maxDiscount = $conf['max_discount'] ?? 0;

//                     $discount = $normalTotalGroup * ($percent / 100);
//                     if ($maxDiscount > 0 && $discount > $maxDiscount) {
//                         $discount = $maxDiscount;
//                     }
//                     if ($discount > $normalTotalGroup) {
//                         $discount = $normalTotalGroup;
//                     }

//                     $totalPrice += ($normalTotalGroup - $discount);
//                     $totalDiscount += $discount;
//                 } else {
//                     $totalPrice += $normalTotalGroup;
//                 }
//             }
//         }

//         return [
//             'total_price' => $totalPrice,
//             'total_discount' => $totalDiscount,
//         ];
//     }

//     private function resolveProductPrice($product, $currency, $now)
//     {
//         $prices = is_string($product->prices) ? json_decode($product->prices, true) : ($product->prices ?? []);
//         $discountPrices = is_string($product->discount_prices) ? json_decode($product->discount_prices, true) : ($product->discount_prices ?? []);

//         $basePrice = $prices[$currency] ?? $product->price;
//         $discountPrice = $discountPrices[$currency] ?? $product->discount_price;

//         if (!empty($discountPrice) &&
//             (!$product->discount_start_date || $now >= $product->discount_start_date) &&
//             (!$product->discount_end_date || $now <= $product->discount_end_date)) {
//             return $discountPrice;
//         }

//         return $basePrice;
//     }

//     public function index(Request $request)
//     {
//         $currency = $request->query('currency', 'IDR');
//         $carts = Cart::with(['product.category'])
//             ->where('user_id', $request->user()->id)
//             ->latest()
//             ->get();

//         $calculated = $this->calculateCartTotals($carts, $currency);

//         return response()->json([
//             'items' => $carts,
//             'summary' => [
//                 'currency' => $currency,
//                 'subtotal' => $calculated['total_price'] + $calculated['total_discount'],
//                 'bundle_discount' => $calculated['total_discount'],
//                 'grand_total' => $calculated['total_price']
//             ]
//         ]);
//     }

//     public function store(Request $request)
//     {
//         $request->validate([
//             'product_id' => 'required|exists:products,id',
//             'quantity'   => 'required|integer|min:1',
//             'color'      => 'nullable|string|max:50'
//         ]);

//         $user = $request->user();

//         // 👇 [PERBAIKAN] Tidak butuh LockForUpdate di keranjang. Cukup validasi stok normal. 👇
//         $product = Product::findOrFail($request->product_id);

//         $cartItem = Cart::where('user_id', $user->id)
//             ->where('product_id', $product->id)
//             ->where(function($query) use ($request) {
//                 if ($request->color) {
//                     $query->where('color', $request->color);
//                 } else {
//                     $query->whereNull('color');
//                 }
//             })
//             ->first();

//         $newQuantity = $cartItem ? $cartItem->quantity + $request->quantity : $request->quantity;

//         if ($newQuantity > $product->stock) {
//             return response()->json(['message' => 'Kuantitas melebihi stok yang tersedia!'], 422);
//         }

//         $price = $this->resolveProductPrice($product, 'IDR', now());

//         if ($cartItem) {
//             $cartItem->update([
//                 'quantity' => $newQuantity,
//                 'gross_amount' => $newQuantity * $price
//             ]);
//         } else {
//             $cartItem = Cart::create([
//                 'user_id' => $user->id,
//                 'product_id' => $product->id,
//                 'quantity' => $request->quantity,
//                 'gross_amount' => $request->quantity * $price,
//                 'color' => $request->color
//             ]);
//         }

//         return response()->json([
//             'message' => 'Ditambahkan ke keranjang',
//             'cart_id' => $cartItem->id
//         ]);
//     }

//     public function update(Request $request, $id)
//     {
//         $request->validate([
//             'quantity' => 'required|integer|min:1',
//         ]);

//         $user = $request->user();

//         $cart = Cart::with('product')
//             ->where('user_id', $user->id)
//             ->findOrFail($id);

//         if ($request->quantity > $cart->product->stock) {
//             return response()->json(['message' => 'Stok tidak mencukupi!'], 422);
//         }

//         $price = $this->resolveProductPrice($cart->product, 'IDR', now());

//         $cart->update([
//             'quantity' => $request->quantity,
//             'gross_amount' => $request->quantity * $price
//         ]);

//         return response()->json($cart);
//     }

//     public function destroy(Request $request, $id)
//     {
//         Cart::where('user_id', $request->user()->id)
//             ->findOrFail($id)
//             ->delete();

//         return response()->json(['message' => 'Item berhasil dihapus']);
//     }
// }

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;

class CartController extends Controller
{
    private function calculateCartTotals($cartItems, $currency = 'IDR')
    {
        $totalPrice = 0;
        $totalDiscount = 0;
        $now = now();
        $groupedItems = [];

        // 👇 [PERBAIKAN] Tarik Data Kurs dari Cache 👇
        $rates = Cache::get('exchange_rates', []);
        $exchangeRate = ($currency !== 'IDR') ? ($rates[$currency] ?? 1) : 1;

        // 1. KELOMPOKKAN ITEM BERDASARKAN KATEGORI & MIX GROUP
        foreach ($cartItems as $item) {
            // $cat = $item->product->category;
            // if (!$cat) continue;

            if (!$item->product) continue;

            $cat = $item->product->category;

            $promoConf = $cat->promo_config ?? [];

            $startDate = !empty($promoConf['start_date']) ? \Carbon\Carbon::parse($promoConf['start_date']) : null;
            $endDate = !empty($promoConf['end_date']) ? \Carbon\Carbon::parse($promoConf['end_date']) : null;

            $isActive = !empty($promoConf) &&
                (!$startDate || $now >= $startDate) &&
                (!$endDate || $now <= $endDate);

            if ($isActive) {
                $mixGroup = !empty($promoConf['mix_group']) ? $promoConf['mix_group'] : 'CAT_' . $cat->id;
                if (!isset($groupedItems[$mixGroup])) {
                    $groupedItems[$mixGroup] = [
                        'config' => $promoConf,
                        'bundle_qty' => $promoConf['qty'] ?? 1,
                        'items' => collect()
                    ];
                }
                $groupedItems[$mixGroup]['items']->push($item);
            } else {
                if (!isset($groupedItems['NO_PROMO'])) {
                    $groupedItems['NO_PROMO'] = ['config' => null, 'items' => collect()];
                }
                $groupedItems['NO_PROMO']['items']->push($item);
            }
        }

        // 2. EKSEKUSI KALKULASI BERDASARKAN TIPE PROMO
        foreach ($groupedItems as $groupKey => $group) {
            if ($groupKey === 'NO_PROMO') {
                foreach ($group['items'] as $item) {
                    $totalPrice += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now, $exchangeRate));
                }
                continue;
            }

            $conf = $group['config'];
            $type = $conf['promo_type'] ?? 'bundle';
            $items = $group['items'];
            $normalTotalGroup = 0;

            foreach ($items as $item) {
                $normalTotalGroup += ($item->quantity * $this->resolveProductPrice($item->product, $currency, $now, $exchangeRate));
            }

            if ($type === 'bundle') {
                // 👇 [PERBAIKAN] Fallback yang aman dengan konversi kurs 👇
                $fallbackPriceIdr = $conf['price']['IDR'] ?? 0;
                $bundlePrice = $conf['price'][$currency] ?? ($fallbackPriceIdr * $exchangeRate);

                if (empty($bundlePrice) || $bundlePrice <= 0) {
                    $totalPrice += $normalTotalGroup;
                    continue;
                }

                $bundleQty = max(1, $group['bundle_qty']);
                $totalQty = $items->sum('quantity');

                $bundleCount = floor($totalQty / $bundleQty);
                $remainderQty = $totalQty % $bundleQty;

                $groupPromoPrice = ($bundleCount * $bundlePrice);

                $sortedItems = $items->sortByDesc(function ($item) use ($currency, $now, $exchangeRate) {
                    return $this->resolveProductPrice($item->product, $currency, $now, $exchangeRate);
                });

                $assignedRemainder = 0;
                foreach ($sortedItems as $item) {
                    $normalPrice = $this->resolveProductPrice($item->product, $currency, $now, $exchangeRate);
                    if ($assignedRemainder < $remainderQty) {
                        $take = min($item->quantity, $remainderQty - $assignedRemainder);
                        $groupPromoPrice += ($take * $normalPrice);
                        $assignedRemainder += $take;
                    }
                }

                $totalPrice += $groupPromoPrice;
                $totalDiscount += max(0, $normalTotalGroup - $groupPromoPrice);

            } elseif ($type === 'percent') {
                // 👇 [PERBAIKAN] Konversi Syarat Minimum & Maksimum ke Mata Uang Target 👇
                $minPurchaseBase = $conf['min_purchase'] ?? 0;
                $maxDiscountBase = $conf['max_discount'] ?? 0;

                $minPurchase = $minPurchaseBase * $exchangeRate;
                $maxDiscount = $maxDiscountBase * $exchangeRate;

                if ($normalTotalGroup >= $minPurchase) {
                    $percent = $conf['percent'] ?? 0;

                    $discount = $normalTotalGroup * ($percent / 100);
                    if ($maxDiscount > 0 && $discount > $maxDiscount) {
                        $discount = $maxDiscount;
                    }
                    if ($discount > $normalTotalGroup) {
                        $discount = $normalTotalGroup;
                    }

                    $totalPrice += ($normalTotalGroup - $discount);
                    $totalDiscount += $discount;
                } else {
                    $totalPrice += $normalTotalGroup;
                }
            }
        }

        return [
            // Gunakan pembulatan 2 desimal jika bukan IDR untuk presisi
            'total_price' => $currency === 'IDR' ? round($totalPrice) : round($totalPrice, 2),
            'total_discount' => $currency === 'IDR' ? round($totalDiscount) : round($totalDiscount, 2),
        ];
    }

    private function resolveProductPrice($product, $currency, $now, $exchangeRate = 1)
    {
        $prices = is_string($product->prices) ? json_decode($product->prices, true) : ($product->prices ?? []);
        $discountPrices = is_string($product->discount_prices) ? json_decode($product->discount_prices, true) : ($product->discount_prices ?? []);

        // 👇 [PERBAIKAN] Jika Harga Mata Uang Target kosong, konversi dari Harga Dasar IDR 👇
        $basePrice = $prices[$currency] ?? ($product->price * $exchangeRate);
        $discountPrice = $discountPrices[$currency] ?? (!empty($product->discount_price) ? $product->discount_price * $exchangeRate : null);

        if (!empty($discountPrice) &&
            (!$product->discount_start_date || $now >= $product->discount_start_date) &&
            (!$product->discount_end_date || $now <= $product->discount_end_date)) {
            return $discountPrice;
        }

        return $basePrice;
    }

    public function index(Request $request)
    {
        $currency = $request->query('currency', 'IDR');
        $carts = Cart::with(['product.category'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        $calculated = $this->calculateCartTotals($carts, $currency);

        return response()->json([
            'items' => $carts,
            'summary' => [
                'currency' => $currency,
                'subtotal' => $calculated['total_price'] + $calculated['total_discount'],
                'bundle_discount' => $calculated['total_discount'],
                'grand_total' => $calculated['total_price']
            ]
        ]);
    }

    // public function store(Request $request)
    // {
    //     $request->validate([
    //         'product_id' => 'required|exists:products,id',
    //         'quantity'   => 'required|integer|min:1',
    //         'color'      => 'nullable|string|max:50'
    //     ]);

    //     $user = $request->user();

    //     $product = Product::findOrFail($request->product_id);

    //     $cartItem = Cart::where('user_id', $user->id)
    //         ->where('product_id', $product->id)
    //         ->where(function($query) use ($request) {
    //             if ($request->color) {
    //                 $query->where('color', $request->color);
    //             } else {
    //                 $query->whereNull('color');
    //             }
    //         })
    //         ->first();

    //     $newQuantity = $cartItem ? $cartItem->quantity + $request->quantity : $request->quantity;

    //     if ($newQuantity > $product->stock) {
    //         return response()->json(['message' => 'Kuantitas melebihi stok yang tersedia!'], 422);
    //     }

    //     // Simpan database raw/gross amount dalam IDR
    //     $price = $this->resolveProductPrice($product, 'IDR', now(), 1);

    //     if ($cartItem) {
    //         $cartItem->update([
    //             'quantity' => $newQuantity,
    //             'gross_amount' => $newQuantity * $price
    //         ]);
    //     } else {
    //         $cartItem = Cart::create([
    //             'user_id' => $user->id,
    //             'product_id' => $product->id,
    //             'quantity' => $request->quantity,
    //             'gross_amount' => $request->quantity * $price,
    //             'color' => $request->color
    //         ]);
    //     }

    //     return response()->json([
    //         'message' => 'Ditambahkan ke keranjang',
    //         'cart_id' => $cartItem->id
    //     ]);
    // }

    public function store(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity'   => 'required|integer|min:1',
            'color'      => 'nullable|string|max:50'
        ]);

        $user = $request->user();

        $product = Product::findOrFail($request->product_id);

        // =====================================================================
        // 👇 KEAMANAN GATED EARLY ACCESS 👇
        // =====================================================================
        // if ($product->early_access_expires_at && now()->lessThan($product->early_access_expires_at) && $product->early_access_tier !== 'none') {

        //     $tierLevel = 0; // Guest / Reguler

        //     if ($user) {
        //         $pts = $user->point ?? 0;
        //         if ($pts >= 10000) {
        //             $tierLevel = 3; // Héritage
        //         } elseif ($pts >= 2500) {
        //             $tierLevel = 2; // Élan
        //         } else {
        //             $tierLevel = 1; // Muse
        //         }
        //     }

        //     $reqTier = 0;
        //     if ($product->early_access_tier === 'heritage') $reqTier = 3;
        //     elseif ($product->early_access_tier === 'elan') $reqTier = 2;
        //     elseif ($product->early_access_tier === 'muse') $reqTier = 1;

        //     if ($tierLevel < $reqTier) {
        //         return response()->json([
        //             'message' => 'Akses ditolak: Produk ini masih dalam masa rilis eksklusif Early Access.'
        //         ], 403);
        //     }
        // }
        // 👆 ================================================================== 👆

        $earlyTier = strtolower(trim((string) ($product->early_access_tier ?? '')));

        if (
            $product->early_access_expires_at &&
            now()->lessThan($product->early_access_expires_at) &&
            $earlyTier !== '' &&
            $earlyTier !== 'none'
        ) {
            $tierLevel = 0; // Guest / Reguler

            if ($user) {
                $pts = $user->point ?? 0;
                if ($pts >= 10000) {
                    $tierLevel = 3; // Héritage
                } elseif ($pts >= 2500) {
                    $tierLevel = 2; // Élan
                } else {
                    $tierLevel = 1; // Muse
                }
            }

            $reqTier = match ($earlyTier) {
                'heritage' => 3,
                'elan'     => 2,
                'muse'     => 1,
                default    => 0,
            };

            if ($tierLevel < $reqTier) {
                return response()->json([
                    'message' => 'Akses ditolak: Produk ini masih dalam masa rilis eksklusif Early Access.'
                ], 403);
            }
        }

        $cartItem = Cart::where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->where(function($query) use ($request) {
                if ($request->color) {
                    $query->where('color', $request->color);
                } else {
                    $query->whereNull('color');
                }
            })
            ->first();

        $newQuantity = $cartItem ? $cartItem->quantity + $request->quantity : $request->quantity;

        if ($newQuantity > $product->stock) {
            return response()->json(['message' => 'Kuantitas melebihi stok yang tersedia!'], 422);
        }

        // Simpan database raw/gross amount dalam IDR
        $price = $this->resolveProductPrice($product, 'IDR', now(), 1);

        if ($cartItem) {
            $cartItem->update([
                'quantity' => $newQuantity,
                // 👇 [PERBAIKAN SINTAKS] Menambahkan operator * 👇
                'gross_amount' => $newQuantity * $price
            ]);
        } else {
            $cartItem = Cart::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'quantity' => $request->quantity,
                // 👇 [PERBAIKAN SINTAKS] Menambahkan operator * 👇
                'gross_amount' => $request->quantity * $price,
                'color' => $request->color
            ]);
        }

        return response()->json([
            'message' => 'Ditambahkan ke keranjang',
            'cart_id' => $cartItem->id,
            'quantity'     => (int) $cartItem->quantity,
            'gross_amount' => (float) $cartItem->gross_amount,
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $user = $request->user();

        $cart = Cart::with('product')
            ->where('user_id', $user->id)
            ->findOrFail($id);

        if ($request->quantity > $cart->product->stock) {
            return response()->json(['message' => 'Stok tidak mencukupi!'], 422);
        }

        // Simpan database raw/gross amount dalam IDR
        $price = $this->resolveProductPrice($cart->product, 'IDR', now(), 1);

        $cart->update([
            'quantity' => $request->quantity,
            'gross_amount' => $request->quantity * $price
        ]);

        return response()->json($cart);
    }

    public function destroy(Request $request, $id)
    {
        Cart::where('user_id', $request->user()->id)
            ->findOrFail($id)
            ->delete();

        return response()->json(['message' => 'Item berhasil dihapus']);
    }
}

