<?php
namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Journal d'audit des actions d'administration : qui a fait quoi, sur quoi, depuis quelle adresse. */
class Audit
{
    public static function log(string $action, ?Model $subject = null, array $meta = [], ?User $actor = null): ActivityLog
    {
        $actor ??= auth()->user();
        return ActivityLog::create([
            'user_id'       => $actor->id,
            'action'        => 'admin_'.$action,
            'loggable_type' => $subject ? $subject->getMorphClass() : null,
            'loggable_id'   => $subject?->getKey(),
            'ip_address'    => request()->ip(),
            'user_agent'    => substr((string) request()->userAgent(), 0, 500),
            'metadata'      => $meta ?: null,
        ]);
    }
}
