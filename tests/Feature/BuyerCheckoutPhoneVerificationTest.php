<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\PhoneAssignmentService;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\CheckoutTestCase;
use Tests\Support\TestDatabaseSafety;
use Tests\Support\WorkerProcessCleanup;

class BuyerCheckoutPhoneVerificationTest extends CheckoutTestCase
{
    public function test_buyer_without_phone_cannot_submit_checkout_and_cart_and_stock_are_preserved(): void
    {
        [$buyer] = $this->prepareCart();
        $buyer->forceFill(['phone' => null, 'phone_verified_at' => null])->save();
        $this->assertRejectedCheckoutPreservesCart($buyer);
    }

    public function test_buyer_with_unverified_phone_cannot_submit_checkout_and_cart_and_stock_are_preserved(): void
    {
        [$buyer] = $this->prepareCart();
        $buyer->forceFill(['phone_verified_at' => null])->save();
        $this->assertRejectedCheckoutPreservesCart($buyer);
    }

    public function test_unverified_email_is_rechecked_under_the_checkout_user_lock(): void
    {
        [$buyer] = $this->prepareCart();
        $buyer->forceFill(['email_verified_at' => null])->save();

        // Bypass the route-level verified middleware to exercise the final locked check.
        $this->withoutMiddleware(EnsureEmailIsVerified::class)
            ->from(route('checkout.confirm'))
            ->post(route('checkout.create'), [
                'payment_method' => 'cash', 'delivery_method' => 'pickup',
                'checkout_token' => session('checkout_token'),
            ])
            ->assertSessionHasErrors('buyer_phone');

        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(1, CartItem::where('user_id', $buyer->id)->count());
        $this->assertSame(5, Product::whereHas('cartItems', fn ($query) => $query->where('user_id', $buyer->id))->sole()->stock);
    }

    public function test_buyer_with_verified_email_and_phone_can_create_order(): void
    {
        [$buyer] = $this->prepareCart();

        $this->from(route('checkout.confirm'))->submit()->assertSessionHasNoErrors();

        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(0, CartItem::where('user_id', $buyer->id)->count());
    }

    public function test_phone_change_after_checkout_page_load_requires_new_verification(): void
    {
        [$buyer] = $this->prepareCart();
        app(PhoneAssignmentService::class)->assignToUser($buyer, '+37377999888');

        $this->assertNull($buyer->fresh()->phone_verified_at);
        $this->actingAs($buyer->fresh());
        $this->assertRejectedCheckoutPreservesCart($buyer);
    }

    public function test_checkout_uses_locked_database_phone_state_when_authenticated_model_is_stale(): void
    {
        [$buyer] = $this->prepareCart();
        $staleAuthenticatedUser = $buyer;
        DB::table('users')->where('id', $buyer->id)->update(['phone_verified_at' => null]);
        $this->assertTrue($staleAuthenticatedUser->hasVerifiedPhone());

        $this->actingAs($staleAuthenticatedUser)
            ->from(route('checkout.confirm'))
            ->post(route('checkout.create'), [
                'payment_method' => 'cash', 'delivery_method' => 'pickup',
                'checkout_token' => session('checkout_token'),
            ])
            ->assertSessionHasErrors('buyer_phone');

        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(1, CartItem::where('user_id', $buyer->id)->count());
    }

    public function test_concurrent_phone_change_serializes_before_order_creation(): void
    {
        TestDatabaseSafety::assertConnected(app()->environment(), config('database'), DB::connection());
        [$buyer] = $this->prepareCart();
        $product = Product::whereHas('cartItems', fn ($query) => $query->where('user_id', $buyer->id))->sole();
        $snapshot = session()->only(['checkout_cart', 'checkout_token', 'checkout_version']);
        $inputs = $processes = [];
        try {
            $phoneInput = new InputStream();
            $phoneInput->write(json_encode([
                'database' => config('database'), 'buyer' => $buyer->id,
            ], JSON_THROW_ON_ERROR)."\n");
            $phoneChange = new Process([PHP_BINARY, base_path('tests/Support/checkout-phone-change-worker.php')], base_path(), timeout: 40);
            $phoneChange->setInput($phoneInput);
            $inputs[] = $phoneInput;
            $processes[] = $phoneChange;
            $phoneChange->start();
            $this->awaitSignal($phoneChange, 'LOCKED');

            $checkoutInput = new InputStream();
            $checkoutInput->write(json_encode([
                'database' => config('database'), 'buyer' => $buyer->id,
                'snapshot' => $snapshot, 'mode' => 'first', 'outcome' => 'commit',
                'different' => false, 'expect_phone_rejection' => true,
            ], JSON_THROW_ON_ERROR)."\n");
            $checkout = new Process([PHP_BINARY, base_path('tests/Support/checkout-idempotency-worker.php')], base_path(), timeout: 40);
            $checkout->setInput($checkoutInput);
            $inputs[] = $checkoutInput;
            $processes[] = $checkout;
            $checkout->start();
            $this->awaitSignal($checkout, 'WAITING_FOR_USER');

            $phoneInput->write("release\n");
            $this->assertSame(0, $phoneChange->wait(), 'Phone change worker failed');
            $this->assertStringContainsString('PHONE_CHANGED', $phoneChange->getOutput());
            $this->assertSame(0, $checkout->wait(), 'Checkout worker failed');
            $this->assertStringContainsString('PHONE_REJECTED', $checkout->getOutput());

            $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
            $this->assertSame(5, (int) $product->fresh()->stock);
            $this->assertSame(1, CartItem::where('user_id', $buyer->id)->count());
            $this->assertDatabaseCount('checkout_attempts', 0);
            $this->assertDatabaseCount('user_notifications', 0);
            $this->assertNull($buyer->fresh()->phone);
        } finally {
            WorkerProcessCleanup::stop($processes, $inputs);
        }
    }

    public function test_existing_order_remains_available_after_buyer_phone_changes(): void
    {
        [$buyer] = $this->prepareCart();
        $this->submit()->assertSessionHasNoErrors();
        $order = Order::where('user_id', $buyer->id)->sole();

        app(PhoneAssignmentService::class)->assignToUser($buyer, null);

        $this->get(route('orders.show', $order))->assertOk();
        $this->assertSame(1, Order::where('user_id', $buyer->id)->count());
    }

    private function assertRejectedCheckoutPreservesCart(User $buyer): void
    {
        $product = CartItem::where('user_id', $buyer->id)->with('product')->sole()->product;
        $cartSnapshot = session('checkout_cart');
        $token = session('checkout_token');

        $this->get(route('checkout.confirm'))->assertOk()
            ->assertSee('Для оформления заказа подтвердите контакты')
            ->assertSee('Содержимое корзины сохранено.');

        $this->from(route('checkout.confirm'))->post(route('checkout.create'), [
            'payment_method' => 'cash', 'delivery_method' => 'pickup', 'checkout_token' => $token,
        ])->assertSessionHasErrors('buyer_phone');

        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(1, CartItem::where('user_id', $buyer->id)->count());
        $this->assertSame(5, (int) $product->fresh()->stock);
        $this->assertSame($cartSnapshot, session('checkout_cart'));
        $this->assertSame($token, session('checkout_token'));
    }

    private function awaitSignal(Process $process, string $signal): void
    {
        while (! str_contains($process->getOutput(), $signal) && $process->isRunning()) {
            $process->checkTimeout();
            usleep(20000);
        }
        $this->assertStringContainsString($signal, $process->getOutput(), 'Worker synchronization failed');
    }
}
