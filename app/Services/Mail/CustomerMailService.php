<?php

namespace App\Services\Mail;

use App\Mail\OrderCancelledMail;
use App\Mail\OrderConfirmedMail;
use App\Mail\ResetPasswordLinkMail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class CustomerMailService
{
    public function sendPasswordResetLink(string $email, string $username, string $resetUrl, int $expiresInMinutes = 60): void
    {
        $this->sendSafely(
            $email,
            new ResetPasswordLinkMail($username, $resetUrl, $expiresInMinutes),
            'password_reset'
        );
    }

    /**
     * @param  array<string, mixed>  $order
     */
    public function sendOrderConfirmed(string $email, string $username, array $order, bool $isPaidOnline = false): void
    {
        $historyUrl = $this->frontendUrl('/history');

        $this->sendSafely(
            $email,
            new OrderConfirmedMail($order, $username, $historyUrl, $isPaidOnline),
            'order_confirmed'
        );
    }

    /**
     * @param  array<string, mixed>  $order
     */
    public function sendOrderCancelled(string $email, string $username, array $order, bool $wasPaidOnline = false): void
    {
        $menuUrl = $this->frontendUrl('/menu');

        $this->sendSafely(
            $email,
            new OrderCancelledMail($order, $username, $menuUrl, $wasPaidOnline),
            'order_cancelled'
        );
    }

    public function frontendUrl(string $path = ''): string
    {
        $base = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');
        $cleanPath = ltrim($path, '/');

        return $cleanPath === '' ? $base : "{$base}/{$cleanPath}";
    }

    private function sendSafely(string $email, object $mailable, string $context): void
    {
        $trimmedEmail = trim($email);
        if ($trimmedEmail === '' || ! filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $send = static function () use ($trimmedEmail, $mailable, $context): void {
            try {
                $brevoKey = trim((string) config('services.brevo.key', ''));

                if (! app()->runningUnitTests() && $brevoKey !== '' && $mailable instanceof Mailable) {
                    $fromAddress = trim((string) config('mail.from.address', 'no-reply@logicfood.local'));
                    $fromName = trim((string) config('mail.from.name', 'LogicFood'));
                    $subject = (string) ($mailable->envelope()->subject ?? 'LogicFood Notification');
                    $htmlContent = $mailable->render();

                    $response = Http::withHeaders([
                        'api-key' => $brevoKey,
                        'Accept' => 'application/json',
                    ])
                        ->timeout(10)
                        ->post('https://api.brevo.com/v3/smtp/email', [
                            'sender' => [
                                'name' => $fromName !== '' ? $fromName : 'LogicFood',
                                'email' => $fromAddress,
                            ],
                            'to' => [
                                ['email' => $trimmedEmail],
                            ],
                            'subject' => $subject,
                            'htmlContent' => $htmlContent,
                        ]);

                    if ($response->failed()) {
                        throw new RuntimeException('Brevo API error (' . $response->status() . '): ' . $response->body());
                    }

                    return;
                }

                Mail::to($trimmedEmail)->send($mailable);
            } catch (Throwable $e) {
                Log::warning("Failed to send {$context} email.", [
                    'email' => $trimmedEmail,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // Run synchronously during PHPUnit tests so Mail::fake() assertions observe it deterministically,
        // and defer via afterResponse in live HTTP requests so SMTP latency never slows down API responses.
        if (app()->runningUnitTests()) {
            $send();

            return;
        }

        dispatch($send)->afterResponse();
    }
}
