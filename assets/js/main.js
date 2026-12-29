/* DonorNest: small scripts. Every page also works without them. */

const calmMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ---------- Menu on phones ---------- */
const menuButton = document.querySelector('.menu-button');
const siteNav = document.querySelector('.site-nav');

function setMenu(open) {
    siteNav.classList.toggle('is-open', open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.textContent = open ? 'Close' : 'Menu';
}

if (menuButton) {
    menuButton.addEventListener('click', () => setMenu(!siteNav.classList.contains('is-open')));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && siteNav.classList.contains('is-open')) {
            setMenu(false);
            menuButton.focus();
        }
    });
}

/* ---------- Toast messages and the success animation ---------- */
function fadeAway(element) {
    element.classList.add('is-leaving');
    setTimeout(() => element.remove(), 400);
}

document.querySelectorAll('.toast').forEach((toast) => {
    toast.querySelector('.toast-close').addEventListener('click', () => fadeAway(toast));
    // Errors stay until they are closed, so there is time to read them
    if (!toast.classList.contains('toast-error')) {
        setTimeout(() => fadeAway(toast), 6000);
    }
});

document.querySelectorAll('.celebrate').forEach((box) => setTimeout(() => fadeAway(box), 3600));

/* ---------- Button ripple ---------- */
document.addEventListener('pointerdown', (event) => {
    const button = event.target.closest('.button');
    if (!button || calmMotion) return;

    const box = button.getBoundingClientRect();
    const ripple = document.createElement('span');
    ripple.className = 'ripple';
    ripple.style.left = `${event.clientX - box.left}px`;
    ripple.style.top = `${event.clientY - box.top}px`;
    ripple.addEventListener('animationend', () => ripple.remove());
    button.append(ripple);
});

/* ---------- Sections fade in and numbers count up ---------- */
function countUp(element) {
    const target = Number(element.dataset.countTo);
    const start = performance.now();
    const step = (now) => {
        const progress = Math.min((now - start) / 1100, 1);
        element.textContent = Math.round(target * (1 - (1 - progress) ** 3));
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

if (!calmMotion && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
        entries.filter((entry) => entry.isIntersecting).forEach(({ target }) => {
            target.classList.add('is-seen');
            target.querySelectorAll('[data-count-to]').forEach(countUp);
            observer.unobserve(target);
        });
    }, { rootMargin: '0px 0px -8% 0px' });

    document.querySelectorAll('.reveal').forEach((element) => {
        // Only hide what the visitor cannot see yet
        if (element.getBoundingClientRect().top > window.innerHeight) {
            element.classList.add('will-reveal');
            element.querySelectorAll('[data-count-to]').forEach((number) => { number.textContent = '0'; });
            observer.observe(element);
        }
    });
}

/* ---------- Areas follow the chosen city ---------- */
document.querySelectorAll('[data-city]').forEach((citySelect) => {
    const areaSelect = citySelect.form.querySelector('[data-area]');
    const firstOption = areaSelect.options[0];
    const areasOfCity = {};
    areaSelect.querySelectorAll('optgroup').forEach((group) => {
        areasOfCity[group.label] = [...group.children];
    });

    function showAreas() {
        const chosen = areaSelect.value;
        const areas = areasOfCity[citySelect.value] ?? [];
        areaSelect.replaceChildren(firstOption, ...areas);
        areaSelect.disabled = areas.length === 0;
        areaSelect.value = chosen;
        if (areaSelect.selectedIndex < 0) areaSelect.selectedIndex = 0;
    }

    citySelect.addEventListener('change', showAreas);
    showAreas();
});

/* ---------- Compatibility checker: matching drops fill up ---------- */
const COMPATIBLE_DONORS = {
    'O-': ['O-'],
    'O+': ['O+', 'O-'],
    'A-': ['A-', 'O-'],
    'A+': ['A+', 'A-', 'O+', 'O-'],
    'B-': ['B-', 'O-'],
    'B+': ['B+', 'B-', 'O+', 'O-'],
    'AB-': ['AB-', 'A-', 'B-', 'O-'],
    'AB+': ['AB+', 'AB-', 'A+', 'A-', 'B+', 'B-', 'O+', 'O-'],
};

