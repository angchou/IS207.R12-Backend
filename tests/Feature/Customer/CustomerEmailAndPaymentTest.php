<?php

namespace Tests\Feature\Customer;

use App\Mail\OrderCancelledMail;
use App\Mail\OrderConfirmedMail;
use App\Mail\ResetPasswordLinkMail;
use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerEmailAndPaymentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_forgot_password_sends_reset_web_link_and_resets_password_and_revokes_tokens(): void
    {
        Mail::fake();
        config()->set('app.frontend_url', 'https://logicfood.example');

        $customer = $this->createCustomerAccount('reset_user@example.com', 'reset_user', 'oldpass123');
        $customer->createToken('existing_session');
        $this->assertSame(1, $customer->tokens()->count());

        // 1. Unknown email still returns 200 (anti-enumeration) without sending mail
        $this->postJson('/api/forgot-password', [
            'email' => 'nobody_here@example.com',
        ])->assertOk();

        Mail::assertNothingSent();

        // 2. Real account triggers ResetPasswordLinkMail with valid frontend web URL
        $this->postJson('/api/forgot-password', [
            'email' => $customer->email,
        ])->assertOk();

        $capturedResetUrl = null;
        Mail::assertSent(ResetPasswordLinkMail::class, function (ResetPasswordLinkMail $mail) use ($customer, &$capturedResetUrl): bool {
            $capturedResetUrl = $mail->resetUrl;
            $html = $mail->render();

            return $mail->hasTo($customer->email)
                && str_starts_with($mail->resetUrl, 'https://logicfood.example/auth/reset-password?')
                && str_contains($mail->resetUrl, 'token=')
                && str_contains($mail->resetUrl, urlencode($customer->email))
                && str_contains($html, 'Reset Password')
                && str_contains($html, $customer->username);
        });

        $this->assertNotNull($capturedResetUrl);
        parse_str((string) parse_url((string) $capturedResetUrl, PHP_URL_QUERY), $queryParams);
        $plainToken = (string) ($queryParams['token'] ?? '');
        $this->assertGreaterThanOrEqual(32, strlen($plainToken));

        // 3. Invalid token is rejected
        $this->postJson('/api/reset-password', [
            'email' => $customer->email,
            'token' => str_repeat('x', 64),
            'password' => 'newpass456',
            'password_confirmation' => 'newpass456',
        ])->assertStatus(422);

        // 4. Valid token resets password, revokes old tokens, and deletes used reset token
        $this->postJson('/api/reset-password', [
            'email' => $customer->email,
            'token' => $plainToken,
            'password' => 'newpass456',
            'password_confirmation' => 'newpass456',
        ])->assertOk();

        $customer->refresh();
        $this->assertTrue(Hash::check('newpass456', $customer->password));
        $this->assertSame(0, $customer->tokens()->count());

        // 5. Reusing the same reset link fails
        $this->postJson('/api/reset-password', [
            'email' => $customer->email,
            'token' => $plainToken,
            'password' => 'another789',
            'password_confirmation' => 'another789',
        ])->assertStatus(422);
    }

    public function test_cod_order_sends_confirmation_email_and_customer_cancel_sends_cancellation_email(): void
    {
        Mail::fake();

        $customer = $this->createCustomerAccount('cod_buyer@example.com', 'cod_buyer');
        Sanctum::actingAs($customer);
        $this->addFirstProductToCart();

        $placeRes = $this->postJson('/api/customer/orders', [
            'payment_id' => 1,
            'receiver_name' => 'COD Buyer',
            'phone_number' => '0912345678',
            'city' => 'Ho Chi Minh City',
            'district' => 'District 1',
            'address' => '123 Le Loi',
        ]);

        $placeRes->assertStatus(201)
            ->assertJsonPath('data.payment_status', 'UNPAID')
            ->assertJsonPath('payment_session', null);

        $orderId = (int) $placeRes->json('data.order_id');

        Mail::assertSent(OrderConfirmedMail::class, function (OrderConfirmedMail $mail) use ($customer, $orderId): bool {
            $html = $mail->render();

            return $mail->hasTo($customer->email)
                && (int) $mail->order['order_id'] === $orderId
                && $mail->isPaidOnline === false
                && str_contains($html, "#ORD-{$orderId}")
                && str_contains($html, 'Track Your Order');
        });

        // Customer cancels order -> sends OrderCancelledMail
        $this->postJson("/api/customer/orders/{$orderId}/cancel", [
            'cancel_reason' => 'Ordered by mistake',
        ])->assertOk();

        Mail::assertSent(OrderCancelledMail::class, function (OrderCancelledMail $mail) use ($customer, $orderId): bool {
            $html = $mail->render();

            return $mail->hasTo($customer->email)
                && (int) $mail->order['order_id'] === $orderId
                && $mail->order['cancel_reason'] === 'Ordered by mistake'
                && $mail->wasPaidOnline === false
                && str_contains($html, 'Ordered by mistake')
                && str_contains($html, "#ORD-{$orderId}");
        });
    }

    public function test_momo_checkout_zero_amount_test_and_demo_payment_confirm_and_idempotency(): void
    {
        Mail::fake();
        config()->set('payment.allow_demo_payment', true);
        config()->set('payment.zero_amount_test', true);

        // Payment methods only include COD and MoMo Wallet (no Banking)
        $methods = $this->getJson('/api/customer/payment-methods')
            ->assertOk()
            ->json('data');
        $names = array_column($methods, 'payment_name');
        $this->assertContains('COD', $names);
        $this->assertContains('MoMo Wallet', $names);
        $this->assertNotContains('Banking', $names);

        $customer = $this->createCustomerAccount('momo_demo@example.com', 'momo_demo');
        Sanctum::actingAs($customer);
        $this->addFirstProductToCart();

        $placeRes = $this->postJson('/api/customer/orders', [
            'payment_id' => 3,
            'receiver_name' => 'MoMo Demo Buyer',
            'phone_number' => '0987654321',
            'city' => 'Ha Noi',
            'district' => 'Cau Giay',
            'address' => '45 Xuan Thuy',
        ]);

        $placeRes->assertStatus(201)
            ->assertJsonPath('data.payment_status', 'PENDING')
            ->assertJsonPath('data.can_pay_online', true)
            ->assertJsonPath('payment_session.provider', 'momo')
            ->assertJsonPath('payment_session.is_zero_amount_test', true)
            ->assertJsonPath('payment_session.amount_vnd', 0)
            ->assertJsonPath('payment_session.allow_demo', true);

        $orderId = (int) $placeRes->json('data.order_id');
        $this->assertSame("LOGICFOOD ORD{$orderId}", $placeRes->json('data.payment_reference'));

        // Email should NOT be sent before online payment completes
        Mail::assertNotSent(OrderConfirmedMail::class);

        // Trigger Demo Instant Payment
        $demoRes = $this->postJson("/api/customer/orders/{$orderId}/demo-pay");
        $demoRes->assertOk()
            ->assertJsonPath('data.payment_status', 'PAID')
            ->assertJsonPath('data.can_pay_online', false)
            ->assertJsonPath('payment_session.is_demo', true);

        Mail::assertSent(OrderConfirmedMail::class, 1);
        Mail::assertSent(OrderConfirmedMail::class, function (OrderConfirmedMail $mail) use ($customer, $orderId): bool {
            return $mail->hasTo($customer->email)
                && (int) $mail->order['order_id'] === $orderId
                && $mail->isPaidOnline === true;
        });

        // Second demo-pay call is idempotent (does not send duplicate email)
        $this->postJson("/api/customer/orders/{$orderId}/demo-pay")->assertOk();
        Mail::assertSent(OrderConfirmedMail::class, 1);
    }

    public function test_momo_ipn_signature_and_paid_order_cancellation_refund(): void
    {
        Mail::fake();
        config()->set('payment.momo.access_key', 'test_access');
        config()->set('payment.momo.secret_key', 'test_secret');

        $customer = $this->createCustomerAccount('momo_buyer@example.com', 'momo_buyer');
        Sanctum::actingAs($customer);
        $this->addFirstProductToCart();

        // 1. Place MoMo order
        $momoPlace = $this->postJson('/api/customer/orders', [
            'payment_id' => 3,
            'receiver_name' => 'MoMo Buyer',
            'phone_number' => '0909123456',
            'city' => 'Da Nang',
            'district' => 'Hai Chau',
            'address' => '12 Bach Dang',
        ]);

        $momoPlace->assertStatus(201)
            ->assertJsonPath('data.payment_status', 'PENDING')
            ->assertJsonPath('payment_session.provider', 'momo');

        $momoOrderId = (int) $momoPlace->json('data.order_id');
        $amountVnd = (int) $momoPlace->json('payment_session.amount_vnd');

        // 2. Reject MoMo IPN with tampered signature
        $ipnPayload = [
            'partnerCode' => 'MOMO_TEST',
            'orderId' => "LF_{$momoOrderId}_1700000000",
            'requestId' => 'REQ_1',
            'amount' => $amountVnd,
            'orderInfo' => "LogicFood payment for Order #ORD-{$momoOrderId}",
            'orderType' => 'momo_wallet',
            'transId' => '99887766',
            'resultCode' => 0,
            'message' => 'Successful.',
            'payType' => 'qr',
            'responseTime' => 1700000000000,
            'extraData' => base64_encode((string) json_encode(['order_id' => $momoOrderId])),
        ];

        $this->postJson('/api/payments/momo/ipn', [
            ...$ipnPayload,
            'signature' => 'invalid_signature',
        ])->assertStatus(401);

        // 3. Accept valid signed MoMo IPN -> marks PAID and sends confirmation email
        $rawHash = 'accessKey=test_access'
            .'&amount='.$ipnPayload['amount']
            .'&extraData='.$ipnPayload['extraData']
            .'&message='.$ipnPayload['message']
            .'&orderId='.$ipnPayload['orderId']
            .'&orderInfo='.$ipnPayload['orderInfo']
            .'&orderType='.$ipnPayload['orderType']
            .'&partnerCode='.$ipnPayload['partnerCode']
            .'&payType='.$ipnPayload['payType']
            .'&requestId='.$ipnPayload['requestId']
            .'&responseTime='.$ipnPayload['responseTime']
            .'&resultCode='.$ipnPayload['resultCode']
            .'&transId='.$ipnPayload['transId'];
        $ipnPayload['signature'] = hash_hmac('sha256', $rawHash, 'test_secret');

        $this->postJson('/api/payments/momo/ipn', $ipnPayload)
            ->assertOk()
            ->assertJsonPath('status', 'PAID');

        Mail::assertSent(OrderConfirmedMail::class, 1);

        $this->getJson("/api/customer/orders/{$momoOrderId}/payment-status")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'PAID');

        // 4. Customer cancels paid MoMo order -> marks REFUNDED and sends OrderCancelledMail with wasPaidOnline=true
        $cancelRes = $this->postJson("/api/customer/orders/{$momoOrderId}/cancel", [
            'cancel_reason' => 'Change of plan',
        ]);
        $cancelRes->assertOk()
            ->assertJsonPath('data.payment_status', 'REFUNDED');

        Mail::assertSent(OrderCancelledMail::class, function (OrderCancelledMail $mail) use ($momoOrderId): bool {
            return (int) $mail->order['order_id'] === $momoOrderId && $mail->wasPaidOnline === true;
        });
    }

    private function createCustomerAccount(string $email, string $username, string $password = 'secret123'): Account
    {
        $uniqueEmail = Str::before($email, '@').'_'.Str::lower(Str::random(5)).'@'.Str::after($email, '@');

        return Account::create([
            'role_id' => 1,
            'username' => $username,
            'email' => $uniqueEmail,
            'password' => Hash::make($password),
            'point' => 200,
        ]);
    }

    private function addFirstProductToCart(): void
    {
        $productSizeId = (int) DB::table('product_sizes')->value('product_size_id');
        $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => $productSizeId,
            'quantity' => 1,
            'addon_ids' => [],
        ])->assertStatus(201);
    }
}
