<?php

namespace App\Services;

use App\Models\CampaignMessage;
use App\Models\Setting;
use App\Models\Subscriber;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Email to Familia members, through the server's own mail program (signed for rehospace.com).
 * Links are signed for one person and one address, so nothing secret is stored and a link
 * stops working if the address changes. Every message has a one-click stop link.
 */
class FamiliaMail
{
    private const CONFIRM_DAYS = 7;

    public static function enabled(): bool
    {
        return Setting::enabled('subscribers') && Setting::enabled('subscriber_email');
    }

    /** "Is this really your email?" The text holds nothing the visitor typed. */
    public function sendConfirm(Subscriber $s): bool
    {
        $sw = $s->lang !== 'en';
        $exp = now()->addDays(self::CONFIRM_DAYS)->timestamp;
        $url = $this->site($s->lang)."/familia/email/confirm/{$s->id}/$exp/".self::sign('confirm', $s, $exp);

        return $this->deliver($s->email, $sw ? 'Thibitisha barua pepe yako | RehoSpace' : 'Confirm your email | RehoSpace', [
            'sw' => $sw,
            'html' => $sw
                ? '<p>Habari,</p><p>Barua pepe hii imewekwa kwenye Familia ya RehoSpace. Bonyeza hapa chini uanze kupokea habari zetu kwa barua pepe.</p>'
                : '<p>Hello,</p><p>This email address was added to the RehoSpace Family. Press the button below to start getting our news by email.</p>',
            'plain' => ($sw ? "Habari,\n\nBarua pepe hii imewekwa kwenye Familia ya RehoSpace. Fungua kiungo hiki uanze kupokea habari zetu kwa barua pepe:\n"
                : "Hello,\n\nThis email address was added to the RehoSpace Family. Open this link to start getting our news by email:\n").$url,
            'button' => ['url' => $url, 'label' => $sw ? 'Thibitisha barua pepe' : 'Confirm my email'],
            'footer' => $sw ? 'Kama si wewe uliyeiweka, puuza ujumbe huu. Hatutakutumia habari zetu.' : 'If this was not you, ignore this message. We will not send you our news.',
            'stop' => null,
        ]);
    }

    public function sendCampaign(CampaignMessage $m, Subscriber $s): bool
    {
        $stop = $this->stopUrl($s);

        return $this->deliver($s->email, $m->email_subject, $this->content($m, $s->lang, $stop), $stop);
    }

    /** A copy for the person writing it. Its stop link goes to the ordinary stop page. */
    public function sendTest(CampaignMessage $m, string $to): bool
    {
        $lang = $m->lang === 'en' ? 'en' : 'sw';

        return $this->deliver($to, '[Test] '.$m->email_subject, $this->content($m, $lang, $this->site($lang).'/stop'));
    }

    private function content(CampaignMessage $m, string $lang, string $stop): array
    {
        $sw = $lang !== 'en';

        return [
            'sw' => $sw, 'html' => self::html((string) $m->email_body), 'plain' => trim((string) $m->email_body), 'button' => null,
            'footer' => $sw ? 'Umepokea barua pepe hii kwa sababu umejiunga na Familia ya RehoSpace.' : 'You got this email because you joined the RehoSpace Family.',
            'stop' => $stop,
        ];
    }

    public static function html(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    public function stopUrl(Subscriber $s): string
    {
        return $this->site($s->lang)."/familia/email/stop/{$s->id}/".self::sign('stop', $s);
    }

    public static function sign(string $purpose, Subscriber $s, int $exp = 0): string
    {
        return hash_hmac('sha256', "familia-mail|$purpose|{$s->id}|".mb_strtolower((string) $s->email)."|$exp", (string) config('app.key'));
    }

    /** Confirmation links waiting to go out (after a join). Capped per address and per hour. */
    public function sendWaitingConfirms(): int
    {
        $sent = 0;
        $waiting = Subscriber::active()->whereNotNull('email')->where('email_ok', false)->whereNull('email_confirm_sent_at')->orderBy('id')->limit(20)->get();
        foreach ($waiting as $s) {
            if (RateLimiter::tooManyAttempts('familia-mail-all', (int) config('hub.mail.confirms_per_hour'))) {
                break;   // the rest go out next hour
            }
            // Claim it first, so two runs never send the same link.
            if (Subscriber::whereKey($s->id)->whereNull('email_confirm_sent_at')->update(['email_confirm_sent_at' => now()]) === 0) {
                continue;
            }
            $address = 'familia-mail:'.hash('sha256', $s->email);
            if (RateLimiter::tooManyAttempts($address, 3)) {
                continue;   // this address was asked enough today
            }
            RateLimiter::hit($address, 86400);
            RateLimiter::hit('familia-mail-all', 3600);
            $sent += $this->sendConfirm($s) ? 1 : 0;
        }

        return $sent;
    }

    private function deliver(string $to, string $subject, array $data, ?string $oneClickStop = null): bool
    {
        try {
            Mail::mailer(config('hub.mail.mailer'))->send(['html' => 'mail.familia', 'text' => 'mail.familia-text'], $data, function (Message $mail) use ($to, $subject, $oneClickStop) {
                $mail->to($to)->subject($subject)
                    ->from(config('hub.mail.from'), config('hub.mail.name'))
                    ->replyTo(config('hub.mail.reply_to'), config('hub.mail.name'));
                if ($oneClickStop) {
                    $mail->getHeaders()->addTextHeader('List-Unsubscribe', "<$oneClickStop>");
                    $mail->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                }
            });

            return true;
        } catch (\Throwable $e) {
            Log::error('Familia email not sent: '.mb_substr($e->getMessage(), 0, 300));

            return false;
        }
    }

    private function site(string $lang): string
    {
        return rtrim((string) config('site.url'), '/').($lang === 'en' ? '' : '/sw');
    }
}
