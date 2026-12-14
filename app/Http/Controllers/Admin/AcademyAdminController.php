<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademyCourse;
use App\Models\AcademyLearner;
use App\Models\AcademyLesson;
use App\Models\AcademyOrder;
use App\Models\AcademyProgress;
use App\Models\AcademyTerm;
use App\Models\AcademyTrack;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\AcademyBilling;
use App\Services\R2;
use App\Services\Snippe;
use App\Support\AcademyKid;
use App\Support\Access;
use App\Support\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Reho Academy admin: tracks (prices, live class), school terms, courses and lessons, learners and payments. */
class AcademyAdminController extends Controller
{
    public function index(Request $request)
    {
        $learners = AcademyLearner::with(['track', 'owner'])->latest('id');
        if ($q = trim((string) $request->query('q'))) {
            $learners->where(fn ($w) => $w->where('first_name', 'like', "%$q%")->orWhere('username', 'like', "%$q%")
                ->orWhereHas('owner', fn ($o) => $o->where('phone', 'like', '%'.preg_replace('/\D/', '', $q).'%')->orWhere('name', 'like', "%$q%")));
        }
        $paid = AcademyOrder::where('status', 'completed')->where('completed_at', '>=', now()->subDays(30));

        return view('admin.academy', [
            'on' => Setting::enabled('academy'),
            'payReady' => app(Snippe::class)->configured(),
            'tracks' => AcademyTrack::orderBy('sort')->withCount(['learners as paid_count' => fn ($w) => $w->where('active', true)->where('paid_until', '>', now())])
                ->withCount('courses')->get(),
            'terms' => AcademyTerm::orderBy('starts_on')->get(),
            'learners' => $learners->paginate(30)->withQueryString(),
            'orders' => AcademyOrder::with('subscriber')->latest('id')->limit(15)->get(),
            'total' => (clone $paid)->sum('amount_tzs'),
            'count' => (clone $paid)->count(),
            'canEdit' => Access::can('academy', 'edit'),
        ]);
    }

    public function track(AcademyTrack $track)
    {
        return view('admin.academy-track', ['t' => $track, 'courses' => $track->courses()->withCount('lessons')->get(), 'canEdit' => Access::can('academy', 'edit')]);
    }

    public function updateTrack(Request $request, AcademyTrack $track)
    {
        $data = $request->validate([
            'name_sw' => 'required|string|max:80', 'name_en' => 'required|string|max:80',
            'summary_sw' => 'nullable|string|max:300', 'summary_en' => 'nullable|string|max:300',
            'body_sw' => 'nullable|string|max:5000', 'body_en' => 'nullable|string|max:5000',
            'price_month_tzs' => 'nullable|integer|min:0|max:10000000', 'price_term_tzs' => 'nullable|integer|min:0|max:10000000',
            'sibling_discount' => 'nullable|integer|min:0|max:90',
            'live_day' => 'nullable|integer|min:0|max:6', 'live_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'live_minutes' => 'nullable|integer|min:15|max:300',
            'meet_url' => ['nullable', 'url', 'max:190', 'regex:#^https://meet\.google\.com/#'],
            'sort' => 'nullable|integer|min:0|max:99',
        ], ['meet_url.regex' => 'Use a Google Meet link (https://meet.google.com/...).']);
        $data += array_fill_keys(['summary_sw', 'summary_en', 'body_sw', 'body_en', 'price_month_tzs', 'price_term_tzs', 'live_day', 'live_time', 'meet_url'], null);
        $data['sibling_discount'] = (int) ($data['sibling_discount'] ?? 0);
        $data['live_minutes'] = (int) ($data['live_minutes'] ?? 60);
        $data['sort'] = (int) ($data['sort'] ?? $track->sort);
        $data['active'] = $request->boolean('active');
        if ($data['active'] && $data['price_month_tzs'] === null && $data['price_term_tzs'] === null) {
            $data['active'] = false;
            session()->flash('error', 'Set a monthly or term price before opening this track.');
        }
        $track->update($data);
        AuditLog::record('academy.track_updated', $track->key, ['active' => $track->active, 'month' => $track->price_month_tzs, 'term' => $track->price_term_tzs]);

        return back()->with('status', 'Saved.');
    }

