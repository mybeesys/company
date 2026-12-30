(function () {
    if (window.__beeCurrencySymbolReady) {
        return;
    }
    window.__beeCurrencySymbolReady = true;

    var SIGN = '\u20C1';
    var SKIP = {
        SCRIPT: 1,
        STYLE: 1,
        TEXTAREA: 1,
        OPTION: 1,
        NOSCRIPT: 1,
        INPUT: 1,
        SELECT: 1
    };

    function svgMarkup() {
        return window.__beeCurrencySymbolSvg || '';
    }

    function makeSymbol() {
        var span = document.createElement('span');
        span.className = 'currency-symbol';
        span.setAttribute('role', 'img');
        span.setAttribute('aria-label', 'Saudi Riyal');
        span.innerHTML = svgMarkup();
        return span;
    }

    function enhanceTextNode(node) {
        var text = node.nodeValue;
        if (!text || text.indexOf(SIGN) === -1 || !svgMarkup()) {
            return;
        }

        var parent = node.parentNode;
        if (!parent || SKIP[parent.nodeName]) {
            return;
        }
        if (parent.closest && parent.closest('svg')) {
            return;
        }
        var existingSymbol = parent.closest ? parent.closest('.currency-symbol') : null;
        if (existingSymbol && existingSymbol.querySelector('svg')) {
            return;
        }

        var frag = document.createDocumentFragment();
        var parts = text.split(SIGN);
        for (var i = 0; i < parts.length; i++) {
            if (parts[i]) {
                frag.appendChild(document.createTextNode(parts[i]));
            }
            if (i < parts.length - 1) {
                if (existingSymbol) {
                    var holder = document.createElement('span');
                    holder.innerHTML = svgMarkup();
                    while (holder.firstChild) {
                        frag.appendChild(holder.firstChild);
                    }
                    existingSymbol.setAttribute('role', 'img');
                    existingSymbol.setAttribute('aria-label', 'Saudi Riyal');
                } else {
                    frag.appendChild(makeSymbol());
                }
            }
        }
        parent.replaceChild(frag, node);
    }

    function walk(root) {
        if (!root || !svgMarkup()) {
            return;
        }
        if (root.nodeType === 3) {
            enhanceTextNode(root);
            return;
        }
        if (root.nodeType !== 1 && root.nodeType !== 9 && root.nodeType !== 11) {
            return;
        }
        if (root.nodeType === 1 && SKIP[root.nodeName]) {
            return;
        }
        if (root.nodeType === 1 && root.classList && root.classList.contains('currency-symbol') && root.querySelector('svg')) {
            return;
        }

        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        var nodes = [];
        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }
        for (var i = 0; i < nodes.length; i++) {
            enhanceTextNode(nodes[i]);
        }
    }

    function boot() {
        if (!document.body) {
            return;
        }
        walk(document.body);
        var observer = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var mutation = mutations[i];
                if (mutation.type === 'characterData') {
                    enhanceTextNode(mutation.target);
                }
                for (var j = 0; j < mutation.addedNodes.length; j++) {
                    walk(mutation.addedNodes[j]);
                }
            }
        });
        observer.observe(document.body, { childList: true, subtree: true, characterData: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
