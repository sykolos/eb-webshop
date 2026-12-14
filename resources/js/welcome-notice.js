// One-time "we have a new webshop" notice. Seen state lives in localStorage,
// with a cookie as fallback (private mode, blocked storage).
const STORAGE_PREFIX = 'eb_welcome_seen_';

const cookieName = (version) => `${STORAGE_PREFIX}${version.replace(/[^A-Za-z0-9_-]/g, '')}`;

const hasSeen = (version) => {
    try {
        if (window.localStorage.getItem(STORAGE_PREFIX + version) === '1') return true;
    } catch (error) { /* storage blocked: use the cookie */ }
    return document.cookie.split('; ').some((part) => part === `${cookieName(version)}=1`);
};

const remember = (version) => {
    try {
        window.localStorage.setItem(STORAGE_PREFIX + version, '1');
    } catch (error) { /* storage blocked: the cookie below still works */ }
    document.cookie = `${cookieName(version)}=1; path=/; max-age=${60 * 60 * 24 * 365 * 2}; SameSite=Lax`;
};

document.addEventListener('DOMContentLoaded', () => {
    const notice = document.querySelector('[data-welcome-notice]');
    if (!notice) return;
    const version = notice.dataset.welcomeVersion || '1';
    if (hasSeen(version)) return;

    const previousFocus = document.activeElement;
    const okButton = notice.querySelector('[data-welcome-ok]');

    const close = () => {
        remember(version);
        notice.hidden = true;
        document.documentElement.classList.remove('eb-welcome-open');
        document.removeEventListener('keydown', onKeydown);
        if (previousFocus instanceof HTMLElement) previousFocus.focus();
    };
    const onKeydown = (event) => {
        if (event.key === 'Escape') close();
        if (event.key !== 'Tab') return;
        // Keep focus inside the dialog.
        const focusable = [...notice.querySelectorAll('a[href], button')];
        const index = focusable.indexOf(document.activeElement);
        const next = event.shiftKey ? index - 1 : index + 1;
        event.preventDefault();
        focusable[(next + focusable.length) % focusable.length]?.focus();
    };

    notice.querySelectorAll('[data-welcome-close]').forEach((element) => element.addEventListener('click', close));
    document.addEventListener('keydown', onKeydown);
    notice.hidden = false;
    document.documentElement.classList.add('eb-welcome-open');
    okButton?.focus();
});
