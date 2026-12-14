<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

/** Everything changed in the admin and by the poster, newest first. */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $q = AuditLog::with('user')->latest('id');
        if (preg_match('/^[a-z_]+$/', (string) $request->query('kind'))) {
            $q->where('action', 'like', $request->query('kind').'.%');
        }

        return view('admin.audit', [
            'logs' => $q->paginate(50)->withQueryString(),
            'kinds' => AuditLog::query()->selectRaw('action')->distinct()->pluck('action')
                ->map(fn ($a) => explode('.', $a)[0])->unique()->sort()->values(),
        ]);
    }
}
