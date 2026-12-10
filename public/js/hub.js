// Share buttons on hub pages: native share sheet on phones, copy link everywhere.
(function () {
    var native = document.querySelector('.hub-share-native');
    if (native && navigator.share) {
        native.hidden = false;
        native.addEventListener('click', function () {
            navigator.share({ title: native.dataset.title, url: native.dataset.url }).catch(function () {});
        });
    }
    document.querySelectorAll('.hub-copy').forEach(function (b) {
        b.addEventListener('click', function () {
            var span = b.querySelector('span'), old = span.textContent;
            var done = function () { span.textContent = b.dataset.done; setTimeout(function () { span.textContent = old; }, 2000); };
            if (navigator.clipboard) { navigator.clipboard.writeText(b.dataset.url).then(done); }
            else { var t = document.createElement('textarea'); t.value = b.dataset.url; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
        });
    });
})();
