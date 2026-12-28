<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Lead extends Model
{
    /** Where a visitor can leave a number. */
    public const SOURCES = ['blog', 'share', 'contact', 'agent', 'kit', 'talent', 'payments', 'solution', 'tool', 'video'];

    public const PRODUCT_NAMES = ['rehopos' => 'RehoPOS', 'pillpointone' => 'PillPointOne', 'daycare' => 'DaycareMIS', 'pushsms' => 'PushSMS', 'pango' => 'Pango'];

    /** Follow-up SMS go out this many days after the request. */
    public const FOLLOWUP_DAYS = [1, 3, 7];

    protected $guarded = ['id'];

    protected $casts = ['call_by' => 'datetime', 'contacted_at' => 'datetime', 'reminded_at' => 'datetime', 'followup_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (Lead $l) {
            $l->country ??= Phone::country($l->phone);
            if ($l->phone && ($l->status ?? 'new') === 'new') {
                $l->call_by ??= self::callBy(now());
            }
        });
        static::updating(function (Lead $l) {
            if ($l->isDirty('status') && $l->status !== 'new') {   // answered, bought or not interested: no more follow-ups
                $l->contacted_at ??= now();
                $l->followup_at = null;
            }
        });
    }

    public function agent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(HubAgent::class, 'hub_agent_id');
    }

    /** People waiting for a call, the most overdue first. */
    public static function toCall(): Builder
    {
        return static::where('status', 'new')->whereNotNull('phone')->orderByRaw('call_by is null')->orderBy('call_by')->orderBy('id');
    }

    /** Within 2 hours, counted in office time: Monday to Saturday, 8:00 to 18:00 in Tanzania. */
    public static function callBy(Carbon $from): Carbon
    {
        $t = $from->copy()->timezone('Africa/Dar_es_Salaam');
        $left = 120;
        while (true) {
            if ($t->isSunday() || $t->hour >= 18) {
                $t = $t->addDay()->setTime(8, 0);
                continue;
            }
            if ($t->hour < 8) {
                $t->setTime(8, 0);
            }
            $room = (int) $t->diffInMinutes($t->copy()->setTime(18, 0));
            if ($left <= $room) {
                return $t->addMinutes($left)->utc();
            }
            $left -= $room;
            $t = $t->addDay()->setTime(8, 0);
        }
    }

    /** The start of a WhatsApp chat, in the language they used. */
    public function whatsapp(): string
    {
        $name = trim(strtok((string) $this->name, ' ') ?: '');
        $about = self::PRODUCT_NAMES[$this->product] ?? null;
        $text = $this->lang === 'en'
            ? 'Hello'.($name ? " $name" : '').', this is RehoSpace. You asked us to contact you'.($about ? " about $about" : '').'. How can we help?'
            : 'Habari'.($name ? " $name" : '').', hapa ni RehoSpace. Uliomba tuwasiliane nawe'.($about ? " kuhusu $about" : '').'. Tukusaidie nini?';

        return 'https://wa.me/'.$this->phone.'?text='.rawurlencode($text);
    }

    /** rehospace.com/x/{id}-{signature}: stops follow-up SMS to this number. */
    public function stopCode(): string
    {
        return $this->id.'-'.substr(hash_hmac('sha256', 'lead-stop|'.$this->id.'|'.$this->phone, (string) config('app.key')), 0, 8);
    }

    public static function byStopCode(string $code): ?self
    {
        $lead = static::find((int) strtok($code, '-'));

        return $lead && hash_equals($lead->stopCode(), $code) ? $lead : null;
    }

    public static function stopSms(string $phone): void
    {
        DB::table('sms_stops')->insertOrIgnore(['phone' => $phone, 'created_at' => now()]);
        static::where('phone', $phone)->update(['followup_at' => null]);
    }

    /** This number asked us to stop, here or on the Familia list. */
    public static function stopped(string $phone): bool
    {
        return DB::table('sms_stops')->where('phone', $phone)->exists()
            || Subscriber::where('phone', $phone)->whereNotNull('unsubscribed_at')->exists();
    }
}