document.querySelectorAll('[data-checker]').forEach((checker) => {
    const text = checker.querySelector('[data-checker-text]');
    const counts = checker.dataset.counts ? JSON.parse(checker.dataset.counts) : null;

    function showMatches() {
        const chosen = checker.querySelector('input[name="group"]:checked');
        if (!chosen) return;

        const donors = COMPATIBLE_DONORS[chosen.value];
        checker.querySelectorAll('[data-compatible-drops] .drop').forEach((drop) => {
            drop.classList.toggle('is-on', donors.includes(drop.dataset.group));
        });

        let message = donors.length === 8
            ? `${chosen.value} patients can receive from every group.`
            : `${chosen.value} patients can receive from ${donors.join(', ')}.`;
        if (counts) {
            const total = donors.reduce((sum, group) => sum + counts[group], 0);
            message += ` ${total} ${total === 1 ? 'donor is' : 'donors are'} available now.`;
        }
        text.textContent = message;
    }

    checker.addEventListener('change', showMatches);
    showMatches();
});

/* ---------- Donor search without reloading the page ---------- */
const searchForm = document.querySelector('[data-search]');

if (searchForm) {
    const results = document.querySelector('[data-results]');
    const skeleton = document.querySelector('[data-skeleton]');
    let currentSearch = 0;

    async function search() {
        const searchNumber = ++currentSearch;
        const params = new URLSearchParams();
        for (const [key, value] of new FormData(searchForm)) {
            if (value) params.set(key, value);
        }
        const page = searchForm.action.split('?')[0];
        history.replaceState(null, '', params.size ? `${page}?${params}` : page);

        results.setAttribute('aria-busy', 'true');
        results.replaceChildren(skeleton.content.cloneNode(true));

        try {
            params.set('partial', '1');
            // The short wait stops the skeleton from flashing on fast connections
            const [response] = await Promise.all([
                fetch(`${page}?${params}`),
                new Promise((resolve) => setTimeout(resolve, 280)),
            ]);
            if (!response.ok) throw new Error('Search failed');
            const html = await response.text();
            if (searchNumber === currentSearch) results.innerHTML = html;
        } catch {
            if (searchNumber === currentSearch) {
                results.innerHTML = '<div class="empty"><h3>The search did not load</h3><p>Check that the server is running, then press Search donors again.</p></div>';
            }
        }
        if (searchNumber === currentSearch) results.removeAttribute('aria-busy');
    }

    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        search();
    });
    searchForm.addEventListener('change', search);
}

/* ---------- Ask before deleting, cancelling or rejecting ---------- */
const confirmBox = document.querySelector('.confirm');
let formToConfirm = null;

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        formToConfirm = form;
        confirmBox.querySelector('p').textContent = form.dataset.confirm;
        confirmBox.querySelector('[data-confirm-yes]').textContent = form.dataset.confirmLabel;
        confirmBox.showModal();
    });
});

confirmBox?.querySelector('[data-confirm-no]').addEventListener('click', () => confirmBox.close());
confirmBox?.querySelector('[data-confirm-yes]').addEventListener('click', (event) => {
    event.currentTarget.disabled = true;
    formToConfirm.submit();
});

/* ---------- Stop a form from being sent twice ---------- */
document.querySelectorAll('form[method="post"]:not([data-confirm])').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sending) {
            event.preventDefault();
            return;
        }
        form.dataset.sending = 'yes';
        form.querySelector('button')?.setAttribute('aria-busy', 'true');
    });
});

// When the browser's Back button restores a page, make its buttons work again
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-sending]').forEach((form) => {
        delete form.dataset.sending;
        form.querySelector('button')?.removeAttribute('aria-busy');
    });
    confirmBox?.querySelector('[data-confirm-yes]').removeAttribute('disabled');
});
