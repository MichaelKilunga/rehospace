<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Programme;
use App\Models\ProgrammeApplication;
use App\Models\ProgrammePayment;
use App\Models\Setting;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Programme admissions: an application arrives from RehoForms, staff accept (with the fee) or decline,
 * the applicant pays by their personal link, and paying admits them. Payment is confirmed with Snippe itself.
 */
class Programmes
{
    public function __construct(private Snippe $snippe, private Sms $sms) {}

    /** A RehoForms "registration.created" payload. Returns the application, or null when no open programme uses that form. */
    public function receive(array $payload): ?ProgrammeApplication
    {
        $slug = (string) data_get($payload, 'form.slug');
        $reg = (array) data_get($payload, 'registration', []);
        $ref = substr((string) ($reg['reference'] ?? ''), 0, 20);
        $programme = $slug !== '' ? Programme::where('form_slug', $slug)->first() : null;
        if (! $programme || $ref === '') {
            return null;
        }
        if ($existing = ProgrammeApplication::where('programme_id', $programme->id)->where('form_reference', $ref)->first()) {
            return $existing;   // RehoForms retries: once only
        }

        $phone = Phone::normalise((string) ($reg['phone'] ?? '')) ?: null;
        $answers = collect((array) ($reg['answers'] ?? []))->map(fn ($a) => [
            'label' => mb_substr(strip_tags((string) ($a['label'] ?? '')), 0, 200), 'value' => mb_substr(strip_tags((string) ($a['value'] ?? '')), 0, 2000),
        ])->filter(fn ($a) => $a['label'] !== '' && ! in_array($a['label'], ['', null], true))->values()->all();
        $subscriber = $phone ? Subscriber::firstOrCreate(['phone' => $phone], [
            'name' => mb_substr((string) ($reg['name'] ?? ''), 0, 80) ?: null, 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'source' => 'programme', 'confirmed_at' => now(),
        ]) : null;

        $app = ProgrammeApplication::create([
            'programme_id' => $programme->id, 'form_reference' => $ref, 'subscriber_id' => $subscriber?->id,
            'name' => mb_substr((string) ($reg['name'] ?? ''), 0, 190) ?: null, 'phone' => $phone,
            'email' => filter_var($reg['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null,
            'answers' => $answers, 'lang' => $subscriber?->lang === 'en' ? 'en' : 'sw', 'status' => 'pending',
        ]);
        AuditLog::record('programme.applied', 'application '.$app->id, ['programme' => $programme->slug]);
        if (Setting::enabled('programme_sms')) {
            $this->sms->owner('RehoSpace: new application for '.mb_substr($programme->title_en, 0, 40).' from '.($app->name ?: $app->phone).'. Review: rehospace.com/admin/programmes/'.$programme->id, 'prog-new-'.$app->id);
        }

        return $app;
    }

    public function accept(ProgrammeApplication $app, int $fee, ?int $by, ?string $note = null): void
    {
        $p = $app->programme;
        $app->update(['status' => 'accepted', 'fee_tzs' => $fee, 'note' => $note, 'accepted_at' => now(), 'decided_by' => $by,
            'pay_token' => $app->pay_token ?: Str::random(32), 'pay_until' => now()->addDays(max(1, $p->pay_days)), 'reminded_at' => null]);
        AuditLog::record('programme.accepted', 'application '.$app->id, ['fee' => $fee]);
        $sw = $app->lang !== 'en';
        if ($fee === 0) {
            $this->admit($app, null);

            return;
        }
        $this->text($app, $sw
            ? 'RehoSpace: hongera '.$this->first($app).'! Umekubaliwa '.$p->title_sw.'. Ada: '.StoreProduct::money($fee).'. Lipa kwa simu hadi '.$app->pay_until->timezone('Africa/Dar_es_Salaam')->format('d/m').' kuthibitisha nafasi yako: '.$app->payUrl()
            : 'RehoSpace: congratulations '.$this->first($app).'! You are accepted for '.$p->title_en.'. Fee: '.StoreProduct::money($fee).'. Pay by phone by '.$app->pay_until->timezone('Africa/Dar_es_Salaam')->format('d/m').' to confirm your place: '.$app->payUrl(),
            'prog-accept-'.$app->id.'-'.$app->accepted_at->timestamp);
    }

    public function decline(ProgrammeApplication $app, string $reason, ?int $by): void
    {
        $app->update(['status' => 'declined', 'note' => $reason, 'decided_by' => $by, 'pay_token' => null]);
        AuditLog::record('programme.declined', 'application '.$app->id);
        $p = $app->programme;
        $this->text($app, $app->lang !== 'en'
            ? 'RehoSpace: asante '.$this->first($app).' kwa kuomba '.$p->title_sw.'. Kwa sasa hatukuweza kukupa nafasi: '.$reason.' Tutakujulisha nafasi zijazo.'
            : 'RehoSpace: thank you '.$this->first($app).' for applying to '.$p->title_en.'. We could not offer you a place this time: '.$reason.' We will tell you about the next intake.',
            'prog-decline-'.$app->id);
    }

    public function checkout(ProgrammeApplication $app, string $phone): ProgrammePayment
    {
        if ($app->status !== 'accepted' || ! $app->fee_tzs) {
            throw new RuntimeException('not_payable');
        }
        $pay = ProgrammePayment::create(['reference' => 'RP'.strtoupper(bin2hex(random_bytes(7))), 'programme_application_id' => $app->id,
            'amount_tzs' => $app->fee_tzs, 'phone' => $phone, 'status' => 'pending']);
        try {
            $data = $this->snippe->push($app->fee_tzs, $phone, ['firstname' => mb_substr($app->name ?: 'Mwanafunzi', 0, 40), 'lastname' => 'RehoSpace', 'email' => $app->email ?: 'programmes@rehospace.com'],
                ['payment_reference' => $pay->reference, 'type' => 'hub_programme'], rtrim((string) config('site.url'), '/').'/webhooks/snippe');
        } catch (Throwable $e) {
            $pay->update(['status' => 'failed']);
            Log::warning("Programme payment {$pay->reference} could not start: ".$e->getMessage());
            throw new RuntimeException('payment_not_started');
        }
        $pay->update(['gateway_reference' => $data['reference'] ?? null, 'gateway_response' => $data]);

        return $pay;
    }

    public function sync(ProgrammePayment $pay): string
    {
        if ($pay->status !== 'pending' || ! $pay->gateway_reference) {
            return $pay->status;
        }
        try {
            $remote = $this->snippe->status($pay->gateway_reference);
        } catch (Throwable) {
            return $pay->status;
        }
        $outcome = Snippe::outcomeOf($remote);
        if (in_array($outcome, ['failed', 'expired'], true)) {
            ProgrammePayment::whereKey($pay->id)->where('status', 'pending')->update(['status' => $outcome, 'gateway_response' => json_encode($remote)]);
        }
        if ($outcome !== 'completed') {
            return $pay->fresh()->status;
        }
        $done = DB::transaction(function () use ($pay, $remote) {
            $pay = ProgrammePayment::whereKey($pay->id)->lockForUpdate()->first();
            if ($pay->status !== 'pending') {
                return false;
            }
            $paid = Snippe::amountOf($remote);
            if ($paid === null || $paid + 0.5 < $pay->amount_tzs) {
                $pay->update(['status' => 'amount_mismatch', 'gateway_response' => $remote]);

                return false;
            }
            $pay->update(['status' => 'completed', 'gateway_response' => $remote, 'completed_at' => now()]);

            return true;
        });
        if ($done) {
            $this->admit($pay->application()->first(), $pay);
        }

        return $pay->fresh()->status;
    }

    /** Paid (or free, or paid by hand): the place is theirs. A payment after a release still admits them; the owner is told if seats run over. */
    public function admit(ProgrammeApplication $app, ?ProgrammePayment $pay, ?string $handNote = null): void
    {
        $over = DB::transaction(function () use ($app) {
            $p = Programme::whereKey($app->programme_id)->lockForUpdate()->first();
            $fresh = ProgrammeApplication::whereKey($app->id)->lockForUpdate()->first();
            if ($fresh->status === 'admitted') {
                return null;
            }
            $fresh->update(['status' => 'admitted', 'admitted_at' => now()]);

            return $p->seats !== null && $p->admittedCount() > $p->seats;
        });
        if ($over === null) {
            return;
        }
        $app->refresh();
        $p = $app->programme;
        AuditLog::record('programme.admitted', 'application '.$app->id, ['payment' => $pay?->reference, 'by_hand' => $handNote]);
        $sw = $app->lang !== 'en';
        $join = trim((string) ($sw ? $p->joining_sw : $p->joining_en));
        $this->text($app, ($sw ? 'RehoSpace: karibu '.$p->title_sw.', '.$this->first($app).'! Nafasi yako imethibitishwa.' : 'RehoSpace: welcome to '.$p->title_en.', '.$this->first($app).'! Your place is confirmed.')
            .($pay ? ($sw ? ' Malipo '.$pay->reference.' yamepokelewa.' : ' Payment '.$pay->reference.' received.') : '').($join !== '' ? ' '.$join : ''), 'prog-admit-'.$app->id);
        if ($over) {
            $this->sms->owner('RehoSpace: '.$p->title_en.' now has more admitted than seats ('.$p->seats.'). Check /admin/programmes/'.$p->id, 'prog-over-'.$p->id.'-'.$app->id);
        }
        if ($pay && Setting::enabled('store_sale_sms')) {
            $this->sms->owner('RehoSpace: '.StoreProduct::money($pay->amount_tzs).' paid for '.mb_substr($p->title_en, 0, 40).' by '.($app->name ?: $app->phone).'.', 'prog-sale-'.$pay->reference);
        }
    }

    /** Hourly: remind accepted people 2 days before the pay deadline; release places not paid in time. */
    public function tick(): void
    {
        ProgrammeApplication::with('programme')->where('status', 'accepted')->whereNull('reminded_at')
            ->whereBetween('pay_until', [now()->addHour(), now()->addDays(2)])->get()
            ->each(function (ProgrammeApplication $app) {
                $app->update(['reminded_at' => now()]);
                $this->text($app, $app->lang !== 'en'
                    ? 'RehoSpace: kumbusho '.$this->first($app).', nafasi yako ya '.$app->programme->title_sw.' inakusubiri. Lipa kabla ya '.$app->pay_until->timezone('Africa/Dar_es_Salaam')->format('d/m H:i').': '.$app->payUrl()
                    : 'RehoSpace: reminder '.$this->first($app).', your place in '.$app->programme->title_en.' is waiting. Pay before '.$app->pay_until->timezone('Africa/Dar_es_Salaam')->format('d/m H:i').': '.$app->payUrl(),
                    'prog-remind-'.$app->id);
            });

        ProgrammeApplication::with('programme')->where('status', 'accepted')->where('pay_until', '<', now())->get()
            ->each(function (ProgrammeApplication $app) {
                if ($app->payments()->where('status', 'pending')->where('created_at', '>', now()->subHours(2))->exists()) {
                    return;   // a payment is still going through
                }
                $app->update(['status' => 'released']);
                AuditLog::record('programme.released', 'application '.$app->id);
                $this->text($app, $app->lang !== 'en'
                    ? 'RehoSpace: muda wa kulipia nafasi ya '.$app->programme->title_sw.' umeisha, kwa hiyo nafasi imetolewa. Ukihitaji bado, tuandikie.'
                    : 'RehoSpace: the time to pay for your place in '.$app->programme->title_en.' has passed, so the place was released. Message us if you still want it.',
                    'prog-release-'.$app->id);
            });
    }

    private function text(ProgrammeApplication $app, string $message, string $ref): void
    {
        if ($app->phone) {
            $this->sms->send($app->phone, $message, $ref);
        }
    }

    private function first(ProgrammeApplication $app): string
    {
        return trim(strtok((string) $app->name, ' ') ?: '') ?: ($app->lang !== 'en' ? 'mwanafunzi' : 'there');
    }
}
