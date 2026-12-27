/**
 * Finds the notifications that arrive while a page is open. What was there before gives no alert.
 */
export class News {
    known = null;

    /**
     * The unread notifications since the last look, oldest first.
     *
     * @param {Array<{id: string, read: boolean}>} notifications newest first
     */
    arrived(notifications) {
        const known = this.known;
        this.known = new Set([...(known ?? []), ...notifications.map(({ id }) => id)]);

        return known === null ? [] : notifications.filter(({ id, read }) => !read && !known.has(id)).reverse();
    }
}

/**
 * Show an alert of the phone itself. Chrome on Android only accepts it from the service worker, which also opens its page.
 */
export function showAlert({ id, title, message, alert_text, action_url }, registration) {
    return registration.showNotification(title, {
        body: alert_text ?? message,
        icon: '/images/icon-192.png',
        tag: id,
        dir: 'rtl',
        lang: 'ar',
        data: { url: action_url ?? '/' },
    });
}
