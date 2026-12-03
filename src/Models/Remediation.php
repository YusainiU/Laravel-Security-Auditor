<?php
namespace Simplydigital\SecurityAuditor\Models;

use Illuminate\Database\Eloquent\Model;

final class Remediation extends Model
{
    protected $table = 'security_auditor_remediations';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = ['*'];
    protected $casts = ['started_at'=>'datetime', 'finished_at'=>'datetime', 'package_changes'=>'array', 'verification'=>'array'];

    public static function enqueue(string $id, string $userId, string $scanner = 'composer', ?string $source = null): void
    {
        $record = new self();
        $record->forceFill(['id'=>$id, 'user_id'=>$userId, 'scanner'=>$scanner, 'status'=>'queued', 'source_backup_id'=>$source])->saveOrFail();
    }

    public static function claim(string $id, string $userId): bool
    {
        return self::query()->whereKey($id)->where('user_id',$userId)->where('status','queued')
            ->update(['status'=>'running','started_at'=>now()]) === 1;
    }

    public static function record(string $id, array $fields): void
    {
        $record = self::query()->whereKey($id)->firstOrFail();
        $record->forceFill($fields)->saveOrFail();
    }

    // Only the executing job, while holding the deployment lock, may call this
    // after its own completion marker fails to clear.
    public static function completionUncertain(string $id): void
    {
        self::query()->whereKey($id)->where('backup_id',$id)->where('status','completed')
            ->update(['status'=>'interrupted','message'=>'Completion recorded but recovery marker clearance failed. Keep offline and review independently.','finished_at'=>now()]);
    }

    public static function finish(string $id, string $status, string $message): void
    {
        self::query()->whereKey($id)->whereIn('status',['queued','running'])
            ->update(['status'=>$status,'message'=>$message,'finished_at'=>now()]);
    }
}
