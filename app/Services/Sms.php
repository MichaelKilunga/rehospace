<?php

namespace App\Services;

use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Every SMS the hub sends goes through our own PushSMS API. */
class Sms
{
    /** @return bool true when PushSMS accepted the message */
    public function send(string $to, string $message, ?string $reference = null): bool
    {
        $phone = Phone::normalise($to);
        $key = (string) config('hub.pushsms.key');
        if (! $phone || $key === '') {
            Log::warning('hub sms not sent', ['reason' => $phone ? 'no_api_key' : 'bad_phone', 'reference' => $reference]);

            return false;
        }

        try {
            $res = Http::timeout(20)->acceptJson()
                ->withHeaders(['X-API-KEY' => $key, 'X-Client-App' => 'rehospace-hub'])
                ->post(config('hub.pushsms.url'), array_filter([
                    'to' => $phone,
                    'message' => $message,
                    'sender_id' => config('hub.pushsms.sender'),
                    'reference' => $reference,
                ]));
        } catch (\Throwable $e) {
            Log::warning('hub sms failed', ['error' => $e->getMessage(), 'reference' => $reference]);

            return false;
        }

        if (! $res->successful()) {
            Log::warning('hub sms refused', ['status' => $res->status(), 'body' => substr($res->body(), 0, 300), 'reference' => $reference]);
        }

        return $res->successful();
    }

    public function owner(string $message, ?string $reference = null): bool
    {
        $owner = (string) config('hub.owner_phone');

        return $owner !== '' && $this->send($owner, $message, $reference);
    }
}
