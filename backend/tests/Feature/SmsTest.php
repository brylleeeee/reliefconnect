<?php

namespace Tests\Feature;

use App\Jobs\SendSms;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\User;
use App\Services\HouseholdService;
use App\Services\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Reference numbers sent by SMS through the third-party gateway (Semaphore).
 * Run with: php artisan test --filter=SmsTest
 */
class SmsTest extends TestCase
{
    use RefreshDatabase;

    private Barangay $brgy;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brgy = Barangay::create(['name' => 'Malaca']);
        $this->admin = User::create(['name' => 'Kap', 'email' => 'kap@test.local', 'password' => 'Password123', 'role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->brgy->id]);
        Sanctum::actingAs($this->admin);
    }

    private function walkIn(?string $contact)
    {
        return $this->postJson('/api/barangay/households', [
            'purok' => 'Purok 2', 'contact_number' => $contact, 'password' => 'Password123',
            'members' => [['full_name' => 'Juan Santos', 'relationship' => 'Head', 'birthdate' => '1980-01-01', 'sex' => 'M']],
        ]);
    }

    public function test_walk_in_texts_the_reference_number(): void
    {
        Bus::fake([SendSms::class]);

        $ref = $this->walkIn('09171234567')->assertCreated()->json('reference_number');

        Bus::assertDispatched(SendSms::class, fn ($job) => $job->number === '09171234567'
            && str_contains($job->message, $ref) && str_contains($job->message, 'Malaca'));
    }

    public function test_walk_in_without_a_mobile_number_sends_nothing(): void
    {
        Bus::fake([SendSms::class]);

        $this->walkIn(null)->assertCreated();

        Bus::assertNotDispatched(SendSms::class);
    }

    public function test_approving_an_online_registration_texts_the_reference_number(): void
    {
        Bus::fake([SendSms::class]);
        $h = app(HouseholdService::class)->save(
            (new Household)->forceFill(['barangay_id' => $this->brgy->id, 'status' => 'pending', 'registration_type' => 'online']),
            ['purok' => 'Purok 1', 'contact_number' => '09181112222', 'members' => [
                ['full_name' => 'Maria Reyes', 'relationship' => 'Head', 'birthdate' => '1970-05-05', 'sex' => 'F'],
            ]],
        );

        $this->postJson("/api/barangay/households/{$h->id}/approve")->assertOk();

        Bus::assertDispatched(SendSms::class, fn ($job) => $job->number === '09181112222'
            && str_contains($job->message, $h->fresh()->reference_number));
    }

    public function test_gateway_posts_to_semaphore_when_configured(): void
    {
        config(['services.sms.driver' => 'semaphore', 'services.sms.semaphore_key' => 'test-key', 'services.sms.sender_name' => 'URBIZTONDO']);
        Http::fake(['api.semaphore.co/*' => Http::response([['message_id' => 1, 'status' => 'Queued']])]);

        $this->assertTrue(app(SmsGateway::class)->send('+63 917 123 4567', 'Hello'));

        Http::assertSent(fn ($req) => $req['apikey'] === 'test-key' && $req['number'] === '09171234567'
            && $req['message'] === 'Hello' && $req['sendername'] === 'URBIZTONDO');
    }

    public function test_gateway_only_logs_without_a_key(): void
    {
        config(['services.sms.driver' => 'semaphore', 'services.sms.semaphore_key' => null]);
        Http::fake();

        $this->assertTrue(app(SmsGateway::class)->send('09171234567', 'Hello'));

        Http::assertNothingSent();
    }

    public function test_invalid_numbers_are_skipped(): void
    {
        $this->assertNull(SmsGateway::normalize('12345'));
        $this->assertSame('09171234567', SmsGateway::normalize('639171234567'));
    }
}
