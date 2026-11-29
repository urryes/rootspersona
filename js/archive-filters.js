document.querySelectorAll('.rp-catalog input[data-lookup]').forEach((input) => {
    let timer;
    let current;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        if (current) current.abort();
        const list = input.list;
        const name = input.value.trim();
        list.replaceChildren();
        if (name.length < 2) return;
        timer = setTimeout(async () => {
            current = new AbortController();
            const url = new URL(input.dataset.lookup, document.baseURI);
            url.searchParams.set('action', 'rp_catalog_people');
            url.searchParams.set('q', name);
            try {
                const response = await fetch(url, {signal: current.signal});
                if (!response.ok) return;
                const names = await response.json();
                if (input.value.trim() === name && Array.isArray(names)) {
                    names.forEach((value) => list.append(new Option(value, value)));
                }
            } catch {
                // Free-text filtering still works when suggestions are unavailable.
            }
        }, 300);
    });
});
