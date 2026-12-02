<?php
namespace Simplydigital\SecurityAuditor\Models;

use Illuminate\Database\Eloquent\Model;
use Simplydigital\SecurityAuditor\Reporting\RetentionPolicy;

final class RetentionSettings extends Model
{
    protected $table = 'security_auditor_retention_settings';
    public $incrementing = false;
    protected $guarded = ['*'];
    protected $casts = ['enabled'=>'boolean','max_age_days'=>'integer','max_count'=>'integer','max_bytes'=>'integer','min_verified'=>'integer'];

    public static function policy(): RetentionPolicy
    {
        $row = self::query()->find(1);
        return $row ? new RetentionPolicy($row->enabled,$row->max_age_days,$row->max_count,$row->max_bytes,$row->min_verified) : new RetentionPolicy();
    }

    public static function store(RetentionPolicy $policy): void
    {
        $row = self::query()->find(1) ?? new self();
        $row->forceFill(['id'=>1,...$policy->toArray()])->saveOrFail();
    }
}
