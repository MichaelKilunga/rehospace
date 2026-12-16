<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\SitePage;

/** Free tools for small businesses, no sign-in (switch "tools"). The sums run on the visitor's phone: public/js/tools.js. */
class ToolsController extends Controller
{
    public function index(string $lang)
    {
        abort_unless(Setting::enabled('tools'), 404);
        $sw = $lang === 'sw';

        return SitePage::response($lang, $sw ? 'zana' : 'tools',
            $sw ? 'Zana za Bure kwa Biashara Yako: Faida, Risiti, Kodi, Ada, SMS | RehoSpace' : 'Free Business Tools for Tanzania and East Africa | RehoSpace',
            $sw ? 'Kokotoa faida, tengeneza risiti, kadiria kodi ya makadirio, gawa ada kwa awamu na hesabu SMS. Bure, bila kujisajili, kwenye simu yoyote.' : 'Work out profit, make a receipt, estimate presumptive tax, split school fees and count SMS. Free, no sign-up, on any phone.',
            view('hub.tools', ['sw' => $sw, 'lang' => $lang, 'tools' => config('tools.tools')])->render(), ['en' => '/tools', 'sw' => '/sw/zana']);
    }

    public function show(string $lang, string $slug)
    {
        abort_unless(Setting::enabled('tools'), 404);
        $sw = $lang === 'sw';
        $kind = collect(config('tools.tools'))->search(fn ($t) => $t[$sw ? 1 : 0] === $slug);
        abort_if($kind === false, 404);
        $tool = config('tools.tools')[$kind];
        $t = $tool[$lang];

        return SitePage::response($lang, ($sw ? 'zana/' : 'tools/').$slug, $t['title'].' | RehoSpace', $t['desc'], view('hub.tool', [
            'sw' => $sw, 'lang' => $lang, 'kind' => $kind, 'tool' => $tool, 't' => $t, 'others' => collect(config('tools.tools'))->except($kind)->take(3),
            'text' => $t['text'] + ['made' => $sw ? 'Imetengenezwa bure kwenye' : 'Made free at',
                'months' => $sw ? ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ago', 'Sep', 'Okt', 'Nov', 'Des'] : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']],
        ])->render(), ['en' => '/tools/'.$tool[0], 'sw' => '/sw/zana/'.$tool[1]]);
    }
}
