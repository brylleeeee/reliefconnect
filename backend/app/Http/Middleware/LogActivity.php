<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Distribution;
use App\Models\DistributionEvent;
use App\Models\Household;
use App\Models\HouseholdUpdateRequest;
use App\Models\ReliefItem;
use App\Models\Source;
use App\Models\SupportReport;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit trail: after every successful action that changes data, records who did it, what they did,
 * to which record, and when. Reading pages is not logged. A failure here is logged and never
 * affects the action itself.
 */
class LogActivity
{
    /**
     * Controller action => [action key, what the user did]. Only these are recorded.
     * Keys are relative to App\Http\Controllers\Api\.
     */
    private const ACTIONS = [
        'AuthController@login' => ['auth.login', 'Signed in'],
        'AuthController@register' => ['auth.register', 'Created a resident account'],
        'AuthController@logout' => ['auth.logout', 'Signed out'],
        'AuthController@changePassword' => ['auth.password_changed', 'Changed their password'],

        // Municipal (LGU) Administrator
        'AnnouncementController@store' => ['announcement.published', 'Published an announcement to barangays'],
        'AnnouncementController@update' => ['announcement.updated', 'Edited an announcement to barangays'],
        'AnnouncementController@destroy' => ['announcement.deleted', 'Deleted an announcement to barangays'],
        'InventoryController@logIncoming' => ['inventory.incoming', 'Logged incoming stock or funds'],
        'InventoryController@adjust' => ['inventory.adjusted', 'Adjusted stock'],
        'InventoryController@storeSource' => ['source.added', 'Added a source of relief'],
        'InventoryController@updateSource' => ['source.updated', 'Edited a source of relief'],
        'SosAnalyticsController@serve' => ['sos.served', 'Marked SOS alerts as served'],
        'DistributionEventController@store' => ['event.created', 'Created a distribution event'],
        'DistributionEventController@close' => ['event.closed', 'Closed a distribution event'],
        'DistributionEventController@destroy' => ['event.deleted', 'Deleted a distribution event'],

        // Barangay Administrator
        'Barangay\HouseholdController@store' => ['household.walk_in', 'Registered a walk-in household'],
        'Barangay\HouseholdController@update' => ['household.edited', 'Edited a household'],
        'Barangay\HouseholdController@approve' => ['household.approved', 'Approved a registration and issued its QR code'],
        'Barangay\HouseholdController@reject' => ['household.rejected', 'Rejected a registration'],
        'Barangay\HouseholdController@resetQr' => ['household.qr_reset', 'Reset a household QR code'],
        'Barangay\HouseholdController@setRepresentative' => ['household.representative_set', 'Set an authorized representative'],
        'Barangay\HouseholdController@removeRepresentative' => ['household.representative_removed', 'Removed an authorized representative'],
        'Barangay\UpdateRequestController@approve' => ['update_request.approved', 'Approved a household update request'],
        'Barangay\UpdateRequestController@reject' => ['update_request.rejected', 'Rejected a household update request'],
        'Barangay\DistributionController@schedule' => ['distribution.scheduled', 'Set the distribution date and venue'],
        'Barangay\DistributionController@start' => ['distribution.started', 'Started the distribution'],
        'Barangay\DistributionController@close' => ['distribution.closed', 'Closed the distribution'],
        'Barangay\AnnouncementController@store' => ['announcement.to_residents', 'Published an announcement to residents'],
        'Barangay\AnnouncementController@update' => ['announcement.to_residents_updated', 'Edited an announcement to residents'],
        'Barangay\AnnouncementController@destroy' => ['announcement.to_residents_deleted', 'Deleted an announcement to residents'],
        'Barangay\StaffController@store' => ['staff.created', 'Created a staff account'],
        'Barangay\StaffController@resetPassword' => ['staff.password_reset', 'Reset a staff password'],
        'Barangay\StaffController@deactivate' => ['staff.deactivated', 'Deactivated a staff account'],
        'Barangay\StaffController@activate' => ['staff.activated', 'Reactivated a staff account'],
        'Barangay\SupportReportController@resolve' => ['report.resolved', 'Resolved a problem report'],

        // Barangay Distribution Staff
        'Distribution\ClaimController@store' => ['claim.released', 'Released aid'],
        'Distribution\SupportReportController@store' => ['report.sent', 'Sent a problem report'],

        // Resident
        'Resident\HouseholdController@store' => ['household.submitted', 'Submitted a household registration'],
        'Resident\HouseholdUpdateRequestController@store' => ['update_request.sent', 'Sent a household update request'],
        'Resident\HouseholdUpdateRequestController@destroy' => ['update_request.cancelled', 'Cancelled a household update request'],
        'Resident\SosController@store' => ['sos.sent', 'Sent an SOS'],
        'Resident\SosController@cancel' => ['sos.cancelled', 'Cancelled an SOS'],
        'Resident\SupportReportController@store' => ['report.sent', 'Sent a problem report'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $response->getStatusCode() < 400) {
            try {
                $this->record($request, $response);
            } catch (\Throwable $e) {
                Log::warning('Activity log failed: '.$e->getMessage());
            }
        }

        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        $route = $request->route();
        $action = $route ? ltrim(str_replace('App\\Http\\Controllers\\Api\\', '', $route->getActionName()), '\\') : null;
        if (! $action || ! isset(self::ACTIONS[$action])) {
            return;
        }
        [$key, $label] = self::ACTIONS[$action];

        $json = json_decode((string) $response->getContent(), true) ?: [];

        // Who: the signed-in user, or for sign-in and sign-up the account in the response
        $user = $request->user() ?? (isset($json['user']['id']) ? User::find($json['user']['id']) : null);
        if (! $user) {
            return;
        }

        $subject = $this->subject($route->parameters(), $json, $key);
        $detail = $subject ? $this->describe($subject) : null;
        // Stock changes also say by how much
        if (in_array($key, ['inventory.incoming', 'inventory.adjusted'], true) && is_numeric($request->input('quantity'))) {
            $qty = (int) $request->input('quantity');
            $detail = trim(($detail ?? '').' ('.($qty > 0 ? '+' : '').number_format($qty).')');
        }

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'role' => $user->role,
            'barangay_id' => $user->barangay_id ?? ($subject?->barangay_id ?? null),
            'action' => $key,
            'description' => mb_substr($label.($detail ? ": {$detail}" : ''), 0, 500),
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'ip_address' => $request->ip(),
        ]);
    }

    /** The record the action was about: a model in the URL, or the one the response created. */
    private function subject(array $params, array $json, string $key): ?Model
    {
        foreach ($params as $p) {
            if ($p instanceof Model) {
                return $p;
            }
        }

        return match (true) {
            $key === 'claim.released' && isset($json['claim']['id']) => Distribution::find($json['claim']['id']),
            $key === 'event.created' && isset($json['id']) => DistributionEvent::find($json['id']),
            in_array($key, ['household.walk_in', 'household.submitted'], true) && isset($json['id']) => Household::find($json['id']),
            str_starts_with($key, 'announcement.') && isset($json['id']) => Announcement::find($json['id']),
            $key === 'staff.created' && isset($json['id']) => User::find($json['id']),
            $key === 'inventory.incoming' && isset($json['id']) => ReliefItem::find($json['id']),
            $key === 'source.added' && isset($json['id']) => Source::find($json['id']),
            $key === 'report.sent' && isset($json['id']) => SupportReport::find($json['id']),
            default => null,
        };
    }

    /** A short, readable name for the record, e.g. "Juan Santos (URB-2026-000012)". */
    private function describe(Model $m): ?string
    {
        return match (true) {
            $m instanceof Household => trim(($m->household_head ?? 'Household').($m->reference_number ? " ({$m->reference_number})" : '')),
            $m instanceof Distribution => $this->describeClaim($m),
            $m instanceof HouseholdUpdateRequest => 'household of '.($m->household?->household_head ?? '—'),
            $m instanceof SupportReport => $m->category,
            $m instanceof Announcement => $m->title,
            $m instanceof DistributionEvent, $m instanceof ReliefItem, $m instanceof User => $m->name,
            isset($m->name) => $m->name,
            default => null,
        };
    }

    private function describeClaim(Distribution $d): string
    {
        $d->loadMissing(['household:id,household_head,reference_number', 'event:id,name']);

        return trim(($d->event?->name ?? 'Distribution').' to '.($d->household?->household_head ?? 'a household')
            .($d->household?->reference_number ? " ({$d->household->reference_number})" : ''));
    }
}
