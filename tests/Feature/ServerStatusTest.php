<?php

namespace Tests\Feature;

use App\Models\ServerSample;
use App\Support\ServerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ServerStatusTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = storage_path('framework/testing/status-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->file));
        config(['hub.server_status' => $this->file]);
    }

    protected function tearDown(): void
    {
        File::delete($this->file);
        parent::tearDown();
    }

    /** A made-up snapshot in the collector's format. */
    private function snapshot(array $over = []): array
    {
        $gb = 1024 ** 3;
        $s = array_replace_recursive([
            'generated_at' => time(), 'host' => 'test-host', 'kernel' => '5.15.0', 'uptime' => 90000, 'took_ms' => 1500,
            'cpu' => ['count' => 4, 'pct' => 12.5, 'load1' => 0.5, 'load5' => 0.4, 'load15' => 0.3],
            'memory' => ['total' => 8 * $gb, 'available' => 6 * $gb, 'swap_total' => 4 * $gb, 'swap_used' => 0],
            'disks' => [['mount' => '/', 'size' => 100 * $gb, 'used' => 45 * $gb, 'avail' => 55 * $gb, 'pct' => 45, 'inode_pct' => 10]],
            'net' => ['iface' => 'eth0', 'rx' => 1000, 'tx' => 2000],
            'services' => [['name' => 'nginx', 'active' => true], ['name' => 'mysql', 'active' => true]],
            'workers' => [['name' => 'shop-worker:shop-worker_00', 'state' => 'RUNNING', 'info' => 'pid 1']],
            'certs' => [['name' => 'shop.example', 'days' => 60]],
            'backups' => ['binlog_ok_at' => time() - 60, 'db' => ['file' => 'd.sql.gz', 'at' => time() - 3600, 'size' => 1000],
                'files' => ['file' => 'f.tar.gz', 'at' => time() - 7200, 'size' => 2000], 'health_ran_at' => time() - 60, 'restore_test' => 'restore-test: ok'],
            'databases' => [['name' => 'shop_db', 'size' => 5000000, 'jobs' => 0, 'failed' => 0]],
            'mysql' => ['connections' => 5, 'max_used' => 20, 'max_connections' => 151, 'uptime' => 5000, 'slow_queries' => 0],
            'folders' => ['at' => time(), 'rows' => [['path' => '/var/www/shop', 'size' => 300000000]]],
            'processes' => [['user' => 'mysql', 'pid' => 10, 'cpu' => 1.0, 'mem' => 5.0, 'rss' => 400000000, 'cmd' => 'mysqld']],
            'security' => ['ssh_failed_24h' => 12, 'banned_now' => 1, 'updates' => 0, 'security_updates' => 0, 'reboot_required' => false],
            'problems' => [],
            'sites' => [['name' => 'shop.example', 'code' => 200, 'ms' => 120]],
        ], $over);

        return $s;
    }

    private function write(array $s): void
    {
        File::put($this->file, json_encode($s));
    }

    public function test_page_is_owner_only_and_shows_a_healthy_server(): void
    {
        $this->write($this->snapshot());
        $this->get('/admin/server')->assertRedirect('/admin/login');
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/server')->assertOk()
            ->assertSee('All checks are fine.')->assertSee('test-host')->assertSee('shop.example')->assertSee('mysqld')->assertSee('45%');
    }

    public function test_problems_from_the_snapshot_are_listed_worst_first(): void
    {
        $gb = 1024 ** 3;
        $s = $this->snapshot([
            'problems' => ['disk 88% full'],
            'memory' => ['available' => (int) (0.5 * $gb)],
            'security' => ['reboot_required' => true, 'security_updates' => 2],
        ]);
        $s['sites'][] = ['name' => 'down.example', 'code' => 0, 'ms' => null];
        $s['workers'][] = ['name' => 'mail-worker', 'state' => 'FATAL', 'info' => 'Exited too quickly'];
        $s['certs'][] = ['name' => 'old.example', 'days' => 9];
        $s['databases'][] = ['name' => 'busy_db', 'size' => 10, 'jobs' => 3, 'failed' => 250];
        $this->write($s);

        $issues = ServerStatus::issues(ServerStatus::read());
        $text = implode("\n", array_column($issues, 1));
        foreach (['Disk 88% full', 'Memory is 93.8% used', 'down.example does not answer', 'mail-worker is FATAL',
            'old.example expires in 9 days', '250 failed background jobs', 'restart is needed', '2 security update'] as $want) {
            $this->assertStringContainsString($want, $text);
        }
        $this->assertSame('bad', $issues[0][0]);
        $this->assertSame('warn', end($issues)[0]);

        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin')->assertSee('Server: ');
    }

    public function test_old_or_missing_data_is_a_warning(): void
    {
        $this->assertStringContainsString('No server data', ServerStatus::issues(ServerStatus::read())[0][1]);

        $this->write($this->snapshot(['generated_at' => time() - 1800]));
        $this->assertStringContainsString('30 min old', ServerStatus::issues(ServerStatus::read())[0][1]);
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/server')->assertOk()->assertSee('collector has stopped');
    }

    public function test_samples_are_saved_once_and_pruned_after_30_days(): void
    {
        $this->write($this->snapshot());
        ServerSample::create(['taken_at' => now()->subDays(31)]);

        $this->artisan('hub:server-sample')->assertSuccessful();
        $this->artisan('hub:server-sample')->assertSuccessful();

        $this->assertSame(1, ServerSample::count());
        $row = ServerSample::first();
        $this->assertEquals(25.0, (float) $row->mem_pct);
        $this->assertSame(45 * 1024 ** 3, (int) $row->disk_used);
    }

    public function test_disk_forecast_from_growth_and_the_trend_charts(): void
    {
        $this->freezeTime();   // a slow computer must not shift the samples
        $gb = 1024 ** 3;
        for ($h = 48; $h >= 0; $h--) {
            ServerSample::create(['taken_at' => now()->subHours($h), 'cpu_pct' => 10, 'mem_pct' => 30,
                'disk_used' => (int) (50 * $gb + (48 - $h) / 24 * $gb), 'disk_size' => 100 * $gb]);
        }
        $f = ServerStatus::diskForecast(ServerSample::orderBy('taken_at')->get());
        $this->assertEqualsWithDelta($gb, $f['per_day'], $gb * 0.01);
        $this->assertEqualsWithDelta(33, $f['to_alert'], 0.5);  // 85 GB - 52 GB at 1 GB a day
        $this->assertEqualsWithDelta(48, $f['to_full'], 0.5);

        $this->write($this->snapshot());
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/server?range=7d')->assertOk()
            ->assertSee('1.0 GB a day')->assertSee('33 days')->assertSee('CPU used (%)')->assertSee('<polyline', false);

        $this->assertNull(ServerStatus::diskForecast(ServerSample::limit(3)->get()));
    }
}
