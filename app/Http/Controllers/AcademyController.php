<?php

namespace App\Http\Controllers;

use App\Models\AcademyLearner;
use App\Models\AcademyLesson;
use App\Models\AcademyOrder;
use App\Models\AcademyProgress;
use App\Models\AcademyTerm;
use App\Models\AcademyTrack;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Models\Subscriber;
use App\Services\AcademyBilling;
use App\Services\PrivateFiles;
use App\Services\Snippe;
use App\Support\AcademyKid;
use App\Support\Member;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Reho Academy (switch "academy"): Reho Kids (parent pays and adds children), Reho College, Reho Pro Career.
 * Parents and adult learners use the phone sign-in at /familia; children use a username and PIN.
 */
class AcademyController extends Controller
{
    private const PIN_TRIES = 5;

    public function index(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $body = view('hub.academy', ['sw' => $sw, 'tracks' => AcademyTrack::where('active', true)->orderBy('sort')->get(),
            'term' => AcademyTerm::current(), 'member' => Member::current($request)])->render();

        return $this->page($lang, 'academy', $sw ? 'Reho Academy | Mafunzo ya Kompyuta na Programming kwa Watoto, Vyuo na Wahitimu' : 'Reho Academy | Computer and Coding Lessons for Kids, College Students and Graduates',
            $sw ? 'Reho Academy: masomo ya kompyuta na programming mtandaoni, darasa la moja kwa moja kila wiki. Reho Kids, Reho College na Reho Pro Career.'
                : 'Reho Academy: online computer and programming lessons with a weekly live class. Reho Kids, Reho College and Reho Pro Career.', $body);
    }

    // ------------------------------------------------------------------ Parent / learner account

    public function account(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = Member::current($request);
        if (! $member) {
            $request->session()->put('member_intended', $this->base($lang).'/academy/account');

            return redirect($this->base($lang).'/familia')->with('status', $sw ? 'Ingia kwa namba yako ya simu kwanza.' : 'Sign in with your phone number first.');
        }
        $learners = AcademyLearner::with('track')->where('subscriber_id', $member->id)->where('active', true)->orderBy('is_child')->orderBy('id')->get();
        $body = view('hub.academy-account', [
            'sw' => $sw, 'm' => $member, 'learners' => $learners, 'byOwner' => Member::viewedByOwner($request),
            'tracks' => AcademyTrack::where('active', true)->orderBy('sort')->get(), 'term' => AcademyTerm::current(),
            'payReady' => app(Snippe::class)->configured(),
            'orders' => AcademyOrder::where('subscriber_id', $member->id)->latest('id')->limit(10)->get(),
        ])->render();

        return $this->page($lang, 'academy/account', $sw ? 'Akaunti ya Reho Academy | RehoSpace' : 'Reho Academy account | RehoSpace', '', $body)->header('X-Robots-Tag', 'noindex');
    }

    public function addChild(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = $this->member($request);
        $kids = AcademyTrack::where('key', 'kids')->where('active', true)->firstOrFail();
        abort_if(AcademyLearner::where('subscriber_id', $member->id)->where('is_child', true)->where('active', true)->count() >= 6, 422);
        $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        $data = $request->validate([
            'first_name' => 'required|string|max:40',
            'age_group' => ['required', Rule::in(array_keys(AcademyLearner::AGE_GROUPS))],
            'school_level' => 'nullable|string|max:40',
            'username' => ['required', 'regex:/^[a-z0-9_]{3,30}$/', Rule::unique('academy_learners', 'username')],
            'pin' => ['required', 'regex:/^\d{4,6}$/', 'confirmed'],
        ], $sw ? [
            'username.unique' => 'Jina hili limeshachukuliwa. Jaribu jingine, mfano: '.$request->input('username').rand(1, 99).'.',
            'username.regex' => 'Tumia herufi ndogo, namba au _ tu (herufi 3 hadi 30).',
            'pin.regex' => 'PIN iwe tarakimu 4 hadi 6.', 'pin.confirmed' => 'PIN mbili hazifanani.',
        ] : [
            'username.unique' => 'That username is taken. Try another, for example: '.$request->input('username').rand(1, 99).'.',
            'username.regex' => 'Use small letters, numbers or _ only (3 to 30 characters).',
            'pin.regex' => 'The PIN must be 4 to 6 digits.', 'pin.confirmed' => 'The two PINs do not match.',
        ]);
        $this->noOwnerChanges($request);
        $l = AcademyLearner::create([
            'subscriber_id' => $member->id, 'academy_track_id' => $kids->id, 'is_child' => true,
            'first_name' => $data['first_name'], 'age_group' => $data['age_group'], 'school_level' => $data['school_level'] ?? null,
            'username' => $data['username'], 'pin_hash' => Hash::make($data['pin']),
        ]);
        AuditLog::record('academy.child_added', 'learner '.$l->id, ['parent' => $member->id]);

        return redirect($this->base($lang).'/academy/account#pay')->with('status', $sw
            ? $l->first_name.' ameongezwa. Ataingia kwa jina "'.$l->username.'" na PIN uliyoweka. Lipia masomo hapa chini.'
            : $l->first_name.' was added. They sign in with "'.$l->username.'" and the PIN you set. Pay for lessons below.');
    }

