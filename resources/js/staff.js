/*
 * Blade pages of the staff area (e.g. /staff/team).
 */

/** Ask before destructive actions: <form data-confirm="Are you sure?"> */
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

/** Prevent double submits. */
document.querySelectorAll('form[method="POST"], form[method="post"]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }
        form.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = true; });
    });
});

/**
 * On narrow screens the tab bar scrolls sideways: bring the active tab into view
 * on load. Only the bar scrolls (never the page), and only when it overflows.
 */
document.querySelectorAll('nav.tabs').forEach((bar) => {
    const active = bar.querySelector('[aria-current="page"]');
    if (!active || bar.scrollWidth <= bar.clientWidth) {
        return;
    }
    const barBox = bar.getBoundingClientRect();
    const tabBox = active.getBoundingClientRect();
    if (tabBox.left >= barBox.left && tabBox.right <= barBox.right) {
        return;
    }
    // Centre the tab; a pixel offset works with both RTL scrollLeft conventions.
    bar.scrollLeft += (tabBox.left + tabBox.width / 2) - (barBox.left + barBox.width / 2);
});
