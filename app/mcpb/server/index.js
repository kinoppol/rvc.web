'use strict';
// ตัวเชื่อม Claude Desktop (stdio) กับ MCP ของเว็บไซต์ (HTTP) — ไม่ใช้ไลบรารีภายนอก
const fs = require('fs');
const path = require('path');
const readline = require('readline');

const TOKEN = (process.env.RVC_TOKEN || '').trim();
const MAX = 10 * 1024 * 1024;
const EXT = /\.(jpe?g|png|webp|gif|pdf|docx|xlsx|pptx)$/i;
const FOLDERS = process.argv.slice(2).filter((d) => d && !d.startsWith('${'));

const UPLOAD = {
  name: 'upload_local_file',
  title: 'อัปโหลดไฟล์จากเครื่อง',
  description: 'อัปโหลดรูปหรือเอกสารจากคอมพิวเตอร์ของผู้ใช้ขึ้นเว็บไซต์ (เปิดดูได้สาธารณะ) ใช้เฉพาะไฟล์ที่ผู้ใช้ระบุ · ได้ path สำหรับใส่ในเนื้อหา ภาพหน้าปก หรือสไลด์ · โฟลเดอร์ที่อนุญาต: ' + (FOLDERS.join(', ') || 'ยังไม่ได้ตั้งค่า'),
  inputSchema: { type: 'object', properties: { path: { type: 'string', description: 'path เต็มของไฟล์' } }, required: ['path'] },
  annotations: { title: 'อัปโหลดไฟล์จากเครื่อง', readOnlyHint: false, destructiveHint: false, openWorldHint: false },
};

function endpoint() {
  let u;
  try { u = new URL((process.env.RVC_SITE_URL || '').trim().replace(/\/+$/, '') + '/mcp.php'); } catch { throw new Error('ที่อยู่เว็บไซต์ไม่ถูกต้อง'); }
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(u.hostname);
  if (u.protocol !== 'https:' && !(u.protocol === 'http:' && local)) throw new Error('ที่อยู่เว็บไซต์ต้องขึ้นต้นด้วย https:// เพื่อไม่ให้รหัสเชื่อมต่อรั่วไหล');
  return u;
}

async function post(msg) {
  const res = await fetch(endpoint(), {
    method: 'POST',
    redirect: 'manual', // ไม่ส่งรหัสเชื่อมต่อต่อไปยังที่อยู่อื่น
    headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', 'X-MCP-Token': TOKEN },
    body: JSON.stringify(msg),
    signal: AbortSignal.timeout(120000),
  });
  if (res.status === 202) return null;
  if (res.status >= 300 && res.status < 400) throw new Error('เว็บไซต์เปลี่ยนที่อยู่ไปที่ ' + res.headers.get('location') + ' — แก้ที่อยู่เว็บไซต์ในการตั้งค่าส่วนขยาย');
  const text = await res.text();
  let j;
  try { j = JSON.parse(text); } catch { throw new Error('เว็บไซต์ตอบกลับไม่ถูกต้อง (HTTP ' + res.status + ')'); }
  if (!res.ok) throw new Error((j.error && j.error.message) || 'HTTP ' + res.status);
  return j;
}

function readLocal(p) {
  if (!EXT.test(p)) throw new Error('อัปโหลดได้เฉพาะ JPG, PNG, WebP, GIF, PDF, DOCX, XLSX และ PPTX');
  let real;
  try { real = fs.realpathSync(p); } catch { throw new Error('ไม่พบไฟล์ ' + p); }
  const inside = FOLDERS.some((d) => {
    try {
      const rel = path.relative(fs.realpathSync(d), real);
      return rel !== '' && rel !== '..' && !rel.startsWith('..' + path.sep) && !path.isAbsolute(rel);
    } catch { return false; }
  });
  if (!inside || !EXT.test(real)) throw new Error('ไฟล์ไม่ได้อยู่ในโฟลเดอร์ที่อนุญาต (' + FOLDERS.join(', ') + ') — เพิ่มโฟลเดอร์ได้ในการตั้งค่าส่วนขยาย');
  const st = fs.statSync(real);
  if (!st.isFile() || st.size > MAX) throw new Error('ไฟล์ต้องไม่เกิน 10 MB');
  return { filename: path.basename(real), data_base64: fs.readFileSync(real).toString('base64') };
}

async function handle(msg) {
  const params = msg.params || {};
  if (msg.method === 'tools/call' && params.name === UPLOAD.name) {
    let args;
    try { args = readLocal(String((params.arguments || {}).path || '')); } catch (e) {
      return { jsonrpc: '2.0', id: msg.id, result: { content: [{ type: 'text', text: e.message }], isError: true } };
    }
    return post({ ...msg, params: { name: 'upload_file', arguments: args } });
  }
  const res = await post(msg);
  if (msg.method === 'tools/list' && res && res.result) {
    res.result.tools = res.result.tools.map((t) => (t.name === 'upload_file' ? UPLOAD : t)); // base64 ใช้ภายในเท่านั้น
  }
  return res;
}

readline.createInterface({ input: process.stdin }).on('line', async (line) => {
  if (!line.trim()) return;
  let msg;
  try { msg = JSON.parse(line); } catch { return; }
  let out;
  try { out = await handle(msg); } catch (e) {
    const why = e.cause ? 'เชื่อมต่อเว็บไซต์ไม่ได้ (' + (e.cause.code || e.cause.message) + ')' : e.message;
    process.stderr.write(why + '\n');
    out = { jsonrpc: '2.0', id: msg.id, error: { code: -32000, message: why } };
  }
  if (out && msg.id !== undefined) process.stdout.write(JSON.stringify(out) + '\n');
});
