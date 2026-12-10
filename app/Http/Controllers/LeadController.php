<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Phone;
use Illuminate\Http\Request;

/** "Acha namba, tukupigie" on articles and share pages, and the contact form. */
class LeadController extends Controller
{
    public function store(Request $request, Sms $sms)
    {
        $sw = $request->input('lang') !== 'en';
        if ($request->filled('website')) {
            return $this->done($request, $sw);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'business' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'product' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:1000'],
            'ref' => ['nullable', 'string', 'max:16'],
            'source' => ['nullable', 'in:blog,share,contact'],
        ], ['phone.required' => $sw ? 'Andika namba yako ya simu.' : 'Enter your phone number.']);

        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.'])->withFragment('lead');
        }

        $ref = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['ref'] ?? '')), 0, 16)) ?: null;
        $lead = Lead::create([
            'source' => $data['source'] ?? 'blog',
            'name' => $data['name'] ?? null,
            'business' => $data['business'] ?? null,
            'phone' => $phone,
            'product' => $data['product'] ?? null,
            'message' => $data['message'] ?? null,
            'ref' => $ref,
        ]);

        if (Setting::enabled('leads_sms')) {
            $line = "Lead mpya ({$lead->source}".($ref ? " $ref" : '')."): ".trim(($lead->name ?? '').' '.($lead->business ?? ''))." $phone".($lead->product ? " - {$lead->product}" : '');
            dispatch(fn () => $sms->owner($line, 'lead-'.$lead->id))->afterResponse();
        }

        return $this->done($request, $sw);
    }

    private function done(Request $request, bool $sw)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('lead_ok', $sw ? 'Asante! Tutakupigia hivi karibuni.' : 'Thank you! We will call you soon.')->withFragment('lead');
    }
}
