<?php

namespace Simplydigital\SecurityAuditor\Reporting;

use Simplydigital\SecurityAuditor\Models\Remediation;

final class RemediationHistorySchema
{
    public const HINT = 'Check the history database and apply the reviewed package migrations. Remediation history requires a nullable text message column.';

    public static function compatible(): bool
    {
        try {
            $model = new Remediation();
            $schema = $model->getConnection()->getSchemaBuilder();
            foreach ($schema->getColumns($model->getTable()) as $column) {
                if ($column['name'] === 'message') {
                    return $column['nullable'] && (
                        in_array(strtolower($column['type_name']), ['text', 'mediumtext', 'longtext', 'ntext'], true)
                        || strtolower($column['type']) === 'nvarchar(max)'
                    );
                }
            }
        } catch (\Throwable) {
            // Metadata access failures are treated as an unverified schema.
        }

        return false;
    }
}
