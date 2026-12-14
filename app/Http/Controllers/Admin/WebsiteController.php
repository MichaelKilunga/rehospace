<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\SitePageVersion;
use App\Services\SiteEditor;
use App\Support\Access;
use App\Support\SitePage;
use Illuminate\Http\Request;

/** Website editor: each public page's HTML (and the shared header/footer), with drafts, a safe preview, history and restore. */
class WebsiteController extends Controller
{
    public function index()
    {
        $live = SitePageVersion::where('status', 'published')->with('user')->get()->keyBy(fn ($v) => $v->lang.'/'.$v->page);
        $drafts = SitePageVersion::where('status', 'draft')->get()->keyBy(fn ($v) => $v->lang.'/'.$v->page);
        $hidden = collect(Setting::query()->where('key', 'like', 'site.hidden.%')->pluck('value', 'key'))->filter()->keys()
            ->map(fn ($k) => str_replace('.', '/', substr($k, 12)))->all();

        return view('admin.website', ['items' => SiteEditor::items('en'), 'swItems' => SiteEditor::items('sw'), 'live' => $live, 'drafts' => $drafts,
            'hidden' => $hidden, 'canEdit' => Access::can('website', 'edit')]);
    }

    public function edit(string $lang, string $page)
    {
        abort_unless(SiteEditor::valid($lang, $page), 404);
        $live = SitePageVersion::live($lang, $page);
        $draft = SitePageVersion::draft($lang, $page);
        $meta = str_starts_with($page, '_') ? null : config("site.pages.$lang.$page");

        return view('admin.website-edit', [
            'lang' => $lang, 'page' => $page, 'label' => SiteEditor::items($lang)[$page], 'live' => $live, 'draft' => $draft,
            'html' => $draft?->html ?? SitePage::current($lang, $page),
            'title' => $draft?->title ?? $live?->title ?? ($meta ? html_entity_decode($meta[0]) : null),
            'description' => $draft?->description ?? $live?->description ?? ($meta ? html_entity_decode($meta[1]) : null),
            'isPage' => (bool) $meta, 'hidden' => SitePage::hidden($lang, $page), 'canHide' => $meta && ! in_array($page, ['index', '404'], true),
            'history' => SitePageVersion::where('lang', $lang)->where('page', $page)->where('status', '!=', 'draft')->with('user')->latest('id')->limit(40)->get(),
            'canEdit' => Access::can('website', 'edit'), 'publicUrl' => $this->publicUrl($lang, $page),
        ]);
    }

    public function save(Request $request, string $lang, string $page, SiteEditor $editor)
    {
        abort_unless(SiteEditor::valid($lang, $page), 404);
        $data = $request->validate([
            'html' => 'required|string|max:500000', 'title' => 'nullable|string|max:250', 'description' => 'nullable|string|max:400',
            'note' => 'nullable|string|max:200', 'action' => 'required|in:draft,publish', 'accept_warnings' => 'nullable|boolean',
        ]);
        $html = str_replace("\r\n", "\n", $data['html']);
        $draft = SitePageVersion::draft($lang, $page) ?? new SitePageVersion([
            'lang' => $lang, 'page' => $page, 'status' => 'draft', 'base_id' => SitePageVersion::live($lang, $page)?->id ?? 0,
        ]);
        $draft->fill([
            'html' => $html, 'note' => $data['note'] ?? null, 'user_id' => auth()->id(),
            'title' => str_starts_with($page, '_') ? null : ($data['title'] ?? null),
            'description' => str_starts_with($page, '_') ? null : ($data['description'] ?? null),
        ])->save();

        if ($data['action'] === 'draft') {
            AuditLog::record('website.draft_saved', "$lang/$page", ['version' => $draft->id]);

            return redirect("/admin/website/$lang/$page")->with('status', 'Draft saved. It is not live: press Preview to see it, then Publish.');
        }

        [$errors, $warnings] = $editor->check($lang, $page, $html, Access::isOwner(), $draft->base_id);
        if ($errors) {
            return redirect("/admin/website/$lang/$page")->with('check_errors', $errors)->with('check_warnings', $warnings)
                ->with('error', 'Not published: fix the problem below. Your draft is saved.');
        }
        if ($warnings && ! $request->boolean('accept_warnings')) {
            return redirect("/admin/website/$lang/$page")->with('check_warnings', $warnings)
                ->with('error', 'Not published yet: read the warnings below, then tick "Publish anyway" if they are fine. Your draft is saved.');
        }
        $editor->publish($draft, auth()->id(), ! Access::isOwner());

        return redirect("/admin/website/$lang/$page")->with('status', 'Published. The page is live now.');
    }

