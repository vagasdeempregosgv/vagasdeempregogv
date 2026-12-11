(function () {
  // Menu no celular
  var bt = document.querySelector('.menu-bt'), menu = document.getElementById('menu');
  if (bt && menu) bt.addEventListener('click', function () {
    var aberto = menu.classList.toggle('aberto');
    bt.setAttribute('aria-expanded', aberto ? 'true' : 'false');
  });

  // Consentimento de cookies (Google Consent Mode v2 + LGPD)
  var caixa = document.getElementById('cookies');
  function ler() { try { return localStorage.getItem('consentimento'); } catch (e) { return null; } }
  function gravar(v) { try { localStorage.setItem('consentimento', v); } catch (e) {} }
  if (caixa && !ler()) caixa.hidden = false;
  document.querySelectorAll('[data-consent]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-consent');
      gravar(v);
      var s = v === 'aceito' ? 'granted' : 'denied';
      if (window.gtag) gtag('consent', 'update', { ad_storage: s, ad_user_data: s, ad_personalization: s, analytics_storage: s });
      caixa.hidden = true;
    });
  });
  document.querySelectorAll('[data-cookies]').forEach(function (b) {
    b.addEventListener('click', function () { caixa.hidden = false; });
  });
})();