    public function addTerm(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after:starts_on']);
        $t = AcademyTerm::create($data);
        AuditLog::record('academy.term_added', $t->name);

        return back()->with('status', 'Term added.');
    }

    public function deleteTerm(AcademyTerm $term)
    {
        AuditLog::record('academy.term_removed', $term->name);
        $term->delete();

        return back()->with('status', 'Term removed.');
    }

    public function addCourse(Request $request, AcademyTrack $track)
    {
        $data = $request->validate(['title_sw' => 'required|string|max:160', 'title_en' => 'required|string|max:160']);
        $c = $track->courses()->create($data + ['sort' => (int) $track->courses()->max('sort') + 1]);
        AuditLog::record('academy.course_added', 'course '.$c->id);

        return redirect('/admin/academy/courses/'.$c->id)->with('status', 'Course added. Add its lessons below, then publish it.');
    }

    public function course(AcademyCourse $course)
    {
        return view('admin.academy-course', ['c' => $course->load('track'), 'lessons' => $course->lessons()->get(), 'canEdit' => Access::can('academy', 'edit')]);
    }

    public function updateCourse(Request $request, AcademyCourse $course)
    {
        $data = $request->validate([
            'title_sw' => 'required|string|max:160', 'title_en' => 'required|string|max:160',
            'summary_sw' => 'nullable|string|max:300', 'summary_en' => 'nullable|string|max:300', 'sort' => 'nullable|integer|min:0|max:999',
        ]);
        $course->update($data + ['published' => $request->boolean('published'), 'sort' => (int) ($data['sort'] ?? 0)]);
        AuditLog::record('academy.course_updated', 'course '.$course->id, ['published' => $course->published]);

        return back()->with('status', 'Saved.');
    }

    public function newLesson(AcademyCourse $course)
    {
        return view('admin.academy-lesson', ['c' => $course, 'les' => new AcademyLesson(['sort' => (int) $course->lessons()->max('sort') + 1])]);
    }

    public function lesson(AcademyLesson $lesson)
    {
        return view('admin.academy-lesson', ['c' => $lesson->course, 'les' => $lesson]);
    }

    public function storeLesson(Request $request, AcademyCourse $course, R2 $r2)
    {
        $les = new AcademyLesson(['academy_course_id' => $course->id]);
        $this->saveLesson($request, $les, $r2);
        AuditLog::record('academy.lesson_added', 'lesson '.$les->id);

        return redirect('/admin/academy/courses/'.$course->id)->with('status', 'Lesson saved.');
    }

    public function updateLesson(Request $request, AcademyLesson $lesson, R2 $r2)
    {
        $this->saveLesson($request, $lesson, $r2);
        AuditLog::record('academy.lesson_updated', 'lesson '.$lesson->id, ['published' => $lesson->published]);

        return back()->with('status', 'Saved.');
    }

    public function learner(AcademyLearner $learner)
    {
        $learner->load(['track', 'owner']);
        $done = AcademyProgress::where('academy_learner_id', $learner->id)->pluck('done_at', 'academy_lesson_id');
        $courses = $learner->track->courses()->with('lessons')->get();

        return view('admin.academy-learner', ['l' => $learner, 'courses' => $courses, 'done' => $done, 'canEdit' => Access::can('academy', 'edit'),
            'orders' => AcademyOrder::where('subscriber_id', $learner->subscriber_id)->latest('id')->get()->filter(fn ($o) => collect($o->lines)->contains('learner_id', $learner->id))]);
    }

