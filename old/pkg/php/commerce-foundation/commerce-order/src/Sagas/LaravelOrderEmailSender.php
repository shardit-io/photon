<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Illuminate\Support\Facades\Mail;

final class LaravelOrderEmailSender implements OrderEmailSender
{
    public function send(OrderSagaPayload $order, string $to, string $subject, string $body): void
    {
        Mail::raw($body, static function ($message) use ($to, $subject): void {
            $message->to($to)->subject($subject);
        });
    }
}
