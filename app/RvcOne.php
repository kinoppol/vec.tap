<?php
declare(strict_types=1);

/**
 * ตัวเชื่อม RVC-ONE: เข้าสู่ระบบผ่าน SSO และ User-sync API
 * ค่าการเชื่อมต่อทั้งหมดอยู่ที่ settings() ที่เดียว secret อ่านจาก config/config.php หรือ env OA_CLIENT_SECRET เท่านั้น
 */
final class RvcOne
{
    private const DEFAULTS = [
        'base_url' => 'https://workspace.rvc.ac.th/oa',
        'client_id' => 'cl_fa828cac75',
        'client_secret' => '',
        'redirect_uri' => 'https://tap.rvc.ac.th/web/auth/callback',
        'school_id' => 1,
    ];

    public static function settings(): array
    {
        $config = config() ?? [];
        $oa = is_array($config['oa'] ?? null) ? $config['oa'] : [];
        $settings = array_merge(self::DEFAULTS, array_intersect_key($oa, self::DEFAULTS));
        if ((string) $settings['client_secret'] === '') {
            $settings['client_secret'] = (string) (getenv('OA_CLIENT_SECRET') ?: '');
        }
        $settings['base_url'] = rtrim((string) $settings['base_url'], '/');
        $settings['school_id'] = (int) $settings['school_id'];
        return $settings;
    }

    /** secret มาจากไหน: 'config', 'env' หรือ '' เมื่อยังไม่ได้ตั้ง */
    public static function secretSource(): string
    {
        $config = config() ?? [];
        if ((string) ($config['oa']['client_secret'] ?? '') !== '') {
            return 'config';
        }
        return (string) (getenv('OA_CLIENT_SECRET') ?: '') !== '' ? 'env' : '';
    }

    public static function saveSchool(int $schoolId): void
    {
        if (!SchoolContext::exists($schoolId)) {
            throw new RuntimeException('ไม่พบสถานศึกษาที่เลือก');
        }
        config_save(['oa' => ['school_id' => $schoolId]]);
    }

    public static function saveSecret(string $secret): void
    {
        $secret = trim($secret);
        if ($secret === '' || strlen($secret) > 255 || preg_match('/\s/', $secret) === 1) {
            throw new RuntimeException('client_secret ต้องไม่ว่าง ไม่มีช่องว่าง และยาวไม่เกิน 255 ตัวอักษร');
        }
        config_save(['oa' => ['client_secret' => $secret]]);
    }

    /**
     * ตรวจ client_id/secret โดยส่งโทเคนปลอมไปที่ verify_token
     * RVC-ONE ตรวจตัวแอปก่อนโทเคน: invalid_client = secret ผิด, โทเคนไม่ถูกต้อง = secret ใช้ได้
     */
    public static function checkCredentials(): array
    {
        if (!self::configured()) {
            return ['ok' => false, 'message' => 'ยังไม่ได้ตั้ง client_secret'];
        }
        $result = self::verifyToken('0_0', str_repeat('0', 64));
        return match ($result['error']) {
            'invalid or expired token', 'token not issued to this client' => ['ok' => true, 'message' => 'เชื่อมต่อ RVC-ONE ได้ client_id และ client_secret ถูกต้อง'],
            'invalid_client' => ['ok' => false, 'message' => 'RVC-ONE ไม่รับ client_secret นี้ (invalid_client) ตรวจว่าคัดลอกครบ หรือแอปยังเปิดใช้งานอยู่'],
            'unreachable' => ['ok' => false, 'message' => 'บันทึกแล้ว แต่เชื่อมต่อ RVC-ONE ไม่ได้ในขณะนี้ จึงยังตรวจ secret ไม่ได้'],
            default => ['ok' => false, 'message' => 'RVC-ONE ตอบกลับแบบที่ไม่รู้จัก (' . $result['error'] . ') ยังยืนยันไม่ได้ว่า secret ถูกต้อง'],
        };
    }

    public static function configured(): bool
    {
        $settings = self::settings();
        return $settings['client_id'] !== '' && $settings['client_secret'] !== '';
    }

    public static function schoolId(): int
    {
        return self::settings()['school_id'];
    }

