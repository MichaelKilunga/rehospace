<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Programme;
use App\Models\ProgrammeApplication;
use App\Models\ProgrammePayment;
use App\Models\Setting;
use App\Services\Programmes;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Programmes admin: intakes, the RehoForms link, and reviewing applications (accept with a fee, decline, admit). */
class ProgrammesAdminController extends Controller
{
    public const STATUSES = ['pending' => 'Waiting for review', 'accepted' => 'Accepted, not paid', 'admitted' => 'Admitted', 'declined' => 'Declined', 'released' => 'Released (did not pay)'];

    public function index()
    {
        return view('admin.programmes', [
            'on' => Setting::enabled('programmes'),
            'programmes' => Programme::latest('id')->get()->each(function ($p) {
                $p->setAttribute('counts', $p->applications()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all());
            }),
            'secret' => Access::isOwner() ? (string) Setting::get('programmes.webhook_secret', '') : null,
            'hook' => rtrim((string) config('site.url'), '/').'/api/programmes/applications',
            'canEdit' => Access::can('programmes', 'edit'),
        ]);
    }

    /** Owner: the secret PushSMS signs registrations with (paste it into each programme form's webhook settings). */
    public function secret()
    {
        Setting::put('programmes.webhook_secret', Str::random(48));
        AuditLog::record('programmes.webhook_secret_changed');

        return back()->with('status', 'New secret made. Paste it into the webhook settings of every programme form in PushSMS; the old one stops working now.');
    }

    public function create()
    {
        return view('admin.programme-form', ['p' => new Programme(['type' => 'ipt', 'mode' => 'morogoro', 'pay_days' => 7, 'status' => 'draft'])]);
    }

    public function edit(Programme $programme)
    {
        return view('admin.programme-form', ['p' => $programme]);
    }

    public function store(Request $request)
    {
        $p = new Programme;
        $this->save($request, $p);
        AuditLog::record('programme.added', $p->slug);

        return redirect('/admin/programmes/'.$p->id)->with('status', 'Programme saved.');
    }

    public function update(Request $request, Programme $programme)
    {
        $this->save($request, $programme);
        AuditLog::record('programme.updated', $programme->slug, ['status' => $programme->status]);

        return redirect('/admin/programmes/'.$programme->id)->with('status', 'Saved.');
    }

    public function show(Request $request, Programme $programme)
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? $request->query('status') : null;
        $apps = $programme->applications()->with(['payments', 'decider'])->latest('id')->when($status, fn ($q) => $q->where('status', $status));

        return view('admin.programme', [
            'p' => $programme, 'apps' => $apps->paginate(25)->withQueryString(), 'status' => $status,
            'counts' => $programme->applications()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'canEdit' => Access::can('programmes', 'edit'),
        ]);
    }

    public function accept(Request $request, ProgrammeApplication $application, Programmes $programmes)
    {
        abort_unless(in_array($application->status, ['pending', 'released', 'declined'], true), 422);
        $data = $request->validate(['fee' => 'required|integer|min:0|max:10000000', 'note' => 'nullable|string|max:300']);
        $programmes->accept($application, (int) $data['fee'], auth()->id(), $data['note'] ?? null);

        return back()->with('status', $data['fee'] > 0 ? 'Accepted. They got an SMS with their payment link.' : 'Accepted with no fee: admitted, and they got an SMS.');
    }

    public function decline(Request $request, ProgrammeApplication $application, Programmes $programmes)
    {
        abort_unless(in_array($application->status, ['pending', 'accepted'], true), 422);
        $data = $request->validate(['reason' => 'required|string|max:200']);
        $programmes->decline($application, $data['reason'], auth()->id());

        return back()->with('status', 'Declined. They got an SMS with the reason.');
    }

    /** Paid at the office or by bank: record it and admit. */
    public function admit(Request $request, ProgrammeApplication $application, Programmes $programmes)
    {
        abort_unless(in_array($application->status, ['accepted', 'released'], true), 422);
        $data = $request->validate(['note' => 'required|string|max:200']);
        ProgrammePayment::create(['reference' => 'RP'.strtoupper(bin2hex(random_bytes(7))), 'programme_application_id' => $application->id,
            'amount_tzs' => (int) $application->fee_tzs, 'phone' => (string) $application->phone, 'status' => 'completed', 'completed_at' => now(), 'note' => $data['note']]);
        $programmes->admit($application, null, $data['note']);

        return back()->with('status', 'Admitted. They got an SMS.');
    }

    public function check(ProgrammePayment $payment, Programmes $programmes)
    {
        return back()->with('status', 'Checked with Snippe: '.$programmes->sync($payment).'.');
    }

    public function export(Programme $programme)
    {
        $apps = $programme->applications()->orderBy('id')->get();
        $labels = $apps->flatMap(fn ($a) => collect($a->answers)->pluck('label'))->unique()->values();
        AuditLog::record('programme.exported', $programme->slug);

        return response()->streamDownload(function () use ($apps, $labels) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['Reference', 'Name', 'Phone', 'Email', 'Status', 'Fee', 'Applied'], $labels->all()));
            foreach ($apps as $a) {
                $byLabel = collect($a->answers)->pluck('value', 'label');
                $row = [$a->form_reference, $a->name, $a->phone, $a->email, $a->status, $a->fee_tzs, $a->created_at->timezone('Africa/Dar_es_Salaam')->format('Y-m-d H:i')];
                foreach ($labels as $l) {
                    $row[] = $byLabel[$l] ?? '';
                }
                // Cells starting with = + - @ are made safe for spreadsheets.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $programme->slug.'-applications.csv', ['Content-Type' => 'text/csv']);
    }

    private function save(Request $request, Programme $p): void
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Programme::TYPES))],
            'title_sw' => 'required|string|max:160', 'title_en' => 'required|string|max:160',
            'slug' => ['nullable', 'regex:/^[a-z0-9-]+$/', 'max:80', Rule::unique('programmes', 'slug')->ignore($p->id)],
            'summary_sw' => 'nullable|string|max:300', 'summary_en' => 'nullable|string|max:300',
            'body_sw' => 'nullable|string|max:10000', 'body_en' => 'nullable|string|max:10000',
            'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'apply_by' => 'nullable|date',
            'seats' => 'nullable|integer|min:1|max:5000', 'fee_tzs' => 'required|integer|min:0|max:10000000',
            'mode' => ['required', Rule::in(array_keys(Programme::MODES))],
            'form_url' => ['nullable', 'url', 'max:190', 'regex:#/f/[a-z0-9]{6}#'],
            'pay_days' => 'required|integer|min:1|max:60',
            'joining_sw' => 'nullable|string|max:300', 'joining_en' => 'nullable|string|max:300',
            'status' => ['required', Rule::in(['draft', 'open', 'closed'])],
        ], ['form_url.regex' => 'Paste the RehoForms link, like https://pushsms.rehospace.com/f/abc123.']);
        $slugFromForm = Programme::slugFromUrl($data['form_url'] ?? null);
        if ($slugFromForm && Programme::where('form_slug', $slugFromForm)->where('id', '!=', $p->id)->exists()) {
            abort(422, 'Another programme already uses that RehoForms form.');
        }
        $p->fill(collect($data)->except('slug')->all());
        $p->slug = ($data['slug'] ?? null) ?: ($p->slug ?: Str::slug($data['title_en']).'-'.Str::lower(Str::random(4)));
        $p->form_slug = $slugFromForm;
        if ($p->status === 'open' && ! $p->form_url) {
            $p->status = 'draft';
            session()->flash('error', 'Add the RehoForms link before opening applications.');
        }
        $p->save();
    }
}
