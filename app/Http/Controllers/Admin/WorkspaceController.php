<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WorkspaceAccount;
use App\Models\WorkspacePost;
use App\Services\TikTok;
use Illuminate\Http\Request;

/**
 * RehoSpace Workspace in the admin: customers' connected social accounts and their posts.
 * View: the lists. Edit: cancel a scheduled post, disconnect an account.
 */
class WorkspaceController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status');

        return view('admin.workspace', [
            'accounts' => WorkspaceAccount::with('customer')->latest()->limit(200)->get(),
            'posts' => WorkspacePost::with(['customer', 'account'])
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->latest('publish_at')->paginate(50)->withQueryString(),
            'status' => $status,
            'counts' => WorkspacePost::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function cancel(WorkspacePost $post)
    {
        if ($post->status !== 'scheduled') {
            return back()->with('error', 'Only a scheduled post can be cancelled.');
        }
        $post->update(['status' => 'cancelled', 'error' => 'Cancelled by RehoSpace staff.']);
        AuditLog::record('workspace.post_cancelled_by_staff', 'customer '.$post->customer_id, ['post' => $post->id]);

        return back()->with('status', 'Post cancelled.');
    }

    public function disconnect(WorkspaceAccount $account, TikTok $tiktok)
    {
        WorkspacePost::where('workspace_account_id', $account->id)->where('status', 'scheduled')->update(['status' => 'cancelled', 'error' => 'The account was disconnected by RehoSpace staff.']);
        $tiktok->disconnect($account);
        AuditLog::record('workspace.disconnected_by_staff', 'customer '.$account->customer_id, ['platform' => $account->platform]);

        return back()->with('status', 'Account disconnected.');
    }
}
