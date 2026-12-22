// Minimal CDP screenshotter: node shoot.mjs <outdir>
import { spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
const OUT = process.argv[2];
const BASE = 'http://127.0.0.1:9421';
const A = BASE + '/wp-admin/admin.php?page=tahhan-conflict-detective';
const chrome = spawn('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', [
  '--headless=new', '--remote-debugging-port=9333', '--user-data-dir=' + mkdtempSync(tmpdir() + '/cdp-'),
  '--no-first-run', '--hide-scrollbars', '--force-device-scale-factor=1', 'about:blank'], { stdio: 'ignore' });
const sleep = ms => new Promise(r => setTimeout(r, ms));
let ws, id = 0; const pending = new Map(); const waiters = [];
async function connect() {
  for (let i = 0; i < 50; i++) {
    try { const l = await (await fetch('http://127.0.0.1:9333/json')).json(); const p = l.find(t => t.type === 'page'); if (p) return p.webSocketDebuggerUrl; } catch {}
    await sleep(200);
  }
  throw new Error('no chrome');
}
const send = (method, params = {}) => new Promise(res => { const i = ++id; pending.set(i, res); ws.send(JSON.stringify({ id: i, method, params })); });
const evalJS = async expr => (await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true })).result?.value;
async function go(url) {
  await send('Page.navigate', { url });
  for (let i = 0; i < 100; i++) { await sleep(150); if (await evalJS('document.readyState') === 'complete') break; }
  await sleep(700);
}
async function shot(name) {
  const r = await send('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: 1280, height: 800, scale: 1 } });
  writeFileSync(`${OUT}/${name}.png`, Buffer.from(r.data, 'base64'));
  console.log('saved', name, await evalJS('location.href'));
}
ws = new WebSocket(await connect());
ws.onmessage = m => { const d = JSON.parse(m.data); if (d.id && pending.has(d.id)) { pending.get(d.id)(d.result || d); pending.delete(d.id); } };
await new Promise(r => ws.onopen = r);
await send('Page.enable'); await send('Runtime.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
await go(BASE + '/'); await go(A);
const steps = JSON.parse(process.argv[3]);
for (const s of steps) {
  await go(A + (s.tab ? '&tab=' + s.tab : ''));
  if (s.js) { await evalJS(s.js); await sleep(s.wait || 1500); }
  if (s.reload) await go(A + (s.tab ? '&tab=' + s.tab : ''));
  await shot(s.name);
}
ws.close(); chrome.kill();
