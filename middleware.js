// Protege el panel de demostración (/panel-demo/): sin sesión válida redirige al inicio de sesión
export const config = { matcher: ['/panel-demo/:path*'] };

const LIBRES = ['/panel-demo/login.html', '/panel-demo/admin.css', '/panel-demo/demo.js'];

async function firma(texto, secreto) {
  const clave = await crypto.subtle.importKey('raw', new TextEncoder().encode(secreto), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
  const sig = await crypto.subtle.sign('HMAC', clave, new TextEncoder().encode(texto));
  return Array.from(new Uint8Array(sig)).map((b) => b.toString(16).padStart(2, '0')).join('');
}

const SEGUIR = () => new Response(null, { headers: { 'x-middleware-next': '1' } });

export default async function middleware(req) {
  const url = new URL(req.url);
  if (LIBRES.includes(url.pathname)) return SEGUIR();
  const secreto = process.env.PANEL_DEMO_SECRET || '';
  const cookie = (req.headers.get('cookie') || '').split(/;\s*/).find((c) => c.startsWith('mahe_demo='));
  if (secreto && cookie) {
    const [exp, sig] = decodeURIComponent(cookie.slice(10)).split('.');
    if (exp && sig && Number(exp) > Date.now() / 1000 && sig === (await firma(exp, secreto))) return SEGUIR();
  }
  return Response.redirect(new URL('/panel-demo/login.html', req.url), 302);
}