    public function enrolSelf(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = $this->member($request);
        $data = $request->validate(['track' => ['required', Rule::in(['college', 'career'])], 'first_name' => 'nullable|string|max:40']);
        $track = AcademyTrack::where('key', $data['track'])->where('active', true)->firstOrFail();
        $this->noOwnerChanges($request);
        $l = AcademyLearner::firstOrCreate(['subscriber_id' => $member->id, 'academy_track_id' => $track->id, 'is_child' => false],
            ['first_name' => ($data['first_name'] ?? null) ?: ($member->name ?: ($sw ? 'Mimi' : 'Me'))]);
        if (! $l->active) {
            $l->update(['active' => true]);
        }
        AuditLog::record('academy.enrolled', 'learner '.$l->id, ['track' => $track->key]);

        return redirect($this->base($lang).'/academy/account#pay')->with('status', $sw ? 'Umejiunga na '.$track->name(true).'. Lipia ili masomo yafunguke.' : 'You joined '.$track->name(false).'. Pay to open the lessons.');
    }

    public function changePin(Request $request, string $lang, AcademyLearner $learner)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = $this->member($request);
        abort_unless($learner->subscriber_id === $member->id && $learner->is_child, 404);
        $data = $request->validate(['pin' => ['required', 'regex:/^\d{4,6}$/', 'confirmed']],
            $sw ? ['pin.regex' => 'PIN iwe tarakimu 4 hadi 6.', 'pin.confirmed' => 'PIN mbili hazifanani.'] : []);
        $this->noOwnerChanges($request);
        $learner->update(['pin_hash' => Hash::make($data['pin']), 'pin_failures' => 0, 'locked_until' => null, 'session_epoch' => $learner->session_epoch + 1]);
        AuditLog::record('academy.pin_changed', 'learner '.$learner->id);

