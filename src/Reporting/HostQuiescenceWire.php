<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class HostQuiescenceWire
{
    public const MAX_BYTES = 4096;

    public static function request(string $action, ?string $id, string $nonce): string
    {
        if (!HostQuiescenceProtocol::validRequest($action,$id) || !preg_match('/^[a-f0-9]{64}$/D',$nonce)) {
            throw new \InvalidArgumentException('Invalid host request.');
        }
        return json_encode(['version'=>1,'action'=>$action,'operation_id'=>$id,'nonce'=>$nonce],JSON_THROW_ON_ERROR)."\n";
    }

    public static function response(string $action, ?string $id, string $nonce, string $wire): ?string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$nonce) || strlen($wire)>self::MAX_BYTES || !str_ends_with($wire,"\n")) return null;
        try {
            $data=json_decode(substr($wire,0,-1),true,4,JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data)!==5 || ($data['nonce']??null)!==$nonce) return null;
            // Canonical compact JSON framing rejects duplicate keys and trailing data.
            if (json_encode($data,JSON_THROW_ON_ERROR)."\n"!==$wire) return null;
            unset($data['nonce']);
            return HostQuiescenceProtocol::response($action,$id,$data);
        } catch (\Throwable) { return null; }
    }
}
