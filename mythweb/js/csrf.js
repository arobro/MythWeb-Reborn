(function () {
    'use strict';

    var meta  = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.getAttribute('content') : '';
    if (!token) return;

    window.MYTHWEB_CSRF = token;

    function sameOrigin(url) {
        try {
            return new URL(url, document.baseURI).origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    function addField(form) {
        if (!form || (form.getAttribute('method') || '').toLowerCase() !== 'post') return;
        if (!sameOrigin(form.getAttribute('action') || document.baseURI)) return;
        var field = form.querySelector('input[name="csrf_token"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'csrf_token';
            form.appendChild(field);
        }
        field.value = token;
    }

    function addAllFields() {
        var forms = document.forms;
        for (var i = 0; i < forms.length; i++) addField(forms[i]);
    }

    document.addEventListener('submit', function (e) { addField(e.target); }, true);
    document.addEventListener('DOMContentLoaded', addAllFields);

    var nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        addField(this);
        return nativeSubmit.apply(this, arguments);
    };
    if (HTMLFormElement.prototype.requestSubmit) {
        var nativeRequestSubmit = HTMLFormElement.prototype.requestSubmit;
        HTMLFormElement.prototype.requestSubmit = function () {
            addField(this);
            return nativeRequestSubmit.apply(this, arguments);
        };
    }

    var nativeOpen = XMLHttpRequest.prototype.open;
    var nativeSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
        this._mythwebCsrf = sameOrigin(url);
        return nativeOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        if (this._mythwebCsrf) {
            try { this.setRequestHeader('X-CSRF-Token', token); } catch (e) {}
        }
        return nativeSend.apply(this, arguments);
    };

    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var url = (typeof input === 'string' || input instanceof URL) ? String(input) : input.url;
            if (sameOrigin(url)) {
                init = Object.assign({}, init || {});
                var headers = new Headers(init.headers || (input instanceof Request ? input.headers : undefined));
                if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', token);
                init.headers = headers;
            }
            return nativeFetch.call(this, input, init);
        };
    }
})();