    /** Free or manual access: scholarships, tests, cash paid at the office. */
    public function giveAccess(Request $request, AcademyLearner $learner)
    {
        $data = $request->validate(['until' => 'nullable|date', 'note' => 'required|string|max:120']);
        $until = $data['until'] ? Carbon::parse($data['until'], 'Africa/Dar_es_Salaam')->endOfDay()->utc() : null;
        $learner->update(['paid_until' => $until]);
        AuditLog::record('academy.access_set', 'learner '.$learner->id, ['until' => $until?->toDateString(), 'note' => $data['note']]);

        return back()->with('status', $until ? 'Open until '.$until->timezone('Africa/Dar_es_Salaam')->format('d M Y').'.' : 'Access removed.');
    }

    public function toggleLearner(AcademyLearner $learner)
    {
        $learner->update(['active' => ! $learner->active, 'session_epoch' => $learner->session_epoch + 1]);
        AuditLog::record('academy.learner_'.($learner->active ? 'on' : 'off'), 'learner '.$learner->id);

        return back();
    }

    /** Owner only: see the lessons exactly as this learner does. */
    public function viewAs(Request $request, AcademyLearner $learner)
    {
        AuditLog::record('academy.view_as_started', 'learner '.$learner->id);
        if ($learner->is_child) {
            AcademyKid::signIn($request, $learner, byOwner: true);

            return redirect(($learner->owner->lang === 'en' ? '' : '/sw').'/academy/learn');
        }
        Member::signIn($request, $learner->owner, byOwner: true);

        return redirect(($learner->owner->lang === 'en' ? '' : '/sw').'/academy/learn?track='.$learner->track->key);
    }

    public function order(AcademyOrder $order)
    {
        return view('admin.academy-order', ['o' => $order->load(['subscriber', 'term', 'coupon']), 'canEdit' => Access::can('academy', 'edit')]);
    }

    public function sync(AcademyOrder $order, AcademyBilling $billing)
    {
        return back()->with('status', 'Checked with Snippe: '.$billing->sync($order).'.');
    }

    public function refund(Request $request, AcademyOrder $order)
    {
        abort_unless($order->status === 'completed', 422);
        $data = $request->validate(['note' => 'required|string|max:200']);
        $order->update(['status' => 'refunded', 'refunded_at' => now(), 'refund_note' => $data['note']]);
        AuditLog::record('academy.refunded', $order->reference, ['note' => $data['note']]);

        return back()->with('status', 'Marked as refunded. Send the money back by hand, and set each learner\'s access below if it should end.');
    }

    private function saveLesson(Request $request, AcademyLesson $les, R2 $r2): void
    {
        $data = $request->validate([
            'title_sw' => 'required|string|max:160', 'title_en' => 'required|string|max:160',
            'body_sw' => 'nullable|string|max:30000', 'body_en' => 'nullable|string|max:30000',
            'video_url' => ['nullable', 'url', 'max:300', 'regex:#^https://#'], 'minutes' => 'nullable|integer|min:1|max:600',
            'sort' => 'nullable|integer|min:0|max:999', 'file' => 'nullable|file|max:61440|mimes:pdf,zip,docx,xlsx,pptx,png,jpg,txt',
        ]);
        $les->fill(collect($data)->except('file')->all());
        $les->sort = (int) ($data['sort'] ?? 0);
        $les->published = $request->boolean('published');
        if ($request->hasFile('file')) {
            abort_unless($r2->configured(), 422, 'File storage (R2) is not set up on the server.');
            $f = $request->file('file');
            $key = 'academy/'.$les->academy_course_id.'/'.Str::lower(Str::random(16)).'.'.$f->getClientOriginalExtension();
            $r2->putFile($key, $f->getRealPath(), $f->getMimeType() ?: 'application/octet-stream');
            $les->file_key = $key;
            $les->file_name = $f->getClientOriginalName();
        }
        $les->save();
    }
}
