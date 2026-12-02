<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final readonly class RetentionPolicy
{
    public function __construct(
        public bool $enabled = false,
        public int $maxAgeDays = 30,
        public int $maxCount = 10,
        public int $maxBytes = 2147483648,
        public int $minVerified = 2,
    ) {
        if ($maxAgeDays < 1 || $maxAgeDays > 36500 || $minVerified < 1 || $maxCount < $minVerified || $maxCount > 10000 || $maxBytes < 1048576) {
            throw new \InvalidArgumentException('Invalid retention limits');
        }
    }
    public function toArray(): array
    {
        return ['enabled'=>$this->enabled,'max_age_days'=>$this->maxAgeDays,'max_count'=>$this->maxCount,'max_bytes'=>$this->maxBytes,'min_verified'=>$this->minVerified];
    }
}