    /** The draft (or an old version) shown inside the real page, with scripts unable to reach the admin. */
    public function preview(SitePageVersion $version)
    {
        abort_unless(SiteEditor::valid($version->lang, $version->page), 404);
        $lang = $version->lang;
        SitePage::$overrides[SitePage::path($lang, $version->page)] = $version->html;
        $page = str_starts_with($version->page, '_') ? 'index' : $version->page;
        if (! str_starts_with($version->page, '_')) {
            SitePage::$metaOverride = [$version->title, $version->description];
        }
        $html = SitePage::render($lang, $page);
        SitePage::$overrides = [];
        SitePage::$metaOverride = null;

        $bar = '<div style="position:fixed;z-index:99999;left:0;right:0;bottom:0;background:#3B1D6E;color:#fff;padding:8px 14px;font:600 14px system-ui,sans-serif;text-align:center">'
            .'PREVIEW of '.e($lang.'/'.$version->page).' version #'.$version->id.' ('.e($version->status).'). Not what visitors see unless it is published.</div>';
        $html = preg_replace('#<head([^>]*)>#i', '<head$1><base href="'.($lang === 'sw' ? '/sw/' : '/').'"><meta name="robots" content="noindex">', $html, 1);
        $html = preg_replace('#</body>#i', $bar.'</body>', $html, 1);

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Content-Security-Policy', "sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox; frame-ancestors 'none'; form-action 'none'");
    }

    public function diff(SitePageVersion $version)
    {
        abort_unless(SiteEditor::valid($version->lang, $version->page), 404);
        $current = SitePage::current($version->lang, $version->page);

        return view('admin.website-diff', ['v' => $version, 'rows' => SiteEditor::diff($current, $version->html),
            'label' => SiteEditor::items($version->lang)[$version->page], 'canEdit' => Access::can('website', 'edit')]);
    }

    public function restore(Request $request, string $lang, string $page, SiteEditor $editor)
    {
        abort_unless(SiteEditor::valid($lang, $page), 404);
        $from = $request->input('version') === 'original' ? null
            : SitePageVersion::where('lang', $lang)->where('page', $page)->findOrFail((int) $request->input('version'));
        $copy = $editor->restore($lang, $page, $from, auth()->id(), ! Access::isOwner());

        return redirect("/admin/website/$lang/$page")->with('status', 'Restored and live now (version #'.$copy->id.').');
    }

    public function discard(string $lang, string $page)
    {
        abort_unless(SiteEditor::valid($lang, $page), 404);
        SitePageVersion::where('lang', $lang)->where('page', $page)->where('status', 'draft')->delete();
        AuditLog::record('website.draft_discarded', "$lang/$page");

        return redirect("/admin/website/$lang/$page")->with('status', 'Draft thrown away. The editor shows the live page again.');
    }

    public function hide(Request $request, string $lang, string $page)
    {
        abort_unless(SiteEditor::valid($lang, $page) && ! str_starts_with($page, '_') && ! in_array($page, ['index', '404'], true), 404);
        $hide = $request->boolean('hide');
        Setting::put("site.hidden.$lang.$page", $hide ? '1' : '');
        AuditLog::record($hide ? 'website.hidden' : 'website.shown', "$lang/$page");

        return back()->with('status', $hide ? 'Hidden: visitors now get "page not found" there.' : 'Shown again.');
    }

    private function publicUrl(string $lang, string $page): string
    {
        $p = str_starts_with($page, '_') || $page === 'index' ? '' : $page;

        return ($lang === 'sw' ? '/sw/' : '/').$p;
    }
}
