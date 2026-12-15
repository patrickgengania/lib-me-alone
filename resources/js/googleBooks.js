const googleBooksHost = 'books.google.com';

function googleLink(value) {
    if (typeof value !== 'string') return null;
    try {
        const url = new URL(value);
        if (url.hostname !== googleBooksHost || !['http:', 'https:'].includes(url.protocol)
            || url.username || url.password || url.port) return null;
        url.protocol = 'https:';
        return url.href;
    } catch {
        return null;
    }
}

export function loadGoogleEditions(ids, { signal } = {}) {
    const keys = [...new Set(ids)].filter((id) => /^(ISBN:[\dX]{10,13}|[A-Za-z0-9_-]{1,64})$/.test(id));
    if (!keys.length || signal?.aborted) return Promise.resolve({});

    const url = new URL('https://' + googleBooksHost + '/books');
    url.search = new URLSearchParams({ jscmd: 'viewapi', bibkeys: keys.join(','), callback: 'libraryBooks' });

    return new Promise((resolve, reject) => {
        const frame = document.createElement('iframe');
        frame.hidden = true;
        frame.setAttribute('sandbox', 'allow-scripts');
        frame.title = 'Google Books availability';

        function cleanUp() {
            window.clearTimeout(timeout);
            window.removeEventListener('message', receive);
            signal?.removeEventListener('abort', abort);
            frame.remove();
        }

        function abort() {
            cleanUp();
            resolve({});
        }

        function receive(event) {
            if (event.source !== frame.contentWindow || event.origin !== 'null' || event.data?.type !== 'library-books') return;
            cleanUp();
            const matches = event.data.books;
            if (!matches || typeof matches !== 'object') {
                reject(new Error('Google Books did not return availability.'));
                return;
            }

            resolve(Object.fromEntries(keys.flatMap((id) => {
                const edition = matches[id];
                if (!edition || edition.bib_key !== id) return [];
                const reader = googleLink(edition.preview_url);
                const state = reader && edition.preview === 'full' ? 'full' : (reader && edition.preview === 'partial' ? 'preview' : 'none');
                return [[id, {
                    cover_url: googleLink(edition.thumbnail_url),
                    access: {
                        state,
                        reader: state === 'none' ? null : reader,
                        details: googleLink(edition.info_url),
                    },
                }]];
            })));
        }

        const timeout = window.setTimeout(() => {
            cleanUp();
            reject(new Error('Google Books did not return availability.'));
        }, 8000);
        window.addEventListener('message', receive);
        signal?.addEventListener('abort', abort, { once: true });
        // The provider returns JSONP. Keep it in an opaque-origin frame and accept only data for the requested identifiers.
        frame.srcdoc = '<script>window.libraryBooks = (books) => parent.postMessage({type:"library-books", books}, "*");</script>'
            + '<script src="' + url.href.replaceAll('&', '&amp;') + '" onerror="libraryBooks(null)"></script>';
        document.body.append(frame);
    });
}
