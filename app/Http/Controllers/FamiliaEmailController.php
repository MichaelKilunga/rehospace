<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Subscriber;
use App\Services\FamiliaMail;
use App\Support\SitePage;

/**
 * The confirm and stop links inside Familia emails. Opening a link only shows a button, because mail
 * programs open links by themselves; the POST does the work. Stop links work whatever the switches say,
 * and the same address receives the one-click stop that Gmail and others send.
 */
class FamiliaEmailController extends Controller
{
    public function confirmForm(string $lang, int $id, int $exp, string $sig)
    {
        $s = $this->find('confirm', $id, $sig, $exp);

        return $s && $s->isActive() && $exp >= now()->timestamp ? $this->page($lang, 'confirm', $s->email_ok) : $this->page($lang, 'expired', true, 410);
    }

    public function confirm(string $lang, int $id, int $exp, string $sig)
    {
        $s = $this->find('confirm', $id, $sig, $exp);
        if (! $s || $exp < now()->timestamp || ! $s->isActive()) {
            return $this->page($lang, 'expired', true, 410);
        }
        if (! $s->email_ok) {
            $s->update(['email_ok' => true, 'email_confirmed_at' => now()]);
            AuditLog::record('subscriber.email_confirmed', 'subscriber '.$s->id);
        }

        return $this->page($lang, 'confirm', true);
    }

    public function stopForm(string $lang, int $id, string $sig)
    {
        $s = $this->find('stop', $id, $sig);

        return $s ? $this->page($lang, 'stop', ! $s->email_ok) : $this->page($lang, 'expired', true, 410);
    }

    public function stop(string $lang, int $id, string $sig)
    {
        $s = $this->find('stop', $id, $sig);
        if (! $s) {
            return $this->page($lang, 'expired', true, 410);
        }
        // The address may be on more than one phone number: stop it everywhere.
        $n = Subscriber::where('email', $s->email)->where('email_ok', true)->update(['email_ok' => false, 'email_confirm_sent_at' => now()]);
        if ($n > 0) {
            AuditLog::record('subscriber.email_stopped', 'subscriber '.$s->id);
        }

        return $this->page($lang, 'stop', true);
    }

    private function find(string $purpose, int $id, string $sig, int $exp = 0): ?Subscriber
    {
        $s = Subscriber::find($id);

        return $s && $s->email && hash_equals(FamiliaMail::sign($purpose, $s, $exp), $sig) ? $s : null;
    }

    private function page(string $lang, string $kind, bool $done, int $status = 200)
    {
        $sw = $lang === 'sw';
        $body = view('hub.familia-email', compact('sw', 'kind', 'done'))->render();

        return response(SitePage::wrap($lang, 'familia', $sw ? 'Barua pepe za RehoSpace' : 'RehoSpace emails', $sw ? 'Dhibiti barua pepe unazopokea.' : 'Manage the emails you get.', $body), $status)
            ->header('Content-Type', 'text/html; charset=utf-8')->header('X-Robots-Tag', 'noindex');
    }
}
