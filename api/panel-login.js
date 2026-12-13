// Inicio de sesión del panel de demostración: valida usuario y contraseña (variables de entorno) y entrega una cookie firmada por 8 horas
const crypto = require('crypto');

function igual(a, b) {
  const x = crypto.createHash('sha256').update(String(a)).digest();
  const y = crypto.createHash('sha256').update(String(b)).digest();
  return crypto.timingSafeEqual(x, y);
}

module.exports = async (req, res) => {
  if (req.method !== 'POST') { res.statusCode = 405; res.setHeader('Allow', 'POST'); return res.end(); }
  let body = '';
  for await (const parte of req) { body += parte; if (body.length > 4096) break; }
  const datos = new URLSearchParams(body);
  const usuario = process.env.PANEL_DEMO_USER || '', clave = process.env.PANEL_DEMO_PASS || '', secreto = process.env.PANEL_DEMO_SECRET || '';
  const ok = usuario && clave && secreto && igual(datos.get('usuario') || '', usuario) && igual(datos.get('clave') || '', clave);
  if (!ok) {
    await new Promise((r) => setTimeout(r, 600)); // frena intentos repetidos
    res.statusCode = 303; res.setHeader('Location', '/panel-demo/login.html?error=1'); return res.end();
  }
  const exp = String(Math.floor(Date.now() / 1000) + 8 * 3600);
  const sig = crypto.createHmac('sha256', secreto).update(exp).digest('hex');
  res.setHeader('Set-Cookie', `mahe_demo=${exp}.${sig}; Path=/; Max-Age=28800; HttpOnly; Secure; SameSite=Lax`);
  res.statusCode = 303; res.setHeader('Location', '/panel-demo/index.html'); res.end();
};
