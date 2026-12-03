<?php

/**
 * Pure-PHP Agora AccessToken2 (007) RTC Token Builder.
 * Zero external dependencies — works on any PHP 7.4+ / 8.x cPanel server.
 */

function agora_pack_uint16(int $x): string
{
    return pack('v', $x);
}

function agora_pack_uint32(int $x): string
{
    return pack('V', $x);
}

function agora_pack_string(string $s): string
{
    return agora_pack_uint16(strlen($s)) . $s;
}

function agora_pack_map_uint32(array $map): string
{
    ksort($map);
    $out = agora_pack_uint16(count($map));
    foreach ($map as $k => $v) {
        $out .= agora_pack_uint16((int) $k) . agora_pack_uint32((int) $v);
    }
    return $out;
}

/**
 * Build an Agora 007 RTC Token.
 * Returns '' (empty string) when $appCertificate is empty (Agora Testing Mode).
 */
function agora_build_rtc_token(
    string $appId,
    string $appCertificate,
    string $channelName,
    int $uid,
    int $role = 1, // 1 = Publisher, 2 = Subscriber
    int $tokenExpireSeconds = 86400,
    int $privilegeExpireSeconds = 86400
): string {
    if ($appId === '' || $appId === 'YOUR_AGORA_APP_ID' || $appCertificate === '') {
        return '';
    }

    $issueTs = time();
    $salt = random_int(1, 99999999);
    $uidStr = $uid === 0 ? '' : (string) $uid;
    $privExpireTs = $issueTs + $privilegeExpireSeconds;

    // Service RTC (type = 1)
    $privileges = [1 => $privExpireTs]; // kJoinChannel
    if ($role === 1) {
        $privileges[2] = $privExpireTs; // kPublishAudioStream
        $privileges[3] = $privExpireTs; // kPublishVideoStream
        $privileges[4] = $privExpireTs; // kPublishDataStream
    }

    $serviceRtc = agora_pack_uint16(1)
        . agora_pack_map_uint32($privileges)
        . agora_pack_string($channelName)
        . agora_pack_string($uidStr);

    $signing = agora_pack_string($appId)
        . agora_pack_uint32($issueTs)
        . agora_pack_uint32($tokenExpireSeconds)
        . agora_pack_uint32($salt)
        . agora_pack_uint16(1) // 1 service
        . $serviceRtc;

    $signingKey = hash_hmac('sha256', agora_pack_uint32($issueTs), $appCertificate, true);
    $signingKey = hash_hmac('sha256', agora_pack_uint32($salt), $signingKey, true);
    $signature = hash_hmac('sha256', $signing, $signingKey, true);

    $rawToken = agora_pack_string($signature) . $signing;
    $compressed = function_exists('zlib_encode') ? zlib_encode($rawToken, ZLIB_ENCODING_DEFLATE) : gzcompress($rawToken);

    return '007' . base64_encode($compressed);
}
