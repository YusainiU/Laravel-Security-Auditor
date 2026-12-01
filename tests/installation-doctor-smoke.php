<?php
require __DIR__.'/../src/Reporting/InstallationDoctor.php';

use Simplydigital\SecurityAuditor\Reporting\InstallationDoctor;

$duplicates = InstallationDoctor::duplicateKeys(['APP_ENV=local', '# APP_ENV=testing', 'export APP_ENV=production', 'APP_DEBUG=false', 'APP_ENV=testing']);
if ($duplicates !== ['APP_ENV']) {
    throw new RuntimeException('Duplicate key detection failed');
}
if (InstallationDoctor::directoryAccessible('relative/path') || InstallationDoctor::directoryAccessible(null) || !InstallationDoctor::directoryAccessible(sys_get_temp_dir())) {
    throw new RuntimeException('Directory checks failed');
}
foreach ([null, '', '  ', false, 0, []] as $invalid) {
    if (InstallationDoctor::nonBlank($invalid)) {
        throw new RuntimeException('Invalid queue configuration accepted');
    }
}
foreach (['mysql', 'jobs', 'default'] as $valid) {
    if (!InstallationDoctor::nonBlank($valid)) {
        throw new RuntimeException('Valid queue configuration rejected');
    }
}
echo "Installation doctor smoke checks passed\n";

foreach ([true, false] as $enabled) {
    foreach ([null, '', '  ', false, 'null', 'unknown-driver'] as $driver) {
        $row = InstallationDoctor::failedJobStorage($driver, $enabled);
        if ($row['status'] !== ($enabled ? 'fail' : 'warning') || $row['hint'] === '') {
            throw new RuntimeException('Invalid or disabled failed-job driver classification failed');
        }
    }
    foreach (['database', 'database-uuids', 'file', 'dynamodb'] as $driver) {
        $expected = in_array($driver, ['database', 'database-uuids'], true) ? 'pass' : 'warning';
        if (InstallationDoctor::failedJobStorage($driver, $enabled)['status'] !== $expected) {
            throw new RuntimeException('Failed-job driver classification failed');
        }
    }
}
echo "Failed-job storage smoke checks passed\n";
