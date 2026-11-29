<?php
declare(strict_types=1);

namespace Potmum\Core;

/**
 * Pure-PHP RFC 6238 TOTP implementation compatible with Google Authenticator,
 * Authy, 1Password, Microsoft Authenticator, and Apple Passwords.
 *
 * Parameters: HMAC-SHA1, 6 digits, 30-second period, Base32 secret.
 */
class Totp
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const PERIOD = 30;
    public const DIGITS = 6;

    /**
     * Generate a cryptographically random 160-bit Base32 secret (32 chars).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * Compute the 6-digit TOTP code for a given Base32 secret and Unix timestamp.
     */
    public static function getCode(string $base32Secret, ?int $timestamp = null, int $period = self::PERIOD, int $digits = self::DIGITS): string
    {
        $timestamp = $timestamp ?? time();
        $counter = (int)floor($timestamp / $period);
        return self::hotp($base32Secret, $counter, $digits);
    }

    /**
     * Verify a user-supplied 6-digit TOTP code with +/- $window time steps (default +/- 30s).
     */
    public static function verify(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $cleanCode = preg_replace('/[\s\-]+/', '', trim($code)) ?? '';
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $cleanCode)) {
            return false;
        }
        $timestamp = $timestamp ?? time();
        $baseCounter = (int)floor($timestamp / self::PERIOD);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = self::hotp($base32Secret, $baseCounter + $offset, self::DIGITS);
            if (hash_equals($expected, $cleanCode)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Build standard otpauth:// URI for Google Authenticator QR codes.
     */
    public static function buildOtpAuthUri(string $secret, string $accountName, string $issuer): string
    {
        $issuer = trim($issuer) !== '' ? trim($issuer) : 'Potmum';
        $label = rawurlencode($issuer) . ':' . rawurlencode($accountName);
        $params = http_build_query([
            'secret' => strtoupper(preg_replace('/\s+/', '', $secret) ?? $secret),
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
        return "otpauth://totp/{$label}?{$params}";
    }

    /**
     * Format Base32 secret in readable 4-char groups for manual entry.
     */
    public static function formatSecret(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    private static function hotp(string $base32Secret, int $counter, int $digits): string
    {
        $key = self::base32Decode($base32Secret);
        $high = ($counter >> 32) & 0xFFFFFFFF;
        $low = $counter & 0xFFFFFFFF;
        $binCounter = pack('N2', $high, $low);

        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $mod = (int)(10 ** $digits);
        return str_pad((string)($binary % $mod), $digits, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }
        $bits = 0;
        $value = 0;
        $output = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $value = ($value << 8) | ord($data[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $output .= self::BASE32_ALPHABET[($value >> $bits) & 0x1F];
            }
        }
        if ($bits > 0) {
            $output .= self::BASE32_ALPHABET[($value << (5 - $bits)) & 0x1F];
        }
        return $output;
    }

    public static function base32Decode(string $base32): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', strtoupper($base32)) ?? '');
        if ($clean === '') {
            return '';
        }
        $bits = 0;
        $value = 0;
        $output = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                continue;
            }
            $value = ($value << 5) | $pos;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $output .= chr(($value >> $bits) & 0xFF);
            }
        }
        return $output;
    }
}
