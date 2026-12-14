<?php

namespace Tests\Feature;

use App\Support\LogMask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiagnosticLoggingTest extends TestCase
{
    use RefreshDatabase;

    private string $logDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logDir = storage_path('framework/testing/logs-'.uniqid());
        mkdir($this->logDir, 0777, true);
        config([
            'logging.default' => 'test_app',
            'logging.channels.test_app' => ['driver' => 'single', 'path' => $this->logDir.'/app.log', 'level' => 'debug'],
            'logging.channels.performance' => ['driver' => 'single', 'path' => $this->logDir.'/performance.log', 'level' => 'debug'],
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->logDir.'/*') ?: []);
        @rmdir($this->logDir);
        parent::tearDown();
    }

    private function log(string $file): string
    {
        return is_file($this->logDir.'/'.$file) ? (string) file_get_contents($this->logDir.'/'.$file) : '';
    }

    public function test_slow_requests_and_queries_go_to_the_performance_log_with_request_id(): void
    {
        $this->withoutVite();
        config(['observability.slow_request_ms' => 0, 'observability.slow_query_ms' => 0]);

        $response = $this->get('/health/live', ['X-Request-Id' => 'qa-request-12345']);
        $response->assertHeader('X-Request-Id', 'qa-request-12345');
        DB::select('select 1');

        $log = $this->log('performance.log');
        $this->assertStringContainsString('Slow request.', $log);
        $this->assertStringContainsString('qa-request-12345', $log);
        $this->assertStringContainsString('Slow query.', $log);
    }

    public function test_forged_request_ids_are_replaced(): void
    {
        $response = $this->get('/health/live', ['X-Request-Id' => "bad id\nwith newline"]);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $response->headers->get('X-Request-Id'));
    }

    public function test_failed_login_is_logged_without_password_and_with_masked_email(): void
    {
        $this->withoutVite();
        $this->post('/login', ['email' => 'secret.person@example.test', 'password' => 'Wrong-Password-1']);

        $log = $this->log('app.log');
        $this->assertStringContainsString('Login failed.', $log);
        $this->assertStringContainsString('s***@example.test', $log);
        $this->assertStringNotContainsString('secret.person', $log);
        $this->assertStringNotContainsString('Wrong-Password-1', $log);
    }

    public function test_featured_products_save_does_not_log_the_raw_request(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['is_admin' => true, 'role' => 'administrator', 'account_status' => 'active']);

        $this->actingAs($admin)->post(route('adminpanel.recommended.update'), ['products' => []])->assertRedirect();

        $log = $this->log('app.log');
        $this->assertStringNotContainsString('products raw', $log);
        $this->assertStringContainsString('recommended.updated', $log);
    }

    public function test_email_mask(): void
    {
        $this->assertSame('j***@gmail.com', LogMask::email('janos@gmail.com'));
        $this->assertSame('***', LogMask::email('not-an-email'));
        $this->assertNull(LogMask::email(null));
    }
}
