<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AuditService
{
    /**
     * Record a privacy-preserving administrative or account security event.
     * Never records ballot choices, passwords, or raw IP addresses.
     */
    public function log(
        string $action,
        ?string $targetType = null,
        mixed $targetId = null,
        array $meta = [],
        ?Request $request = null
    ): void {
        try {
            $req = $request ?? request();
            $actorId = null;
            $actorRole = 'system';
            $actorLabel = 'System';

            if ($webUser = Auth::guard('web')->user()) {
                $actorId = (string)$webUser->user_id;
                $actorRole = (string)$webUser->role;
                $actorLabel = (string)$webUser->username;
            } elseif ($student = Auth::guard('student')->user()) {
                $actorId = (string)$student->student_id;
                $actorRole = 'student';
                $actorLabel = (string)$student->student_id;
            }

            $ip = (string)($req?->ip() ?? '');
            $secret = (string)(config('voting.hmac_secret') ?: config('app.key') ?: 'cpsc-audit-key');
            $ipHash = $ip !== '' ? hash_hmac('sha256', $ip, $secret) : null;

            AuditLog::query()->create([
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'actor_label' => $actorLabel,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId === null ? null : (string)$targetId,
                'meta_json' => empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                'ip_hash' => $ipHash,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
