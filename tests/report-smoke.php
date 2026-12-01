<?php
require __DIR__.'/../src/Reporting/AuditReport.php';
use Simplydigital\SecurityAuditor\Reporting\AuditReport;

$rows = AuditReport::rows([
    'composer' => ['status'=>'issues found','findings'=>[
        'vendor/package'=>[['cve'=>'CVE-test','severity'=>null,'link'=>'javascript:alert(1)']],
        'abandoned'=>['vendor/old'=>null],
    ]],
    'npm'=>['status'=>'issues found','findings'=>['example'=>['severity'=>'moderate','range'=>'<2']]],
    'php'=>['status'=>'incomplete','findings'=>['Not verified']],
], ['composer'=>['vendor/package'=>'1.0']]);
if (count($rows)!==2 || $rows[0]['severity']!=='unknown' || $rows[0]['url']!==null
    || $rows[0]['installed']!=='1.0' || $rows[1]['severity']!=='medium') {
    throw new RuntimeException('Report normalization regression');
}
echo "Report smoke checks passed\n";
