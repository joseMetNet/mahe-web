// Cierra la sesión del panel de demostración
module.exports = (req, res) => {
  res.setHeader('Set-Cookie', 'mahe_demo=; Path=/; Max-Age=0; HttpOnly; Secure; SameSite=Lax');
  res.statusCode = 303; res.setHeader('Location', '/panel-demo/login.html'); res.end();
};
