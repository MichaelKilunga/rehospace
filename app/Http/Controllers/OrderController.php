<?php

namespace App\Http\Controllers;

use App\Models\ClientOrder;
use App\Models\Kit;
use App\Models\Setting;
use App\Services\ClientOrders;
use App\Services\Snippe;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/** The client's personal payment page (switch "client_orders") and the kits page (switch "kits", no prices). */
class OrderController extends Controller
{
    public function show(string $lang, string $token)
    {
        $o = $this->find($token);
        $sw = $lang === 'sw';

        return $this->page($lang, 'order/'.$token, $sw ? 'Malipo | RehoSpace' : 'Payment | RehoSpace', '', view('hub.order', ['sw' => $sw, 'o' => $o,
            'payment' => $o->payments()->where('status', 'pending')->latest('id')->first(),
            'receipt' => $o->payments()->where('status', 'completed')->oldest('id')->first(),
            'payReady' => app(Snippe::class)->configured()])->render())->header('X-Robots-Tag', 'noindex');
    }

    public function pay(Request $request, string $lang, string $token, ClientOrders $orders)
    {
        $o = $this->find($token);
        $sw = $lang === 'sw';
        $back = redirect(($sw ? '/sw' : '').'/order/'.$token);
        if ($o->status !== 'sent') {
            return $back;
        }
        $phone = Phone::normalise((string) $request->input('phone'));
        if (! $phone) {
            return $back->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if (RateLimiter::tooManyAttempts('order-pay:'.$o->id, 6)) {
            return $back->with('error', $sw ? 'Umejaribu mara nyingi. Subiri dakika chache.' : 'Too many tries. Wait a few minutes.');
        }
        RateLimiter::hit('order-pay:'.$o->id, 900);
        try {
            $orders->checkout($o, $phone);
        } catch (RuntimeException) {
            return $back->withInput()->with('error', $sw ? 'Malipo hayakuanza. Hakikisha namba ni sahihi na ujaribu tena.' : 'The payment did not start. Check the number and try again.');
        }

        return $back;
    }

    public function status(string $token, ClientOrders $orders)
    {
        $o = $this->find($token);
        $pay = $o->payments()->latest('id')->first();
        $status = $pay ? $orders->sync($pay) : 'none';

        return response()->json(['status' => $status, 'paid' => in_array($o->fresh()->status, ['paid', 'delivered'], true)]);
    }

    public function kits(string $lang)
    {
        abort_unless(Setting::enabled('kits'), 404);
        $sw = $lang === 'sw';

        return $this->page($lang, 'kits', $sw ? 'Kompyuta, Printer na Scanner Vikiwa na Mfumo | RehoSpace' : 'Computers, Printers and Scanners with the System Installed | RehoSpace',
            $sw ? 'Vifaa vya duka na duka la dawa vikiwa tayari na RehoPOS au PillPointOne. Tunafunga na kukufundisha.' : 'Shop and pharmacy equipment with RehoPOS or PillPointOne already installed. We set it up and train you.',
            view('hub.kits', ['sw' => $sw, 'kits' => Kit::where('active', true)->orderBy('sort')->orderBy('id')->get()])->render());
    }

    private function find(string $token): ClientOrder
    {
        abort_unless(Setting::enabled('client_orders'), 404);

        return ClientOrder::where('pay_token', $token)->where('status', '!=', 'draft')->firstOrFail();
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}
