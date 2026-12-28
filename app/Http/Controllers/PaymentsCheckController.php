<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\PaymentRules;
use App\Support\SitePage;
use Illuminate\Http\Request;

/** /malipo-kidijitali: what GN 158C says and a three-tap check (switch "payments_campaign"). Works without JavaScript. */
class PaymentsCheckController extends Controller
{
    public function show(Request $request, string $lang)
    {
        abort_unless(Setting::enabled('payments_campaign'), 404);
        $sw = $lang === 'sw';
        $pick = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : '';
        $kind = $pick('kwa');
        $kind = isset(PaymentRules::KINDS[$kind]) ? $kind : null;

        $title = $sw ? 'Malipo ya Kidijitali Tanzania: Je, Yanakuhusu? (GN 158C) | RehoSpace'
            : 'Mandatory Digital Payments in Tanzania (GN 158C): Do They Apply to You? | RehoSpace';
        $desc = $sw ? 'Tangazo la Serikali Na. 158C linataka ada za shule, hoteli, migahawa, kodi za nyumba na malipo mengine yapokelewe kidijitali. Angalia kama linakuhusu na cha kufanya.'
            : 'Government Notice 158C requires school fees, hotels, restaurants, rent and other payments to be electronic. Check whether it applies to you and what to do.';

        $answer = PaymentRules::answer($kind, $pick('ni'));
        if ($answer && $kind === 'kodi' && Setting::enabled('pango')) {
            $answer['offer'] = 'rent';
        }

        $res = SitePage::response($lang, $sw ? 'malipo-kidijitali' : 'digital-payments', $title, $desc, view('hub.payments-check', [
            'sw' => $sw,
            'kind' => $kind,
            'answer' => $answer,
            'late' => now('Africa/Dar_es_Salaam')->toDateString() > PaymentRules::DEADLINE,
        ])->render(), ['en' => '/digital-payments', 'sw' => '/sw/malipo-kidijitali']);

        // The answers are the same page to search engines.
        return $kind ? $res->header('X-Robots-Tag', 'noindex, follow') : $res;
    }
}
