<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Release;
use App\Services\R2;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Upload a new installer to R2 and make it the one the download page serves. */
class PublishRelease extends Command
{
    protected $signature = 'hub:release {product : rehopos|pillpointone} {version} {file : path to the Setup.exe, or an https link to a file hosted elsewhere}
        {--size= : size in bytes (only with an https link)}
        {--sha256= : the SHA256 from the build, checked against the file}
        {--name= : file name the visitor gets (default: <Product>-<version>-Setup.exe)}
        {--notes= : what changed}';

    protected $description = 'Upload an offline-app installer to R2 and make it the current download';

    public function handle(R2 $r2): int
    {
        $product = $this->argument('product');
        if (! array_key_exists($product, Release::PRODUCTS)) {
            $this->error('Product must be rehopos or pillpointone.');

            return self::FAILURE;
        }
        $file = $this->argument('file');
        if (str_starts_with($file, 'https://')) {
            return $this->publishLink($product, $file);
        }
        if (! is_file($file)) {
            $this->error("No such file: $file");

            return self::FAILURE;
        }
        if (! $r2->configured()) {
            $this->error('R2 is not configured (R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY).');

            return self::FAILURE;
        }

        $version = $this->argument('version');
        $sha = hash_file('sha256', $file);
        if ($this->option('sha256') && strtolower($this->option('sha256')) !== $sha) {
            $this->error("SHA256 mismatch: the file is $sha");

            return self::FAILURE;
        }

        $name = $this->option('name') ?: Release::PRODUCTS[$product].'-'.$version.'-Setup.exe';
        $key = $product.'/'.$version.'/'.basename($file);

        $this->info("Uploading $key (".number_format(filesize($file) / 1048576, 1).' MB)...');
        $r2->putFile($key, $file, 'application/vnd.microsoft.portable-executable');

        DB::transaction(function () use ($product, $version, $key, $name, $file, $sha) {
            Release::where('product', $product)->update(['current' => false]);
            Release::updateOrCreate(['product' => $product, 'version' => $version], [
                'file_key' => $key, 'file_name' => $name, 'size' => filesize($file), 'sha256' => $sha,
                'notes' => $this->option('notes'), 'current' => true,
            ]);
        });
        AuditLog::record('release.published', "$product $version", ['sha256' => $sha]);

        $this->info("Current $product release: $version, SHA256 $sha");

        return self::SUCCESS;
    }

    /** Register an installer already hosted elsewhere: no upload; SHA256 and size come from the build. */
    private function publishLink(string $product, string $url): int
    {
        $sha = strtolower((string) $this->option('sha256'));
        $size = (int) $this->option('size');
        if (! preg_match('/^[a-f0-9]{64}$/', $sha) || $size <= 0) {
            $this->error('An https link needs --sha256 (64 hex) and --size (bytes).');

            return self::FAILURE;
        }
        $version = $this->argument('version');
        $name = $this->option('name') ?: Release::PRODUCTS[$product].'-'.$version.'-Setup.exe';

        DB::transaction(function () use ($product, $version, $url, $name, $size, $sha) {
            Release::where('product', $product)->update(['current' => false]);
            Release::updateOrCreate(['product' => $product, 'version' => $version], [
                'file_key' => $url, 'file_name' => $name, 'size' => $size, 'sha256' => $sha,
                'notes' => $this->option('notes'), 'current' => true,
            ]);
        });
        AuditLog::record('release.published', "$product $version", ['sha256' => $sha, 'url' => $url]);
        $this->info("Current $product release: $version (link), SHA256 $sha");

        return self::SUCCESS;
    }
}
