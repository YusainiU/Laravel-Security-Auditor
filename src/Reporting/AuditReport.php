<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class AuditReport
{
    public static function rows(array $results, array $versions = []): array
    {
        $rows = [];
        foreach ($results as $scanner => $result) {
            if (($result['status'] ?? '') !== 'issues found') continue;
            foreach ($result['findings'] as $package => $finding) {
                if ($scanner === 'composer' && $package === 'abandoned') continue;
                $items = $scanner === 'composer' ? $finding : [$finding];
                foreach ($items as $item) {
                    if (!is_array($item)) continue;
                    $severity = strtolower((string) ($item['severity'] ?? 'unknown'));
                    if (!in_array($severity, ['critical','high','moderate','medium','low','info'], true)) $severity = 'unknown';
                    if ($severity === 'moderate') $severity = 'medium';
                    $url = $item['link'] ?? '';
                    $url = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true) ? $url : null;
                    $rows[] = [
                        'scanner' => $scanner, 'package' => (string) $package,
                        'installed' => $versions[$scanner][$package] ?? 'Unknown',
                        'severity' => $severity, 'title' => $item['title'] ?? ($scanner === 'npm' ? 'NPM vulnerability record' : 'Security advisory'),
                        'id' => $item['cve'] ?? $item['advisoryId'] ?? '',
                        'range' => $item['affectedVersions'] ?? $item['range'] ?? 'Unknown',
                        'date' => $item['reportedAt'] ?? null, 'url' => $url,
                        'fix' => $scanner === 'npm' ? ($item['fixAvailable'] ?? null) : null,
                        'raw' => $item,
                    ];
                }
            }
        }
        return $rows;
    }
}
