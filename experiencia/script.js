// IBR Hospital — IBR Experience (depoimentos enviados pela área restrita)
(function () {
  var navbar = document.getElementById('navbar');
  window.addEventListener('scroll', function () { if (navbar) navbar.classList.toggle('scrolled', window.scrollY > 10); });
  var hamburger = document.getElementById('hamburger'), navLinks = document.getElementById('navLinks');
  if (hamburger && navLinks) hamburger.addEventListener('click', function () { navLinks.classList.toggle('open'); });

  var grid = document.getElementById('expGrid');
  if (!grid) return;
  var zoom = document.getElementById('expZoom'), zoomImg = document.getElementById('expZoomImg');
  function imgSegura(u) { return /^\/uploads\/depoimentos\/[\w.\-]+$/.test(u) ? '..' + u : ''; }
  function abrir(src, alt) { zoomImg.src = src; zoomImg.alt = alt; zoom.hidden = false; document.body.style.overflow = 'hidden'; }
  function fechar() { zoom.hidden = true; zoomImg.src = ''; document.body.style.overflow = ''; }
  zoom.addEventListener('click', function (e) { if (e.target !== zoomImg) fechar(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !zoom.hidden) fechar(); });

  function estado(msg) { grid.textContent = ''; var d = document.createElement('div'); d.className = 'exp-estado'; d.textContent = msg; grid.appendChild(d); }

  fetch('../api/depoimentos.php?textos=1').then(function (r) { return r.json(); }).then(function (j) {
    var t = (j && j.success && j.textos) || {};
    if (typeof t.subtitulo === 'string' && t.subtitulo.trim()) document.getElementById('expSubtitulo').textContent = t.subtitulo;
    if (typeof t.intro === 'string' && t.intro.trim()) document.getElementById('expIntro').textContent = t.intro;
  }).catch(function () {});

  fetch('../api/depoimentos.php').then(function (r) { return r.json(); }).then(function (j) {
    var lista = (j && j.success && j.data) ? j.data.filter(function (d) { return imgSegura(d.imagem); }) : [];
    if (!lista.length) { estado('Em breve, os depoimentos dos nossos pacientes aparecerão aqui.'); return; }
    grid.textContent = '';
    lista.forEach(function (d, i) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'exp-item';
      b.style.transitionDelay = Math.min(i, 9) * 70 + 'ms';
      var img = document.createElement('img'); img.src = imgSegura(d.imagem); img.loading = 'lazy';
      img.alt = d.legenda ? 'Depoimento: ' + d.legenda : 'Depoimento de paciente';
      b.appendChild(img);
      if (d.legenda) { var s = document.createElement('span'); s.textContent = d.legenda; b.appendChild(s); }
      b.addEventListener('click', function () { abrir(img.src, img.alt); });
      grid.appendChild(b);
    });
    requestAnimationFrame(function () { requestAnimationFrame(function () {
      grid.querySelectorAll('.exp-item').forEach(function (el) { el.classList.add('in'); });
    }); });
  }).catch(function () { estado('Não foi possível carregar os depoimentos agora. Tente novamente em instantes.'); });
})();