    public static function authorizeUrl(string $state): string
    {
        $settings = self::settings();
        return $settings['base_url'] . '/index.php?' . http_build_query([
            'client_id' => $settings['client_id'],
            'redirect_uri' => $settings['redirect_uri'],
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** URL เริ่ม SSO ของแอป สำหรับกรอกที่หน้าแก้ไขแอปของ RVC-ONE */
    public static function startUrl(): string
    {
        $callback = self::settings()['redirect_uri'];
        return preg_replace('#/auth/callback$#', '/auth/login', $callback) ?? $callback;
    }

    /** ตรวจโทเคนกับ RVC-ONE คืน ['valid' => bool, 'user' => array|null, 'error' => string] */
    public static function verifyToken(string $tokenId, string $tokenKey): array
    {
        $response = self::request('POST', '/api/verify_token.php', ['token_id' => $tokenId, 'token_key' => $tokenKey], 30);
        $body = $response['json'];
        if ($response['transport'] !== '') {
            return ['valid' => false, 'user' => null, 'error' => 'unreachable'];
        }
        if (is_array($body) && ($body['valid'] ?? false) === true && is_array($body['user'] ?? null) && (int) ($body['user']['id'] ?? 0) > 0) {
            return ['valid' => true, 'user' => $body['user'], 'error' => ''];
        }
        $error = is_array($body) ? (string) ($body['error'] ?? '') : '';
        return ['valid' => false, 'user' => null, 'error' => $error !== '' ? $error : 'http_' . $response['status']];
    }

    /**
     * เรียก User-sync API หนึ่งหน้า
     * คืน ['status' => int, 'json' => array|null, 'transport' => string]
     */
    public static function users(array $params, int $timeout): array
    {
        $query = [];
        foreach (['type', 'since', 'limit', 'cursor'] as $key) {
            if (isset($params[$key]) && $params[$key] !== '') {
                $query[$key] = (string) $params[$key];
            }
        }
        return self::request('GET', '/api/users.php' . ($query !== [] ? '?' . http_build_query($query) : ''), [], $timeout);
    }

    /** ข้อมูลที่ RVC-ONE ส่งต่อจาก RMS (res = people_late, lookups, …) รูปแบบผลลัพธ์เดียวกับ users() */
    public static function rms(array $params, int $timeout): array
    {
        $query = array_filter($params, static fn (mixed $value): bool => $value !== null && $value !== '');
        return self::request('GET', '/api/rms.php?' . http_build_query($query), [], $timeout);
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            'invalid_client' => 'client_id หรือ client_secret ของ RVC-ONE ไม่ถูกต้อง หรือแอปถูกปิดใช้งาน',
            'sync_disabled' => 'RVC-ONE ยังไม่ได้เปิดสิทธิ์ User-sync API ให้แอปนี้',
            'scope_not_allowed' => 'RVC-ONE ยังไม่ได้เปิดสิทธิ์ข้อมูลนี้ให้แอป (หน้าแก้ไขแอป แท็บการเชื่อมต่อ API)',
            'not_migrated' => 'RVC-ONE ยังไม่ได้ปรับโครงสร้างฐานข้อมูลสำหรับข้อมูลนี้',
            'type_not_allowed' => 'RVC-ONE ไม่อนุญาตให้แอปนี้ดึงผู้ใช้ประเภทที่ขอ',
            'bad_type', 'bad_since', 'bad_cursor' => 'RVC-ONE ไม่รับพารามิเตอร์ที่ส่งไป (' . $error . ')',
            'invalid or expired token' => 'โทเคนเข้าสู่ระบบหมดอายุหรือไม่ถูกต้อง กรุณาเข้าสู่ระบบใหม่',
            'token not issued to this client' => 'โทเคนนี้ไม่ได้ออกให้ระบบจัดตาราง กรุณาเข้าสู่ระบบใหม่',
            'unreachable' => 'เชื่อมต่อ RVC-ONE ไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง',
            default => 'RVC-ONE ตอบกลับไม่สำเร็จ (' . $error . ')',
        };
    }

    private static function request(string $method, string $path, array $form, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'json' => null, 'transport' => 'เซิร์ฟเวอร์ไม่มีส่วนขยาย cURL'];
        }
        $settings = self::settings();
        $handle = curl_init($settings['base_url'] . $path);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $settings['client_id'] . ':' . $settings['client_secret'],
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($form);
        }
        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($raw === false) {
            return ['status' => 0, 'json' => null, 'transport' => $error !== '' ? $error : 'request failed'];
        }
        $json = json_decode((string) $raw, true);
        return ['status' => $status, 'json' => is_array($json) ? $json : null, 'transport' => ''];
    }
}