        return back()->with('status', $sw ? 'PIN mpya ya '.$learner->first_name.' imewekwa.' : $learner->first_name.'\'s new PIN is set.');
    }

    public function pay(Request $request, string $lang, AcademyBilling $billing)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = $this->member($request);
        if (Member::viewedByOwner($request)) {
            return back()->with('error', 'You are viewing as this member: paying is turned off.');
        }
        $data = $request->validate([
            'learners' => 'required|array|min:1', 'learners.*' => 'integer', 'period' => ['required', Rule::in(['month', 'term'])],
            'phone' => 'nullable|string|max:20', 'coupon' => 'nullable|string|max:30',
        ], $sw ? ['learners.required' => 'Chagua anayelipiwa.'] : ['learners.required' => 'Choose who to pay for.']);
        $learners = AcademyLearner::with('track')->where('subscriber_id', $member->id)->where('active', true)->whereIn('id', $data['learners'])->get();
        abort_if($learners->count() !== count(array_unique($data['learners'])), 404);
        $quote = AcademyBilling::quote($learners, $data['period']);
        if (! $quote || ($data['period'] === 'term' && ! AcademyTerm::current())) {
            return back()->with('error', $sw ? 'Bei ya kipindi hicho haijawekwa.' : 'There is no price for that period yet.');
        }
        if ($quote['total'] > 0 && ! app(Snippe::class)->configured()) {
            return back()->with('error', $sw ? 'Malipo hayajawa tayari. Tuandikie WhatsApp.' : 'Payments are not ready yet. Message us on WhatsApp.');
        }
        if (filled($data['coupon'] ?? null) && ! StoreCoupon::findUsable($data['coupon'], null)) {
            return back()->withInput()->withErrors(['coupon' => $sw ? 'Kuponi hii haitumiki.' : 'This coupon cannot be used.']);
        }
        $phone = $quote['total'] > 0 ? Phone::normalise((string) ($data['phone'] ?? '')) : $member->phone;
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if (RateLimiter::tooManyAttempts('academy-pay:'.$member->id, 6)) {
            return back()->with('error', $sw ? 'Umejaribu kulipa mara nyingi. Subiri dakika chache.' : 'Too many payment tries. Wait a few minutes.');
        }
        RateLimiter::hit('academy-pay:'.$member->id, 900);
        try {
            $order = $billing->checkout($member, $learners, $data['period'], $phone, $data['coupon'] ?? null, null);
        } catch (RuntimeException) {
            return back()->withInput()->with('error', $sw ? 'Malipo hayakuanza. Hakikisha namba ni sahihi na ujaribu tena.' : 'The payment did not start. Check the number and try again.');
        }
        if ($order->status === 'completed') {
            return redirect($this->base($lang).'/academy/account')->with('status', $sw ? 'Masomo yamefunguliwa.' : 'The lessons are open.');
        }

        return redirect($this->base($lang).'/academy/order/'.$order->reference);
    }

    public function order(Request $request, string $lang, string $reference)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $order = $this->myOrder($request, $reference);
        $body = view('hub.academy-order', ['sw' => $sw, 'o' => $order])->render();

        return $this->page($lang, 'academy/order', $sw ? 'Malipo | Reho Academy' : 'Payment | Reho Academy', '', $body);
    }

    public function status(Request $request, string $reference, AcademyBilling $billing)
    {
        return response()->json(['status' => $billing->sync($this->myOrder($request, $reference))]);
    }

    // ------------------------------------------------------------------ Children: username + PIN

    public function kidsForm(Request $request, string $lang)
    {
        $this->guard();
        if (AcademyKid::current($request)) {
            return redirect($this->base($lang).'/academy/learn');
        }
        $sw = $lang === 'sw';

        return $this->page($lang, 'academy/kids', $sw ? 'Ingia, Reho Kids | Reho Academy' : 'Sign in, Reho Kids | Reho Academy', '',
            view('hub.academy-kids', ['sw' => $sw])->render());
    }

    public function kidsSignin(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $data = $request->validate(['username' => 'required|string|max:30', 'pin' => 'required|string|max:6']);
        $l = AcademyLearner::with('track')->where('username', strtolower(trim($data['username'])))->where('is_child', true)->where('active', true)->first();
        $wrong = $sw ? 'Jina au PIN si sahihi.' : 'Wrong username or PIN.';
        if (! $l) {
            Hash::check($data['pin'], Hash::make('no-such-child'));   // about the same time either way

            return back()->withInput($request->only('username'))->with('error', $wrong);
        }
        if ($l->locked_until && $l->locked_until->isFuture()) {
            return back()->withInput($request->only('username'))->with('error', $sw ? 'Umekosea mara nyingi. Subiri dakika 15, au mwombe mzazi abadilishe PIN.' : 'Too many wrong tries. Wait 15 minutes, or ask your parent to change the PIN.');
        }
        if (! Hash::check($data['pin'], (string) $l->pin_hash)) {
            $fails = $l->pin_failures + 1;
            $l->update($fails >= self::PIN_TRIES ? ['pin_failures' => 0, 'locked_until' => now()->addMinutes(15)] : ['pin_failures' => $fails]);

            return back()->withInput($request->only('username'))->with('error', $wrong);
        }
        $l->update(['pin_failures' => 0, 'locked_until' => null, 'last_seen_at' => now()]);
        AcademyKid::signIn($request, $l);

        return redirect($this->base($lang).'/academy/learn');
    }

    public function kidsSignout(Request $request, string $lang)
    {
        $byOwner = AcademyKid::viewedByOwner($request);
        AcademyKid::forget($request);
        if ($byOwner) {
            AuditLog::record('academy.view_as_stopped');

            return redirect('/admin/academy');
        }

        return redirect($this->base($lang).'/academy/kids');
    }

    // ------------------------------------------------------------------ Learning

    public function learn(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $l = $this->learner($request);
        if (! $l) {
            return redirect($this->base($lang).'/academy');
        }
        $done = AcademyProgress::where('academy_learner_id', $l->id)->pluck('academy_lesson_id')->all();
        $courses = $l->track->courses()->where('published', true)->with(['lessons' => fn ($q) => $q->where('published', true)])->get();
        $body = view('hub.academy-learn', ['sw' => $sw, 'l' => $l, 'courses' => $courses, 'done' => $done, 'kid' => $l->is_child,
            'byOwner' => $l->is_child ? AcademyKid::viewedByOwner($request) : false, 'next' => $l->track->nextLive()])->render();

        return $this->page($lang, 'academy/learn', $l->track->name($sw).' | Reho Academy', '', $body)->header('X-Robots-Tag', 'noindex');
    }

    public function lesson(Request $request, string $lang, AcademyLesson $lesson)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $l = $this->learner($request);
        abort_unless($l && $this->lessonOpen($lesson, $l), 404);
        if (! $l->isPaid()) {
            return redirect($this->base($lang).'/academy/learn');
        }
        $lessons = AcademyLesson::where('published', true)->where('academy_course_id', $lesson->academy_course_id)->orderBy('sort')->orderBy('id')->get();
        $i = $lessons->search(fn ($x) => $x->id === $lesson->id);
        $body = view('hub.academy-lesson', ['sw' => $sw, 'l' => $l, 'lesson' => $lesson->load('course'),
            'done' => AcademyProgress::where('academy_learner_id', $l->id)->where('academy_lesson_id', $lesson->id)->exists(),
            'next' => $lessons[$i + 1] ?? null, 'prev' => $i > 0 ? $lessons[$i - 1] : null])->render();

        return $this->page($lang, 'academy/lesson', $lesson->title($sw).' | Reho Academy', '', $body)->header('X-Robots-Tag', 'noindex');
    }

    public function done(Request $request, string $lang, AcademyLesson $lesson)
    {
        $this->guard();
        $l = $this->learner($request);
        abort_unless($l && $l->isPaid() && $this->lessonOpen($lesson, $l), 404);
        if (! ($l->is_child ? AcademyKid::viewedByOwner($request) : Member::viewedByOwner($request))) {
            AcademyProgress::firstOrCreate(['academy_learner_id' => $l->id, 'academy_lesson_id' => $lesson->id], ['done_at' => now()]);
            $l->update(['last_seen_at' => now()]);
        }
        $next = AcademyLesson::where('published', true)->where('academy_course_id', $lesson->academy_course_id)
            ->where(fn ($q) => $q->where('sort', '>', $lesson->sort)->orWhere(fn ($w) => $w->where('sort', $lesson->sort)->where('id', '>', $lesson->id)))
            ->orderBy('sort')->orderBy('id')->first();

        return redirect($this->base($lang).($next ? '/academy/lesson/'.$next->id : '/academy/learn'));
    }

    public function file(Request $request, AcademyLesson $lesson, PrivateFiles $files)
    {
        $this->guard();
        $l = $this->learner($request);
        abort_unless($l && $l->isPaid() && $this->lessonOpen($lesson, $l) && $lesson->file_key, 404);

        return $files->download($lesson->file_key, preg_replace('/[^A-Za-z0-9._-]+/', '-', $lesson->file_name ?: 'somo.pdf'));
    }

    /** The learner in front of the screen: a signed-in child, or the member's own enrolment (?track=college|career). */
    private function learner(Request $request): ?AcademyLearner
    {
        if ($kid = AcademyKid::current($request)) {
            return $kid;
        }
        $member = Member::current($request);
        if (! $member) {
            return null;
        }
        $q = AcademyLearner::with('track')->where('subscriber_id', $member->id)->where('is_child', false)->where('active', true);
        if ($key = $request->query('track', $request->session()->get('academy_track'))) {
            $one = (clone $q)->whereHas('track', fn ($t) => $t->where('key', $key))->first();
            if ($one) {
                $request->session()->put('academy_track', $key);

                return $one;
            }
        }

        return $q->orderBy('id')->first();
    }

    private function lessonOpen(AcademyLesson $lesson, AcademyLearner $l): bool
    {
        $course = $lesson->course;

        return $lesson->published && $course && $course->published && $course->academy_track_id === $l->academy_track_id;
    }

    private function member(Request $request): Subscriber
    {
        $m = Member::current($request);
        abort_unless($m, 403);

        return $m;
    }

    /** Viewing as a member is for looking: no adding children, PINs or enrolments. */
    private function noOwnerChanges(Request $request): void
    {
        abort_if(Member::viewedByOwner($request), 403, 'You are viewing as this member: changes are turned off.');
    }

    private function myOrder(Request $request, string $reference): AcademyOrder
    {
        $member = Member::current($request);
        $order = AcademyOrder::where('reference', $reference)->first();
        abort_unless($member && $order && $order->subscriber_id === $member->id, 404);

        return $order;
    }

    private function guard(): void
    {
        abort_unless(Setting::enabled('academy'), 404);
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}
