<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\CheckoutIdempotencyService;
use App\Services\CurrencyService;
use App\Services\UserNotificationService;
use App\Support\MoneyLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function __construct(private readonly CurrencyService $currency)
    {
    }

    private const PAYMENT_METHODS = [
        'cash' => '💵 Наличными продавцу при получении',
        'card' => '💳 Картой продавцу при получении (без оплаты на сайте)',
    ];

    private const DELIVERY_METHODS = [
        'pickup' => '🏪 Самовывоз',
    ];

    private const DELIVERY_PRICES = [
        'pickup' => 0,
    ];

    /**
     * ⚡ BUY NOW — купить конкретный товар
     * Сохраняем в сессию "виртуальную корзину" только с этим товаром.
     */
    public function quick(Product $product, Request $request)
    {
        abort_if($product->status !== 'active', 404);

        // ❗ КРИТИЧЕСКАЯ ЗАЩИТА: запрет покупки своего товара
        if ($product->user_id === auth()->id()) {
return redirect()
    ->route('product.show', $product->slug ?? $product->id)  // ← правильно: product.show
    ->with('error', 'Вы не можете купить собственный товар.');
        }

        $data = $request->validate([
            'qty' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        // Ищем, нет ли уже этого товара в обычной корзине
        $cartItem = CartItem::where('user_id', auth()->id())
            ->where('product_id', $product->id)
            ->first();

        // Берём количество: либо из запроса, либо из корзины, либо 1
        $qty = (int) ($data['qty'] ?? ($cartItem?->qty ?? 1));

        if ($qty > $product->stock) {
            throw ValidationException::withMessages([
                'qty' => "Доступно только {$product->stock} шт. Возможно, часть товара уже купили другие пользователи.",
            ]);
        }

        session()->put(['checkout_token' => Str::random(40), 'checkout_version' => 11]);

        // Кладём "корзину для оформления" в сессию
        $checkoutCurrency = $this->currency->checkoutCurrency(session('currency'));
        session()->put('checkout_cart', [
            $this->checkoutLine($product, $qty, $cartItem?->id, $checkoutCurrency),
        ]);

        return redirect()->route('checkout.confirm');
    }

    /**
     * 📥 PREPARE — выбранные товары или вся корзина
     * Сюда попадаем из корзины (кнопка "Оформить заказ").
     */
    public function prepare(Request $request)
    {
        $query = CartItem::where('user_id', auth()->id())
            ->with('product');

        // Если были отмечены конкретные позиции — оформляем только их
        if ($request->filled('selected_items')) {
            $query->whereIn('id', $request->selected_items);
        }

        $items = $query->get();

        if ($items->isEmpty()) {
            return back()->with('error', 'Нет выбранных товаров.');
        }

        // ❗ ЗАЩИТА: проверяем, нет ли своих товаров в корзине
        $userId = auth()->id();
        foreach ($items as $item) {
            if (! $item->product || $item->product->status !== 'active') {
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'В корзине есть товар, который больше недоступен для покупки.');
            }

            if ($item->qty > $item->product->stock) {
                return redirect()
                    ->route('cart.index')
                    ->with('error', "Товара \"{$item->product->title}\" доступно только {$item->product->stock} шт. Возможно, часть товара уже купили другие пользователи.");
            }

            if ($item->product->user_id === $userId) {
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'В корзине есть ваш собственный товар. Пожалуйста, удалите его перед оформлением заказа.');
            }
        }

        // Приводим к простому массиву для хранения в сессии
        $checkoutCurrency = $this->currency->checkoutCurrency(session('currency'));
        $cart = $items->map(fn ($i) => $this->checkoutLine(
            $i->product,
            (int) $i->qty,
            $i->id,
            $checkoutCurrency,
        ))->toArray();

        session()->put('checkout_cart', $cart);

        session()->put(['checkout_token' => Str::random(40), 'checkout_version' => 11]);

        return redirect()->route('checkout.confirm');
    }

    /**
     * 📄 Страница подтверждения заказа
     * Показываем товары и бесплатный самовывоз.
     */
    public function confirm()
    {
        if ($response = $this->existingCheckout()) {
            return $response;
        }
        $cart = session('checkout_cart');

        if (!$cart || !count($cart)) {
            return redirect()->route('cart.index')
                ->with('error', 'Корзина пуста.');
        }

        // ❗ ДОПОЛНИТЕЛЬНАЯ ЗАЩИТА: проверяем товары в сессии
        $userId = auth()->id();
        $productIds = collect($cart)->pluck('product_id')->toArray();
        $products = Product::whereIn('id', $productIds)
            ->with('seller.shop')
            ->get()
            ->keyBy('id');

        $pricesUpdated = false;
        foreach ($cart as $item) {
            $product = $products[$item['product_id']] ?? null;
            if (!$product || $product->status !== 'active') {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'Один из товаров больше недоступен для покупки.');
            }

            if ((int) $item['qty'] > $product->stock) {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', "Товара \"{$product->title}\" доступно только {$product->stock} шт. Возможно, часть товара уже купили другие пользователи.");
            }

            if ($product && $product->user_id === $userId) {
                // Если нашли свой товар — очищаем сессию и отправляем назад
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'Обнаружена попытка купить свой товар. Действие отменено.');
            }
        }

        $checkoutCurrency = $this->currency->checkoutCurrency(session('currency'));
        $cart = collect($cart)->map(function (array $item) use ($products, &$pricesUpdated, $checkoutCurrency) {
            $product = $products[$item['product_id']];
            $updated = $this->checkoutLine(
                $product,
                (int) $item['qty'],
                $item['cart_id'] ?? null,
                $checkoutCurrency,
            );

            if (($item['currency'] ?? null) !== $checkoutCurrency
                || (float) ($item['source_price'] ?? -1) !== (float) $product->price
                || ($item['source_currency'] ?? null) !== $updated['source_currency']
                || (float) ($item['price'] ?? -1) !== $updated['price']) {
                $pricesUpdated = true;
            }

            return array_merge($updated, [
                'seller_id' => $product->user_id,
                'seller_name' => $product->seller->shop?->name ?: $product->seller->name,
            ]);
        })->all();

        session()->put('checkout_cart', $cart);

        $orderGroups = collect($cart)
            ->groupBy('seller_id')
            ->map(fn ($items) => [
                'seller_name' => $items->first()['seller_name'],
                'items' => $items->all(),
                'subtotal' => $items->sum(fn ($item) => $this->lineTotal($item)),
            ])
            ->values();

        $total = collect($cart)->sum(fn ($item) => $this->lineTotal($item));

        // ✅ Рассчитываем итог с доставкой по умолчанию
        $defaultDelivery = 'pickup';
        $deliveryPrices = collect(self::DELIVERY_PRICES)
            ->map(fn ($price) => $this->currency->convert((float) $price, 'PRB', $checkoutCurrency))
            ->all();
        $deliveryCost = $deliveryPrices[$defaultDelivery] ?? 0;
        $totalDeliveryCost = $deliveryCost * $orderGroups->count();
        $totalWithDelivery = $total + $totalDeliveryCost;
        $checkoutToken = session('checkout_token');

        return view('shop.order-confirm', [
            'cart'                => $cart,
            'orderGroups'         => $orderGroups,
            'orderCount'          => $orderGroups->count(),
            'total'               => $total,
            'paymentMethods'      => self::PAYMENT_METHODS,
            'deliveryMethods'     => self::DELIVERY_METHODS,
            'deliveryPrices'      => $deliveryPrices,
            'deliveryCost'        => $deliveryCost,
            'totalDeliveryCost'   => $totalDeliveryCost,
            'totalWithDelivery'   => $totalWithDelivery,
            'pricesUpdated'       => $pricesUpdated,
            'checkoutToken'       => $checkoutToken,
            'checkoutCurrency'    => $checkoutCurrency,
            'currencySymbol'      => Product::currencySymbol($checkoutCurrency),
            'canCheckout'         => auth()->user()->role !== 'buyer'
                || (auth()->user()->hasVerifiedEmail()
                    && filled(auth()->user()->phone)
                    && auth()->user()->hasVerifiedPhone()),
        ]);
    }

    /**
     * 🧾 Создание заказов
     *
     * ОДНА "виртуальная корзина" (из сессии) → несколько заказов:
     *  - по одному заказу на каждого продавца
     *  - каждый новый заказ оформляется без адреса доставки (только самовывоз)
     */
    public function create(Request $request)
    {
        if ($response = $this->existingCheckout($request)) {
            return $response;
        }
        $cart = session('checkout_cart');

        if (!$cart || !count($cart)) {
            return redirect()->route('cart.index')
                ->with('error', 'Корзина пуста.');
        }

        $user = auth()->user();
        $userId = $user->id;
        
        // ❗ ФИНАЛЬНАЯ ЗАЩИТА: проверяем все товары перед созданием заказа
        $productIds = collect($cart)->pluck('product_id')->all();
        $products = Product::whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        foreach ($cart as $item) {
            $product = $products[$item['product_id']] ?? null;
            if (!$product) {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'Один из товаров не найден.');
            }

            if ($product->status !== 'active') {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'Один из товаров больше недоступен для покупки.');
            }

            if ((int) $item['qty'] > $product->stock) {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', "Товара \"{$product->title}\" доступно только {$product->stock} шт. Возможно, часть товара уже купили другие пользователи.");
            }
            
            if ($product->user_id === $userId) {
                session()->forget('checkout_cart');
                return redirect()
                    ->route('cart.index')
                    ->with('error', 'Нельзя оформить заказ на свой товар.');
            }
        }

        $checkoutData = $request->validate([
            'payment_method' => ['required', 'in:' . implode(',', array_keys(self::PAYMENT_METHODS))],
            'delivery_method' => ['required', 'in:' . implode(',', array_keys(self::DELIVERY_METHODS))],
            'address_id' => ['prohibited'],
        ]);

        // Проверяем оба способа сервером; остальные значения из POST не становятся полями заказа.
        $paymentMethod = $checkoutData['payment_method'];
        $deliveryMethod = $checkoutData['delivery_method'];

        // Самовывоз не требует адреса покупателя; не сохраняем его в новом заказе.
        $addressId = null;

        $expectedToken = session('checkout_token');
        $submittedToken = $request->input('checkout_token');
        if (! is_string($expectedToken) || $expectedToken === ''
            || ! is_string($submittedToken) || ! hash_equals($expectedToken, $submittedToken)) {
            return redirect()->route('checkout.confirm')
                ->with('error', 'Заказ уже отправлялся или страница устарела. Проверьте итог и подтвердите оформление ещё раз.');
        }

        $checkoutCurrencies = collect($cart)->pluck('currency')->unique()->values();
        if ($checkoutCurrencies->count() !== 1
            || ! in_array($checkoutCurrencies->first(), CurrencyService::SUPPORTED, true)) {
            session()->forget('checkout_cart');

            return redirect()->route('cart.index')
                ->with('error', 'Валюта оформления изменилась. Сформируйте заказ заново.');
        }

        $checkoutCurrency = $checkoutCurrencies->first();
        $updatedCart = collect($cart)->map(function (array $item) use ($products, $checkoutCurrency) {
            $product = $products[$item['product_id']];

            return $this->checkoutLine(
                $product,
                (int) $item['qty'],
                $item['cart_id'] ?? null,
                $checkoutCurrency,
            );
        })->all();

        if (collect($cart)->contains(function ($item, $key) use ($updatedCart) {
            $updated = $updatedCart[$key];

            return (float) ($item['source_price'] ?? -1) !== (float) $updated['source_price']
                || ($item['source_currency'] ?? null) !== $updated['source_currency']
                || (float) ($item['exchange_rate'] ?? -1) !== (float) $updated['exchange_rate']
                || (float) ($item['price'] ?? -1) !== (float) $updated['price'];
        })) {
            session()->put('checkout_cart', $updatedCart);

            return redirect()->route('checkout.confirm')
                ->with('error', 'Цена одного или нескольких товаров изменилась. Проверьте обновлённую сумму и подтвердите заказ снова.');
        }

        $deliveryCost = $this->currency->convert(
            (float) self::DELIVERY_PRICES[$deliveryMethod],
            'PRB',
            $checkoutCurrency,
        );

        // Добавляем seller_id к каждой позиции (уже проверили товары выше)
        $cartWithSellers = collect($updatedCart)->map(function ($row) use ($products) {
            $product = $products[$row['product_id']];
            $row['seller_id'] = $product->user_id;
            return $row;
        });

        // Группируем корзину по продавцу
        $groups = $cartWithSellers->groupBy('seller_id');
        $this->assertOrderAmountsFitStorage($groups, $deliveryCost);

        $createdOrders = app(CheckoutIdempotencyService::class)->execute($expectedToken, $userId,
            function () use ($groups, $addressId, $paymentMethod, $deliveryMethod, $deliveryCost, $userId, $checkoutCurrency) {
                // Serialize checkout with account deletion, before locking orders/products.
                $participantIds = $groups->keys()->push($userId)->unique()->sort()->values();
                $participants = \App\Models\User::query()->whereIn('id', $participantIds)
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                if ($participants->count() !== $participantIds->count()) {
                    throw ValidationException::withMessages(['cart' => 'Участник заказа больше недоступен. Обновите корзину.']);
                }
                $lockedBuyer = $participants->get($userId);
                if ($lockedBuyer->role === 'buyer') {
                    if (! $lockedBuyer->hasVerifiedEmail()) {
                        throw ValidationException::withMessages([
                            'buyer_phone' => 'Подтвердите email и телефон перед оформлением заказа.',
                        ]);
                    }
                    if (! filled($lockedBuyer->phone) || ! $lockedBuyer->hasVerifiedPhone()) {
                        throw ValidationException::withMessages([
                            'buyer_phone' => 'Для оформления заказа укажите и подтвердите номер телефона. Корзина сохранена.',
                        ]);
                    }
                }
                $createdOrders = [];
                foreach ($groups as $sellerId => $items) {
                    if (! $participants->get((int) $sellerId)?->canSell()) {
                        throw ValidationException::withMessages([
                            'cart' => 'Продавец временно не принимает новые заказы. Попробуйте позже.',
                        ]);
                    }
                    $totalCents = $items->sum(fn ($item) => $this->lineTotalCents($item));

                    // Самовывоз бесплатный; сохраняем прежний расчёт в валюте оформления.
                    $totalWithDelivery = ($totalCents + $this->moneyToCents($deliveryCost)) / 100;

                // Создаём сам заказ
                $order = new Order([
                    'user_id'         => $userId,
                    'seller_id'       => $sellerId,
                    'address_id'      => $addressId,
                    'payment_method'  => $paymentMethod,
                    'delivery_method' => $deliveryMethod,
                    'number'          => Order::generateNumber(),
                    'status'          => Order::STATUS_PENDING,
                    'total_price'     => $totalWithDelivery,
                    'currency'        => $checkoutCurrency,
                ]);
                $order->forceFill([
                    'workflow_version' => Order::WORKFLOW_PICKUP,
                    'payment_status' => Order::PAYMENT_UNPAID,
                ])->save();
                $order->events()->create([
                    'actor_id' => $userId,
                    'actor_role' => 'buyer',
                    'event_type' => 'order_created',
                    'from_status' => null,
                    'to_status' => Order::STATUS_PENDING,
                    'from_payment_status' => null,
                    'to_payment_status' => Order::PAYMENT_UNPAID,
                ]);

                // Позиции заказа
                foreach ($items as $i) {
                    $product = Product::whereKey($i['product_id'])->lockForUpdate()->first();

                    if (!$product || $product->status !== 'active'
                        || $product->user_id !== (int) $sellerId || $product->stock < $i['qty']) {
                        throw ValidationException::withMessages([
                            'stock' => 'Один из товаров больше недоступен в нужном количестве.',
                        ]);
                    }

                    $lockedQuote = $this->currency->quote(
                        (float) $product->price,
                        Product::normalizeCurrencyCode($product->currency_base),
                        $checkoutCurrency,
                    );

                    if ((float) $product->price !== (float) $i['source_price']
                        || $lockedQuote['from'] !== $i['source_currency']
                        || $lockedQuote['amount'] !== (float) $i['price']
                        || $lockedQuote['rate'] !== (float) $i['exchange_rate']) {
                        throw ValidationException::withMessages([
                            'price' => 'Цена товара изменилась. Вернитесь к подтверждению заказа и проверьте актуальную сумму.',
                        ]);
                    }

                    $product->decrement('stock', $i['qty']);

                    $orderItem = new OrderItem([
                        'order_id'   => $order->id,
                        'product_id' => $i['product_id'],
                        'quantity'   => $i['qty'],
                        'price'      => $i['price'],
                        'total'      => $this->lineTotal($i),
                        'source_price' => $i['source_price'],
                        'source_currency' => $i['source_currency'],
                        'exchange_rate' => $i['exchange_rate'],
                    ]);
                    $orderItem->forceFill(app(\App\Services\OrderIdentitySnapshot::class)->capture($product))->save();

                    // Удаляем исходную запись из корзины
                    if (!empty($i['cart_id'])) {
                        CartItem::destroy($i['cart_id']);
                    }
                }

                    $createdOrders[] = $order;

                    // The site notification and order share the F11 transaction.
                    // Failure must roll back the entire checkout, including its key.
                    if (! $order->seller || ! \App\Models\User::whereKey($order->seller_id)->exists()) {
                        throw ValidationException::withMessages(['cart' => 'Продавец больше недоступен. Обновите корзину.']);
                    }
                    app(UserNotificationService::class)->createSite(
                        $order->seller,
                        'order_created',
                        'Новый заказ',
                        "Поступил новый заказ {$order->number}.",
                        route('seller.orders.show', $order, false),
                        ['order_id' => $order->id],
                    );
                    // Delivery errors propagate after commit; replay still returns the committed order.
                    DB::afterCommit(function () use ($order): void {
                        app(UserNotificationService::class)->sendEmail(
                            $order->seller()->first(), 'order_created', 'Новый заказ',
                            "Поступил новый заказ {$order->number}.",
                            route('seller.orders.show', $order, false),
                        );
                    });
                }
                return $createdOrders;
            });
        return $this->checkoutResponse($createdOrders);
    }

    private function existingCheckout(?Request $request = null)
    {
        $token = session('checkout_token');
        if (session('checkout_version') !== 11 || ! is_string($token) || $token === '') {
            session()->forget(['checkout_cart', 'checkout_token', 'checkout_version']);
            return redirect()->route('orders.index')->with('error', 'Оформление устарело. Проверьте заказы и начните новое оформление из корзины.');
        }
        if ($request !== null && (! is_string($request->input('checkout_token'))
            || ! hash_equals($token, $request->input('checkout_token')))) {
            return redirect()->route('checkout.confirm')->with('error', 'Страница оформления устарела.');
        }
        $orders = app(CheckoutIdempotencyService::class)->result($token, (int) auth()->id());
        return $orders === null ? null : $this->checkoutResponse($orders);
    }

    private function checkoutResponse(array $orders)
    {
        session()->forget(['checkout_cart', 'checkout_token', 'checkout_version']);
        if (count($orders) === 1) {
            return redirect()->route('orders.show', $orders[0])->with('success', 'Заказ создан!');
        }
        return redirect()->route('orders.index')->with('success', 'Создано заказов: '.count($orders));
    }

    private function checkoutLine(Product $product, int $quantity, ?int $cartId, string $currency): array
    {
        $quote = $this->currency->quote(
            (float) $product->price,
            Product::normalizeCurrencyCode($product->currency_base),
            $currency,
        );

        return [
            'cart_id' => $cartId,
            'product_id' => $product->id,
            'title' => $product->title,
            'source_price' => round((float) $product->price, 2, PHP_ROUND_HALF_UP),
            'source_currency' => $quote['from'],
            'exchange_rate' => $quote['rate'],
            'price' => $quote['amount'],
            'currency' => $quote['to'],
            'qty' => $quantity,
            'image' => $product->image,
        ];
    }

    private function lineTotal(array $item): float
    {
        return $this->lineTotalCents($item) / 100;
    }

    private function lineTotalCents(array $item): int
    {
        return $this->moneyToCents((float) $item['price']) * (int) $item['qty'];
    }

    private function moneyToCents(float $amount): int
    {
        if (! is_finite($amount) || $amount < 0 || $amount > PHP_INT_MAX / 100) {
            $this->moneyLimitExceeded();
        }

        return (int) round($amount * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function assertOrderAmountsFitStorage($groups, float $deliveryCost): void
    {
        $deliveryCents = $this->moneyToCents($deliveryCost);

        foreach ($groups as $items) {
            $orderTotalCents = $deliveryCents;

            foreach ($items as $item) {
                $priceCents = $this->moneyToCents((float) $item['price']);
                $lineTotalCents = $priceCents * (int) $item['qty'];

                if ($priceCents > MoneyLimits::DECIMAL_10_2_MAX_CENTS
                    || $lineTotalCents > MoneyLimits::DECIMAL_10_2_MAX_CENTS) {
                    $this->moneyLimitExceeded();
                }

                $orderTotalCents += $lineTotalCents;
                if ($orderTotalCents > MoneyLimits::DECIMAL_10_2_MAX_CENTS) {
                    $this->moneyLimitExceeded();
                }
            }
        }
    }

    private function moneyLimitExceeded(): never
    {
        throw ValidationException::withMessages([
            'cart' => 'Сумма заказа превышает допустимый предел. Уменьшите количество товаров или разделите покупку.',
        ]);
    }
}
