<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademyLesson extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['published' => 'boolean'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(AcademyCourse::class, 'academy_course_id');
    }

    public function title(bool $sw): string
    {
        return $sw ? $this->title_sw : $this->title_en;
    }

    public function body(bool $sw): ?string
    {
        return $sw ? $this->body_sw : $this->body_en;
    }

    /** A YouTube or Vimeo link as an embeddable address; null for anything else (then it is shown as a link). */
    public function embedUrl(): ?string
    {
        $u = (string) $this->video_url;
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $u, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $u, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
