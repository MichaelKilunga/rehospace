<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LearnCourse;
use App\Models\LearnEnrolment;
use App\Models\LearnLesson;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\Learning;
use App\Support\Access;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Free lessons: courses, lessons (Markdown), scheduling, and telling matching learners about a new lesson. */
class LearningAdminController extends Controller
{
    public function index()
    {
        return view('admin.learning', [
            'on' => Setting::enabled('learning'),
            'courses' => LearnCourse::withCount(['lessons', 'enrolments as running_count' => fn ($q) => $q->whereNull('stopped_at')->whereNull('finished_at')])
                ->orderBy('sort')->orderBy('id')->get(),
            'canEdit' => Access::can('learning', 'edit'),
            'levels' => Subscriber::PROFILE['level'], 'interests' => Subscriber::PROFILE['interests'],
        ]);
    }

    public function course(LearnCourse $course)
    {
        $counts = LearnEnrolment::where('learn_course_id', $course->id)
            ->selectRaw('sum(case when stopped_at is null and finished_at is null then 1 else 0 end) as running, sum(case when stopped_at is not null then 1 else 0 end) as stopped, sum(case when finished_at is not null then 1 else 0 end) as finished')
            ->first();

        return view('admin.learning-course', ['c' => $course, 'lessons' => $course->lessons()->get(), 'counts' => $counts,
            'canEdit' => Access::can('learning', 'edit'), 'levels' => Subscriber::PROFILE['level'], 'interests' => Subscriber::PROFILE['interests']]);
    }

    public function createCourse(Request $request)
    {
        $course = $this->fillCourse($request, new LearnCourse);

        return redirect('/admin/learning/courses/'.$course->id)->with('status', 'Course saved. Add its lessons next.');
    }

    public function updateCourse(Request $request, LearnCourse $course)
    {
        $this->fillCourse($request, $course);

        return back()->with('status', 'Course saved.');
    }

    public function newLesson(LearnCourse $course)
    {
        return view('admin.learning-lesson', ['c' => $course, 'l' => new LearnLesson(['sort' => (int) $course->lessons()->max('sort') + 1])]);
    }

    public function editLesson(LearnLesson $lesson)
    {
        return view('admin.learning-lesson', ['c' => $lesson->course, 'l' => $lesson]);
    }

    public function createLesson(Request $request, LearnCourse $course, Learning $learning)
    {
        $lesson = new LearnLesson(['learn_course_id' => $course->id]);

        return $this->fillLesson($request, $lesson, $course, $learning);
    }

    public function updateLesson(Request $request, LearnLesson $lesson, Learning $learning)
    {
        return $this->fillLesson($request, $lesson, $lesson->course, $learning);
    }

    public function announce(LearnLesson $lesson, Learning $learning)
    {
        abort_unless($lesson->isLive() && $lesson->course->isLive(), 422, 'Publish the lesson and its course first.');
        $m = $learning->announce($lesson, auth()->id());

        return redirect('/admin/messages/'.$m->id)->with('status', 'A draft message to matching learners is ready. Check it, then send it.');
    }

    private function fillCourse(Request $request, LearnCourse $course): LearnCourse
    {
        $data = $request->validate([
            'title' => 'required|string|max:160', 'lang' => 'required|in:sw,en', 'summary' => 'nullable|string|max:300',
            'slug' => ['nullable', 'regex:/^[a-z0-9-]+$/', 'max:80', 'not_in:stop', Rule::unique('learn_courses', 'slug')->ignore($course->id)],
            'level' => ['nullable', Rule::in(array_keys(Subscriber::PROFILE['level']))],
            'interest' => ['nullable', Rule::in(array_keys(Subscriber::PROFILE['interests']))],
            'drip_days' => 'required|integer|min:1|max:30', 'status' => 'required|in:draft,published', 'sort' => 'nullable|integer|min:0|max:999',
        ]);
        $course->fill(['sort' => (int) ($data['sort'] ?? 0)] + collect($data)->except('slug')->all());
        $course->slug = ($data['slug'] ?? null) ?: ($course->slug ?: $this->uniqueSlug(Str::slug($data['title']) ?: 'kozi'));
        $course->save();
        AuditLog::record('learning.course_saved', $course->slug, ['status' => $course->status]);

        return $course;
    }

    private function fillLesson(Request $request, LearnLesson $lesson, LearnCourse $course, Learning $learning)
    {
        $data = $request->validate([
            'title' => 'required|string|max:160', 'summary' => 'nullable|string|max:300', 'body' => 'nullable|string|max:60000',
            'slug' => ['nullable', 'regex:/^[a-z0-9-]+$/', 'max:80', Rule::unique('learn_lessons', 'slug')->where('learn_course_id', $course->id)->ignore($lesson->id)],
            'video_url' => 'nullable|url|max:300', 'minutes' => 'nullable|integer|min:1|max:600', 'sort' => 'nullable|integer|min:0|max:999',
            'publish' => 'required|in:draft,now,later', 'publish_at' => 'nullable|required_if:publish,later|date',
            'tell_learners' => 'nullable|boolean',
            'picture' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096', 'picture_text' => 'nullable|string|max:120',
        ]);
        if ($request->hasFile('picture')) {
            $name = 'somo-'.Str::lower(Str::random(12)).'.'.$request->file('picture')->extension();
            $request->file('picture')->move(public_path('media/learn'), $name);
            $img = '!['.str_replace(['[', ']'], '', (string) ($data['picture_text'] ?? '')).']('.rtrim((string) config('site.url'), '/').'/media/learn/'.$name.')';
            $body = (string) ($data['body'] ?? '');
            $data['body'] = str_contains($body, '[picture]') ? Str::replaceFirst('[picture]', $img, $body) : trim($img."\n\n".$body);
        }
        $wasLive = $lesson->exists && $lesson->isLive();
        $lesson->fill(collect($data)->only(['title', 'summary', 'body', 'video_url', 'minutes'])->all() + ['sort' => (int) ($data['sort'] ?? 0)]);
        $lesson->slug = ($data['slug'] ?? null) ?: ($lesson->slug ?: (Str::slug($data['title']) ?: 'somo').'-'.Str::lower(Str::random(3)));
        $lesson->published_at = match ($data['publish']) {
            'draft' => null,
            'now' => $wasLive ? $lesson->published_at : now(),
            'later' => Carbon::parse($data['publish_at'], 'Africa/Dar_es_Salaam')->utc(),
        };
        $lesson->save();
        AuditLog::record('learning.lesson_saved', $course->slug.'/'.$lesson->slug, ['published_at' => $lesson->published_at?->toIso8601String()]);

        if ($request->boolean('tell_learners') && ! $wasLive && $lesson->isLive() && $course->isLive()) {
            $m = $learning->announce($lesson, auth()->id());

            return redirect('/admin/messages/'.$m->id)->with('status', 'Lesson published. A draft message to matching learners is ready: check it, then send it.');
        }

        return redirect('/admin/learning/courses/'.$course->id)->with('status', $lesson->published_at === null ? 'Lesson saved as a draft.'
            : ($lesson->isLive() ? 'Lesson published.' : 'Lesson scheduled for '.$lesson->published_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i').'.'));
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base === 'stop' ? 'stop-kozi' : $base;
        while (LearnCourse::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(3));
        }

        return $slug;
    }
}
