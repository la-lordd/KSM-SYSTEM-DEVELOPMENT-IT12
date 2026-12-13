<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

final class AuditLogger
{
    public static function record(
        string $action,
        string $subjectType,
        int|string|null $subjectId,
        string $description,
        array $metadata = []
    ): AuditLog {
        $user = Auth::user();

        return AuditLog::create([
            'actor_user_id' => $user?->getAuthIdentifier(),
            'actor_name' => $user?->employee?->full_name ?? $user?->username ?? 'System',
            'actor_role' => $user?->role ?? 'System',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }
}
