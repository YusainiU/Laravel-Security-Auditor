<?php
namespace Simplydigital\SecurityAuditor\Models;

use Illuminate\Database\Eloquent\Model;
use Simplydigital\SecurityAuditor\Reporting\OrchestrationRepository;

final class Remediation extends Model
{
    protected $table = 'security_auditor_remediations';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = ['*'];
    protected $casts = ['started_at'=>'datetime', 'finished_at'=>'datetime', 'package_changes'=>'array', 'verification'=>'array'];

    public static function hasBlockingHistory(?string $except = null): bool
    {
        return self::query()->useWritePdo()->whereIn('status', [
            'queued', 'running', 'interrupted', 'recovery_failed', 'recovered',
        ])->when($except !== null, fn ($query) => $query->where('id', '<>', $except))->exists();
    }

    public static function enqueue(string $id, string $userId, string $scanner = 'composer', ?string $source = null, ?\Closure $afterInsert = null): void
    {
        $connection = (new self())->getConnection();
        if ($connection->transactionLevel() !== 0) {
            throw new \RuntimeException('Submission requires an independent transaction.');
        }
        // Serialize cooperating submissions across remediation and rollback.
        $lock = \Illuminate\Support\Facades\Cache::lock('security-auditor:submission', 60);
        if (!$lock->get()) throw new \RuntimeException('Another submission is in progress');
        try {
            $connection->transaction(function () use ($id, $userId, $scanner, $source, $afterInsert, $lock): void {
            // Composer may have completed while the host still holds admission.
            // Check every submission path under the same lock as retirement.
            if ((new OrchestrationRepository())->hasUnresolvedOperation()
                || self::hasBlockingHistory()) {
                throw new \RuntimeException('An active or unresolved operation already exists');
            }
            $record = new self();
            $record->forceFill(['id'=>$id, 'user_id'=>$userId, 'scanner'=>$scanner, 'status'=>'queued', 'source_backup_id'=>$source])->saveOrFail();
            if ($afterInsert !== null) $afterInsert();
            if (!$lock->isOwnedByCurrentProcess()) throw new \RuntimeException('Submission ownership expired.');
            });
        } finally { $lock->release(); }
    }

    public static function claim(string $id, string $userId, bool $orchestrated = false, bool $rollback = false): bool
    {
        return self::query()->whereKey($id)->where('user_id',$userId)->whereIn('scanner', $orchestrated ? ['composer-orchestrated'] : ($rollback ? ['composer-rollback', 'composer'] : ['composer']))->where('status','queued')
            ->when($rollback, fn ($query) => $query->whereNotNull('source_backup_id'), fn ($query) => $query->whereNull('source_backup_id'))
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
