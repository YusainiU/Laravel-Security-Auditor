<?php
namespace Simplydigital\SecurityAuditor\Commands;

use Illuminate\Console\Command;

final class GithubQuotaCommand extends Command
{
    protected $signature = 'security:github-quota';
    protected $description = 'Inspect unauthenticated GitHub core API quota without sending Composer credentials';

    public function handle(): int
    {
        if (!function_exists('curl_init')) {
            $this->error('PHP cURL unavailable.');
            return 1;
        }
        $body = '';
        $curl = curl_init('https://api.github.com/rate_limit');
        try {
            curl_setopt_array($curl, [
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>10,
                CURLOPT_TIMEOUT=>20,
                CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROXY=>'',
                CURLOPT_NETRC=>CURL_NETRC_IGNORED,
                CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json'],
                CURLOPT_USERAGENT=>'Laravel-Security-Auditor',
                CURLOPT_WRITEFUNCTION=>static function ($handle,string $chunk) use (&$body): int {
                    if (strlen($body)+strlen($chunk)>65536) return 0;
                    $body.=$chunk;
                    return strlen($chunk);
                },
            ]);
            if (curl_exec($curl)===false || curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200) {
                $this->error('Public quota unavailable. Check direct HTTPS connectivity privately.');
                return 1;
            }
            $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            $core=$data['resources']['core']??[];
            foreach (['limit','remaining','reset'] as $key) {
                if (!is_int($core[$key]??null) || $core[$key]<0) throw new \RuntimeException('Invalid quota');
            }
            if ($core['remaining']>$core['limit']) throw new \RuntimeException('Invalid quota');
            $this->info('Unauthenticated GitHub core API quota (not dedicated token quota).');
            $this->line('Limit: '.$core['limit']);
            $this->line('Remaining: '.$core['remaining']);
            $this->line('Reset UTC: '.gmdate('Y-m-d H:i:s',$core['reset']));
            return $core['remaining']>0?0:1;
        } catch (\Throwable) {
            $this->error('Public quota unavailable. No raw response displayed.');
            return 1;
        } finally {
            curl_close($curl);
        }
    }
}
