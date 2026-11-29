<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends text messages through the third-party SMS gateway (Semaphore).
 * With SMS_DRIVER=log, or when no API key is set, the message is only written to the log,
 * so the rest of the system keeps working without a gateway account.
 */
class SmsGateway
{
    /** 09171234567, +639171234567 or 639171234567 -> 09171234567. Null if it is not a PH mobile number. */
    public static function normalize(?string $number): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number);
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }

        return preg_match('/^09\d{9}$/', $digits) ? $digits : null;
    }

    /** True when the gateway accepted the message (or it was logged). Throws on a server error so the queue retries. */
    public function send(string $number, string $message): bool
    {
        $number = self::normalize($number);
        if (! $number) {
            return false;
        }

        $key = config('services.sms.semaphore_key');
        if (config('services.sms.driver') !== 'semaphore' || ! $key) {
            Log::info("[SMS to {$number}] {$message}");

            return true;
        }

        $payload = ['apikey' => $key, 'number' => $number, 'message' => $message];
        if ($sender = config('services.sms.sender_name')) {
            $payload['sendername'] = $sender;
        }

        $res = Http::asForm()->timeout(20)->post(config('services.sms.semaphore_url'), $payload);

        if ($res->serverError() || $res->status() === 429) {
            $res->throw(); // retried by the queue
        }
        if (! $res->successful()) {
            Log::warning("SMS to {$number} was refused by the gateway: ".$res->body());

            return false;
        }

        return true;
    }
}
