<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Files people pay for (e-books, workbooks, academy downloads). They go to R2 when it is set up;
 * otherwise to storage/app/private on this server, which the web server never hands out by itself.
 * A key that starts with "local:" is on this server.
 */
class PrivateFiles
{
    public function __construct(private R2 $r2) {}

    /** @return string the key to keep */
    public function put(string $key, string $file, string $type): string
    {
        if ($this->r2->configured()) {
            $this->r2->putFile($key, $file, $type);

            return $key;
        }
        $to = $this->local('local:'.$key);
        if (! is_dir(dirname($to))) {
            mkdir(dirname($to), 0770, true);
        }
        if (! copy($file, $to)) {
            throw new RuntimeException('The file could not be saved.');
        }

        return 'local:'.$key;
    }

    /** A temporary copy to stamp or send (the caller deletes it), or null when the file cannot be reached. */
    public function fetch(string $key): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pf');
        $ok = str_starts_with($key, 'local:')
            ? is_file($this->local($key)) && copy($this->local($key), $tmp)
            : Http::timeout(120)->sink($tmp)->get($this->r2->presignedGet($key, 10))->successful();
        if (! $ok) {
            @unlink($tmp);

            return null;
        }

        return $tmp;
    }

    /** Hands the file to someone who may have it. */
    public function download(string $key, string $name, int $minutes = 10)
    {
        if (! str_starts_with($key, 'local:')) {
            return redirect()->away($this->r2->presignedGet($key, $minutes, $name));
        }
        abort_unless(is_file($this->local($key)), 404);

        return response()->download($this->local($key), $name, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex']);
    }

    private function local(string $key): string
    {
        $path = substr($key, 6);
        abort_if(str_contains($path, '..') || ! preg_match('#^[A-Za-z0-9/._-]+$#', $path), 404);

        return storage_path('app/private/'.$path);
    }
}
