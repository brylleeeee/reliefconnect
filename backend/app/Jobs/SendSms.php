<?php

namespace App\Jobs;

use App\Services\SmsGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One text message, sent by the queue worker so a slow gateway never delays the web page. */
class SendSms implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function backoff(): array
    {
        return [30, 120];
    }

    public function __construct(public string $number, public string $message) {}

    public function handle(SmsGateway $sms): void
    {
        $sms->send($this->number, $this->message);
    }
}
