<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class BackupFailure
{
    public static function message(\Throwable $error): string
    {
        $reason = match ($error->getMessage()) {
            'Unsafe local package target', 'Unsupported package link', 'Undeclared or unlocked package link', 'Unsafe package metadata', 'Package name mismatch' => 'Unsupported Composer package link. Use a mirrored installation or a declared internal package.',
            'Potential credential file in dependency snapshot; review privately before remediation.' => 'Potential credential filename detected. Review dependency files privately.',
            'Insufficient snapshot disk space' => 'Insufficient free space for dependency snapshot.',
            'Deployment lock occupied' => 'Deployment lock is occupied.',
            default => 'Backup compatibility or storage check failed. Inspect private storage and dependency configuration.',
        };
        return $reason.' No dependency changes applied.';
    }
}
