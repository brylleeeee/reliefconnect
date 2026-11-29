<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\SupportReport;
use App\Models\User;
use App\Services\HouseholdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Audit trail of every change, the LGU Activity Log page, and the barangay Problem Reports badge.
 * Run with: php artisan test --filter=ActivityLogTest
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private Barangay $brgy;
    private User $brgyAdmin;
    private User $lgu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brgy = Barangay::create(['name' => 'Malaca']);
        $this->brgyAdmin = User::create(['name' => 'Kap Malaca', 'email' => 'kap@test.local', 'password' => 'Password123', 'role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->brgy->id]);
        $this->lgu = User::create(['name' => 'LGU Admin', 'email' => 'lgu@test.local', 'password' => 'Password123', 'role' => User::ROLE_MUNICIPAL_ADMIN]);
    }

    private function pending(): Household
    {
        return app(HouseholdService::class)->save(
            (new Household)->forceFill(['barangay_id' => $this->brgy->id, 'status' => 'pending', 'registration_type' => 'online']),
            ['purok' => 'Purok 1', 'members' => [['full_name' => 'Maria Reyes', 'relationship' => 'Head', 'birthdate' => '1970-05-05', 'sex' => 'F']]],
        );
    }

    public function test_approving_a_registration_is_recorded_with_who_and_which_household(): void
    {
        $h = $this->pending();
        Sanctum::actingAs($this->brgyAdmin);

        $this->postJson("/api/barangay/households/{$h->id}/approve")->assertOk();

        $log = ActivityLog::where('action', 'household.approved')->sole();
        $this->assertSame($this->brgyAdmin->id, $log->user_id);
        $this->assertSame('Kap Malaca', $log->user_name);
        $this->assertSame($this->brgy->id, $log->barangay_id);
        $this->assertSame('Household', $log->subject_type);
        $this->assertStringContainsString('Maria Reyes', $log->description);
        $this->assertStringContainsString($h->fresh()->reference_number, $log->description);
    }

    public function test_failed_actions_and_page_views_are_not_recorded(): void
    {
        $h = $this->pending();
        Sanctum::actingAs($this->brgyAdmin);

        $this->getJson('/api/barangay/households')->assertOk();                            // reading
        $this->postJson("/api/barangay/households/{$h->id}/reject", [])->assertUnprocessable(); // no reason

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_sign_in_is_recorded(): void
    {
        $this->postJson('/api/login', ['email' => 'lgu@test.local', 'password' => 'Password123'])->assertOk();
        $this->postJson('/api/login', ['email' => 'lgu@test.local', 'password' => 'wrong-password'])->assertUnprocessable();

        $this->assertSame(1, ActivityLog::where('action', 'auth.login')->where('user_id', $this->lgu->id)->count());
    }

    public function test_lgu_can_filter_the_activity_log_and_others_cannot_open_it(): void
    {
        $h = $this->pending();
        Sanctum::actingAs($this->brgyAdmin);
        $this->postJson("/api/barangay/households/{$h->id}/approve")->assertOk();
        $this->getJson('/api/admin/activity-logs')->assertForbidden();

        Sanctum::actingAs($this->lgu);
        $this->getJson('/api/admin/activity-logs?role=barangay_admin&barangay_id='.$this->brgy->id)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.user', 'Kap Malaca')
            ->assertJsonPath('data.0.barangay', 'Malaca');
        $this->getJson('/api/admin/activity-logs?search=nobody')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_households_can_no_longer_be_deleted(): void
    {
        $h = $this->pending();
        Sanctum::actingAs($this->brgyAdmin);

        $this->deleteJson("/api/barangay/households/{$h->id}")->assertStatus(405);
        $this->assertNotNull($h->fresh());
    }

    public function test_resolving_a_problem_report_updates_the_sidebar_count_and_is_recorded(): void
    {
        $resident = User::create(['name' => 'Maria', 'phone' => '09170000009', 'password' => 'Password123', 'role' => User::ROLE_RESIDENT, 'barangay_id' => $this->brgy->id]);
        $report = SupportReport::create([
            'barangay_id' => $this->brgy->id, 'reported_by' => $resident->id, 'reporter_role' => 'resident',
            'category' => 'Incomplete or missing aid', 'message' => 'Kulang ang bigas', 'status' => 'open',
        ]);
        Sanctum::actingAs($this->brgyAdmin);
        $this->getJson('/api/barangay/summary')->assertJsonPath('reports_open', 1);

        $this->postJson("/api/barangay/support-reports/{$report->id}/resolve", ['note' => 'Delivered'])->assertOk();

        $this->getJson('/api/barangay/summary')->assertJsonPath('reports_open', 0);
        $this->assertStringContainsString('Incomplete or missing aid',
            ActivityLog::where('action', 'report.resolved')->sole()->description);
        $this->assertSame(1, $resident->notifications()->count());
    }
}
