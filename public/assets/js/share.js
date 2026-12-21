// Adds the buttons that need a script: Copy link, and Share… where the device has its own share sheet. Without this script the plain links still work.
(function () {
  document.querySelectorAll('.share').forEach(function (box) {
    var list = box.querySelector('.share__list');
    if (!list) return;
    var url = box.getAttribute('data-share-url'), text = box.getAttribute('data-share-text');
    function add(label, fn) {
      var li = document.createElement('li'), b = document.createElement('button');
      b.type = 'button'; b.className = 'share__btn'; b.textContent = label;
      b.addEventListener('click', function () { fn(b); });
      li.appendChild(b); list.appendChild(li); return b;
    }
    if (navigator.share) add('Share…', function () { navigator.share({ title: text, text: text, url: url }).catch(function () {}); });
    if (navigator.clipboard && navigator.clipboard.writeText) {
      add('Copy link', function (b) {
        navigator.clipboard.writeText(url).then(function () {
          b.textContent = 'Link copied';
          var s = box.querySelector('.share__status'); if (!s) { s = document.createElement('p'); s.className = 'sr-only share__status'; s.setAttribute('role', 'status'); box.appendChild(s); }
          s.textContent = 'Link copied';
          setTimeout(function () { b.textContent = 'Copy link'; s.textContent = ''; }, 2500);
        }, function () {});
      });
    }
  });
})();
