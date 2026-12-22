<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class BackupFailure
{
    public static function reason(\Throwable $error): string
    {
        if ($error instanceof \JsonException) return 'Composer or snapshot metadata contains invalid JSON.';
        if ($error instanceof \UnexpectedValueException) return 'Cannot read a dependency or backup directory. Check filesystem permissions.';
        return match ($error->getMessage()) {
            'Unsafe local package target' => 'Unsupported Composer package link. The target must be a safe relative path beneath the application packages directory.',
            'Unsupported package link', 'Nested snapshot link' => 'Unsupported dependency symlink layout. Only top-level Composer package links are supported.',
            'Unsafe package metadata', 'Unsafe Composer manifest', 'Invalid Composer manifest', 'Cannot read manifest' => 'Composer package metadata is missing, unreadable or invalid.',
            'Package name mismatch' => 'Composer package identity does not match the installed link.',
            'Composer package link disabled' => 'A Composer path repository or lock entry disables symlinks or has invalid transport options.',
            'Composer path repository mismatch' => 'No supported Composer path repository matches the installed package target.',
            'Composer path lock mismatch' => 'The installed package target does not match a unique relative Composer path lock entry.',
            'Potential credential file in dependency snapshot; review privately before remediation.' => 'Potential credential filename detected. Review dependency files privately.',
            'Unsafe snapshot root', 'Snapshot hash failed' => 'Dependency files are unsafe or unreadable. Check filesystem permissions as the maintenance account.',
            'Unsupported snapshot entry' => 'The dependency tree contains an unsupported filesystem entry.',
            'Unsafe backup directory' => 'The backup directory is missing or unsafe. Check private ownership and permissions.',
            'Insufficient snapshot disk space' => 'Insufficient free space for dependency snapshot.',
            'Snapshot directory creation failed', 'Snapshot directory failed', 'Snapshot copy failed',
            'Linked snapshot directory failed', 'Linked package directory failed', 'Linked directory failed',
            'Linked copy failed', 'Snapshot inventory failed' => 'Dependency snapshot could not be written. Check private backup storage.',
            'Source changed', 'Linked source changed', 'Source changed during snapshot', 'Manifests changed during backup',
            'Manifest changed during backup' => 'Dependency inputs changed during snapshot verification. Quiesce dependency writers and run a fresh preview.',
            'Manifest verification failed', 'Snapshot verification failed', 'Linked backup verification failed',
            'Linked backup completeness failed', 'Snapshot inventory unavailable', 'Invalid snapshot inventory',
            'Invalid linked inventory', 'Invalid link inventory', 'Linked inventory mismatch', 'Unsafe linked backup',
            'Unexpected linked backup' => 'Dependency snapshot integrity verification failed. Review the backup privately.',
            'Deployment lock occupied' => 'Deployment lock is occupied.',
            default => 'Backup compatibility or storage check failed. Inspect private storage and dependency configuration.',
        };
    }

    public static function message(\Throwable $error): string
    {
        return self::reason($error).' No dependency changes applied.';
    }
}
