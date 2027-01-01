<?php
declare(strict_types=1);

/* MCP endpoint (Streamable HTTP แบบไม่มี session) — ให้ Claude Desktop จัดการเนื้อหาเว็บไซต์ตามสิทธิ์ของเจ้าของรหัสเชื่อมต่อ */

const NO_SESSION = true;
require __DIR__ . '/app/bootstrap.php';
ini_set('display_errors', '0');
set_time_limit(120);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function mcp_out(int $code, mixed $data): never
{
    http_response_code($code);
    if ($data !== null) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

function mcp_fail(int $code, int $rpc, string $msg): never
{
    mcp_out($code, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => $rpc, 'message' => $msg]]);
}

set_exception_handler(function (Throwable $ex): void {
    log_error('mcp: ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    mcp_fail(500, -32603, 'ระบบขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง');
});

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');   // เรียกจากหน้าเว็บอื่นในเบราว์เซอร์ไม่ได้
if ($origin !== '' && strcasecmp((string) preg_replace('~^https?://~i', '', $origin), (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
    mcp_fail(403, -32600, 'ไม่อนุญาต origin นี้');
}
if (!is_post()) {
    header('Allow: POST');
    mcp_fail(405, -32600, 'ใช้ POST เท่านั้น');
}
$auth  = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$token = (string) ($_SERVER['HTTP_X_MCP_TOKEN'] ?? '');
if ($token === '' && preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
    $token = $m[1];
}
$mcp = Mcp::login($token);
if (!$mcp) {
    header('WWW-Authenticate: Bearer');
    mcp_fail(401, -32001, 'รหัสเชื่อมต่อไม่ถูกต้อง หมดอายุ หรือถูกยกเลิก — สร้างใหม่ที่ ระบบจัดการ › เชื่อมต่อ Claude');
}
$raw = (string) file_get_contents('php://input');
if ($raw === '' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    mcp_fail(413, -32600, 'ข้อมูลใหญ่เกินที่เซิร์ฟเวอร์กำหนด (post_max_size = ' . ini_get('post_max_size') . ')');
}
$req = json_decode($raw, true);
if (!is_array($req) || !$req) {
    mcp_fail(400, -32700, 'JSON ไม่ถูกต้อง');
}
$batch = array_is_list($req);
$out   = [];
foreach ($batch ? array_slice($req, 0, 20) : [$req] as $r) {
    $res = is_array($r) ? $mcp->handle($r) : ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'คำขอไม่ถูกต้อง']];
    if ($res !== null) {
        $out[] = $res;
    }
}
$out ? mcp_out(200, $batch ? $out : $out[0]) : mcp_out(202, null);
