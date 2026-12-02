<?php
namespace Simplydigital\SecurityAuditor\Models;

use Illuminate\Database\Eloquent\Model;

final class BackupVerification extends Model
{
    protected $table = 'security_auditor_backup_verifications';
    protected $primaryKey = 'backup_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = ['*'];
    protected $casts = ['checked_at'=>'datetime'];

    public static function record(string $id,string $status,string $actor): void
    {
        self::query()->upsert([['backup_id'=>$id,'status'=>$status,'actor'=>$actor,'checked_at'=>now()]],['backup_id'],['status','actor','checked_at']);
    }
}
