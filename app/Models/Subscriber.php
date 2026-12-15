<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A member of Familia ya RehoSpace. Only confirmed (by SMS code), not-stopped people are ever sent to. */
class Subscriber extends Model
{
    /** topic => [Swahili, English] */
    public const TOPICS = [
        'pillpointone' => ['PillPointOne (maduka ya dawa)', 'PillPointOne (pharmacies)'],
        'rehopos' => ['RehoPOS (maduka na biashara)', 'RehoPOS (shops)'],
        'daycare' => ['DaycareMIS (daycare na shule)', 'DaycareMIS (daycares and schools)'],
        'pushsms' => ['PushSMS (SMS kwa wingi)', 'PushSMS (bulk SMS)'],
        'training' => ['Mafunzo na ajira', 'Training and careers'],
        'offers' => ['Ofa na habari mpya', 'Offers and news'],
    ];

    /** Learner profile: field => [option => [Swahili, English]] */
    public const PROFILE = [
        'level' => [
            'beginner' => ['Naanza kabisa', 'Complete beginner'],
            'some' => ['Najua kidogo kuandika code', 'I can code a little'],
            'working' => ['Tayari nafanya kazi ya developer', 'Already working as a developer'],
        ],
        'interests' => [
            'web' => ['Tovuti na mifumo ya wavuti', 'Websites and web systems'],
            'mobile' => ['Apps za simu', 'Mobile apps'],
            'data' => ['Data na AI', 'Data and AI'],
            'network' => ['Mitandao na kompyuta', 'Networking and computers'],
            'business' => ['Mifumo ya biashara', 'Business systems'],
        ],
        'situation' => [
            'student' => ['Mwanafunzi (chuo au sekondari)', 'Student (college or school)'],
            'seeking' => ['Natafuta kazi', 'Looking for work'],
            'employed' => ['Nimeajiriwa au najiajiri', 'Employed or self-employed'],
        ],
        'mode' => [
            'online' => ['Mtandaoni', 'Online'],
            'morogoro' => ['Darasani, Morogoro', 'In class, Morogoro'],
        ],
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'topics' => 'array', 'profile' => 'array', 'sms_ok' => 'boolean', 'email_ok' => 'boolean',
        'confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime', 'pro_until' => 'datetime', 'last_login_at' => 'datetime',
        'email_confirm_sent_at' => 'datetime', 'email_confirmed_at' => 'datetime',
    ];

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    /** Familia Pro is paid up. */
    public function isPro(): bool
    {
        return $this->pro_until !== null && $this->pro_until->isFuture();
    }

    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StoreOrder::class);
    }

    public static function topicLabel(string $topic, bool $sw = false): string
    {
        return self::TOPICS[$topic][$sw ? 0 : 1] ?? $topic;
    }
}
