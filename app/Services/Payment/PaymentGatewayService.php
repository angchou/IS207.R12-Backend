<?php

namespace App\Services\Payment;

use App\Models\Account;
use App\Services\Mail\CustomerMailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentGatewayService
{
    public function __construct(
        private readonly CustomerMailService $mailService,
    ) {}

    public function resolveProvider(string $paymentName): string
    {
        $normalized = strtolower(trim($paymentName));

        if (str_contains($normalized, 'momo')) {
            return 'momo';
        }

        return 'cod';
    }

    public function isOnlineProvider(string $paymentName): bool
    {
        return $this->resolveProvider($paymentName) === 'momo';
    }

    public function buildPaymentReference(int $orderId): string
    {
        return "LOGICFOOD ORD{$orderId}";
    }

    public function isZeroAmountTest(): bool
    {
        return (bool) config('payment.zero_amount_test', false);
    }

    public function convertUsdToVnd(float $amountUsd): int
    {
        $rate = max(1, (int) config('payment.usd_to_vnd_rate', 25000));

        return max(1000, (int) round($amountUsd * $rate));
    }

    public function resolvePayableAmountVnd(float $amountUsd): int
    {
        if ($this->isZeroAmountTest()) {
            return 0;
        }

        return $this->convertUsdToVnd($amountUsd);
    }

    /**
     * Initiate a MoMo Wallet payment session for an order.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>|null
     */
    public function initiatePayment(array $order, string $paymentName): ?array
    {
        $provider = $this->resolveProvider($paymentName);
        if ($provider !== 'momo') {
            return null;
        }

        $orderId = (int) $order['order_id'];
        $paymentId = (int) $order['payment_id'];
        $amountUsd = round((float) $order['total'], 2);
        $amountVnd = $this->resolvePayableAmountVnd($amountUsd);
        $originalAmountVnd = $this->convertUsdToVnd($amountUsd);
        $reference = (string) ($order['payment_reference'] ?: $this->buildPaymentReference($orderId));

        $session = $this->buildMoMoSession($orderId, $amountUsd, $amountVnd, $originalAmountVnd, $reference);

        $existingPending = DB::table('payment_transactions')
            ->where('order_id', $orderId)
            ->where('status', 'PENDING')
            ->orderByDesc('transaction_id')
            ->first();

        $txData = [
            'payment_id' => $paymentId,
            'provider' => 'momo',
            'amount' => $amountUsd,
            'amount_vnd' => $amountVnd,
            'status' => 'PENDING',
            'is_demo' => false,
            'payment_reference' => $reference,
            'qr_url' => $session['qr_url'],
            'pay_url' => $session['pay_url'],
            'raw_payload' => json_encode($session, JSON_UNESCAPED_SLASHES),
            'updated_at' => now(),
        ];

        if ($existingPending !== null) {
            DB::table('payment_transactions')
                ->where('transaction_id', $existingPending->transaction_id)
                ->update($txData);
        } else {
            DB::table('payment_transactions')->insert([
                ...$txData,
                'order_id' => $orderId,
                'created_at' => now(),
            ]);
        }

        return $session;
    }

    /**
     * Load or rebuild a MoMo payment session for an existing customer order.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>|null
     */
    public function getSessionForOrder(array $order): ?array
    {
        $paymentName = (string) ($order['payment_name'] ?? '');
        if ($this->resolveProvider($paymentName) !== 'momo') {
            return null;
        }

        $orderId = (int) $order['order_id'];
        $paymentStatus = strtoupper((string) ($order['payment_status'] ?? 'PENDING'));
        $latestTx = DB::table('payment_transactions')
            ->where('order_id', $orderId)
            ->orderByDesc('transaction_id')
            ->first();

        if ($paymentStatus === 'PAID') {
            return [
                'provider' => 'momo',
                'provider_label' => 'MoMo Wallet',
                'payment_status' => 'PAID',
                'payment_reference' => $order['payment_reference'] ?: $this->buildPaymentReference($orderId),
                'amount_usd' => round((float) $order['total'], 2),
                'amount_vnd' => $latestTx?->amount_vnd !== null
                    ? (int) $latestTx->amount_vnd
                    : $this->resolvePayableAmountVnd((float) $order['total']),
                'is_demo' => (bool) ($latestTx?->is_demo ?? false),
                'provider_trans_id' => $latestTx?->provider_trans_id,
                'paid_at' => $order['paid_at'] ?? ($latestTx?->paid_at ? (string) $latestTx->paid_at : null),
                'allow_demo' => false,
            ];
        }

        if ($latestTx !== null && is_string($latestTx->raw_payload) && $latestTx->raw_payload !== '') {
            $decoded = json_decode($latestTx->raw_payload, true);
            if (is_array($decoded)) {
                $decoded['payment_status'] = $paymentStatus;
                $decoded['allow_demo'] = (bool) config('payment.allow_demo_payment', true)
                    && strtoupper((string) ($order['current_status'] ?? 'PENDING')) === 'PENDING';

                return $decoded;
            }
        }

        return $this->initiatePayment($order, $paymentName);
    }

    /**
     * Confirm a MoMo payment immediately via Demo Mode and send receipt email.
     *
     * @param  callable(int, int): array<string, mixed>  $orderLoader
     * @return array{order: array<string, mixed>, payment_session: array<string, mixed>|null, already_paid: bool}
     */
    public function confirmDemoPayment(Account $account, int $orderId, callable $orderLoader): array
    {
        if (! config('payment.allow_demo_payment', true)) {
            throw ValidationException::withMessages([
                'payment' => ['Demo payment is currently disabled by server configuration.'],
            ]);
        }

        $outcome = DB::transaction(function () use ($account, $orderId): array {
            $order = DB::table('orders')
                ->join('payment_methods', 'payment_methods.payment_id', '=', 'orders.payment_id')
                ->where('orders.order_id', $orderId)
                ->where('orders.account_id', $account->account_id)
                ->select('orders.*', 'payment_methods.payment_name')
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            if ($this->resolveProvider((string) $order->payment_name) !== 'momo') {
                throw ValidationException::withMessages([
                    'payment' => ['Cash on Delivery orders do not require online payment confirmation.'],
                ]);
            }

            $latestStatus = DB::table('order_statuses')
                ->join('statuses', 'statuses.status_id', '=', 'order_statuses.status_id')
                ->where('order_statuses.order_id', $orderId)
                ->orderByDesc('order_statuses.order_status_id')
                ->value('statuses.status_name');

            if (in_array(strtoupper((string) $latestStatus), ['CANCELED', 'CANCELLED'], true)) {
                throw ValidationException::withMessages([
                    'payment' => ['Cannot complete payment for a cancelled order.'],
                ]);
            }

            if (strtoupper((string) ($order->payment_status ?? '')) === 'PAID') {
                return ['already_paid' => true];
            }

            $now = now();
            $reference = $order->payment_reference ?: $this->buildPaymentReference($orderId);
            $transId = 'DEMO-MOMO-'.strtoupper(Str::random(8));
            $amountUsd = round((float) $order->total, 2);
            $amountVnd = $this->resolvePayableAmountVnd($amountUsd);

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'payment_status' => 'PAID',
                    'payment_reference' => $reference,
                    'paid_at' => $now,
                ]);

            $pendingTx = DB::table('payment_transactions')
                ->where('order_id', $orderId)
                ->where('status', 'PENDING')
                ->orderByDesc('transaction_id')
                ->first();

            if ($pendingTx !== null) {
                DB::table('payment_transactions')
                    ->where('transaction_id', $pendingTx->transaction_id)
                    ->update([
                        'status' => 'SUCCESS',
                        'is_demo' => true,
                        'provider_trans_id' => $transId,
                        'paid_at' => $now,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('payment_transactions')->insert([
                    'order_id' => $orderId,
                    'payment_id' => (int) $order->payment_id,
                    'provider' => 'momo',
                    'amount' => $amountUsd,
                    'amount_vnd' => $amountVnd,
                    'status' => 'SUCCESS',
                    'is_demo' => true,
                    'provider_trans_id' => $transId,
                    'payment_reference' => $reference,
                    'paid_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return ['already_paid' => false];
        });

        $hydratedOrder = $orderLoader((int) $account->account_id, $orderId);
        $paymentSession = $this->getSessionForOrder($hydratedOrder);

        if (! $outcome['already_paid']) {
            $this->mailService->sendOrderConfirmed(
                $account->email,
                $account->username,
                $hydratedOrder,
                true
            );
        }

        return [
            'order' => $hydratedOrder,
            'payment_session' => $paymentSession,
            'already_paid' => $outcome['already_paid'],
        ];
    }

    /**
     * Handle incoming MoMo AIO v2 IPN callback with HMAC-SHA256 signature validation.
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(int, int): array<string, mixed>  $orderLoader
     * @return array{ok: bool, order_id: int, status: string}
     */
    public function handleMoMoIpn(array $payload, callable $orderLoader): array
    {
        $secretKey = (string) config('payment.momo.secret_key', '');
        if ($secretKey !== '') {
            $expectedSignature = $this->signMoMoIpnPayload($payload, $secretKey);
            $providedSignature = (string) ($payload['signature'] ?? '');

            if ($providedSignature === '' || ! hash_equals($expectedSignature, $providedSignature)) {
                abort(401, 'Invalid MoMo IPN signature.');
            }
        }

        $orderId = $this->extractOrderIdFromMoMoPayload($payload);
        if ($orderId === null) {
            throw ValidationException::withMessages([
                'orderId' => ['Unable to resolve LogicFood order ID from MoMo payload.'],
            ]);
        }

        $resultCode = (int) ($payload['resultCode'] ?? -1);
        $providerTransId = (string) ($payload['transId'] ?? 'MOMO-'.Str::random(10));

        if ($resultCode !== 0) {
            DB::transaction(static function () use ($orderId, $providerTransId, $payload): void {
                $order = DB::table('orders')->where('order_id', $orderId)->lockForUpdate()->first();
                if ($order !== null && strtoupper((string) $order->payment_status) !== 'PAID') {
                    DB::table('orders')->where('order_id', $orderId)->update(['payment_status' => 'FAILED']);
                    DB::table('payment_transactions')
                        ->where('order_id', $orderId)
                        ->where('status', 'PENDING')
                        ->update([
                            'status' => 'FAILED',
                            'provider_trans_id' => $providerTransId,
                            'raw_payload' => json_encode($payload, JSON_UNESCAPED_SLASHES),
                            'updated_at' => now(),
                        ]);
                }
            });

            return ['ok' => false, 'order_id' => $orderId, 'status' => 'FAILED'];
        }

        $amountVnd = isset($payload['amount']) ? (int) $payload['amount'] : null;

        return $this->finalizeGatewayPayment(
            $orderId,
            $providerTransId,
            $amountVnd,
            $payload,
            $orderLoader
        );
    }

    /**
     * @param  array<string, mixed>  $rawPayload
     * @param  callable(int, int): array<string, mixed>  $orderLoader
     * @return array{ok: bool, order_id: int, status: string}
     */
    private function finalizeGatewayPayment(
        int $orderId,
        string $providerTransId,
        ?int $paidAmountVnd,
        array $rawPayload,
        callable $orderLoader,
    ): array {
        $result = DB::transaction(function () use ($orderId, $providerTransId, $paidAmountVnd, $rawPayload): array {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            if (strtoupper((string) ($order->payment_status ?? '')) === 'PAID') {
                return [
                    'already_paid' => true,
                    'account_id' => (int) $order->account_id,
                ];
            }

            $expectedVnd = $this->resolvePayableAmountVnd((float) $order->total);
            if (! $this->isZeroAmountTest() && $paidAmountVnd !== null && $paidAmountVnd + 1000 < $expectedVnd) {
                throw ValidationException::withMessages([
                    'amount' => ["Transferred amount ({$paidAmountVnd} VND) is less than required ({$expectedVnd} VND)."],
                ]);
            }

            $now = now();
            $reference = $order->payment_reference ?: $this->buildPaymentReference($orderId);

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'payment_status' => 'PAID',
                    'payment_reference' => $reference,
                    'paid_at' => $now,
                ]);

            $pendingTx = DB::table('payment_transactions')
                ->where('order_id', $orderId)
                ->where('status', 'PENDING')
                ->orderByDesc('transaction_id')
                ->first();

            if ($pendingTx !== null) {
                DB::table('payment_transactions')
                    ->where('transaction_id', $pendingTx->transaction_id)
                    ->update([
                        'status' => 'SUCCESS',
                        'is_demo' => false,
                        'provider_trans_id' => $providerTransId,
                        'raw_payload' => json_encode($rawPayload, JSON_UNESCAPED_SLASHES),
                        'paid_at' => $now,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('payment_transactions')->insert([
                    'order_id' => $orderId,
                    'payment_id' => (int) $order->payment_id,
                    'provider' => 'momo',
                    'amount' => round((float) $order->total, 2),
                    'amount_vnd' => $paidAmountVnd ?? $expectedVnd,
                    'status' => 'SUCCESS',
                    'is_demo' => false,
                    'provider_trans_id' => $providerTransId,
                    'payment_reference' => $reference,
                    'raw_payload' => json_encode($rawPayload, JSON_UNESCAPED_SLASHES),
                    'paid_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return [
                'already_paid' => false,
                'account_id' => (int) $order->account_id,
            ];
        });

        if (! $result['already_paid']) {
            $account = Account::find($result['account_id']);
            if ($account !== null) {
                $hydratedOrder = $orderLoader((int) $account->account_id, $orderId);
                $this->mailService->sendOrderConfirmed(
                    $account->email,
                    $account->username,
                    $hydratedOrder,
                    true
                );
            }
        }

        return ['ok' => true, 'order_id' => $orderId, 'status' => 'PAID'];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMoMoSession(
        int $orderId,
        float $amountUsd,
        int $amountVnd,
        int $originalAmountVnd,
        string $reference,
    ): array {
        $partnerCode = trim((string) config('payment.momo.partner_code', ''));
        $accessKey = trim((string) config('payment.momo.access_key', ''));
        $secretKey = trim((string) config('payment.momo.secret_key', ''));
        $endpoint = (string) config('payment.momo.endpoint', 'https://test-payment.momo.vn/v2/gateway/api/create');
        $requestType = (string) config('payment.momo.request_type', 'captureWallet');
        $isZeroTest = $this->isZeroAmountTest();

        $payUrl = null;
        $qrUrl = null;
        $isLiveGateway = false;

        if ($partnerCode !== '' && $accessKey !== '' && $secretKey !== '' && ! app()->runningUnitTests()) {
            // MoMo Sandbox AIO v2 requires amount >= 1000 (uses virtual sandbox money, 0 real VND)
            $gatewayAmountVnd = max(1000, $amountVnd);
            $requestId = 'LF_REQ_'.$orderId.'_'.time();
            $momoOrderId = 'LF_'.$orderId.'_'.time();
            $orderInfo = "LogicFood payment for Order #ORD-{$orderId}";
            $redirectUrl = $this->mailService->frontendUrl("/checkout?payment_order={$orderId}");
            $ipnUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/api/payments/momo/ipn';
            $extraData = base64_encode((string) json_encode(['order_id' => $orderId]));

            $rawHash = "accessKey={$accessKey}&amount={$gatewayAmountVnd}&extraData={$extraData}&ipnUrl={$ipnUrl}"
                ."&orderId={$momoOrderId}&orderInfo={$orderInfo}&partnerCode={$partnerCode}"
                ."&redirectUrl={$redirectUrl}&requestId={$requestId}&requestType={$requestType}";
            $signature = hash_hmac('sha256', $rawHash, $secretKey);

            try {
                $response = Http::timeout(8)->post($endpoint, [
                    'partnerCode' => $partnerCode,
                    'partnerName' => 'LogicFood',
                    'storeId' => 'LogicFoodStore',
                    'requestId' => $requestId,
                    'amount' => $gatewayAmountVnd,
                    'orderId' => $momoOrderId,
                    'orderInfo' => $orderInfo,
                    'redirectUrl' => $redirectUrl,
                    'ipnUrl' => $ipnUrl,
                    'lang' => 'en',
                    'extraData' => $extraData,
                    'requestType' => $requestType,
                    'signature' => $signature,
                ]);

                if ($response->successful()) {
                    $body = $response->json();
                    if (is_array($body) && (int) ($body['resultCode'] ?? -1) === 0) {
                        $payUrl = $body['payUrl'] ?? null;
                        $qrCodeData = $body['qrCodeUrl'] ?? $payUrl;
                        if (is_string($qrCodeData) && $qrCodeData !== '') {
                            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=280x280&margin=8&data='.rawurlencode($qrCodeData);
                        }
                        $isLiveGateway = true;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('MoMo AIO API unreachable, falling back to QR Demo session.', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $demoPhone = (string) config('payment.momo.demo_phone', '0901234567');
        $demoOwner = (string) config('payment.momo.demo_owner', 'LOGICFOOD MOMO WALLET');

        if ($qrUrl === null) {
            $momoQrPayload = sprintf(
                '2|99|%s|%s|||0|0|%d|%s|transfer_myqr',
                $demoPhone,
                $demoOwner,
                $amountVnd,
                $reference
            );
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=280x280&margin=8&data='.rawurlencode($momoQrPayload);
        }

        return [
            'provider' => 'momo',
            'provider_label' => 'MoMo Wallet',
            'payment_status' => 'PENDING',
            'order_id' => $orderId,
            'payment_reference' => $reference,
            'amount_usd' => $isZeroTest ? 0.0 : $amountUsd,
            'original_amount_usd' => $amountUsd,
            'amount_vnd' => $amountVnd,
            'original_amount_vnd' => $originalAmountVnd,
            'is_zero_amount_test' => $isZeroTest,
            'qr_url' => $qrUrl,
            'pay_url' => $payUrl,
            'momo_info' => [
                'phone_number' => $demoPhone,
                'wallet_owner' => $demoOwner,
                'transfer_content' => $reference,
            ],
            'allow_demo' => (bool) config('payment.allow_demo_payment', true),
            'is_live_gateway' => $isLiveGateway,
            'expires_at' => now()->addMinutes(15)->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractOrderIdFromMoMoPayload(array $payload): ?int
    {
        if (! empty($payload['extraData']) && is_string($payload['extraData'])) {
            $decoded = json_decode((string) base64_decode($payload['extraData'], true), true);
            if (is_array($decoded) && isset($decoded['order_id']) && is_numeric($decoded['order_id'])) {
                return (int) $decoded['order_id'];
            }
        }

        $momoOrderId = (string) ($payload['orderId'] ?? '');
        if (preg_match('/^LF_(\d+)_/i', $momoOrderId, $matches) === 1) {
            return (int) $matches[1];
        }

        if (isset($payload['order_id']) && is_numeric($payload['order_id'])) {
            return (int) $payload['order_id'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signMoMoIpnPayload(array $payload, string $secretKey): string
    {
        $accessKey = (string) config('payment.momo.access_key', '');
        $rawHash = 'accessKey='.$accessKey
            .'&amount='.($payload['amount'] ?? '')
            .'&extraData='.($payload['extraData'] ?? '')
            .'&message='.($payload['message'] ?? '')
            .'&orderId='.($payload['orderId'] ?? '')
            .'&orderInfo='.($payload['orderInfo'] ?? '')
            .'&orderType='.($payload['orderType'] ?? '')
            .'&partnerCode='.($payload['partnerCode'] ?? '')
            .'&payType='.($payload['payType'] ?? '')
            .'&requestId='.($payload['requestId'] ?? '')
            .'&responseTime='.($payload['responseTime'] ?? '')
            .'&resultCode='.($payload['resultCode'] ?? '')
            .'&transId='.($payload['transId'] ?? '');

        return hash_hmac('sha256', $rawHash, $secretKey);
    }
}
