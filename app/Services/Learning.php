<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CampaignMessage;
use App\Models\LearnCourse;
use App\Models\LearnEnrolment;
use App\Models\LearnLesson;
use App\Models\Subscriber;
use Illuminate\Support\Str;

/**
 * Free lessons by SMS: a learner joins a course, gets lesson 1 at once, then the next one every few days
 * (only between 08:00 and 20:00 in Tanzania). The same lesson is never sent twice.
 */
class Learning
{
    public function __construct(private Sms $sms) {}

    /** Joins (or rejoins) the course and sends the next lesson at once. True when an SMS went out. */
    public function enrol(Subscriber $member, LearnCourse $course): bool
    {
        $e = LearnEnrolment::createOrFirst(['subscriber_id' => $member->id, 'learn_course_id' => $course->id], ['stop_token' => Str::random(32), 'next_at' => now()]);
        if (! $e->wasRecentlyCreated && $e->isRunning()) {
            return false;   // already taking it
        }
        $e->update(['stopped_at' => null, 'finished_at' => null, 'next_at' => now()]);
        AuditLog::record('learning.enrolled', 'course '.$course->slug, ['subscriber' => $member->id]);

        return $this->sendNext($e->fresh(['course', 'subscriber']));
    }

    public function stop(LearnEnrolment $e): void
    {
        if ($e->stopped_at === null) {
            $e->update(['stopped_at' => now(), 'next_at' => null]);
            AuditLog::record('learning.stopped', 'course '.$e->course->slug, ['subscriber' => $e->subscriber_id]);
        }
    }

    /** Sends the next lesson if there is one. Returns true when an SMS went out. */
    public function sendNext(LearnEnrolment $e): bool
    {
        $s = $e->subscriber;
        if (! $e->isRunning() || ! $s) {
            return false;
        }
        if ($s->unsubscribed_at !== null) {   // stopped everything at /acha
            $this->stop($e);

            return false;
        }
        $course = $e->course;
        if (! $course->isLive()) {   // back to draft: its links would not open
            $e->update(['next_at' => now()->addDay()]);

            return false;
        }
        $lessons = $course->liveLessons()->values();
        // The next live lesson after the last one sent (by its place in the course, even if that one was unpublished since).
        $last = $e->last_lesson_id ? LearnLesson::find($e->last_lesson_id) : null;
        $index = $lessons->search(fn ($l) => ! $last || [$l->sort, $l->id] > [$last->sort, $last->id]);
        $next = $index === false ? null : $lessons[$index];
        if (! $next) {
            $waiting = $course->lessons()->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '>', now()))->exists();
            $e->update($waiting ? ['next_at' => now()->addDay()] : ['finished_at' => now(), 'next_at' => null]);

            return false;
        }
        $n = $index + 1;
        $ok = $this->sms->send($s->phone, $this->text($e, $next, $n), 'learn-'.$e->id.'-'.$next->id);
        if ($ok) {
            $e->update(['last_lesson_id' => $next->id, 'sent_count' => $e->sent_count + 1, 'next_at' => now()->addDays(max(1, $course->drip_days))]);
        } else {
            $e->update(['next_at' => now()->addHours(2)]);
        }

        return $ok;
    }

    /** Every 30 minutes: due lessons, only in the daytime. */
    public function drip(): int
    {
        $hour = (int) now()->timezone('Africa/Dar_es_Salaam')->format('G');
        if ($hour < 8 || $hour >= 20) {
            return 0;
        }
        $sent = 0;
        LearnEnrolment::with(['course', 'subscriber'])->whereNull('stopped_at')->whereNull('finished_at')
            ->where('next_at', '<=', now())->orderBy('next_at')->limit(200)->get()
            ->each(function (LearnEnrolment $e) use (&$sent) {
                $sent += $this->sendNext($e) ? 1 : 0;
            });

        return $sent;
    }

    /** A draft Familia message telling matching learners about a new lesson; staff send it from Messages. */
    public function announce(LearnLesson $lesson, ?int $by): CampaignMessage
    {
        $c = $lesson->course;
        $sw = $c->lang === 'sw';
        $url = rtrim((string) config('site.url'), '/').$lesson->url();

        return CampaignMessage::create([
            'title' => 'New lesson: '.Str::limit($lesson->title, 80),
            'sms_text' => ($sw ? 'RehoSpace Jifunze: somo jipya, "'.Str::limit($lesson->title, 60).'" ('.Str::limit($c->title, 40).'). Soma bure: '
                : 'RehoSpace Learn: new lesson, "'.Str::limit($lesson->title, 60).'" ('.Str::limit($c->title, 40).'). Read it free: ').$url,
            'topics' => ['training'], 'lang' => $c->lang, 'learners_only' => true,
            'profile' => array_filter(['level' => $c->level, 'interest' => $c->interest]) ?: null,
            'status' => 'draft', 'created_by' => $by,
        ]);
    }

    private function text(LearnEnrolment $e, LearnLesson $lesson, int $n): string
    {
        $c = $e->course;
        $site = rtrim((string) config('site.url'), '/');
        $sw = $c->lang === 'sw';
        $stop = $site.($sw ? '/sw' : '').'/learn/stop/'.$e->stop_token;

        return $sw
            ? 'RehoSpace Jifunze, '.Str::limit($c->title, 40).': Somo '.$n.', '.Str::limit($lesson->title, 60).'. Soma hapa: '.$site.$lesson->url()."\nKuacha kozi hii: ".$stop
            : 'RehoSpace Learn, '.Str::limit($c->title, 40).': Lesson '.$n.', '.Str::limit($lesson->title, 60).'. Read it here: '.$site.$lesson->url()."\nTo stop this course: ".$stop;
    }
}
