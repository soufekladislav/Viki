<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Request;
use App\Core\Response;

final class FreshFeedback
{
    private static function call(string $method, array $params = [], ?array $payload = null): array
    {
        $root = rtrim(trim((string) env('KAREL_FEEDBACK_URL', '')), '/');
        $key = trim((string) env('KAREL_FEEDBACK_KEY', ''));
        $url = parse_url($root);
        if (!is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) ||
            isset($url['user'], $url['pass']) || isset($url['user']) || isset($url['query']) || isset($url['fragment']) ||
            !empty($url['path']) || strlen($key) < 32) throw new \RuntimeException('not_configured');
        $ch = curl_init($root . '/v1/feedback/viki' . ($params ? '?' . http_build_query($params) : ''));
        if (!$ch) throw new \RuntimeException('unavailable');
        $options = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json', 'Content-Type: application/json']];
        if ($payload !== null) $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
        curl_setopt_array($ch, $options);
        try {
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        } finally { curl_close($ch); }
        if (!is_string($raw) || strlen($raw) > 2000000 || $status < 200 || $status >= 300) throw new \RuntimeException('unconfirmed');
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('invalid_response');
        return $data;
    }
    public static function get(Request $request): Response
    {
        $user = $request->attribute('auth')['user'] ?? null;
        if (!$user || empty($user['id'])) return Response::json(['success'=>false], 401);
        $params = ['after_id'=>max(0,(int)($request->query['after_id'] ?? 0)),'limit'=>100];
        if (empty($user['is_superadmin'])) $params['user_id'] = (string) $user['id'];
        try {
            $data = self::call('GET', $params);
            if (!is_array($data['records'] ?? null) || !is_bool($data['has_more'] ?? null) || !is_int($data['next_after_id'] ?? null)) throw new \RuntimeException('invalid_response');
            foreach ($data['records'] as $row) {
                if (!is_array($row) || ($row['app_code'] ?? '') !== 'viki' || (isset($params['user_id']) && ($row['user_id'] ?? '') !== $params['user_id'])) throw new \RuntimeException('invalid_scope');
            }
            return Response::json(['success'=>true,'data'=>$data]);
        } catch (\Throwable $e) { return Response::json(['success'=>false,'message'=>'Karel je nedostupný. Seznam nelze ověřit.'],503); }
    }
    public static function post(Request $request): Response
    {
        $user = $request->attribute('auth')['user'] ?? null;
        if (!$user || empty($user['id'])) return Response::json(['success'=>false],401);
        // Existing Viki bearer is required by AuthMiddleware; cookies are not accepted as authentication.
        $id = $request->body['source_id'] ?? null; $category = $request->body['category'] ?? null; $message = $request->body['message'] ?? null;
        if (!is_string($id) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$id) ||
            !in_array($category,['bug','idea','other'],true) || !is_string($message) || mb_strlen(trim($message)) < 5 || mb_strlen(trim($message)) > 3000)
            return Response::json(['success'=>false,'message'=>'Neplatný podnět.'],400);
        $payload=['source_id'=>$id,'user_id'=>(string)$user['id'],'display_name'=>mb_substr((string)($user['full_name'] ?? ''),0,190),'category'=>$category,'message'=>trim($message)];
        try {
            $data=self::call('POST',[],$payload); $row=$data['record'] ?? null;
            if (($data['ok'] ?? false) !== true || !is_array($row) || ($row['app_code'] ?? '') !== 'viki') throw new \RuntimeException('unconfirmed');
            foreach ($payload as $k=>$v) if ($k!=='display_name' && ($row[$k] ?? null)!==$v) throw new \RuntimeException('unconfirmed');
            return Response::json(['success'=>true,'ok'=>true]);
        } catch (\Throwable $e) { return Response::json(['success'=>false,'message'=>'Uložení v Karlovi nebylo potvrzeno.'],503); }
    }
}
