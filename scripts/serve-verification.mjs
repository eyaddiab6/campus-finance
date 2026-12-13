// Local verification only. Production deployments must use a real static web server.
import { createServer } from 'node:http';
import { readFile, stat } from 'node:fs/promises';
import { resolve, extname, sep } from 'node:path';
const root = resolve('dist/campus-finance/browser');
const diagnostics = process.argv.includes('--diagnostics');
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.html': 'text/html', '.svg': 'image/svg+xml', '.png': 'image/png', '.ico': 'image/x-icon', '.woff2': 'font/woff2' };
const server = createServer(async (request, response) => {
  try {
    const pathname = decodeURIComponent(new URL(request.url, 'http://localhost').pathname);
    if (diagnostics && pathname === '/__verification.js') {
      response.setHeader('Content-Type', 'text/javascript');
      response.end(await readFile(new URL('./browser-diagnostics.js', import.meta.url))); return;
    }
    let file = resolve(root, '.' + pathname);
    if (file !== root && !file.startsWith(root + sep)) { response.writeHead(403); response.end(); return; }
    if (!(await stat(file).catch(() => null))?.isFile()) {
      if (extname(pathname)) { response.writeHead(404); response.end(); return; }
      file = resolve(root, 'index.html');
    }
    let content = await readFile(file);
    if (diagnostics && file === resolve(root, 'index.html')) content = Buffer.from(content.toString().replace('</head>', '<script src="/__verification.js"></script></head>'));
    response.setHeader('Content-Type', mime[extname(file)] ?? 'application/octet-stream');
    response.setHeader('Cache-Control', 'no-store'); response.end(content);
  } catch { response.writeHead(500); response.end('Verification server error'); }
});
server.listen(4200, 'localhost', () => console.log(`Production verification server: http://localhost:4200; diagnostics=${diagnostics}`));
