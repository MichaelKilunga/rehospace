<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Visitors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What public/js/visit.js reports. Kept out of the "web" group on purpose: these requests run beside
 * form posts, and must never write the visitor's session. Always answers 204, so it can't break a page.
 */
class VisitController extends Controller
{
    public function open(Request $request)
    {
        return $this->take($request, ['page' => ['required', 'string', 'max:120', 'regex:#^/[A-Za-z0-9/_{}?.-]*$#'],
            'post' => ['nullable', 'string', 'max:16'], 'via' => ['nullable', 'string', 'max:24'], 'from' => ['nullable', 'string', 'max:500'], 'auto' => ['nullable', 'in:1']],
            fn ($d) => empty($d['auto']) ? Visitors::open($request, $d) : Visitors::robot($request, 'Automated browser'));
    }

    public function time(Request $request)
    {
        return $this->take($request, ['s' => ['required', 'integer', 'min:0', 'max:86400'], 'a' => ['nullable', 'in:whatsapp,call'], 'h' => ['nullable', 'in:1']],
            fn ($d) => Visitors::time($d));
    }

    private function take(Request $request, array $rules, \Closure $do)
    {
        if (Visitors::counts($request)) {
            $v = Validator::make($request->all(), ['k' => ['required', 'string', 'regex:/^[a-z0-9]{16,24}$/']] + $rules);
            if ($v->passes()) {
                rescue(fn () => $do($v->validated()));
            }
        }

        return response()->noContent();
    }
}
