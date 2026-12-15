<?php

namespace App\Http\Controllers;

use App\Models\LearnCourse;
use App\Models\LearnEnrolment;
use App\Models\LearnLesson;
use App\Models\Setting;
use App\Services\Learning;
use App\Support\Access;
use App\Support\Member;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Free lessons (switch "learning"): course list, course and lesson pages, taking a course by SMS, stopping it. */
class LearnController extends Controller
{
    public function index(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $courses = LearnCourse::where('status', 'published')->where('lang', $lang)->orderBy('sort')->orderBy('id')
            ->withCount(['lessons as live_count' => fn ($q) => $q->whereNotNull('published_at')->where('published_at', '<=', now())])->get();
        $mine = ($m = Member::current($request)) ? LearnEnrolment::where('subscriber_id', $m->id)->whereNull('stopped_at')->pluck('learn_course_id')->all() : [];

        return $this->page($lang, 'learn', $sw ? 'Jifunze Programming Bure kwa Kiswahili | RehoSpace' : 'Learn Programming Free | RehoSpace',
            $sw ? 'Masomo mafupi ya bure ya programming, mifumo na kazi za teknolojia kutoka RehoSpace. Soma mtandaoni au pokea somo moja kwa SMS kila baada ya siku chache.'
                : 'Short free lessons in programming, systems and tech careers from RehoSpace. Read online or get one lesson by SMS every few days.',
            view('hub.learn', ['sw' => $sw, 'courses' => $courses, 'mine' => $mine])->render());
    }

    public function course(Request $request, string $lang, string $slug)
    {
        $this->guard();
        $course = $this->find($slug);
        if ($course->lang !== $lang) {
            return redirect(($lang === 'sw' ? '/sw' : '').'/learn');   // the language button: courses in that language
        }
        $sw = $lang === 'sw';
        $m = Member::current($request);

        return $this->page($lang, 'learn/'.$course->slug, $course->title.' | RehoSpace '.($sw ? 'Jifunze' : 'Learn'), (string) $course->summary,
            view('hub.learn-course', ['sw' => $sw, 'c' => $course, 'lessons' => $course->liveLessons(), 'member' => $m,
                'enrolment' => $m ? LearnEnrolment::where('subscriber_id', $m->id)->where('learn_course_id', $course->id)->first() : null])->render());
    }

    public function lesson(Request $request, string $lang, string $slug, string $lessonSlug)
    {
        $this->guard();
        $course = $this->find($slug);
        $lesson = LearnLesson::where('learn_course_id', $course->id)->where('slug', $lessonSlug)->firstOrFail();
        $preview = ! $lesson->isLive();
        abort_if($preview && ! Access::can('learning'), 404);   // staff can open drafts to check them
        if ($course->lang !== $lang) {
            return redirect(($lang === 'sw' ? '/sw' : '').'/learn');
        }
        $sw = $lang === 'sw';
        $lessons = $course->liveLessons()->values();
        $i = $lessons->search(fn ($l) => $l->id === $lesson->id);
        $res = $this->page($lang, 'learn/'.$course->slug.'/'.$lesson->slug, $lesson->title.' | '.$course->title, (string) ($lesson->summary ?: $course->summary),
            view('hub.learn-lesson', ['sw' => $sw, 'c' => $course, 'lesson' => $lesson, 'n' => $i === false ? null : $i + 1, 'total' => $lessons->count(),
                'prev' => $i ? $lessons->get($i - 1) : null, 'next' => $i === false ? null : $lessons->get($i + 1), 'preview' => $preview,
                'share' => rtrim((string) config('site.url'), '/').$lesson->url()])->render());

        return $preview ? $res->header('X-Robots-Tag', 'noindex') : $res;
    }

    /** "Send me the lessons by SMS": needs the member sign-in (phone + SMS code), then lesson 1 goes out at once. */
    public function enrol(Request $request, string $lang, string $slug, Learning $learning)
    {
        $this->guard();
        $course = $this->find($slug);
        $sw = $course->lang === 'sw';
        $m = Member::current($request);
        if (! $m) {
            $request->session()->put('member_intended', $course->url().'#sms');

            return redirect(($sw ? '/sw' : '').'/familia')->with('status', $sw ? 'Ingia kwa namba yako ya simu, kisha tutakutumia somo la kwanza.' : 'Sign in with your phone number, then we will send the first lesson.');
        }
        abort_if(Member::viewedByOwner($request), 403);
        if ($m->unsubscribed_at !== null) {
            return redirect($course->url().'#sms')->with('status', $sw ? 'Uliacha kupokea SMS zetu zote. Jiunge tena na Familia ya RehoSpace kwanza, kisha urudi hapa.'
                : 'You stopped all our messages earlier. Join the RehoSpace Family again first, then come back here.');
        }
        $sent = $learning->enrol($m, $course);

        return redirect($course->url().'#sms')->with('status', match (true) {
            $sent && $sw => 'Umejiunga! Tumekutumia somo kwa SMS. Linalofuata litakuja baada ya siku '.$course->drip_days.'.',
            $sent => 'You have joined! We sent you a lesson by SMS. The next one comes in '.$course->drip_days.' days.',
            $sw => 'Umejiunga. Somo linalofuata litakufikia kwa SMS likiwa tayari.',
            default => 'You have joined. The next lesson will reach you by SMS when it is ready.',
        });
    }

    public function stopForm(string $lang, string $token)
    {
        $this->guard();
        $e = LearnEnrolment::with('course')->where('stop_token', $token)->firstOrFail();
        $sw = $lang === 'sw';

        return $this->page($lang, 'learn/stop', $sw ? 'Acha kozi | RehoSpace' : 'Stop a course | RehoSpace', '',
            view('hub.learn-stop', ['sw' => $sw, 'e' => $e, 'token' => $token])->render())->header('X-Robots-Tag', 'noindex');
    }

    public function stop(string $lang, string $token, Learning $learning)
    {
        $this->guard();
        $e = LearnEnrolment::with('course')->where('stop_token', $token)->firstOrFail();
        $learning->stop($e);

        return redirect(($lang === 'sw' ? '/sw' : '').'/learn/stop/'.$token);
    }

    private function find(string $slug): LearnCourse
    {
        $course = LearnCourse::where('slug', $slug)->firstOrFail();
        abort_unless($course->isLive() || Access::can('learning'), 404);

        return $course;
    }

    private function guard(): void
    {
        abort_unless(Setting::enabled('learning') || Access::can('learning'), 404);
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}
